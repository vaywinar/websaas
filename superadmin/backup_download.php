<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/auth.php';

require_superadmin();
$pdo = get_db();

$tenantId = (int) ($_GET['id'] ?? 0);
$rawFile = (string) ($_GET['file'] ?? '');
$file = basename($rawFile);

if ($tenantId <= 0 || $file === '' || $file !== $rawFile || !str_ends_with(strtolower($file), '.zip')) {
    http_response_code(400);
    echo 'Permintaan backup tidak valid.';
    exit;
}

$tenant = get_tenant_by_id($pdo, $tenantId);
if (!$tenant) {
    http_response_code(404);
    echo 'Tenant tidak ditemukan.';
    exit;
}

$backupPath = tenant_backups_dir((string) $tenant['slug']) . '/' . $file;
if (!is_file($backupPath) || !is_path_within($backupPath, tenant_backups_dir((string) $tenant['slug']))) {
    http_response_code(404);
    echo 'File backup tidak ditemukan.';
    exit;
}

header('Content-Type: application/zip');
header('Content-Disposition: attachment; filename="' . $file . '"');
header('Content-Length: ' . (int) filesize($backupPath));
header('Cache-Control: no-store');
readfile($backupPath);
exit;
