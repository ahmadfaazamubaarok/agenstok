<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Libraries\CategoryService;
use App\Libraries\ProductService;
use App\Libraries\TenantContext;
use App\Libraries\TenantProvisioningService;
use App\Libraries\UnitService;
use App\Libraries\WarehouseService;
use App\Models\ProductModel;
use App\Models\WarehouseModel;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use Config\Services;
use Throwable;

final class TenantCatalogIsolationTest extends CIUnitTestCase
{
    use DatabaseTestTrait;

    protected $migrate     = true;
    protected $migrateOnce = false;
    protected $refresh     = true;
    protected $namespace   = 'App';

    private int $tenantAId;
    private int $ownerAId;
    private int $tenantBId;
    private int $ownerBId;

    protected function setUp(): void
    {
        parent::setUp();
        TenantContext::reset();
        session()->destroy();
        Services::cache()->clean();

        $now = gmdate('Y-m-d H:i:s');
        $this->db->table('users')->insert([
            'tenant_id'            => null,
            'role'                 => UserRole::SUPER_ADMIN,
            'name'                 => 'Super Admin',
            'email'                => 'super@stoq.test',
            'password_hash'        => password_hash('Secret123!', PASSWORD_DEFAULT),
            'must_change_password' => 0,
            'is_active'            => 1,
            'created_at'           => $now,
            'updated_at'           => $now,
        ]);
        $superId = (int) $this->db->insertID();

        $prov = new TenantProvisioningService();
        $resA = $prov->createTenant([
            'name'           => 'Tenant A',
            'subdomain'      => 'tenanta',
            'plan'           => 'trial',
            'max_warehouses' => '1',
            'max_products'   => '1',
            'owner_name'     => 'Owner A',
            'owner_email'    => 'a@tenanta.test',
            'owner_password' => 'Password123!',
        ], $superId);

        $resB = $prov->createTenant([
            'name'           => 'Tenant B',
            'subdomain'      => 'tenantb',
            'plan'           => 'standard',
            'owner_name'     => 'Owner B',
            'owner_email'    => 'b@tenantb.test',
            'owner_password' => 'Password123!',
        ], $superId);

        $this->tenantAId = (int) $resA['tenant_id'];
        $this->ownerAId  = (int) $resA['owner_id'];
        $this->tenantBId = (int) $resB['tenant_id'];
        $this->ownerBId  = (int) $resB['owner_id'];
    }

    protected function tearDown(): void
    {
        TenantContext::reset();
        parent::tearDown();
    }

    private function switchToTenantA(): void
    {
        TenantContext::setTenant(['id' => $this->tenantAId, 'name' => 'Tenant A', 'subdomain' => 'tenanta'], 'tenanta.localhost');
    }

    private function switchToTenantB(): void
    {
        TenantContext::setTenant(['id' => $this->tenantBId, 'name' => 'Tenant B', 'subdomain' => 'tenantb'], 'tenantb.localhost');
    }

    public function testPlanLimitsEnforcedAndCrossTenantIsolation(): void
    {
        $this->switchToTenantA();

        $whService  = new WarehouseService();
        $catService = new CategoryService();
        $unitSvc    = new UnitService();
        $prodSvc    = new ProductService();

        $wh1 = $whService->create(['code' => 'GDG-A1', 'name' => 'Gudang A1'], $this->ownerAId);
        $this->assertTrue($wh1['ok']);

        $wh2 = $whService->create(['code' => 'GDG-A2', 'name' => 'Gudang A2'], $this->ownerAId);
        $this->assertFalse($wh2['ok']);
        $this->assertSame(lang('Catalog.planLimitReached'), $wh2['errors']['general']);

        $cat = $catService->create(['name' => 'Elektronik'], $this->ownerAId);
        $this->assertTrue($cat['ok']);

        $units  = $unitSvc->list('active');
        $pcsRow = array_values(array_filter($units, static fn (array $u): bool => $u['name'] === 'pcs'))[0];

        // Decimal rejected on non-decimal unit
        $badDec = $prodSvc->create([
            'sku'               => 'SKU-01',
            'name'              => 'Kabel',
            'category_id'       => (string) $cat['id'],
            'unit_id'           => (string) $pcsRow['id'],
            'default_min_stock' => '1.5',
        ], $this->ownerAId);
        $this->assertFalse($badDec['ok']);
        $this->assertArrayHasKey('default_min_stock', $badDec['errors']);

        $prod1 = $prodSvc->create([
            'sku'               => 'SKU-01',
            'name'              => 'Kabel USB',
            'category_id'       => (string) $cat['id'],
            'unit_id'           => (string) $pcsRow['id'],
            'default_min_stock' => '5',
        ], $this->ownerAId);
        $this->assertTrue($prod1['ok']);

        $prod2 = $prodSvc->create([
            'sku'     => 'SKU-02',
            'name'    => 'Mouse',
            'unit_id' => (string) $pcsRow['id'],
        ], $this->ownerAId);
        $this->assertFalse($prod2['ok']);
        $this->assertSame(lang('Catalog.planLimitReached'), $prod2['errors']['general']);

        // Switch to Tenant B: Tenant A records must be invisible (null / 404)
        $this->switchToTenantB();

        $this->assertNull((new WarehouseModel())->find((int) $wh1['id']));
        $this->assertNull((new ProductModel())->find((int) $prod1['id']));
        $this->assertNull($whService->detail((int) $wh1['id']));
        $this->assertNull($prodSvc->detail((int) $prod1['id']));

        // Tenant B cannot reference Tenant A's unit_id or category_id
        $crossRef = $prodSvc->create([
            'sku'         => 'SKU-B1',
            'name'        => 'Produk B',
            'category_id' => (string) $cat['id'],
            'unit_id'     => (string) $pcsRow['id'],
        ], $this->ownerBId);
        $this->assertFalse($crossRef['ok']);
        $this->assertArrayHasKey('category_id', $crossRef['errors']);
        $this->assertArrayHasKey('unit_id', $crossRef['errors']);

        // Composite FK rejects cross-tenant reference even on raw DB insert
        $fkFailed = false;
        try {
            $this->db->table('products')->insert([
                'tenant_id' => $this->tenantBId,
                'sku'       => 'RAW-CROSS',
                'name'      => 'Cross Tenant',
                'unit_id'   => (int) $pcsRow['id'],
            ]);
        } catch (Throwable) {
            $fkFailed = true;
        }
        $this->assertTrue($fkFailed, 'Composite FK must reject cross-tenant unit_id');
    }

    public function testArchiveGuardsPreventArchivingWithStockOrActiveProducts(): void
    {
        $this->switchToTenantA();

        $whService  = new WarehouseService();
        $catService = new CategoryService();
        $unitSvc    = new UnitService();
        $prodSvc    = new ProductService();

        $whId  = (int) $whService->create(['code' => 'GDG-1', 'name' => 'Gudang Utama'], $this->ownerAId)['id'];
        $catId = (int) $catService->create(['name' => 'Umum'], $this->ownerAId)['id'];
        $unit  = array_values(array_filter($unitSvc->list('active'), static fn (array $u): bool => $u['name'] === 'pcs'))[0];
        $unitId = (int) $unit['id'];

        $prodId = (int) $prodSvc->create([
            'sku'         => 'SKU-A1',
            'name'        => 'Barang A',
            'category_id' => (string) $catId,
            'unit_id'     => (string) $unitId,
        ], $this->ownerAId)['id'];

        // Category & unit in use by active product cannot be archived
        $this->assertFalse($catService->archive($catId, $this->ownerAId)['ok']);
        $this->assertFalse($unitSvc->archive($unitId, $this->ownerAId)['ok']);

        // Simulate positive stock in warehouse_stocks
        $this->db->table('warehouse_stocks')->insert([
            'tenant_id'    => $this->tenantAId,
            'warehouse_id' => $whId,
            'product_id'   => $prodId,
            'quantity'     => '10.000',
            'min_stock'    => '2.000',
            'updated_at'   => gmdate('Y-m-d H:i:s'),
        ]);

        // Warehouse & product with stock > 0 cannot be archived
        $this->assertFalse($whService->archive($whId, $this->ownerAId)['ok']);
        $this->assertFalse($prodSvc->archive($prodId, $this->ownerAId)['ok']);

        // Zero out stock, then archive product -> category -> warehouse
        $this->db->table('warehouse_stocks')
            ->where('tenant_id', $this->tenantAId)
            ->where('product_id', $prodId)
            ->update(['quantity' => '0.000']);

        $this->assertTrue($prodSvc->archive($prodId, $this->ownerAId)['ok']);
        $this->assertTrue($catService->archive($catId, $this->ownerAId)['ok']);
        $this->assertTrue($whService->archive($whId, $this->ownerAId)['ok']);
    }
}
