<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= esc($title ?? lang('App.appName')) ?> — <?= esc(\App\Libraries\TenantContext::name()) ?></title>
    <script>
    (function () {
        try {
            if (localStorage.getItem('stoq_theme') === 'dark') {
                document.documentElement.setAttribute('data-theme', 'dark');
            }
        } catch (e) {}
    })();
    </script>
    <?= $this->include('partials/_pwa_head') ?>
    <link rel="stylesheet" href="/assets/css/stoq.css?v=<?= @filemtime(FCPATH . 'assets/css/stoq.css') ?: '1' ?>">
</head>
<body class="has-bottom-nav">
<?php
$role       = (string) session()->get('auth_role');
$userName   = (string) session()->get('auth_user_name');
$isPlatform = \App\Libraries\TenantContext::isPlatform();
$path       = trim(service('uri')->getPath(), '/');

$showAssistant = ! $isPlatform && ! str_starts_with($path, 'agent')
    && in_array($role, [\App\Enums\UserRole::OWNER, \App\Enums\UserRole::WAREHOUSE_ADMIN], true);
$showAiChat = $showAssistant && \App\Libraries\GeminiAgentService::isAvailableForTenant((int) \App\Libraries\TenantContext::id());

$isSuperAdmin = $isPlatform && $role === \App\Enums\UserRole::SUPER_ADMIN;
$homeUrl      = $isSuperAdmin ? '/admin/dashboard' : '/dashboard';
$isHomeActive = $isSuperAdmin ? ($path === 'admin/dashboard') : ($path === 'dashboard');

$navItems = [];
if ($isSuperAdmin) {
    $navItems[] = [
        'url'        => '/admin/tenants',
        'label'      => lang('App.tenants'),
        'shortLabel' => 'Owner',
        'active'     => str_starts_with($path, 'admin/tenants'),
        'icon'       => '<path stroke-linecap="round" stroke-linejoin="round" d="M3.75 21h16.5M4.5 3h15M5.25 3v18m13.5-18v18M9 6.75h1.5m-1.5 3h1.5m-1.5 3h1.5m3-6H15m-1.5 3H15m-1.5 3H15M9 21v-3.375c0-.621.504-1.125 1.125-1.125h3.75c.621 0 1.125.504 1.125 1.125V21" />',
    ];
    $navItems[] = [
        'url'        => '/admin/articles',
        'label'      => 'Artikel & Docs',
        'shortLabel' => 'Artikel',
        'active'     => str_starts_with($path, 'admin/articles') || str_starts_with($path, 'admin/article-categories'),
        'icon'       => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 6.042A8.967 8.967 0 006 3.75c-1.052 0-2.062.18-3 .512v14.25A8.987 8.987 0 016 18c2.305 0 4.408.867 6 2.292m0-14.25a8.966 8.966 0 016-2.292c1.052 0 2.062.18 3 .512v14.25A8.987 8.987 0 0018 18a8.967 8.967 0 00-6 2.292m0-14.25v14.25" />',
    ];
    $navItems[] = [
        'url'        => '/admin/activity-logs',
        'label'      => 'Activity Log',
        'shortLabel' => 'Log',
        'active'     => str_starts_with($path, 'admin/activity-logs'),
        'icon'       => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z" />',
    ];
} else {
    $permSvc = new \App\Libraries\PermissionService();
    $uid     = (int) session()->get('auth_user_id');
    $tid     = (int) \App\Libraries\TenantContext::id();

    if ($role === \App\Enums\UserRole::OWNER) {
        $navItems[] = [
            'url'        => '/agent/inbox',
            'label'      => 'Agen AI',
            'shortLabel' => 'Agen',
            'active'     => str_starts_with($path, 'agent'),
            'badge'      => (new \App\Libraries\AgentProposalService())->countPending($tid),
            'icon'       => '<path stroke-linecap="round" stroke-linejoin="round" d="M2.25 13.5h3.86a2.25 2.25 0 012.012 1.244l.256.512a2.25 2.25 0 002.013 1.244h3.218a2.25 2.25 0 002.013-1.244l.256-.512a2.25 2.25 0 012.013-1.244h3.859m-19.5.338V18a2.25 2.25 0 002.25 2.25h15A2.25 2.25 0 0021.75 18v-4.162c0-.224-.034-.447-.1-.661L19.24 5.338a2.25 2.25 0 00-2.15-1.588H6.911a2.25 2.25 0 00-2.15 1.588L2.35 13.177a2.25 2.25 0 00-.1.661z" />',
        ];
    }
    if ($permSvc->hasPermission($uid, \App\Enums\PermissionKey::STOCK_IN)) {
        $navItems[] = [
            'url'        => '/purchase-orders',
            'label'      => 'Pesanan',
            'shortLabel' => 'Pesanan',
            'active'     => str_starts_with($path, 'purchase-orders'),
            'badge'      => (new \App\Libraries\PurchaseOrderService($permSvc))->countOpen($uid, $tid),
            'icon'       => '<path stroke-linecap="round" stroke-linejoin="round" d="M8.25 18.75a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m3 0h6m-9 0H3.375a1.125 1.125 0 01-1.125-1.125V14.25m17.25 4.5a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m3 0h1.125c.621 0 1.129-.504 1.09-1.124a17.902 17.902 0 00-3.213-9.193 2.056 2.056 0 00-1.58-.86H14.25M16.5 18.75h-2.25m0-11.177v-.958c0-.568-.422-1.048-.987-1.106a48.554 48.554 0 00-10.026 0 1.106 1.106 0 00-.987 1.106v7.635m12-6.677v6.677m0 4.5v-4.5m0 0h-12" />',
        ];
    }

    if ($role === \App\Enums\UserRole::OWNER) {
        $navItems[] = [
            'url'        => '/suppliers',
            'label'      => 'Supplier',
            'shortLabel' => 'Supplier',
            'active'     => str_starts_with($path, 'suppliers'),
            'badge'      => (new \App\Libraries\SupplierMessageService())->unreadCount($tid),
            'icon'       => '<path stroke-linecap="round" stroke-linejoin="round" d="M8.625 12a.375.375 0 11-.75 0 .375.375 0 01.75 0zm4.125 0a.375.375 0 11-.75 0 .375.375 0 01.75 0zm4.125 0a.375.375 0 11-.75 0 .375.375 0 01.75 0zM2.25 12.76c0 1.6 1.123 2.994 2.707 3.227 1.087.16 2.185.283 3.293.369V21l4.184-4.183a1.14 1.14 0 01.778-.332 48.294 48.294 0 005.83-.498c1.585-.233 2.708-1.626 2.708-3.228V6.741c0-1.602-1.123-2.995-2.707-3.228A48.394 48.394 0 0012 3c-2.392 0-4.744.175-7.043.513C3.373 3.746 2.25 5.14 2.25 6.741v6.018z" />',
        ];
    }

    if ($permSvc->hasPermission($uid, \App\Enums\PermissionKey::STOCK_VIEW)) {
        $navItems[] = [
            'url'        => '/inventory',
            'label'      => 'Inventori',
            'shortLabel' => 'Inventori',
            'active'     => str_starts_with($path, 'inventory'),
            'icon'       => '<path stroke-linecap="round" stroke-linejoin="round" d="M20.25 7.5l-.625 10.632a2.25 2.25 0 01-2.247 2.118H6.622a2.25 2.25 0 01-2.247-2.118L3.75 7.5M10 11.25h4M3.375 7.5h17.25c.621 0 1.125-.504 1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125H3.375c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125z" />',
        ];
    }
    if ($permSvc->hasPermission($uid, \App\Enums\PermissionKey::TRANSACTION_VIEW)) {
        $navItems[] = [
            'url'        => '/transactions',
            'label'      => 'Transaksi',
            'shortLabel' => 'Transaksi',
            'active'     => $path === 'transactions' || (bool) preg_match('#^transactions/\d+$#', $path),
            'icon'       => '<path stroke-linecap="round" stroke-linejoin="round" d="M8.25 6.75h12M8.25 12h12m-12 5.25h12M3.75 6.75h.007v.008H3.75V6.75zm.375 0a.375.375 0 11-.75 0 .375.375 0 01.75 0zM3.75 12h.007v.008H3.75V12zm.375 0a.375.375 0 11-.75 0 .375.375 0 01.75 0zm-.375 5.25h.007v.008H3.75v-.008zm.375 0a.375.375 0 11-.75 0 .375.375 0 01.75 0z" />',
        ];
    }
    if ($permSvc->hasPermission($uid, \App\Enums\PermissionKey::REPORT_VIEW)) {
        $navItems[] = [
            'url'        => '/reports/stock',
            'label'      => 'Laporan',
            'shortLabel' => 'Laporan',
            'active'     => str_starts_with($path, 'reports'),
            'icon'       => '<path stroke-linecap="round" stroke-linejoin="round" d="M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 013 19.875v-6.75zM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V8.625zM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V4.125z" />',
        ];
    }
    if ($role === \App\Enums\UserRole::OWNER) {
        $navItems[] = [
            'url'        => '/warehouses',
            'label'      => 'Gudang',
            'shortLabel' => 'Gudang',
            'active'     => str_starts_with($path, 'warehouses'),
            'icon'       => '<path stroke-linecap="round" stroke-linejoin="round" d="M2.25 21h19.5m-18-18v18m10.5-18v18m6-13.5V21M6.75 6.75h.75m-.75 3h.75m-.75 3h.75m3-6h.75m-.75 3h.75m-.75 3h.75M6.75 21v-3.375c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21" />',
        ];
        $navItems[] = [
            'url'        => '/products',
            'label'      => 'Produk',
            'shortLabel' => 'Produk',
            'active'     => str_starts_with($path, 'products'),
            'icon'       => '<path stroke-linecap="round" stroke-linejoin="round" d="M9.568 3H5.25A2.25 2.25 0 003 5.25v4.318c0 .597.237 1.17.659 1.591l9.581 9.581c.699.699 1.78.872 2.607.33a18.095 18.095 0 005.223-5.223c.542-.827.369-1.908-.33-2.607L11.16 3.66A2.25 2.25 0 009.568 3z" /><path stroke-linecap="round" stroke-linejoin="round" d="M6 6h.008v.008H6V6z" />',
        ];
        $navItems[] = [
            'url'        => '/categories',
            'label'      => 'Kategori',
            'shortLabel' => 'Kategori',
            'active'     => str_starts_with($path, 'categories'),
            'icon'       => '<path stroke-linecap="round" stroke-linejoin="round" d="M2.25 12.75V12A2.25 2.25 0 014.5 9.75h15A2.25 2.25 0 0121.75 12v.75m-8.69-6.44l-2.12-2.12a1.5 1.5 0 00-1.061-.44H4.5A2.25 2.25 0 002.25 6v12a2.25 2.25 0 002.25 2.25h15A2.25 2.25 0 0021.75 18V9a2.25 2.25 0 00-2.25-2.25h-5.379a1.5 1.5 0 01-1.06-.44z" />',
        ];
        $navItems[] = [
            'url'        => '/units',
            'label'      => 'Satuan',
            'shortLabel' => 'Satuan',
            'active'     => str_starts_with($path, 'units'),
            'icon'       => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 3v17.25m0 0c-1.472 0-2.882.265-4.185.75M12 20.25c1.472 0 2.882.265 4.185.75M18.75 4.97A48.416 48.416 0 0012 4.5c-2.291 0-4.545.16-6.75.47m13.5 0c1.01.143 2.01.317 3 .52m-3-.52l2.62 10.726c.122.499-.106 1.028-.589 1.202a5.988 5.988 0 01-2.031.352 5.988 5.988 0 01-2.031-.352c-.483-.174-.711-.703-.59-1.202L18.75 4.971zm-16.5.52c.99-.203 1.99-.377 3-.52m0 0l2.62 10.726c.122.499-.106 1.028-.589 1.202a5.989 5.989 0 01-2.031.352 5.989 5.989 0 01-2.031-.352c-.483-.174-.711-.703-.59-1.202L5.25 4.971z" />',
        ];
        $navItems[] = [
            'url'        => '/users',
            'label'      => 'Admin Gudang',
            'shortLabel' => 'Tim',
            'active'     => str_starts_with($path, 'users'),
            'icon'       => '<path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 002.625.372 9.337 9.337 0 004.121-.952 4.125 4.125 0 00-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 018.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0111.964-3.07M12 6.375a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zm8.25 2.25a2.625 2.625 0 11-5.25 0 2.625 2.625 0 015.25 0z" />',
        ];
    }
}

$navItems[] = [
    'url'        => '/account/password',
    'label'      => lang('App.changePassword'),
    'shortLabel' => 'Password',
    'active'     => $path === 'account/password',
    'modal'      => 'modalChangePassword',
    'icon'       => '<path stroke-linecap="round" stroke-linejoin="round" d="M15.75 5.25a3 3 0 013 3m3 0a6 6 0 01-7.029 5.912c-.563-.097-1.159.026-1.563.43L10.5 17.25H8.25v2.25H6v2.25H2.25v-2.818c0-.597.237-1.17.659-1.591l6.499-6.499c.404-.404.527-1 .43-1.563A6 6 0 1121.75 8.25z" />',
];
?>
<div class="app-shell">
    <div class="app-sidebar-backdrop" id="appSidebarBackdrop" aria-hidden="true"></div>

    <aside class="app-sidebar" id="appSidebar" aria-label="Menu samping">
        <div class="app-sidebar-header">
            <a href="<?= esc($homeUrl) ?>" class="stoq-brand">
                <img src="/assets/icons/logo-agenstok.svg" alt="Agenstok" width="28" height="28" style="background:#ffffff;padding:3px;border-radius:8px;">
                Agenstok
                <span class="stoq-brand-chip"><?= $isPlatform ? 'Platform' : 'Owner' ?></span>
            </a>
            <button type="button" class="app-sidebar-close" id="appSidebarClose" aria-label="Tutup menu samping">&times;</button>
        </div>

        <?php
        $trimmedName = trim($userName);
        $initial     = $trimmedName !== '' ? mb_strtoupper(mb_substr($trimmedName, 0, 1)) : 'U';
        ?>
        <div class="app-sidebar-user" title="<?= esc($userName . ' — ' . \App\Libraries\TenantContext::name()) ?>">
            <span class="app-user-avatar" aria-hidden="true"><?= esc($initial) ?></span>
            <div class="app-sidebar-user-info">
                <div class="app-sidebar-user-name"><?= esc($userName) ?></div>
                <div class="app-sidebar-user-meta"><?= esc(\App\Libraries\TenantContext::name()) ?></div>
            </div>
        </div>

        <nav class="app-nav" aria-label="Navigasi utama">
            <a href="<?= esc($homeUrl) ?>" class="app-nav-link <?= $isHomeActive ? 'is-active' : '' ?>">
                <svg class="app-nav-icon" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 12l8.954-8.955c.44-.439 1.152-.439 1.591 0L21.75 12M4.5 9.75v10.125c0 .621.504 1.125 1.125 1.125H9.75v-4.875c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21h4.125c.621 0 1.125-.504 1.125-1.125V9.75M8.25 21h8.25" />
                </svg>
                <span><?= esc(lang('App.dashboard')) ?></span>
            </a>
            <?php foreach ($navItems as $item): ?>
                <a href="<?= esc($item['url']) ?>"
                   class="app-nav-link <?= $item['active'] ? 'is-active' : '' ?>"
                   <?= ! empty($item['modal']) ? 'data-modal-open="' . esc($item['modal']) . '"' : '' ?>
                   <?= ! empty($item['txType']) ? 'data-tx-modal="' . esc($item['txType']) . '"' : '' ?>>
                    <svg class="app-nav-icon" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true">
                        <?= $item['icon'] ?>
                    </svg>
                    <span><?= esc($item['label']) ?></span>
                    <?php if (! empty($item['badge'])): ?>
                        <span class="app-nav-badge" aria-label="<?= esc((string) $item['badge']) ?> menunggu"><?= esc((string) $item['badge']) ?></span>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>
        </nav>

        <div class="app-sidebar-footer">
            <?php if ($showAssistant): ?>
            <button type="button" class="app-instal-pwa-btn app-ai-trigger-btn" id="stoqAiOpenBtn" <?= $showAiChat ? '' : 'data-modal-open="geminiSetup"' ?> aria-label="Buka Asisten AI Agenstok" title="Tanya Asisten AI (Cek Data)">
                <svg class="app-instal-pwa-icon" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9.813 15.904L9 18.75l-.813-2.846a4.5 4.5 0 00-3.09-3.09L2.25 12l2.846-.813a4.5 4.5 0 003.09-3.09L9 5.25l.813 2.846a4.5 4.5 0 003.09 3.09L15.75 12l-2.846.813a4.5 4.5 0 00-3.09 3.09zM18.259 8.715L18 9.75l-.259-1.035a3.375 3.375 0 00-2.455-2.456L14.25 6l1.036-.259a3.375 3.375 0 002.455-2.456L18 2.25l.259 1.035a3.375 3.375 0 002.456 2.456L21.75 6l-1.035.259a3.375 3.375 0 00-2.456 2.456z" />
                </svg>
                <span class="app-instal-pwa-label">Asisten AI</span>
                <span class="stoq-ai-badge">Beta</span>
            </button>
            <?php endif; ?>

            <?php if (in_array((string) session()->get('auth_role'), [\App\Enums\UserRole::OWNER, \App\Enums\UserRole::SUPER_ADMIN], true)): ?>
            <button type="button" class="app-instal-pwa-btn" id="appInstalPwa" aria-label="Pasang Agenstok sebagai aplikasi di perangkat ini" title="Pasang Agenstok sebagai aplikasi">
                <svg class="app-instal-pwa-icon" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 1.5H8.25A2.25 2.25 0 006 3.75v16.5A2.25 2.25 0 008.25 22.5h9.75A2.25 2.25 0 0020.25 20.25V3.75A2.25 2.25 0 0018 1.5H7.75M15.75 8.25h.008v.008h-.008V8.25zm0 5.25h.008v.008h-.008V13.5zm0 5.25h.008v.008h-.008v-5.25z" />
                </svg>
                <span class="app-instal-pwa-label">Pasang di Perangkat</span>
                <svg class="app-instal-pwa-arrow" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v12m0 0l-4.5-4.5m4.5 4.5l4.5-4.5M4.5 19.5h15" />
                </svg>
            </button>
            <?php endif; ?>

            <form method="post" action="/logout" style="margin:0;">
                <?= csrf_field() ?>
                <button type="submit" class="app-nav-link app-logout-btn">
                    <svg class="app-nav-icon" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 9V5.25A2.25 2.25 0 0013.5 3h-6a2.25 2.25 0 00-2.25 2.25v13.5A2.25 2.25 0 007.5 21h6a2.25 2.25 0 002.25-2.25V15m3 0l3-3m0 0l-3-3m3 3H9" />
                    </svg>
                    <span><?= esc(lang('App.logout')) ?></span>
                </button>
            </form>
        </div>
    </aside>

    <div class="app-main">
        <?php if (session()->get('impersonator_id') !== null): ?>
            <div class="impersonate-bar" role="status">
                <span>Impersonate: <strong><?= esc($userName) ?></strong></span>
                <form method="post" action="/impersonate/exit" style="margin:0;">
                    <?= csrf_field() ?>
                    <button type="submit" class="impersonate-exit-btn">Keluar Impersonate</button>
                </form>
            </div>
        <?php endif; ?>

        <div class="stoq-mobile-bar no-print">
            <button type="button" class="app-sidebar-toggle stoq-mobile-menu-btn" id="appSidebarToggle" aria-label="Buka menu samping" aria-controls="appSidebar" aria-expanded="false">
                <svg width="20" height="20" fill="none" viewBox="0 0 24 24" stroke-width="2.2" stroke="currentColor" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5" />
                </svg>
            </button>
            <button type="button" class="stoq-theme-toggle-btn" id="stoqThemeToggle" aria-label="Ganti mode gelap/terang" aria-pressed="false" title="Mode Gelap / Terang">
                <svg class="stoq-icon-moon" width="20" height="20" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M21.752 15.002A9.718 9.718 0 0118 15.75c-5.385 0-9.75-4.365-9.75-9.75 0-1.33.266-2.597.748-3.752A9.753 9.753 0 003 11.25C3 16.635 7.365 21 12.75 21a9.753 9.753 0 009.002-5.998z" />
                </svg>
                <svg class="stoq-icon-sun" width="20" height="20" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v2.25m6.364.386l-1.591 1.591M21 12h-2.25m-.386 6.364l-1.591-1.591M12 18.75V21m-4.773-4.227l-1.591 1.591M5.25 12H3m4.227-4.773L5.636 5.636M15.75 12a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0z" />
                </svg>
            </button>
        </div>

        <main class="app-content">
            <?= $this->renderSection('content') ?>
        </main>
    </div>
</div>

<!-- Ergonomic Mobile Bottom Nav (1 Fixed Pin + Magnetic Scroll Snap Track) -->
<nav class="stoq-bottom-nav" aria-label="Navigasi cepat mobile">
    <div class="stoq-bottom-nav-container">
        <a href="<?= esc($homeUrl) ?>" class="stoq-bottom-nav-fixed <?= $isHomeActive ? 'is-active' : '' ?>">
            <svg class="stoq-bottom-nav-icon" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 12l8.954-8.955c.44-.439 1.152-.439 1.591 0L21.75 12M4.5 9.75v10.125c0 .621.504 1.125 1.125 1.125H9.75v-4.875c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21h4.125c.621 0 1.125-.504 1.125-1.125V9.75M8.25 21h8.25" />
            </svg>
            <span class="stoq-bottom-nav-label">Beranda</span>
        </a>

        <div class="stoq-bottom-nav-track" id="stoqBottomNavTrack">
            <?php foreach ($navItems as $item): ?>
                <a href="<?= esc($item['url']) ?>"
                   class="stoq-bottom-nav-slot <?= $item['active'] ? 'is-active' : '' ?>"
                   <?= ! empty($item['modal']) ? 'data-modal-open="' . esc($item['modal']) . '"' : '' ?>
                   <?= ! empty($item['txType']) ? 'data-tx-modal="' . esc($item['txType']) . '"' : '' ?>>
                    <svg class="stoq-bottom-nav-icon" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true">
                        <?= $item['icon'] ?>
                    </svg>
                    <span class="stoq-bottom-nav-label"><?= esc($item['shortLabel']) ?></span>
                    <?php if (! empty($item['badge'])): ?><span class="stoq-bottom-nav-badge" aria-hidden="true"><?= esc((string) $item['badge']) ?></span><?php endif; ?>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
</nav>

<!-- Global Modal: Ubah Password -->
<div class="stoq-modal-backdrop" id="modalChangePassword" role="dialog" aria-modal="true" aria-labelledby="modalChangePasswordTitle">
    <div class="stoq-modal">
        <div class="stoq-modal-handle"></div>
        <div class="stoq-modal-header">
            <h2 class="stoq-modal-title" id="modalChangePasswordTitle"><?= esc(lang('Auth.changePasswordTitle')) ?></h2>
            <button type="button" class="stoq-modal-close" data-modal-close aria-label="Tutup">&times;</button>
        </div>
        <form method="post" action="/account/password">
            <?= csrf_field() ?>
            <div class="stoq-modal-body">
                <p style="margin:0 0 var(--space-md);color:var(--color-ink-muted);font-size:14px;">
                    <?= esc(lang('Auth.changePasswordSubtitle')) ?>
                </p>
                <div class="form-group">
                    <label class="form-label" for="modal_current_password"><?= esc(lang('Auth.currentPasswordLabel')) ?></label>
                    <input class="form-input" type="password" id="modal_current_password" name="current_password" autocomplete="current-password" required>
                </div>
                <div class="form-group">
                    <label class="form-label" for="modal_new_password"><?= esc(lang('Auth.newPasswordLabel')) ?></label>
                    <input class="form-input" type="password" id="modal_new_password" name="new_password" autocomplete="new-password" minlength="8" required>
                </div>
                <div class="form-group">
                    <label class="form-label" for="modal_confirm_password"><?= esc(lang('Auth.confirmPasswordLabel')) ?></label>
                    <input class="form-input" type="password" id="modal_confirm_password" name="confirm_password" autocomplete="new-password" minlength="8" required>
                </div>
            </div>
            <div class="stoq-modal-footer">
                <button type="button" class="btn btn-outline" data-modal-close>Batal</button>
                <button type="submit" class="btn btn-primary"><?= esc(lang('App.save')) ?></button>
            </div>
        </form>
    </div>
</div>

<!-- Global Modal: Konfirmasi Aksi -->
<!-- Global Top-Center Toast Container -->
<div class="stoq-toast-container"
     id="stoqToastContainer"
     aria-live="polite"
     aria-atomic="true"
     data-error="<?= esc((string) (session()->getFlashdata('error') ?? '')) ?>"
     data-warning="<?= esc((string) (session()->getFlashdata('warning') ?? '')) ?>"
     data-success="<?= esc((string) (session()->getFlashdata('success') ?? '')) ?>"></div>

<!-- Global Right-Side Detail Drawer -->
<div class="stoq-drawer-backdrop" id="stoqDetailDrawerBackdrop" role="dialog" aria-modal="true" aria-labelledby="stoqDetailDrawerTitle" aria-hidden="true">
    <aside class="stoq-drawer" id="stoqDetailDrawer">
        <div class="stoq-drawer-header">
            <h2 class="stoq-drawer-title" id="stoqDetailDrawerTitle">Detail</h2>
            <button type="button" class="stoq-modal-close" id="stoqDetailDrawerClose" aria-label="Tutup">&times;</button>
        </div>
        <div class="stoq-drawer-body" id="stoqDetailDrawerBody"></div>
    </aside>
</div>

<?php if ($showAiChat): ?>
<!-- AI Assistant Drawer (Read-Only Data Check) -->
<div class="stoq-drawer-backdrop" id="stoqAiDrawerBackdrop" role="dialog" aria-modal="true" aria-labelledby="stoqAiDrawerTitle" aria-hidden="true">
    <aside class="stoq-drawer stoq-ai-drawer" id="stoqAiDrawer">
        <div class="stoq-drawer-header">
            <div>
                <h2 class="stoq-drawer-title" id="stoqAiDrawerTitle">Asisten AI Agenstok</h2>
                <div class="stoq-ai-subtitle">Cek data &amp; olah transaksi/produk (dengan konfirmasi)</div>
            </div>
            <button type="button" class="stoq-modal-close" id="stoqAiDrawerClose" aria-label="Tutup">&times;</button>
        </div>
        <div class="stoq-ai-toolbar">
            <button type="button" class="btn btn-outline btn-sm" id="stoqAiNewSessionBtn">+ Sesi Baru</button>
            <button type="button" class="btn btn-outline btn-sm" id="stoqAiHistoryToggleBtn" aria-expanded="false">Riwayat</button>
        </div>
        <div class="stoq-ai-history-panel" id="stoqAiHistoryPanel" hidden></div>
        <div class="stoq-drawer-body stoq-ai-body" data-ai-tenant="<?= esc(\App\Libraries\TenantContext::subdomain()) ?>">
            <div class="stoq-ai-messages" id="stoqAiMessages">
                <div class="stoq-ai-msg stoq-ai-msg--bot">
                    Halo! Saya Asisten AI Agenstok. Tanyakan apa saja tentang stok barang, stok menipis, kartu stok, atau riwayat transaksi Anda.
                </div>
            </div>
            <div class="stoq-ai-quick">
                <button type="button" class="stoq-ai-chip" data-ai-prompt="Produk apa saja yang stoknya menipis atau habis saat ini?">Stok menipis</button>
                <button type="button" class="stoq-ai-chip" data-ai-prompt="Tampilkan ringkasan kondisi stok dan transaksi terbaru.">Ringkasan hari ini</button>
                <button type="button" class="stoq-ai-chip" data-ai-prompt="Daftar gudang yang bisa saya akses apa saja?">Daftar gudang</button>
            </div>
            <form class="stoq-ai-form" id="stoqAiForm" action="/api/ai/chat" method="post">
                <input type="hidden" name="<?= esc(csrf_token()) ?>" value="<?= esc(csrf_hash()) ?>" id="stoqAiCsrfInput">
                <textarea class="form-input stoq-ai-input" id="stoqAiInput" rows="1" maxlength="4000" placeholder="Ketik perintah..." autocomplete="off" required aria-label="Pesan untuk Asisten AI"></textarea>
                <button type="submit" class="btn btn-primary stoq-ai-send" id="stoqAiSendBtn">Kirim</button>
            </form>
        </div>
    </aside>
</div>
<?php elseif ($showAssistant): ?>
<div class="stoq-modal-backdrop" id="geminiSetup" role="dialog" aria-modal="true" aria-labelledby="geminiSetupTitle">
    <div class="stoq-modal">
        <div class="stoq-modal-header">
            <h2 class="stoq-modal-title" id="geminiSetupTitle"><?= lang('Gemini.inactive') ?></h2>
            <button type="button" class="stoq-modal-close" data-modal-close aria-label="Tutup">&times;</button>
        </div>
        <div class="stoq-modal-body">
            <?= view('agent/_gemini_help') ?>
        </div>
    </div>
</div>
<?php endif; ?>

<div class="stoq-modal-backdrop" id="modalGlobalConfirm" role="dialog" aria-modal="true" aria-labelledby="modalGlobalConfirmTitle">
    <div class="stoq-modal">
        <div class="stoq-modal-handle"></div>
        <div class="stoq-modal-header">
            <h2 class="stoq-modal-title" id="modalGlobalConfirmTitle">Konfirmasi Tindakan</h2>
            <button type="button" class="stoq-modal-close" data-modal-close aria-label="Tutup">&times;</button>
        </div>
        <div class="stoq-modal-body">
            <p id="modalGlobalConfirmMessage" style="margin:0;font-size:15px;color:var(--color-ink-deep);"></p>
        </div>
        <div class="stoq-modal-footer">
            <button type="button" class="btn btn-outline" data-modal-close>Batal</button>
            <button type="button" class="btn btn-danger" id="modalGlobalConfirmBtn">Ya, Lanjutkan</button>
        </div>
    </div>
</div>

<script src="/assets/js/stoq.js?v=<?= @filemtime(FCPATH . 'assets/js/stoq.js') ?: '1' ?>" defer></script>
</body>
</html>
