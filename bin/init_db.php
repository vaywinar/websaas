#!/usr/bin/env php
<?php
/**
 * bin/init_db.php — Inisialisasi database pusat master.sqlite via CLI
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Hanya dapat dijalankan melalui CLI.');
}

require_once __DIR__ . '/../app/db.php';

$pdo = get_db();
$adminCount = (int) $pdo->query('SELECT COUNT(*) FROM superadmins')->fetchColumn();
$reservedCount = (int) $pdo->query('SELECT COUNT(*) FROM reserved_subdomains')->fetchColumn();
$tenantCount = (int) $pdo->query('SELECT COUNT(*) FROM tenants')->fetchColumn();

echo "OK: master.sqlite siap di " . WEBSAAS_MASTER_DB . PHP_EOL;
echo "    Superadmins : {$adminCount}" . PHP_EOL;
echo "    Reserved    : {$reservedCount}" . PHP_EOL;
echo "    Tenants     : {$tenantCount}" . PHP_EOL;
