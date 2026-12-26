<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/zip_deployer.php';
require_once __DIR__ . '/includes/layout.php';

$user = require_superadmin();
$pdo = get_db();
$baseDomain = get_setting($pdo, 'base_domain', WEBSAAS_BASE_DOMAIN);
$maxZipMb = (int) get_setting($pdo, 'max_zip_mb', (string) WEBSAAS_MAX_ZIP_MB);

$tenantId = (int) ($_GET['id'] ?? $_POST['tenant_id'] ?? 0);
$tenant = $tenantId > 0 ? get_tenant_by_id($pdo, $tenantId) : null;
if (!$tenant) {
    set_flash('error', 'Subdomain tenant tidak ditemukan.');
    redirect_to('/superadmin/tenants.php');
}

$slug = (string) $tenant['slug'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'upload_zip') {
        $uploaded = $_FILES['zip_file'] ?? null;
        if (!$uploaded || ($uploaded['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $errCode = (int) ($uploaded['error'] ?? UPLOAD_ERR_NO_FILE);
            set_flash('error', 'Upload ZIP gagal (kode error PHP: ' . $errCode . '). Pastikan file dipilih dan tidak melebihi batas upload_max_filesize / post_max_size server.');
        } else {
            $ext = strtolower(pathinfo((string) ($uploaded['name'] ?? ''), PATHINFO_EXTENSION));
            if ($ext !== 'zip') {
                set_flash('error', 'Hanya file berekstensi .zip yang diizinkan.');
            } else {
                $isUpdate = !empty($_POST['preserve_data']);
                $createBackup = !empty($_POST['auto_backup']);
                $res = deploy_zip_to_tenant(
                    $pdo,
                    $tenant,
                    (string) $uploaded['tmp_name'],
                    (string) $uploaded['name'],
                    $user['username'],
                    $isUpdate,
                    $createBackup
                );
                if ($res['ok']) {
                    $msg = $res['message'];
                    if (!empty($res['warnings'])) {
                        $msg .= ' Catatan: ' . implode(' | ', $res['warnings']);
                    }
                    set_flash('ok', $msg);
                } else {
                    set_flash('error', $res['message']);
                }
            }
        }
        redirect_to('/superadmin/tenant_detail.php?id=' . $tenantId);
    }

    if ($action === 'update_meta') {
        $schoolName = trim((string) ($_POST['school_name'] ?? ''));
        $npsn = trim((string) ($_POST['npsn'] ?? ''));
        $contactPerson = trim((string) ($_POST['contact_person'] ?? ''));
        $contactPhone = trim((string) ($_POST['contact_phone'] ?? ''));
        $mode = in_array((string) ($_POST['mode'] ?? ''), ['static', 'php_sqlite'], true) ? (string) $_POST['mode'] : (string) $tenant['mode'];
        $quotaMb = max(10, min(5000, (int) ($_POST['quota_mb'] ?? $tenant['quota_mb'])));
        $customDomain = normalize_host((string) ($_POST['custom_domain'] ?? ''));
        $notes = trim((string) ($_POST['notes'] ?? ''));

        if ($schoolName === '') {
            set_flash('error', 'Nama sekolah wajib diisi.');
        } elseif ($customDomain !== '' && !is_valid_domain($customDomain)) {
            set_flash('error', 'Format custom domain tidak valid (contoh: smkn1contoh.sch.id).');
        } else {
            try {
                $pdo->prepare(
                    'UPDATE tenants
                     SET school_name = ?, npsn = ?, contact_person = ?, contact_phone = ?,
                         mode = ?, quota_mb = ?, custom_domain = ?, notes = ?, updated_at = CURRENT_TIMESTAMP
                     WHERE id = ?'
                )->execute([
                    $schoolName,
                    $npsn !== '' ? $npsn : null,
                    $contactPerson !== '' ? $contactPerson : null,
                    $contactPhone !== '' ? $contactPhone : null,
                    $mode,
                    $quotaMb,
                    $customDomain !== '' ? $customDomain : null,
                    $notes !== '' ? $notes : null,
                    $tenantId,
                ]);
                log_activity($pdo, $tenantId, $slug, $user['username'], 'tenant_updated', 'ok', "Metadata diperbarui (mode: {$mode}, kuota: {$quotaMb} MB).");
                set_flash('ok', 'Pengaturan subdomain berhasil disimpan.');
            } catch (PDOException $ex) {
                set_flash('error', 'Gagal menyimpan (custom domain mungkin sudah dipakai tenant lain): ' . $ex->getMessage());
            }
        }
        redirect_to('/superadmin/tenant_detail.php?id=' . $tenantId);
    }

    if ($action === 'toggle_status') {
        $nextStatus = $tenant['status'] === 'active' ? 'suspended' : 'active';
        $pdo->prepare('UPDATE tenants SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?')->execute([$nextStatus, $tenantId]);
        log_activity($pdo, $tenantId, $slug, $user['username'], 'status_' . $nextStatus, 'ok', "Status subdomain diubah menjadi '{$nextStatus}'.");
        set_flash('ok', $nextStatus === 'active' ? 'Subdomain berhasil diaktifkan kembali.' : 'Subdomain dinonaktifkan (mode suspend/maintenance).');
        redirect_to('/superadmin/tenant_detail.php?id=' . $tenantId);
    }

    if ($action === 'refresh_disk') {
        $bytes = refresh_tenant_disk_usage($pdo, $tenantId, $slug);
        set_flash('info', 'Pemakaian disk dihitung ulang: ' . format_bytes($bytes) . '.');
        redirect_to('/superadmin/tenant_detail.php?id=' . $tenantId);
    }

    if ($action === 'create_backup') {
        $type = ((string) ($_POST['backup_type'] ?? 'full')) === 'code' ? 'code' : 'full';
        $res = create_tenant_backup($slug, $type, 'manual');
        refresh_tenant_disk_usage($pdo, $tenantId, $slug);
        if ($res['ok']) {
            log_activity($pdo, $tenantId, $slug, $user['username'], 'backup_' . $type, 'ok', $res['message'], $res['filename'], 0, 0, $res['size']);
            set_flash('ok', $res['message'] . " ({$res['filename']})");
        } else {
            set_flash('error', $res['message']);
        }
        redirect_to('/superadmin/tenant_detail.php?id=' . $tenantId);
    }

    if ($action === 'rollback') {
        $file = (string) ($_POST['backup_file'] ?? '');
        $res = rollback_tenant_from_backup($pdo, $tenant, $file, $user['username']);
        set_flash($res['ok'] ? 'ok' : 'error', $res['message']);
        redirect_to('/superadmin/tenant_detail.php?id=' . $tenantId);
    }

    if ($action === 'delete_backup') {
        $file = basename((string) ($_POST['backup_file'] ?? ''));
        $path = tenant_backups_dir($slug) . '/' . $file;
        if ($file !== '' && str_ends_with(strtolower($file), '.zip') && is_file($path) && is_path_within($path, tenant_backups_dir($slug))) {
            @unlink($path);
            refresh_tenant_disk_usage($pdo, $tenantId, $slug);
            log_activity($pdo, $tenantId, $slug, $user['username'], 'backup_deleted', 'info', "Backup '{$file}' dihapus.", $file);
            set_flash('ok', "File backup '{$file}' berhasil dihapus.");
        } else {
            set_flash('error', 'File backup tidak ditemukan.');
        }
        redirect_to('/superadmin/tenant_detail.php?id=' . $tenantId);
    }

    if ($action === 'delete_tenant') {
        $confirmSlug = trim((string) ($_POST['confirm_slug'] ?? ''));
        if ($confirmSlug !== $slug) {
            set_flash('error', "Konfirmasi gagal: ketik persis '{$slug}' untuk menghapus tenant.");
            redirect_to('/superadmin/tenant_detail.php?id=' . $tenantId);
        }
        $baseDir = tenant_base_dir($slug);
        if (!rrmdir_safe($baseDir) || file_exists($baseDir)) {
            log_activity($pdo, $tenantId, $slug, $user['username'], 'tenant_delete_failed', 'error', "Gagal menghapus seluruh direktori '{$baseDir}'. Data database dipertahankan.");
            set_flash('error', "Gagal menghapus seluruh file milik '{$slug}.{$baseDomain}'. Periksa izin folder storage/tenants/{$slug} di server; data subdomain belum dihapus dari database.");
            redirect_to('/superadmin/tenant_detail.php?id=' . $tenantId);
        }
        log_activity($pdo, null, $slug, $user['username'], 'tenant_deleted', 'info', "Subdomain '{$slug}' ({$tenant['school_name']}) dan seluruh datanya dihapus permanen.");
        $pdo->prepare('DELETE FROM tenants WHERE id = ?')->execute([$tenantId]);
        set_flash('ok', "Subdomain '{$slug}.{$baseDomain}' berhasil dihapus permanen.");
        redirect_to('/superadmin/tenants.php');
    }
}

$tenant = get_tenant_by_id($pdo, $tenantId);
$fqdn = tenant_fqdn($tenant, $baseDomain);
$isLocal = in_array(normalize_host((string) ($_SERVER['HTTP_HOST'] ?? 'localhost')), ['localhost', '127.0.0.1'], true);
$previewUrl = $isLocal ? ('/?__tenant=' . urlencode($slug)) : ('https://' . $fqdn);

$used = (int) $tenant['disk_used_bytes'];
$quotaBytes = max(1, (int) $tenant['quota_mb']) * 1048576;
$pct = min(100, (int) round(($used / $quotaBytes) * 100));
$meterCls = $pct >= 90 ? 'danger' : ($pct >= 75 ? 'warn' : '');

$backups = list_tenant_backups($slug);
$logsStmt = $pdo->prepare('SELECT * FROM deploy_logs WHERE tenant_id = ? OR tenant_slug = ? ORDER BY id DESC LIMIT 20');
$logsStmt->execute([$tenantId, $slug]);
$logs = $logsStmt->fetchAll();

sa_render_head($tenant['school_name']);
sa_render_shell_start('tenants', $tenant['school_name'], $user);
?>

<div class="page-head">
  <div>
    <h1><?= e($tenant['school_name']) ?></h1>
    <p>
      <a href="<?= e($previewUrl) ?>" target="_blank" rel="noopener" class="mono"><?= e($fqdn) ?> ↗</a>
      &middot; Versi <strong>v<?= (int) $tenant['deploy_version'] ?></strong>
      &middot;
      <?php if ($tenant['status'] === 'active'): ?>
        <span class="pill pill-ok">Aktif</span>
      <?php else: ?>
        <span class="pill pill-danger">Suspend</span>
      <?php endif; ?>
      &middot;
      <span class="pill <?= $tenant['mode'] === 'php_sqlite' ? 'pill-info' : 'pill-neutral' ?>">
        <?= $tenant['mode'] === 'php_sqlite' ? 'PHP + SQLite' : 'HTML Statis' ?>
      </span>
    </p>
  </div>
  <div class="actions-inline">
    <a href="/superadmin/tenant_files.php?id=<?= $tenantId ?>" class="btn btn-secondary" title="Editor File Cepat" aria-label="Editor File Cepat"><?= sa_btn('code', 'Editor File Cepat') ?></a>
    <a href="<?= e($previewUrl) ?>" target="_blank" rel="noopener" class="btn btn-secondary" title="Buka Website" aria-label="Buka Website"><?= sa_btn('external', 'Buka Website') ?></a>
    <form method="POST" style="margin:0;">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="toggle_status">
      <button type="submit" class="btn <?= $tenant['status'] === 'active' ? 'btn-danger' : 'btn-primary' ?>"
              title="<?= $tenant['status'] === 'active' ? 'Suspend Subdomain' : 'Aktifkan Subdomain' ?>"
              aria-label="<?= $tenant['status'] === 'active' ? 'Suspend Subdomain' : 'Aktifkan Subdomain' ?>"
              data-confirm-title="<?= $tenant['status'] === 'active' ? 'Suspend Subdomain' : 'Aktifkan Subdomain' ?>"
              data-confirm-ok="<?= $tenant['status'] === 'active' ? 'Ya, Suspend' : 'Ya, Aktifkan' ?>"
              data-confirm-variant="<?= $tenant['status'] === 'active' ? 'danger' : 'primary' ?>"
              data-confirm="<?= $tenant['status'] === 'active' ? 'Nonaktifkan subdomain ini (tampil maintenance & blokir SSL On-Demand)?' : 'Aktifkan kembali subdomain ini?' ?>">
        <?= sa_btn('power', $tenant['status'] === 'active' ? 'Suspend Subdomain' : 'Aktifkan Subdomain') ?>
      </button>
    </form>
  </div>
</div>

<!-- Panel Upload / Update ZIP -->
<section class="panel">
  <div class="panel-head">
    <div>
      <h2>Upload / Update File ZIP Web Sekolah</h2>
      <p>Unggah proyek web sekolah versi terbaru. Data siswa/guru &amp; foto upload sekolah tetap aman.</p>
    </div>
    <span class="pill pill-info">Maks <?= $maxZipMb ?> MB</span>
  </div>
  <div class="panel-body">
    <form method="POST" enctype="multipart/form-data" data-loading="Mengekstrak &amp; memvalidasi ZIP..." data-confirm="Upload dan deploy file ZIP ini ke website sekolah? Data persisten yang sudah ada akan dipertahankan bila dicentang." data-confirm-title="Konfirmasi Deploy ZIP" data-confirm-ok="Ya, Upload &amp; Deploy">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="upload_zip">

      <div class="dropzone" id="zipDropzone">
        <strong>Pilih atau seret file <code>.zip</code> web sekolah</strong>
        <span id="zipFileName">Belum ada file dipilih</span>
        <div style="margin-top:12px;">
          <input type="file" id="zipFileInput" name="zip_file" accept=".zip,application/zip" required>
        </div>
      </div>

      <div style="display:flex;gap:18px;flex-wrap:wrap;margin-top:14px;font-size:13px;">
        <label style="display:flex;align-items:center;gap:7px;cursor:pointer;">
          <input type="checkbox" name="preserve_data" value="1" checked>
          <span><strong>Pertahankan data persisten</strong> (lewati <code>data/</code>, <code>db/</code>, <code>storage/</code>, <code>uploads/</code>, <code>saas_data/</code>, <code>*.db</code>, <code>*.sqlite*</code>, <code>.env</code> yang sudah ada)</span>
        </label>
        <label style="display:flex;align-items:center;gap:7px;cursor:pointer;">
          <input type="checkbox" name="auto_backup" value="1" checked>
          <span>Backup kode lama otomatis sebelum ekstrak</span>
        </label>
      </div>

      <div class="form-actions">
        <button type="submit" class="btn btn-primary" title="Upload & Deploy ZIP" aria-label="Upload & Deploy ZIP"><?= sa_btn('upload', 'Upload & Deploy ZIP') ?></button>
      </div>
    </form>
  </div>
</section>

<div class="grid-2">
  <!-- Disk & Backup -->
  <section class="panel">
    <div class="panel-head">
      <div>
        <h2>Penyimpanan &amp; Backup</h2>
        <p>Pantau kuota dan buat cadangan ZIP 1 klik.</p>
      </div>
      <form method="POST" style="margin:0;" data-confirm="Hitung ulang total pemakaian disk subdomain ini sekarang?" data-confirm-title="Hitung Ulang Disk" data-confirm-ok="Ya, Hitung Ulang">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="refresh_disk">
        <button type="submit" class="btn btn-secondary btn-sm" title="Hitung Ulang Disk" aria-label="Hitung Ulang Disk"><?= sa_btn('reset', 'Hitung Ulang Disk') ?></button>
      </form>
    </div>
    <div class="panel-body">
      <div style="margin-bottom:14px;">
        <div style="display:flex;justify-content:space-between;font-size:13px;">
          <strong><?= e(format_bytes($used)) ?></strong>
          <span style="color:var(--text-muted);">dari <?= (int) $tenant['quota_mb'] ?> MB (<?= $pct ?>%)</span>
        </div>
        <div class="meter <?= $meterCls ?>" style="height:10px;"><span style="width:<?= $pct ?>%;"></span></div>
      </div>

      <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:16px;">
        <form method="POST" style="margin:0;" data-confirm="Buat cadangan ZIP penuh (kode + data + uploads) untuk subdomain ini?" data-confirm-title="Backup Penuh" data-confirm-ok="Ya, Backup Penuh">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="create_backup">
          <input type="hidden" name="backup_type" value="full">
          <button type="submit" class="btn btn-primary btn-sm" title="Backup Penuh (Kode + Data)" aria-label="Backup Penuh"><?= sa_btn('archive', 'Backup Penuh (Kode + Data)') ?></button>
        </form>
        <form method="POST" style="margin:0;" data-confirm="Buat cadangan kode website saja (tanpa folder data/uploads) untuk subdomain ini?" data-confirm-title="Backup Kode" data-confirm-ok="Ya, Backup Kode">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="create_backup">
          <input type="hidden" name="backup_type" value="code">
          <button type="submit" class="btn btn-secondary btn-sm" title="Backup Kode Saja" aria-label="Backup Kode Saja"><?= sa_btn('archive', 'Backup Kode Saja') ?></button>
        </form>
      </div>

      <?php if (empty($backups)): ?>
        <div class="hint">Belum ada file backup ZIP untuk subdomain ini.</div>
      <?php else: ?>
        <div class="table-wrap">
          <table class="data-table">
            <thead><tr><th>File Backup</th><th>Tipe</th><th>Ukuran</th><th>Aksi</th></tr></thead>
            <tbody>
              <?php foreach ($backups as $b): ?>
                <tr>
                  <td class="mono" style="font-size:11.5px;"><?= e($b['filename']) ?><br><span style="color:var(--text-muted);"><?= date('d M Y, H:i', $b['mtime']) ?></span></td>
                  <td><span class="pill <?= $b['type'] === 'full' ? 'pill-info' : 'pill-neutral' ?>"><?= $b['type'] === 'full' ? 'Full' : 'Kode' ?></span></td>
                  <td class="mono" style="font-size:12px;white-space:nowrap;"><?= e(format_bytes($b['size'])) ?></td>
                  <td>
                    <div class="actions-inline">
                      <a href="/superadmin/backup_download.php?id=<?= $tenantId ?>&amp;file=<?= urlencode($b['filename']) ?>" class="btn btn-secondary btn-sm" title="Unduh" aria-label="Unduh"><?= sa_btn('download', 'Unduh') ?></a>
                      <form method="POST" style="margin:0;">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="rollback">
                        <input type="hidden" name="backup_file" value="<?= e($b['filename']) ?>">
                        <button type="submit" class="btn btn-secondary btn-sm" title="Rollback" aria-label="Rollback" data-confirm-title="Konfirmasi Rollback" data-confirm-ok="Ya, Rollback" data-confirm="Rollback kode dari backup ini? File data/uploads tetap dipertahankan."><?= sa_btn('history', 'Rollback') ?></button>
                      </form>
                      <form method="POST" style="margin:0;">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="delete_backup">
                        <input type="hidden" name="backup_file" value="<?= e($b['filename']) ?>">
                        <button type="submit" class="btn btn-danger btn-sm btn-icon" title="Hapus backup" aria-label="Hapus backup" data-confirm-title="Hapus Backup" data-confirm-ok="Ya, Hapus" data-confirm-variant="danger" data-confirm="Hapus file backup ini?"><?= sa_icon('trash') ?></button>
                      </form>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </section>

  <!-- Edit Metadata -->
  <section class="panel">
    <div class="panel-head">
      <div>
        <h2>Pengaturan Subdomain</h2>
        <p>Ubah nama sekolah, mode, kuota disk, atau custom domain.</p>
      </div>
    </div>
    <div class="panel-body">
      <form method="POST" data-confirm="Simpan perubahan pengaturan subdomain sekolah ini?" data-confirm-title="Simpan Pengaturan" data-confirm-ok="Ya, Simpan">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="update_meta">
        <div class="form-grid">
          <div class="field full">
            <label for="school_name">Nama Sekolah</label>
            <input type="text" id="school_name" name="school_name" value="<?= e($tenant['school_name']) ?>" required>
          </div>
          <div class="field">
            <label for="mode">Mode</label>
            <select id="mode" name="mode">
              <option value="php_sqlite" <?= $tenant['mode'] === 'php_sqlite' ? 'selected' : '' ?>>PHP Native + SQLite</option>
              <option value="static" <?= $tenant['mode'] === 'static' ? 'selected' : '' ?>>HTML Statis</option>
            </select>
          </div>
          <div class="field">
            <label for="quota_mb">Kuota Disk (MB)</label>
            <input type="number" id="quota_mb" name="quota_mb" value="<?= (int) $tenant['quota_mb'] ?>" min="10" max="5000" required>
          </div>
          <div class="field">
            <label for="npsn">NPSN</label>
            <input type="text" id="npsn" name="npsn" value="<?= e((string) ($tenant['npsn'] ?? '')) ?>" class="mono">
          </div>
          <div class="field">
            <label for="custom_domain">Custom Domain (opsional)</label>
            <input type="text" id="custom_domain" name="custom_domain" value="<?= e((string) ($tenant['custom_domain'] ?? '')) ?>" class="mono" placeholder="sdn1.sch.id">
          </div>
          <div class="field">
            <label for="contact_person">Kontak Person</label>
            <input type="text" id="contact_person" name="contact_person" value="<?= e((string) ($tenant['contact_person'] ?? '')) ?>">
          </div>
          <div class="field">
            <label for="contact_phone">Telepon / WA</label>
            <input type="text" id="contact_phone" name="contact_phone" value="<?= e((string) ($tenant['contact_phone'] ?? '')) ?>">
          </div>
          <div class="field full">
            <label for="notes">Catatan Internal</label>
            <textarea id="notes" name="notes" rows="2"><?= e((string) ($tenant['notes'] ?? '')) ?></textarea>
          </div>
        </div>
        <div class="form-actions">
          <button type="submit" class="btn btn-primary" title="Simpan Perubahan" aria-label="Simpan Perubahan"><?= sa_btn('save', 'Simpan Perubahan') ?></button>
        </div>
      </form>
    </div>
  </section>
</div>

<!-- Riwayat Deploy Tenant -->
<section class="panel">
  <div class="panel-head">
    <div>
      <h2>Riwayat Deploy &amp; Aktivitas</h2>
      <p>20 catatan terakhir khusus subdomain <span class="mono"><?= e($slug) ?></span>.</p>
    </div>
  </div>
  <?php if (empty($logs)): ?>
    <div class="empty-state"><strong>Belum ada log untuk subdomain ini</strong></div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="data-table">
        <thead><tr><th>Aksi</th><th>Pelaku</th><th>Pesan</th><th>File ZIP</th><th>Waktu</th></tr></thead>
        <tbody>
          <?php foreach ($logs as $l): ?>
            <?php $badge = $l['status'] === 'ok' ? 'pill-ok' : ($l['status'] === 'error' ? 'pill-danger' : 'pill-info'); ?>
            <tr>
              <td><span class="pill <?= $badge ?>"><?= e($l['action']) ?></span></td>
              <td class="mono" style="font-size:12px;"><?= e($l['actor_username']) ?></td>
              <td style="font-size:12.5px;"><?= e($l['message']) ?></td>
              <td class="mono" style="font-size:11.5px;color:var(--text-muted);"><?= e((string) ($l['zip_filename'] ?: '-')) ?></td>
              <td style="font-size:11.5px;color:var(--text-muted);white-space:nowrap;"><?= e(format_datetime_id($l['created_at'])) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<!-- Zona Berbahaya -->
<section class="panel" style="border-color:var(--danger-border);">
  <div class="panel-head" style="border-bottom-color:var(--danger-border);">
    <div>
      <h2 style="color:var(--danger);">Hapus Subdomain Permanen</h2>
      <p>Menghapus seluruh kode website, database SQLite tenant, foto uploads, dan backup milik sekolah ini.</p>
    </div>
  </div>
  <div class="panel-body">
    <form method="POST" style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;" data-confirm="PERINGATAN: seluruh kode, database SQLite, foto uploads, dan backup subdomain ini akan dihapus PERMANEN. Lanjutkan?" data-confirm-title="Hapus Subdomain Permanen" data-confirm-ok="Ya, Hapus Permanen" data-confirm-variant="danger">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="delete_tenant">
      <input type="text" name="confirm_slug" placeholder="Ketik '<?= e($slug) ?>' untuk konfirmasi" class="mono" style="max-width:300px;" required>
      <button type="submit" class="btn btn-danger" title="Hapus Permanen" aria-label="Hapus Permanen"><?= sa_btn('trash', 'Hapus Permanen') ?></button>
    </form>
  </div>
</section>

<?php sa_render_shell_end(); ?>
