#!/usr/bin/env php
<?php
/**
 * tests/run_tests.php — Automated Verification Suite untuk Eduvay WebSaaS
 *
 * Menggunakan direktori storage temporer terisolasi agar tidak mengotori storage/ produksi.
 */

declare(strict_types=1);

$testStorage = sys_get_temp_dir() . '/websaas_test_' . bin2hex(random_bytes(4));
putenv('WEBSAAS_STORAGE_DIR=' . $testStorage);
putenv('WEBSAAS_BASE_DOMAIN=eduvay.my.id');
putenv('WEBSAAS_PANEL_SUBDOMAIN=panel');

require_once __DIR__ . '/../app/zip_deployer.php';
require_once __DIR__ . '/../app/file_editor.php';
require_once __DIR__ . '/../app/tenant_router.php';
require_once __DIR__ . '/../app/auth.php';

$passed = 0;
$failed = 0;

function check(string $name, bool $cond, string $detail = ''): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "[PASS] {$name}\n";
    } else {
        $failed++;
        echo "[FAIL] {$name}" . ($detail !== '' ? " — {$detail}" : '') . "\n";
    }
}

function make_zip(string $path, array $files): void
{
    $zip = new ZipArchive();
    if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        throw new RuntimeException("Gagal membuat test zip: {$path}");
    }
    foreach ($files as $entryName => $content) {
        $zip->addFromString($entryName, $content);
    }
    $zip->close();
}

$tmpWork = $testStorage . '/_zips';
mkdir($tmpWork, 0750, true);

try {
    // 1. Helpers & Validation
    check('Slug valid (sdn1warukulon)', is_valid_slug('sdn1warukulon'));
    check('Slug invalid terlalu pendek (ab)', !is_valid_slug('ab'));
    check('Slug invalid double dash (sdn--1)', !is_valid_slug('sdn--1'));
    check('Slug invalid traversal (../x)', !is_valid_slug('../x'));
    check('Domain valid (smkn1.sch.id)', is_valid_domain('smkn1.sch.id'));
    check('Normalize host strip port', normalize_host('Panel.Eduvay.my.id:8002') === 'panel.eduvay.my.id');
    check('Block public path .sqlite', is_blocked_public_path('/data/school.sqlite'));
    check('Block public path .db-wal', is_blocked_public_path('/data/school.db-wal'));
    check('Block public path .env', is_blocked_public_path('/.env'));
    check('Block public path .zip', is_blocked_public_path('/backups/site.zip'));
    check('Allow public path index.php', !is_blocked_public_path('/index.php'));
    check('Allow public path .well-known', !is_blocked_public_path('/.well-known/acme-challenge/abc'));
    check('Block uploads PHP script', is_blocked_uploads_script('/uploads/shell.php'));
    check('Block uploads nested phtml', is_blocked_uploads_script('/assets/uploads/x.phtml'));
    check('Allow uploads image webp', !is_blocked_uploads_script('/uploads/foto.webp'));

    // 2. Database Init & Reserved Subdomains
    $pdo = get_db();
    $journalMode = strtolower((string) $pdo->query('PRAGMA journal_mode')->fetchColumn());
    check('SQLite journal_mode = wal', $journalMode === 'wal', "got: {$journalMode}");
    check('Reserved: edu', is_slug_reserved($pdo, 'edu'));
    check('Not reserved: emodul', !is_slug_reserved($pdo, 'emodul'));
    check('Reserved: www', is_slug_reserved($pdo, 'www'));
    check('Reserved: vps', is_slug_reserved($pdo, 'vps'));
    check('Reserved: absen-vps', is_slug_reserved($pdo, 'absen-vps'));
    check('Reserved: ws-vps', is_slug_reserved($pdo, 'ws-vps'));
    check('Reserved: panel', is_slug_reserved($pdo, 'panel'));
    check('Not reserved: sdn1uji', !is_slug_reserved($pdo, 'sdn1uji'));

    // 3. Auth & Brute-force lockout
    for ($i = 0; $i < WEBSAAS_LOGIN_MAX_ATTEMPTS; $i++) {
        $r = attempt_superadmin_login($pdo, 'superadmin', 'salahpassword');
        check('Login salah #' . ($i + 1) . ' ditolak', !$r['ok']);
    }
    $locked = attempt_superadmin_login($pdo, 'superadmin', 'EduvayAdmin#2026');
    check('Login terkunci setelah max attempts', !$locked['ok'] && str_contains($locked['message'], 'Terlalu banyak'), $locked['message']);

    // Clear lockout dan uji login sukses
    clear_failed_logins($pdo, 'superadmin', client_ip());
    $okLogin = attempt_superadmin_login($pdo, 'superadmin', 'EduvayAdmin#2026');
    check('Login sukses dengan password awal', $okLogin['ok'] && $okLogin['must_change_password'] === true);

    // 4. Tenant Provisioning & ZIP Deployer
    $pdo->prepare("INSERT INTO tenants (slug, school_name, mode, status, quota_mb) VALUES ('sdn1uji', 'SDN 1 Uji', 'php_sqlite', 'active', 50)")->execute();
    $tenant = get_tenant_by_slug($pdo, 'sdn1uji');
    check('Tenant lookup by host (sdn1uji.eduvay.my.id)', get_tenant_by_host($pdo, 'sdn1uji.eduvay.my.id')['slug'] === 'sdn1uji');
    check('Nested subdomain rejected (a.sdn1uji.eduvay.my.id)', get_tenant_by_host($pdo, 'a.sdn1uji.eduvay.my.id') === null);

    // 4a. Reject Zip-Slip
    $slipZip = $tmpWork . '/slip.zip';
    make_zip($slipZip, ['../../evil.php' => '<?php echo 1;']);
    $slipRes = deploy_zip_to_tenant($pdo, $tenant, $slipZip, 'slip.zip', 'tester', false, false);
    check('Zip-Slip ditolak', !$slipRes['ok'] && str_contains($slipRes['message'], 'berbahaya'), $slipRes['message']);

    // 4b. Reject executable in uploads/
    $upPhpZip = $tmpWork . '/up_php.zip';
    make_zip($upPhpZip, ['index.php' => 'ok', 'uploads/shell.php' => '<?php echo 1;']);
    $upPhpRes = deploy_zip_to_tenant($pdo, $tenant, $upPhpZip, 'up_php.zip', 'tester', false, false);
    check('File PHP di uploads/ ditolak', !$upPhpRes['ok'] && str_contains($upPhpRes['message'], 'uploads/'), $upPhpRes['message']);

    // 4b2. Reproduksi bug ZIP hasil webgenrator yang berisi uploads/.htaccess
    $pdo->prepare("INSERT INTO tenants (slug, school_name, mode, status, quota_mb) VALUES ('webgen1', 'SDN Webgen', 'php_sqlite', 'active', 50)")->execute();
    $webgenTenant = get_tenant_by_slug($pdo, 'webgen1');
    $webgenZip = $tmpWork . '/webgen.zip';
    make_zip($webgenZip, [
        'index.html' => '<h1>SDN Webgen</h1>',
        'api/db.php' => '<?php // db',
        'data/.htaccess' => "Options -Indexes\nRequire all denied\n",
        'data/index.php' => "<?php http_response_code(403);\n",
        'data/school.sqlite' => 'SQLITE_DATA',
        'uploads/.htaccess' => "Options -Indexes\n<FilesMatch \"\\.(php|phtml|phar|sh|cgi)$\">\n    Require all denied\n</FilesMatch>\n",
        'uploads/gallery/.gitkeep' => '',
        'uploads/profile/.gitkeep' => '',
    ]);
    $webgenRes = deploy_zip_to_tenant($pdo, $webgenTenant, $webgenZip, 'webgen.zip', 'tester', false, false);
    $webgenSite = tenant_site_dir('webgen1');
    check('Deploy ZIP hasil webgenrator (uploads/.htaccess) sukses tanpa gagal total', $webgenRes['ok'] && is_file($webgenSite . '/index.html') && is_file($webgenSite . '/uploads/gallery/.gitkeep'), $webgenRes['message']);
    check('uploads/.htaccess dilewati (tidak ditulis ke disk) & beri warning', $webgenRes['ok'] && !file_exists($webgenSite . '/uploads/.htaccess') && !empty($webgenRes['warnings']) && str_contains(implode(' ', $webgenRes['warnings']), 'uploads/.htaccess'), implode(' | ', $webgenRes['warnings']));

    // 4b3. Pastikan varian berbahaya selain basename .htaccess di uploads/ tetap ditolak
    $upEvilHtZip = $tmpWork . '/up_evil_ht.zip';
    make_zip($upEvilHtZip, ['index.php' => 'ok', 'uploads/evil.htaccess' => 'AddType application/x-httpd-php .jpg']);
    $upEvilHtRes = deploy_zip_to_tenant($pdo, $webgenTenant, $upEvilHtZip, 'up_evil_ht.zip', 'tester', false, false);
    check('File evil.htaccess di uploads/ tetap ditolak', !$upEvilHtRes['ok'] && str_contains($upEvilHtRes['message'], 'uploads/'), $upEvilHtRes['message']);

    // 4c. Deploy v1 dengan 1 folder pembungkus root tunggal
    $v1Zip = $tmpWork . '/v1.zip';
    make_zip($v1Zip, [
        'websekolah-v1/index.php' => '<?php echo "VERSION_1";',
        'websekolah-v1/data/school.sqlite' => 'ORIGINAL_SQLITE_DATA',
        'websekolah-v1/uploads/foto.jpg' => 'ORIGINAL_UPLOAD_PHOTO',
    ]);
    $v1Res = deploy_zip_to_tenant($pdo, $tenant, $v1Zip, 'v1.zip', 'tester', false, false);
    $siteDir = tenant_site_dir('sdn1uji');
    check('Deploy v1 sukses & auto-strip root wrapper', $v1Res['ok'] && is_file($siteDir . '/index.php'), $v1Res['message']);
    check('Isi index.php v1 benar', @file_get_contents($siteDir . '/index.php') === '<?php echo "VERSION_1";');

    // Simulasikan admin sekolah menulis data baru di server
    file_put_contents($siteDir . '/data/school.sqlite', 'LIVE_SCHOOL_DB_DO_NOT_OVERWRITE');
    file_put_contents($siteDir . '/uploads/foto.jpg', 'LIVE_PHOTO_DO_NOT_OVERWRITE');

    // 4d. Update v2 dengan preserve_data=true + auto_backup=true
    $tenant = get_tenant_by_slug($pdo, 'sdn1uji');
    $v2Zip = $tmpWork . '/v2.zip';
    make_zip($v2Zip, [
        'index.php' => '<?php echo "VERSION_2";',
        'data/school.sqlite' => 'EMPTY_TEMPLATE_DB',
        'uploads/foto.jpg' => 'PLACEHOLDER_PHOTO',
    ]);
    $v2Res = deploy_zip_to_tenant($pdo, $tenant, $v2Zip, 'v2.zip', 'tester', true, true);
    check('Update v2 sukses', $v2Res['ok'] && $v2Res['skipped_count'] === 2 && $v2Res['backup_file'] !== '', $v2Res['message']);
    check('Kode index.php terupdate ke v2', @file_get_contents($siteDir . '/index.php') === '<?php echo "VERSION_2";');
    check('data/school.sqlite TIDAK tertimpa', @file_get_contents($siteDir . '/data/school.sqlite') === 'LIVE_SCHOOL_DB_DO_NOT_OVERWRITE');
    check('uploads/foto.jpg TIDAK tertimpa', @file_get_contents($siteDir . '/uploads/foto.jpg') === 'LIVE_PHOTO_DO_NOT_OVERWRITE');

    // 4e. Rollback ke v1 dari backup otomatis (data tetap aman!)
    $tenant = get_tenant_by_slug($pdo, 'sdn1uji');
    $rbRes = rollback_tenant_from_backup($pdo, $tenant, $v2Res['backup_file'], 'tester');
    check('Rollback v1 sukses', $rbRes['ok'], $rbRes['message']);
    check('Kode kembali ke v1 setelah rollback', @file_get_contents($siteDir . '/index.php') === '<?php echo "VERSION_1";');
    check('data/school.sqlite tetap aman pasca rollback', @file_get_contents($siteDir . '/data/school.sqlite') === 'LIVE_SCHOOL_DB_DO_NOT_OVERWRITE');

    // 4f. Backup penuh memuat data/ & uploads/
    $fullBak = create_tenant_backup('sdn1uji', 'full', 'test');
    check('Backup penuh berhasil dibuat', $fullBak['ok'] && is_file($fullBak['path']), $fullBak['message']);
    if ($fullBak['ok']) {
        $bz = new ZipArchive();
        $bz->open($fullBak['path']);
        check('Backup penuh berisi data/school.sqlite', $bz->locateName('data/school.sqlite') !== false);
        check('Backup penuh berisi uploads/foto.jpg', $bz->locateName('uploads/foto.jpg') !== false);
        $bz->close();
    }

    // 4g. Mode static menolak .php
    $pdo->prepare("INSERT INTO tenants (slug, school_name, mode, status, quota_mb) VALUES ('statis1', 'Statis 1', 'static', 'active', 50)")->execute();
    $staticTenant = get_tenant_by_slug($pdo, 'statis1');
    $phpInStaticZip = $tmpWork . '/php_static.zip';
    make_zip($phpInStaticZip, ['index.php' => '<?php echo "NO";']);
    $stBad = deploy_zip_to_tenant($pdo, $staticTenant, $phpInStaticZip, 'php_static.zip', 'tester', false, false);
    check('Mode static menolak file .php', !$stBad['ok'], $stBad['message']);

    $htmlZip = $tmpWork . '/html_ok.zip';
    make_zip($htmlZip, ['index.html' => '<h1>Halo Statis</h1>', 'style.css' => 'body{}']);
    $stOk = deploy_zip_to_tenant($pdo, $staticTenant, $htmlZip, 'html_ok.zip', 'tester', false, false);
    check('Mode static menerima HTML/CSS', $stOk['ok'] && is_file(tenant_site_dir('statis1') . '/index.html'), $stOk['message']);

    // 4h. Reproduksi bug ZIP Windows/7-Zip dengan entry direktori root eksplisit ('web sekolah/')
    $winZip = $tmpWork . '/win_wrapper.zip';
    $wz = new ZipArchive();
    $wz->open($winZip, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $wz->addEmptyDir('web sekolah');
    $wz->addEmptyDir('web sekolah/css');
    $wz->addFromString('web sekolah/index.html', '<h1>WEB SEKOLAH ASLI</h1>');
    $wz->addFromString('web sekolah/css/styles.css', 'body{margin:0}');
    $wz->close();
    $pdo->prepare("INSERT INTO tenants (slug, school_name, mode, status, quota_mb) VALUES ('winwrap', 'Win Wrap', 'php_sqlite', 'active', 50)")->execute();
    $winTenant = get_tenant_by_slug($pdo, 'winwrap');
    create_tenant_starter_page(tenant_site_dir('winwrap'), 'Win Wrap', 'winwrap.eduvay.my.id');
    $winRes = deploy_zip_to_tenant($pdo, $winTenant, $winZip, 'win_wrapper.zip', 'tester', false, false);
    $winSite = tenant_site_dir('winwrap');
    check('ZIP dgn entry folder root (Windows) otomatis dikupas ke site/index.html', $winRes['ok'] && str_contains((string) @file_get_contents($winSite . '/index.html'), 'WEB SEKOLAH ASLI'), $winRes['message']);
    check('Tidak menyisakan subfolder kosong site/web sekolah/', !is_dir($winSite . '/web sekolah'));

    // 4i. Editor File Cepat (CRUD + Keamanan)
    $edCreateJs = editor_save_file($pdo, $winTenant, 'js/app.js', 'console.log("ok");', 'tester', true);
    check('Editor buat file JS baru (js/app.js)', $edCreateJs['ok'], $edCreateJs['message']);

    $edReadJs = editor_read_file($tenant, 'data/school.sqlite');
    check('Editor tolak baca file .sqlite', !$edReadJs['ok']);

    $edReadWinJs = editor_read_file($winTenant, 'js/app.js');
    check('Editor baca isi file JS', $edReadWinJs['ok'] && $edReadWinJs['content'] === 'console.log("ok");');

    $edUpdateJs = editor_save_file($pdo, $winTenant, 'js/app.js', 'console.log("updated");', 'tester', false);
    check('Editor simpan perubahan JS', $edUpdateJs['ok'] && @file_get_contents($winSite . '/js/app.js') === 'console.log("updated");');

    $edBadJson = editor_save_file($pdo, $winTenant, 'data/bad.json', '{broken json', 'tester', true);
    check('Editor beri warning jika sintaks JSON tidak valid', $edBadJson['ok'] && $edBadJson['warning'] !== '', $edBadJson['warning']);

    $edTraversal = editor_read_file($winTenant, '../../master.sqlite');
    check('Editor tolak path traversal (../../master.sqlite)', !$edTraversal['ok']);

    $edStaticPhp = editor_save_file($pdo, $staticTenant, 'evil.php', '<?php echo 1;', 'tester', true);
    check('Editor mode static tolak file .php', !$edStaticPhp['ok']);

    $edUploadsPhp = editor_save_file($pdo, $winTenant, 'uploads/shell.php', '<?php echo 1;', 'tester', true);
    check('Editor tolak file .php di uploads/', !$edUploadsPhp['ok']);

    $edDelDb = editor_delete_file($pdo, $tenant, 'data/school.sqlite', 'tester');
    check('Editor tolak hapus file .sqlite', !$edDelDb['ok']);

    $edDelJs = editor_delete_file($pdo, $winTenant, 'js/app.js', 'tester');
    check('Editor hapus file JS', $edDelJs['ok'] && !is_file($winSite . '/js/app.js'));

    // 5. HTTP End-to-End Test dengan PHP built-in server
    $port = 18082;
    $phpBin = escapeshellarg(PHP_BINARY);
    $cmd = sprintf('%s -S 127.0.0.1:%d -t %s %s', $phpBin, $port, escapeshellarg(WEBSAAS_PUBLIC_DIR), escapeshellarg(WEBSAAS_PUBLIC_DIR . '/router.php'));
    $descriptors = [0 => ['pipe', 'r'], 1 => ['file', $testStorage . '/srv_out.log', 'a'], 2 => ['file', $testStorage . '/srv_err.log', 'a']];
    // Wariskan seluruh env parent (termasuk SystemRoot/PATH & WEBSAAS_STORAGE_DIR dari putenv)
    $proc = proc_open($cmd, $descriptors, $pipes, WEBSAAS_ROOT, null);
    // Tunggu sampai port siap (maks 5 detik)
    for ($w = 0; $w < 25; $w++) {
        $sock = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.2);
        if (is_resource($sock)) {
            fclose($sock);
            break;
        }
        usleep(200000);
    }

    $httpGet = static function (string $path) use ($port): array {
        $ctx = stream_context_create(['http' => ['ignore_errors' => true, 'timeout' => 5]]);
        $body = (string) @file_get_contents("http://127.0.0.1:{$port}{$path}", false, $ctx);
        $code = 0;
        if (!empty($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m)) {
            $code = (int) $m[1];
        }
        return ['code' => $code, 'body' => $body];
    };

    try {
        $r1 = $httpGet('/api/check-domain.php?domain=panel.eduvay.my.id');
        check('HTTP ask panel.eduvay.my.id -> 200', $r1['code'] === 200, "code={$r1['code']} body={$r1['body']}");

        $r2 = $httpGet('/api/check-domain.php?domain=edu.eduvay.my.id');
        check('HTTP ask reserved edu.eduvay.my.id -> 403', $r2['code'] === 403, "code={$r2['code']}");

        $r3 = $httpGet('/api/check-domain.php?domain=belumada.eduvay.my.id');
        check('HTTP ask unknown subdomain -> 404', $r3['code'] === 404, "code={$r3['code']}");

        $r4 = $httpGet('/api/check-domain.php?domain=sdn1uji.eduvay.my.id');
        check('HTTP ask active tenant sdn1uji -> 200', $r4['code'] === 200, "code={$r4['code']}");

        $r5 = $httpGet('/?__tenant=sdn1uji');
        check('HTTP render tenant PHP index.php -> 200 VERSION_1', $r5['code'] === 200 && str_contains($r5['body'], 'VERSION_1'), "code={$r5['code']} body={$r5['body']}");

        $r6 = $httpGet('/data/school.sqlite?__tenant=sdn1uji');
        check('HTTP blokir akses langsung /data/school.sqlite -> 403', $r6['code'] === 403, "code={$r6['code']}");

        $r7 = $httpGet('/uploads/shell.php?__tenant=sdn1uji');
        check('HTTP blokir eksekusi /uploads/shell.php -> 403', $r7['code'] === 403, "code={$r7['code']}");

        $pdo->exec("UPDATE tenants SET status = 'suspended' WHERE slug = 'sdn1uji'");
        $r8 = $httpGet('/api/check-domain.php?domain=sdn1uji.eduvay.my.id');
        check('HTTP ask suspended tenant -> 404', $r8['code'] === 404, "code={$r8['code']}");

        $r9 = $httpGet('/?__tenant=sdn1uji');
        check('HTTP render suspended tenant -> 503 maintenance', $r9['code'] === 503, "code={$r9['code']}");

        $r10 = $httpGet('/superadmin/login.php');
        check('HTTP superadmin login page -> 200 dengan csrf_token', $r10['code'] === 200 && str_contains($r10['body'], 'csrf_token'), "code={$r10['code']}");

        // 5b. Uji mode cookie lokal untuk aset relatif (css/js/data) tanpa edit hosts
        $httpGetHdr = static function (string $path, array $headers = []) use ($port): array {
            $ctx = stream_context_create(['http' => ['ignore_errors' => true, 'timeout' => 5, 'header' => implode("\r\n", $headers)]]);
            $body = (string) @file_get_contents("http://127.0.0.1:{$port}{$path}", false, $ctx);
            $code = 0;
            $rawHeaders = $http_response_header ?? [];
            if (!empty($rawHeaders[0]) && preg_match('/\s(\d{3})\s/', $rawHeaders[0], $m)) {
                $code = (int) $m[1];
            }
            return ['code' => $code, 'body' => $body, 'headers' => implode("\n", $rawHeaders)];
        };

        $r11 = $httpGetHdr('/?__tenant=statis1');
        check('HTTP lokal ?__tenant set cookie WEBSAAS_LOCAL_TENANT', $r11['code'] === 200 && str_contains($r11['headers'], 'WEBSAAS_LOCAL_TENANT=statis1'), "headers={$r11['headers']}");

        $r12 = $httpGetHdr('/style.css', ['Cookie: WEBSAAS_LOCAL_TENANT=statis1']);
        check('HTTP lokal aset /style.css via cookie -> 200', $r12['code'] === 200 && str_contains($r12['body'], 'body{}'), "code={$r12['code']}");

        $r13 = $httpGetHdr('/superadmin/login.php', ['Cookie: WEBSAAS_LOCAL_TENANT=statis1']);
        check('HTTP lokal /superadmin/login.php tetap 200 walau ada cookie tenant', $r13['code'] === 200 && str_contains($r13['body'], 'csrf_token'), "code={$r13['code']}");

        // 5c. Reproduksi bug redirect loop account.php di FrankenPHP (SCRIPT_NAME = /router.php)
        // Gunakan curl POST login nyata + akses /superadmin/account.php & /superadmin/index.php lewat helper script
        $reproFile = $tmpWork . '/repro_auth.php';
        file_put_contents($reproFile, <<<'PHP'
<?php
putenv('WEBSAAS_STORAGE_DIR=' . $argv[1]);
require $argv[2] . '/app/auth.php';
$_SERVER['SCRIPT_NAME'] = '/router.php';
$_SERVER['REQUEST_URI'] = $argv[3];
start_superadmin_session();
$_SESSION['sa_id'] = 1;
$_SESSION['sa_username'] = 'superadmin';
$_SESSION['sa_full_name'] = 'Super Administrator';
$_SESSION['sa_must_change_password'] = true;
$_SESSION['sa_last_activity'] = time();
$user = require_superadmin();
echo 'OK_ALLOWED:' . $user['username'];
PHP);
        // Cek apakah redirect_to() dipanggil via shutdown/output? headers_list() kosong di CLI,
        // jadi jalankan langsung lewat fungsi helper current_request_script_name() atau cek melalui PHP built-in server!
        // Di sini kita uji langsung menggunakan HTTP cookie login asli ke built-in server:
        $reproAcc = $reproOut = '';
        $cookieJar = $tmpWork . '/cj.txt';
        $loginPage = $httpGetHdr('/superadmin/login.php');
        preg_match('/name="csrf_token"\s+value="([^"]+)"/', $loginPage['body'], $cm);
        $csrfVal = $cm[1] ?? '';
        $sessCookie = '';
        if (preg_match('/Set-Cookie:\s*(WEBSAAS_SESS=[^;\r\n]+)/i', $loginPage['headers'], $sm)) {
            $sessCookie = $sm[1];
        }
        $postBody = http_build_query(['csrf_token' => $csrfVal, 'username' => 'superadmin', 'password' => 'EduvayAdmin#2026']);
        $postCtx = stream_context_create(['http' => [
            'method' => 'POST',
            'ignore_errors' => true,
            'follow_location' => 0,
            'header' => "Content-Type: application/x-www-form-urlencoded\r\nCookie: {$sessCookie}\r\n",
            'content' => $postBody,
        ]]);
        @file_get_contents("http://127.0.0.1:{$port}/superadmin/login.php", false, $postCtx);
        foreach (($http_response_header ?? []) as $rh) {
            if (preg_match('/^Set-Cookie:\s*(WEBSAAS_SESS=[^;\r\n]+)/i', $rh, $sm2)) {
                $sessCookie = $sm2[1];
            }
        }
        // Cek akses /superadmin/account.php & /superadmin/index.php dengan sesi must_change_password=true
        $accCheck = $httpGetHdr('/superadmin/account.php', ["Cookie: {$sessCookie}"]);
        check('HTTP /superadmin/account.php (must_change_password=true) -> 200 tanpa redirect loop', $accCheck['code'] === 200 && str_contains($accCheck['body'], 'new_password'), "code={$accCheck['code']}");
        $idxCtx = stream_context_create(['http' => ['ignore_errors' => true, 'follow_location' => 0, 'header' => "Cookie: {$sessCookie}\r\n"]]);
        @file_get_contents("http://127.0.0.1:{$port}/superadmin/index.php", false, $idxCtx);
        $idxCode = 0;
        $idxLoc = '';
        foreach (($http_response_header ?? []) as $rh) {
            if (preg_match('/\s(\d{3})\s/', $rh, $im)) { $idxCode = (int) $im[1]; }
            if (stripos($rh, 'Location:') === 0) { $idxLoc = trim(substr($rh, 9)); }
        }
        check('HTTP /superadmin/index.php (must_change_password=true) -> 302 ke account.php', $idxCode === 302 && str_contains($idxLoc, '/superadmin/account.php'), "code={$idxCode} loc={$idxLoc}");
        // Uji langsung helper script name simulasi FrankenPHP (SCRIPT_NAME=/router.php)
        $simOut = trim((string) shell_exec(sprintf('%s %s %s %s %s', escapeshellarg(PHP_BINARY), escapeshellarg($reproFile), escapeshellarg($testStorage), escapeshellarg(WEBSAAS_ROOT), escapeshellarg('/superadmin/account.php'))));
        check('Simulasi FrankenPHP (SCRIPT_NAME=/router.php) pada /superadmin/account.php lolos', $simOut === 'OK_ALLOWED:superadmin', "got={$simOut}");

        // 5d. Uji read-only reserved.php & info retensi logs.php (pakai akun admin aktif tanpa must_change_password)
        $roPass = 'ReadOnlyTest#2026';
        $pdo->prepare('INSERT INTO superadmins (username, password_hash, full_name, is_active, must_change_password) VALUES (?, ?, ?, 1, 0)')
            ->execute(['tester_ro', password_hash($roPass, PASSWORD_DEFAULT), 'Tester ReadOnly']);
        $pdo->prepare('INSERT OR REPLACE INTO reserved_subdomains (slug, reason) VALUES (?, ?)')
            ->execute(['khusus-uji', 'Subdomain kustom uji']);

        $loginPage2 = $httpGetHdr('/superadmin/login.php');
        preg_match('/name="csrf_token"\s+value="([^"]+)"/', $loginPage2['body'], $cm2);
        $csrf2 = $cm2[1] ?? '';
        $sess2 = '';
        if (preg_match('/Set-Cookie:\s*(WEBSAAS_SESS=[^;\r\n]+)/i', $loginPage2['headers'], $sm3)) {
            $sess2 = $sm3[1];
        }
        $postLogin2 = stream_context_create(['http' => [
            'method' => 'POST',
            'ignore_errors' => true,
            'follow_location' => 0,
            'header' => "Content-Type: application/x-www-form-urlencoded\r\nCookie: {$sess2}\r\n",
            'content' => http_build_query(['csrf_token' => $csrf2, 'username' => 'tester_ro', 'password' => $roPass]),
        ]]);
        @file_get_contents("http://127.0.0.1:{$port}/superadmin/login.php", false, $postLogin2);
        foreach (($http_response_header ?? []) as $rh) {
            if (preg_match('/^Set-Cookie:\s*(WEBSAAS_SESS=[^;\r\n]+)/i', $rh, $sm4)) {
                $sess2 = $sm4[1];
            }
        }

        // Ambil CSRF aktif setelah login
        $idxPage2 = $httpGetHdr('/superadmin/index.php', ["Cookie: {$sess2}"]);
        preg_match('/name="csrf_token"\s+value="([^"]+)"/', $idxPage2['body'], $cm3);
        $csrfActive = $cm3[1] ?? '';

        $resPage = $httpGetHdr('/superadmin/reserved.php', ["Cookie: {$sess2}"]);
        check('HTTP /superadmin/reserved.php -> 200 read-only tanpa form add/delete', $resPage['code'] === 200
            && !str_contains($resPage['body'], 'value="add"')
            && !str_contains($resPage['body'], 'value="delete"')
            && str_contains($resPage['body'], 'Bawaan Sistem')
            && str_contains($resPage['body'], 'Kustom')
            && str_contains($resPage['body'], 'khusus-uji'),
            "code={$resPage['code']}"
        );

        $resPostDelCtx = stream_context_create(['http' => [
            'method' => 'POST',
            'ignore_errors' => true,
            'follow_location' => 0,
            'header' => "Content-Type: application/x-www-form-urlencoded\r\nCookie: {$sess2}\r\n",
            'content' => http_build_query(['csrf_token' => $csrfActive, 'action' => 'delete', 'slug' => 'khusus-uji']),
        ]]);
        @file_get_contents("http://127.0.0.1:{$port}/superadmin/reserved.php", false, $resPostDelCtx);
        $delCode = 0;
        foreach (($http_response_header ?? []) as $rh) {
            if (preg_match('/\s(\d{3})\s/', $rh, $dm)) { $delCode = (int) $dm[1]; }
        }
        $stillExists = (bool) $pdo->query("SELECT 1 FROM reserved_subdomains WHERE slug = 'khusus-uji'")->fetchColumn();
        check('POST delete /superadmin/reserved.php -> 405 & data tetap utuh', $delCode === 405 && $stillExists, "code={$delCode} exists=" . ($stillExists ? '1' : '0'));

        $resPostAddCtx = stream_context_create(['http' => [
            'method' => 'POST',
            'ignore_errors' => true,
            'follow_location' => 0,
            'header' => "Content-Type: application/x-www-form-urlencoded\r\nCookie: {$sess2}\r\n",
            'content' => http_build_query(['csrf_token' => $csrfActive, 'action' => 'add', 'slug' => 'baru-terlarang', 'reason' => 'uji']),
        ]]);
        @file_get_contents("http://127.0.0.1:{$port}/superadmin/reserved.php", false, $resPostAddCtx);
        $addCode = 0;
        foreach (($http_response_header ?? []) as $rh) {
            if (preg_match('/\s(\d{3})\s/', $rh, $am)) { $addCode = (int) $am[1]; }
        }
        $notAdded = !(bool) $pdo->query("SELECT 1 FROM reserved_subdomains WHERE slug = 'baru-terlarang'")->fetchColumn();
        check('POST add /superadmin/reserved.php -> 405 & tidak menambah baris', $addCode === 405 && $notAdded, "code={$addCode} notAdded=" . ($notAdded ? '1' : '0'));

        $logsPage = $httpGetHdr('/superadmin/logs.php', ["Cookie: {$sess2}"]);
        check('HTTP /superadmin/logs.php tampilkan total log & retensi tanpa tombol hapus', $logsPage['code'] === 200
            && str_contains($logsPage['body'], '90 hari')
            && str_contains($logsPage['body'], '5.000')
            && !str_contains($logsPage['body'], 'value="delete"'),
            "code={$logsPage['code']}"
        );

        // 5f. Uji hapus permanen tenant (hapus site/, backups/, dotfiles, dan record DB; log audit tetap tersimpan)
        $pdo->prepare("INSERT INTO tenants (slug, school_name, mode, status, quota_mb) VALUES ('hapus-uji', 'Sekolah Hapus Uji', 'static', 'active', 50)")->execute();
        $delTenant = get_tenant_by_slug($pdo, 'hapus-uji');
        $delId = (int) $delTenant['id'];
        $delBase = tenant_base_dir('hapus-uji');
        mkdir($delBase . '/site/uploads', 0750, true);
        mkdir($delBase . '/backups', 0750, true);
        file_put_contents($delBase . '/site/index.html', '<h1>Hapus</h1>');
        file_put_contents($delBase . '/site/.env', 'SECRET=1');
        file_put_contents($delBase . '/site/uploads/foto.jpg', 'IMG');
        file_put_contents($delBase . '/backups/bak.zip', 'ZIP');

        $delTenantCtx = stream_context_create(['http' => [
            'method' => 'POST',
            'ignore_errors' => true,
            'follow_location' => 0,
            'header' => "Content-Type: application/x-www-form-urlencoded\r\nCookie: {$sess2}\r\n",
            'content' => http_build_query(['csrf_token' => $csrfActive, 'action' => 'delete_tenant', 'confirm_slug' => 'hapus-uji']),
        ]]);
        @file_get_contents("http://127.0.0.1:{$port}/superadmin/tenant_detail.php?id={$delId}", false, $delTenantCtx);
        $delTenantGone = (get_tenant_by_id($pdo, $delId) === null);
        $delDirGone = !file_exists($delBase);
        $delLogExists = (int) $pdo->query("SELECT COUNT(*) FROM deploy_logs WHERE tenant_slug = 'hapus-uji' AND action = 'tenant_deleted'")->fetchColumn();
        check('Hapus permanen tenant hapus seluruh file & record DB (log audit tetap ada)', $delTenantGone && $delDirGone && $delLogExists === 1, "rowGone=" . ($delTenantGone ? '1' : '0') . " dirGone=" . ($delDirGone ? '1' : '0') . " log={$delLogExists}");

        // 5e. Uji auto-prune deploy_logs (umur > 90 hari & batas baris)
        $hasPruneFn = function_exists('prune_deploy_logs');
        check('Fungsi prune_deploy_logs() tersedia', $hasPruneFn);
        if ($hasPruneFn) {
            $oldUtc = gmdate('Y-m-d H:i:s', time() - (95 * 86400));
            $freshUtc = gmdate('Y-m-d H:i:s', time() - (2 * 86400));
            $pdo->prepare("INSERT INTO deploy_logs (tenant_slug, actor_username, action, status, message, ip_address, created_at) VALUES ('', 'tester', 'old_log', 'info', 'log lama', '127.0.0.1', ?)")
                ->execute([$oldUtc]);
            $pdo->prepare("INSERT INTO deploy_logs (tenant_slug, actor_username, action, status, message, ip_address, created_at) VALUES ('', 'tester', 'fresh_log', 'info', 'log baru', '127.0.0.1', ?)")
                ->execute([$freshUtc]);
            // Trigger otomatis lewat log_activity() untuk menguji prune umur 90 hari
            log_activity($pdo, null, '', 'tester', 'trigger_prune', 'info', 'memicu auto-prune');
            $oldCount = (int) $pdo->query("SELECT COUNT(*) FROM deploy_logs WHERE action = 'old_log'")->fetchColumn();
            $freshCount = (int) $pdo->query("SELECT COUNT(*) FROM deploy_logs WHERE action = 'fresh_log'")->fetchColumn();
            check('Auto-prune via log_activity() hapus log > 90 hari & pertahankan log baru', $oldCount === 0 && $freshCount === 1, "old={$oldCount} fresh={$freshCount}");

            // Uji batas baris maksimal dengan argumen kecil
            for ($i = 1; $i <= 6; $i++) {
                $pdo->prepare("INSERT INTO deploy_logs (tenant_slug, actor_username, action, status, message, ip_address) VALUES ('', 'tester', ?, 'info', 'uji batas baris', '127.0.0.1')")
                    ->execute(['cap_' . $i]);
            }
            $deletedByCap = prune_deploy_logs($pdo, 90, 5);
            $remainTotal = (int) $pdo->query('SELECT COUNT(*) FROM deploy_logs')->fetchColumn();
            $hasLatest = (int) $pdo->query("SELECT COUNT(*) FROM deploy_logs WHERE action = 'cap_6'")->fetchColumn();
            $hasOldCap = (int) $pdo->query("SELECT COUNT(*) FROM deploy_logs WHERE action = 'cap_1'")->fetchColumn();
            check('prune_deploy_logs() memotong hingga maks baris terbaru', $deletedByCap > 0 && $remainTotal === 5 && $hasLatest === 1 && $hasOldCap === 0, "deleted={$deletedByCap} remain={$remainTotal} latest={$hasLatest} oldCap={$hasOldCap}");
        }
    } finally {
        if (is_resource($proc)) {
            proc_terminate($proc);
            foreach ($pipes as $p) {
                if (is_resource($p)) {
                    fclose($p);
                }
            }
            proc_close($proc);
        }
    }
} finally {
    rrmdir_safe($testStorage);
}

echo "\n====================================\n";
echo "HASIL: {$passed} PASS, {$failed} FAIL\n";
echo "====================================\n";
exit($failed > 0 ? 1 : 0);
