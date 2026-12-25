<?php
/**
 * app/tenant_router.php — Resolusi Host Multi-Tenant & Penyaji File Aman
 *
 * Dipanggil oleh public/router.php untuk setiap request masuk:
 * - Memblokir akses publik ke *.db, *.sqlite*, *.sql, *.zip, *.log, *.env, .htaccess
 * - Memblokir eksekusi PHP di dalam folder uploads/
 * - Melayani file statis langsung dengan Content-Type & Cache-Control yang tepat
 * - Mendukung Clean URL fallback ke index.php / index.html
 * - Menampilkan halaman suspended (503) & 404 yang rapi
 */

declare(strict_types=1);

require_once __DIR__ . '/db.php';

/**
 * Cek apakah path URL mengarah ke file sensitif yang wajib diblokir (HTTP 403).
 */
function is_blocked_public_path(string $urlPath): bool
{
    $norm = strtolower(str_replace('\\', '/', $urlPath));
    $segments = array_filter(explode('/', $norm), static fn (string $s): bool => $s !== '');

    foreach ($segments as $seg) {
        // Blokir folder/file tersembunyi sensitif seperti .git, .env, .htaccess (kecuali .well-known)
        if ($seg === '.well-known') {
            continue;
        }
        if (str_starts_with($seg, '.') && $seg !== '.') {
            return true;
        }
    }

    $base = basename($norm);
    foreach (WEBSAAS_BLOCKED_PUBLIC_SUFFIXES as $suffix) {
        if (str_ends_with($base, $suffix)) {
            return true;
        }
    }

    $ext = pathinfo($base, PATHINFO_EXTENSION);
    if ($ext !== '' && in_array($ext, WEBSAAS_BLOCKED_PUBLIC_EXTS, true)) {
        return true;
    }

    return false;
}

/**
 * Cek apakah path mengarah ke skrip executable di dalam folder uploads/.
 */
function is_blocked_uploads_script(string $urlPath): bool
{
    $norm = strtolower(str_replace('\\', '/', $urlPath));
    $segments = explode('/', ltrim($norm, '/'));
    if (!in_array('uploads', $segments, true)) {
        return false;
    }
    $ext = strtolower(pathinfo($norm, PATHINFO_EXTENSION));
    return $ext !== '' && in_array($ext, WEBSAAS_EXECUTABLE_EXTS, true);
}

/**
 * Kirim MIME type aman untuk file statis.
 */
function guess_mime_type(string $filePath): string
{
    $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
    $map = [
        'html' => 'text/html; charset=UTF-8',
        'htm' => 'text/html; charset=UTF-8',
        'css' => 'text/css; charset=UTF-8',
        'js' => 'application/javascript; charset=UTF-8',
        'mjs' => 'application/javascript; charset=UTF-8',
        'json' => 'application/json; charset=UTF-8',
        'xml' => 'application/xml; charset=UTF-8',
        'txt' => 'text/plain; charset=UTF-8',
        'csv' => 'text/csv; charset=UTF-8',
        'webmanifest' => 'application/manifest+json',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'gif' => 'image/gif',
        'webp' => 'image/webp',
        'avif' => 'image/avif',
        'svg' => 'image/svg+xml',
        'ico' => 'image/x-icon',
        'bmp' => 'image/bmp',
        'woff' => 'font/woff',
        'woff2' => 'font/woff2',
        'ttf' => 'font/ttf',
        'otf' => 'font/otf',
        'eot' => 'application/vnd.ms-fontobject',
        'pdf' => 'application/pdf',
        'mp3' => 'audio/mpeg',
        'wav' => 'audio/wav',
        'ogg' => 'audio/ogg',
        'mp4' => 'video/mp4',
        'webm' => 'video/webm',
    ];
    if (isset($map[$ext])) {
        return $map[$ext];
    }
    if (function_exists('mime_content_type')) {
        $detected = @mime_content_type($filePath);
        if (is_string($detected) && $detected !== '') {
            return $detected;
        }
    }
    return 'application/octet-stream';
}

function send_security_headers(bool $isTenantStatic = false): void
{
    if (headers_sent()) {
        return;
    }
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    if ($isTenantStatic) {
        header('X-Powered-By: Eduvay WebSaaS');
    }
}

function render_status_page(int $code, string $title, string $message, string $badge = ''): never
{
    http_response_code($code);
    send_security_headers();
    $safeTitle = e($title);
    $safeMsg = e($message);
    $safeBadge = e($badge !== '' ? $badge : "HTTP {$code}");
    $year = date('Y');
    echo <<<HTML
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>{$safeTitle} — Eduvay WebSaaS</title>
  <style>
    * { box-sizing: border-box; }
    body { margin: 0; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; background: #f8fafc; color: #0f172a; min-height: 100vh; display: grid; place-items: center; padding: 24px; }
    .box { width: min(500px, 100%); background: #fff; border: 1px solid #e2e8f0; border-radius: 16px; padding: 36px 28px; text-align: center; box-shadow: 0 10px 30px rgba(15, 23, 42, .05); }
    .badge { display: inline-block; padding: 4px 11px; border-radius: 999px; background: #fef2f2; color: #b91c1c; border: 1px solid #fecaca; font-size: 12px; font-weight: 700; margin-bottom: 14px; }
    h1 { margin: 0 0 10px; font-size: 22px; }
    p { margin: 0; color: #475569; font-size: 14.5px; line-height: 1.6; }
    footer { margin-top: 24px; font-size: 12px; color: #94a3b8; }
  </style>
</head>
<body>
  <main class="box">
    <span class="badge">{$safeBadge}</span>
    <h1>{$safeTitle}</h1>
    <p>{$safeMsg}</p>
    <footer>&copy; {$year} Eduvay WebSaaS</footer>
  </main>
</body>
</html>
HTML;
    exit;
}

/**
 * Sajikan file statis dengan header ETag & Cache-Control.
 */
function serve_static_file(string $filePath): never
{
    $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
    $mime = guess_mime_type($filePath);
    $mtime = (int) filemtime($filePath);
    $size = (int) filesize($filePath);
    $etag = '"' . md5($filePath . '|' . $mtime . '|' . $size) . '"';

    send_security_headers(true);
    header('Content-Type: ' . $mime);
    header('ETag: ' . $etag);
    header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $mtime) . ' GMT');

    if (in_array($ext, ['html', 'htm', 'json', 'xml'], true)) {
        header('Cache-Control: no-cache');
    } else {
        header('Cache-Control: public, max-age=604800');
    }

    if (trim((string) ($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) === $etag) {
        http_response_code(304);
        exit;
    }

    header('Content-Length: ' . $size);
    if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'HEAD') {
        readfile($filePath);
    }
    exit;
}

/**
 * Resolusi & layani request untuk tenant tertentu.
 */
function dispatch_tenant_request(array $tenant, string $rawUriPath): never
{
    if (($tenant['status'] ?? '') !== 'active') {
        render_status_page(
            503,
            'Website Sedang Dinonaktifkan',
            'Subdomain sekolah ini sedang dalam masa penangguhan sementara atau pemeliharaan. Silakan hubungi administrator.',
            'Maintenance'
        );
    }

    $siteDir = tenant_site_dir((string) $tenant['slug']);
    if (!is_dir($siteDir)) {
        render_status_page(404, 'Website Belum Tersedia', 'Konten untuk subdomain ini belum diunggah oleh administrator.');
    }

    $decodedPath = rawurldecode($rawUriPath);
    // Normalisasi traversal sebelum dicek
    if (str_contains($decodedPath, "\0") || str_contains($decodedPath, '..')) {
        render_status_page(403, 'Akses Ditolak', 'Permintaan path tidak diizinkan.', 'HTTP 403');
    }

    $relPath = ltrim(str_replace('\\', '/', $decodedPath), '/');

    if ($relPath !== '' && is_blocked_public_path($relPath)) {
        render_status_page(403, 'Akses Ditolak', 'File ini dilindungi dan tidak dapat diakses secara publik.', 'HTTP 403');
    }

    if ($relPath !== '' && is_blocked_uploads_script($relPath)) {
        render_status_page(403, 'Akses Ditolak', 'Eksekusi skrip di dalam folder uploads tidak diizinkan.', 'HTTP 403');
    }

    $mode = (string) ($tenant['mode'] ?? 'php_sqlite');
    $candidate = $relPath === '' ? $siteDir : $siteDir . '/' . $relPath;

    // Jika target adalah direktori, cari index.php (mode php_sqlite) lalu index.html
    if (is_dir($candidate) && is_path_within($candidate, $siteDir)) {
        $dirIndexes = $mode === 'php_sqlite'
            ? ['index.php', 'index.html', 'index.htm']
            : ['index.html', 'index.htm'];
        foreach ($dirIndexes as $idx) {
            $idxPath = rtrim($candidate, '/') . '/' . $idx;
            if (is_file($idxPath)) {
                $candidate = $idxPath;
                break;
            }
        }
    }

    // Jika file fisik ditemukan di dalam siteDir
    if (is_file($candidate) && is_path_within($candidate, $siteDir)) {
        $ext = strtolower(pathinfo($candidate, PATHINFO_EXTENSION));
        if ($ext === 'php') {
            if ($mode !== 'php_sqlite') {
                render_status_page(403, 'Akses Ditolak', 'Eksekusi PHP tidak diaktifkan pada subdomain mode statis.', 'HTTP 403');
            }
            // Jalankan skrip PHP tenant dengan working directory = folder file tersebut
            $prevCwd = getcwd();
            $realFile = realpath($candidate);
            if ($realFile === false || !is_path_within($realFile, $siteDir)) {
                render_status_page(403, 'Akses Ditolak', 'File tidak valid.', 'HTTP 403');
            }

            // Definisikan konstanta informasi tenant (opsional dipakai kode web sekolah)
            if (!defined('WEBSAAS_TENANT_SLUG')) {
                define('WEBSAAS_TENANT_SLUG', (string) $tenant['slug']);
            }
            if (!defined('WEBSAAS_TENANT_ROOT')) {
                define('WEBSAAS_TENANT_ROOT', realpath($siteDir) ?: $siteDir);
            }

            send_security_headers();
            chdir(dirname($realFile));
            $_SERVER['DOCUMENT_ROOT'] = WEBSAAS_TENANT_ROOT;
            $_SERVER['SCRIPT_FILENAME'] = $realFile;
            require $realFile;
            if ($prevCwd !== false) {
                @chdir($prevCwd);
            }
            exit;
        }

        // Cek lagi apakah file statis bukan ekstensi terlarang
        if (in_array($ext, WEBSAAS_EXECUTABLE_EXTS, true) || is_blocked_public_path($candidate)) {
            render_status_page(403, 'Akses Ditolak', 'Tipe file tidak dapat diakses secara publik.', 'HTTP 403');
        }

        serve_static_file($candidate);
    }

    // Clean URL fallback: bila bukan aset statis ber-ekstensi, arahkan ke index.php / index.html root tenant
    $reqExt = strtolower(pathinfo($relPath, PATHINFO_EXTENSION));
    $isAssetReq = $reqExt !== '' && !in_array($reqExt, ['php', 'html', 'htm'], true);
    if (!$isAssetReq) {
        if ($mode === 'php_sqlite' && is_file($siteDir . '/index.php')) {
            $realIndex = realpath($siteDir . '/index.php');
            if ($realIndex !== false && is_path_within($realIndex, $siteDir)) {
                if (!defined('WEBSAAS_TENANT_SLUG')) {
                    define('WEBSAAS_TENANT_SLUG', (string) $tenant['slug']);
                }
                if (!defined('WEBSAAS_TENANT_ROOT')) {
                    define('WEBSAAS_TENANT_ROOT', realpath($siteDir) ?: $siteDir);
                }
                send_security_headers();
                chdir($siteDir);
                $_SERVER['DOCUMENT_ROOT'] = WEBSAAS_TENANT_ROOT;
                $_SERVER['SCRIPT_FILENAME'] = $realIndex;
                require $realIndex;
                exit;
            }
        }
        if (is_file($siteDir . '/index.html')) {
            serve_static_file($siteDir . '/index.html');
        }
    }

    render_status_page(404, 'Halaman Tidak Ditemukan', 'Halaman yang Anda cari tidak tersedia di website sekolah ini.', 'HTTP 404');
}
