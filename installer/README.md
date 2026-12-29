# Streamline Windows 11 Installer & Client

`StreamlineSetup.exe` is a self-contained Windows 11 (x64) installer for the **Streamline Internet Filter** client. It requires no external runtimes or prerequisites.

## What Gets Installed

- **`C:\Program Files\Streamline\Streamline.Service.exe`** — Background Windows Service (`StreamlineFilterService`, auto-start, auto-restart on failure) that runs a local HTTP/HTTPS filtering proxy on `127.0.0.1:8877`, checks every web request against your remote admin panel, and enforces Windows system proxy settings.
- **`C:\Program Files\Streamline\Streamline.exe`** — System tray status and configuration app (runs automatically at sign-in).
- **Streamline Root CA Certificate** — Generated locally on the PC and installed into Windows' *Trusted Root Certification Authorities* (`LocalMachine\Root`) so HTTPS URLs and `Content-Type` headers can be inspected without browser certificate warnings.
- **Configuration & Status** — Stored in `C:\ProgramData\Streamline\config.json` and `status.json`.

## Installing on Windows 11

1. Run **`StreamlineSetup.exe`** as Administrator (approve the UAC prompt).
2. On the **Remote Admin Console Setup** screen, enter:
   - **Admin Panel URL** (e.g. `https://yourdomain.com/streamline`)
   - **API Key** (copy both from your Admin Panel's **Devices** page)
3. Click **Install**. Setup will automatically:
   - Install and trust the local Streamline HTTPS Root Certificate.
   - Register and start the `StreamlineFilterService` Windows Service.
   - Configure the Windows system proxy and launch the Streamline tray icon.
4. Confirm the PC appears under **Devices** in your remote admin panel.

## Using the System Tray App

- Click or double-click the **Streamline** icon in the Windows 11 notification area to view live protection status, admin connection status, and Device ID.
- Right-click the tray icon to:
  - **Streamline Status...** — View connection details.
  - **Configure Server & API Key...** — Update the Admin Panel URL or API Key (prompts for Administrator elevation and restarts the service).
  - **Open Admin Panel** — Open your remote admin dashboard in the default browser.
  - **Hide Tray Icon** — Hides only the tray icon; the background filtering service continues running.

## Upgrading & Uninstalling

- **Upgrade**: Simply run the newer `StreamlineSetup.exe` — it stops the existing service, updates the binaries, and restarts protection automatically.
- **Uninstall**: Open **Windows Settings → Apps → Installed Apps → Streamline Internet Filter → Uninstall** (or use the Start Menu shortcut). The uninstaller cleanly stops and removes the service, restores Windows proxy settings, and removes the Streamline Root CA certificate.

## Building from Source

Requires **.NET 8 SDK** and **NSIS** (`makensis`):

```bash
dotnet publish windows-client/Streamline.Service/Streamline.Service.csproj -c Release -r win-x64 --self-contained true -o build/win-x64
dotnet publish windows-client/Streamline.Tray/Streamline.Tray.csproj -c Release -r win-x64 --self-contained true -o build/win-x64
makensis installer/streamline.nsi
```

The built installer is written to `dist/StreamlineSetup.exe`.
