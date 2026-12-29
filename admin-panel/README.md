# Streamline Remote Admin Panel (Web App)

The Streamline Remote Admin Panel is a lightweight, self-hosted PHP web application that controls what URLs and content types are allowed or blocked across all connected Windows 11 Streamline clients.

For a complete walkthrough of every admin screen—including how to allow/block URLs, manage default categories, customize the block page, handle access requests, and pull updates from GitHub—see **[`ADMIN-GUIDE.md`](ADMIN-GUIDE.md)**.

## Requirements

- PHP 8.0 or newer
- `pdo_sqlite` extension (enabled by default on most PHP web hosts)
- Writable `data/` directory (the SQLite database is created automatically on first visit — no MySQL setup needed)

## Installation

1. Upload the entire `admin-panel/` folder to your web host (for example, `https://yourdomain.com/streamline/`).
2. Make sure the `data/` folder and `assets/uploads/` folder are writable by PHP (typically `755` or `775`).
3. Open your URL in a browser.
4. Sign in with the default credentials:
   - **Username:** `admin`
   - **Password:** `Streamline2026!`
5. Go to **Settings** immediately to:
   - Change the admin password.
   - Set your **Admin Notification Email** (and optional SMTP server) so **Request Access** submissions email you.

> Note: `.htaccess` files are included to block direct web access to `data/` and `includes/` on Apache hosts. If you use Nginx or IIS, deny direct HTTP access to `/data/` and `/includes/`.

## Features

- **Dashboard**: 24-hour request/block totals, active rules, connected devices, recent blocks, and quick global toggles for **Default Policy** (Blacklist vs. Whitelist mode) and **Offline Behavior** (Block vs. Allow if the admin panel is unreachable).
- **URL Rules**: Pre-loaded with 8 categorized URL block lists (**Adult & Explicit Content**, **Proxy & VPN Bypass**, and **File Sharing & Torrents** enabled by default; **Gambling & Betting**, **Social Networking**, **Video & Entertainment Streaming**, **Gaming**, and **Dating** ready to turn on with one click). Also supports custom allow/block rules by **Domain & Subdomains**, **Wildcard**, **Exact URL**, or **Regex**, globally or per PC. Allow rules override block rules.
- **Content-Type Rules**: Pre-loaded with 9 toggleable content filter categories (**Videos & Streaming**, **Audio & Music Streams**, **Images**, **Executables & Installers**, **Archives**, **PDF Documents**, **Binary Downloads**, **Active Scripts**, and **Legacy Plugins** — all off by default so you can turn on only what you need) plus custom MIME rules.
- **Block Page Editor**: Customize the block page wording, colors, logo, support link, visible details, or switch to full custom HTML with live preview. Changes take effect immediately on all Windows 11 clients.
- **Access Requests**: When a user clicks **Request Access** on the block page, Streamline emails the admin and logs the request here with one-click **Allow All**, **Allow PC**, or **Dismiss** buttons.
- **Devices**: Auto-registers every Windows 11 PC running Streamline. Per-device controls let you set **Active Filtering**, **Bypass (Unfiltered)**, or **Pause Internet (Block All)**, plus per-device policy overrides.
- **Request Logs**: Searchable log of allowed and blocked requests with one-click **Allow Domain**, **Block Domain**, and **Block MIME** actions.

## Client API Endpoints

All endpoints authenticate with the `X-API-Key` header (configured in **Settings** and displayed on **Devices**):

- `POST /api/check.php` — Real-time URL (`stage: "request"`) and Content-Type (`stage: "response"`) evaluation. Returns `allow`, `reason`, `rule`, `check_response`, `offline_mode`, `bypass_hosts`, and `block_html` (when blocked).
- `POST /api/heartbeat.php` — Periodic device check-in and offline block page sync.
- `POST /api/access-request.php` — Records a user's **Request Access** submission and sends the admin notification email.
