<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';

$user = require_superadmin();

if ($_SERVER['REQUEST_METHOD'] !== 'GET' && $_SERVER['REQUEST_METHOD'] !== 'HEAD') {
    http_response_code(405);
    header('Allow: GET, HEAD');
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'Halaman ini bersifat hanya-baca (read-only). Perubahan tidak diizinkan.';
    exit;
}

$pdo = get_db();
$rows = $pdo->query('SELECT * FROM reserved_subdomains ORDER BY slug ASC')->fetchAll();
$defaultSlugs = array_flip(WEBSAAS_DEFAULT_RESERVED_SUBDOMAINS);

sa_render_head('Subdomain Dilindungi');
sa_render_shell_start('reserved', 'Subdomain Dilindungi', $user);
?>

<div class="page-head">
  <div>
    <h1>Subdomain Dilindungi (Reserved List)</h1>
    <p>Subdomain dalam daftar ini tidak dapat dipakai tenant baru dan ditolak oleh endpoint Caddy On-Demand TLS.</p>
  </div>
</div>

<div class="notice notice-info" role="status">
  Halaman ini bersifat <strong>hanya-baca (read-only)</strong> untuk mencegah subdomain sistem terhapus atau rusak. Pengelolaan daftar dilakukan melalui konfigurasi server (<code>app/config.php</code> atau database pusat).
</div>

<section class="panel">
  <div class="table-wrap">
    <table class="data-table">
      <thead><tr><th>Subdomain</th><th>Alasan</th><th>Ditambahkan</th><th style="text-align:right;">Jenis</th></tr></thead>
      <tbody>
        <?php foreach ($rows as $r): ?>
          <?php $isDefault = isset($defaultSlugs[$r['slug']]); ?>
          <tr>
            <td class="mono"><strong><?= e($r['slug']) ?></strong></td>
            <td><?= e($r['reason']) ?></td>
            <td style="font-size:12px;color:var(--text-muted);"><?= e(format_datetime_id($r['created_at'])) ?></td>
            <td style="text-align:right;">
              <?php if ($isDefault): ?>
                <span class="pill pill-warn">Bawaan Sistem</span>
              <?php else: ?>
                <span class="pill pill-info">Kustom</span>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>

<?php sa_render_shell_end(); ?>
