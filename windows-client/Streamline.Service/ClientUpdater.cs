using System.Diagnostics;
using System.IO.Compression;
using System.Security.Cryptography;
using Microsoft.Extensions.Logging;

namespace Streamline.Service;

public sealed class ClientUpdater
{
    private readonly AdminApiClient _api;
    private readonly ILogger _logger;
    private int _updating;

    public ClientUpdater(AdminApiClient api, ILogger logger)
    {
        _api = api;
        _logger = logger;
    }

    public void TryStartUpdate(ClientUpdateInfo info)
    {
        if (string.IsNullOrWhiteSpace(info.DownloadUrl))
        {
            return;
        }
        if (Interlocked.CompareExchange(ref _updating, 1, 0) != 0)
        {
            return;
        }

        _ = Task.Run(() => RunUpdateAsync(info));
    }

    private async Task RunUpdateAsync(ClientUpdateInfo info)
    {
        try
        {
            var updatesDir = Path.Combine(StreamlineConfig.DataDir, "updates");
            Directory.CreateDirectory(updatesDir);

            // Clean older downloaded update files
            foreach (var old in Directory.GetFiles(updatesDir))
            {
                try { File.Delete(old); } catch { }
            }

            _logger.LogInformation("Starting pushed client update to v{Version} from {Url}", info.Version, info.DownloadUrl);
            await _api.HeartbeatAsync(CancellationToken.None, $"Downloading v{info.Version}...");

            var isZip = info.DownloadUrl.Contains(".zip", StringComparison.OrdinalIgnoreCase);
            var downloadPath = Path.Combine(updatesDir, isZip ? "StreamlineUpdate.zip" : "StreamlineSetup.exe");

            await _api.DownloadUpdateFileAsync(info.DownloadUrl, downloadPath, CancellationToken.None);

            // Verify SHA-256 checksum if provided by the Admin Panel
            if (!string.IsNullOrWhiteSpace(info.Sha256))
            {
                await using var fs = File.OpenRead(downloadPath);
                var hashBytes = await SHA256.HashDataAsync(fs);
                var actualHex = Convert.ToHexString(hashBytes).ToLowerInvariant();
                var expectedHex = info.Sha256.Trim().ToLowerInvariant();
                if (!string.Equals(actualHex, expectedHex, StringComparison.OrdinalIgnoreCase))
                {
                    throw new InvalidOperationException("Downloaded installer failed SHA-256 verification.");
                }
            }

            // Detect ZIP even if served via /api/client-update.php (magic bytes "PK")
            string installerExePath = downloadPath;
            if (IsZipFile(downloadPath))
            {
                var extractDir = Path.Combine(updatesDir, "extracted");
                if (Directory.Exists(extractDir))
                {
                    Directory.Delete(extractDir, recursive: true);
                }
                ZipFile.ExtractToDirectory(downloadPath, extractDir);
                var exe = Directory.GetFiles(extractDir, "*.exe", SearchOption.AllDirectories).FirstOrDefault();
                if (string.IsNullOrWhiteSpace(exe))
                {
                    throw new InvalidOperationException("Update ZIP archive does not contain an installer .exe.");
                }
                installerExePath = exe;
            }

            await _api.HeartbeatAsync(CancellationToken.None, $"Installing v{info.Version}...");
            _logger.LogInformation("Launching silent installer: {Path} /S", installerExePath);

            var psi = new ProcessStartInfo
            {
                FileName = installerExePath,
                Arguments = "/S",
                UseShellExecute = false,
                CreateNoWindow = true,
                WorkingDirectory = Path.GetDirectoryName(installerExePath) ?? updatesDir,
            };
            Process.Start(psi);
        }
        catch (Exception ex)
        {
            _logger.LogError(ex, "Client update to v{Version} failed", info.Version);
            try
            {
                await _api.HeartbeatAsync(CancellationToken.None, "Error: " + ex.Message);
            }
            catch { }
            Interlocked.Exchange(ref _updating, 0);
        }
    }

    private static bool IsZipFile(string path)
    {
        try
        {
            using var fs = File.OpenRead(path);
            if (fs.Length < 4) return false;
            int b0 = fs.ReadByte();
            int b1 = fs.ReadByte();
            return b0 == 0x50 && b1 == 0x4B; // 'P','K'
        }
        catch
        {
            return false;
        }
    }
}
