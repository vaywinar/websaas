<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';

$user = require_superadmin();
$pdo = get_db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'create') {
        $username = strtolower(trim((string) ($_POST['username'] ?? '')));
        $fullName = trim((string) ($_POST['full_name'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');

        if (!preg_match('/^[a-z0-9_.-]{3,32}$/', $username)) {
            set_flash('error', 'Username harus 3–32 karakter (huruf kecil, angka, titik, underscore, atau tanda hubung).');
        } elseif ($fullName === '') {
            set_flash('error', 'Nama lengkap wajib diisi.');
        } elseif (strlen($password) < 8) {
            set_flash('error', 'Password minimal 8 karakter.');
        } else {
            try {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $pdo->prepare('INSERT INTO superadmins (username, password_hash, full_name, must_change_password) VALUES (?, ?, ?, 1)')
                    ->execute([$username, $hash, $fullName]);
                log_activity($pdo, null, '', $user['username'], 'admin_created', 'ok', "Akun superadmin baru '{$username}' ditambahkan.");
                set_flash('ok', "Superadmin '{$username}' berhasil dibuat (wajib ganti password saat login pertama).");
            } catch (PDOException) {
                set_flash('error', "Username '{$username}' sudah digunakan.");
            }
        }
        redirect_to('/superadmin/admins.php');
    }

    if ($action === 'toggle') {
        $id = (int) ($_POST['admin_id'] ?? 0);
        if ($id === $user['id']) {
            set_flash('error', 'Anda tidak dapat menonaktifkan akun Anda sendiri.');
        } else {
            $stmt = $pdo->prepare('SELECT username, is_active FROM superadmins WHERE id = ?');
            $stmt->execute([$id]);
            $row = $stmt->fetch();
            if ($row) {
                $next = ((int) $row['is_active']) === 1 ? 0 : 1;
                $pdo->prepare('UPDATE superadmins SET is_active = ? WHERE id = ?')->execute([$next, $id]);
                log_activity($pdo, null, '', $user['username'], 'admin_toggled', 'info', "Status superadmin '{$row['username']}' diubah menjadi " . ($next ? 'aktif' : 'nonaktif') . '.');
                set_flash('ok', "Status akun '{$row['username']}' diperbarui.");
            }
        }
        redirect_to('/superadmin/admins.php');
    }
}

$admins = $pdo->query('SELECT id, username, full_name, is_active, must_change_password, last_login_at, created_at FROM superadmins ORDER BY id ASC')->fetchAll();

sa_render_head('Kelola Superadmin');
sa_render_shell_start('admins', 'Kelola Superadmin', $user);
?>

<div class="page-head">
  <div>
    <h1>Kelola Akun Superadmin</h1>
    <p>Tambahkan atau nonaktifkan pengelola panel Eduvay WebSaaS.</p>
  </div>
</div>

<section class="panel">
  <div class="panel-head"><h2>Tambah Superadmin Baru</h2></div>
  <div class="panel-body">
    <form method="POST" data-confirm="Tambahkan akun superadmin baru ini?" data-confirm-title="Tambah Superadmin" data-confirm-ok="Ya, Tambahkan">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="create">
      <div class="form-grid">
        <div class="field">
          <label for="username">Username</label>
          <input type="text" id="username" name="username" class="mono" placeholder="admin2" required>
        </div>
        <div class="field">
          <label for="full_name">Nama Lengkap</label>
          <input type="text" id="full_name" name="full_name" placeholder="Nama Pengelola" required>
        </div>
        <div class="field full">
          <label for="password">Password Awal (min. 8 karakter)</label>
          <input type="password" id="password" name="password" minlength="8" required>
        </div>
      </div>
      <div class="form-actions">
        <button type="submit" class="btn btn-primary" title="Tambah Superadmin" aria-label="Tambah Superadmin"><?= sa_btn('user_plus', 'Tambah Superadmin') ?></button>
      </div>
    </form>
  </div>
</section>

<section class="panel">
  <div class="table-wrap">
    <table class="data-table">
      <thead><tr><th>Username</th><th>Nama</th><th>Status</th><th>Login Terakhir</th><th></th></tr></thead>
      <tbody>
        <?php foreach ($admins as $a): ?>
          <tr>
            <td class="mono"><strong><?= e($a['username']) ?></strong><?= ((int) $a['id'] === $user['id']) ? ' <span class="pill pill-info">Anda</span>' : '' ?></td>
            <td><?= e($a['full_name']) ?></td>
            <td>
              <?php if ((int) $a['is_active'] === 1): ?>
                <span class="pill pill-ok">Aktif</span>
              <?php else: ?>
                <span class="pill pill-danger">Nonaktif</span>
              <?php endif; ?>
            </td>
            <td style="font-size:12px;color:var(--text-muted);"><?= e(format_datetime_id($a['last_login_at'])) ?></td>
            <td style="text-align:right;">
              <?php if ((int) $a['id'] !== $user['id']): ?>
                <form method="POST" style="margin:0;display:inline;" data-confirm="<?= (int) $a['is_active'] === 1 ? 'Nonaktifkan akun superadmin ' . e($a['username']) . '?' : 'Aktifkan kembali akun superadmin ' . e($a['username']) . '?' ?>" data-confirm-title="Ubah Status Superadmin" data-confirm-ok="Ya, Ubah Status" data-confirm-variant="<?= (int) $a['is_active'] === 1 ? 'danger' : 'primary' ?>">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="toggle">
                  <input type="hidden" name="admin_id" value="<?= (int) $a['id'] ?>">
                  <button type="submit" class="btn btn-secondary btn-sm" title="<?= (int) $a['is_active'] === 1 ? 'Nonaktifkan' : 'Aktifkan' ?>" aria-label="<?= (int) $a['is_active'] === 1 ? 'Nonaktifkan' : 'Aktifkan' ?>">
                    <?= sa_btn('power', (int) $a['is_active'] === 1 ? 'Nonaktifkan' : 'Aktifkan') ?>
                  </button>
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
