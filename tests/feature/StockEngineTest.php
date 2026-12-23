<?php

namespace Tests\Feature;

use App\Enums\AdjustmentReason;
use App\Enums\PermissionKey;
use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Enums\UserRole;
use App\Libraries\CategoryService;
use App\Libraries\PermissionService;
use App\Libraries\ProductService;
use App\Libraries\StockService;
use App\Libraries\TenantContext;
use App\Libraries\TenantProvisioningService;
use App\Libraries\TenantUserService;
use App\Libraries\UnitService;
use App\Libraries\WarehouseService;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use Config\Services;

final class StockEngineTest extends CIUnitTestCase
{
    use DatabaseTestTrait;

    protected $migrate     = true;
    protected $migrateOnce = false;
    protected $refresh     = true;
    protected $namespace   = 'App';

    private int $tenantId;
    private int $ownerId;
    private int $wh1Id;
    private int $wh2Id;
    private int $pcsProductId;
    private int $kgProductId;

    protected function setUp(): void
    {
        parent::setUp();
        TenantContext::reset();
        PermissionService::clearCache();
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

        $prov = (new TenantProvisioningService())->createTenant([
            'name'           => 'Gudang Test',
            'subdomain'      => 'gudangtest',
            'plan'           => 'standard',
            'owner_name'     => 'Owner',
            'owner_email'    => 'owner@gudangtest.test',
            'owner_password' => 'Password123!',
        ], $superId);

        $this->tenantId = (int) $prov['tenant_id'];
        $this->ownerId  = (int) $prov['owner_id'];

        TenantContext::setTenant(['id' => $this->tenantId, 'name' => 'Gudang Test', 'subdomain' => 'gudangtest'], 'gudangtest.localhost');

        $whSvc      = new WarehouseService();
        $this->wh1Id = (int) $whSvc->create(['code' => 'GDG-1', 'name' => 'Gudang 1'], $this->ownerId)['id'];
        $this->wh2Id = (int) $whSvc->create(['code' => 'GDG-2', 'name' => 'Gudang 2'], $this->ownerId)['id'];

        $units  = (new UnitService())->list('active');
        $pcsRow = array_values(array_filter($units, static fn (array $u): bool => $u['name'] === 'pcs'))[0];
        $kgRow  = array_values(array_filter($units, static fn (array $u): bool => $u['name'] === 'kg'))[0];

        $catId = (int) (new CategoryService())->create(['name' => 'Umum'], $this->ownerId)['id'];

        $prodSvc            = new ProductService();
        $this->pcsProductId = (int) $prodSvc->create([
            'sku'         => 'SKU-PCS',
            'name'        => 'Baut',
            'category_id' => (string) $catId,
            'unit_id'     => (string) $pcsRow['id'],
        ], $this->ownerId)['id'];

        $this->kgProductId = (int) $prodSvc->create([
            'sku'         => 'SKU-KG',
            'name'        => 'Gula',
            'category_id' => (string) $catId,
            'unit_id'     => (string) $kgRow['id'],
        ], $this->ownerId)['id'];
    }

    protected function tearDown(): void
    {
        TenantContext::reset();
        parent::tearDown();
    }

    public function testInOutAdjustmentLedgerAndDecimalValidation(): void
    {
        $stock = new StockService();

        // Decimal rejected on pcs
        $badDec = $stock->post($this->ownerId, TransactionType::IN, $this->wh1Id, [
            ['product_id' => $this->pcsProductId, 'quantity' => '2.5'],
        ]);
        $this->assertFalse($badDec['ok']);

        // Duplicate product rows merged (3 + 7 = 10 pcs), decimal allowed on kg (5.250 kg)
        $inRes = $stock->post($this->ownerId, TransactionType::IN, $this->wh1Id, [
            ['product_id' => $this->pcsProductId, 'quantity' => '3'],
            ['product_id' => $this->pcsProductId, 'quantity' => '7'],
            ['product_id' => $this->kgProductId, 'quantity' => '5.25'],
        ]);
        $this->assertTrue($inRes['ok']);
        $this->assertStringStartsWith('IN-', (string) $inRes['transaction_no']);

        // Out exceeding stock rejected
        $overOut = $stock->post($this->ownerId, TransactionType::OUT, $this->wh1Id, [
            ['product_id' => $this->pcsProductId, 'quantity' => '11'],
        ]);
        $this->assertFalse($overOut['ok']);

        // Valid out: 4 pcs
        $outRes = $stock->post($this->ownerId, TransactionType::OUT, $this->wh1Id, [
            ['product_id' => $this->pcsProductId, 'quantity' => '4'],
        ]);
        $this->assertTrue($outRes['ok']);
        $this->assertStringStartsWith('OUT-', (string) $outRes['transaction_no']);

        // Adjustment: counted 8 pcs (diff +2), 5.250 kg (diff 0 -> skipped)
        $adjRes = $stock->post($this->ownerId, TransactionType::ADJUSTMENT, $this->wh1Id, [
            ['product_id' => $this->pcsProductId, 'counted_qty' => '8'],
            ['product_id' => $this->kgProductId, 'counted_qty' => '5.25'],
        ], ['reason' => AdjustmentReason::STOCK_OPNAME]);
        $this->assertTrue($adjRes['ok']);
        $this->assertStringStartsWith('ADJ-', (string) $adjRes['transaction_no']);

        $adjItems = $this->db->table('stock_transaction_items')
            ->where('transaction_id', $adjRes['transaction_id'])
            ->get()
            ->getResultArray();
        $this->assertCount(1, $adjItems);
        $this->assertSame('2.000', $adjItems[0]['qty_change']);
        $this->assertSame('6.000', $adjItems[0]['qty_before']);
        $this->assertSame('8.000', $adjItems[0]['qty_after']);
    }

    public function testAtomicRollbackWhenSecondItemFails(): void
    {
        $stock = new StockService();
        $stock->post($this->ownerId, TransactionType::IN, $this->wh1Id, [
            ['product_id' => $this->pcsProductId, 'quantity' => '10'],
            ['product_id' => $this->kgProductId, 'quantity' => '2'],
        ]);

        $txCountBefore = $this->db->table('stock_transactions')->countAllResults();

        // Item 1 valid (out 3 pcs), Item 2 invalid (out 5 kg > 2 kg)
        $fail = $stock->post($this->ownerId, TransactionType::OUT, $this->wh1Id, [
            ['product_id' => $this->pcsProductId, 'quantity' => '3'],
            ['product_id' => $this->kgProductId, 'quantity' => '5'],
        ]);
        $this->assertFalse($fail['ok']);

        $this->assertSame($txCountBefore, $this->db->table('stock_transactions')->countAllResults());

        $pcsStock = $this->db->table('warehouse_stocks')
            ->where('warehouse_id', $this->wh1Id)
            ->where('product_id', $this->pcsProductId)
            ->get()
            ->getRowArray();
        $this->assertSame('10.000', $pcsStock['quantity']);
    }

    public function testReversalRulesAndAuthorization(): void
    {
        $stock   = new StockService();
        $userSvc = new TenantUserService();

        $adminRes = $userSvc->createWarehouseAdmin([
            'name'        => 'Admin Gudang 1',
            'email'       => 'admin1@gudangtest.test',
            'password'    => 'AdminPass123!',
            'warehouses'  => [(string) $this->wh1Id],
            'permissions' => [PermissionKey::STOCK_IN],
        ], $this->ownerId);
        $adminId = (int) $adminRes['id'];

        // Admin cannot post to unassigned warehouse 2 or without stock.out permission
        $this->assertFalse($stock->post($adminId, TransactionType::IN, $this->wh2Id, [
            ['product_id' => $this->pcsProductId, 'quantity' => '5'],
        ])['ok']);
        $this->assertFalse($stock->post($adminId, TransactionType::OUT, $this->wh1Id, [
            ['product_id' => $this->pcsProductId, 'quantity' => '1'],
        ])['ok']);

        // Owner posts IN 10, then OUT 6 (remaining = 4)
        $inRes  = $stock->post($this->ownerId, TransactionType::IN, $this->wh1Id, [
            ['product_id' => $this->pcsProductId, 'quantity' => '10'],
        ]);
        $outRes = $stock->post($this->ownerId, TransactionType::OUT, $this->wh1Id, [
            ['product_id' => $this->pcsProductId, 'quantity' => '6'],
        ]);

        // Admin cannot reverse
        $this->assertFalse($stock->reverse($adminId, (int) $outRes['transaction_id'], 'Coba')['ok']);

        // Reversing IN 10 must be rejected because remaining is 4 (would become -6)
        $negRev = $stock->reverse($this->ownerId, (int) $inRes['transaction_id'], 'Salah input');
        $this->assertFalse($negRev['ok']);

        // Reverse OUT 6 succeeds (stock 4 -> 10)
        $revOut = $stock->reverse($this->ownerId, (int) $outRes['transaction_id'], 'Batal keluar');
        $this->assertTrue($revOut['ok']);
        $this->assertStringStartsWith('REV-', (string) $revOut['transaction_no']);

        // Double reversal rejected
        $this->assertFalse($stock->reverse($this->ownerId, (int) $outRes['transaction_id'], 'Lagi')['ok']);

        // Reversing a reversal rejected
        $this->assertFalse($stock->reverse($this->ownerId, (int) $revOut['transaction_id'], 'Lagi')['ok']);

        $orig = $this->db->table('stock_transactions')->where('id', $outRes['transaction_id'])->get()->getRowArray();
        $this->assertSame(TransactionStatus::REVERSED, $orig['status']);

        $pcsStock = $this->db->table('warehouse_stocks')
            ->where('warehouse_id', $this->wh1Id)
            ->where('product_id', $this->pcsProductId)
            ->get()
            ->getRowArray();
        $this->assertSame('10.000', $pcsStock['quantity']);
    }
}
