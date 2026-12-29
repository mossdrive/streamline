# Streamline Internet Filter

Streamline is a real-time URL and Content-Type internet filter for Windows 11 controlled by a remote PHP admin panel.

Every HTTP and HTTPS request made on a protected Windows 11 PC is checked in real time against the remote admin console, which decides whether to allow or block the request and serves a customizable block page with an integrated **Request Access** workflow.

## Project Structure

- `admin-panel/` — Remote PHP + SQLite admin dashboard and real-time filtering API. See [`admin-panel/README.md`](admin-panel/README.md).
- `windows-client/` — Windows 11 client source code (.NET 8):
  - `Streamline.Service/` — Background Windows Service (`StreamlineFilterService`) running the local HTTP/HTTPS filtering proxy.
  - `Streamline.Tray/` — Lightweight Windows system tray status & configuration app (`Streamline.exe`).
- `installer/` — NSIS installer script (`streamline.nsi`) that builds `StreamlineSetup.exe`. See [`installer/README.md`](installer/README.md).
- `assets/` — Streamline application and installer icon (`streamline.ico`).

## Quick Start

1. **Deploy the Remote Admin Panel**: Upload the `admin-panel/` folder to your PHP web host (see [`admin-panel/README.md`](admin-panel/README.md)).
2. **Sign in & Copy Credentials**: Open your admin panel URL, sign in (`admin` / `Streamline2026!`), change your password in **Settings**, and copy the **Admin Panel URL** and **API Key** from the **Devices** page.
3. **Install on Windows 11**: Run `StreamlineSetup.exe` as Administrator on each Windows 11 PC and paste your Admin Panel URL and API Key during setup (see [`installer/README.md`](installer/README.md)).
