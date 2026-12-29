using System.Runtime.Versioning;
using Microsoft.Extensions.DependencyInjection;
using Microsoft.Extensions.Hosting;
using Streamline.Service;

[assembly: SupportedOSPlatform("windows")]

// Handle installer & configuration CLI flags
if (args.Length > 0)
{
    var cmd = args[0].ToLowerInvariant();
    if (cmd == "--install-cert")
    {
        CertSetup.EnsureAndTrustRootCertificate();
        Console.WriteLine("Streamline Root CA installed and trusted.");
        return 0;
    }
    if (cmd == "--uninstall-cert")
    {
        WindowsProxyManager.DisableSystemProxy();
        CertSetup.RemoveRootCertificate();
        Console.WriteLine("Streamline proxy disabled and Root CA removed.");
        return 0;
    }
    if (cmd == "--write-config" && args.Length >= 3)
    {
        var cfg = StreamlineConfig.LoadOrCreate();
        cfg.AdminUrl = args[1].Trim().TrimEnd('/');
        cfg.ApiKey = args[2].Trim();
        cfg.Save();
        Console.WriteLine("Streamline configuration saved.");
        return 0;
    }
}

var builder = Host.CreateApplicationBuilder(args);
builder.Services.AddWindowsService(options =>
{
    options.ServiceName = "StreamlineFilterService";
});
builder.Services.AddHostedService<FilterProxyHost>();

var host = builder.Build();
await host.RunAsync();
return 0;
