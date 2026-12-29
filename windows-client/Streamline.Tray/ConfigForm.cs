namespace Streamline.Tray;

public sealed class ConfigForm : Form
{
    private readonly TextBox _txtUrl = new();
    private readonly TextBox _txtKey = new();

    public ConfigForm()
    {
        Text = "Configure Streamline";
        try { Icon = Program.LoadAppIcon(); } catch { }
        FormBorderStyle = FormBorderStyle.FixedDialog;
        MaximizeBox = false;
        MinimizeBox = false;
        StartPosition = FormStartPosition.CenterParent;
        ClientSize = new Size(460, 220);
        BackColor = Color.White;
        Font = new Font("Segoe UI", 9.5f);

        var (url, key) = Program.ReadConfig();

        var lblUrl = new Label { Text = "Admin Panel URL (e.g. https://yourdomain.com/streamline)", Location = new Point(22, 20), AutoSize = true, Font = new Font("Segoe UI", 9f, FontStyle.Bold) };
        _txtUrl.Location = new Point(22, 44);
        _txtUrl.Size = new Size(414, 26);
        _txtUrl.Text = url;

        var lblKey = new Label { Text = "API Key (from Admin Panel → Devices)", Location = new Point(22, 86), AutoSize = true, Font = new Font("Segoe UI", 9f, FontStyle.Bold) };
        _txtKey.Location = new Point(22, 110);
        _txtKey.Size = new Size(414, 26);
        _txtKey.Text = key;

        var btnSave = new Button
        {
            Text = "Save & Restart Service (Admin)",
            Location = new Point(22, 160),
            Size = new Size(215, 34),
            BackColor = Color.FromArgb(22, 163, 74),
            ForeColor = Color.White,
            FlatStyle = FlatStyle.Flat,
        };
        btnSave.FlatAppearance.BorderSize = 0;
        btnSave.Click += OnSaveClick;

        var btnCancel = new Button
        {
            Text = "Cancel",
            Location = new Point(356, 160),
            Size = new Size(80, 34),
            DialogResult = DialogResult.Cancel,
            FlatStyle = FlatStyle.Flat,
        };

        Controls.AddRange(new Control[] { lblUrl, _txtUrl, lblKey, _txtKey, btnSave, btnCancel });
        AcceptButton = btnSave;
        CancelButton = btnCancel;
    }

    private void OnSaveClick(object? sender, EventArgs e)
    {
        var url = _txtUrl.Text.Trim().TrimEnd('/');
        var key = _txtKey.Text.Trim();
        if (!Uri.TryCreate(url, UriKind.Absolute, out _))
        {
            MessageBox.Show("Please enter a valid Admin Panel URL starting with http:// or https://", "Streamline", MessageBoxButtons.OK, MessageBoxIcon.Warning);
            return;
        }
        if (string.IsNullOrWhiteSpace(key))
        {
            MessageBox.Show("Please enter the API Key from your Streamline Admin Panel.", "Streamline", MessageBoxButtons.OK, MessageBoxIcon.Warning);
            return;
        }

        if (Program.SaveConfigElevated(url, key, out var err))
        {
            MessageBox.Show("Configuration saved and Streamline service restarted.", "Streamline", MessageBoxButtons.OK, MessageBoxIcon.Information);
            DialogResult = DialogResult.OK;
            Close();
        }
        else
        {
            MessageBox.Show("Could not update configuration: " + err, "Streamline", MessageBoxButtons.OK, MessageBoxIcon.Error);
        }
    }
}
