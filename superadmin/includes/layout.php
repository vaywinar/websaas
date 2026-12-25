<?php
/**
 * superadmin/includes/layout.php — Layout Shell Panel Superadmin
 */

declare(strict_types=1);

require_once __DIR__ . '/../../app/auth.php';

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
  <link rel="stylesheet" href="/assets/app.css">
  <script defer src="/assets/app.js"></script>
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
        'dashboard' => ['label' => 'Dashboard', 'href' => '/superadmin/index.php', 'icon' => '▦'],
        'tenants' => ['label' => 'Subdomain Sekolah', 'href' => '/superadmin/tenants.php', 'icon' => '🌐'],
        'add_tenant' => ['label' => 'Buat Subdomain', 'href' => '/superadmin/tenant_create.php', 'icon' => '＋'],
        'reserved' => ['label' => 'Subdomain Dilindungi', 'href' => '/superadmin/reserved.php', 'icon' => '🛡'],
        'logs' => ['label' => 'Log Aktivitas', 'href' => '/superadmin/logs.php', 'icon' => '☰'],
        'admins' => ['label' => 'Kelola Superadmin', 'href' => '/superadmin/admins.php', 'icon' => '👤'],
        'settings' => ['label' => 'Pengaturan Sistem', 'href' => '/superadmin/settings.php', 'icon' => '⚙'],
        'account' => ['label' => 'Akun & Password', 'href' => '/superadmin/account.php', 'icon' => '🔑'],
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
    echo '    <div><div class="brand-title">Eduvay WebSaaS</div><div class="brand-sub">' . $safePanelHost . '</div></div>';
    echo '  </div>';
    echo '  <nav class="nav">';
    echo '    <div class="nav-label">Menu Utama</div>';
    foreach (['dashboard', 'tenants', 'add_tenant'] as $key) {
        $m = $menus[$key];
        $cls = $activeMenu === $key ? ' class="active"' : '';
        echo '    <a href="' . $m['href'] . '"' . $cls . '><span class="nav-icon">' . $m['icon'] . '</span><span>' . e($m['label']) . '</span></a>';
    }
    echo '    <div class="nav-label">Operasional &amp; Sistem</div>';
    foreach (['reserved', 'logs', 'admins', 'settings', 'account'] as $key) {
        $m = $menus[$key];
        $cls = $activeMenu === $key ? ' class="active"' : '';
        echo '    <a href="' . $m['href'] . '"' . $cls . '><span class="nav-icon">' . $m['icon'] . '</span><span>' . e($m['label']) . '</span></a>';
    }
    echo '  </nav>';
    echo '  <div class="sidebar-footer">';
    echo '    <div class="user-chip"><strong>' . $safeUser . '</strong><span>@' . $safeUsername . '</span></div>';
    echo '    <form method="POST" action="/superadmin/logout.php" style="margin:0;">' . $csrf . '<button type="submit" class="btn btn-secondary btn-sm" title="Keluar">Keluar</button></form>';
    echo '  </div>';
    echo '</aside>';

    echo '<div class="main-area">';
    echo '  <header class="topbar">';
    echo '    <div style="display:flex;align-items:center;gap:10px;">';
    echo '      <button type="button" class="btn btn-secondary btn-icon mobile-toggle" id="mobileMenuBtn" aria-label="Menu">☰</button>';
    echo '      <h2 class="topbar-title">' . $safeTitle . '</h2>';
    echo '    </div>';
    echo '    <div class="topbar-actions">';
    echo '      <a href="/superadmin/tenant_create.php" class="btn btn-primary btn-sm">+ Subdomain Baru</a>';
    echo '      <button type="button" class="btn btn-secondary btn-icon" id="themeToggle" title="Ganti tema">☾</button>';
    echo '    </div>';
    echo '  </header>';
    echo '  <main class="content">';

    $flash = pop_flash();
    if ($flash !== null) {
        $t = in_array($flash['type'], ['ok', 'error', 'danger', 'warning', 'info'], true) ? $flash['type'] : 'info';
        echo '<div class="notice notice-' . $t . '">' . e((string) $flash['message']) . '</div>';
    }
}

function sa_render_shell_end(): void
{
    echo '  </main>';
    echo '</div>';
    echo '</div>';
    echo '</body></html>';
}
