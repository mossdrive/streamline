# Streamline Admin Help Guide

Complete administration reference for the **Streamline Internet Filter** remote web console.

---

## 1. First-Time Setup & Connecting Windows 11 PCs

1. Open your Streamline Admin Panel URL in a browser and sign in with the default credentials:
   - **Username:** `admin`
   - **Password:** `Streamline2026!`
2. Go to **Settings**:
   - Under **Change Admin Password**, set a strong password.
   - Under **Request Access Email Notifications**, enter your **Admin Notification Email** (and SMTP settings if your host requires SMTP), click **Save Email Settings**, and click **Send Test Email** to confirm delivery.
3. Go to **Devices** and copy:
   - **Admin Panel URL** (e.g. `https://yourdomain.com/streamline`)
   - **API Key**
4. Run **`StreamlineSetup.exe`** as Administrator on each Windows 11 PC and paste those two values into the setup wizard.
5. Once installation finishes, the PC will automatically appear under **Devices**.

---

## 2. Global Filter Policy (Dashboard & Settings)

- **Default Policy** (applies when no URL rule matches):
  - **Allow all except blocked (Blacklist Mode):** Normal browsing is allowed everywhere except blocked sites and content types. Recommended for most setups.
  - **Block all except allowed (Whitelist Mode):** Blocks the entire internet except domains you explicitly add as **Allow** rules.
- **If Admin Panel is Unreachable (Offline Behavior):**
  - **Block web traffic (Strict / Fail-Closed):** Blocks web access if the PC cannot reach your admin server.
  - **Allow web traffic (Fail-Open):** Allows web access to continue if your web host is temporarily unreachable.

---

## 3. Allowing & Blocking Websites (URL Rules)

### One-Click Category Lists
The top of **URL Rules** displays 8 pre-loaded categories of websites:
- **Enabled by default:** *Adult & Explicit Content*, *Proxy & VPN Bypass*, *File Sharing & Torrents*
- **Off by default (1-click Turn On):** *Gambling & Betting*, *Social Networking*, *Video & Entertainment Streaming*, *Gaming*, *Dating*

Click **Turn On** or **Turn Off** to toggle an entire category, or click **View List** to disable or remove individual domains inside a category. Click **Restore Missing Defaults** anytime to re-add any deleted default rules.

### How to Allow a Website or URL
1. Under **Add Custom URL / Domain Rule**, set **Action** to **Allow**.
2. Choose the **Match Type**:
   - **Domain & Subdomains** *(recommended)*: Enter `example.com` to allow `example.com`, `www.example.com`, and all subdomains/pages.
   - **Wildcard**: Use `*` to match partial URLs (e.g. `*youtube.com/embed/*`).
   - **Exact URL**: Matches one exact web address only.
   - **Regex**: Advanced regular expression pattern matching.
3. Set **Applies To** to **All Devices (Global)** or a single PC.
4. *(Optional)* Check **"For Allow rules: also bypass Content-Type filtering on matching URLs"** if you want that trusted site to play videos or download files even when those content types are blocked globally.
5. Click **Add URL Rule**.

### How Rule Priority Works
1. **Per-device rules** take precedence over **global rules**.
2. **Allow rules** always take precedence over **Block rules**.
   - *Example 1 (Blacklist Mode):* Block `facebook.com` globally, then add an **Allow** rule for `developers.facebook.com` (or allow `facebook.com` for one specific PC).
   - *Example 2 (Whitelist Mode):* Set Default Policy to *Block all except allowed*, then add **Allow** rules for `google.com`, `microsoft.com`, and your approved business sites.

---

## 4. Filtering by File / Content Type (Content-Type Rules)

Streamline inspects the HTTP `Content-Type` header returned by websites so you can block media or downloads even on allowed sites.

- **Default Content Filters** (all start **Off** so you can turn on only what you want):
  - *Videos & Streaming*, *Audio & Music Streams*, *Images*, *Executables & Installers*, *Archives (ZIP/RAR/7z)*, *PDF Documents*, *Binary Downloads*, *Active Scripts (JavaScript)*, and *Legacy Plugins (Flash)*.
- **Important tip:** Keep **Images** and **Active Scripts (JavaScript)** turned **Off** for normal web browsing—almost all modern websites (including Google) depend on scripts and images to load properly.
- **Allow Exceptions:** Add a custom rule with **Action = Allow** to permit a specific MIME type inside a blocked category (for example, block `video/*` and allow `video/webm`).

---

## 5. Customizing the Block Page (Block Page)

- Edit the page title, headings, message text, **Request Access** button text, card border/button/background colors, support link, and logo (default Streamline logo or upload your own PNG/JPG).
- Toggle individual sections on or off (URL box, System Classification, Request Access button, Support link), or switch to **Custom Raw HTML Template** for full HTML control.
- Click **Save Block Page** and review the **Live Preview** on the right. Updates take effect immediately on all Windows 11 PCs without reinstalling.

---

## 6. Reviewing User Requests (Access Requests)

When a user sees the block page and clicks **Request Access**, they can optionally enter their name and a note explaining why they need access. Streamline:
1. Emails the **Admin Notification Email** configured in **Settings**.
2. Logs the request under **Access Requests**.

From **Access Requests**, click:
- **Allow All** — Creates a global Allow rule for that domain across all PCs.
- **Allow PC** — Creates an Allow rule for that domain on the requesting PC only.
- **Dismiss** — Closes the request without allowing the site.

---

## 7. Managing Connected PCs (Devices)

Every Windows 11 PC running Streamline registers automatically under **Devices** and checks in every minute. For any PC you can set:
- **Active Filtering** — Normal URL and Content-Type filtering.
- **Bypass (Unfiltered)** — Temporarily disables filtering for that PC (helpful for troubleshooting or large software downloads).
- **Pause Internet (Block All)** — Immediately blocks all web traffic on that PC.
- **Policy Override** — Put a specific PC in *Default Allow* or *Default Block* mode independently of the global policy.

---

## 8. Investigating Blocks & Quick Actions (Request Logs)

- Filter by **Blocked Only** or **Allowed Only**, or search by URL, domain, device name, or MIME type.
- Click **Allow Domain**, **Block Domain**, or **Block MIME** directly on any log row to create a rule in one click.
- **Troubleshooting Tip:** If a PC is being blocked on normal sites (like `google.com`) and **nothing appears in Request Logs**, the Windows client cannot reach your Admin Panel and is in *Offline Protection Mode*. Double-click the Streamline icon in the Windows system tray to check its connection status, and verify the Admin Panel URL and API Key.

---

## 9. Pulling Updates from GitHub (Settings → Update from GitHub)

You can update the Admin Panel directly from GitHub without re-uploading files manually:
1. Go to **Settings → Update from GitHub**.
2. Verify the **GitHub Repository** (`mossdrive/streamline`), **Branch** (`main`), and **Subfolder** (`admin-panel`). If your repository is private, paste a GitHub Personal Access Token (with `Contents: Read-only` permission) and click **Save GitHub Settings**.
3. Click **Check for Updates** to see the latest commit on GitHub.
4. Click **Pull Latest from GitHub** to download and install the latest files automatically.
   - Your SQLite database (`data/`), rules, devices, settings, and uploaded logos (`assets/uploads/`) are **never overwritten**.

---

## 10. Pushing Updates to Installed Windows Clients (**Settings** & **Devices**)

Windows 11 PCs running Streamline **v1.1.0 or later** can be upgraded remotely right from the Admin Panel:

1. Go to **Settings → Push Update to Installed Windows Clients**.
2. Enter the **Target Client Version** (for example `1.2.0`).
3. Either **Upload Installer** (`StreamlineSetup.exe` or `StreamlineSetup-win11.zip` — the SHA-256 checksum is computed automatically) or paste a **Direct Download URL** (such as a GitHub Release link).
4. Click **Save & Push Update to Outdated PCs** to upgrade any PC running an older version, or **Force Re-Push to All PCs** to reinstall/upgrade every connected PC.
5. To push an update to a single computer, go to **Devices** and click **Push Update** on that PC's row.

Connected PCs check in every 60 seconds, verify the SHA-256 checksum, and silently install the update while preserving their Admin Panel URL and API Key. Progress appears under each PC on the **Devices** page.

---

## 11. Windows 11 Client Tips

- **Check Status / Change Server:** Double-click the **Streamline** icon in the Windows 11 system tray to view connection status, or right-click and choose **Configure Server & API Key...** (requires Administrator permission).
- **Uninstall:** Open **Windows Settings → Apps → Installed Apps → Streamline Internet Filter → Uninstall**. This stops the service, restores Windows proxy settings, and removes the Streamline root certificate cleanly.
