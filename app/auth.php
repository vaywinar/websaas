<?php
/**
 * app/auth.php — Autentikasi Superadmin, Session Hardening, CSRF, & Rate Limit Brute Force
 */

declare(strict_types=1);

require_once __DIR__ . '/db.php';

function start_superadmin_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    if (!headers_sent()) {
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        session_name('WEBSAAS_SESS');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => is_https_request(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    if (!headers_sent()) {
        session_start();
    }

    // Timeout sesi tidak aktif
    if (session_status() === PHP_SESSION_ACTIVE) {
        $now = time();
        if (!empty($_SESSION['sa_last_activity']) && ($now - (int) $_SESSION['sa_last_activity']) > WEBSAAS_SESSION_TTL_SECONDS) {
            $_SESSION = [];
            if (!headers_sent()) {
                session_regenerate_id(true);
            }
        }
        $_SESSION['sa_last_activity'] = $now;
    }
}

function current_superadmin(): ?array
{
    start_superadmin_session();
    if (empty($_SESSION['sa_id'])) {
        return null;
    }
    return [
        'id' => (int) $_SESSION['sa_id'],
        'username' => (string) ($_SESSION['sa_username'] ?? ''),
        'full_name' => (string) ($_SESSION['sa_full_name'] ?? ''),
        'must_change_password' => (bool) ($_SESSION['sa_must_change_password'] ?? false),
    ];
}

function require_superadmin(): array
{
    $user = current_superadmin();
    if ($user === null) {
        redirect_to('/superadmin/login.php');
    }

    // Jika akun masih memakai password awal, paksa ganti password kecuali sudah di halaman profile/logout.
    // Gunakan REQUEST_URI (bukan SCRIPT_NAME) karena di FrankenPHP rewrite * /router.php membuat SCRIPT_NAME selalu '/router.php'.
    $reqPath = (string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) ?: '');
    $script = basename($reqPath !== '' ? $reqPath : (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    if ($user['must_change_password'] && !in_array($script, ['account.php', 'logout.php'], true)) {
        set_flash('warning', 'Demi keamanan, silakan ganti password awal Anda terlebih dahulu.');
        redirect_to('/superadmin/account.php');
    }

    return $user;
}

function is_login_locked(PDO $pdo, string $username, string $ip): array
{
    $windowStart = time() - WEBSAAS_LOGIN_LOCKOUT_SECONDS;

    // Bersihkan catatan lama sesekali
    $pdo->prepare('DELETE FROM login_attempts WHERE attempted_at < ?')->execute([$windowStart]);

    $stmt = $pdo->prepare(
        'SELECT COUNT(*) AS cnt, MIN(attempted_at) AS oldest
         FROM login_attempts
         WHERE ip_address = ? AND username = ? AND attempted_at >= ?'
    );
    $stmt->execute([$ip, strtolower(trim($username)), $windowStart]);
    $row = $stmt->fetch();
    $attempts = (int) ($row['cnt'] ?? 0);

    if ($attempts >= WEBSAAS_LOGIN_MAX_ATTEMPTS) {
        $retryAfter = max(1, ((int) $row['oldest'] + WEBSAAS_LOGIN_LOCKOUT_SECONDS) - time());
        return ['locked' => true, 'attempts' => $attempts, 'retry_after' => $retryAfter];
    }

    return ['locked' => false, 'attempts' => $attempts, 'retry_after' => 0];
}

function record_failed_login(PDO $pdo, string $username, string $ip): void
{
    $pdo->prepare('INSERT INTO login_attempts (username, ip_address, attempted_at) VALUES (?, ?, ?)')
        ->execute([strtolower(trim($username)), $ip, time()]);
}

function clear_failed_logins(PDO $pdo, string $username, string $ip): void
{
    $pdo->prepare('DELETE FROM login_attempts WHERE ip_address = ? AND username = ?')
        ->execute([$ip, strtolower(trim($username))]);
}

function attempt_superadmin_login(PDO $pdo, string $username, string $password): array
{
    $normUser = strtolower(trim($username));
    $ip = client_ip();

    if ($normUser === '' || $password === '') {
        return ['ok' => false, 'message' => 'Username dan password wajib diisi.'];
    }

    $lock = is_login_locked($pdo, $normUser, $ip);
    if ($lock['locked']) {
        $minutes = (int) ceil($lock['retry_after'] / 60);
        return ['ok' => false, 'message' => "Terlalu banyak percobaan login gagal. Coba lagi dalam {$minutes} menit."];
    }

    $stmt = $pdo->prepare('SELECT * FROM superadmins WHERE LOWER(username) = ? LIMIT 1');
    $stmt->execute([$normUser]);
    $admin = $stmt->fetch();

    if (!$admin || (int) $admin['is_active'] !== 1 || !password_verify($password, (string) $admin['password_hash'])) {
        record_failed_login($pdo, $normUser, $ip);
        log_activity($pdo, null, '', $normUser, 'login_failed', 'error', 'Percobaan login superadmin gagal.');
        return ['ok' => false, 'message' => 'Username atau password salah.'];
    }

    clear_failed_logins($pdo, $normUser, $ip);

    // Rehash otomatis bila algoritma default PHP meningkat
    if (password_needs_rehash((string) $admin['password_hash'], PASSWORD_DEFAULT)) {
        $newHash = password_hash($password, PASSWORD_DEFAULT);
        $pdo->prepare('UPDATE superadmins SET password_hash = ? WHERE id = ?')->execute([$newHash, (int) $admin['id']]);
    }

    $pdo->prepare('UPDATE superadmins SET last_login_at = CURRENT_TIMESTAMP WHERE id = ?')->execute([(int) $admin['id']]);

    start_superadmin_session();
    if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
        session_regenerate_id(true);
    }
    $_SESSION['sa_id'] = (int) $admin['id'];
    $_SESSION['sa_username'] = (string) $admin['username'];
    $_SESSION['sa_full_name'] = (string) $admin['full_name'];
    $_SESSION['sa_must_change_password'] = ((int) $admin['must_change_password']) === 1;
    $_SESSION['sa_last_activity'] = time();
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

    log_activity($pdo, null, '', (string) $admin['username'], 'login', 'ok', 'Superadmin berhasil masuk.');

    return ['ok' => true, 'message' => 'Berhasil login.', 'must_change_password' => $_SESSION['sa_must_change_password']];
}

function logout_superadmin(): void
{
    start_superadmin_session();
    $user = $_SESSION['sa_username'] ?? '';
    if ($user !== '') {
        try {
            log_activity(get_db(), null, '', $user, 'logout', 'info', 'Superadmin keluar.');
        } catch (Throwable) {
        }
    }
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], (bool) $params['secure'], (bool) $params['httponly']);
    }
    session_destroy();
}

function csrf_token(): string
{
    start_superadmin_session();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return (string) $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf_token(?string $submitted = null): bool
{
    start_superadmin_session();
    $sessionToken = (string) ($_SESSION['csrf_token'] ?? '');
    if ($sessionToken === '') {
        return false;
    }
    $token = $submitted ?? (string) ($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    return $token !== '' && hash_equals($sessionToken, $token);
}

function require_csrf(): void
{
    if (!verify_csrf_token()) {
        http_response_code(403);
        echo 'Token keamanan (CSRF) tidak valid. Silakan muat ulang halaman dan coba lagi.';
        exit;
    }
}
