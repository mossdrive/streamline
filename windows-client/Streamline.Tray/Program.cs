using System.Diagnostics;
using System.Reflection;
using System.Text.Json;

namespace Streamline.Tray;

internal static class Program
{
    [STAThread]
    static void Main()
    {
        using var mutex = new Mutex(true, @"Global\StreamlineTrayAppMutex", out bool createdNew);
        if (!createdNew)
        {
            return;
        }

        ApplicationConfiguration.Initialize();
        Application.SetUnhandledExceptionMode(UnhandledExceptionMode.CatchException);
        Application.ThreadException += (_, e) =>
        {
            MessageBox.Show(
                "Streamline encountered an unexpected error:\n\n" + e.Exception.Message,
                "Streamline",
                MessageBoxButtons.OK,
                MessageBoxIcon.Error);
        };
        Application.Run(new TrayContext());
    }

    public static Icon LoadAppIcon()
    {
        // Prefer Windows native icon extraction from the executable's Win32 resource
        // (avoids System.Drawing.Icon crashes on 256x256 PNG-compressed ICO frames in Form.Icon)
        try
        {
            var exePath = Environment.ProcessPath;
            if (!string.IsNullOrWhiteSpace(exePath) && File.Exists(exePath))
            {
                var extracted = Icon.ExtractAssociatedIcon(exePath);
                if (extracted != null)
                    return extracted;
            }
        }
        catch { }

        try
        {
            using var stream = Assembly.GetExecutingAssembly().GetManifestResourceStream("Streamline.Tray.streamline.ico");
            if (stream != null)
            {
                return new Icon(stream, new Size(32, 32));
            }
        }
        catch { }

        return SystemIcons.Shield;
    }

    public static string DataDir =>
        Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.CommonApplicationData), "Streamline");

    public static string ConfigPath => Path.Combine(DataDir, "config.json");
    public static string StatusPath => Path.Combine(DataDir, "status.json");

    public static TrayStatus ReadStatus()
    {
        try
        {
            if (File.Exists(StatusPath))
            {
                var json = File.ReadAllText(StatusPath);
                var s = JsonSerializer.Deserialize<TrayStatus>(json, new JsonSerializerOptions { PropertyNameCaseInsensitive = true });
                if (s != null) return s;
            }
        }
        catch { }

        // Fallback to config.json if service hasn't written status yet
        var fallback = new TrayStatus();
        try
        {
            if (File.Exists(ConfigPath))
            {
                using var doc = JsonDocument.Parse(File.ReadAllText(ConfigPath));
                if (doc.RootElement.TryGetProperty("AdminUrl", out var u)) fallback.AdminUrl = u.GetString() ?? "";
                if (doc.RootElement.TryGetProperty("DeviceId", out var d)) fallback.DeviceId = d.GetString() ?? "";
            }
        }
        catch { }
        return fallback;
    }

    public static (string AdminUrl, string ApiKey) ReadConfig()
    {
        try
        {
            if (File.Exists(ConfigPath))
            {
                using var doc = JsonDocument.Parse(File.ReadAllText(ConfigPath));
                var url = doc.RootElement.TryGetProperty("AdminUrl", out var u) ? u.GetString() ?? "" : "";
                var key = doc.RootElement.TryGetProperty("ApiKey", out var k) ? k.GetString() ?? "" : "";
                return (url, key);
            }
        }
        catch { }
        return ("", "");
    }

    public static bool SaveConfigElevated(string adminUrl, string apiKey, out string error)
    {
        error = "";
        try
        {
            var exeDir = AppContext.BaseDirectory;
            var svcExe = Path.Combine(exeDir, "Streamline.Service.exe");
            if (!File.Exists(svcExe))
            {
                error = "Streamline.Service.exe not found in application folder.";
                return false;
            }

            // Write config with UAC elevation, then restart service
            var script = $"/c \"\"{svcExe}\" --write-config \"{adminUrl}\" \"{apiKey}\" && net stop StreamlineFilterService & net start StreamlineFilterService\"";
            var psi = new ProcessStartInfo("cmd.exe", script)
            {
                UseShellExecute = true,
                Verb = "runas",
                WindowStyle = ProcessWindowStyle.Hidden,
            };
            using var proc = Process.Start(psi);
            proc?.WaitForExit(20000);
            return proc != null && proc.ExitCode == 0;
        }
        catch (Exception ex)
        {
            error = ex.Message;
            return false;
        }
    }
}

public sealed class TrayStatus
{
    public bool Running { get; set; }
    public bool AdminConnected { get; set; }
    public string LastError { get; set; } = "";
    public string AdminUrl { get; set; } = "";
    public string DeviceId { get; set; } = "";
    public string Hostname { get; set; } = Environment.MachineName;
    public int ProxyPort { get; set; } = 8877;
    public string OfflineMode { get; set; } = "block";
    public DateTime UpdatedUtc { get; set; }
}
