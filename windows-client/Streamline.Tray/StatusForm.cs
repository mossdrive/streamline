namespace Streamline.Tray;

public sealed class StatusForm : Form
{
    private readonly Label _lblService = new();
    private readonly Label _lblAdmin = new();
    private readonly Label _lblUrl = new();
    private readonly Label _lblDevice = new();
    private readonly Label _lblOffline = new();
    private readonly System.Windows.Forms.Timer _timer = new() { Interval = 5000 };

    public StatusForm(Action onConfigure, Action onOpenAdmin)
    {
        Text = "Streamline Internet Filter";
        try { Icon = Program.LoadAppIcon(); } catch { }
        FormBorderStyle = FormBorderStyle.FixedDialog;
        MaximizeBox = false;
        StartPosition = FormStartPosition.CenterScreen;
        ClientSize = new Size(460, 290);
        BackColor = Color.White;
        Font = new Font("Segoe UI", 9.5f);

        var header = new Label
        {
            Text = "Streamline Protection Status",
            Font = new Font("Segoe UI", 13f, FontStyle.Bold),
            ForeColor = Color.FromArgb(15, 23, 42),
            Location = new Point(22, 18),
            AutoSize = true,
        };
        Controls.Add(header);

        int y = 58;
        AddRow("Filter Service:", _lblService, ref y);
        AddRow("Admin Console:", _lblAdmin, ref y);
        AddRow("Admin URL:", _lblUrl, ref y);
        AddRow("Device ID:", _lblDevice, ref y);
        AddRow("Offline Policy:", _lblOffline, ref y);

        var btnConfig = new Button
        {
            Text = "Configure Server...",
            Location = new Point(22, 234),
            Size = new Size(145, 34),
            BackColor = Color.FromArgb(29, 78, 216),
            ForeColor = Color.White,
            FlatStyle = FlatStyle.Flat,
        };
        btnConfig.FlatAppearance.BorderSize = 0;
        btnConfig.Click += (_, _) => onConfigure();

        var btnOpen = new Button
        {
            Text = "Open Admin Panel",
            Location = new Point(178, 234),
            Size = new Size(145, 34),
            BackColor = Color.FromArgb(226, 232, 240),
            ForeColor = Color.FromArgb(15, 23, 42),
            FlatStyle = FlatStyle.Flat,
        };
        btnOpen.FlatAppearance.BorderSize = 0;
        btnOpen.Click += (_, _) => onOpenAdmin();

        var btnClose = new Button
        {
            Text = "Close",
            Location = new Point(358, 234),
            Size = new Size(80, 34),
            FlatStyle = FlatStyle.Flat,
        };
        btnClose.Click += (_, _) => Close();

        Controls.AddRange(new Control[] { btnConfig, btnOpen, btnClose });

        _timer.Tick += (_, _) => RefreshData();
        _timer.Start();
        FormClosed += (_, _) => _timer.Stop();

        RefreshData();
    }

    private void AddRow(string labelText, Label valueLabel, ref int y)
    {
        var lbl = new Label
        {
            Text = labelText,
            Font = new Font("Segoe UI", 9.5f, FontStyle.Bold),
            ForeColor = Color.FromArgb(100, 116, 139),
            Location = new Point(22, y),
            Size = new Size(115, 24),
        };
        valueLabel.Location = new Point(142, y);
        valueLabel.Size = new Size(296, 24);
        valueLabel.AutoEllipsis = true;
        Controls.Add(lbl);
        Controls.Add(valueLabel);
        y += 32;
    }

    public void RefreshData()
    {
        var st = Program.ReadStatus();
        var fresh = st.Running && (DateTime.UtcNow - st.UpdatedUtc).TotalSeconds < 60;

        _lblService.Text = fresh ? $"Active (Local Proxy 127.0.0.1:{st.ProxyPort})" : "Stopped";
        _lblService.ForeColor = fresh ? Color.FromArgb(22, 163, 74) : Color.FromArgb(220, 38, 38);

        _lblAdmin.Text = fresh && st.AdminConnected
            ? "Connected"
            : (string.IsNullOrWhiteSpace(st.LastError) ? "Not Connected" : $"Unreachable ({st.LastError})");
        _lblAdmin.ForeColor = fresh && st.AdminConnected ? Color.FromArgb(22, 163, 74) : Color.FromArgb(217, 119, 6);

        _lblUrl.Text = string.IsNullOrWhiteSpace(st.AdminUrl) ? "(Not Configured)" : st.AdminUrl;
        _lblDevice.Text = $"{st.Hostname} ({st.DeviceId})";
        _lblOffline.Text = string.Equals(st.OfflineMode, "block", StringComparison.OrdinalIgnoreCase)
            ? "Block traffic if admin unreachable"
            : "Allow traffic if admin unreachable";
    }
}
