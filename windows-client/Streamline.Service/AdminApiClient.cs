using System.Net.Http.Json;
using System.Text;
using System.Text.Json;
using System.Text.Json.Serialization;

namespace Streamline.Service;

public sealed class CheckDecision
{
    [JsonPropertyName("allow")]
    public bool Allow { get; set; }

    [JsonPropertyName("reason")]
    public string Reason { get; set; } = "";

    [JsonPropertyName("rule")]
    public string Rule { get; set; } = "";

    [JsonPropertyName("category")]
    public string Category { get; set; } = "";

    [JsonPropertyName("check_response")]
    public bool CheckResponse { get; set; }

    [JsonPropertyName("offline_mode")]
    public string OfflineMode { get; set; } = "block";

    [JsonPropertyName("bypass_hosts")]
    public List<string>? BypassHosts { get; set; }

    [JsonPropertyName("block_html")]
    public string? BlockHtml { get; set; }
}

public sealed class ClientUpdateInfo
{
    [JsonPropertyName("available")]
    public bool Available { get; set; }

    [JsonPropertyName("version")]
    public string Version { get; set; } = "";

    [JsonPropertyName("download_url")]
    public string DownloadUrl { get; set; } = "";

    [JsonPropertyName("sha256")]
    public string Sha256 { get; set; } = "";

    [JsonPropertyName("force")]
    public bool Force { get; set; }
}

public sealed class HeartbeatResponse
{
    [JsonPropertyName("ok")]
    public bool Ok { get; set; }

    [JsonPropertyName("device_status")]
    public string DeviceStatus { get; set; } = "active";

    [JsonPropertyName("offline_mode")]
    public string OfflineMode { get; set; } = "block";

    [JsonPropertyName("bypass_hosts")]
    public List<string>? BypassHosts { get; set; }

    [JsonPropertyName("offline_block_html")]
    public string? OfflineBlockHtml { get; set; }

    [JsonPropertyName("update")]
    public ClientUpdateInfo? Update { get; set; }
}

public sealed class AdminApiClient : IDisposable
{
    public const string ClientVersion = "1.1.0";

    private readonly HttpClient _http;
    private readonly StreamlineConfig _config;
    private readonly JsonSerializerOptions _jsonOpts = new() { PropertyNameCaseInsensitive = true };

    public bool LastCallSucceeded { get; private set; }
    public string LastError { get; private set; } = "";

    public AdminApiClient(StreamlineConfig config)
    {
        _config = config;
        var handler = new SocketsHttpHandler
        {
            UseProxy = false, // Never loop admin panel API calls through our own proxy!
            PooledConnectionLifetime = TimeSpan.FromMinutes(5),
            MaxConnectionsPerServer = 64,
            ConnectTimeout = TimeSpan.FromSeconds(5),
        };
        _http = new HttpClient(handler)
        {
            Timeout = TimeSpan.FromSeconds(8),
        };
    }

    public async Task<CheckDecision?> CheckAsync(
        string stage,
        string url,
        string method,
        string contentType,
        CancellationToken ct)
    {
        var baseUrl = _config.NormalizedAdminUrl;
        if (string.IsNullOrWhiteSpace(baseUrl))
        {
            LastCallSucceeded = false;
            LastError = "Admin URL is not configured.";
            return null;
        }

        try
        {
            using var req = new HttpRequestMessage(HttpMethod.Post, $"{baseUrl}/api/check.php");
            req.Headers.Add("X-API-Key", _config.ApiKey);
            req.Content = JsonContent.Create(new
            {
                device_id = _config.DeviceId,
                hostname = Environment.MachineName,
                windows_user = GetActiveUserHint(),
                client_version = ClientVersion,
                stage,
                url,
                method,
                content_type = contentType,
            });

            using var resp = await _http.SendAsync(req, ct);
            if (!resp.IsSuccessStatusCode)
            {
                LastCallSucceeded = false;
                LastError = $"Admin API returned HTTP {(int)resp.StatusCode}";
                return null;
            }

            var decision = await resp.Content.ReadFromJsonAsync<CheckDecision>(_jsonOpts, ct);
            LastCallSucceeded = decision != null;
            LastError = decision != null ? "" : "Invalid JSON response from Admin API";
            return decision;
        }
        catch (Exception ex)
        {
            LastCallSucceeded = false;
            LastError = ex.Message;
            return null;
        }
    }

    public async Task<HeartbeatResponse?> HeartbeatAsync(CancellationToken ct, string updateStatus = "")
    {
        var baseUrl = _config.NormalizedAdminUrl;
        if (string.IsNullOrWhiteSpace(baseUrl))
        {
            LastCallSucceeded = false;
            LastError = "Admin URL is not configured.";
            return null;
        }

        try
        {
            using var req = new HttpRequestMessage(HttpMethod.Post, $"{baseUrl}/api/heartbeat.php");
            req.Headers.Add("X-API-Key", _config.ApiKey);
            req.Content = JsonContent.Create(new
            {
                device_id = _config.DeviceId,
                hostname = Environment.MachineName,
                windows_user = GetActiveUserHint(),
                client_version = ClientVersion,
                update_status = updateStatus,
            });

            using var resp = await _http.SendAsync(req, ct);
            if (!resp.IsSuccessStatusCode)
            {
                LastCallSucceeded = false;
                LastError = $"Heartbeat HTTP {(int)resp.StatusCode}";
                return null;
            }

            var hb = await resp.Content.ReadFromJsonAsync<HeartbeatResponse>(_jsonOpts, ct);
            LastCallSucceeded = hb != null && hb.Ok;
            LastError = LastCallSucceeded ? "" : "Heartbeat failed";
            return hb;
        }
        catch (Exception ex)
        {
            LastCallSucceeded = false;
            LastError = ex.Message;
            return null;
        }
    }

    public async Task DownloadUpdateFileAsync(string url, string destPath, CancellationToken ct)
    {
        using var handler = new SocketsHttpHandler
        {
            UseProxy = false,
            AllowAutoRedirect = true,
            ConnectTimeout = TimeSpan.FromSeconds(15),
        };
        using var dlClient = new HttpClient(handler)
        {
            Timeout = TimeSpan.FromMinutes(5),
        };
        using var req = new HttpRequestMessage(HttpMethod.Get, url);
        req.Headers.UserAgent.ParseAdd("Streamline-Client/" + ClientVersion);

        if (Uri.TryCreate(url, UriKind.Absolute, out var uri) &&
            !string.IsNullOrWhiteSpace(_config.AdminHost) &&
            uri.Host.Equals(_config.AdminHost, StringComparison.OrdinalIgnoreCase))
        {
            req.Headers.Add("X-API-Key", _config.ApiKey);
        }

        using var resp = await dlClient.SendAsync(req, HttpCompletionOption.ResponseHeadersRead, ct);
        resp.EnsureSuccessStatusCode();

        await using var src = await resp.Content.ReadAsStreamAsync(ct);
        await using var dst = File.Create(destPath);
        await src.CopyToAsync(dst, ct);
    }

    public async Task<string> ForwardAccessRequestAsync(string rawJsonBody, CancellationToken ct)
    {
        var baseUrl = _config.NormalizedAdminUrl;
        if (string.IsNullOrWhiteSpace(baseUrl))
        {
            return "{\"ok\":false,\"error\":\"Admin server is not configured.\"}";
        }

        try
        {
            using var req = new HttpRequestMessage(HttpMethod.Post, $"{baseUrl}/api/access-request.php");
            req.Headers.Add("X-API-Key", _config.ApiKey);
            req.Content = new StringContent(rawJsonBody, Encoding.UTF8, "application/json");

            using var resp = await _http.SendAsync(req, ct);
            return await resp.Content.ReadAsStringAsync(ct);
        }
        catch (Exception ex)
        {
            return JsonSerializer.Serialize(new { ok = false, error = "Unable to reach admin server: " + ex.Message });
        }
    }

    private static string GetActiveUserHint()
    {
        try
        {
            var u = Environment.UserName;
            return string.Equals(u, "SYSTEM", StringComparison.OrdinalIgnoreCase) ? "" : u;
        }
        catch
        {
            return "";
        }
    }

    public void Dispose() => _http.Dispose();
}
