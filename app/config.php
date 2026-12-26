<?php
/**
 * app/config.php — Konfigurasi Pusat Eduvay WebSaaS
 *
 * Semua nilai default dapat ditimpa via environment variable atau file
 * storage/config.local.php (tidak ikut tertimpa saat deploy/update kode).
 */

declare(strict_types=1);

if (!defined('WEBSAAS_ROOT')) {
    date_default_timezone_set('Asia/Jakarta');

    define('WEBSAAS_ROOT', realpath(__DIR__ . '/..') ?: dirname(__DIR__));
    define('WEBSAAS_APP_DIR', WEBSAAS_ROOT . '/app');
    define('WEBSAAS_PUBLIC_DIR', WEBSAAS_ROOT . '/public');
    define('WEBSAAS_SUPERADMIN_DIR', WEBSAAS_ROOT . '/superadmin');
    define('WEBSAAS_API_DIR', WEBSAAS_ROOT . '/api');

    // Lokasi storage persisten — di luar webroot dan DIKECUALIKAN saat update kode
    $envStorage = getenv('WEBSAAS_STORAGE_DIR');
    $storageDir = ($envStorage !== false && trim($envStorage) !== '')
        ? rtrim(str_replace('\\', '/', trim($envStorage)), '/')
        : str_replace('\\', '/', WEBSAAS_ROOT . '/storage');

    define('WEBSAAS_STORAGE_DIR', $storageDir);
    define('WEBSAAS_MASTER_DB', WEBSAAS_STORAGE_DIR . '/master.sqlite');
    define('WEBSAAS_TENANTS_DIR', WEBSAAS_STORAGE_DIR . '/tenants');
    define('WEBSAAS_TMP_UPLOADS_DIR', WEBSAAS_STORAGE_DIR . '/tmp_uploads');
    define('WEBSAAS_LOGS_DIR', WEBSAAS_STORAGE_DIR . '/logs');

    // Muat override lokal jika tersedia (opsional)
    $localCfg = [];
    $localCfgPath = WEBSAAS_STORAGE_DIR . '/config.local.php';
    if (is_file($localCfgPath)) {
        $loaded = require $localCfgPath;
        if (is_array($loaded)) {
            $localCfg = $loaded;
        }
    }

    $cfg = static function (string $key, mixed $default) use ($localCfg): mixed {
        $envVal = getenv('WEBSAAS_' . strtoupper($key));
        if ($envVal !== false && $envVal !== '') {
            return $envVal;
        }
        return array_key_exists($key, $localCfg) ? $localCfg[$key] : $default;
    };

    define('WEBSAAS_BASE_DOMAIN', strtolower(trim((string) $cfg('base_domain', 'eduvay.my.id'))));
    define('WEBSAAS_PANEL_SUBDOMAIN', strtolower(trim((string) $cfg('panel_subdomain', 'panel'))));
    define('WEBSAAS_PANEL_HOST', WEBSAAS_PANEL_SUBDOMAIN . '.' . WEBSAAS_BASE_DOMAIN);
    define('WEBSAAS_APP_NAME', (string) $cfg('app_name', 'Eduvay WebSaaS'));
    define('WEBSAAS_VERSION', '1.0.0');

    // Batas upload & kuota disk (dalam bytes / MB)
    define('WEBSAAS_MAX_ZIP_MB', (int) $cfg('max_zip_mb', 50));
    define('WEBSAAS_MAX_EXTRACT_MB', (int) $cfg('max_extract_mb', 150));
    define('WEBSAAS_MAX_ZIP_FILES', (int) $cfg('max_zip_files', 5000));
    define('WEBSAAS_DEFAULT_QUOTA_MB', (int) $cfg('default_quota_mb', 250));
    define('WEBSAAS_MAX_BACKUPS_KEEP', (int) $cfg('max_backups_keep', 5));

    // Retensi otomatis tabel deploy_logs
    define('WEBSAAS_LOG_RETENTION_DAYS', max(1, (int) $cfg('log_retention_days', 90)));
    define('WEBSAAS_LOG_MAX_ROWS', max(100, (int) $cfg('log_max_rows', 5000)));

    // Keamanan login
    define('WEBSAAS_LOGIN_MAX_ATTEMPTS', (int) $cfg('login_max_attempts', 5));
    define('WEBSAAS_LOGIN_LOCKOUT_SECONDS', (int) $cfg('login_lockout_seconds', 900));
    define('WEBSAAS_SESSION_TTL_SECONDS', (int) $cfg('session_ttl_seconds', 7200));

    // Rahasia internal opsional untuk endpoint Caddy check-domain (selain whitelist IP loopback)
    define('WEBSAAS_ASK_SECRET', (string) $cfg('ask_secret', ''));

    // Token untuk mengakses mode panel saat pengujian lokal (localhost / 127.0.0.1)
    define('WEBSAAS_ALLOW_LOCAL_PANEL', filter_var($cfg('allow_local_panel', true), FILTER_VALIDATE_BOOLEAN));

    // Pastikan struktur folder storage tersedia
    foreach ([WEBSAAS_STORAGE_DIR, WEBSAAS_TENANTS_DIR, WEBSAAS_TMP_UPLOADS_DIR, WEBSAAS_LOGS_DIR] as $dir) {
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
    }

    // Daftar default subdomain yang dilindungi agar tidak bentrok dengan layanan eksisting
    define('WEBSAAS_DEFAULT_RESERVED_SUBDOMAINS', [
        'www', 'panel', 'admin', 'administrator', 'api', 'app', 'saas', 'hub',
        'edu', 'vps', 'absen', 'absen-vps', 'ws', 'ws-vps', 'realtime',
        'mail', 'webmail', 'smtp', 'imap', 'pop', 'cpanel', 'whm', 'ftp', 'sftp',
        'ns1', 'ns2', 'ns3', 'ns4', 'dns', 'cdn', 'static', 'assets', 'media',
        'status', 'monitor', 'staging', 'dev', 'test', 'localhost', 'root',
    ]);

    // Pola file & folder yang WAJIB dipertahankan saat re-upload / update ZIP
    define('WEBSAAS_PRESERVE_DIRS', ['data', 'db', 'storage', 'uploads', 'saas_data']);
    define('WEBSAAS_PRESERVE_EXTENSIONS', ['db', 'sqlite', 'sqlite3', 'db-wal', 'db-shm', 'sqlite-wal', 'sqlite-shm', 'env']);
    define('WEBSAAS_PRESERVE_BASENAMES', ['.env', '.env.local', '.env.production', 'config.local.php']);

    // Ekstensi yang diizinkan untuk mode static (HTML/CSS/JS/Media)
    define('WEBSAAS_STATIC_ALLOWED_EXTS', [
        'html', 'htm', 'css', 'js', 'mjs', 'json', 'xml', 'txt', 'csv', 'map', 'webmanifest',
        'png', 'jpg', 'jpeg', 'gif', 'webp', 'avif', 'svg', 'ico', 'bmp',
        'woff', 'woff2', 'ttf', 'otf', 'eot',
        'pdf', 'mp3', 'mp4', 'webm', 'ogg', 'wav',
        'md', 'robots',
    ]);

    // Ekstensi berbahaya yang selalu diblokir di mode static (dan tidak boleh dieksekusi di uploads/)
    define('WEBSAAS_EXECUTABLE_EXTS', [
        'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'phar', 'phps',
        'pht', 'pgif', 'inc', 'cgi', 'pl', 'py', 'rb', 'sh', 'bash', 'exe', 'bat', 'cmd', 'com',
        'htaccess', 'htpasswd', 'ini', 'user.ini',
    ]);

    // Ekstensi yang diblokir dari akses publik HTTP
    define('WEBSAAS_BLOCKED_PUBLIC_EXTS', [
        'db', 'sqlite', 'sqlite3', 'sql', 'log', 'bak', 'old', 'orig', 'swp',
        'zip', 'tar', 'gz', 'tgz', '7z', 'rar', 'env', 'git', 'gitignore',
        'sh', 'py', 'ini', 'conf', 'yml', 'yaml',
    ]);

    // Ekstensi file yang diblokir secara spesifik dengan akhiran majemuk
    define('WEBSAAS_BLOCKED_PUBLIC_SUFFIXES', [
        '.db-wal', '.db-shm', '.db-journal',
        '.sqlite-wal', '.sqlite-shm', '.sqlite-journal',
        '.sqlite3-wal', '.sqlite3-shm', '.sqlite3-journal',
        '.env', '.env.local', '.env.production', '.htaccess', '.htpasswd',
    ]);
}
