<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/file_editor.php';
require_once __DIR__ . '/includes/layout.php';

$user = require_superadmin();
$pdo = get_db();
$baseDomain = get_setting($pdo, 'base_domain', WEBSAAS_BASE_DOMAIN);

$tenantId = (int) ($_GET['id'] ?? $_POST['tenant_id'] ?? 0);
$tenant = $tenantId > 0 ? get_tenant_by_id($pdo, $tenantId) : null;
if (!$tenant) {
    set_flash('error', 'Subdomain tenant tidak ditemukan.');
    redirect_to('/superadmin/tenants.php');
}

$slug = (string) $tenant['slug'];
$fqdn = tenant_fqdn($tenant, $baseDomain);
$currentDir = editor_sanitize_rel_path((string) ($_GET['dir'] ?? $_POST['dir'] ?? '')) ?? '';
$editRel = editor_sanitize_rel_path((string) ($_GET['file'] ?? '')) ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'save_file') {
        $rel = (string) ($_POST['file_rel'] ?? '');
        $content = (string) ($_POST['content'] ?? '');
        $res = editor_save_file($pdo, $tenant, $rel, $content, $user['username'], false);
        set_flash($res['ok'] ? ($res['warning'] !== '' ? 'warning' : 'ok') : 'error', $res['message']);
        $dirParam = dirname(editor_sanitize_rel_path($rel) ?? '');
        $dirParam = ($dirParam === '.' ? '' : $dirParam);
        redirect_to('/superadmin/tenant_files.php?id=' . $tenantId . '&dir=' . urlencode($dirParam) . '&file=' . urlencode($res['rel'] ?: $rel));
    }

    if ($action === 'create_file') {
        $newPath = trim((string) ($_POST['new_file_path'] ?? ''));
        if ($currentDir !== '' && !str_contains($newPath, '/')) {
            $newPath = $currentDir . '/' . $newPath;
        }
        $res = editor_save_file($pdo, $tenant, $newPath, '', $user['username'], true);
        if ($res['ok']) {
            set_flash('ok', $res['message']);
            $dirParam = dirname($res['rel']);
            $dirParam = ($dirParam === '.' ? '' : $dirParam);
            redirect_to('/superadmin/tenant_files.php?id=' . $tenantId . '&dir=' . urlencode($dirParam) . '&file=' . urlencode($res['rel']));
        }
        set_flash('error', $res['message']);
        redirect_to('/superadmin/tenant_files.php?id=' . $tenantId . '&dir=' . urlencode($currentDir));
    }

    if ($action === 'delete_file') {
        $rel = (string) ($_POST['file_rel'] ?? '');
        $res = editor_delete_file($pdo, $tenant, $rel, $user['username']);
        set_flash($res['ok'] ? 'ok' : 'error', $res['message']);
        redirect_to('/superadmin/tenant_files.php?id=' . $tenantId . '&dir=' . urlencode($currentDir));
    }
}

$listing = editor_list_dir($tenant, $currentDir);
$activeFile = null;
if ($editRel !== '') {
    $readRes = editor_read_file($tenant, $editRel);
    if ($readRes['ok']) {
        $activeFile = $readRes;
    } else {
        set_flash('error', $readRes['message']);
    }
}

$isLocal = in_array(normalize_host((string) ($_SERVER['HTTP_HOST'] ?? 'localhost')), ['localhost', '127.0.0.1'], true);
$previewUrl = $isLocal ? ('/?__tenant=' . urlencode($slug)) : ('https://' . $fqdn);

// Bangun breadcrumb folder
$crumbs = [['label' => 'site (root)', 'dir' => '']];
if ($currentDir !== '') {
    $acc = '';
    foreach (explode('/', $currentDir) as $part) {
        $acc = $acc === '' ? $part : $acc . '/' . $part;
        $crumbs[] = ['label' => $part, 'dir' => $acc];
    }
}

sa_render_head('Editor File — ' . $tenant['school_name']);
sa_render_shell_start('tenants', 'Editor File Cepat', $user);
?>

<div class="page-head">
  <div>
    <h1>Editor File Cepat — <?= e($tenant['school_name']) ?></h1>
    <p>
      <a href="<?= e($previewUrl) ?>" target="_blank" rel="noopener" class="mono"><?= e($fqdn) ?> ↗</a>
      &middot; Mendukung HTML, CSS, <strong>JS</strong>, JSON, PHP (mode PHP), Markdown, &amp; TXT (maks. 1 MB).
    </p>
  </div>
  <div class="actions-inline">
    <a href="<?= e($previewUrl) ?>" target="_blank" rel="noopener" class="btn btn-secondary" title="Preview Web" aria-label="Preview Web"><?= sa_btn('external', 'Preview Web') ?></a>
    <a href="/superadmin/tenant_detail.php?id=<?= $tenantId ?>" class="btn btn-secondary" title="Kembali ke Detail" aria-label="Kembali ke Detail"><?= sa_btn('back', 'Kembali ke Detail') ?></a>
  </div>
</div>

<!-- Form Buat File Baru -->
<section class="panel">
  <div class="panel-body" style="padding:12px 16px;">
    <form method="POST" class="filter-bar" data-confirm="Buat file baru pada lokasi folder ini?" data-confirm-title="Buat File Baru" data-confirm-ok="Ya, Buat File">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="create_file">
      <input type="hidden" name="dir" value="<?= e($currentDir) ?>">
      <span class="mono" style="font-size:12px;color:var(--text-muted);">Lokasi: /<?= e($currentDir !== '' ? $currentDir . '/' : '') ?></span>
      <input type="text" name="new_file_path" class="mono" placeholder="contoh: custom.js atau info/pengumuman.html" required>
      <button type="submit" class="btn btn-primary btn-sm" title="Buat File Baru" aria-label="Buat File Baru"><?= sa_btn('file_plus', 'Buat File Baru') ?></button>
    </form>
  </div>
</section>

<div class="editor-grid">
  <!-- Daftar File & Folder -->
  <section class="panel" style="margin-bottom:0;">
    <div class="panel-head" style="padding:12px 14px;">
      <div style="font-size:12.5px;display:flex;flex-wrap:wrap;gap:4px;align-items:center;">
        <?php foreach ($crumbs as $idx => $c): ?>
          <?php if ($idx > 0): ?><span style="color:var(--text-muted);">/</span><?php endif; ?>
          <a href="/superadmin/tenant_files.php?id=<?= $tenantId ?>&amp;dir=<?= urlencode($c['dir']) ?>" class="mono" style="font-weight:<?= $idx === count($crumbs) - 1 ? '700' : '500' ?>;"><?= e($c['label']) ?></a>
        <?php endforeach; ?>
      </div>
    </div>
    <?php if (!$listing['ok']): ?>
      <div class="panel-body"><div class="notice notice-error" style="margin:0;"><?= e($listing['message']) ?></div></div>
    <?php elseif (empty($listing['items'])): ?>
      <div class="empty-state" style="padding:24px 12px;"><strong>Folder kosong</strong></div>
    <?php else: ?>
      <div class="table-wrap">
        <table class="data-table">
          <tbody>
            <?php foreach ($listing['items'] as $item): ?>
              <?php
                $isActive = ($activeFile !== null && $activeFile['rel'] === $item['rel']);
              ?>
              <tr<?= $isActive ? ' class="row-active"' : '' ?>>
                <td style="padding:8px 12px;">
                  <?php if ($item['is_dir']): ?>
                    <a href="/superadmin/tenant_files.php?id=<?= $tenantId ?>&amp;dir=<?= urlencode($item['rel']) ?>" style="font-weight:600;color:var(--text);">📁 <?= e($item['name']) ?></a>
                  <?php elseif ($item['editable']): ?>
                    <a href="/superadmin/tenant_files.php?id=<?= $tenantId ?>&amp;dir=<?= urlencode($currentDir) ?>&amp;file=<?= urlencode($item['rel']) ?>" class="mono" style="font-size:12.5px;font-weight:<?= $isActive ? '700' : '500' ?>;">📄 <?= e($item['name']) ?></a>
                    <div style="font-size:11px;color:var(--text-muted);"><?= e(format_bytes($item['size'])) ?></div>
                  <?php else: ?>
                    <span class="mono" style="font-size:12px;color:var(--text-muted);">🔒 <?= e($item['name']) ?></span>
                    <div style="font-size:11px;color:var(--text-muted);"><?= e(format_bytes($item['size'])) ?> &middot; biner/terlindungi</div>
                  <?php endif; ?>
                </td>
                <td style="padding:8px 10px;text-align:right;width:44px;">
                  <?php if (!$item['is_dir'] && !in_array(strtolower($item['ext']), ['db', 'sqlite', 'sqlite3'], true)): ?>
                    <form method="POST" style="margin:0;">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="delete_file">
                      <input type="hidden" name="dir" value="<?= e($currentDir) ?>">
                      <input type="hidden" name="file_rel" value="<?= e($item['rel']) ?>">
                      <button type="submit" class="btn btn-danger btn-sm btn-icon" title="Hapus file" aria-label="Hapus file" data-confirm-title="Hapus File" data-confirm-ok="Ya, Hapus" data-confirm-variant="danger" data-confirm="Hapus file '<?= e($item['rel']) ?>'?"><?= sa_icon('trash') ?></button>
                    </form>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>

  <!-- Area Editor -->
  <section class="panel" style="margin-bottom:0;">
    <?php if ($activeFile === null): ?>
      <div class="empty-state" style="padding:60px 24px;">
        <strong>Pilih file di sebelah kiri untuk mulai mengedit</strong>
        <span>Klik file <code>.html</code>, <code>.css</code>, <code>.js</code>, <code>.json</code>, <code>.php</code>, <code>.md</code>, atau <code>.txt</code>. Perubahan tersimpan langsung dan aktif tanpa restart server.</span>
      </div>
    <?php else: ?>
      <div class="panel-head">
        <div>
          <h2 class="mono" style="font-size:14px;"><?= e($activeFile['rel']) ?></h2>
          <p><?= e(format_bytes($activeFile['size'])) ?> &middot; Diubah: <?= date('d M Y, H:i:s', $activeFile['mtime']) ?></p>
        </div>
        <span class="pill pill-info">Ctrl+S untuk Simpan</span>
      </div>
      <div class="panel-body">
        <form method="POST" id="codeEditorForm" data-confirm="Simpan perubahan pada file ini? Perubahan langsung aktif di website sekolah." data-confirm-title="Simpan File" data-confirm-ok="Ya, Simpan">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="save_file">
          <input type="hidden" name="dir" value="<?= e($currentDir) ?>">
          <input type="hidden" name="file_rel" value="<?= e($activeFile['rel']) ?>">
          <textarea id="codeEditorArea" name="content" spellcheck="false" class="editor-textarea"><?= e($activeFile['content']) ?></textarea>
          <div class="form-actions">
            <button type="submit" class="btn btn-primary" title="Simpan Perubahan" aria-label="Simpan Perubahan"><?= sa_btn('save', 'Simpan Perubahan') ?></button>
            <a href="<?= e($previewUrl) ?>" target="_blank" rel="noopener" class="btn btn-secondary" title="Preview Website" aria-label="Preview Website"><?= sa_btn('external', 'Preview Website') ?></a>
          </div>
        </form>
      </div>
      <script>
      (function () {
        const area = document.getElementById('codeEditorArea');
        const form = document.getElementById('codeEditorForm');
        if (!area || !form) return;
        area.addEventListener('keydown', function (e) {
          if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') {
            e.preventDefault();
            if (typeof form.requestSubmit === 'function') {
              form.requestSubmit();
            } else {
              form.submit();
            }
            return;
          }
          if (e.key === 'Tab') {
            e.preventDefault();
            const start = this.selectionStart;
            const end = this.selectionEnd;
            this.value = this.value.substring(0, start) + '  ' + this.value.substring(end);
            this.selectionStart = this.selectionEnd = start + 2;
          }
        });
      })();
      </script>
    <?php endif; ?>
  </section>
</div>

<?php sa_render_shell_end(); ?>
