<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/zip_deployer.php';
require_once __DIR__ . '/includes/layout.php';

$user = require_superadmin();
$pdo = get_db();
$baseDomain = get_setting($pdo, 'base_domain', WEBSAAS_BASE_DOMAIN);
$defaultQuota = (int) get_setting($pdo, 'default_quota_mb', (string) WEBSAAS_DEFAULT_QUOTA_MB);
$maxZipMb = (int) get_setting($pdo, 'max_zip_mb', (string) WEBSAAS_MAX_ZIP_MB);

$error = '';
$form = [
    'slug' => '',
    'school_name' => '',
    'npsn' => '',
    'contact_person' => '',
    'contact_phone' => '',
    'mode' => 'php_sqlite',
    'quota_mb' => (string) $defaultQuota,
    'notes' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    foreach ($form as $k => $_) {
        $form[$k] = trim((string) ($_POST[$k] ?? ''));
    }

    $slug = normalize_slug($form['slug']);
    $form['slug'] = $slug;
    $mode = in_array($form['mode'], ['static', 'php_sqlite'], true) ? $form['mode'] : 'php_sqlite';
    $quotaMb = max(10, min(5000, (int) $form['quota_mb']));

    if ($form['school_name'] === '') {
        $error = 'Nama sekolah wajib diisi.';
    } elseif (!is_valid_slug($slug)) {
        $error = 'Subdomain tidak valid. Gunakan 3–40 karakter huruf kecil, angka, atau tanda hubung di tengah (tanpa "--").';
    } elseif (is_slug_reserved($pdo, $slug)) {
        $error = "Subdomain '{$slug}' masuk daftar dilindungi (bentrok dengan layanan sistem/eksisting). Pilih nama lain.";
    } elseif (get_tenant_by_slug($pdo, $slug) !== null) {
        $error = "Subdomain '{$slug}.{$baseDomain}' sudah terdaftar.";
    } else {
        // Buat folder tenant & halaman starter terlebih dahulu
        $siteDir = tenant_site_dir($slug);
        $backupsDir = tenant_backups_dir($slug);
        if (!is_dir($siteDir) && !@mkdir($siteDir, 0750, true)) {
            $error = 'Gagal membuat direktori tenant. Periksa izin folder storage/.';
        } else {
            @mkdir($backupsDir, 0750, true);
            $fqdn = $slug . '.' . $baseDomain;
            create_tenant_starter_page($siteDir, $form['school_name'], $fqdn);

            $stmt = $pdo->prepare(
                'INSERT INTO tenants (slug, school_name, npsn, contact_person, contact_phone, mode, status, quota_mb, notes)
                 VALUES (?, ?, ?, ?, ?, ?, \'active\', ?, ?)'
            );
            $stmt->execute([
                $slug,
                $form['school_name'],
                $form['npsn'] !== '' ? $form['npsn'] : null,
                $form['contact_person'] !== '' ? $form['contact_person'] : null,
                $form['contact_phone'] !== '' ? $form['contact_phone'] : null,
                $mode,
                $quotaMb,
                $form['notes'] !== '' ? $form['notes'] : null,
            ]);
            $tenantId = (int) $pdo->lastInsertId();
            $tenant = get_tenant_by_id($pdo, $tenantId);

            log_activity($pdo, $tenantId, $slug, $user['username'], 'tenant_created', 'ok', "Subdomain '{$fqdn}' dibuat (mode: {$mode}, kuota: {$quotaMb} MB).");

            // Jika superadmin langsung menyertakan file ZIP
            $uploaded = $_FILES['zip_file'] ?? null;
            if ($uploaded && ($uploaded['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                if (($uploaded['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
                    set_flash('warning', "Subdomain '{$fqdn}' berhasil dibuat dengan halaman starter, namun upload ZIP gagal (kode PHP upload: {$uploaded['error']}). Anda dapat upload ulang di halaman detail.");
                } else {
                    $ext = strtolower(pathinfo((string) ($uploaded['name'] ?? ''), PATHINFO_EXTENSION));
                    if ($ext !== 'zip') {
                        set_flash('warning', "Subdomain '{$fqdn}' dibuat dengan halaman starter, namun file yang dipilih bukan .zip.");
                    } else {
                        $deployRes = deploy_zip_to_tenant(
                            $pdo,
                            $tenant,
                            (string) $uploaded['tmp_name'],
                            (string) $uploaded['name'],
                            $user['username'],
                            false,
                            false
                        );
                        if ($deployRes['ok']) {
                            $msg = "Subdomain '{$fqdn}' berhasil dibuat! " . $deployRes['message'];
                            if (!empty($deployRes['warnings'])) {
                                $msg .= ' Catatan: ' . implode(' | ', $deployRes['warnings']);
                            }
                            set_flash('ok', $msg);
                        } else {
                            set_flash('warning', "Subdomain '{$fqdn}' dibuat dengan halaman starter, namun deploy ZIP gagal: " . $deployRes['message']);
                        }
                    }
                }
            } else {
                refresh_tenant_disk_usage($pdo, $tenantId, $slug);
                set_flash('ok', "Subdomain '{$fqdn}' berhasil dibuat dengan halaman starter \"Sedang Disiapkan\". Upload ZIP kapan saja di bawah ini.");
            }

            redirect_to('/superadmin/tenant_detail.php?id=' . $tenantId);
        }
    }
}

sa_render_head('Buat Subdomain Baru');
sa_render_shell_start('add_tenant', 'Buat Subdomain Baru', $user);
?>

<div class="page-head">
  <div>
    <h1>Buat Subdomain Sekolah Baru</h1>
    <p>Subdomain bisa dibuat kosong dulu (halaman starter otomatis) atau langsung dengan upload file ZIP.</p>
  </div>
  <a href="/superadmin/tenants.php" class="btn btn-secondary" title="Kembali ke Daftar" aria-label="Kembali ke Daftar"><?= sa_btn('back', 'Kembali ke Daftar') ?></a>
</div>

<?php if ($error !== ''): ?>
  <div class="notice notice-error"><?= e($error) ?></div>
  <div data-ws-toast="error" data-ws-msg="<?= e($error) ?>" hidden></div>
<?php endif; ?>

<form method="POST" enctype="multipart/form-data" data-loading="Membuat subdomain &amp; memproses ZIP..." data-confirm="Buat subdomain sekolah baru dengan pengaturan ini?" data-confirm-title="Konfirmasi Buat Subdomain" data-confirm-ok="Ya, Buat Subdomain">
  <?= csrf_field() ?>

  <section class="panel">
    <div class="panel-head">
      <div>
        <h2>Identitas Subdomain &amp; Sekolah</h2>
        <p>Pastikan nama subdomain mudah diingat dan belum dipakai layanan lain.</p>
      </div>
    </div>
    <div class="panel-body">
      <div class="form-grid">
        <div class="field full">
          <label for="school_name">Nama Sekolah <span class="req">*</span></label>
          <input type="text" id="school_name" name="school_name" value="<?= e($form['school_name']) ?>" placeholder="Contoh: SD Negeri Warukulon 01" required>
        </div>

        <div class="field">
          <label for="slugInput">Subdomain <span class="req">*</span></label>
          <div class="input-group">
            <input type="text" id="slugInput" name="slug" value="<?= e($form['slug']) ?>" class="mono" placeholder="sdn1warukulon" pattern="[a-z0-9][a-z0-9-]{1,38}[a-z0-9]" required>
            <span class="input-addon">.<?= e($baseDomain) ?></span>
          </div>
          <span class="hint">Preview: <strong class="mono" id="slugPreview" data-base="<?= e($baseDomain) ?>">https://namasekolah.<?= e($baseDomain) ?></strong></span>
        </div>

        <div class="field">
          <label for="mode">Mode Website <span class="req">*</span></label>
          <select id="mode" name="mode">
            <option value="php_sqlite" <?= $form['mode'] === 'php_sqlite' ? 'selected' : '' ?>>PHP Native + SQLite (admin sekolah bisa upload foto/data)</option>
            <option value="static" <?= $form['mode'] === 'static' ? 'selected' : '' ?>>HTML / CSS / JS Statis (tanpa eksekusi PHP)</option>
          </select>
          <span class="hint">Bisa diubah kapan saja dari halaman detail.</span>
        </div>

        <div class="field">
          <label for="npsn">NPSN (opsional)</label>
          <input type="text" id="npsn" name="npsn" value="<?= e($form['npsn']) ?>" class="mono" placeholder="20234567">
        </div>

        <div class="field">
          <label for="quota_mb">Kuota Disk (MB)</label>
          <input type="number" id="quota_mb" name="quota_mb" value="<?= e($form['quota_mb']) ?>" min="10" max="5000" required>
          <span class="hint">Default: <?= $defaultQuota ?> MB per sekolah.</span>
        </div>

        <div class="field">
          <label for="contact_person">Kontak Person (opsional)</label>
          <input type="text" id="contact_person" name="contact_person" value="<?= e($form['contact_person']) ?>" placeholder="Kepala Sekolah / Operator">
        </div>

        <div class="field">
          <label for="contact_phone">Nomor Telepon / WA (opsional)</label>
          <input type="text" id="contact_phone" name="contact_phone" value="<?= e($form['contact_phone']) ?>" placeholder="0812xxxxxxxx">
        </div>

        <div class="field full">
          <label for="notes">Catatan Internal (opsional)</label>
          <textarea id="notes" name="notes" rows="2" placeholder="Catatan paket, tanggal kontrak, dsb."><?= e($form['notes']) ?></textarea>
        </div>
      </div>
    </div>
  </section>

  <section class="panel">
    <div class="panel-head">
      <div>
        <h2>Upload File ZIP Proyek Web Sekolah (Opsional)</h2>
        <p>Kosongkan jika ingin membuat subdomain dulu dengan halaman starter otomatis.</p>
      </div>
    </div>
    <div class="panel-body">
      <div class="dropzone" id="zipDropzone">
        <strong>Pilih atau seret file <code>.zip</code> ke sini</strong>
        <span id="zipFileName">Belum ada file dipilih</span>
        <div style="margin-top:12px;">
          <input type="file" id="zipFileInput" name="zip_file" accept=".zip,application/zip">
        </div>
      </div>
      <ul class="checklist">
        <li>Batas maksimal upload: <strong><?= $maxZipMb ?> MB</strong> (total hasil ekstrak maks. <strong><?= WEBSAAS_MAX_EXTRACT_MB ?> MB</strong>).</li>
        <li>Folder pembungkus root tunggal (contoh: <code>websekolah/index.php</code>) otomatis dikupas.</li>
        <li>Anti Zip-Slip, anti symlink, dan blokir file skrip di dalam folder <code>uploads/</code> aktif otomatis.</li>
      </ul>

      <div class="form-actions">
        <button type="submit" class="btn btn-primary" title="Buat Subdomain Sekarang" aria-label="Buat Subdomain Sekarang"><?= sa_btn('plus', 'Buat Subdomain Sekarang') ?></button>
        <a href="/superadmin/tenants.php" class="btn btn-secondary" title="Batal" aria-label="Batal"><?= sa_btn('x', 'Batal') ?></a>
      </div>
    </div>
  </section>
</form>

<?php sa_render_shell_end(); ?>
