using System.Runtime.Versioning;
using System.Security.Cryptography.X509Certificates;
using Titanium.Web.Proxy;

namespace Streamline.Service;

[SupportedOSPlatform("windows")]
public static class CertSetup
{
    public const string RootCertName = "Streamline Root CA";
    public const string RootCertIssuer = "Streamline Internet Filter";

    public static void EnsureAndTrustRootCertificate(ProxyServer? existingProxy = null)
    {
        Directory.CreateDirectory(StreamlineConfig.DataDir);
        var proxy = existingProxy ?? new ProxyServer(userTrustRootCertificate: false);
        try
        {
            proxy.CertificateManager.PfxFilePath = StreamlineConfig.CertPath;
            proxy.CertificateManager.RootCertificateName = RootCertName;
            proxy.CertificateManager.RootCertificateIssuerName = RootCertIssuer;
            proxy.CertificateManager.EnsureRootCertificate();
            proxy.CertificateManager.TrustRootCertificate(machineTrusted: true);
        }
        finally
        {
            if (existingProxy == null)
            {
                proxy.Dispose();
            }
        }
    }

    public static void RemoveRootCertificate()
    {
        try
        {
            using var store = new X509Store(StoreName.Root, StoreLocation.LocalMachine);
            store.Open(OpenFlags.ReadWrite);
            var certs = store.Certificates.Find(X509FindType.FindBySubjectName, RootCertName, validOnly: false);
            foreach (var cert in certs)
            {
                store.Remove(cert);
            }
            store.Close();
        }
        catch { }

        try
        {
            if (File.Exists(StreamlineConfig.CertPath))
                File.Delete(StreamlineConfig.CertPath);
        }
        catch { }
    }
}
