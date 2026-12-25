<?php
/**
 * public/router.php — Front Controller Tunggal Eduvay WebSaaS
 *
 * Berfungsi sebagai entrypoint untuk FrankenPHP / PHP built-in server:
 * 1. /api/check-domain.php  -> Endpoint internal Caddy On-Demand TLS (ask)
 * 2. panel.eduvay.my.id     -> Panel Superadmin (/superadmin/*)
 * 3. <slug>.eduvay.my.id    -> Website Sekolah Tenant (statis / PHP Native + SQLite)
 * 4. localhost / 127.0.0.1  -> Mode lokal (akses panel di /superadmin, uji tenant via ?__tenant=<slug>)
 */

declare(strict_types=1);

require_once __DIR__ . '/../app/tenant_router.php';

$rawHost = (string) ($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? 'localhost');
$host = normalize_host($rawHost);
$uriPath = (string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/');

// 1. Endpoint internal Caddy On-Demand TLS
if ($uriPath === '/api/check-domain.php' || $uriPath === '/api/check-domain') {
    require WEBSAAS_API_DIR . '/check-domain.php';
    exit;
}

// 2. Endpoint aset publik panel WebSaaS (/assets/*)
$isLocal = in_array($host, ['localhost', '127.0.0.1', '::1'], true);
$pdo = get_db();
$baseDomain = strtolower(get_setting($pdo, 'base_domain', WEBSAAS_BASE_DOMAIN));
$panelHost = WEBSAAS_PANEL_SUBDOMAIN . '.' . $baseDomain;

// Khusus pengujian lokal (localhost / 127.0.0.1):
// Izinkan preview tenant lewat ?__tenant=<slug> + cookie sementara agar CSS/JS/JSON/admin.html
// relatif tetap dimuat dengan benar tanpa harus mengubah file hosts Windows.
if ($isLocal && WEBSAAS_ALLOW_LOCAL_PANEL) {
    if (!empty($_GET['__tenant_clear'])) {
        setcookie('WEBSAAS_LOCAL_TENANT', '', ['expires' => time() - 3600, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
        redirect_to('/superadmin/');
    }

    $isPanelSubPath = str_starts_with($uriPath, '/superadmin') || str_starts_with($uriPath, '/assets/');

    if (!empty($_GET['__tenant']) && !$isPanelSubPath) {
        $testSlug = normalize_slug((string) $_GET['__tenant']);
        $tenant = is_valid_slug($testSlug) ? get_tenant_by_slug($pdo, $testSlug) : null;
        if (!$tenant) {
            render_status_page(404, 'Tenant Tidak Ditemukan', "Subdomain uji '{$testSlug}' belum terdaftar.");
        }
        setcookie('WEBSAAS_LOCAL_TENANT', (string) $tenant['slug'], ['expires' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
        dispatch_tenant_request($tenant, $uriPath);
    }

    if (!$isPanelSubPath && !empty($_COOKIE['WEBSAAS_LOCAL_TENANT'])) {
        $cookieSlug = normalize_slug((string) $_COOKIE['WEBSAAS_LOCAL_TENANT']);
        $cookieTenant = is_valid_slug($cookieSlug) ? get_tenant_by_slug($pdo, $cookieSlug) : null;
        if ($cookieTenant !== null) {
            dispatch_tenant_request($cookieTenant, $uriPath);
        }
    }
}

$isPanelHost = ($host === $panelHost) || ($isLocal && WEBSAAS_ALLOW_LOCAL_PANEL);

if ($isPanelHost) {
    // Aset statis panel (/assets/*)
    if (str_starts_with($uriPath, '/assets/')) {
        $assetPath = WEBSAAS_PUBLIC_DIR . $uriPath;
        if (is_file($assetPath) && is_path_within($assetPath, WEBSAAS_PUBLIC_DIR . '/assets')) {
            serve_static_file($assetPath);
        }
        render_status_page(404, 'Aset Tidak Ditemukan', 'File aset tidak tersedia.');
    }

    // Root -> arahkan ke /superadmin/
    if ($uriPath === '/' || $uriPath === '') {
        redirect_to('/superadmin/');
    }

    // Rute panel /superadmin/*
    if (str_starts_with($uriPath, '/superadmin')) {
        $sub = substr($uriPath, strlen('/superadmin'));
        if ($sub === '' || $sub === '/') {
            $sub = '/index.php';
        }
        $target = WEBSAAS_SUPERADMIN_DIR . $sub;
        if (is_dir($target)) {
            $target = rtrim($target, '/') . '/index.php';
        }
        if (is_file($target) && is_path_within($target, WEBSAAS_SUPERADMIN_DIR)) {
            $ext = strtolower(pathinfo($target, PATHINFO_EXTENSION));
            if ($ext === 'php') {
                send_security_headers();
                require $target;
                exit;
            }
            serve_static_file($target);
        }
        render_status_page(404, 'Halaman Panel Tidak Ditemukan', 'Menu panel yang diminta tidak tersedia.');
    }

    // Blokir akses langsung ke folder sensitif
    if (is_blocked_public_path($uriPath)) {
        render_status_page(403, 'Akses Ditolak', 'Resource dilindungi.', 'HTTP 403');
    }

    render_status_page(404, 'Halaman Tidak Ditemukan', 'Gunakan /superadmin/ untuk masuk ke panel pengelolaan.');
}

// 3. Resolusi host subdomain / custom domain di produksi
$tenant = get_tenant_by_host($pdo, $host);
if ($tenant !== null) {
    dispatch_tenant_request($tenant, $uriPath);
}

// 4. Jika host tidak dikenal
render_status_page(
    404,
    'Subdomain Belum Terdaftar',
    'Subdomain ini belum terhubung ke website sekolah mana pun di Eduvay WebSaaS.',
    'Not Found'
);
