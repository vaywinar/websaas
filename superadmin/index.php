<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';

$user = require_superadmin();
$pdo = get_db();
$baseDomain = get_setting($pdo, 'base_domain', WEBSAAS_BASE_DOMAIN);

$totalTenants = (int) $pdo->query('SELECT COUNT(*) FROM tenants')->fetchColumn();
$activeTenants = (int) $pdo->query("SELECT COUNT(*) FROM tenants WHERE status = 'active'")->fetchColumn();
$suspendedTenants = $totalTenants - $activeTenants;
$totalDiskUsed = (int) $pdo->query('SELECT COALESCE(SUM(disk_used_bytes), 0) FROM tenants')->fetchColumn();
$phpTenants = (int) $pdo->query("SELECT COUNT(*) FROM tenants WHERE mode = 'php_sqlite'")->fetchColumn();
$staticTenants = $totalTenants - $phpTenants;
$dbSize = is_file(WEBSAAS_MASTER_DB) ? (int) filesize(WEBSAAS_MASTER_DB) : 0;

$recentTenants = $pdo->query('SELECT * FROM tenants ORDER BY created_at DESC LIMIT 6')->fetchAll();
$recentLogs = $pdo->query('SELECT * FROM deploy_logs ORDER BY id DESC LIMIT 8')->fetchAll();

sa_render_head('Dashboard');
sa_render_shell_start('dashboard', 'Dashboard', $user);
?>

<div class="page-head">
  <div>
    <h1>Ringkasan Platform</h1>
    <p>Domain inti <span class="mono">*.<?= e($baseDomain) ?></span> &middot; Control Plane SQLite WAL (<?= e(format_bytes($dbSize)) ?>)</p>
  </div>
  <div class="actions-inline">
    <a href="/superadmin/tenant_create.php" class="btn btn-primary" title="Buat Subdomain Baru" aria-label="Buat Subdomain Baru"><?= sa_btn('plus', 'Buat Subdomain Baru') ?></a>
    <a href="/superadmin/tenants.php" class="btn btn-secondary" title="Lihat Semua Tenant" aria-label="Lihat Semua Tenant"><?= sa_btn('globe', 'Lihat Semua Tenant') ?></a>
  </div>
</div>

<section class="stats-grid">
  <div class="stat-card">
    <div class="stat-label">Total Subdomain</div>
    <div class="stat-value"><?= $totalTenants ?></div>
    <div class="stat-sub"><?= $activeTenants ?> aktif &middot; <?= $suspendedTenants ?> nonaktif</div>
  </div>
  <div class="stat-card">
    <div class="stat-label">Mode Tenant</div>
    <div class="stat-value"><?= $phpTenants ?> / <?= $staticTenants ?></div>
    <div class="stat-sub">PHP+SQLite / HTML Statis</div>
  </div>
  <div class="stat-card">
    <div class="stat-label">Total Disk Tenant</div>
    <div class="stat-value"><?= e(format_bytes($totalDiskUsed)) ?></div>
    <div class="stat-sub">Termasuk backup &amp; uploads</div>
  </div>
  <div class="stat-card">
    <div class="stat-label">Batas Upload ZIP</div>
    <div class="stat-value"><?= (int) get_setting($pdo, 'max_zip_mb', (string) WEBSAAS_MAX_ZIP_MB) ?> MB</div>
    <div class="stat-sub">Ekstrak maks <?= WEBSAAS_MAX_EXTRACT_MB ?> MB</div>
  </div>
</section>

<div class="grid-2">
  <section class="panel">
    <div class="panel-head">
      <div>
        <h2>Subdomain Terbaru</h2>
        <p>Daftar sekolah terakhir yang didaftarkan.</p>
      </div>
      <a href="/superadmin/tenants.php" class="btn btn-secondary btn-sm" title="Kelola" aria-label="Kelola"><?= sa_btn('list', 'Kelola') ?></a>
    </div>
    <?php if (empty($recentTenants)): ?>
      <div class="empty-state">
        <strong>Belum ada subdomain sekolah</strong>
        <span>Klik "Buat Subdomain Baru" untuk mendaftarkan website sekolah pertama.</span>
      </div>
    <?php else: ?>
      <div class="table-wrap">
        <table class="data-table">
          <thead>
            <tr><th>Sekolah / Subdomain</th><th>Status</th><th>Disk</th><th></th></tr>
          </thead>
          <tbody>
            <?php foreach ($recentTenants as $t): ?>
              <tr>
                <td>
                  <strong><?= e($t['school_name']) ?></strong><br>
                  <span class="mono" style="font-size:12px;color:var(--text-muted);"><?= e(tenant_fqdn($t, $baseDomain)) ?></span>
                </td>
                <td>
                  <?php if ($t['status'] === 'active'): ?>
                    <span class="pill pill-ok">Aktif</span>
                  <?php else: ?>
                    <span class="pill pill-danger">Suspend</span>
                  <?php endif; ?>
                </td>
                <td class="mono" style="font-size:12px;"><?= e(format_bytes((int) $t['disk_used_bytes'])) ?></td>
                <td style="text-align:right;"><a href="/superadmin/tenant_detail.php?id=<?= (int) $t['id'] ?>" class="btn btn-secondary btn-sm" title="Detail" aria-label="Detail"><?= sa_btn('eye', 'Detail') ?></a></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>

  <section class="panel">
    <div class="panel-head">
      <div>
        <h2>Aktivitas Terakhir</h2>
        <p>Catatan deploy ZIP, rollback, dan perubahan sistem.</p>
      </div>
      <a href="/superadmin/logs.php" class="btn btn-secondary btn-sm" title="Semua Log" aria-label="Semua Log"><?= sa_btn('list', 'Semua Log') ?></a>
    </div>
    <?php if (empty($recentLogs)): ?>
      <div class="empty-state"><strong>Belum ada log aktivitas</strong></div>
    <?php else: ?>
      <div class="table-wrap">
        <table class="data-table">
          <thead>
            <tr><th>Aksi</th><th>Ringkasan</th><th>Waktu</th></tr>
          </thead>
          <tbody>
            <?php foreach ($recentLogs as $l): ?>
              <?php
                $badge = $l['status'] === 'ok' ? 'pill-ok' : ($l['status'] === 'error' ? 'pill-danger' : 'pill-info');
              ?>
              <tr>
                <td><span class="pill <?= $badge ?>"><?= e($l['action']) ?></span></td>
                <td style="font-size:12.5px;">
                  <?php if ($l['tenant_slug'] !== ''): ?><span class="mono"><?= e($l['tenant_slug']) ?></span>: <?php endif; ?>
                  <?= e($l['message']) ?>
                </td>
                <td style="font-size:11.5px;color:var(--text-muted);white-space:nowrap;"><?= e(format_datetime_id($l['created_at'])) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>
</div>

<section class="panel">
  <div class="panel-head">
    <div>
      <h2>Catatan Keamanan &amp; Operasional VPS</h2>
      <p>Ringkasan proteksi yang aktif pada Eduvay WebSaaS.</p>
    </div>
  </div>
  <div class="panel-body">
    <ul class="checklist" style="margin:0;">
      <li><strong>Update ZIP Aman:</strong> Folder <code>data/</code>, <code>db/</code>, <code>storage/</code>, <code>uploads/</code>, <code>saas_data/</code>, serta file <code>*.db</code>, <code>*.sqlite*</code>, dan <code>.env</code> otomatis dipertahankan (tidak ditimpa) saat re-upload ZIP.</li>
      <li><strong>Backup Otomatis:</strong> Sebelum mengekstrak ZIP update, kode lama tenant otomatis di-backup hingga <?= WEBSAAS_MAX_BACKUPS_KEEP ?> versi terbaru untuk rollback 1 klik.</li>
      <li><strong>Caddy On-Demand TLS:</strong> Endpoint <code>/api/check-domain.php</code> hanya mengizinkan penerbitan SSL untuk subdomain berstatus <em>aktif</em> dan memblokir seluruh <em>reserved subdomain</em>.</li>
      <li><strong>Penyimpanan VPS:</strong> Pastikan instalasi VPS berada di <code>/opt/websaas</code> (bukan <code>/var/www</code>) dan kecualikan <code>storage/</code> saat update kode aplikasi pusat.</li>
    </ul>
  </div>
</section>

<?php sa_render_shell_end(); ?>
