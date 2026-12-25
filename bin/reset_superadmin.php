#!/usr/bin/env php
<?php
/**
 * bin/reset_superadmin.php — Reset password / buat akun superadmin via CLI
 *
 * Pemakaian:
 *   php bin/reset_superadmin.php <username> <password_baru> [nama_lengkap]
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Hanya dapat dijalankan melalui CLI.');
}

require_once __DIR__ . '/../app/db.php';

$username = strtolower(trim((string) ($argv[1] ?? '')));
$password = (string) ($argv[2] ?? '');
$fullName = trim((string) ($argv[3] ?? 'Super Administrator'));

if ($username === '' || $password === '') {
    fwrite(STDERR, "Pemakaian: php bin/reset_superadmin.php <username> <password_baru> [nama_lengkap]\n");
    exit(1);
}

if (strlen($password) < 8) {
    fwrite(STDERR, "Error: password minimal 8 karakter.\n");
    exit(1);
}

$pdo = get_db();
$hash = password_hash($password, PASSWORD_DEFAULT);

$stmt = $pdo->prepare('SELECT id FROM superadmins WHERE LOWER(username) = ?');
$stmt->execute([$username]);
$existingId = $stmt->fetchColumn();

if ($existingId !== false) {
    $pdo->prepare('UPDATE superadmins SET password_hash = ?, is_active = 1, must_change_password = 0 WHERE id = ?')
        ->execute([$hash, (int) $existingId]);
    log_activity($pdo, null, '', 'cli', 'admin_password_reset', 'info', "Password superadmin '{$username}' direset via CLI.");
    echo "OK: password akun '{$username}' berhasil diperbarui.\n";
} else {
    $pdo->prepare('INSERT INTO superadmins (username, password_hash, full_name, is_active, must_change_password) VALUES (?, ?, ?, 1, 0)')
        ->execute([$username, $hash, $fullName]);
    log_activity($pdo, null, '', 'cli', 'admin_created_cli', 'ok', "Akun superadmin '{$username}' dibuat via CLI.");
    echo "OK: akun superadmin '{$username}' berhasil dibuat.\n";
}
