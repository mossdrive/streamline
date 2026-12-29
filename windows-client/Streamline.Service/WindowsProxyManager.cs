using System.Runtime.InteropServices;
using System.Runtime.Versioning;
using Microsoft.Win32;

namespace Streamline.Service;

[SupportedOSPlatform("windows")]
public static class WindowsProxyManager
{
    private const string InternetSettingsSubKey = @"Software\Microsoft\Windows\CurrentVersion\Internet Settings";
    private const int INTERNET_OPTION_SETTINGS_CHANGED = 39;
    private const int INTERNET_OPTION_REFRESH = 37;

    [DllImport("wininet.dll", SetLastError = true)]
    private static extern bool InternetSetOption(IntPtr hInternet, int dwOption, IntPtr lpBuffer, int dwBufferLength);

    /// <summary>
    /// Enables the local Streamline proxy across all loaded user hives (works from LocalSystem Windows Service).
    /// </summary>
    public static void EnableSystemProxy(int port, string adminHost)
    {
        var proxyServer = $"127.0.0.1:{port}";
        var bypass = string.IsNullOrWhiteSpace(adminHost)
            ? "localhost;127.0.0.1;<local>"
            : $"localhost;127.0.0.1;{adminHost};<local>";

        ApplyToAllUserHives(key =>
        {
            key.SetValue("ProxyEnable", 1, RegistryValueKind.DWord);
            key.SetValue("ProxyServer", proxyServer, RegistryValueKind.String);
            key.SetValue("ProxyOverride", bypass, RegistryValueKind.String);
        });

        NotifyWinInet();
    }

    /// <summary>
    /// Cleanly disables the proxy on service stop or uninstall so internet access is restored.
    /// </summary>
    public static void DisableSystemProxy()
    {
        ApplyToAllUserHives(key =>
        {
            key.SetValue("ProxyEnable", 0, RegistryValueKind.DWord);
        });

        NotifyWinInet();
    }

    private static void ApplyToAllUserHives(Action<RegistryKey> apply)
    {
        // Current user (covers interactive runs)
        try
        {
            using var hkcu = Registry.CurrentUser.OpenSubKey(InternetSettingsSubKey, writable: true);
            if (hkcu != null) apply(hkcu);
        }
        catch { }

        // All loaded user SIDs in HKEY_USERS (covers LocalSystem service applying to logged-in Windows 11 users)
        try
        {
            foreach (var sid in Registry.Users.GetSubKeyNames())
            {
                if (sid.EndsWith("_Classes", StringComparison.OrdinalIgnoreCase)) continue;
                if (sid.Equals(".DEFAULT", StringComparison.OrdinalIgnoreCase)) continue;
                if (!sid.StartsWith("S-1-5-21-", StringComparison.OrdinalIgnoreCase)) continue;

                try
                {
                    using var userKey = Registry.Users.OpenSubKey($@"{sid}\{InternetSettingsSubKey}", writable: true);
                    if (userKey != null) apply(userKey);
                }
                catch { }
            }
        }
        catch { }
    }

    private static void NotifyWinInet()
    {
        try
        {
            InternetSetOption(IntPtr.Zero, INTERNET_OPTION_SETTINGS_CHANGED, IntPtr.Zero, 0);
            InternetSetOption(IntPtr.Zero, INTERNET_OPTION_REFRESH, IntPtr.Zero, 0);
        }
        catch { }
    }
}
