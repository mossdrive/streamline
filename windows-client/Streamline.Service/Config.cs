using System.Text.Json;

namespace Streamline.Service;

public sealed class StreamlineConfig
{
    public string AdminUrl { get; set; } = "";
    public string ApiKey { get; set; } = "";
    public string DeviceId { get; set; } = "";
    public int ProxyPort { get; set; } = 8877;
    public string OfflineMode { get; set; } = "block";

    public static string DataDir =>
        Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.CommonApplicationData), "Streamline");

    public static string ConfigPath => Path.Combine(DataDir, "config.json");
    public static string StatusPath => Path.Combine(DataDir, "status.json");
    public static string CertPath => Path.Combine(DataDir, "streamline-root-ca.pfx");
    public static string OfflineBlockPath => Path.Combine(DataDir, "offline-block.html");
    public static string LogDir => Path.Combine(DataDir, "logs");

    private static readonly JsonSerializerOptions JsonOpts = new()
    {
        WriteIndented = true,
        PropertyNameCaseInsensitive = true
    };

    public string NormalizedAdminUrl => AdminUrl.Trim().TrimEnd('/');

    public string AdminHost
    {
        get
        {
            if (Uri.TryCreate(NormalizedAdminUrl, UriKind.Absolute, out var uri))
                return uri.Host.ToLowerInvariant();
            return "";
        }
    }

    public static StreamlineConfig LoadOrCreate()
    {
        Directory.CreateDirectory(DataDir);
        StreamlineConfig? cfg = null;

        if (File.Exists(ConfigPath))
        {
            try
            {
                var json = File.ReadAllText(ConfigPath);
                cfg = JsonSerializer.Deserialize<StreamlineConfig>(json, JsonOpts);
            }
            catch
            {
                // Fall back to fresh config if corrupt
            }
        }

        cfg ??= new StreamlineConfig();
        if (string.IsNullOrWhiteSpace(cfg.DeviceId))
        {
            cfg.DeviceId = $"SL-{Guid.NewGuid():N}".ToUpperInvariant()[..16];
            cfg.Save();
        }
        if (cfg.ProxyPort <= 0 || cfg.ProxyPort > 65535)
        {
            cfg.ProxyPort = 8877;
        }
        return cfg;
    }

    public void Save()
    {
        Directory.CreateDirectory(DataDir);
        var json = JsonSerializer.Serialize(this, JsonOpts);
        File.WriteAllText(ConfigPath, json);
    }
}

public sealed class ServiceStatusSnapshot
{
    public bool Running { get; set; }
    public bool AdminConnected { get; set; }
    public string LastError { get; set; } = "";
    public string AdminUrl { get; set; } = "";
    public string DeviceId { get; set; } = "";
    public string Hostname { get; set; } = Environment.MachineName;
    public int ProxyPort { get; set; } = 8877;
    public string OfflineMode { get; set; } = "block";
    public DateTime UpdatedUtc { get; set; } = DateTime.UtcNow;

    public void Write()
    {
        try
        {
            Directory.CreateDirectory(StreamlineConfig.DataDir);
            var tmp = StreamlineConfig.StatusPath + ".tmp";
            File.WriteAllText(tmp, JsonSerializer.Serialize(this, new JsonSerializerOptions { WriteIndented = true }));
            File.Move(tmp, StreamlineConfig.StatusPath, true);
        }
        catch
        {
            // Non-fatal
        }
    }
}
