using System.Diagnostics;

namespace Streamline.Tray;

public sealed class TrayContext : ApplicationContext
{
    private readonly NotifyIcon _trayIcon;
    private readonly System.Windows.Forms.Timer _refreshTimer;
    private StatusForm? _statusForm;

    public TrayContext()
    {
        var menu = new ContextMenuStrip();
        menu.Items.Add("Streamline Status...", null, (_, _) => ShowStatus());
        menu.Items.Add("Configure Server & API Key...", null, (_, _) => ShowConfig());
        menu.Items.Add("Open Admin Panel", null, (_, _) => OpenAdminPanel());
        menu.Items.Add(new ToolStripSeparator());
        menu.Items.Add("Hide Tray Icon", null, (_, _) => ExitThread());

        _trayIcon = new NotifyIcon
        {
            Icon = Program.LoadAppIcon(),
            Text = "Streamline Internet Filter",
            ContextMenuStrip = menu,
            Visible = true,
        };
        _trayIcon.DoubleClick += (_, _) => ShowStatus();

        _refreshTimer = new System.Windows.Forms.Timer { Interval = 10000 };
        _refreshTimer.Tick += (_, _) => UpdateTooltip();
        _refreshTimer.Start();
        UpdateTooltip();
    }

    private void UpdateTooltip()
    {
        var st = Program.ReadStatus();
        var fresh = st.Running && (DateTime.UtcNow - st.UpdatedUtc).TotalSeconds < 60;
        var text = fresh
            ? (st.AdminConnected ? "Streamline — Protected (Connected)" : "Streamline — Protected (Admin Unreachable)")
            : "Streamline — Service Not Running";
        _trayIcon.Text = text.Length > 63 ? text[..63] : text;
    }

    private void ShowStatus()
    {
        if (_statusForm == null || _statusForm.IsDisposed)
        {
            _statusForm = new StatusForm(ShowConfig, OpenAdminPanel);
            _statusForm.Show();
        }
        else
        {
            _statusForm.RefreshData();
            _statusForm.BringToFront();
            _statusForm.Activate();
        }
    }

    private void ShowConfig()
    {
        using var form = new ConfigForm();
        if (form.ShowDialog() == DialogResult.OK)
        {
            _statusForm?.RefreshData();
            UpdateTooltip();
        }
    }

    private void OpenAdminPanel()
    {
        var st = Program.ReadStatus();
        if (string.IsNullOrWhiteSpace(st.AdminUrl))
        {
            MessageBox.Show("Admin Panel URL is not configured yet.", "Streamline", MessageBoxButtons.OK, MessageBoxIcon.Information);
            return;
        }
        try
        {
            Process.Start(new ProcessStartInfo(st.AdminUrl) { UseShellExecute = true });
        }
        catch (Exception ex)
        {
            MessageBox.Show("Could not open browser: " + ex.Message, "Streamline", MessageBoxButtons.OK, MessageBoxIcon.Error);
        }
    }

    protected override void ExitThreadCore()
    {
        _refreshTimer.Stop();
        _trayIcon.Visible = false;
        _trayIcon.Dispose();
        base.ExitThreadCore();
    }
}
