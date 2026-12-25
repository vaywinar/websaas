<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';

$user = require_superadmin();
$pdo = get_db();
$baseDomain = get_setting($pdo, 'base_domain', WEBSAAS_BASE_DOMAIN);

$q = trim((string) ($_GET['q'] ?? ''));
$statusFilter = (string) ($_GET['status'] ?? '');
$modeFilter = (string) ($_GET['mode'] ?? '');

$where = [];
$params = [];

if ($q !== '') {
    $where[] = '(slug LIKE ? OR school_name LIKE ? OR COALESCE(custom_domain, \'\') LIKE ? OR COALESCE(npsn, \'\') LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like);
}
if (in_array($statusFilter, ['active', 'suspended'], true)) {
    $where[] = 'status = ?';
    $params[] = $statusFilter;
}
if (in_array($modeFilter, ['static', 'php_sqlite'], true)) {
    $where[] = 'mode = ?';
    $params[] = $modeFilter;
}

$sql = 'SELECT * FROM tenants';
if (!empty($where)) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY created_at DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$tenants = $stmt->fetchAll();

sa_render_head('Subdomain Sekolah');
sa_render_shell_start('tenants', 'Subdomain Sekolah', $user);
?>

<div class="page-head">
  <div>
    <h1>Daftar Subdomain Sekolah</h1>
    <p>Total <?= count($tenants) ?> tenant ditampilkan dari domain <span class="mono">*.<?= e($baseDomain) ?></span>.</p>
  </div>
  <a href="/superadmin/tenant_create.php" class="btn btn-primary" title="Buat Subdomain Baru" aria-label="Buat Subdomain Baru"><?= sa_btn('plus', 'Buat Subdomain Baru') ?></a>
</div>

<section class="panel">
  <div class="panel-body" style="padding:14px 18px;">
    <form method="GET" class="filter-bar">
      <input type="text" name="q" value="<?= e($q) ?>" placeholder="Cari nama sekolah, subdomain, NPSN...">
      <select name="status">
        <option value="">Semua Status</option>
        <option value="active" <?= $statusFilter === 'active' ? 'selected' : '' ?>>Aktif</option>
        <option value="suspended" <?= $statusFilter === 'suspended' ? 'selected' : '' ?>>Suspend</option>
      </select>
      <select name="mode">
        <option value="">Semua Mode</option>
        <option value="php_sqlite" <?= $modeFilter === 'php_sqlite' ? 'selected' : '' ?>>PHP Native + SQLite</option>
        <option value="static" <?= $modeFilter === 'static' ? 'selected' : '' ?>>HTML Statis</option>
      </select>
      <button type="submit" class="btn btn-secondary" title="Filter" aria-label="Filter"><?= sa_btn('filter', 'Filter') ?></button>
      <?php if ($q !== '' || $statusFilter !== '' || $modeFilter !== ''): ?>
        <a href="/superadmin/tenants.php" class="btn btn-secondary" title="Reset" aria-label="Reset"><?= sa_btn('reset', 'Reset') ?></a>
      <?php endif; ?>
    </form>
  </div>
</section>

<section class="panel">
  <?php if (empty($tenants)): ?>
    <div class="empty-state">
      <strong>Tidak ada subdomain ditemukan</strong>
      <span>Coba ubah filter pencarian atau buat subdomain sekolah baru.</span>
    </div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th>Sekolah &amp; URL</th>
            <th>Mode</th>
            <th>Status</th>
            <th>Versi</th>
            <th>Pemakaian Disk</th>
            <th>Update Terakhir</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($tenants as $t): ?>
            <?php
              $fqdn = tenant_fqdn($t, $baseDomain);
              $used = (int) $t['disk_used_bytes'];
              $quotaBytes = max(1, (int) $t['quota_mb']) * 1048576;
              $pct = min(100, (int) round(($used / $quotaBytes) * 100));
              $meterCls = $pct >= 90 ? 'danger' : ($pct >= 75 ? 'warn' : '');
              $isLocal = in_array(normalize_host((string) ($_SERVER['HTTP_HOST'] ?? 'localhost')), ['localhost', '127.0.0.1'], true);
              $previewUrl = $isLocal ? ('/?__tenant=' . urlencode((string) $t['slug'])) : ('https://' . $fqdn);
            ?>
            <tr>
              <td>
                <strong><?= e($t['school_name']) ?></strong><br>
                <a href="<?= e($previewUrl) ?>" target="_blank" rel="noopener" class="mono" style="font-size:12px;"><?= e($fqdn) ?> ↗</a>
                <?php if (!empty($t['custom_domain'])): ?>
                  <br><span class="mono" style="font-size:11px;color:var(--text-muted);">Custom: <?= e($t['custom_domain']) ?></span>
                <?php endif; ?>
              </td>
              <td>
                <?php if ($t['mode'] === 'php_sqlite'): ?>
                  <span class="pill pill-info">PHP + SQLite</span>
                <?php else: ?>
                  <span class="pill pill-neutral">HTML Statis</span>
                <?php endif; ?>
              </td>
              <td>
                <?php if ($t['status'] === 'active'): ?>
                  <span class="pill pill-ok">Aktif</span>
                <?php else: ?>
                  <span class="pill pill-danger">Suspend</span>
                <?php endif; ?>
              </td>
              <td class="mono">v<?= (int) $t['deploy_version'] ?></td>
              <td style="min-width:140px;">
                <span class="mono" style="font-size:12px;"><?= e(format_bytes($used)) ?> / <?= (int) $t['quota_mb'] ?> MB (<?= $pct ?>%)</span>
                <div class="meter <?= $meterCls ?>"><span style="width:<?= $pct ?>%;"></span></div>
              </td>
              <td style="font-size:12px;color:var(--text-muted);white-space:nowrap;">
                <?= e(format_datetime_id($t['last_deploy_at'] ?: $t['created_at'])) ?>
              </td>
              <td style="text-align:right;">
                <a href="/superadmin/tenant_detail.php?id=<?= (int) $t['id'] ?>" class="btn btn-primary btn-sm" title="Kelola / Upload ZIP" aria-label="Kelola / Upload ZIP"><?= sa_btn('upload', 'Kelola / Upload ZIP') ?></a>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<?php sa_render_shell_end(); ?>
