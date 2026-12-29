using System.Net;
using System.Runtime.Versioning;
using System.Text;
using System.Text.RegularExpressions;
using Microsoft.Extensions.Hosting;
using Microsoft.Extensions.Logging;
using Titanium.Web.Proxy;
using Titanium.Web.Proxy.EventArguments;
using Titanium.Web.Proxy.Http;
using Titanium.Web.Proxy.Models;

namespace Streamline.Service;

[SupportedOSPlatform("windows")]
public sealed class FilterProxyHost : BackgroundService
{
    private readonly ILogger<FilterProxyHost> _logger;
    private readonly StreamlineConfig _config;
    private readonly AdminApiClient _api;
    private readonly ClientUpdater _updater;
    private ProxyServer? _proxyServer;
    private ExplicitProxyEndPoint? _endPoint;

    private volatile string _offlineMode;
    private volatile string[] _bypassHosts = Array.Empty<string>();
    private volatile string _offlineBlockHtml = DefaultOfflineBlockHtml;

    public FilterProxyHost(ILogger<FilterProxyHost> logger)
    {
        _logger = logger;
        _config = StreamlineConfig.LoadOrCreate();
        _offlineMode = _config.OfflineMode;
        _api = new AdminApiClient(_config);
        _updater = new ClientUpdater(_api, _logger);

        if (File.Exists(StreamlineConfig.OfflineBlockPath))
        {
            try { _offlineBlockHtml = File.ReadAllText(StreamlineConfig.OfflineBlockPath); }
            catch { }
        }
    }

    protected override async Task ExecuteAsync(CancellationToken stoppingToken)
    {
        _logger.LogInformation("Starting Streamline Internet Filter service on port {Port}", _config.ProxyPort);

        _proxyServer = new ProxyServer(userTrustRootCertificate: false);
        CertSetup.EnsureAndTrustRootCertificate(_proxyServer);

        _proxyServer.BeforeRequest += OnBeforeRequest;
        _proxyServer.BeforeResponse += OnBeforeResponse;
        _proxyServer.ServerCertificateValidationCallback += OnCertificateValidation;

        _endPoint = new ExplicitProxyEndPoint(IPAddress.Loopback, _config.ProxyPort, decryptSsl: true);
        _endPoint.BeforeTunnelConnectRequest += OnBeforeTunnelConnectRequest;

        _proxyServer.AddEndPoint(_endPoint);
        _proxyServer.Start();

        WindowsProxyManager.EnableSystemProxy(_config.ProxyPort, _config.AdminHost);

        // Initial heartbeat
        await SyncHeartbeatAsync(stoppingToken);
        WriteStatus(running: true);

        // Background loop: enforce system proxy every 15s and sync heartbeat every 60s
        int ticks = 0;
        try
        {
            while (!stoppingToken.IsCancellationRequested)
            {
                await Task.Delay(TimeSpan.FromSeconds(15), stoppingToken);
                WindowsProxyManager.EnableSystemProxy(_config.ProxyPort, _config.AdminHost);
                ticks++;
                if (ticks >= 4)
                {
                    ticks = 0;
                    await SyncHeartbeatAsync(stoppingToken);
                }
                WriteStatus(running: true);
            }
        }
        catch (OperationCanceledException)
        {
            // Normal shutdown
        }
        finally
        {
            ShutdownProxy();
        }
    }

    private void ShutdownProxy()
    {
        try
        {
            WindowsProxyManager.DisableSystemProxy();
            if (_endPoint != null)
            {
                _endPoint.BeforeTunnelConnectRequest -= OnBeforeTunnelConnectRequest;
            }
            if (_proxyServer != null)
            {
                _proxyServer.BeforeRequest -= OnBeforeRequest;
                _proxyServer.BeforeResponse -= OnBeforeResponse;
                _proxyServer.ServerCertificateValidationCallback -= OnCertificateValidation;
                if (_proxyServer.ProxyRunning)
                {
                    _proxyServer.Stop();
                }
                _proxyServer.Dispose();
            }
        }
        catch (Exception ex)
        {
            _logger.LogWarning(ex, "Error during proxy shutdown");
        }
        WriteStatus(running: false);
    }

    private Task OnCertificateValidation(object sender, CertificateValidationEventArgs e)
    {
        if (e.SslPolicyErrors == System.Net.Security.SslPolicyErrors.None)
        {
            e.IsValid = true;
        }
        return Task.CompletedTask;
    }

    private Task OnBeforeTunnelConnectRequest(object sender, TunnelConnectSessionEventArgs e)
    {
        var host = e.HttpClient.Request.RequestUri.Host.ToLowerInvariant();
        if (IsBypassedHost(host))
        {
            e.DecryptSsl = false;
        }
        return Task.CompletedTask;
    }

    private async Task OnBeforeRequest(object sender, SessionEventArgs e)
    {
        try
        {
            var req = e.HttpClient.Request;
            var uri = req.RequestUri;
            var host = uri.Host.ToLowerInvariant();

            // Intercept "Request Access" submission from the Streamline Block Page
            if (req.Method.Equals("POST", StringComparison.OrdinalIgnoreCase) &&
                uri.AbsolutePath.Equals("/__streamline__/request-access", StringComparison.OrdinalIgnoreCase))
            {
                var bodyStr = await e.GetRequestBodyAsString();
                var respJson = await _api.ForwardAccessRequestAsync(bodyStr, CancellationToken.None);
                var jsonHeaders = new Dictionary<string, HttpHeader>
                {
                    ["Content-Type"] = new HttpHeader("Content-Type", "application/json; charset=utf-8"),
                    ["Cache-Control"] = new HttpHeader("Cache-Control", "no-store"),
                };
                e.Ok(respJson, jsonHeaders);
                return;
            }

            if (IsBypassedHost(host))
            {
                return;
            }

            var decision = await _api.CheckAsync(
                stage: "request",
                url: uri.AbsoluteUri,
                method: req.Method,
                contentType: "",
                ct: CancellationToken.None);

            if (decision == null)
            {
                // Admin server unreachable -> follow configured offline mode
                if (string.Equals(_offlineMode, "block", StringComparison.OrdinalIgnoreCase))
                {
                    var html = _offlineBlockHtml.Replace("{{URL}}", WebUtility.HtmlEncode(uri.AbsoluteUri));
                    SendBlockResponse(e, html);
                }
                return;
            }

            ApplySyncedSettings(decision.OfflineMode, decision.BypassHosts);

            if (!decision.Allow)
            {
                var html = string.IsNullOrWhiteSpace(decision.BlockHtml)
                    ? _offlineBlockHtml.Replace("{{URL}}", WebUtility.HtmlEncode(uri.AbsoluteUri))
                    : decision.BlockHtml;
                SendBlockResponse(e, html);
                return;
            }

            e.UserData = decision.CheckResponse;
        }
        catch (Exception ex)
        {
            _logger.LogWarning(ex, "Error in OnBeforeRequest");
        }
    }

    private async Task OnBeforeResponse(object sender, SessionEventArgs e)
    {
        try
        {
            if (e.UserData is not bool checkResponse || !checkResponse)
            {
                return;
            }

            var uri = e.HttpClient.Request.RequestUri;
            var host = uri.Host.ToLowerInvariant();
            if (IsBypassedHost(host))
            {
                return;
            }

            var ct = e.HttpClient.Response.ContentType ?? "";
            if (string.IsNullOrWhiteSpace(ct))
            {
                return;
            }

            var decision = await _api.CheckAsync(
                stage: "response",
                url: uri.AbsoluteUri,
                method: e.HttpClient.Request.Method,
                contentType: ct,
                ct: CancellationToken.None);

            if (decision == null)
            {
                if (string.Equals(_offlineMode, "block", StringComparison.OrdinalIgnoreCase))
                {
                    ReplaceWithBlockResponse(e, _offlineBlockHtml.Replace("{{URL}}", WebUtility.HtmlEncode(uri.AbsoluteUri)));
                }
                return;
            }

            if (!decision.Allow)
            {
                var html = string.IsNullOrWhiteSpace(decision.BlockHtml)
                    ? _offlineBlockHtml.Replace("{{URL}}", WebUtility.HtmlEncode(uri.AbsoluteUri))
                    : decision.BlockHtml;
                ReplaceWithBlockResponse(e, html);
            }
        }
        catch (Exception ex)
        {
            _logger.LogWarning(ex, "Error in OnBeforeResponse");
        }
    }

    private static void SendBlockResponse(SessionEventArgs e, string html)
    {
        var headers = new Dictionary<string, HttpHeader>
        {
            ["Content-Type"] = new HttpHeader("Content-Type", "text/html; charset=utf-8"),
            ["Cache-Control"] = new HttpHeader("Cache-Control", "no-store, no-cache, must-revalidate"),
            ["Pragma"] = new HttpHeader("Pragma", "no-cache"),
            ["X-Streamline-Blocked"] = new HttpHeader("X-Streamline-Blocked", "1"),
        };
        e.GenericResponse(Encoding.UTF8.GetBytes(html), HttpStatusCode.Forbidden, headers);
    }

    private static void ReplaceWithBlockResponse(SessionEventArgs e, string html)
    {
        var resp = e.HttpClient.Response;
        resp.StatusCode = 403;
        resp.StatusDescription = "Forbidden";
        resp.Headers.RemoveHeader("Content-Encoding");
        resp.Headers.RemoveHeader("Transfer-Encoding");
        resp.Headers.RemoveHeader("Content-Security-Policy");
        resp.Headers.RemoveHeader("Content-Disposition");
        resp.Headers.RemoveHeader("Cache-Control");
        resp.Headers.AddHeader("Cache-Control", "no-store, no-cache, must-revalidate");
        resp.Headers.AddHeader("X-Streamline-Blocked", "1");
        resp.Headers.RemoveHeader("Content-Type");
        resp.Headers.AddHeader("Content-Type", "text/html; charset=utf-8");
        e.SetResponseBodyString(html);
    }

    private async Task SyncHeartbeatAsync(CancellationToken ct)
    {
        var hb = await _api.HeartbeatAsync(ct);
        if (hb != null && hb.Ok)
        {
            ApplySyncedSettings(hb.OfflineMode, hb.BypassHosts);
            if (!string.IsNullOrWhiteSpace(hb.OfflineBlockHtml))
            {
                _offlineBlockHtml = hb.OfflineBlockHtml;
                try { File.WriteAllText(StreamlineConfig.OfflineBlockPath, hb.OfflineBlockHtml); }
                catch { }
            }
            if (hb.Update is { Available: true } && !string.IsNullOrWhiteSpace(hb.Update.DownloadUrl))
            {
                _updater.TryStartUpdate(hb.Update);
            }
        }
    }

    private void ApplySyncedSettings(string? offlineMode, List<string>? bypassHosts)
    {
        if (!string.IsNullOrWhiteSpace(offlineMode))
        {
            _offlineMode = offlineMode;
        }
        if (bypassHosts != null)
        {
            _bypassHosts = bypassHosts.Where(h => !string.IsNullOrWhiteSpace(h)).Select(h => h.Trim().ToLowerInvariant()).ToArray();
        }
    }

    private bool IsBypassedHost(string host)
    {
        if (string.IsNullOrWhiteSpace(host)) return true;
        if (host == "localhost" || host == "127.0.0.1" || host == "::1") return true;
        if (!string.IsNullOrWhiteSpace(_config.AdminHost) && host == _config.AdminHost) return true;

        foreach (var pat in _bypassHosts)
        {
            if (pat == host) return true;
            if (pat.StartsWith("*."))
            {
                var suffix = pat[1..]; // ".example.com"
                if (host.EndsWith(suffix, StringComparison.OrdinalIgnoreCase) ||
                    host.Equals(pat[2..], StringComparison.OrdinalIgnoreCase))
                {
                    return true;
                }
            }
            else if (pat.Contains('*'))
            {
                var rx = "^" + Regex.Escape(pat).Replace("\\*", ".*") + "$";
                if (Regex.IsMatch(host, rx, RegexOptions.IgnoreCase)) return true;
            }
        }
        return false;
    }

    private void WriteStatus(bool running)
    {
        new ServiceStatusSnapshot
        {
            Running = running,
            AdminConnected = _api.LastCallSucceeded,
            LastError = _api.LastError,
            AdminUrl = _config.NormalizedAdminUrl,
            DeviceId = _config.DeviceId,
            Hostname = Environment.MachineName,
            ProxyPort = _config.ProxyPort,
            OfflineMode = _offlineMode,
            UpdatedUtc = DateTime.UtcNow,
        }.Write();
    }

    public override void Dispose()
    {
        _api.Dispose();
        base.Dispose();
    }

    private const string DefaultOfflineBlockHtml = """
<!DOCTYPE html>
<html lang="en">
<head><meta charset="UTF-8"><title>You Are Protected! — Streamline</title>
<style>
body{font-family:Segoe UI,Arial,sans-serif;background:#f8f9fa;color:#1f2937;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;padding:24px;}
.card{background:#fff;border:3.5px solid #139e0e;border-radius:10px;max-width:500px;width:100%;padding:32px;text-align:center;box-shadow:0 8px 24px rgba(0,0,0,.08);}
.url{background:#f1f3f5;padding:10px 12px;border-radius:6px;font-family:monospace;font-size:13px;word-break:break-all;margin:16px 0;}
</style></head>
<body><div class="card">
<h2>You Are Protected!</h2>
<p><strong>Content filtering has stopped access to this web page:</strong></p>
<div class="url">{{URL}}</div>
<p>Streamline could not reach the remote administration server and is currently in Offline Protection Mode.</p>
</div></body></html>
""";
}
