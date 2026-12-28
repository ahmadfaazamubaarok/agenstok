<?php

namespace Tests\Feature;

use App\Enums\TenantStatus;
use App\Enums\UserRole;
use App\Libraries\AgentActivityService;
use App\Libraries\AgentBriefingService;
use App\Libraries\AgentImpactService;
use App\Libraries\AgentProposalService;
use App\Libraries\AgentSettingsService;
use App\Libraries\AiActionService;
use App\Libraries\AiToolRegistry;
use App\Libraries\GeminiAgentService;
use App\Libraries\PermissionService;
use App\Libraries\PurchaseOrderService;
use App\Libraries\RestockService;
use App\Libraries\StockService;
use App\Libraries\TenantContext;
use App\Models\TenantEntityModel;
use CodeIgniter\HTTP\CURLRequest;
use CodeIgniter\HTTP\Response;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use Config\AiAgent;
use Config\Services;
use DateTimeImmutable;
use DateTimeZone;

final class RestockRecommendationTest extends CIUnitTestCase
{
    use DatabaseTestTrait;

    protected $migrate     = true;
    protected $migrateOnce = false;
    protected $refresh     = true;
    protected $namespace   = 'App';

    private int $tenantId;
    private int $ownerId;
    private int $adminId;
    private int $warehouseId;

    /** @var array<string, int> */
    private array $products = [];

    protected function setUp(): void
    {
        parent::setUp();
        TenantContext::reset();
        PermissionService::clearCache();
        AgentSettingsService::clearCache();
        session()->destroy();
        Services::cache()->clean();

        $tenants        = new TenantEntityModel();
        $this->tenantId = (int) $tenants->insert([
            'name'      => 'Toko Restock',
            'subdomain' => 'restocktest',
            'status'    => TenantStatus::ACTIVE,
            'plan'      => 'trial',
        ], true);
        TenantContext::setTenant($tenants->find($this->tenantId), 'restocktest.localhost');

        $now = gmdate('Y-m-d H:i:s');
        foreach ([[UserRole::OWNER, 'owner@restock.local'], [UserRole::WAREHOUSE_ADMIN, 'admin@restock.local']] as [$role, $email]) {
            $this->db->table('users')->insert([
                'tenant_id'            => $this->tenantId,
                'role'                 => $role,
                'name'                 => $role,
                'email'                => $email,
                'password_hash'        => password_hash('Secret123!', PASSWORD_DEFAULT),
                'must_change_password' => 0,
                'is_active'            => 1,
                'created_at'           => $now,
                'updated_at'           => $now,
            ]);
            if ($role === UserRole::OWNER) {
                $this->ownerId = (int) $this->db->insertID();
            } else {
                $this->adminId = (int) $this->db->insertID();
            }
        }

        $this->db->table('warehouses')->insert([
            'tenant_id'  => $this->tenantId,
            'code'       => 'GDG-01',
            'name'       => 'Gudang Utama',
            'is_active'  => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $this->warehouseId = (int) $this->db->insertID();

        $this->db->table('units')->insert([
            'tenant_id'     => $this->tenantId,
            'name'          => 'Pcs',
            'allow_decimal' => 0,
            'created_at'    => $now,
            'updated_at'    => $now,
        ]);
        $unitId = (int) $this->db->insertID();

        foreach (['A' => 10000, 'B' => 5000, 'C' => 2000] as $code => $price) {
            $this->db->table('products')->insert([
                'tenant_id'      => $this->tenantId,
                'sku'            => 'PRD-' . $code,
                'name'           => 'Produk ' . $code,
                'unit_id'        => $unitId,
                'purchase_price' => $price,
                'created_at'     => $now,
                'updated_at'     => $now,
            ]);
            $this->products[$code] = (int) $this->db->insertID();
        }

        // Riwayat 30 hari terakhir:
        // A: masuk 100, keluar 45 + 45 (rata-rata 3/hari), stok 10, minimum 10 → kritis.
        // B: masuk 5, tidak pernah keluar, minimum 10 → isi hingga 2 × minimum.
        // C: masuk 100, keluar 3 → masih aman, tidak direkomendasikan.
        $this->post('in', 20, ['A' => 100, 'B' => 5, 'C' => 100]);
        $this->post('out', 10, ['A' => 45]);
        $this->post('out', 5, ['A' => 45]);
        $this->post('out', 4, ['C' => 3]);

        // Transaksi keluar yang di-reversal tidak boleh dihitung sebagai pemakaian.
        $reversed = $this->post('out', 3, ['A' => 5]);
        $rev      = (new StockService())->reverse($this->ownerId, $reversed, 'Salah input', $this->tenantId);
        $this->assertTrue($rev['ok'], (string) ($rev['error'] ?? ''));

        $this->db->table('warehouse_stocks')
            ->where('tenant_id', $this->tenantId)
            ->where('warehouse_id', $this->warehouseId)
            ->whereIn('product_id', [$this->products['A'], $this->products['B']])
            ->update(['min_stock' => 10]);
    }

    /**
     * @param array<string, int> $qtyByCode
     */
    private function post(string $type, int $daysAgo, array $qtyByCode): int
    {
        $date  = (new DateTimeImmutable('today', new DateTimeZone('Asia/Jakarta')))->modify('-' . $daysAgo . ' days')->format('Y-m-d');
        $items = [];
        foreach ($qtyByCode as $code => $qty) {
            $items[] = ['product_id' => $this->products[$code], 'quantity' => (string) $qty];
        }

        $res = (new StockService())->post($this->ownerId, $type, $this->warehouseId, $items, ['transaction_date' => $date], $this->tenantId);
        $this->assertTrue($res['ok'], (string) ($res['error'] ?? ''));
        if ($daysAgo > 0) {
            // Riwayat dicatat pada harinya (pukul 10.00 WIB), bukan semuanya hari ini.
            $this->db->table('stock_transactions')->where('id', (int) $res['transaction_id'])->update(['created_at' => $date . ' 03:00:00']);
        }

        return (int) $res['transaction_id'];
    }

    private function stockOf(string $code): string
    {
        $row = $this->db->table('warehouse_stocks')
            ->where('tenant_id', $this->tenantId)
            ->where('warehouse_id', $this->warehouseId)
            ->where('product_id', $this->products[$code])
            ->get()
            ->getRowArray();

        return (string) $row['quantity'];
    }

    public function testRecommendationUsesConsumptionRateAndMinimumStock(): void
    {
        $res = (new RestockService())->recommend($this->ownerId, $this->tenantId);

        $this->assertTrue($res['ok']);
        $byId = array_column($res['items'], null, 'product_id');

        // C masih aman sehingga tidak muncul.
        $this->assertArrayNotHasKey($this->products['C'], $byId);

        $a = $byId[$this->products['A']];
        $this->assertSame(3.0, $a['avg_daily_out']);
        $this->assertSame(3.3, $a['days_left']);
        $this->assertSame(42.0, $a['recommended_qty']); // 3 × 14 + 10 − 10
        $this->assertSame(420000.0, $a['estimated_cost']);
        $this->assertSame('kritis', $a['urgency']);

        $b = $byId[$this->products['B']];
        $this->assertNull($b['days_left']);
        $this->assertSame(15.0, $b['recommended_qty']); // 2 × 10 − 5
        $this->assertSame('kritis', $b['urgency']);

        $this->assertSame(495000.0, $res['warehouses'][0]['estimated_cost']);
    }

    public function testCoverDaysChangesRecommendation(): void
    {
        $res  = (new RestockService())->recommend($this->ownerId, $this->tenantId, $this->warehouseId, 30, 30);
        $byId = array_column($res['items'], null, 'product_id');

        $this->assertSame(90.0, $byId[$this->products['A']]['recommended_qty']); // 3 × 30 + 10 − 10
    }

    public function testRestockToolsFollowPermissions(): void
    {
        $registry = new AiToolRegistry();

        $ownerTools = array_column($registry->getDeclarationsForUser($this->ownerId, $this->tenantId, UserRole::OWNER), 'name');
        $this->assertContains('get_restock_recommendations', $ownerTools);
        $this->assertContains('prepare_restock_plan', $ownerTools);

        $adminTools = array_column($registry->getDeclarationsForUser($this->adminId, $this->tenantId, UserRole::WAREHOUSE_ADMIN), 'name');
        $this->assertNotContains('get_restock_recommendations', $adminTools);

        $denied = $registry->execute('get_restock_recommendations', [], $this->adminId, $this->tenantId, UserRole::WAREHOUSE_ADMIN);
        $this->assertArrayHasKey('error', $denied);
    }

    public function testDraftIsRejectedWhenProductNameDoesNotMatchId(): void
    {
        $registry = new AiToolRegistry();
        $prepare  = fn (string $tool, array $item): array => $registry->execute($tool, [
            'type'         => 'in',
            'warehouse_id' => $this->warehouseId,
            'items'        => [$item + ['product_id' => $this->products['A'], 'qty' => 5]],
        ], $this->ownerId, $this->tenantId, UserRole::OWNER);

        foreach (['prepare_restock_plan', 'prepare_stock_transaction'] as $tool) {
            // ID milik produk A, tetapi yang dimaksud agen produk B: tidak boleh jadi draft.
            $wrong = $prepare($tool, ['product_name' => 'Produk B']);
            $this->assertStringContainsString('adalah "Produk A"', (string) ($wrong['error'] ?? ''), $tool);
            $this->assertArrayNotHasKey('pending_action', $wrong);
            $this->assertArrayHasKey('error', $prepare($tool, []), 'Nama wajib disebut.');

            $this->assertSame('pending_confirmation', $prepare($tool, ['product_name' => ' produk  a '])['status'] ?? '', $tool);
            $this->assertSame('pending_confirmation', $prepare($tool, ['product_name' => 'PRD-A'])['status'] ?? '', $tool);
        }
    }

    public function testSupplierMessageWaitsUntilRestockDraftIsDecided(): void
    {
        $call = static function (string $name, array $args): Response {
            $resp = new Response(Services::app());
            $resp->setBody((string) json_encode(['candidates' => [['content' => ['role' => 'model', 'parts' => [['functionCall' => ['name' => $name, 'args' => $args]]]]]]]));

            return $resp;
        };
        $done = new Response(Services::app());
        $done->setBody((string) json_encode(['candidates' => [['content' => ['role' => 'model', 'parts' => [['text' => 'Setujui draft dulu.']]]]]]));

        $cfg               = new AiAgent();
        $cfg->geminiApiKey = 'fake-test-key';
        $mock              = $this->createMock(CURLRequest::class);
        $mock->method('request')->willReturnOnConsecutiveCalls(
            $call('prepare_restock_plan', ['warehouse_id' => $this->warehouseId, 'items' => [['product_id' => $this->products['A'], 'product_name' => 'Produk A', 'qty' => 42]]]),
            $call('prepare_supplier_message', ['supplier_id' => 1, 'message' => 'Pesan 42']),
            $done
        );

        $res = (new GeminiAgentService($cfg, new AiToolRegistry(), $mock))->chat($this->ownerId, $this->tenantId, UserRole::OWNER, 'Toko', 'Restock lalu kabari supplier');

        $this->assertTrue($res['ok'], (string) ($res['error'] ?? ''));
        $this->assertSame(['restock_plan'], array_column($res['pending_actions'], 'action_type'));
        $this->assertStringContainsString('belum disetujui', $res['steps'][1]['note']);
    }

    public function testApprovedPlanHonoursUserSelectionAndEditedQuantities(): void
    {
        $registry = new AiToolRegistry();
        $draft    = $registry->execute('prepare_restock_plan', [
            'warehouse_id' => $this->warehouseId,
            'items'        => [
                ['product_id' => $this->products['A'], 'product_name' => 'Produk A', 'qty' => 42, 'reason' => 'habis dalam 3 hari'],
                ['product_id' => $this->products['B'], 'product_name' => 'Produk B', 'qty' => 15],
            ],
        ], $this->ownerId, $this->tenantId, UserRole::OWNER);

        $this->assertSame('pending_confirmation', $draft['status'] ?? '', (string) ($draft['error'] ?? ''));
        $pending = $draft['pending_action'];
        $this->assertSame('restock_plan', $pending['action_type']);
        $this->assertCount(2, $pending['editable_items']);
        $this->assertSame(10.0, $pending['editable_items'][0]['current_qty']);

        // Pengguna hanya memilih A dan mengubah jumlahnya menjadi 50.
        $res = (new AiActionService())->resolve($this->ownerId, $this->tenantId, $pending['token'], 'confirm', [
            ['product_id' => $this->products['A'], 'qty' => 50],
        ]);

        $this->assertTrue($res['ok'], (string) ($res['error'] ?? ''));
        $this->assertStringContainsString('1 dari 2 produk, 1 jumlah diubah', (string) $res['message']);
        $this->assertMatchesRegularExpression('/Dipesan: [^,]+ 50 \S+\. Stok/', (string) $res['message']);

        // Menyetujui hanya membuat pesanan: stok belum berubah sampai barang diterima.
        $this->assertSame('10.000', $this->stockOf('A'));
        $this->assertSame('5.000', $this->stockOf('B'));

        $po = $this->db->table('purchase_orders')->where('tenant_id', $this->tenantId)->get()->getRowArray();
        $this->assertSame(PurchaseOrderService::STATUS_ORDERED, $po['status']);
        $this->assertSame('chat', $po['source']);
        $item = $this->db->table('purchase_order_items')->where('purchase_order_id', (int) $po['id'])->get()->getResultArray();
        $this->assertCount(1, $item);
        $this->assertSame('50.000', (string) $item[0]['ordered_qty']);
    }

    public function testReceivingPurchaseOrderAddsStockPartiallyThenFully(): void
    {
        $svc = new PurchaseOrderService();
        $po  = $svc->create($this->ownerId, $this->tenantId, $this->warehouseId, [
            ['product_id' => $this->products['A'], 'qty' => 40],
            ['product_id' => $this->products['B'], 'qty' => 15],
        ], ['source' => 'manual']);
        $this->assertTrue($po['ok'], (string) ($po['error'] ?? ''));
        $this->assertSame(475000.0, $po['total']); // 40 × 10.000 + 15 × 5.000

        // Barang yang sudah dipesan mengurangi rekomendasi restock (tidak diusulkan dua kali).
        $rec  = (new RestockService())->recommend($this->ownerId, $this->tenantId);
        $byId = array_column($rec['items'], null, 'product_id');
        $this->assertSame(2.0, $byId[$this->products['A']]['recommended_qty']); // 42 − 40
        $this->assertArrayNotHasKey($this->products['B'], $byId);

        // Terima sebagian: A datang 30 dari 40, B belum datang.
        $partial = $svc->receive($this->ownerId, $this->tenantId, $po['uuid'], [$this->products['A'] => '30']);
        $this->assertTrue($partial['ok'], (string) ($partial['error'] ?? ''));
        $this->assertSame(PurchaseOrderService::STATUS_PARTIAL, $partial['status']);
        $this->assertSame('40.000', $this->stockOf('A'));

        $tx = $this->db->table('stock_transactions')->where('reference_no', $po['po_no'])->get()->getRowArray();
        $this->assertSame('in', $tx['type']);

        // Tidak boleh menerima melebihi sisa pesanan.
        $over = $svc->receive($this->ownerId, $this->tenantId, $po['uuid'], [$this->products['A'] => '11']);
        $this->assertFalse($over['ok']);

        $full = $svc->receive($this->ownerId, $this->tenantId, $po['uuid'], [$this->products['A'] => '10', $this->products['B'] => '15']);
        $this->assertTrue($full['ok'], (string) ($full['error'] ?? ''));
        $this->assertSame(PurchaseOrderService::STATUS_RECEIVED, $full['status']);
        $this->assertSame('50.000', $this->stockOf('A'));
        $this->assertSame('20.000', $this->stockOf('B'));

        // Pesanan yang sudah diterima lengkap tidak bisa diterima atau dibatalkan lagi.
        $this->assertFalse($svc->receive($this->ownerId, $this->tenantId, $po['uuid'], [$this->products['A'] => '1'])['ok']);
        $this->assertFalse($svc->cancel($this->ownerId, $this->tenantId, $po['uuid'])['ok']);
    }

    public function testOnlyOwnerCanCancelPurchaseOrder(): void
    {
        $svc = new PurchaseOrderService();
        $po  = $svc->create($this->ownerId, $this->tenantId, $this->warehouseId, [
            ['product_id' => $this->products['A'], 'qty' => 5],
        ]);

        $this->assertFalse($svc->cancel($this->adminId, $this->tenantId, $po['uuid'])['ok']);
        $this->assertTrue($svc->cancel($this->ownerId, $this->tenantId, $po['uuid'])['ok']);
        $this->assertSame(0, $svc->countOpen($this->ownerId, $this->tenantId));
    }

    public function testMorningBriefingCreatesProposalsWithoutDuplicates(): void
    {
        // Anomali: 20 pcs A keluar hari ini (rata-rata 3/hari).
        $this->post('in', 0, ['A' => 100]);
        $this->post('out', 0, ['A' => 20]);

        // Stok tidak bergerak: D masuk 45 hari lalu dan tidak pernah keluar.
        $now = gmdate('Y-m-d H:i:s');
        $this->db->table('products')->insert([
            'tenant_id'      => $this->tenantId,
            'sku'            => 'PRD-D',
            'name'           => 'Produk D',
            'unit_id'        => (int) $this->db->table('units')->where('tenant_id', $this->tenantId)->get()->getRowArray()['id'],
            'purchase_price' => 1000,
            'created_at'     => $now,
            'updated_at'     => $now,
        ]);
        $this->products['D'] = (int) $this->db->insertID();
        $this->post('in', 45, ['D' => 30]);

        $briefing = new AgentBriefingService(null, false);
        $first    = $briefing->run($this->tenantId, 'manual');
        $this->assertTrue($first['ok'], (string) ($first['error'] ?? ''));

        $proposals = new AgentProposalService();
        $pending   = $proposals->listPending($this->tenantId);
        $kinds     = array_count_values(array_column($pending, 'kind'));
        $this->assertSame(1, $kinds['restock'] ?? 0);
        $this->assertSame(1, $kinds['anomaly'] ?? 0);
        $this->assertSame(1, $kinds['dead_stock'] ?? 0);

        // Rapat kedua tidak menggandakan usulan.
        $briefing->run($this->tenantId, 'manual');
        $this->assertSame(3, $proposals->countPending($this->tenantId));

        // Admin gudang tidak boleh memutuskan; owner menyetujui restock → PO, stok belum berubah.
        $restock = array_values(array_filter($pending, static fn (array $p): bool => $p['kind'] === 'restock'))[0];
        $this->assertFalse($proposals->approveRestock($this->adminId, $this->tenantId, $restock['uuid'], null)['ok']);

        $stockBefore = $this->stockOf('B');
        $approved    = $proposals->approveRestock($this->ownerId, $this->tenantId, $restock['uuid'], null);
        $this->assertTrue($approved['ok'], (string) ($approved['error'] ?? ''));
        $this->assertSame($stockBefore, $this->stockOf('B'));
        $this->assertSame(1, (new PurchaseOrderService())->countOpen($this->ownerId, $this->tenantId));
        $this->assertFalse($proposals->approveRestock($this->ownerId, $this->tenantId, $restock['uuid'], null)['ok']);

        // Setelah dipesan, rapat berikutnya tidak mengusulkan restock yang sama lagi.
        $briefing->run($this->tenantId, 'manual');
        $kinds = array_count_values(array_column($proposals->listPending($this->tenantId), 'kind'));
        $this->assertArrayNotHasKey('restock', $kinds);

        $anomaly = array_values(array_filter($pending, static fn (array $p): bool => $p['kind'] === 'anomaly'))[0];
        $this->assertTrue($proposals->decide($this->ownerId, $this->tenantId, $anomaly['uuid'], AgentProposalService::STATUS_DISMISSED)['ok']);
        $this->assertSame(1, $proposals->countPending($this->tenantId));
    }

    public function testPlanRejectsProductsOutsideDraftAndInvalidQuantities(): void
    {
        $registry = new AiToolRegistry();
        $makeDraft = function () use ($registry): string {
            $draft = $registry->execute('prepare_restock_plan', [
                'warehouse_id' => $this->warehouseId,
                'items'        => [['product_id' => $this->products['A'], 'product_name' => 'Produk A', 'qty' => 42]],
            ], $this->ownerId, $this->tenantId, UserRole::OWNER);

            return (string) $draft['pending_action']['token'];
        };

        $actions = new AiActionService();

        $outside = $actions->resolve($this->ownerId, $this->tenantId, $makeDraft(), 'confirm', [
            ['product_id' => $this->products['C'], 'qty' => 10],
        ]);
        $this->assertFalse($outside['ok']);

        $decimal = $actions->resolve($this->ownerId, $this->tenantId, $makeDraft(), 'confirm', [
            ['product_id' => $this->products['A'], 'qty' => 2.5],
        ]);
        $this->assertFalse($decimal['ok']);

        $empty = $actions->resolve($this->ownerId, $this->tenantId, $makeDraft(), 'confirm', []);
        $this->assertFalse($empty['ok']);

        $this->assertSame('10.000', $this->stockOf('A'));
        $this->assertSame('97.000', $this->stockOf('C'));
    }

    private function saveSettings(array $overrides): void
    {
        $input = [
            'restock_mode'           => 'ask',
            'auto_restock_limit'     => '300000',
            'detect_anomaly'         => '1',
            'detect_dead_stock'      => '1',
            'chat_allow_adjustment'  => '1',
            'chat_allow_master_data' => '1',
            'chat_allow_archive'     => '1',
            'chat_allow_reversal'    => '1',
        ];
        foreach ($overrides as $key => $value) {
            if ($value === null) {
                unset($input[$key]);
            } else {
                $input[$key] = $value;
            }
        }
        $res = (new AgentSettingsService())->save($this->tenantId, $this->ownerId, $input);
        $this->assertTrue($res['ok'], (string) ($res['error'] ?? ''));
    }

    public function testSettingsRejectInvalidAutoLimit(): void
    {
        $svc = new AgentSettingsService();
        $this->assertFalse($svc->save($this->tenantId, $this->ownerId, ['restock_mode' => 'auto', 'auto_restock_limit' => '0'])['ok']);
        $this->assertFalse($svc->save($this->tenantId, $this->ownerId, ['restock_mode' => 'sembarang'])['ok']);
        $this->assertFalse($svc->get($this->tenantId)['configured']);
    }

    public function testAutoModeOrdersBelowLimitAndAsksAboveLimit(): void
    {
        $briefing  = new AgentBriefingService(null, false);
        $proposals = new AgentProposalService();

        // Total usulan Rp 495.000 (A 42 × 10.000 + B 15 × 5.000) di atas batas Rp 100.000 → tetap minta persetujuan.
        $this->saveSettings(['restock_mode' => 'auto', 'auto_restock_limit' => '100000']);
        $briefing->run($this->tenantId, 'manual');
        $pending = array_values(array_filter($proposals->listPending($this->tenantId), static fn (array $p): bool => $p['kind'] === 'restock'));
        $this->assertCount(1, $pending);
        $this->assertStringContainsString('di atas batas otomatis', $pending[0]['payload']['autonomy_note']);
        $this->assertSame(0, (new PurchaseOrderService())->countOpen($this->ownerId, $this->tenantId));

        // Batas dinaikkan → rapat berikutnya langsung membuat pesanan tanpa menunggu owner.
        $this->saveSettings(['restock_mode' => 'auto', 'auto_restock_limit' => '500000']);
        $res = $briefing->run($this->tenantId, 'manual');
        $this->assertSame(1, $res['stats']['auto_orders']);

        $decided = $proposals->findByUuid($this->tenantId, $pending[0]['uuid']);
        $this->assertSame(AgentProposalService::STATUS_APPROVED, $decided['status']);
        $this->assertNull($decided['decided_by']);

        $po = $this->db->table('purchase_orders')->where('tenant_id', $this->tenantId)->get()->getRowArray();
        $this->assertSame('agent_auto', $po['source']);
        $this->assertSame('10.000', $this->stockOf('A')); // stok tetap menunggu barang diterima

        $auto = (new AgentActivityService())->list($this->tenantId, 'auto');
        $this->assertSame(1, $auto['total']);
        $this->assertStringContainsString($po['po_no'], $auto['items'][0]['title']);
    }

    public function testOffModeAndDisabledMonitoringCreateNoProposals(): void
    {
        $briefing  = new AgentBriefingService(null, false);
        $proposals = new AgentProposalService();

        $briefing->run($this->tenantId, 'manual');
        $this->assertSame(1, $proposals->countPending($this->tenantId));

        $this->saveSettings(['restock_mode' => 'off', 'detect_anomaly' => null, 'detect_dead_stock' => null]);
        $this->post('in', 0, ['C' => 50]);
        $this->post('out', 0, ['C' => 40]); // akan janggal bila deteksi aktif

        $briefing->run($this->tenantId, 'manual');
        $this->assertSame(0, $proposals->countPending($this->tenantId));
        $this->assertSame(AgentProposalService::STATUS_EXPIRED, $proposals->listDecided($this->tenantId)[0]['status']);
    }

    public function testChatToolsFollowAutonomySettings(): void
    {
        $this->saveSettings(['chat_allow_reversal' => null, 'chat_allow_adjustment' => null]);

        $registry = new AiToolRegistry();
        $names    = array_column($registry->getDeclarationsForUser($this->ownerId, $this->tenantId, UserRole::OWNER), 'name');
        $this->assertNotContains('prepare_reverse_transaction', $names);
        $this->assertContains('prepare_stock_transaction', $names);
        $this->assertContains('prepare_create_product', $names);

        $reverse = $registry->execute('prepare_reverse_transaction', ['transaction_id' => 1], $this->ownerId, $this->tenantId, UserRole::OWNER);
        $this->assertStringContainsString('Pengaturan Otonomi', (string) ($reverse['error'] ?? ''));

        $adjust = $registry->execute('prepare_stock_transaction', [
            'type'         => 'adjustment',
            'warehouse_id' => $this->warehouseId,
            'items'        => [['product_id' => $this->products['A'], 'product_name' => 'Produk A', 'qty' => 5]],
        ], $this->ownerId, $this->tenantId, UserRole::OWNER);
        $this->assertArrayHasKey('error', $adjust);

        $in = $registry->execute('prepare_stock_transaction', [
            'type'         => 'in',
            'warehouse_id' => $this->warehouseId,
            'items'        => [['product_id' => $this->products['A'], 'product_name' => 'Produk A', 'qty' => 5]],
        ], $this->ownerId, $this->tenantId, UserRole::OWNER);
        $this->assertSame('pending_confirmation', $in['status'] ?? '');
    }

    public function testImpactSummaryCountsDecisions(): void
    {
        $briefing  = new AgentBriefingService(null, false);
        $proposals = new AgentProposalService();

        // Anomali agar ada usulan kedua yang bisa ditolak.
        $this->post('in', 0, ['C' => 50]);
        $this->post('out', 0, ['C' => 40]);
        $briefing->run($this->tenantId, 'manual');

        $pending = $proposals->listPending($this->tenantId);
        $byKind  = array_column($pending, null, 'kind');
        $this->assertTrue($proposals->approveRestock($this->ownerId, $this->tenantId, $byKind['restock']['uuid'], null)['ok']);
        $this->assertTrue($proposals->decide($this->ownerId, $this->tenantId, $byKind['anomaly']['uuid'], AgentProposalService::STATUS_REJECTED)['ok']);

        $impact = (new AgentImpactService())->summary($this->tenantId, 30);
        $this->assertSame(1, $impact['approved_by_user']);
        $this->assertSame(1, $impact['rejected']);
        $this->assertSame(50, $impact['approval_rate']);
        $this->assertSame(2, $impact['critical_secured']); // A dan B sama-sama kritis
        $this->assertSame(1, $impact['agent_orders']);
        $this->assertSame(1, $impact['runs']);
        $this->assertSame(AgentImpactService::MINUTES_PER_RUN + AgentImpactService::MINUTES_PER_ORDER, $impact['minutes_saved']);
    }

    public function testStockOpnameViaAiCanBeConfirmed(): void
    {
        $registry = new AiToolRegistry();

        $invalid = $registry->execute('prepare_stock_transaction', [
            'type'         => 'adjustment',
            'warehouse_id' => $this->warehouseId,
            'reason'       => 'asal-asalan',
            'items'        => [['product_id' => $this->products['A'], 'product_name' => 'Produk A', 'qty' => 7]],
        ], $this->ownerId, $this->tenantId, UserRole::OWNER);
        $this->assertArrayHasKey('error', $invalid);

        // Tanpa alasan dari pengguna: default stock_opname, dan alasannya tampil di kartu draft.
        $draft = $registry->execute('prepare_stock_transaction', [
            'type'         => 'adjustment',
            'warehouse_id' => $this->warehouseId,
            'items'        => [['product_id' => $this->products['A'], 'product_name' => 'Produk A', 'qty' => 7]],
        ], $this->ownerId, $this->tenantId, UserRole::OWNER);
        $this->assertSame('pending_confirmation', $draft['status'] ?? '', (string) ($draft['error'] ?? ''));
        $this->assertContains('Alasan: Stok Opname', $draft['pending_action']['summary_lines']);

        $res = (new AiActionService())->resolve($this->ownerId, $this->tenantId, $draft['pending_action']['token'], 'confirm');
        $this->assertTrue($res['ok'], (string) ($res['error'] ?? ''));
        $this->assertSame('7.000', $this->stockOf('A'));

        $tx = $this->db->table('stock_transactions')->where('tenant_id', $this->tenantId)->where('type', 'adjustment')->get()->getRowArray();
        $this->assertSame('stock_opname', $tx['reason']);
    }

    public function testReversalViaAiUsesTransactionNumber(): void
    {
        $registry = new AiToolRegistry();

        // Gemini harus bisa melihat nomor transaksi dari daftar transaksi terbaru.
        $recent = $registry->execute('list_recent_transactions', ['type' => 'out'], $this->ownerId, $this->tenantId, UserRole::OWNER);
        $this->assertNotEmpty($recent['items']);
        $outC = array_values(array_filter($recent['items'], fn (array $t): bool => $t['status'] === 'posted'
            && $this->db->table('stock_transaction_items i')
                ->join('stock_transactions t', 't.id = i.transaction_id')
                ->where('t.transaction_no', $t['transaction_no'])
                ->where('i.product_id', $this->products['C'])
                ->countAllResults() > 0))[0];
        $this->assertMatchesRegularExpression('/^OUT-\d{6}-\d{4}$/', $outC['transaction_no']);

        $draft = $registry->execute('prepare_reverse_transaction', [
            'transaction_no' => $outC['transaction_no'],
            'reason_notes'   => 'Salah input jumlah',
        ], $this->ownerId, $this->tenantId, UserRole::OWNER);
        $this->assertSame('pending_confirmation', $draft['status'] ?? '', (string) ($draft['error'] ?? ''));

        $res = (new AiActionService())->resolve($this->ownerId, $this->tenantId, $draft['pending_action']['token'], 'confirm');
        $this->assertTrue($res['ok'], (string) ($res['error'] ?? ''));
        $this->assertStringContainsString($outC['transaction_no'], (string) $res['message']);
        $this->assertSame('100.000', $this->stockOf('C'));

        // Transaksi yang sudah dibatalkan tidak bisa dibatalkan lagi.
        $again = $registry->execute('prepare_reverse_transaction', [
            'transaction_no' => $outC['transaction_no'],
            'reason_notes'   => 'Coba lagi',
        ], $this->ownerId, $this->tenantId, UserRole::OWNER);
        $this->assertStringContainsString('sudah dibatalkan', (string) ($again['error'] ?? ''));

        $missing = $registry->execute('prepare_reverse_transaction', [
            'transaction_no' => 'OUT-000000-9999',
            'reason_notes'   => 'Tidak ada',
        ], $this->ownerId, $this->tenantId, UserRole::OWNER);
        $this->assertStringContainsString('tidak ditemukan', (string) ($missing['error'] ?? ''));
    }

    public function testStockOutAboveAvailableShowsInsufficientStockMessage(): void
    {
        $res = (new StockService())->post($this->ownerId, 'out', $this->warehouseId, [
            ['product_id' => $this->products['A'], 'quantity' => '999'],
        ], [], $this->tenantId);

        $this->assertFalse($res['ok']);
        $this->assertStringContainsString('tidak mencukupi', (string) $res['error']);
        $this->assertSame('10.000', $this->stockOf('A'));
    }

    /**
     * Dua penerimaan bersamaan: proses lain menyelesaikan penerimaan setelah PO dibaca, sebelum diklaim.
     */
    public function testConcurrentReceiveCannotExceedOrder(): void
    {
        $svc = new PurchaseOrderService();
        $po  = $svc->create($this->ownerId, $this->tenantId, $this->warehouseId, [['product_id' => $this->products['A'], 'qty' => 40]]);

        $rival = function () use ($svc, $po): void {
            $this->assertTrue($svc->receive($this->ownerId, $this->tenantId, $po['uuid'], [$this->products['A'] => '40'])['ok']);
        };
        $permissions = new class ($rival) extends PermissionService {
            public function __construct(private ?\Closure $rival)
            {
            }

            public function hasPermission(int $userId, string $permissionKey, ?int $tenantId = null): bool
            {
                if ($this->rival !== null) {
                    [$rival, $this->rival] = [$this->rival, null];
                    $rival();
                }

                return parent::hasPermission($userId, $permissionKey, $tenantId);
            }
        };

        $late = (new PurchaseOrderService($permissions))->receive($this->ownerId, $this->tenantId, $po['uuid'], [$this->products['A'] => '40']);
        $this->assertFalse($late['ok']);
        $this->assertSame('50.000', $this->stockOf('A'));
    }

    public function testReceiveReleasesClaimWhenStockPostingThrows(): void
    {
        $svc = new PurchaseOrderService();
        $po  = $svc->create($this->ownerId, $this->tenantId, $this->warehouseId, [['product_id' => $this->products['A'], 'qty' => 40]]);

        // Panggilan pertama dari receive(), kedua dari StockService::post().
        $permissions = new class () extends PermissionService {
            private int $calls = 0;

            public function hasPermission(int $userId, string $permissionKey, ?int $tenantId = null): bool
            {
                if (++$this->calls > 1) {
                    throw new \RuntimeException('Database terputus');
                }

                return parent::hasPermission($userId, $permissionKey, $tenantId);
            }
        };

        try {
            (new PurchaseOrderService($permissions))->receive($this->ownerId, $this->tenantId, $po['uuid'], [$this->products['A'] => '40']);
            $this->fail('Exception harus diteruskan.');
        } catch (\RuntimeException $e) {
            $this->assertSame('Database terputus', $e->getMessage());
        }

        $retry = $svc->receive($this->ownerId, $this->tenantId, $po['uuid'], [$this->products['A'] => '40']);
        $this->assertTrue($retry['ok'], (string) ($retry['error'] ?? ''));
        $this->assertSame('50.000', $this->stockOf('A'));
    }

    public function testProposalCanOnlyBeClaimedOnce(): void
    {
        (new AgentBriefingService(null, false))->run($this->tenantId, 'manual');
        $proposals = new AgentProposalService();
        $id        = (int) $this->db->table('agent_proposals')->where('tenant_id', $this->tenantId)->where('kind', 'restock')->get()->getRowArray()['id'];

        $claim = self::getPrivateMethodInvoker($proposals, 'claimDecided');
        $this->assertTrue($claim($this->tenantId, $id, $this->ownerId, AgentProposalService::STATUS_APPROVED, '', null));
        $this->assertFalse($claim($this->tenantId, $id, $this->ownerId, AgentProposalService::STATUS_APPROVED, '', null));
    }

    public function testAiDraftCanOnlyBeConfirmedOnce(): void
    {
        $draft = (new AiToolRegistry())->execute('prepare_stock_transaction', [
            'type'         => 'in',
            'warehouse_id' => $this->warehouseId,
            'items'        => [['product_id' => $this->products['A'], 'product_name' => 'Produk A', 'qty' => 5]],
        ], $this->ownerId, $this->tenantId, UserRole::OWNER);
        $token   = (string) $draft['pending_action']['token'];
        $actions = new AiActionService();

        $this->assertTrue($actions->resolve($this->ownerId, $this->tenantId, $token, 'confirm')['ok']);
        $this->assertFalse($actions->resolve($this->ownerId, $this->tenantId, $token, 'confirm')['ok']);
        $this->assertSame('15.000', $this->stockOf('A'));
    }

    public function testArchiveRejectedWhilePurchaseOrderIsOpen(): void
    {
        $this->db->table('warehouse_stocks')->where('tenant_id', $this->tenantId)->update(['quantity' => 0]);
        $svc = new PurchaseOrderService();
        $po  = $svc->create($this->ownerId, $this->tenantId, $this->warehouseId, [['product_id' => $this->products['A'], 'qty' => 5]]);

        $products   = new \App\Libraries\ProductService();
        $warehouses = new \App\Libraries\WarehouseService();
        $this->assertSame(lang('Catalog.productArchiveHasOpenOrder'), $products->archive($this->products['A'], $this->ownerId)['error'] ?? null);
        $this->assertSame(lang('Catalog.warehouseArchiveHasOpenOrder'), $warehouses->archive($this->warehouseId, $this->ownerId)['error'] ?? null);
        $this->assertTrue($products->archive($this->products['B'], $this->ownerId)['ok'], 'Produk tanpa pesanan terbuka tetap bisa diarsipkan.');

        $svc->cancel($this->ownerId, $this->tenantId, $po['uuid']);
        $this->assertTrue($products->archive($this->products['A'], $this->ownerId)['ok']);
        $this->assertTrue($warehouses->archive($this->warehouseId, $this->ownerId)['ok']);
    }

    public function testAnomalyCatchesBackdatedOutAndAdjustment(): void
    {
        // Dicatat hari ini tetapi tanggalnya dimundurkan 10 hari.
        $out = (new StockService())->post($this->ownerId, 'out', $this->warehouseId, [['product_id' => $this->products['C'], 'quantity' => '50']], [
            'transaction_date' => (new DateTimeImmutable('today', new DateTimeZone('Asia/Jakarta')))->modify('-10 days')->format('Y-m-d'),
        ], $this->tenantId);
        $this->assertTrue($out['ok'], (string) ($out['error'] ?? ''));
        $adj = (new StockService())->post($this->ownerId, 'adjustment', $this->warehouseId, [['product_id' => $this->products['C'], 'counted_qty' => '7']], ['reason' => 'stock_opname'], $this->tenantId);
        $this->assertTrue($adj['ok'], (string) ($adj['error'] ?? ''));

        (new AgentBriefingService(null, false))->run($this->tenantId, 'manual');
        $anomalies = array_filter((new AgentProposalService())->listPending($this->tenantId), static fn (array $p): bool => $p['kind'] === 'anomaly');
        $numbers   = array_map(static fn (array $p): string => $p['payload']['transaction_no'], array_values($anomalies));
        sort($numbers);
        $this->assertSame([$adj['transaction_no'], $out['transaction_no']], $numbers);
    }

    public function testOfficeStateHidesProposalsFromWarehouseAdmin(): void
    {
        (new AgentBriefingService(null, false))->run($this->tenantId, 'manual');

        $state = function (int $userId, string $role): array {
            session()->set(['auth_user_id' => $userId, 'auth_role' => $role]);
            $ctrl = new \App\Controllers\AiAgentController();
            $ctrl->initController(Services::request(null, false), Services::response(null, false), Services::logger());

            return json_decode((string) $ctrl->officeState()->getBody(), true);
        };

        $owner = $state($this->ownerId, UserRole::OWNER);
        $this->assertGreaterThan(0, $owner['pending_counts']['total']);
        $this->assertNotEmpty($owner['recent_events']);

        $admin = $state($this->adminId, UserRole::WAREHOUSE_ADMIN);
        $this->assertTrue($admin['ok']);
        $this->assertSame(0, $admin['pending_counts']['total']);
        $this->assertNull($admin['last_run']);
        $this->assertSame([], $admin['recent_events']);
    }
}
