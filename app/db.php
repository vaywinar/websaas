<?php
/**
 * app/db.php — Koneksi SQLite Pusat (storage/master.sqlite) + Auto-Schema
 *
 * Menggunakan WAL mode + busy_timeout = 5000 + foreign keys agar aman
 * untuk operasi baca/tulis bersamaan tanpa lock singkat.
 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/helpers.php';

function get_db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dbPath = WEBSAAS_MASTER_DB;
    $dbDir = dirname($dbPath);
    if (!is_dir($dbDir)) {
        @mkdir($dbDir, 0750, true);
    }

    $pdo = new PDO('sqlite:' . $dbPath);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA busy_timeout = 5000');
    $pdo->exec('PRAGMA foreign_keys = ON');
    try {
        $pdo->exec('PRAGMA journal_mode = WAL');
        $pdo->exec('PRAGMA synchronous = NORMAL');
    } catch (Throwable) {
        // Fallback diam jika filesystem tidak mendukung WAL
    }

    ensure_master_schema($pdo);
    return $pdo;
}

/**
 * Reset singleton koneksi (berguna untuk pengujian CLI).
 */
function reset_db_cache(): void
{
    // Gunakan Reflection pada fungsi tidak perlu; CLI test cukup jalankan proses terpisah
}

function ensure_master_schema(PDO $pdo): void
{
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS superadmins (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            username TEXT UNIQUE NOT NULL,
            password_hash TEXT NOT NULL,
            full_name TEXT NOT NULL DEFAULT 'Super Administrator',
            is_active INTEGER NOT NULL DEFAULT 1,
            must_change_password INTEGER NOT NULL DEFAULT 0,
            last_login_at DATETIME NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        );

        CREATE TABLE IF NOT EXISTS tenants (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            slug TEXT UNIQUE NOT NULL,
            school_name TEXT NOT NULL,
            npsn TEXT NULL,
            contact_person TEXT NULL,
            contact_phone TEXT NULL,
            mode TEXT NOT NULL DEFAULT 'php_sqlite' CHECK(mode IN ('static', 'php_sqlite')),
            status TEXT NOT NULL DEFAULT 'active' CHECK(status IN ('active', 'suspended')),
            quota_mb INTEGER NOT NULL DEFAULT 250,
            disk_used_bytes INTEGER NOT NULL DEFAULT 0,
            custom_domain TEXT UNIQUE NULL,
            deploy_version INTEGER NOT NULL DEFAULT 0,
            notes TEXT NULL,
            last_deploy_at DATETIME NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        );

        CREATE TABLE IF NOT EXISTS reserved_subdomains (
            slug TEXT PRIMARY KEY NOT NULL,
            reason TEXT NOT NULL DEFAULT 'Layanan sistem / eksisting',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        );

        CREATE TABLE IF NOT EXISTS deploy_logs (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            tenant_id INTEGER NULL,
            tenant_slug TEXT NOT NULL DEFAULT '',
            actor_username TEXT NOT NULL DEFAULT 'system',
            action TEXT NOT NULL,
            zip_filename TEXT NULL,
            file_count INTEGER NOT NULL DEFAULT 0,
            skipped_count INTEGER NOT NULL DEFAULT 0,
            total_bytes INTEGER NOT NULL DEFAULT 0,
            status TEXT NOT NULL DEFAULT 'ok' CHECK(status IN ('ok', 'error', 'info')),
            message TEXT NOT NULL DEFAULT '',
            ip_address TEXT NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE SET NULL
        );

        CREATE TABLE IF NOT EXISTS login_attempts (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            username TEXT NOT NULL,
            ip_address TEXT NOT NULL,
            attempted_at INTEGER NOT NULL
        );

        CREATE TABLE IF NOT EXISTS settings (
            key TEXT PRIMARY KEY NOT NULL,
            value TEXT NOT NULL,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        );

        CREATE INDEX IF NOT EXISTS idx_tenants_status ON tenants(status);
        CREATE INDEX IF NOT EXISTS idx_tenants_custom_domain ON tenants(custom_domain);
        CREATE INDEX IF NOT EXISTS idx_deploy_logs_tenant ON deploy_logs(tenant_id, created_at DESC);
        CREATE INDEX IF NOT EXISTS idx_deploy_logs_created_at ON deploy_logs(created_at);
        CREATE INDEX IF NOT EXISTS idx_login_attempts_lookup ON login_attempts(ip_address, username, attempted_at);
    ");

    // Seed daftar reserved subdomain default (INSERT OR IGNORE agar aman dipanggil berulang)
    $insReserved = $pdo->prepare('INSERT OR IGNORE INTO reserved_subdomains (slug, reason) VALUES (?, ?)');
    $reasons = [
        'www' => 'Website utama shared hosting',
        'edu' => 'Aplikasi Eduvay eksisting (shared hosting)',
        'vps' => 'Eduvay LMS Laravel Octane (VPS port 8000)',
        'absen-vps' => 'Warukulon Absensi (VPS port 8001)',
        'ws-vps' => 'Eduvay Realtime WebSocket (VPS port 3002)',
        'panel' => 'Panel Superadmin WebSaaS',
        'mail' => 'Layanan email domain',
        'webmail' => 'Layanan webmail domain',
        'cpanel' => 'Panel shared hosting lama',
        'whm' => 'Panel hosting',
        'ftp' => 'Layanan FTP',
    ];
    foreach (WEBSAAS_DEFAULT_RESERVED_SUBDOMAINS as $slug) {
        $insReserved->execute([$slug, $reasons[$slug] ?? 'Reserved sistem']);
    }

    // Seed default settings
    $insSetting = $pdo->prepare('INSERT OR IGNORE INTO settings (key, value) VALUES (?, ?)');
    $insSetting->execute(['base_domain', WEBSAAS_BASE_DOMAIN]);
    $insSetting->execute(['default_quota_mb', (string) WEBSAAS_DEFAULT_QUOTA_MB]);
    $insSetting->execute(['max_zip_mb', (string) WEBSAAS_MAX_ZIP_MB]);

    // Seed akun superadmin awal jika tabel masih kosong
    $count = (int) $pdo->query('SELECT COUNT(*) FROM superadmins')->fetchColumn();
    if ($count === 0) {
        $defaultUser = 'superadmin';
        $defaultPass = 'EduvayAdmin#2026';
        $hash = password_hash($defaultPass, PASSWORD_DEFAULT);
        $stmt = $pdo->prepare(
            'INSERT INTO superadmins (username, password_hash, full_name, must_change_password) VALUES (?, ?, ?, 1)'
        );
        $stmt->execute([$defaultUser, $hash, 'Super Administrator']);

        // Catat di log inisialisasi (tanpa menulis password ke DB/log)
        $pdo->prepare(
            "INSERT INTO deploy_logs (tenant_slug, actor_username, action, status, message, ip_address)
             VALUES ('', 'system', 'init_db', 'info', 'Database pusat diinisialisasi. Akun superadmin awal dibuat (wajib ganti password).', 'cli')"
        )->execute();
    }
}

/**
 * Catat aktivitas ke deploy_logs.
 */
function log_activity(
    PDO $pdo,
    ?int $tenantId,
    string $tenantSlug,
    string $actor,
    string $action,
    string $status,
    string $message,
    ?string $zipFilename = null,
    int $fileCount = 0,
    int $skippedCount = 0,
    int $totalBytes = 0
): void {
    $stmt = $pdo->prepare(
        'INSERT INTO deploy_logs
         (tenant_id, tenant_slug, actor_username, action, zip_filename, file_count, skipped_count, total_bytes, status, message, ip_address)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $tenantId,
        $tenantSlug,
        $actor,
        $action,
        $zipFilename,
        $fileCount,
        $skippedCount,
        $totalBytes,
        $status,
        $message,
        client_ip(),
    ]);

    prune_deploy_logs($pdo);
}

/**
 * Pangkas deploy_logs lama agar ukuran database pusat tetap terkendali.
 * Menghapus baris lebih tua dari $maxDays hari (UTC) dan memangkas bila
 * total baris melebihi $maxRows (menyisakan baris terbaru).
 */
function prune_deploy_logs(
    PDO $pdo,
    int $maxDays = WEBSAAS_LOG_RETENTION_DAYS,
    int $maxRows = WEBSAAS_LOG_MAX_ROWS
): int {
    $deleted = 0;

    if ($maxDays > 0) {
        $cutoffUtc = gmdate('Y-m-d H:i:s', time() - ($maxDays * 86400));
        $delAge = $pdo->prepare('DELETE FROM deploy_logs WHERE created_at < ?');
        $delAge->execute([$cutoffUtc]);
        $deleted += $delAge->rowCount();
    }

    if ($maxRows > 0) {
        $hasOverflow = $pdo->prepare('SELECT 1 FROM deploy_logs ORDER BY id DESC LIMIT 1 OFFSET ?');
        $hasOverflow->execute([$maxRows]);
        if ($hasOverflow->fetchColumn() !== false) {
            $delCap = $pdo->prepare(
                'DELETE FROM deploy_logs WHERE id NOT IN (SELECT id FROM deploy_logs ORDER BY id DESC LIMIT ?)'
            );
            $delCap->execute([$maxRows]);
            $deleted += $delCap->rowCount();
        }
    }

    return $deleted;
}

function get_setting(PDO $pdo, string $key, string $default = ''): string
{
    $stmt = $pdo->prepare('SELECT value FROM settings WHERE key = ?');
    $stmt->execute([$key]);
    $val = $stmt->fetchColumn();
    return ($val !== false && $val !== null) ? (string) $val : $default;
}

function set_setting(PDO $pdo, string $key, string $value): void
{
    $stmt = $pdo->prepare(
        "INSERT INTO settings (key, value, updated_at) VALUES (?, ?, CURRENT_TIMESTAMP)
         ON CONFLICT(key) DO UPDATE SET value = excluded.value, updated_at = CURRENT_TIMESTAMP"
    );
    $stmt->execute([$key, $value]);
}

function is_slug_reserved(PDO $pdo, string $slug): bool
{
    $stmt = $pdo->prepare('SELECT 1 FROM reserved_subdomains WHERE slug = ? LIMIT 1');
    $stmt->execute([normalize_slug($slug)]);
    return (bool) $stmt->fetchColumn();
}

function get_tenant_by_slug(PDO $pdo, string $slug): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM tenants WHERE slug = ? LIMIT 1');
    $stmt->execute([normalize_slug($slug)]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function get_tenant_by_id(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM tenants WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function get_tenant_by_host(PDO $pdo, string $rawHost): ?array
{
    $host = normalize_host($rawHost);
    if ($host === '') {
        return null;
    }

    // 1. Cek custom domain langsung terlebih dahulu
    $stmtCustom = $pdo->prepare('SELECT * FROM tenants WHERE LOWER(custom_domain) = ? LIMIT 1');
    $stmtCustom->execute([$host]);
    $row = $stmtCustom->fetch();
    if ($row) {
        return $row;
    }

    // 2. Cek subdomain dari base domain (<slug>.eduvay.my.id)
    $baseDomain = strtolower(get_setting($pdo, 'base_domain', WEBSAAS_BASE_DOMAIN));
    $suffix = '.' . $baseDomain;
    if (str_ends_with($host, $suffix)) {
        $slug = substr($host, 0, -strlen($suffix));
        // Hanya 1 level subdomain (tidak mengizinkan a.b.eduvay.my.id)
        if ($slug !== '' && !str_contains($slug, '.') && is_valid_slug($slug)) {
            return get_tenant_by_slug($pdo, $slug);
        }
    }

    return null;
}

/**
 * Hitung ulang dan simpan disk_used_bytes untuk 1 tenant.
 */
function refresh_tenant_disk_usage(PDO $pdo, int $tenantId, string $slug): int
{
    $bytes = dir_size_bytes(tenant_base_dir($slug));
    $stmt = $pdo->prepare('UPDATE tenants SET disk_used_bytes = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    $stmt->execute([$bytes, $tenantId]);
    return $bytes;
}

function tenant_fqdn(array $tenant, ?string $baseDomain = null): string
{
    $base = $baseDomain ?: WEBSAAS_BASE_DOMAIN;
    return $tenant['slug'] . '.' . $base;
}
