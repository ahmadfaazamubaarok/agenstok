<?php

namespace Tests\Feature;

use App\Enums\TenantStatus;
use App\Enums\UserRole;
use App\Libraries\AiActionService;
use App\Libraries\AiChatHistoryService;
use App\Libraries\AiToolRegistry;
use App\Libraries\GeminiAgentService;
use App\Libraries\PermissionService;
use App\Libraries\TenantContext;
use App\Models\TenantEntityModel;
use CodeIgniter\HTTP\CURLRequest;
use CodeIgniter\HTTP\Response;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use Config\AiAgent;
use Config\Services;

final class AiAgentTest extends CIUnitTestCase
{
    use DatabaseTestTrait;

    protected $migrate     = true;
    protected $migrateOnce = false;
    protected $refresh     = true;
    protected $namespace   = 'App';

    private int $tenantId;
    private int $ownerId;
    private int $adminId;

    protected function setUp(): void
    {
        parent::setUp();
        TenantContext::reset();
        PermissionService::clearCache();
        session()->destroy();
        Services::cache()->clean();

        $tenants        = new TenantEntityModel();
        $this->tenantId = (int) $tenants->insert([
            'name'      => 'Toko Agenstok',
            'subdomain' => 'agenstoktest',
            'status'    => TenantStatus::ACTIVE,
            'plan'      => 'trial',
        ], true);

        $tenant = $tenants->find($this->tenantId);
        TenantContext::setTenant($tenant, 'agenstoktest.localhost');

        $now = gmdate('Y-m-d H:i:s');
        $this->db->table('users')->insert([
            'tenant_id'            => $this->tenantId,
            'role'                 => UserRole::OWNER,
            'name'                 => 'Owner Test',
            'email'                => 'owner@test.local',
            'password_hash'        => password_hash('Secret123!', PASSWORD_DEFAULT),
            'must_change_password' => 0,
            'is_active'            => 1,
            'created_at'           => $now,
            'updated_at'           => $now,
        ]);
        $this->ownerId = (int) $this->db->insertID();

        $this->db->table('users')->insert([
            'tenant_id'            => $this->tenantId,
            'role'                 => UserRole::WAREHOUSE_ADMIN,
            'name'                 => 'Admin Gudang',
            'email'                => 'admin@test.local',
            'password_hash'        => password_hash('Secret123!', PASSWORD_DEFAULT),
            'must_change_password' => 0,
            'is_active'            => 1,
            'created_at'           => $now,
            'updated_at'           => $now,
        ]);
        $this->adminId = (int) $this->db->insertID();

        $this->db->table('warehouses')->insert([
            'tenant_id'  => $this->tenantId,
            'code'       => 'GDG-01',
            'name'       => 'Gudang Utama',
            'is_active'  => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function testChatReturnsErrorWhenApiKeyMissing(): void
    {
        $cfg               = new AiAgent();
        $cfg->geminiApiKey = '';

        $agent  = new GeminiAgentService($cfg);
        $result = $agent->chat($this->ownerId, $this->tenantId, UserRole::OWNER, 'Toko Agenstok', 'Cek stok');

        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('GEMINI_API_KEY', (string) ($result['error'] ?? ''));
    }

    public function testToolRegistryRespectsWarehouseAdminPermissions(): void
    {
        $registry = new AiToolRegistry();
        $names    = array_column($registry->getDeclarationsForUser($this->adminId, $this->tenantId), 'name');

        // Admin gudang tanpa permission report.view & stock.view hanya mendapat tool dasar.
        $this->assertContains('get_dashboard_summary', $names);
        $this->assertContains('get_accessible_warehouses', $names);
        $this->assertNotContains('get_low_stock_report', $names);
        $this->assertNotContains('check_stock_matrix', $names);

        $denied = $registry->execute('get_low_stock_report', [], $this->adminId, $this->tenantId);
        $this->assertArrayHasKey('error', $denied);
    }

    public function testGeminiFunctionCallingLoopReturnsFinalReply(): void
    {
        $cfg               = new AiAgent();
        $cfg->geminiApiKey = 'fake-test-key';

        $resp1 = new Response(Services::app());
        $resp1->setStatusCode(200);
        $resp1->setBody((string) json_encode([
            'candidates' => [[
                'content' => [
                    'role'  => 'model',
                    'parts' => [[
                        'functionCall' => [
                            'name' => 'get_accessible_warehouses',
                            'args' => new \stdClass(),
                        ],
                    ]],
                ],
            ]],
        ]));

        $resp2 = new Response(Services::app());
        $resp2->setStatusCode(200);
        $resp2->setBody((string) json_encode([
            'candidates' => [[
                'content' => [
                    'role'  => 'model',
                    'parts' => [[
                        'text' => 'Anda memiliki akses ke 1 gudang: Gudang Utama (GDG-01).',
                    ]],
                ],
            ]],
        ]));

        $mockHttp = $this->createMock(CURLRequest::class);
        $mockHttp->expects($this->exactly(2))
            ->method('request')
            ->with(
                'POST',
                $this->anything(),
                $this->callback(function (array $opts): bool {
                    $body = (string) ($opts['body'] ?? '');
                    // Pastikan args kosong selalu diserialisasi sebagai object {}, bukan array [].
                    return strpos($body, '"args":[]') === false;
                })
            )
            ->willReturnOnConsecutiveCalls($resp1, $resp2);

        $agent  = new GeminiAgentService($cfg, new AiToolRegistry(), $mockHttp);
        $result = $agent->chat($this->ownerId, $this->tenantId, UserRole::OWNER, 'Toko Agenstok', 'Gudang apa saja yang ada?');

        $this->assertTrue($result['ok']);
        $this->assertStringContainsString('Gudang Utama', (string) ($result['reply'] ?? ''));
        $this->assertSame(['get_accessible_warehouses'], $result['tools_used']);
    }

    public function testPrepareAndConfirmStockTransactionUpdatesStock(): void
    {
        $now = gmdate('Y-m-d H:i:s');
        $this->db->table('units')->insert([
            'tenant_id'     => $this->tenantId,
            'name'          => 'Pcs',
            'allow_decimal' => 0,
            'created_at'    => $now,
            'updated_at'    => $now,
        ]);
        $unitId = (int) $this->db->insertID();

        $this->db->table('products')->insert([
            'tenant_id'  => $this->tenantId,
            'sku'        => 'PRD-0001',
            'name'       => 'Kopi Arabika',
            'unit_id'    => $unitId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $productId = (int) $this->db->insertID();

        $wh = $this->db->table('warehouses')->where('tenant_id', $this->tenantId)->get()->getRowArray();
        $warehouseId = (int) $wh['id'];

        $registry = new AiToolRegistry();
        $draftRes = $registry->execute('prepare_stock_transaction', [
            'type'         => 'in',
            'warehouse_id' => $warehouseId,
            'notes'        => 'Via AI Agent',
            'items'        => [['product_id' => $productId, 'qty' => 15]],
        ], $this->ownerId, $this->tenantId, UserRole::OWNER);

        $this->assertSame('pending_confirmation', $draftRes['status'] ?? '');
        $token = (string) ($draftRes['pending_action']['token'] ?? '');
        $this->assertNotEmpty($token);

        $actionSvc  = new AiActionService();
        $confirmRes = $actionSvc->resolve($this->ownerId, $this->tenantId, $token, 'confirm');
        $this->assertTrue($confirmRes['ok'], (string) ($confirmRes['error'] ?? 'unknown error'));

        $stockRow = $this->db->table('warehouse_stocks')
            ->where('tenant_id', $this->tenantId)
            ->where('warehouse_id', $warehouseId)
            ->where('product_id', $productId)
            ->get()
            ->getRowArray();

        $this->assertNotNull($stockRow);
        $this->assertSame('15.000', (string) $stockRow['quantity']);

        // Token sekali pakai: tidak bisa dikonfirmasi ulang.
        $replayRes = $actionSvc->resolve($this->ownerId, $this->tenantId, $token, 'confirm');
        $this->assertFalse($replayRes['ok']);
    }

    public function testChatHistorySessionsLifecycleAndIsolation(): void
    {
        $svc     = new AiChatHistoryService();
        $session = $svc->createSession($this->ownerId, $this->tenantId, 'web');

        $this->assertSame('Percakapan Baru', $session['title']);

        $svc->appendMessage((int) $session['id'], $this->tenantId, 'user', 'Cek stok Kopi Arabika hari ini');
        $svc->appendMessage((int) $session['id'], $this->tenantId, 'model', 'Stok Kopi Arabika adalah 15 pcs.');

        // User lain (adminId) tidak boleh melihat sesi milik ownerId.
        $this->assertNull($svc->findSessionByUuid($this->adminId, $this->tenantId, (string) $session['uuid']));

        $loaded = $svc->findSessionByUuid($this->ownerId, $this->tenantId, (string) $session['uuid']);
        $this->assertNotNull($loaded);
        $this->assertSame('Cek stok Kopi Arabika hari ini', $loaded['title']);

        $msgs = $svc->getMessages((int) $session['id'], $this->tenantId);
        $this->assertCount(2, $msgs);

        $this->assertTrue($svc->deleteSession($this->ownerId, $this->tenantId, (string) $session['uuid']));
        $this->assertCount(0, $svc->getMessages((int) $session['id'], $this->tenantId));
    }

    public function testPrepareAndConfirmUpdateProductAndCreateWarehouse(): void
    {
        $now = gmdate('Y-m-d H:i:s');
        $this->db->table('units')->insert([
            'tenant_id'     => $this->tenantId,
            'name'          => 'Pcs',
            'allow_decimal' => 0,
            'created_at'    => $now,
            'updated_at'    => $now,
        ]);
        $unitId = (int) $this->db->insertID();

        $this->db->table('products')->insert([
            'tenant_id'  => $this->tenantId,
            'sku'        => 'PRD-0002',
            'name'       => 'jeruk',
            'unit_id'    => $unitId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $productId = (int) $this->db->insertID();

        $registry  = new AiToolRegistry();
        $actionSvc = new AiActionService();

        $editDraft = $registry->execute('prepare_update_product', [
            'product_id' => $productId,
            'name'       => 'Jeruk',
        ], $this->ownerId, $this->tenantId, UserRole::OWNER);

        $this->assertSame('pending_confirmation', $editDraft['status'] ?? '');
        $editRes = $actionSvc->resolve($this->ownerId, $this->tenantId, (string) $editDraft['pending_action']['token'], 'confirm');
        $this->assertTrue($editRes['ok'], (string) ($editRes['error'] ?? ''));

        $updatedProd = $this->db->table('products')->where('id', $productId)->get()->getRowArray();
        $this->assertSame('Jeruk', $updatedProd['name']);

        $whDraft = $registry->execute('prepare_create_warehouse', [
            'name' => 'Gudang Baru AI',
        ], $this->ownerId, $this->tenantId, UserRole::OWNER);

        $this->assertSame('pending_confirmation', $whDraft['status'] ?? '');
        $whRes = $actionSvc->resolve($this->ownerId, $this->tenantId, (string) $whDraft['pending_action']['token'], 'confirm');
        $this->assertTrue($whRes['ok'], (string) ($whRes['error'] ?? ''));

        $whRow = $this->db->table('warehouses')->where('tenant_id', $this->tenantId)->where('name', 'Gudang Baru AI')->get()->getRowArray();
        $this->assertNotNull($whRow);
    }
}
