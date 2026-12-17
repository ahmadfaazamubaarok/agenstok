<?php

namespace App\Database\Seeds;

use App\Enums\PermissionKey;
use App\Enums\TransactionType;
use App\Enums\UserRole;
use App\Libraries\CategoryService;
use App\Libraries\InventoryService;
use App\Libraries\ProductService;
use App\Libraries\StockService;
use App\Libraries\TenantContext;
use App\Libraries\TenantProvisioningService;
use App\Libraries\TenantUserService;
use App\Libraries\UnitService;
use App\Libraries\WarehouseService;
use App\Models\TenantEntityModel;
use CodeIgniter\Database\Seeder;
use RuntimeException;

class DemoSeeder extends Seeder
{
    public function run()
    {
        if (ENVIRONMENT === 'production') {
            throw new RuntimeException('DemoSeeder hanya boleh dijalankan di environment development/testing.');
        }

        $this->call(SuperAdminSeeder::class);

        $superAdmin = $this->db->table('users')
            ->where('tenant_id IS NULL', null, false)
            ->where('role', UserRole::SUPER_ADMIN)
            ->get()
            ->getRowArray();

        $superId = (int) $superAdmin['id'];
        $tenants = new TenantEntityModel();

        if ($tenants->findBySubdomain('budi') === null) {
            $this->seedBudi($superId);
        }

        if ($tenants->findBySubdomain('sarah') === null) {
            $this->seedSarah($superId);
        }

        TenantContext::reset();

        // Riwayat 30 hari, transaksi janggal, pesanan terbuka, dan usulan agen untuk tenant budi.
        $this->call(AgentDemoSeeder::class);
        $this->call(SupplierDemoSeeder::class);
    }

    private function seedBudi(int $superId): void
    {
        $prov = (new TenantProvisioningService())->createTenant([
            'name'           => 'Toko Budi Jaya',
            'subdomain'      => 'budi',
            'plan'           => 'standard',
            'max_warehouses' => '10',
            'max_users'      => '20',
            'max_products'   => '500',
            'owner_name'     => 'Budi Santoso',
            'owner_email'    => 'owner@budi.test',
            'owner_password' => 'DemoPass123!',
        ], $superId);

        $tenantId = (int) $prov['tenant_id'];
        $ownerId  = (int) $prov['owner_id'];

        $this->db->table('users')->where('id', $ownerId)->update(['must_change_password' => 0]);

        TenantContext::setTenant(['id' => $tenantId, 'name' => 'Toko Budi Jaya', 'subdomain' => 'budi'], 'budi.localhost');

        $whSvc = new WarehouseService();
        $wh1   = (int) $whSvc->create(['code' => 'GDG-PST', 'name' => 'Gudang Pusat', 'address' => 'Jl. Industri No. 12, Jakarta'], $ownerId)['id'];
        $wh2   = (int) $whSvc->create(['code' => 'GDG-CBG', 'name' => 'Gudang Cabang Selatan', 'address' => 'Jl. Raya Selatan No. 5'], $ownerId)['id'];

        $catSvc = new CategoryService();
        $cat1   = (int) $catSvc->create(['name' => 'Bahan Baku'], $ownerId)['id'];
        $cat2   = (int) $catSvc->create(['name' => 'Kemasan'], $ownerId)['id'];

        $units  = (new UnitService())->list('active');
        $pcsRow = array_values(array_filter($units, static fn (array $u): bool => $u['name'] === 'pcs'))[0];
        $kgRow  = array_values(array_filter($units, static fn (array $u): bool => $u['name'] === 'kg'))[0];

        $prodSvc = new ProductService();
        $p1 = (int) $prodSvc->create([
            'sku'               => 'KOPI-AR1',
            'barcode'           => '899000100001',
            'name'              => 'Kopi Arabika Gayo',
            'category_id'       => (string) $cat1,
            'unit_id'           => (string) $kgRow['id'],
            'default_min_stock' => '10',
            'purchase_price'    => '85000',
            'selling_price'     => '120000',
        ], $ownerId)['id'];

        $p2 = (int) $prodSvc->create([
            'sku'               => 'GULA-01',
            'barcode'           => '899000100002',
            'name'              => 'Gula Aren Organik',
            'category_id'       => (string) $cat1,
            'unit_id'           => (string) $kgRow['id'],
            'default_min_stock' => '15',
            'purchase_price'    => '28000',
            'selling_price'     => '42000',
        ], $ownerId)['id'];

        $p3 = (int) $prodSvc->create([
            'sku'               => 'BOX-01',
            'name'              => 'Box Kemasan 250gr',
            'category_id'       => (string) $cat2,
            'unit_id'           => (string) $pcsRow['id'],
            'default_min_stock' => '50',
            'purchase_price'    => '2500',
            'selling_price'     => '4000',
        ], $ownerId)['id'];

        $adminRes = (new TenantUserService())->createWarehouseAdmin([
            'name'        => 'Rina Admin Cabang',
            'email'       => 'admin@budi.test',
            'password'    => 'DemoPass123!',
            'warehouses'  => [(string) $wh2],
            'permissions' => [
                PermissionKey::STOCK_VIEW,
                PermissionKey::STOCK_IN,
                PermissionKey::STOCK_OUT,
                PermissionKey::TRANSACTION_VIEW,
                PermissionKey::REPORT_VIEW,
            ],
        ], $ownerId);
        $this->db->table('users')->where('id', (int) $adminRes['id'])->update(['must_change_password' => 0]);

        $stock = new StockService();
        $stock->post($ownerId, TransactionType::IN, $wh1, [
            ['product_id' => $p1, 'quantity' => '50'],
            ['product_id' => $p2, 'quantity' => '12'], // below min 15 -> Menipis
            ['product_id' => $p3, 'quantity' => '200'],
        ], ['reference_no' => 'PO-DEMO-001', 'notes' => 'Stok awal demo']);

        $stock->post($ownerId, TransactionType::OUT, $wh1, [
            ['product_id' => $p1, 'quantity' => '12.5'],
        ], ['reference_no' => 'SJ-DEMO-001']);

        $stock->post($ownerId, TransactionType::IN, $wh2, [
            ['product_id' => $p1, 'quantity' => '20'],
            ['product_id' => $p3, 'quantity' => '30'], // below min 50 -> Menipis
        ], ['reference_no' => 'PO-DEMO-002']);

        (new InventoryService())->updateMinStock($ownerId, $wh1, $p1, '10');
    }

    private function seedSarah(int $superId): void
    {
        $prov = (new TenantProvisioningService())->createTenant([
            'name'           => 'CV Sarah Distribusi',
            'subdomain'      => 'sarah',
            'plan'           => 'trial',
            'max_warehouses' => '2',
            'max_users'      => '5',
            'max_products'   => '100',
            'owner_name'     => 'Sarah Wijaya',
            'owner_email'    => 'owner@sarah.test',
            'owner_password' => 'DemoPass123!',
        ], $superId);

        $tenantId = (int) $prov['tenant_id'];
        $ownerId  = (int) $prov['owner_id'];
        $this->db->table('users')->where('id', $ownerId)->update(['must_change_password' => 0]);

        TenantContext::setTenant(['id' => $tenantId, 'name' => 'CV Sarah Distribusi', 'subdomain' => 'sarah'], 'sarah.localhost');

        $whId   = (int) (new WarehouseService())->create(['code' => 'GDG-SRH', 'name' => 'Gudang Utama Sarah'], $ownerId)['id'];
        $units  = (new UnitService())->list('active');
        $boxRow = array_values(array_filter($units, static fn (array $u): bool => $u['name'] === 'box'))[0];

        $pId = (int) (new ProductService())->create([
            'sku'               => 'AIR-01',
            'name'              => 'Air Mineral Dus',
            'unit_id'           => (string) $boxRow['id'],
            'default_min_stock' => '20',
        ], $ownerId)['id'];

        (new StockService())->post($ownerId, TransactionType::IN, $whId, [
            ['product_id' => $pId, 'quantity' => '100'],
        ], ['reference_no' => 'PO-SRH-001']);
    }
}
