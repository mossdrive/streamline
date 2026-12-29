<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/rules_engine.php';
require_once __DIR__ . '/includes/layout.php';
require_auth();

// Live preview iframe endpoint
if (isset($_GET['preview'])) {
    header('Content-Type: text/html; charset=utf-8');
    echo render_block_page([
        'url' => 'https://www.facebook.com/WJBKFox2Detroit',
        'reason' => 'Social Networking, Social Networks & Search Engines',
        'category' => 'Social Networking, Social Networks & Search Engines',
        'rule' => 'facebook.com',
        'content_type' => '',
        'device_id' => 'SN-45014523',
        'hostname' => 'OFFICE-PC1',
    ], null, true);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $op = $_POST['op'] ?? 'save';

    if ($op === 'reset') {
        $resetKeys = [
            'bp_mode' => 'visual',
            'bp_title' => 'You Are Protected! — Streamline',
            'bp_top_heading' => 'You Are Protected!',
            'bp_heading' => 'Content filtering has stopped access to this web page:',
            'bp_description' => 'This web page has been identified as potentially containing restricted content.',
            'bp_message' => 'Streamline is helping to shield you while on the internet. You can send a request directly to your Streamline Account Administrator for this web page to be allowed.',
            'bp_button_text' => 'Request Access',
            'bp_support_text' => 'If you see this message regularly, we can help!',
            'bp_support_link_text' => 'Contact Support',
            'bp_support_url' => 'mailto:',
            'bp_support_suffix' => 'for assistance on how to configure access.',
            'bp_footer_brand' => 'Streamline',
            'bp_footer_label' => 'PROTECTION FEATURES PROVIDED BY',
            'bp_accent_color' => '#139e0e',
            'bp_button_color' => '#4cae4c',
            'bp_bg_color' => '#f8f9fa',
            'bp_logo_mode' => 'default',
            'bp_logo_url' => '',
            'bp_show_url' => '1',
            'bp_show_reason' => '1',
            'bp_show_request_btn' => '1',
            'bp_show_support' => '1',
            'bp_custom_html' => '',
        ];
        foreach ($resetKeys as $k => $v) {
            set_setting($k, $v);
        }
        flash('success', 'Block page reset to Streamline defaults.');
        header('Location: block-page.php');
        exit;
    }

    $fields = [
        'bp_mode', 'bp_title', 'bp_top_heading', 'bp_heading', 'bp_description',
        'bp_message', 'bp_button_text', 'bp_support_text', 'bp_support_link_text',
        'bp_support_url', 'bp_support_suffix', 'bp_footer_brand', 'bp_footer_label',
        'bp_accent_color', 'bp_button_color', 'bp_bg_color', 'bp_logo_mode',
        'bp_logo_url', 'bp_custom_html',
    ];
    foreach ($fields as $f) {
        if (isset($_POST[$f])) {
            set_setting($f, (string)$_POST[$f]);
        }
    }

    $toggles = ['bp_show_url', 'bp_show_reason', 'bp_show_request_btn', 'bp_show_support'];
    foreach ($toggles as $t) {
        set_setting($t, !empty($_POST[$t]) ? '1' : '0');
    }

    // Handle optional logo upload
    if (!empty($_FILES['logo_upload']['tmp_name']) && is_uploaded_file($_FILES['logo_upload']['tmp_name'])) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = finfo_file($finfo, $_FILES['logo_upload']['tmp_name']);
        finfo_close($finfo);
        $extMap = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp', 'image/gif' => 'gif'];
        if (isset($extMap[$mime])) {
            $dest = __DIR__ . '/assets/uploads/custom-logo.' . $extMap[$mime];
            if (move_uploaded_file($_FILES['logo_upload']['tmp_name'], $dest)) {
                $dataUri = 'data:' . $mime . ';base64,' . base64_encode(file_get_contents($dest));
                set_setting('bp_logo_mode', 'url');
                set_setting('bp_logo_url', $dataUri);
            }
        }
    }

    flash('success', 'Block page settings saved. All clients will immediately show the updated page.');
    header('Location: block-page.php');
    exit;
}

$s = get_all_settings(true);
render_header('Configurable Block Page', 'block-page');
?>

<div class="grid-2">
  <div class="card">
    <div class="card-title">Customize Block Page</div>
    <p class="card-sub">Changes take effect immediately across all Windows 11 clients without reinstalling.</p>
    <form method="post" enctype="multipart/form-data">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="op" value="save">

      <div class="form-group">
        <label>Editor Mode</label>
        <select name="bp_mode" id="bp_mode" class="form-control" onchange="toggleMode()">
          <option value="visual" <?= ($s['bp_mode'] ?? 'visual') === 'visual' ? 'selected' : '' ?>>Visual Streamline Template</option>
          <option value="custom_html" <?= ($s['bp_mode'] ?? '') === 'custom_html' ? 'selected' : '' ?>>Custom Raw HTML Template</option>
        </select>
      </div>

      <div id="visual-fields">
        <div class="form-grid">
          <div class="form-group">
            <label>Browser Tab Title</label>
            <input type="text" name="bp_title" class="form-control" value="<?= e($s['bp_title'] ?? '') ?>">
          </div>
          <div class="form-group">
            <label>Top Heading</label>
            <input type="text" name="bp_top_heading" class="form-control" value="<?= e($s['bp_top_heading'] ?? '') ?>">
          </div>
        </div>

        <div class="form-group">
          <label>Card Heading</label>
          <input type="text" name="bp_heading" class="form-control" value="<?= e($s['bp_heading'] ?? '') ?>">
        </div>

        <div class="form-group">
          <label>Description Text</label>
          <input type="text" name="bp_description" class="form-control" value="<?= e($s['bp_description'] ?? '') ?>">
        </div>

        <div class="form-group">
          <label>Secondary Message</label>
          <textarea name="bp_message" rows="3" class="form-control"><?= e($s['bp_message'] ?? '') ?></textarea>
        </div>

        <div class="form-grid">
          <div class="form-group">
            <label>Request Button Text</label>
            <input type="text" name="bp_button_text" class="form-control" value="<?= e($s['bp_button_text'] ?? 'Request Access') ?>">
          </div>
          <div class="form-group">
            <label>Footer Brand Name</label>
            <input type="text" name="bp_footer_brand" class="form-control" value="<?= e($s['bp_footer_brand'] ?? 'Streamline') ?>">
          </div>
        </div>

        <div class="form-grid">
          <div class="form-group">
            <label>Card Border / Shield Color</label>
            <input type="color" name="bp_accent_color" class="form-control" value="<?= e($s['bp_accent_color'] ?? '#139e0e') ?>">
          </div>
          <div class="form-group">
            <label>Button Color</label>
            <input type="color" name="bp_button_color" class="form-control" value="<?= e($s['bp_button_color'] ?? '#4cae4c') ?>">
          </div>
          <div class="form-group">
            <label>Background Color</label>
            <input type="color" name="bp_bg_color" class="form-control" value="<?= e($s['bp_bg_color'] ?? '#f8f9fa') ?>">
          </div>
        </div>

        <div class="form-grid">
          <div class="form-group">
            <label>Support Text</label>
            <input type="text" name="bp_support_text" class="form-control" value="<?= e($s['bp_support_text'] ?? '') ?>">
          </div>
          <div class="form-group">
            <label>Support Link Label</label>
            <input type="text" name="bp_support_link_text" class="form-control" value="<?= e($s['bp_support_link_text'] ?? '') ?>">
          </div>
        </div>

        <div class="form-grid">
          <div class="form-group">
            <label>Support Link URL (leave mailto: to use Admin Email)</label>
            <input type="text" name="bp_support_url" class="form-control" value="<?= e($s['bp_support_url'] ?? '') ?>">
          </div>
          <div class="form-group">
            <label>Support Text Suffix</label>
            <input type="text" name="bp_support_suffix" class="form-control" value="<?= e($s['bp_support_suffix'] ?? '') ?>">
          </div>
        </div>

        <div class="form-grid">
          <div class="form-group">
            <label>Logo</label>
            <select name="bp_logo_mode" class="form-control">
              <option value="default" <?= ($s['bp_logo_mode'] ?? 'default') === 'default' ? 'selected' : '' ?>>Streamline Default Logo</option>
              <option value="url" <?= ($s['bp_logo_mode'] ?? '') === 'url' ? 'selected' : '' ?>>Custom Logo (Uploaded / URL)</option>
              <option value="none" <?= ($s['bp_logo_mode'] ?? '') === 'none' ? 'selected' : '' ?>>Hide Logo</option>
            </select>
          </div>
          <div class="form-group">
            <label>Upload Custom Logo (PNG/JPG)</label>
            <input type="file" name="logo_upload" accept="image/*" class="form-control">
          </div>
        </div>

        <div class="form-group">
          <label class="checkbox-row"><input type="checkbox" name="bp_show_url" value="1" <?= ($s['bp_show_url'] ?? '1') === '1' ? 'checked' : '' ?>> Show blocked URL box</label>
          <label class="checkbox-row"><input type="checkbox" name="bp_show_reason" value="1" <?= ($s['bp_show_reason'] ?? '1') === '1' ? 'checked' : '' ?>> Show System Classification / Content Type</label>
          <label class="checkbox-row"><input type="checkbox" name="bp_show_request_btn" value="1" <?= ($s['bp_show_request_btn'] ?? '1') === '1' ? 'checked' : '' ?>> Show "Request Access" button (emails admin)</label>
          <label class="checkbox-row"><input type="checkbox" name="bp_show_support" value="1" <?= ($s['bp_show_support'] ?? '1') === '1' ? 'checked' : '' ?>> Show Contact Support footer inside card</label>
        </div>
      </div>

      <div id="custom-html-fields" style="display:none;">
        <div class="form-group">
          <label>Custom HTML Template</label>
          <p class="card-sub" style="margin-top:0;">Placeholders: <span class="mono">{{TITLE}}, {{TOP_HEADING}}, {{HEADING}}, {{DESCRIPTION}}, {{MESSAGE}}, {{URL}}, {{REASON}}, {{CATEGORY}}, {{RULE}}, {{CONTENT_TYPE}}, {{DEVICE}}, {{TIMESTAMP}}, {{ACCENT_COLOR}}, {{BUTTON_COLOR}}, {{BG_COLOR}}, {{LOGO_IMG}}</span></p>
          <textarea name="bp_custom_html" rows="18" class="form-control mono"><?= e($s['bp_custom_html'] ?? '') ?></textarea>
        </div>
      </div>

      <div class="actions-inline">
        <button type="submit" class="btn">Save Block Page</button>
      </div>
    </form>
    <form method="post" style="margin-top:12px;" onsubmit="return confirm('Reset block page to default Streamline template?');">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="op" value="reset">
      <button type="submit" class="btn btn-secondary btn-sm">Reset to Default</button>
    </form>
  </div>

  <div class="card">
    <div class="card-title">Live Preview</div>
    <p class="card-sub">Save changes on the left to refresh the preview below.</p>
    <iframe src="block-page.php?preview=1&t=<?= time() ?>" class="preview-frame" title="Block Page Preview"></iframe>
  </div>
</div>

<script>
function toggleMode() {
  var mode = document.getElementById('bp_mode').value;
  document.getElementById('visual-fields').style.display = mode === 'visual' ? 'block' : 'none';
  document.getElementById('custom-html-fields').style.display = mode === 'custom_html' ? 'block' : 'none';
}
toggleMode();
</script>

<?php render_footer(); ?>
