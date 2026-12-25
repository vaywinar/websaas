<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';

$user = require_superadmin();
$pdo = get_db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'add') {
        $slug = normalize_slug((string) ($_POST['slug'] ?? ''));
        $reason = trim((string) ($_POST['reason'] ?? 'Dilindungi oleh administrator'));
        if ($slug === '' || !preg_match('/^[a-z0-9](?:[a-z0-9-]{0,38}[a-z0-9])?$/', $slug)) {
            set_flash('error', 'Format subdomain tidak valid.');
        } else {
            $pdo->prepare('INSERT OR REPLACE INTO reserved_subdomains (slug, reason) VALUES (?, ?)')->execute([$slug, $reason]);
            log_activity($pdo, null, $slug, $user['username'], 'reserved_added', 'info', "Subdomain '{$slug}' ditambahkan ke daftar dilindungi ({$reason}).");
            set_flash('ok', "Subdomain '{$slug}' berhasil ditambahkan ke daftar dilindungi.");
        }
        redirect_to('/superadmin/reserved.php');
    }

    if ($action === 'delete') {
        $slug = normalize_slug((string) ($_POST['slug'] ?? ''));
        if (in_array($slug, ['www', 'panel', 'edu', 'emodul', 'vps', 'absen-vps', 'ws-vps'], true)) {
            set_flash('error', "Subdomain inti '{$slug}' tidak dapat dihapus demi keamanan layanan eksisting.");
        } else {
            $pdo->prepare('DELETE FROM reserved_subdomains WHERE slug = ?')->execute([$slug]);
            log_activity($pdo, null, $slug, $user['username'], 'reserved_deleted', 'info', "Subdomain '{$slug}' dihapus dari daftar dilindungi.");
            set_flash('ok', "Subdomain '{$slug}' dihapus dari daftar dilindungi.");
        }
        redirect_to('/superadmin/reserved.php');
    }
}

$rows = $pdo->query('SELECT * FROM reserved_subdomains ORDER BY slug ASC')->fetchAll();

sa_render_head('Subdomain Dilindungi');
sa_render_shell_start('reserved', 'Subdomain Dilindungi', $user);
?>

<div class="page-head">
  <div>
    <h1>Subdomain Dilindungi (Reserved List)</h1>
    <p>Subdomain dalam daftar ini tidak dapat dipakai tenant baru dan ditolak oleh endpoint Caddy On-Demand TLS.</p>
  </div>
</div>

<section class="panel">
  <div class="panel-head"><h2>Tambah Subdomain ke Daftar Dilindungi</h2></div>
  <div class="panel-body">
    <form method="POST" style="display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end;" data-confirm="Tambahkan subdomain ini ke daftar dilindungi?" data-confirm-title="Tambah Subdomain Dilindungi" data-confirm-ok="Ya, Tambahkan">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="add">
      <div class="field" style="min-width:200px;">
        <label for="slug">Subdomain</label>
        <input type="text" id="slug" name="slug" class="mono" placeholder="contoh: keuangan" required>
      </div>
      <div class="field" style="flex:1;min-width:240px;">
        <label for="reason">Alasan / Layanan</label>
        <input type="text" id="reason" name="reason" placeholder="Contoh: Layanan internal kantor" required>
      </div>
      <button type="submit" class="btn btn-primary" title="Tambah" aria-label="Tambah"><?= sa_btn('plus', 'Tambah') ?></button>
    </form>
  </div>
</section>

<section class="panel">
  <div class="table-wrap">
    <table class="data-table">
      <thead><tr><th>Subdomain</th><th>Alasan</th><th>Ditambahkan</th><th></th></tr></thead>
      <tbody>
        <?php foreach ($rows as $r): ?>
          <?php $locked = in_array($r['slug'], ['www', 'panel', 'edu', 'emodul', 'vps', 'absen-vps', 'ws-vps'], true); ?>
          <tr>
            <td class="mono"><strong><?= e($r['slug']) ?></strong></td>
            <td><?= e($r['reason']) ?></td>
            <td style="font-size:12px;color:var(--text-muted);"><?= e(format_datetime_id($r['created_at'])) ?></td>
            <td style="text-align:right;">
              <?php if ($locked): ?>
                <span class="pill pill-warn">Terkunci</span>
              <?php else: ?>
                <form method="POST" style="margin:0;display:inline;">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="slug" value="<?= e($r['slug']) ?>">
                  <button type="submit" class="btn btn-danger btn-sm" title="Hapus" aria-label="Hapus" data-confirm-title="Hapus Subdomain Dilindungi" data-confirm-ok="Ya, Hapus" data-confirm-variant="danger" data-confirm="Hapus '<?= e($r['slug']) ?>' dari daftar dilindungi?"><?= sa_btn('trash', 'Hapus') ?></button>
                </form>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>

<?php sa_render_shell_end(); ?>
