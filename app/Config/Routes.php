<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->get('/', 'Home::index');

// Public Documentation & Tutorials
$routes->get('/docs', 'DocsController::index');
$routes->get('/docs/category/(:segment)', 'DocsController::category/$1');
$routes->get('/docs/(:segment)', 'DocsController::show/$1');

$routes->get('/login', 'AuthController::loginForm');
$routes->post('/login', 'AuthController::login');
$routes->post('/logout', 'AuthController::logout');
$routes->get('/auth/google', 'AuthController::googleRedirect');
$routes->get('/auth/google/callback', 'AuthController::googleCallback');
$routes->get('/auth/google/complete', 'AuthController::googleComplete');
$routes->get('/auth/handoff', 'AuthController::handoff');
$routes->get('/impersonate/enter', 'ImpersonateController::enter');
$routes->post('/webhooks/wa', 'WebhookController::whatsapp');

$routes->group('', ['filter' => 'auth'], static function (RouteCollection $routes): void {
    $routes->post('/impersonate/exit', 'ImpersonateController::exit');
    $routes->get('/account/password', 'AccountController::passwordForm');
    $routes->post('/account/password', 'AccountController::updatePassword');

    $routes->group('admin', ['filter' => 'role:super_admin'], static function (RouteCollection $routes): void {
        $routes->get('dashboard', 'Admin\DashboardController::index');
        $routes->get('tenants', 'Admin\TenantController::index');
        $routes->get('tenants/new', 'Admin\TenantController::new');
        $routes->post('tenants', 'Admin\TenantController::create');
        $routes->get('tenants/(:segment)', 'Admin\TenantController::show/$1');
        $routes->get('tenants/(:segment)/edit', 'Admin\TenantController::edit/$1');
        $routes->post('tenants/(:segment)', 'Admin\TenantController::update/$1');
        $routes->post('tenants/(:segment)/status', 'Admin\TenantController::updateStatus/$1');
        $routes->post('tenants/(:segment)/reset-owner-password', 'Admin\TenantController::resetOwnerPassword/$1');
        $routes->post('tenants/(:segment)/impersonate', 'Admin\TenantController::impersonate/$1');
        $routes->get('activity-logs', 'Admin\ActivityLogController::index');

        // Article & Documentation CMS (Super Admin)
        $routes->get('article', static fn () => redirect()->to('/admin/articles'));
        $routes->get('articles', 'Admin\ArticleController::index');
        $routes->get('articles/new', 'Admin\ArticleController::new');
        $routes->post('articles', 'Admin\ArticleController::create');
        $routes->post('articles/upload-image', 'Admin\ArticleController::uploadImage');
        $routes->post('articles/preview', 'Admin\ArticleController::preview');
        $routes->get('articles/(:segment)/edit', 'Admin\ArticleController::edit/$1');
        $routes->post('articles/(:segment)', 'Admin\ArticleController::update/$1');
        $routes->post('articles/(:segment)/status', 'Admin\ArticleController::updateStatus/$1');

        $routes->get('article-categories', 'Admin\ArticleController::categories');
        $routes->post('article-categories', 'Admin\ArticleController::createCategory');
        $routes->post('article-categories/(:segment)', 'Admin\ArticleController::updateCategory/$1');
        $routes->post('article-categories/(:segment)/toggle', 'Admin\ArticleController::toggleCategory/$1');
    });

    $routes->get('/dashboard', 'DashboardController::index', ['filter' => 'role:owner,warehouse_admin']);

    // Owner Master Data Routes
    $routes->group('', ['filter' => 'role:owner'], static function (RouteCollection $routes): void {
        $routes->get('warehouses', 'WarehouseController::index');
        $routes->get('warehouses/new', 'WarehouseController::new');
        $routes->post('warehouses', 'WarehouseController::create');
        $routes->get('warehouses/(:segment)', 'WarehouseController::show/$1');
        $routes->get('warehouses/(:segment)/edit', 'WarehouseController::edit/$1');
        $routes->post('warehouses/(:segment)', 'WarehouseController::update/$1');
        $routes->post('warehouses/(:segment)/archive', 'WarehouseController::archive/$1');
        $routes->post('warehouses/(:segment)/restore', 'WarehouseController::restore/$1');

        $routes->get('categories', 'CategoryController::index');
        $routes->post('categories', 'CategoryController::create');
        $routes->get('categories/(:segment)/edit', 'CategoryController::edit/$1');
        $routes->post('categories/(:segment)', 'CategoryController::update/$1');
        $routes->post('categories/(:segment)/archive', 'CategoryController::archive/$1');
        $routes->post('categories/(:segment)/restore', 'CategoryController::restore/$1');

        $routes->get('units', 'UnitController::index');
        $routes->post('units', 'UnitController::create');
        $routes->get('units/(:segment)/edit', 'UnitController::edit/$1');
        $routes->post('units/(:segment)', 'UnitController::update/$1');
        $routes->post('units/(:segment)/archive', 'UnitController::archive/$1');
        $routes->post('units/(:segment)/restore', 'UnitController::restore/$1');

        $routes->get('products', 'ProductController::index');
        $routes->get('products/new', 'ProductController::new');
        $routes->post('products', 'ProductController::create');
        $routes->get('products/(:segment)', 'ProductController::show/$1');
        $routes->get('products/(:segment)/edit', 'ProductController::edit/$1');
        $routes->post('products/(:segment)', 'ProductController::update/$1');
        $routes->post('products/(:segment)/archive', 'ProductController::archive/$1');
        $routes->post('products/(:segment)/restore', 'ProductController::restore/$1');

        $routes->get('users', 'UserController::index');
        $routes->get('users/new', 'UserController::new');
        $routes->post('users', 'UserController::create');
        $routes->get('users/(:segment)', 'UserController::show/$1');
        $routes->get('users/(:segment)/edit', 'UserController::edit/$1');
        $routes->post('users/(:segment)', 'UserController::update/$1');
        $routes->post('users/(:segment)/status', 'UserController::updateStatus/$1');
        $routes->post('users/(:segment)/reset-password', 'UserController::resetPassword/$1');

        $routes->post('inventory/min-stock', 'InventoryController::updateMinStock');

        // Inbox Persetujuan agen (rapat pagi)
        $routes->get('agent', 'AgentInboxController::index');
        $routes->get('agent/inbox', 'AgentInboxController::index');
        $routes->post('agent/run', 'AgentInboxController::run');
        $routes->get('agent/activity', 'AgentInboxController::activity');
        $routes->get('agent/settings', 'AgentInboxController::settings');
        $routes->post('agent/settings/gemini', 'AgentInboxController::geminiKey');
        $routes->post('agent/settings/whatsapp-link', 'AgentInboxController::whatsappLink');
        $routes->post('agent/settings', 'AgentInboxController::saveSettings');
        $routes->post('agent/proposals/(:segment)/approve', 'AgentInboxController::approve/$1');
        $routes->post('agent/proposals/(:segment)/reject', 'AgentInboxController::reject/$1');
        $routes->post('agent/proposals/(:segment)/dismiss', 'AgentInboxController::dismiss/$1');
        $routes->post('purchase-orders/(:segment)/cancel', 'PurchaseOrderController::cancel/$1');
        $routes->post('purchase-orders/(:segment)/supplier', 'PurchaseOrderController::setSupplier/$1');
        $routes->post('purchase-orders/(:segment)/whatsapp', 'PurchaseOrderController::sendWhatsApp/$1');

        // Kelola supplier
        $routes->get('suppliers', 'SupplierController::index');
        $routes->post('suppliers', 'SupplierController::create');
        $routes->get('suppliers/(:segment)', 'SupplierController::show/$1');
        $routes->get('suppliers/(:segment)/edit', 'SupplierController::edit/$1');
        $routes->post('suppliers/(:segment)', 'SupplierController::update/$1');
        $routes->post('suppliers/(:segment)/archive', 'SupplierController::archive/$1');
        $routes->post('suppliers/(:segment)/restore', 'SupplierController::restore/$1');
        $routes->post('suppliers/(:segment)/whatsapp', 'SupplierController::sendWhatsApp/$1');

        // WhatsApp agen (perangkat tertaut lewat QR)
        $routes->get('agent/whatsapp/status', 'WhatsAppController::status');
        $routes->post('agent/whatsapp/connect', 'WhatsAppController::connect');
        $routes->post('agent/whatsapp/logout', 'WhatsAppController::logout');
    });

    // Stock, Inventory, Reports & Transaction Routes (Owner + permitted Warehouse Admin)
    $routes->group('', ['filter' => 'role:owner,warehouse_admin'], static function (RouteCollection $routes): void {
        $routes->get('inventory', 'InventoryController::index', ['filter' => 'permission:stock.view']);
        $routes->get('inventory/warehouse/(:segment)', 'InventoryController::warehouse/$1', ['filter' => 'permission:stock.view']);

        $routes->get('reports/stock', 'ReportController::stock', ['filter' => 'permission:report.view']);
        $routes->get('reports/stock-card', 'ReportController::stockCard', ['filter' => 'permission:report.view']);
        $routes->get('reports/movements', 'ReportController::movements', ['filter' => 'permission:report.view']);
        $routes->get('reports/low-stock', 'ReportController::lowStock', ['filter' => 'permission:report.view']);

        $routes->get('transactions', 'TransactionController::index', ['filter' => 'permission:transaction.view']);
        $routes->get('transactions/(:segment)', 'TransactionController::show/$1', ['filter' => 'permission:transaction.view']);

        $routes->get('transactions/in/new', 'TransactionController::newIn', ['filter' => 'permission:stock.in']);
        $routes->post('transactions/in/new', 'TransactionController::postIn', ['filter' => 'permission:stock.in']);

        $routes->get('transactions/out/new', 'TransactionController::newOut', ['filter' => 'permission:stock.out']);
        $routes->post('transactions/out/new', 'TransactionController::postOut', ['filter' => 'permission:stock.out']);

        $routes->get('transactions/adjustment/new', 'TransactionController::newAdjustment', ['filter' => 'permission:stock.adjust']);
        $routes->post('transactions/adjustment/new', 'TransactionController::postAdjustment', ['filter' => 'permission:stock.adjust']);

        $routes->post('transactions/(:segment)/reverse', 'TransactionController::reverse/$1', ['filter' => 'role:owner']);

        $routes->get('purchase-orders', 'PurchaseOrderController::index', ['filter' => 'permission:stock.in']);
        $routes->get('purchase-orders/(:segment)', 'PurchaseOrderController::show/$1', ['filter' => 'permission:stock.in']);
        $routes->post('purchase-orders/(:segment)/receive', 'PurchaseOrderController::receive/$1', ['filter' => 'permission:stock.in']);

        $routes->get('api/warehouse-products', 'TransactionController::warehouseProducts', ['filter' => 'permission:stock.in,stock.out,stock.adjust,stock.view']);
        $routes->get('api/ai/sessions', 'AiAgentController::sessions');
        $routes->post('api/ai/sessions', 'AiAgentController::createSession');
        $routes->get('api/ai/sessions/(:segment)', 'AiAgentController::showSession/$1');
        $routes->delete('api/ai/sessions/(:segment)', 'AiAgentController::deleteSession/$1');
        $routes->post('api/ai/chat', 'AiAgentController::chat');
        $routes->post('api/ai/confirm', 'AiAgentController::confirm');
        $routes->get('api/ai/office-state', 'AiAgentController::officeState');
        $routes->get('api/ai/plans/(:segment)', 'AiAgentController::showPlan/$1');
        $routes->post('api/ai/plans/(:segment)/approve', 'AiAgentController::approvePlan/$1');
        $routes->post('api/ai/plans/(:segment)/step', 'AiAgentController::runPlanStep/$1');
        $routes->post('api/ai/plans/(:segment)/cancel', 'AiAgentController::cancelPlan/$1');
    });
});
