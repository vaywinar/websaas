<?php
/**
 * api/check-domain.php — Endpoint "ask" untuk Caddy On-Demand TLS
 *
 * Caddy akan memanggil:
 *   GET http://127.0.0.1:8002/api/check-domain.php?domain=sdn1.eduvay.my.id
 *
 * Mengembalikan:
 * - HTTP 200 OK   -> jika domain adalah panel.eduvay.my.id ATAU tenant berstatus 'active'
 * - HTTP 403/404  -> jika domain tidak dikenal, suspended, atau tidak diizinkan
 *
 * Keamanan:
 * - Hanya menerima request dari loopback (127.0.0.1 / ::1), ATAU membawa ?token=<WEBSAAS_ASK_SECRET>
 *   yang valid bila dikonfigurasi.
 */

declare(strict_types=1);

require_once __DIR__ . '/../app/db.php';

header('Content-Type: text/plain; charset=UTF-8');

$remoteIp = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
$isLoopback = in_array($remoteIp, ['127.0.0.1', '::1'], true);
$providedToken = (string) ($_GET['token'] ?? $_SERVER['HTTP_X_ASK_TOKEN'] ?? '');
$secretValid = (WEBSAAS_ASK_SECRET !== '' && hash_equals(WEBSAAS_ASK_SECRET, $providedToken));

if (!$isLoopback && !$secretValid) {
    http_response_code(403);
    echo 'forbidden';
    exit;
}

if (WEBSAAS_ASK_SECRET !== '' && !$secretValid && PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo 'invalid token';
    exit;
}

$rawDomain = (string) ($_GET['domain'] ?? '');
$domain = normalize_host($rawDomain);

if ($domain === '' || !is_valid_domain($domain)) {
    http_response_code(400);
    echo 'invalid domain';
    exit;
}

$pdo = get_db();
$baseDomain = strtolower(get_setting($pdo, 'base_domain', WEBSAAS_BASE_DOMAIN));
$panelHost = WEBSAAS_PANEL_SUBDOMAIN . '.' . $baseDomain;

// Izinkan panel Superadmin
if ($domain === $panelHost) {
    http_response_code(200);
    echo 'ok panel';
    exit;
}

// Tolak subdomain yang ada di reserved_subdomains
$suffix = '.' . $baseDomain;
if (str_ends_with($domain, $suffix)) {
    $slug = substr($domain, 0, -strlen($suffix));
    if (str_contains($slug, '.') || !is_valid_slug($slug) || is_slug_reserved($pdo, $slug)) {
        http_response_code(403);
        echo 'reserved';
        exit;
    }
}

$tenant = get_tenant_by_host($pdo, $domain);
if ($tenant !== null && ($tenant['status'] ?? '') === 'active') {
    http_response_code(200);
    echo 'ok tenant';
    exit;
}

http_response_code(404);
echo 'not allowed';
exit;
