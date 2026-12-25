<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/auth.php';
require_once __DIR__ . '/includes/layout.php';

if (current_superadmin() !== null) {
    redirect_to('/superadmin/index.php');
}

$pdo = get_db();
$error = '';
$usernameVal = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $usernameVal = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    $res = attempt_superadmin_login($pdo, $usernameVal, $password);
    if ($res['ok']) {
        if (!empty($res['must_change_password'])) {
            redirect_to('/superadmin/account.php');
        }
        redirect_to('/superadmin/index.php');
    }
    $error = $res['message'];
}

$baseDomain = get_setting($pdo, 'base_domain', WEBSAAS_BASE_DOMAIN);
sa_render_head('Login Superadmin');
?>
<div class="login-body">
  <div class="login-card">
    <div class="login-brand">
      <div class="brand-mark">EW</div>
      <div>
        <div class="brand-title"><?= e(WEBSAAS_APP_NAME) ?></div>
        <div class="brand-sub"><?= e(WEBSAAS_PANEL_SUBDOMAIN . '.' . $baseDomain) ?></div>
      </div>
    </div>
    <h1>Masuk Panel Superadmin</h1>
    <p class="subtitle">Kelola subdomain website sekolah, upload paket ZIP, backup, dan kuota penyimpanan.</p>

    <?php if ($error !== ''): ?>
      <div class="notice notice-error"><?= e($error) ?></div>
      <div data-ws-toast="error" data-ws-msg="<?= e($error) ?>" hidden></div>
    <?php endif; ?>

    <form method="POST" data-loading="Memverifikasi...">
      <?= csrf_field() ?>
      <div class="field" style="margin-bottom:12px;">
        <label for="username">Username</label>
        <input type="text" id="username" name="username" value="<?= e($usernameVal) ?>" required autofocus autocomplete="username">
      </div>
      <div class="field" style="margin-bottom:18px;">
        <label for="password">Password</label>
        <input type="password" id="password" name="password" required autocomplete="current-password">
      </div>
      <button type="submit" class="btn btn-primary btn-keep-label" style="width:100%;padding:10px;"><?= sa_btn('login', 'Masuk') ?></button>
    </form>

    <div style="margin-top:18px;text-align:center;">
      <button type="button" class="btn btn-secondary btn-icon" id="themeToggle" title="Ganti tema" aria-label="Ganti tema">☾</button>
    </div>
  </div>
</div>
</body></html>
