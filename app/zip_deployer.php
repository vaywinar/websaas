<?php
/**
 * app/zip_deployer.php — Mesin Deploy, Validasi, Backup, & Rollback ZIP Tenant
 *
 * Fitur utama:
 * - Anti Zip-Slip (menolak ../, path absolut, null byte, backslash traversal)
 * - Anti symlink & device files
 * - Batas ukuran ZIP terkompresi, total ukuran ekstrak (anti zip bomb), & jumlah file
 * - Deteksi & kupas otomatis 1 folder pembungkus root (contoh: websekolah-main/index.php -> index.php)
 * - Mode 'static': hanya mengizinkan ekstensi statis (blokir .php, .phtml, .htaccess, dll.)
 * - Mode update ('merge_preserve'): otomatis MELEWATI folder/file persisten
 *   (data/, db/, storage/, uploads/, saas_data/, *.db, *.sqlite*, .env, config.local.php)
 * - Backup otomatis sebelum update (rotasi sesuai WEBSAAS_MAX_BACKUPS_KEEP)
 * - Export backup penuh (code + data) & rollback kode 1 klik (tanpa menimpa data/uploads)
 */

declare(strict_types=1);

require_once __DIR__ . '/db.php';

/**
 * Normalisasi path entry di dalam arsip ZIP.
 * Mengembalikan null bila entry berbahaya (Zip-Slip / traversal / absolute / null byte).
 */
function sanitize_zip_entry_name(string $rawName): ?string
{
    if (str_contains($rawName, "\0")) {
        return null;
    }

    // Normalisasi separator Windows ke POSIX
    $name = str_replace('\\', '/', $rawName);

    // Tolak path absolut atau drive letter Windows (mis. C:/...)
    if (str_starts_with($name, '/') || preg_match('/^[a-zA-Z]:/', $name)) {
        return null;
    }

    $parts = [];
    foreach (explode('/', $name) as $segment) {
        if ($segment === '' || $segment === '.') {
            continue;
        }
        if ($segment === '..') {
            return null;
        }
        $parts[] = $segment;
    }

    if (empty($parts)) {
        return '';
    }

    return implode('/', $parts);
}

/**
 * Cek apakah sebuah path relatif termasuk file metadata OS yang sebaiknya dilewati.
 */
function is_junk_zip_entry(string $relPath): bool
{
    $lower = strtolower($relPath);
    if ($lower === '__macosx' || str_starts_with($lower, '__macosx/')) {
        return true;
    }
    $base = basename($lower);
    return in_array($base, ['.ds_store', 'thumbs.db', 'desktop.ini'], true);
}

/**
 * Cek apakah entry ZIP merupakan symlink Unix dari external attributes.
 */
function is_zip_entry_symlink(ZipArchive $zip, int $index): bool
{
    $opsys = 0;
    $attr = 0;
    if ($zip->getExternalAttributesIndex($index, $opsys, $attr)) {
        // S_IFMT = 0170000, S_IFLNK = 0120000 (hanya bermakna pada UNIX opsys = 3)
        if ($opsys === ZipArchive::OPSYS_UNIX) {
            $mode = ($attr >> 16) & 0170000;
            if ($mode === 0120000) {
                return true;
            }
        }
    }
    return false;
}

/**
 * Deteksi apakah semua entry ZIP berada di dalam 1 folder pembungkus tunggal
 * (mis. "websekolah/index.html", "websekolah/css/app.css").
 */
function detect_zip_single_root_prefix(array $cleanEntries): string
{
    $topLevels = [];
    foreach ($cleanEntries as $entry) {
        $path = $entry['path'];
        if ($path === '' || is_junk_zip_entry($path) || !empty($entry['is_dir'])) {
            continue;
        }
        $slashPos = strpos($path, '/');
        if ($slashPos === false) {
            // Ada file langsung di root ZIP — tidak ada wrapper tunggal
            return '';
        }
        $top = substr($path, 0, $slashPos);
        $topLevels[$top] = true;
        if (count($topLevels) > 1) {
            return '';
        }
    }

    if (count($topLevels) === 1) {
        $onlyRoot = array_key_first($topLevels);
        return $onlyRoot . '/';
    }

    return '';
}

/**
 * Cek apakah sebuah path relatif wajib dipertahankan (tidak boleh ditimpa) saat update.
 */
function should_preserve_path(string $relPath): bool
{
    $norm = ltrim(str_replace('\\', '/', $relPath), '/');
    $lower = strtolower($norm);
    $segments = explode('/', $lower);
    $base = end($segments);

    // Abaikan folder data/upload persisten di level mana pun
    foreach (WEBSAAS_PRESERVE_DIRS as $preserveDir) {
        if ($segments[0] === $preserveDir) {
            return true;
        }
    }

    // Cek basename yang dilindungi (.env, config.local.php, dll.)
    if (in_array($base, WEBSAAS_PRESERVE_BASENAMES, true)) {
        return true;
    }

    // Cek ekstensi database & suffix WAL/SHM
    foreach (WEBSAAS_PRESERVE_EXTENSIONS as $ext) {
        if (str_ends_with($base, '.' . $ext)) {
            return true;
        }
    }

    return false;
}

/**
 * Validasi apakah file boleh diekstrak pada mode 'static'.
 */
function is_allowed_static_file(string $relPath): bool
{
    $base = strtolower(basename($relPath));
    if (str_starts_with($base, '.ht')) {
        return false;
    }
    $ext = strtolower(pathinfo($base, PATHINFO_EXTENSION));
    if ($ext === '') {
        // Izinkan file teks tanpa ekstensi umum seperti CNAME / LICENSE
        return in_array($base, ['cname', 'license', 'readme'], true);
    }
    if (in_array($ext, WEBSAAS_EXECUTABLE_EXTS, true)) {
        return false;
    }
    return in_array($ext, WEBSAAS_STATIC_ALLOWED_EXTS, true);
}

/**
 * Apakah path adalah file .htaccess di dalam folder uploads/.
 */
function is_htaccess_in_uploads(string $relPath): bool
{
    $lower = strtolower(ltrim(str_replace('\\', '/', $relPath), '/'));
    $segments = explode('/', $lower);
    if (!in_array('uploads', $segments, true)) {
        return false;
    }
    return end($segments) === '.htaccess';
}

/**
 * Apakah path berada di dalam folder uploads/ (ekstensi executable selalu ditolak).
 */
function is_executable_in_uploads(string $relPath): bool
{
    $lower = strtolower(ltrim(str_replace('\\', '/', $relPath), '/'));
    $segments = explode('/', $lower);
    if (!in_array('uploads', $segments, true)) {
        return false;
    }
    $ext = strtolower(pathinfo($lower, PATHINFO_EXTENSION));
    return $ext !== '' && in_array($ext, WEBSAAS_EXECUTABLE_EXTS, true);
}

/**
 * Buat arsip backup ZIP dari folder tenant.
 *
 * @param string $slug         Slug tenant
 * @param string $type         'code' (tanpa folder preserve & tanpa backups) | 'full' (site/ lengkap termasuk data & uploads)
 * @param string $label        Label tambahan nama file backup
 * @return array{ok: bool, path: string, filename: string, size: int, message: string}
 */
function create_tenant_backup(string $slug, string $type = 'code', string $label = ''): array
{
    if (!class_exists('ZipArchive')) {
        return ['ok' => false, 'path' => '', 'filename' => '', 'size' => 0, 'message' => 'Ekstensi PHP ZipArchive tidak aktif.'];
    }

    $siteDir = tenant_site_dir($slug);
    $backupsDir = tenant_backups_dir($slug);
    if (!is_dir($siteDir)) {
        return ['ok' => false, 'path' => '', 'filename' => '', 'size' => 0, 'message' => 'Folder site tenant belum ada.'];
    }
    if (!is_dir($backupsDir) && !@mkdir($backupsDir, 0750, true)) {
        return ['ok' => false, 'path' => '', 'filename' => '', 'size' => 0, 'message' => 'Gagal membuat folder backups/.'];
    }

    $safeType = $type === 'full' ? 'full' : 'code';
    $safeLabel = $label !== '' ? '_' . preg_replace('/[^a-zA-Z0-9_-]/', '', $label) : '';
    $timestamp = date('Ymd_His');
    $filename = "{$slug}_{$safeType}_{$timestamp}{$safeLabel}.zip";
    $zipPath = $backupsDir . '/' . $filename;

    $zip = new ZipArchive();
    if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        return ['ok' => false, 'path' => '', 'filename' => '', 'size' => 0, 'message' => 'Gagal membuat file backup ZIP.'];
    }

    $added = 0;
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($siteDir, FilesystemIterator::SKIP_DOTS | FilesystemIterator::CURRENT_AS_FILEINFO),
        RecursiveIteratorIterator::LEAVES_ONLY
    );
    $normSite = rtrim(str_replace('\\', '/', realpath($siteDir) ?: $siteDir), '/') . '/';

    foreach ($it as $file) {
        if ($file->isLink() || !$file->isFile()) {
            continue;
        }
        $realPath = str_replace('\\', '/', $file->getPathname());
        if (!str_starts_with($realPath, $normSite)) {
            continue;
        }
        $rel = substr($realPath, strlen($normSite));
        if ($safeType === 'code' && should_preserve_path($rel)) {
            continue;
        }
        $zip->addFile($file->getPathname(), $rel);
        $added++;
    }

    $zip->close();

    if ($added === 0 && is_file($zipPath)) {
        @unlink($zipPath);
        return ['ok' => false, 'path' => '', 'filename' => '', 'size' => 0, 'message' => 'Tidak ada file yang dapat di-backup.'];
    }

    // Rotasi backup otomatis (sisakan terbaru sesuai WEBSAAS_MAX_BACKUPS_KEEP per tipe)
    prune_tenant_backups($slug, $safeType, WEBSAAS_MAX_BACKUPS_KEEP);

    return [
        'ok' => true,
        'path' => $zipPath,
        'filename' => $filename,
        'size' => is_file($zipPath) ? (int) filesize($zipPath) : 0,
        'message' => "Backup {$safeType} berhasil dibuat ({$added} file).",
    ];
}

/**
 * Hapus file backup lama agar tidak memboroskan disk VPS.
 */
function prune_tenant_backups(string $slug, string $type, int $keep): void
{
    $backupsDir = tenant_backups_dir($slug);
    if (!is_dir($backupsDir) || $keep < 1) {
        return;
    }
    $pattern = $backupsDir . "/{$slug}_{$type}_*.zip";
    $files = glob($pattern) ?: [];
    usort($files, static fn (string $a, string $b): int => filemtime($b) <=> filemtime($a));
    foreach (array_slice($files, $keep) as $old) {
        @unlink($old);
    }
}

/**
 * Daftar file backup yang tersedia untuk 1 tenant (terbaru di atas).
 */
function list_tenant_backups(string $slug): array
{
    $backupsDir = tenant_backups_dir($slug);
    if (!is_dir($backupsDir)) {
        return [];
    }
    $files = glob($backupsDir . '/*.zip') ?: [];
    usort($files, static fn (string $a, string $b): int => filemtime($b) <=> filemtime($a));
    $result = [];
    foreach ($files as $f) {
        $base = basename($f);
        $type = str_contains($base, '_full_') ? 'full' : 'code';
        $result[] = [
            'filename' => $base,
            'type' => $type,
            'size' => (int) filesize($f),
            'mtime' => (int) filemtime($f),
        ];
    }
    return $result;
}

/**
 * Deploy / update file ZIP ke folder site tenant dengan validasi keamanan penuh.
 *
 * @param PDO    $pdo
 * @param array  $tenant       Baris tenant dari tabel tenants
 * @param string $zipFilePath  Path lokal ke file ZIP yang akan diekstrak
 * @param string $origFilename Nama file asli (untuk logging)
 * @param string $actor        Username superadmin pelaku
 * @param bool   $isUpdate     True jika merge update (preserve data/db/uploads); False bila deploy awal
 * @param bool   $createBackup True untuk auto-backup kode lama sebelum menimpa
 * @return array{ok: bool, message: string, file_count: int, skipped_count: int, total_bytes: int, backup_file: string, warnings: array<int,string>}
 */
function deploy_zip_to_tenant(
    PDO $pdo,
    array $tenant,
    string $zipFilePath,
    string $origFilename,
    string $actor,
    bool $isUpdate = true,
    bool $createBackup = true
): array {
    $warnings = [];
    $tenantId = (int) $tenant['id'];
    $slug = (string) $tenant['slug'];
    $mode = (string) $tenant['mode'];
    $quotaBytes = max(1, (int) $tenant['quota_mb']) * 1048576;

    if (!class_exists('ZipArchive')) {
        return ['ok' => false, 'message' => 'Ekstensi PHP ZipArchive tidak tersedia di server.', 'file_count' => 0, 'skipped_count' => 0, 'total_bytes' => 0, 'backup_file' => '', 'warnings' => []];
    }

    if (!is_file($zipFilePath)) {
        return ['ok' => false, 'message' => 'File ZIP tidak ditemukan.', 'file_count' => 0, 'skipped_count' => 0, 'total_bytes' => 0, 'backup_file' => '', 'warnings' => []];
    }

    $maxZipMb = (int) get_setting($pdo, 'max_zip_mb', (string) WEBSAAS_MAX_ZIP_MB);
    $maxZipBytes = max(1, $maxZipMb) * 1048576;
    $maxExtractBytes = max(1, WEBSAAS_MAX_EXTRACT_MB) * 1048576;
    $zipSize = (int) filesize($zipFilePath);

    if ($zipSize <= 0) {
        return ['ok' => false, 'message' => 'File ZIP kosong atau rusak.', 'file_count' => 0, 'skipped_count' => 0, 'total_bytes' => 0, 'backup_file' => '', 'warnings' => []];
    }
    if ($zipSize > $maxZipBytes) {
        return ['ok' => false, 'message' => "Ukuran ZIP (" . format_bytes($zipSize) . ") melebihi batas maksimal ({$maxZipMb} MB).", 'file_count' => 0, 'skipped_count' => 0, 'total_bytes' => 0, 'backup_file' => '', 'warnings' => []];
    }

    $zip = new ZipArchive();
    $openRes = $zip->open($zipFilePath);
    if ($openRes !== true) {
        return ['ok' => false, 'message' => 'Gagal membuka file ZIP (kode error ZipArchive: ' . $openRes . ').', 'file_count' => 0, 'skipped_count' => 0, 'total_bytes' => 0, 'backup_file' => '', 'warnings' => []];
    }

    if ($zip->numFiles > WEBSAAS_MAX_ZIP_FILES) {
        $zip->close();
        return ['ok' => false, 'message' => 'Jumlah item dalam ZIP melebihi batas (' . WEBSAAS_MAX_ZIP_FILES . ' file).', 'file_count' => 0, 'skipped_count' => 0, 'total_bytes' => 0, 'backup_file' => '', 'warnings' => []];
    }

    // Tahap 1: Scan penuh sebelum mengekstrak apa pun (all-or-nothing validation)
    $cleanEntries = [];
    $totalUncompressed = 0;

    for ($i = 0; $i < $zip->numFiles; $i++) {
        $stat = $zip->statIndex($i);
        if (!$stat) {
            continue;
        }
        $rawName = (string) $stat['name'];
        $sanitized = sanitize_zip_entry_name($rawName);
        if ($sanitized === null) {
            $zip->close();
            log_activity($pdo, $tenantId, $slug, $actor, 'upload_zip_blocked', 'error', "Ditolak: terdeteksi path berbahaya (Zip-Slip) pada '{$rawName}'.", $origFilename);
            return ['ok' => false, 'message' => "ZIP ditolak demi keamanan: terdeteksi path berbahaya ({$rawName}).", 'file_count' => 0, 'skipped_count' => 0, 'total_bytes' => 0, 'backup_file' => '', 'warnings' => []];
        }
        if ($sanitized === '' || is_junk_zip_entry($sanitized)) {
            continue;
        }
        if (is_zip_entry_symlink($zip, $i)) {
            $zip->close();
            log_activity($pdo, $tenantId, $slug, $actor, 'upload_zip_blocked', 'error', "Ditolak: ZIP berisi symlink '{$rawName}'.", $origFilename);
            return ['ok' => false, 'message' => "ZIP ditolak demi keamanan: symlink tidak diizinkan ({$rawName}).", 'file_count' => 0, 'skipped_count' => 0, 'total_bytes' => 0, 'backup_file' => '', 'warnings' => []];
        }

        $isDir = str_ends_with(str_replace('\\', '/', $rawName), '/');
        $size = (int) ($stat['size'] ?? 0);
        if (!$isDir) {
            $totalUncompressed += $size;
            if ($totalUncompressed > $maxExtractBytes) {
                $zip->close();
                return ['ok' => false, 'message' => 'Total ukuran file setelah ekstrak melebihi batas (' . WEBSAAS_MAX_EXTRACT_MB . ' MB).', 'file_count' => 0, 'skipped_count' => 0, 'total_bytes' => 0, 'backup_file' => '', 'warnings' => []];
            }
        }

        $cleanEntries[] = [
            'index' => $i,
            'path' => $sanitized,
            'is_dir' => $isDir,
            'size' => $size,
        ];
    }

    if (empty($cleanEntries)) {
        $zip->close();
        return ['ok' => false, 'message' => 'ZIP tidak berisi file yang valid.', 'file_count' => 0, 'skipped_count' => 0, 'total_bytes' => 0, 'backup_file' => '', 'warnings' => []];
    }

    $stripPrefix = detect_zip_single_root_prefix($cleanEntries);

    // Validasi ekstensi & hitung estimasi ukuran akhir terhadap kuota
    $extractPlan = [];
    $skippedCount = 0;
    $plannedBytes = 0;
    $siteDir = tenant_site_dir($slug);

    $stripPrefixNoSlash = rtrim($stripPrefix, '/');
    foreach ($cleanEntries as $entry) {
        $rel = $entry['path'];
        if ($stripPrefix !== '') {
            if ($rel === $stripPrefixNoSlash) {
                continue;
            }
            if (str_starts_with($rel, $stripPrefix)) {
                $rel = substr($rel, strlen($stripPrefix));
            }
        }
        $rel = ltrim($rel, '/');
        if ($rel === '') {
            continue;
        }

        if ($entry['is_dir']) {
            $extractPlan[] = ['index' => $entry['index'], 'rel' => $rel, 'is_dir' => true, 'size' => 0];
            continue;
        }

        // Aturan mode static: blokir file PHP/executable
        if ($mode === 'static' && !is_allowed_static_file($rel)) {
            $zip->close();
            log_activity($pdo, $tenantId, $slug, $actor, 'upload_zip_blocked', 'error', "Mode static menolak file tidak diizinkan: '{$rel}'.", $origFilename);
            return ['ok' => false, 'message' => "Mode HTML Statis tidak mengizinkan file '{$rel}'. Ubah mode tenant ke 'PHP Native + SQLite' jika proyek membutuhkan PHP.", 'file_count' => 0, 'skipped_count' => 0, 'total_bytes' => 0, 'backup_file' => '', 'warnings' => []];
        }

        // Lewati file .htaccess di dalam uploads/ (umumnya dibuat otomatis oleh generator Web untuk Apache;
        // di Eduvay WebSaaS proteksi uploads/ sudah ditangani Caddy & tenant_router.php, dan tidak
        // mengekstraknya ke disk mencegah penyalahgunaan directive Apache).
        if ($mode === 'php_sqlite' && is_htaccess_in_uploads($rel)) {
            $warnings[] = "File '{$rel}' dilewati (proteksi folder uploads/ sudah ditangani otomatis oleh server).";
            continue;
        }

        // Aturan mode php_sqlite: jangan pernah menaruh file executable di folder uploads/
        if (is_executable_in_uploads($rel)) {
            $zip->close();
            log_activity($pdo, $tenantId, $slug, $actor, 'upload_zip_blocked', 'error', "Ditolak: file executable di dalam folder uploads/: '{$rel}'.", $origFilename);
            return ['ok' => false, 'message' => "ZIP ditolak demi keamanan: file skrip tidak boleh berada di dalam folder uploads/ ({$rel}).", 'file_count' => 0, 'skipped_count' => 0, 'total_bytes' => 0, 'backup_file' => '', 'warnings' => []];
        }

        // Aturan Preserve saat Update: lewati file persisten jika sudah ada di server
        $destPath = $siteDir . '/' . $rel;
        if ($isUpdate && should_preserve_path($rel) && file_exists($destPath)) {
            $skippedCount++;
            continue;
        }

        $plannedBytes += $entry['size'];
        $extractPlan[] = ['index' => $entry['index'], 'rel' => $rel, 'is_dir' => false, 'size' => $entry['size']];
    }

    // Cek kuota disk tenant secara kasar (ukuran existing folder preserve + backup + file baru)
    $currentUsed = dir_size_bytes(tenant_base_dir($slug));
    if (($currentUsed + $plannedBytes) > ($quotaBytes * 1.25)) {
        // Beri peringatan atau blokir bila jauh melewati kuota
        if (($currentUsed + $plannedBytes) > ($quotaBytes * 1.5)) {
            $zip->close();
            return [
                'ok' => false,
                'message' => 'Upload ditolak karena akan jauh melampaui kuota disk tenant (' . $tenant['quota_mb'] . ' MB). Naikkan kuota atau hapus backup lama.',
                'file_count' => 0,
                'skipped_count' => $skippedCount,
                'total_bytes' => 0,
                'backup_file' => '',
                'warnings' => [],
            ];
        }
        $warnings[] = 'Pemakaian disk tenant mendekati/sedikit melewati kuota ' . $tenant['quota_mb'] . ' MB.';
    }

    // Tahap 2: Pastikan folder site ada & buat backup kode lama bila update
    if (!is_dir($siteDir) && !@mkdir($siteDir, 0750, true)) {
        $zip->close();
        return ['ok' => false, 'message' => 'Gagal membuat folder site tenant.', 'file_count' => 0, 'skipped_count' => 0, 'total_bytes' => 0, 'backup_file' => '', 'warnings' => []];
    }

    $backupFile = '';
    if ($isUpdate && $createBackup) {
        $bak = create_tenant_backup($slug, 'code', 'pre_v' . ((int) $tenant['deploy_version'] + 1));
        if ($bak['ok']) {
            $backupFile = $bak['filename'];
        }
    }

    // Tahap 3: Ekstrak secara stream manual (mencegah Zip-Slip bawaan extractTo)
    $extractedCount = 0;
    $extractedBytes = 0;
    $realSite = realpath($siteDir);
    if ($realSite === false) {
        $zip->close();
        return ['ok' => false, 'message' => 'Direktori site tenant tidak dapat diakses.', 'file_count' => 0, 'skipped_count' => 0, 'total_bytes' => 0, 'backup_file' => $backupFile, 'warnings' => $warnings];
    }
    $normSite = rtrim(str_replace('\\', '/', $realSite), '/') . '/';

    foreach ($extractPlan as $item) {
        $targetPath = $normSite . $item['rel'];
        if ($item['is_dir']) {
            if (!is_dir($targetPath)) {
                @mkdir($targetPath, 0755, true);
            }
            continue;
        }

        $parentDir = dirname($targetPath);
        if (!is_dir($parentDir) && !@mkdir($parentDir, 0755, true)) {
            $warnings[] = "Gagal membuat folder untuk '{$item['rel']}'.";
            continue;
        }

        // Pastikan parentDir benar-benar masih di dalam siteDir
        $realParent = realpath($parentDir);
        if ($realParent === false || !str_starts_with(rtrim(str_replace('\\', '/', $realParent), '/') . '/', $normSite)) {
            continue;
        }

        // Jangan menimpa symlink eksisting
        if (is_link($targetPath)) {
            @unlink($targetPath);
        }

        $stream = $zip->getStream($zip->getNameIndex($item['index']));
        if ($stream === false) {
            $warnings[] = "Gagal membaca entry '{$item['rel']}' dari ZIP.";
            continue;
        }

        $out = @fopen($targetPath, 'wb');
        if ($out === false) {
            fclose($stream);
            $warnings[] = "Gagal menulis file '{$item['rel']}'.";
            continue;
        }

        $written = stream_copy_to_stream($stream, $out);
        fclose($stream);
        fclose($out);

        if ($written !== false) {
            $extractedCount++;
            $extractedBytes += (int) $written;
            @chmod($targetPath, 0644);
        }
    }

    $zip->close();

    // Pastikan folder data persisten yang ada punya izin tulis yang sehat untuk SQLite & uploads
    foreach (WEBSAAS_PRESERVE_DIRS as $pd) {
        $pPath = $siteDir . '/' . $pd;
        if (is_dir($pPath)) {
            @chmod($pPath, 0775);
        }
    }

    // Update metadata tenant
    $newVersion = (int) $tenant['deploy_version'] + 1;
    $diskUsed = dir_size_bytes(tenant_base_dir($slug));
    $pdo->prepare(
        'UPDATE tenants SET deploy_version = ?, disk_used_bytes = ?, last_deploy_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP WHERE id = ?'
    )->execute([$newVersion, $diskUsed, $tenantId]);

    $msg = "Deploy v{$newVersion} berhasil: {$extractedCount} file diekstrak (" . format_bytes($extractedBytes) . ")";
    if ($skippedCount > 0) {
        $msg .= ", {$skippedCount} file data/upload dipertahankan (tidak ditimpa)";
    }
    if ($backupFile !== '') {
        $msg .= ". Backup: {$backupFile}";
    }
    $msg .= '.';

    log_activity($pdo, $tenantId, $slug, $actor, 'upload_zip', 'ok', $msg, $origFilename, $extractedCount, $skippedCount, $extractedBytes);

    return [
        'ok' => true,
        'message' => $msg,
        'file_count' => $extractedCount,
        'skipped_count' => $skippedCount,
        'total_bytes' => $extractedBytes,
        'backup_file' => $backupFile,
        'warnings' => $warnings,
    ];
}

/**
 * Rollback kode tenant dari file backup ZIP yang dipilih (data & uploads tetap dipertahankan).
 */
function rollback_tenant_from_backup(PDO $pdo, array $tenant, string $backupFilename, string $actor): array
{
    $slug = (string) $tenant['slug'];
    // Anti path traversal pada nama file backup
    $base = basename($backupFilename);
    if ($base !== $backupFilename || !str_ends_with(strtolower($base), '.zip')) {
        return ['ok' => false, 'message' => 'Nama file backup tidak valid.'];
    }

    $backupPath = tenant_backups_dir($slug) . '/' . $base;
    if (!is_file($backupPath) || !is_path_within($backupPath, tenant_backups_dir($slug))) {
        return ['ok' => false, 'message' => 'File backup tidak ditemukan.'];
    }

    $res = deploy_zip_to_tenant($pdo, $tenant, $backupPath, $base, $actor, true, false);
    if ($res['ok']) {
        log_activity($pdo, (int) $tenant['id'], $slug, $actor, 'rollback', 'ok', "Rollback kode dari backup '{$base}' berhasil.", $base, $res['file_count'], $res['skipped_count'], $res['total_bytes']);
    }
    return $res;
}
