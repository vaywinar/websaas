<?php
/**
 * superadmin/includes/layout.php — Layout Shell Panel Superadmin + Helper Ikon SVG
 */

declare(strict_types=1);

require_once __DIR__ . '/../../app/auth.php';

/**
 * Render ikon SVG stroke ringkas (tajam di semua ukuran HP, mengikuti currentColor).
 */
function sa_icon(string $name): string
{
    $paths = [
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'save' => '<path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/><polyline points="7 3 7 8 15 8"/>',
        'upload' => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/>',
        'download' => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/>',
        'trash' => '<polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6M14 11v6"/><path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/>',
        'back' => '<line x1="19" y1="12" x2="5" y2="12"/><polyline points="12 19 5 12 12 5"/>',
        'external' => '<path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/>',
        'edit' => '<path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4Z"/>',
        'code' => '<polyline points="16 18 22 12 16 6"/><polyline points="8 6 2 12 8 18"/>',
        'filter' => '<polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"/>',
        'reset' => '<polyline points="1 4 1 10 7 10"/><path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"/>',
        'list' => '<line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><circle cx="4" cy="6" r="1"/><circle cx="4" cy="12" r="1"/><circle cx="4" cy="18" r="1"/>',
        'eye' => '<path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/>',
        'power' => '<path d="M18.36 6.64a9 9 0 1 1-12.73 0"/><line x1="12" y1="2" x2="12" y2="12"/>',
        'logout' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/>',
        'login' => '<path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><polyline points="10 17 15 12 10 7"/><line x1="15" y1="12" x2="3" y2="12"/>',
        'archive' => '<rect x="2" y="4" width="20" height="5" rx="1"/><path d="M4 9v9a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9"/><path d="M10 13h4"/>',
        'history' => '<polyline points="1 4 1 10 7 10"/><path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"/><polyline points="12 7 12 12 15 14"/>',
        'x' => '<line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>',
        'check' => '<polyline points="20 6 9 17 4 12"/>',
        'user_plus' => '<path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="8.5" cy="7" r="4"/><line x1="20" y1="8" x2="20" y2="14"/><line x1="23" y1="11" x2="17" y2="11"/>',
        'settings' => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9c.26.604.852.997 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/>',
        'dashboard' => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/>',
        'globe' => '<circle cx="12" cy="12" r="10"/><line x1="2" y1="12" x2="22" y2="12"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/>',
        'shield' => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>',
        'users' => '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        'key' => '<path d="M21 2l-2 2m-7.61 7.61a5.5 5.5 0 1 1-7.778 7.778 5.5 5.5 0 0 1 7.777-7.777zm0 0L15.5 7.5m0 0l3 3L22 7l-3-3m-3.5 3.5L19 4"/>',
        'menu' => '<line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/>',
        'file_plus' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="12" y1="18" x2="12" y2="12"/><line x1="9" y1="15" x2="15" y2="15"/>',
    ];
    $body = $paths[$name] ?? '<circle cx="12" cy="12" r="4"/>';
    return '<svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $body . '</svg>';
}

/**
 * Konten tombol responsif: ikon + teks di desktop, ikon saja di HP (<= 640px).
 */
function sa_btn(string $icon, string $label): string
{
    return '<span class="btn-ico" aria-hidden="true">' . sa_icon($icon) . '</span><span class="btn-lbl">' . e($label) . '</span>';
}

function sa_render_head(string $title): void
{
    $safeTitle = e($title);
    $appName = e(WEBSAAS_APP_NAME);
    echo <<<HTML
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>{$safeTitle} — {$appName}</title>
  <link rel="stylesheet" href="/assets/app.css?v=6">
  <script defer src="/assets/app.js?v=3"></script>
</head>
<body>
HTML;
}

function sa_render_shell_start(string $activeMenu, string $pageTitle, array $user): void
{
    $pdo = get_db();
    $baseDomain = get_setting($pdo, 'base_domain', WEBSAAS_BASE_DOMAIN);
    $panelHost = WEBSAAS_PANEL_SUBDOMAIN . '.' . $baseDomain;

    $menus = [
        'dashboard' => ['label' => 'Dashboard', 'href' => '/superadmin/index.php', 'icon' => 'dashboard'],
        'tenants' => ['label' => 'Subdomain Sekolah', 'href' => '/superadmin/tenants.php', 'icon' => 'globe'],
        'add_tenant' => ['label' => 'Buat Subdomain', 'href' => '/superadmin/tenant_create.php', 'icon' => 'plus'],
        'reserved' => ['label' => 'Subdomain Dilindungi', 'href' => '/superadmin/reserved.php', 'icon' => 'shield'],
        'logs' => ['label' => 'Log Aktivitas', 'href' => '/superadmin/logs.php', 'icon' => 'list'],
        'admins' => ['label' => 'Kelola Superadmin', 'href' => '/superadmin/admins.php', 'icon' => 'users'],
        'settings' => ['label' => 'Pengaturan Sistem', 'href' => '/superadmin/settings.php', 'icon' => 'settings'],
        'account' => ['label' => 'Akun & Password', 'href' => '/superadmin/account.php', 'icon' => 'key'],
    ];

    $safeTitle = e($pageTitle);
    $safePanelHost = e($panelHost);
    $safeUser = e($user['full_name'] ?: $user['username']);
    $safeUsername = e($user['username']);
    $csrf = csrf_field();

    echo '<div class="app-shell">';
    echo '<aside class="sidebar" id="sidebar">';
    echo '  <div class="brand">';
    echo '    <div class="brand-mark">EW</div>';
    echo '    <div style="min-width:0;"><div class="brand-title">Eduvay WebSaaS</div><div class="brand-sub">' . $safePanelHost . '</div></div>';
    echo '  </div>';
    echo '  <nav class="nav">';
    echo '    <div class="nav-label">Menu Utama</div>';
    foreach (['dashboard', 'tenants', 'add_tenant'] as $key) {
        $m = $menus[$key];
        $cls = $activeMenu === $key ? ' class="active"' : '';
        echo '    <a href="' . $m['href'] . '"' . $cls . ' title="' . e($m['label']) . '" aria-label="' . e($m['label']) . '"><span class="nav-icon">' . sa_icon($m['icon']) . '</span><span>' . e($m['label']) . '</span></a>';
    }
    echo '    <div class="nav-label">Operasional &amp; Sistem</div>';
    foreach (['reserved', 'logs', 'admins', 'settings', 'account'] as $key) {
        $m = $menus[$key];
        $cls = $activeMenu === $key ? ' class="active"' : '';
        echo '    <a href="' . $m['href'] . '"' . $cls . ' title="' . e($m['label']) . '" aria-label="' . e($m['label']) . '"><span class="nav-icon">' . sa_icon($m['icon']) . '</span><span>' . e($m['label']) . '</span></a>';
    }
    echo '  </nav>';
    echo '  <div class="sidebar-footer">';
    echo '    <div class="user-chip"><strong>' . $safeUser . '</strong><span>@' . $safeUsername . '</span></div>';
    echo '    <form method="POST" action="/superadmin/logout.php" style="margin:0;" data-confirm="Apakah Anda yakin ingin keluar dari panel Superadmin?" data-confirm-title="Konfirmasi Keluar" data-confirm-ok="Ya, Keluar" data-confirm-variant="danger">' . $csrf . '<button type="submit" class="btn btn-secondary btn-sm" title="Keluar" aria-label="Keluar">' . sa_btn('logout', 'Keluar') . '</button></form>';
    echo '  </div>';
    echo '</aside>';

    echo '<div class="main-area">';
    echo '  <header class="topbar">';
    echo '    <div style="display:flex;align-items:center;gap:8px;min-width:0;">';
    echo '      <button type="button" class="btn btn-secondary btn-icon mobile-toggle" id="mobileMenuBtn" aria-label="Ciutkan atau lebarkan sidebar" title="Ciutkan / Lebarkan Sidebar">' . sa_icon('menu') . '</button>';
    echo '      <h2 class="topbar-title">' . $safeTitle . '</h2>';
    echo '    </div>';
    echo '    <div class="topbar-actions">';
    echo '      <a href="/superadmin/tenant_create.php" class="btn btn-primary btn-sm" title="Subdomain Baru" aria-label="Subdomain Baru">' . sa_btn('plus', 'Subdomain Baru') . '</a>';
    echo '      <button type="button" class="btn btn-secondary btn-icon" id="themeToggle" title="Ganti tema" aria-label="Ganti tema">☾</button>';
    echo '    </div>';
    echo '  </header>';
    echo '  <main class="content">';

    $flash = pop_flash();
    if ($flash !== null) {
        $t = in_array($flash['type'], ['ok', 'error', 'danger', 'warning', 'info'], true) ? $flash['type'] : 'info';
        echo '<div data-ws-toast="' . e($t) . '" data-ws-msg="' . e((string) $flash['message']) . '" hidden></div>';
    }
}

function sa_render_shell_end(): void
{
    echo '  </main>';
    echo '</div>';
    echo '</div>';
    echo '</body></html>';
}
