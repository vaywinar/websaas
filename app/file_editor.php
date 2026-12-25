<?php
/**
 * app/file_editor.php — Helper Aman Editor File Cepat Web Sekolah
 *
 * Seluruh operasi dibatasi ketat di dalam folder site/ milik tenant:
 * - Anti path traversal (tolak .., null byte, path absolut, symlink, verifikasi realpath)
 * - Whitelist ekstensi file teks (tolak file biner, .db, .sqlite*, .zip)
 * - Mode 'static' menolak pembuatan/edit file executable (.php, .phtml, dll.)
 * - Batas ukuran file edit maksimal 1 MB
 */

declare(strict_types=1);

require_once __DIR__ . '/db.php';

define('WEBSAAS_EDITOR_MAX_BYTES', 1048576); // 1 MB
define('WEBSAAS_EDITOR_TEXT_EXTS', [
    'html', 'htm', 'css', 'js', 'mjs', 'json', 'xml', 'txt', 'csv', 'md',
    'php', 'svg', 'rules', 'yml', 'yaml', 'ini', 'sql', 'webmanifest',
]);

/**
 * Sanitasi path relatif di dalam site/ tenant.
 * Mengembalikan null jika mengandung traversal / path absolut / karakter berbahaya.
 */
function editor_sanitize_rel_path(string $raw): ?string
{
    if (str_contains($raw, "\0")) {
        return null;
    }
    $norm = str_replace('\\', '/', trim($raw));
    if (str_starts_with($norm, '/') || preg_match('/^[a-zA-Z]:/', $norm)) {
        return null;
    }
    $parts = [];
    foreach (explode('/', $norm) as $seg) {
        if ($seg === '' || $seg === '.') {
            continue;
        }
        if ($seg === '..') {
            return null;
        }
        $parts[] = $seg;
    }
    return implode('/', $parts);
}

/**
 * Cek apakah ekstensi file diizinkan untuk diedit sebagai teks.
 */
function editor_is_editable_file(string $relPath, string $mode): bool
{
    $base = strtolower(basename($relPath));
    $ext = strtolower(pathinfo($base, PATHINFO_EXTENSION));

    // Jangan pernah edit file database atau arsip
    if ($ext !== '' && in_array($ext, ['db', 'sqlite', 'sqlite3', 'zip', 'tar', 'gz', 'png', 'jpg', 'jpeg', 'gif', 'webp', 'avif', 'ico', 'pdf', 'woff', 'woff2', 'ttf', 'mp4', 'mp3'], true)) {
        return false;
    }
    foreach (WEBSAAS_PRESERVE_EXTENSIONS as $pExt) {
        if (str_ends_with($base, '.' . $pExt)) {
            return false;
        }
    }

    if ($ext === '') {
        return in_array($base, ['cname', 'license', 'readme', 'robots'], true);
    }

    if ($mode === 'static' && in_array($ext, WEBSAAS_EXECUTABLE_EXTS, true)) {
        return false;
    }

    // Tolak skrip executable di dalam folder uploads/
    $segments = explode('/', strtolower(ltrim(str_replace('\\', '/', $relPath), '/')));
    if (in_array('uploads', $segments, true) && in_array($ext, WEBSAAS_EXECUTABLE_EXTS, true)) {
        return false;
    }

    return in_array($ext, WEBSAAS_EDITOR_TEXT_EXTS, true);
}

/**
 * Daftar isi direktori relatif di dalam site/ tenant.
 *
 * @return array{ok: bool, dir: string, items: array<int, array>, message: string}
 */
function editor_list_dir(array $tenant, string $rawDir = ''): array
{
    $slug = (string) $tenant['slug'];
    $mode = (string) $tenant['mode'];
    $siteDir = tenant_site_dir($slug);
    $relDir = editor_sanitize_rel_path($rawDir);
    if ($relDir === null) {
        return ['ok' => false, 'dir' => '', 'items' => [], 'message' => 'Path folder tidak valid.'];
    }

    $targetDir = $relDir === '' ? $siteDir : $siteDir . '/' . $relDir;
    if (!is_dir($targetDir) || !is_path_within($targetDir, $siteDir)) {
        return ['ok' => false, 'dir' => '', 'items' => [], 'message' => 'Folder tidak ditemukan.'];
    }

    $entries = @scandir($targetDir);
    if ($entries === false) {
        return ['ok' => false, 'dir' => $relDir, 'items' => [], 'message' => 'Gagal membaca folder.'];
    }

    $dirs = [];
    $files = [];
    foreach ($entries as $name) {
        if ($name === '.' || $name === '..') {
            continue;
        }
        $full = $targetDir . '/' . $name;
        if (is_link($full)) {
            continue;
        }
        $rel = $relDir === '' ? $name : $relDir . '/' . $name;
        if (is_dir($full)) {
            $dirs[] = [
                'name' => $name,
                'rel' => $rel,
                'is_dir' => true,
                'size' => 0,
                'mtime' => (int) filemtime($full),
                'editable' => false,
                'ext' => '',
            ];
        } elseif (is_file($full)) {
            $size = (int) filesize($full);
            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            $files[] = [
                'name' => $name,
                'rel' => $rel,
                'is_dir' => false,
                'size' => $size,
                'mtime' => (int) filemtime($full),
                'editable' => editor_is_editable_file($rel, $mode) && $size <= WEBSAAS_EDITOR_MAX_BYTES,
                'ext' => $ext,
            ];
        }
    }

    usort($dirs, static fn (array $a, array $b): int => strcasecmp($a['name'], $b['name']));
    usort($files, static fn (array $a, array $b): int => strcasecmp($a['name'], $b['name']));

    return ['ok' => true, 'dir' => $relDir, 'items' => array_merge($dirs, $files), 'message' => ''];
}

/**
 * Baca isi file teks di dalam site/ tenant secara aman.
 *
 * @return array{ok: bool, rel: string, content: string, size: int, mtime: int, message: string}
 */
function editor_read_file(array $tenant, string $rawRel): array
{
    $slug = (string) $tenant['slug'];
    $mode = (string) $tenant['mode'];
    $siteDir = tenant_site_dir($slug);
    $rel = editor_sanitize_rel_path($rawRel);
    if ($rel === null || $rel === '') {
        return ['ok' => false, 'rel' => '', 'content' => '', 'size' => 0, 'mtime' => 0, 'message' => 'Path file tidak valid.'];
    }
    if (!editor_is_editable_file($rel, $mode)) {
        return ['ok' => false, 'rel' => $rel, 'content' => '', 'size' => 0, 'mtime' => 0, 'message' => 'Tipe file ini tidak diizinkan untuk diedit sebagai teks.'];
    }

    $full = $siteDir . '/' . $rel;
    if (!is_file($full) || is_link($full) || !is_path_within($full, $siteDir)) {
        return ['ok' => false, 'rel' => $rel, 'content' => '', 'size' => 0, 'mtime' => 0, 'message' => 'File tidak ditemukan.'];
    }

    $size = (int) filesize($full);
    if ($size > WEBSAAS_EDITOR_MAX_BYTES) {
        return ['ok' => false, 'rel' => $rel, 'content' => '', 'size' => $size, 'mtime' => 0, 'message' => 'Ukuran file melebihi batas editor (1 MB).'];
    }

    $content = @file_get_contents($full);
    if ($content === false) {
        return ['ok' => false, 'rel' => $rel, 'content' => '', 'size' => $size, 'mtime' => 0, 'message' => 'Gagal membaca isi file.'];
    }

    return ['ok' => true, 'rel' => $rel, 'content' => $content, 'size' => $size, 'mtime' => (int) filemtime($full), 'message' => ''];
}

/**
 * Simpan / buat file teks baru di dalam site/ tenant dengan validasi penuh.
 *
 * @return array{ok: bool, rel: string, message: string, warning: string}
 */
function editor_save_file(PDO $pdo, array $tenant, string $rawRel, string $content, string $actor, bool $isNew = false): array
{
    $slug = (string) $tenant['slug'];
    $tenantId = (int) $tenant['id'];
    $mode = (string) $tenant['mode'];
    $siteDir = tenant_site_dir($slug);
    $rel = editor_sanitize_rel_path($rawRel);
    if ($rel === null || $rel === '') {
        return ['ok' => false, 'rel' => '', 'message' => 'Nama/path file tidak valid.', 'warning' => ''];
    }
    if (!editor_is_editable_file($rel, $mode)) {
        return ['ok' => false, 'rel' => $rel, 'message' => "Tipe file '{$rel}' tidak diizinkan untuk mode '{$mode}'.", 'warning' => ''];
    }
    if (strlen($content) > WEBSAAS_EDITOR_MAX_BYTES) {
        return ['ok' => false, 'rel' => $rel, 'message' => 'Isi file melebihi batas maksimal 1 MB.', 'warning' => ''];
    }

    $full = $siteDir . '/' . $rel;
    if ($isNew && file_exists($full)) {
        return ['ok' => false, 'rel' => $rel, 'message' => "File '{$rel}' sudah ada. Klik file tersebut untuk mengeditnya.", 'warning' => ''];
    }

    $parent = dirname($full);
    if (!is_dir($parent) && !@mkdir($parent, 0755, true)) {
        return ['ok' => false, 'rel' => $rel, 'message' => 'Gagal membuat folder tujuan.', 'warning' => ''];
    }
    if (!is_path_within($parent, $siteDir) || is_link($full)) {
        return ['ok' => false, 'rel' => $rel, 'message' => 'Path file tidak diizinkan.', 'warning' => ''];
    }

    // Normalisasi line ending hanya tidak perlu mengubah kode JS/HTML apa adanya
    $written = @file_put_contents($full, $content, LOCK_EX);
    if ($written === false) {
        return ['ok' => false, 'rel' => $rel, 'message' => 'Gagal menyimpan file ke disk.', 'warning' => ''];
    }
    @chmod($full, 0644);

    refresh_tenant_disk_usage($pdo, $tenantId, $slug);

    $warning = '';
    $ext = strtolower(pathinfo($rel, PATHINFO_EXTENSION));
    if ($ext === 'json' && trim($content) !== '') {
        json_decode($content);
        if (json_last_error() !== JSON_ERROR_NONE) {
            $warning = 'Peringatan: sintaks JSON tidak valid (' . json_last_error_msg() . ').';
        }
    }

    $action = $isNew ? 'file_created' : 'file_edited';
    log_activity($pdo, $tenantId, $slug, $actor, $action, 'ok', ($isNew ? "File baru '{$rel}' dibuat" : "File '{$rel}' diperbarui") . ' (' . format_bytes((int) $written) . ').', null, 1, 0, (int) $written);

    return [
        'ok' => true,
        'rel' => $rel,
        'message' => ($isNew ? "File '{$rel}' berhasil dibuat." : "Perubahan pada '{$rel}' berhasil disimpan.") . ($warning !== '' ? " {$warning}" : ''),
        'warning' => $warning,
    ];
}

/**
 * Hapus 1 file di dalam site/ tenant secara aman (tidak menghapus folder & menolak *.sqlite/*.db).
 */
function editor_delete_file(PDO $pdo, array $tenant, string $rawRel, string $actor): array
{
    $slug = (string) $tenant['slug'];
    $tenantId = (int) $tenant['id'];
    $siteDir = tenant_site_dir($slug);
    $rel = editor_sanitize_rel_path($rawRel);
    if ($rel === null || $rel === '') {
        return ['ok' => false, 'message' => 'Path file tidak valid.'];
    }

    $base = strtolower(basename($rel));
    foreach (['.db', '.sqlite', '.sqlite3', '.db-wal', '.db-shm', '.sqlite-wal', '.sqlite-shm'] as $dbExt) {
        if (str_ends_with($base, $dbExt)) {
            return ['ok' => false, 'message' => 'File database tidak boleh dihapus melalui editor cepat.'];
        }
    }

    $full = $siteDir . '/' . $rel;
    if (!is_file($full) || is_link($full) || !is_path_within($full, $siteDir)) {
        return ['ok' => false, 'message' => 'File tidak ditemukan.'];
    }

    if (!@unlink($full)) {
        return ['ok' => false, 'message' => 'Gagal menghapus file.'];
    }

    refresh_tenant_disk_usage($pdo, $tenantId, $slug);
    log_activity($pdo, $tenantId, $slug, $actor, 'file_deleted', 'info', "File '{$rel}' dihapus melalui editor cepat.");
    return ['ok' => true, 'message' => "File '{$rel}' berhasil dihapus."];
}
