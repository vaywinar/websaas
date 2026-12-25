<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';

$user = require_superadmin();
$pdo = get_db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $fullName = trim((string) ($_POST['full_name'] ?? ''));
    $currentPass = (string) ($_POST['current_password'] ?? '');
    $newPass = (string) ($_POST['new_password'] ?? '');
    $confirmPass = (string) ($_POST['confirm_password'] ?? '');

    $stmt = $pdo->prepare('SELECT * FROM superadmins WHERE id = ?');
    $stmt->execute([$user['id']]);
    $row = $stmt->fetch();

    if (!$row) {
        set_flash('error', 'Akun tidak ditemukan.');
    } elseif ($fullName === '') {
        set_flash('error', 'Nama lengkap wajib diisi.');
    } elseif ($newPass !== '') {
        if (!password_verify($currentPass, (string) $row['password_hash'])) {
            set_flash('error', 'Password saat ini salah.');
        } elseif (strlen($newPass) < 8) {
            set_flash('error', 'Password baru minimal 8 karakter.');
        } elseif ($newPass !== $confirmPass) {
            set_flash('error', 'Konfirmasi password baru tidak cocok.');
        } else {
            $hash = password_hash($newPass, PASSWORD_DEFAULT);
            $pdo->prepare('UPDATE superadmins SET full_name = ?, password_hash = ?, must_change_password = 0 WHERE id = ?')
                ->execute([$fullName, $hash, $user['id']]);
            $_SESSION['sa_full_name'] = $fullName;
            $_SESSION['sa_must_change_password'] = false;
            session_regenerate_id(true);
            log_activity($pdo, null, '', $user['username'], 'password_changed', 'ok', 'Password akun superadmin berhasil diperbarui.');
            set_flash('ok', 'Profil dan password berhasil diperbarui.');
            redirect_to('/superadmin/index.php');
        }
    } else {
        $pdo->prepare('UPDATE superadmins SET full_name = ? WHERE id = ?')->execute([$fullName, $user['id']]);
        $_SESSION['sa_full_name'] = $fullName;
        set_flash('ok', 'Nama profil berhasil diperbarui.');
    }
    redirect_to('/superadmin/account.php');
}

sa_render_head('Akun & Password');
sa_render_shell_start('account', 'Akun & Password', $user);
?>

<div class="page-head">
  <div>
    <h1>Akun &amp; Ganti Password</h1>
    <p>Username aktif: <strong class="mono">@<?= e($user['username']) ?></strong></p>
  </div>
</div>

<section class="panel" style="max-width:640px;">
  <div class="panel-body">
    <form method="POST" data-confirm="Simpan perubahan profil / password akun Anda?" data-confirm-title="Simpan Akun" data-confirm-ok="Ya, Simpan">
      <?= csrf_field() ?>
      <div class="form-grid">
        <div class="field full">
          <label for="full_name">Nama Lengkap</label>
          <input type="text" id="full_name" name="full_name" value="<?= e($user['full_name']) ?>" required>
        </div>
        <div class="field full">
          <label for="current_password">Password Saat Ini <?= $user['must_change_password'] ? '<span class="req">*</span>' : '(isi jika ingin ganti password)' ?></label>
          <input type="password" id="current_password" name="current_password" <?= $user['must_change_password'] ? 'required' : '' ?>>
        </div>
        <div class="field">
          <label for="new_password">Password Baru (min. 8 karakter)</label>
          <input type="password" id="new_password" name="new_password" minlength="8" <?= $user['must_change_password'] ? 'required' : '' ?>>
        </div>
        <div class="field">
          <label for="confirm_password">Konfirmasi Password Baru</label>
          <input type="password" id="confirm_password" name="confirm_password" minlength="8" <?= $user['must_change_password'] ? 'required' : '' ?>>
        </div>
      </div>
      <div class="form-actions">
        <button type="submit" class="btn btn-primary" title="Simpan Perubahan" aria-label="Simpan Perubahan"><?= sa_btn('save', 'Simpan Perubahan') ?></button>
      </div>
    </form>
  </div>
</section>

<?php sa_render_shell_end(); ?>
