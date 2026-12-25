<?php
/**
 * app/helpers.php — Fungsi utilitas umum, format ukuran, validasi subdomain, & keamanan
 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';

/**
 * Escape string aman untuk output HTML.
 */
function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Normalisasi & validasi slug subdomain (RFC 1123 label).
 * Mengizinkan huruf kecil, angka, dan tanda hubung di tengah (3-40 karakter).
 */
function normalize_slug(string $slug): string
{
    return strtolower(trim($slug));
}

function is_valid_slug(string $slug): bool
{
    if (strlen($slug) < 3 || strlen($slug) > 40) {
        return false;
    }
    if (!preg_match('/^[a-z0-9](?:[a-z0-9-]{1,38}[a-z0-9])$/', $slug)) {
        return false;
    }
    if (str_contains($slug, '--')) {
        return false;
    }
    return true;
}

/**
 * Normalisasi nama domain dari header HTTP Host / query param.
 */
function normalize_host(string $rawHost): string
{
    $host = strtolower(trim($rawHost));
    // Hapus port jika ada (mis. panel.eduvay.my.id:8002 atau localhost:8002)
    if (str_starts_with($host, '[')) {
        // IPv6 bracket
        $end = strpos($host, ']');
        if ($end !== false) {
            return substr($host, 0, $end + 1);
        }
    }
    if (str_contains($host, ':')) {
        $host = explode(':', $host, 2)[0];
    }
    return rtrim($host, '.');
}

/**
 * Validasi custom domain opsional (contoh: smkn1contoh.sch.id).
 */
function is_valid_domain(string $domain): bool
{
    if ($domain === '' || strlen($domain) > 253) {
        return false;
    }
    if (!str_contains($domain, '.')) {
        return false;
    }
    return (bool) preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $domain);
}

/**
 * Format bytes menjadi string mudah dibaca (KB, MB, GB).
 */
function format_bytes(int $bytes): string
{
    if ($bytes < 1024) {
        return $bytes . ' B';
    }
    if ($bytes < 1048576) {
        return number_format($bytes / 1024, 1, ',', '.') . ' KB';
    }
    if ($bytes < 1073741824) {
        return number_format($bytes / 1048576, 2, ',', '.') . ' MB';
    }
    return number_format($bytes / 1073741824, 2, ',', '.') . ' GB';
}

/**
 * Hitung total ukuran seluruh file di dalam direktori secara rekursif (bytes).
 */
function dir_size_bytes(string $dir): int
{
    if (!is_dir($dir)) {
        return 0;
    }
    $size = 0;
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS | FilesystemIterator::CURRENT_AS_FILEINFO),
        RecursiveIteratorIterator::LEAVES_ONLY
    );
    foreach ($it as $file) {
        if ($file->isLink()) {
            continue;
        }
        if ($file->isFile()) {
            $size += $file->getSize();
        }
    }
    return $size;
}

/**
 * Hapus direktori secara rekursif (aman terhadap symlink — tidak mengikuti symlink).
 */
function rrmdir_safe(string $dir): bool
{
    if (!file_exists($dir) && !is_link($dir)) {
        return true;
    }
    if (is_link($dir) || is_file($dir)) {
        return @unlink($dir);
    }
    $items = @scandir($dir);
    if ($items === false) {
        return false;
    }
    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $path = $dir . '/' . $item;
        if (is_link($path) || is_file($path)) {
            @unlink($path);
        } elseif (is_dir($path)) {
            rrmdir_safe($path);
        }
    }
    return @rmdir($dir);
}

/**
 * Deteksi apakah request saat ini berjalan lewat HTTPS (mendukung reverse proxy Caddy).
 */
function is_https_request(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    if ((int) ($_SERVER['SERVER_PORT'] ?? 80) === 443) {
        return true;
    }
    $proto = strtolower(trim((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')));
    if ($proto === 'https') {
        return true;
    }
    return false;
}

/**
 * Ambil IP klien (mempertimbangkan X-Forwarded-For jika dari reverse proxy lokal).
 */
function client_ip(): string
{
    $remote = (string) ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
    if (in_array($remote, ['127.0.0.1', '::1'], true)) {
        $xff = trim((string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''));
        if ($xff !== '') {
            $first = trim(explode(',', $xff, 2)[0]);
            if (filter_var($first, FILTER_VALIDATE_IP)) {
                return $first;
            }
        }
    }
    return $remote;
}

/**
 * Apakah path berada di bawah baseDir (anti path traversal setelah realpath)?
 */
function is_path_within(string $targetPath, string $baseDir): bool
{
    $realBase = realpath($baseDir);
    $realTarget = realpath($targetPath);
    if ($realBase === false || $realTarget === false) {
        return false;
    }
    $normBase = rtrim(str_replace('\\', '/', $realBase), '/') . '/';
    $normTarget = str_replace('\\', '/', $realTarget);
    return $normTarget === rtrim($normBase, '/') || str_starts_with($normTarget, $normBase);
}

/**
 * Kembalikan path absolut folder tenant berdasarkan slug yang sudah divalidasi.
 */
function tenant_base_dir(string $slug): string
{
    if (!is_valid_slug($slug)) {
        throw new InvalidArgumentException("Slug subdomain tidak valid: {$slug}");
    }
    return WEBSAAS_TENANTS_DIR . '/' . $slug;
}

function tenant_site_dir(string $slug): string
{
    return tenant_base_dir($slug) . '/site';
}

function tenant_backups_dir(string $slug): string
{
    return tenant_base_dir($slug) . '/backups';
}

/**
 * Redirect aman ke URL relatif/absolut.
 */
function redirect_to(string $url): never
{
    header('Location: ' . $url);
    exit;
}

/**
 * Simpan & ambil flash message session.
 */
function set_flash(string $type, string $message): void
{
    if (session_status() === PHP_SESSION_NONE) {
        return;
    }
    $_SESSION['_flash'] = ['type' => $type, 'message' => $message];
}

function pop_flash(): ?array
{
    if (session_status() === PHP_SESSION_NONE || empty($_SESSION['_flash'])) {
        return null;
    }
    $flash = $_SESSION['_flash'];
    unset($_SESSION['_flash']);
    return $flash;
}

/**
 * Konversi tanggal UTC SQLite menjadi tampilan lokal WIB ramah dibaca.
 */
function format_datetime_id(?string $datetime): string
{
    if (!$datetime) {
        return '-';
    }
    try {
        $dt = new DateTimeImmutable($datetime, new DateTimeZone('UTC'));
        $dt = $dt->setTimezone(new DateTimeZone('Asia/Jakarta'));
        return $dt->format('d M Y, H:i') . ' WIB';
    } catch (Throwable) {
        return $datetime;
    }
}

/**
 * Buat halaman starter default ("Website sedang disiapkan") saat subdomain dibuat tanpa ZIP.
 */
function create_tenant_starter_page(string $siteDir, string $schoolName, string $fqdn): bool
{
    if (!is_dir($siteDir) && !@mkdir($siteDir, 0750, true)) {
        return false;
    }
    $safeName = e($schoolName);
    $safeFqdn = e($fqdn);
    $year = date('Y');
    $html = <<<HTML
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>{$safeName} — Sedang Disiapkan</title>
  <style>
    :root { --bg: #f6f7f9; --card: #ffffff; --text: #111827; --muted: #64748b; --accent: #0f766e; --border: #e2e8f0; }
    * { box-sizing: border-box; }
    body { margin: 0; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; background: var(--bg); color: var(--text); min-height: 100vh; display: grid; place-items: center; padding: 24px; }
    .card { width: min(560px, 100%); background: var(--card); border: 1px solid var(--border); border-radius: 16px; padding: 40px 32px; text-align: center; box-shadow: 0 12px 32px rgba(15, 23, 42, .06); }
    .badge { display: inline-block; padding: 5px 12px; border-radius: 999px; background: #f0fdfa; color: var(--accent); border: 1px solid #99f6e4; font-size: 12px; font-weight: 600; letter-spacing: .02em; margin-bottom: 18px; }
    h1 { margin: 0 0 10px; font-size: 26px; line-height: 1.25; }
    p { margin: 0 0 18px; color: var(--muted); line-height: 1.6; font-size: 15px; }
    .domain { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 13px; background: #f1f5f9; padding: 6px 12px; border-radius: 8px; display: inline-block; color: #334155; }
    footer { margin-top: 28px; font-size: 12px; color: #94a3b8; }
  </style>
</head>
<body>
  <main class="card">
    <span class="badge">Segera Hadir</span>
    <h1>{$safeName}</h1>
    <p>Website resmi sekolah sedang dalam tahap persiapan dan pengunggahan konten oleh administrator. Silakan kunjungi kembali beberapa saat lagi.</p>
    <div class="domain">{$safeFqdn}</div>
    <footer>&copy; {$year} {$safeName} &middot; Didukung oleh Eduvay WebSaaS</footer>
  </main>
</body>
</html>
HTML;
    return @file_put_contents($siteDir . '/index.html', $html) !== false;
}
