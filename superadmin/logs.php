<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';

$user = require_superadmin();
$pdo = get_db();

$status = (string) ($_GET['status'] ?? '');
$q = trim((string) ($_GET['q'] ?? ''));

$where = [];
$params = [];
if (in_array($status, ['ok', 'error', 'info'], true)) {
    $where[] = 'status = ?';
    $params[] = $status;
}
if ($q !== '') {
    $where[] = '(tenant_slug LIKE ? OR action LIKE ? OR message LIKE ? OR actor_username LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like);
}

$sql = 'SELECT * FROM deploy_logs';
if (!empty($where)) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY id DESC LIMIT 150';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$logs = $stmt->fetchAll();

$totalLogs = (int) $pdo->query('SELECT COUNT(*) FROM deploy_logs')->fetchColumn();
$retentionDays = WEBSAAS_LOG_RETENTION_DAYS;
$retentionMaxRows = number_format(WEBSAAS_LOG_MAX_ROWS, 0, ',', '.');

sa_render_head('Log Aktivitas');
sa_render_shell_start('logs', 'Log Aktivitas', $user);
?>

<div class="page-head">
  <div>
    <h1>Log Deploy &amp; Aktivitas Sistem</h1>
    <p>Menampilkan 150 catatan terbaru dari total <strong><?= number_format($totalLogs, 0, ',', '.') ?></strong> log tersimpan &middot; retensi otomatis maks. <strong><?= $retentionDays ?> hari</strong> / <strong><?= $retentionMaxRows ?> baris</strong>.</p>
  </div>
</div>

<section class="panel">
  <div class="panel-body" style="padding:14px 18px;">
    <form method="GET" class="filter-bar">
      <input type="text" name="q" value="<?= e($q) ?>" placeholder="Cari aksi, subdomain, pelaku, pesan...">
      <select name="status">
        <option value="">Semua Status</option>
        <option value="ok" <?= $status === 'ok' ? 'selected' : '' ?>>OK</option>
        <option value="info" <?= $status === 'info' ? 'selected' : '' ?>>Info</option>
        <option value="error" <?= $status === 'error' ? 'selected' : '' ?>>Error</option>
      </select>
      <button type="submit" class="btn btn-secondary" title="Filter" aria-label="Filter"><?= sa_btn('filter', 'Filter') ?></button>
      <?php if ($q !== '' || $status !== ''): ?>
        <a href="/superadmin/logs.php" class="btn btn-secondary" title="Reset" aria-label="Reset"><?= sa_btn('reset', 'Reset') ?></a>
      <?php endif; ?>
    </form>
  </div>
</section>

<section class="panel">
  <?php if (empty($logs)): ?>
    <div class="empty-state"><strong>Belum ada log yang sesuai filter</strong></div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr><th>Waktu</th><th>Status</th><th>Aksi</th><th>Subdomain</th><th>Pelaku</th><th>Pesan</th><th>IP</th></tr>
        </thead>
        <tbody>
          <?php foreach ($logs as $l): ?>
            <?php $badge = $l['status'] === 'ok' ? 'pill-ok' : ($l['status'] === 'error' ? 'pill-danger' : 'pill-info'); ?>
            <tr>
              <td style="font-size:11.5px;color:var(--text-muted);white-space:nowrap;"><?= e(format_datetime_id($l['created_at'])) ?></td>
              <td><span class="pill <?= $badge ?>"><?= e(strtoupper($l['status'])) ?></span></td>
              <td class="mono" style="font-size:12px;"><?= e($l['action']) ?></td>
              <td class="mono" style="font-size:12px;"><?= e($l['tenant_slug'] !== '' ? $l['tenant_slug'] : '-') ?></td>
              <td class="mono" style="font-size:12px;"><?= e($l['actor_username']) ?></td>
              <td style="font-size:12.5px;"><?= e($l['message']) ?></td>
              <td class="mono" style="font-size:11.5px;color:var(--text-muted);"><?= e($l['ip_address']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<?php sa_render_shell_end(); ?>
