<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';

$user = require_superadmin();
$pdo = get_db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $baseDomain = strtolower(trim((string) ($_POST['base_domain'] ?? '')));
    $defaultQuota = max(10, min(5000, (int) ($_POST['default_quota_mb'] ?? WEBSAAS_DEFAULT_QUOTA_MB)));
    $maxZipMb = max(5, min(250, (int) ($_POST['max_zip_mb'] ?? WEBSAAS_MAX_ZIP_MB)));

    if (!is_valid_domain($baseDomain)) {
        set_flash('error', 'Format domain inti tidak valid (contoh: eduvay.my.id).');
    } else {
        set_setting($pdo, 'base_domain', $baseDomain);
        set_setting($pdo, 'default_quota_mb', (string) $defaultQuota);
        set_setting($pdo, 'max_zip_mb', (string) $maxZipMb);
        log_activity($pdo, null, '', $user['username'], 'settings_updated', 'ok', "Pengaturan diperbarui: domain={$baseDomain}, quota={$defaultQuota}MB, max_zip={$maxZipMb}MB.");
        set_flash('ok', 'Pengaturan sistem berhasil disimpan.');
    }
    redirect_to('/superadmin/settings.php');
}

$baseDomain = get_setting($pdo, 'base_domain', WEBSAAS_BASE_DOMAIN);
$defaultQuota = (int) get_setting($pdo, 'default_quota_mb', (string) WEBSAAS_DEFAULT_QUOTA_MB);
$maxZipMb = (int) get_setting($pdo, 'max_zip_mb', (string) WEBSAAS_MAX_ZIP_MB);

sa_render_head('Pengaturan Sistem');
sa_render_shell_start('settings', 'Pengaturan Sistem', $user);
?>

<div class="page-head">
  <div>
    <h1>Pengaturan Sistem</h1>
    <p>Konfigurasi global domain inti, kuota default tenant, dan batas upload ZIP.</p>
  </div>
</div>

<section class="panel">
  <div class="panel-body">
    <form method="POST" data-confirm="Simpan perubahan pengaturan sistem global ini?" data-confirm-title="Simpan Pengaturan Sistem" data-confirm-ok="Ya, Simpan">
      <?= csrf_field() ?>
      <div class="form-grid">
        <div class="field full">
          <label for="base_domain">Domain Inti</label>
          <input type="text" id="base_domain" name="base_domain" value="<?= e($baseDomain) ?>" class="mono" required>
          <span class="hint">Perhatikan: mengubah domain inti mempengaruhi resolusi subdomain baru &amp; endpoint Caddy <code>check-domain.php</code>.</span>
        </div>
        <div class="field">
          <label for="default_quota_mb">Kuota Disk Default per Tenant (MB)</label>
          <input type="number" id="default_quota_mb" name="default_quota_mb" value="<?= $defaultQuota ?>" min="10" max="5000" required>
        </div>
        <div class="field">
          <label for="max_zip_mb">Batas Maksimal Upload ZIP (MB)</label>
          <input type="number" id="max_zip_mb" name="max_zip_mb" value="<?= $maxZipMb ?>" min="5" max="250" required>
          <span class="hint">Pastikan nilai <code>upload_max_filesize</code> &amp; <code>post_max_size</code> di PHP ini VPS minimal sama atau lebih besar.</span>
        </div>
      </div>
      <div class="form-actions">
        <button type="submit" class="btn btn-primary" title="Simpan Pengaturan" aria-label="Simpan Pengaturan"><?= sa_btn('save', 'Simpan Pengaturan') ?></button>
      </div>
    </form>
  </div>
</section>

<section class="panel">
  <div class="panel-head"><h2>Informasi Lingkungan Server (PHP)</h2></div>
  <div class="panel-body">
    <dl class="kv">
      <dt>Versi PHP</dt><dd class="mono"><?= e(PHP_VERSION) ?></dd>
      <dt>Ekstensi ZipArchive</dt><dd><?= class_exists('ZipArchive') ? '<span class="pill pill-ok">Aktif</span>' : '<span class="pill pill-danger">Tidak Aktif</span>' ?></dd>
      <dt>Ekstensi PDO SQLite</dt><dd><?= extension_loaded('pdo_sqlite') ? '<span class="pill pill-ok">Aktif</span>' : '<span class="pill pill-danger">Tidak Aktif</span>' ?></dd>
      <dt>upload_max_filesize</dt><dd class="mono"><?= e((string) ini_get('upload_max_filesize')) ?></dd>
      <dt>post_max_size</dt><dd class="mono"><?= e((string) ini_get('post_max_size')) ?></dd>
      <dt>Direktori Storage</dt><dd class="mono"><?= e(WEBSAAS_STORAGE_DIR) ?></dd>
      <dt>Database Pusat</dt><dd class="mono"><?= e(WEBSAAS_MASTER_DB) ?></dd>
    </dl>
  </div>
</section>

<?php sa_render_shell_end(); ?>
