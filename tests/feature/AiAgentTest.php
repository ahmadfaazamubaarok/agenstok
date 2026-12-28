<?php

namespace Tests\Feature;

use App\Enums\TenantStatus;
use App\Enums\UserRole;
use App\Libraries\AgentSettingsService;
use App\Libraries\AiActionService;
use App\Libraries\AiChatHistoryService;
use App\Libraries\AiToolRegistry;
use App\Libraries\GeminiAgentService;
use App\Libraries\PermissionService;
use App\Libraries\TenantContext;
use App\Libraries\TenantGeminiKey;
use App\Libraries\WhatsAppAgentService;
use App\Libraries\WhatsAppGateway;
use Closure;
use ReflectionMethod;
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
        AgentSettingsService::clearCache();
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

    public function testGeminiKeyIsEncryptedAndScopedToTenant(): void
    {
        $config = config(\Config\Encryption::class);
        $original = $config->key;
        $config->key = random_bytes(32);
        $prevPlatformKey = getenv('GEMINI_API_KEY');
        putenv('GEMINI_API_KEY=');
        unset($_ENV['GEMINI_API_KEY'], $_SERVER['GEMINI_API_KEY']);
        \App\Libraries\AgentSettingsService::clearCache();

        try {
            $key = 'fake-key-for-tenant-test';
            $this->assertTrue(TenantGeminiKey::save($this->tenantId, $key));
            $row = $this->db->table('tenant_gemini_keys')->get()->getRowArray();
            $this->assertStringNotContainsString($key, base64_decode($row['ciphertext']));
            $this->assertSame($key, TenantGeminiKey::read($this->tenantId));
            $this->assertTrue(GeminiAgentService::forTenant($this->tenantId)->isConfigured());
            $this->assertSame('own', GeminiAgentService::keySourceForTenant($this->tenantId));
            $this->assertFalse(GeminiAgentService::forTenant($this->tenantId + 1)->isConfigured());

            // Ketika key platform tersedia dan mode default 'platform', tenant lain memakai key platform.
            putenv('GEMINI_API_KEY=fake-platform-key');
            $_ENV['GEMINI_API_KEY'] = 'fake-platform-key';
            $this->assertSame('platform', GeminiAgentService::keySourceForTenant($this->tenantId + 1));
            $this->assertTrue(GeminiAgentService::forTenant($this->tenantId + 1)->isConfigured());

            // Owner dapat memilih eksplisit memakai key sendiri.
            (new \App\Libraries\AgentSettingsService())->setGeminiMode(
                $this->tenantId,
                $this->ownerId,
                \App\Libraries\AgentSettingsService::GEMINI_MODE_OWN
            );
            $this->assertSame('own', GeminiAgentService::keySourceForTenant($this->tenantId));

            $this->assertTrue(TenantGeminiKey::save($this->tenantId, 'replacement'));
            $this->assertSame('replacement', TenantGeminiKey::read($this->tenantId));
            $this->assertTrue(TenantGeminiKey::remove($this->tenantId));
            $this->assertFalse(TenantGeminiKey::exists($this->tenantId));
            $this->assertSame('none', GeminiAgentService::keySourceForTenant($this->tenantId));
        } finally {
            $config->key = $original;
            if ($prevPlatformKey === false) {
                putenv('GEMINI_API_KEY');
                unset($_ENV['GEMINI_API_KEY'], $_SERVER['GEMINI_API_KEY']);
            } else {
                putenv('GEMINI_API_KEY=' . $prevPlatformKey);
                $_ENV['GEMINI_API_KEY'] = $prevPlatformKey;
            }
            \App\Libraries\AgentSettingsService::clearCache();
        }
    }

    public function testChatReturnsErrorWhenApiKeyMissing(): void
    {
        $cfg               = new AiAgent();
        $cfg->geminiApiKey = '';

        $agent  = new GeminiAgentService($cfg);
        $result = $agent->chat($this->ownerId, $this->tenantId, UserRole::OWNER, 'Toko Agenstok', 'Cek stok');

        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('API key Gemini', (string) ($result['error'] ?? ''));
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
                $this->callback(static fn (string $url): bool => ! str_contains($url, 'fake-test-key') && ! str_contains($url, '?key=')),
                $this->callback(function (array $opts): bool {
                    $body = (string) ($opts['body'] ?? '');
                    // API key harus di header, bukan di URL.
                    if (($opts['headers']['x-goog-api-key'] ?? null) !== 'fake-test-key') {
                        return false;
                    }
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

        // Jejak agen: satu langkah tool calling yang berhasil, dengan label yang bisa dibaca pengguna.
        $this->assertCount(1, $result['steps']);
        $step = $result['steps'][0];
        $this->assertSame(1, $step['round']);
        $this->assertSame('get_accessible_warehouses', $step['tool']);
        $this->assertSame('ok', $step['status']);
        $this->assertSame('Mengambil daftar gudang yang bisa diakses', $step['label']);
    }

    public function testChatWithImageSendsInlineDataAndSpeechReturnsPcm(): void
    {
        $cfg               = new AiAgent();
        $cfg->geminiApiKey = 'fake-test-key';

        $respChat = new Response(Services::app());
        $respChat->setStatusCode(200);
        $respChat->setBody((string) json_encode([
            'candidates' => [[
                'content' => ['role' => 'model', 'parts' => [['functionCall' => ['name' => 'clarify_receipt', 'args' => ['question' => '10 pcs Kopi, gudang mana?']]]]],
            ]],
        ]));

        $respTts = new Response(Services::app());
        $respTts->setStatusCode(200);
        $respTts->setBody((string) json_encode([
            'candidates' => [[
                'content' => ['role' => 'model', 'parts' => [[
                    'inlineData' => ['mimeType' => 'audio/L16;codec=pcm;rate=24000', 'data' => base64_encode('pcm-bytes')],
                ]]],
            ]],
        ]));

        $bodies = [];
        $mockHttp = $this->createMock(CURLRequest::class);
        $mockHttp->expects($this->exactly(2))
            ->method('request')
            ->willReturnCallback(function (string $method, string $url, array $opts) use (&$bodies, $respChat, $respTts) {
                $bodies[] = ['url' => $url, 'body' => (string) ($opts['body'] ?? '')];

                return str_contains($url, 'tts') ? $respTts : $respChat;
            });

        $agent  = new GeminiAgentService($cfg, new AiToolRegistry(), $mockHttp);
        $result = $agent->chat(
            $this->ownerId,
            $this->tenantId,
            UserRole::OWNER,
            'Toko Agenstok',
            'Baca nota ini',
            [],
            'whatsapp',
            ['allow_plan' => false, 'image' => ['base64' => base64_encode('jpeg-bytes'), 'mime_type' => 'image/jpeg']]
        );

        $this->assertTrue($result['ok']);
        $this->assertStringContainsString('gudang mana?', $result['reply']);
        $this->assertSame([], $result['pending_actions']);
        $payload = json_decode($bodies[0]['body'], true);
        $this->assertSame('ANY', $payload['toolConfig']['functionCallingConfig']['mode']);
        $this->assertNotContains('prepare_create_product', array_column($payload['tools'][0]['functionDeclarations'], 'name'));
        $this->assertStringContainsString('"inlineData"', $bodies[0]['body']);
        $this->assertStringContainsString('image\/jpeg', $bodies[0]['body']);
        $this->assertStringContainsString(base64_encode('jpeg-bytes'), $bodies[0]['body']);

        $speech = $agent->synthesizeSpeech('Stok kopi tersisa sepuluh.');
        $this->assertSame(base64_encode('pcm-bytes'), $speech['base64'] ?? null);
        $this->assertSame('audio/pcm;rate=24000', $speech['mime_type'] ?? null);
        $this->assertStringContainsString('"responseModalities":["AUDIO"]', $bodies[1]['body']);
    }

    public function testStepsTraceMarksDraftAndDeniedTools(): void
    {
        $cfg               = new AiAgent();
        $cfg->geminiApiKey = 'fake-test-key';

        $makeResponse = static function (array $parts): Response {
            $resp = new Response(Services::app());
            $resp->setStatusCode(200);
            $resp->setBody((string) json_encode([
                'candidates' => [['content' => ['role' => 'model', 'parts' => $parts]]],
            ]));

            return $resp;
        };

        $resp1 = $makeResponse([
            ['functionCall' => [
                'name' => 'prepare_create_category',
                'args' => ['name' => 'Minuman Dingin'],
            ]],
            ['functionCall' => [
                'name' => 'get_low_stock_report',
                'args' => new \stdClass(),
            ]],
        ]);
        $resp2 = $makeResponse([['text' => 'Draft kategori siap, silakan konfirmasi.']]);

        $mockHttp = $this->createMock(CURLRequest::class);
        $mockHttp->method('request')->willReturnOnConsecutiveCalls($resp1, $resp2);

        // Admin gudang: kedua tool ditolak (bukan Owner, tanpa izin report.view)
        // dan alasannya ikut tercatat di jejak agen.
        $agent  = new GeminiAgentService($cfg, new AiToolRegistry(), $mockHttp);
        $result = $agent->chat($this->adminId, $this->tenantId, UserRole::WAREHOUSE_ADMIN, 'Toko Agenstok', 'Tambah kategori dan cek stok menipis');

        $this->assertTrue($result['ok']);
        $this->assertCount(2, $result['steps']);
        $this->assertSame('error', $result['steps'][0]['status']);
        $this->assertSame('error', $result['steps'][1]['status']);
        $this->assertNotSame('', $result['steps'][1]['note']);

        // Owner: prepare_create_category menghasilkan draft yang menunggu persetujuan.
        $mockHttp2 = $this->createMock(CURLRequest::class);
        $mockHttp2->method('request')->willReturnOnConsecutiveCalls(
            $makeResponse([['functionCall' => ['name' => 'prepare_create_category', 'args' => ['name' => 'Minuman Dingin']]]]),
            $makeResponse([['text' => 'Draft kategori siap, silakan konfirmasi.']])
        );
        $ownerAgent  = new GeminiAgentService($cfg, new AiToolRegistry(), $mockHttp2);
        $ownerResult = $ownerAgent->chat($this->ownerId, $this->tenantId, UserRole::OWNER, 'Toko Agenstok', 'Tambah kategori Minuman Dingin');

        $this->assertTrue($ownerResult['ok']);
        $this->assertSame('draft', $ownerResult['steps'][0]['status']);
        $this->assertSame(['name: Minuman Dingin'], $ownerResult['steps'][0]['args']);
        $this->assertCount(1, $ownerResult['pending_actions']);
    }

    public function testTraceStepStatusUpdatesAfterDecisionAndExpires(): void
    {
        $history = new AiChatHistoryService();
        $session = $history->createSession($this->ownerId, $this->tenantId, 'web');
        $sid     = (int) $session['id'];

        $tokenA = str_repeat('a', 32);
        $tokenB = str_repeat('b', 32);
        $history->appendMessage($sid, $this->tenantId, 'model', 'Draft siap.', [
            'steps' => [
                ['round' => 1, 'tool' => 'prepare_stock_transaction', 'label' => 'Draft A', 'args' => [], 'status' => 'draft', 'note' => 'Menunggu persetujuan Anda', 'action_token' => $tokenA],
                ['round' => 1, 'tool' => 'prepare_stock_transaction', 'label' => 'Draft B', 'args' => [], 'status' => 'draft', 'note' => 'Menunggu persetujuan Anda', 'action_token' => $tokenB],
            ],
        ]);

        // Konfirmasi draft A: hanya langkah A yang berubah.
        $this->assertTrue($history->updateStepStatus($sid, $this->tenantId, $tokenA, 'confirmed', 'Disetujui dan dijalankan'));
        $this->assertFalse($history->updateStepStatus($sid, $this->tenantId, str_repeat('c', 32), 'confirmed', 'x'));

        $steps = $history->getMessages($sid, $this->tenantId)[0]['meta']['steps'];
        $this->assertSame('confirmed', $steps[0]['status']);
        $this->assertSame('draft', $steps[1]['status']);
        $this->assertArrayNotHasKey('action_token', $steps[1], 'Token tidak boleh ikut terkirim saat riwayat dibuka ulang.');

        // Draft B yang tidak pernah diputuskan ditandai kedaluwarsa setelah lewat 5 menit.
        $this->db->table('ai_chat_messages')
            ->where('session_id', $sid)
            ->update(['created_at' => gmdate('Y-m-d H:i:s', time() - AiActionService::TTL_SECONDS - 60)]);

        $steps = $history->getMessages($sid, $this->tenantId)[0]['meta']['steps'];
        $this->assertSame('confirmed', $steps[0]['status']);
        $this->assertSame('expired', $steps[1]['status']);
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

        $cfg = new AiAgent();
        $cfg->geminiApiKey = 'fake-test-key';
        $call = ['name' => 'prepare_stock_transaction', 'args' => [
            'type'         => 'in',
            'warehouse_id' => $warehouseId,
            'items'        => [['product_id' => $productId, 'product_name' => 'Kopi Arabika', 'qty' => 15]],
        ]];
        $response = static function (array $part): Response {
            $res = new Response(Services::app());
            $res->setStatusCode(200);
            $res->setBody(json_encode(['candidates' => [['content' => ['role' => 'model', 'parts' => [$part]]]]]));

            return $res;
        };
        $http = $this->createMock(CURLRequest::class);
        $http->expects($this->exactly(2))->method('request')->willReturn(
            $response(['functionCall' => ['name' => 'get_accessible_warehouses']]),
            $response(['functionCall' => $call])
        );
        $agent = new GeminiAgentService($cfg, new AiToolRegistry(), $http);
        $result = $agent->chat($this->ownerId, $this->tenantId, UserRole::OWNER, 'Toko Agenstok',
            'Nota pembelian', [], 'whatsapp', ['image' => ['mime_type' => 'image/jpeg', 'base64' => base64_encode('jpeg-bytes')]]);

        $this->assertTrue($result['ok'], $result['error'] ?? '');
        $this->assertCount(1, $result['pending_actions']);
        $this->assertSame(0, $this->db->table('stock_transactions')->where('tenant_id', $this->tenantId)->countAllResults());
        $token = $result['pending_actions'][0]['token'];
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
        $this->assertSame($msgs[1]['content'], $svc->getRecentHistoryForGemini((int) $session['id'], $this->tenantId, 1)[0]['text']);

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

        // Kantor 3D memakai data gudang baru ini untuk membangun raknya tanpa muat ulang halaman.
        $this->assertSame('Gudang Baru AI', $whRes['meta']['warehouse']['name'] ?? null);
        $this->assertSame((int) $whRow['id'], $whRes['meta']['warehouse']['id'] ?? null);
    }

    public function testAgentProductDraftsAlwaysGetUniqueSku(): void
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

        // Produk lama yang diarsipkan tetap memegang SKU-nya.
        $this->db->table('products')->insert([
            'tenant_id'   => $this->tenantId,
            'sku'         => 'PRD-0001',
            'name'        => 'Teh Lama',
            'unit_id'     => $unitId,
            'archived_at' => $now,
            'created_at'  => $now,
            'updated_at'  => $now,
        ]);

        $registry  = new AiToolRegistry();
        $actionSvc = new AiActionService();
        $prepare   = fn (array $args): array => $registry->execute('prepare_create_product', $args + ['unit_id' => $unitId], $this->ownerId, $this->tenantId, UserRole::OWNER);

        // Beberapa draft sebelum ada yang dikonfirmasi tidak boleh mendapat SKU yang sama.
        $a = $prepare(['name' => 'Kopi Sachet']);
        $b = $prepare(['name' => 'Gula Pasir']);
        $this->assertSame('pending_confirmation', $a['status'] ?? '');
        $this->assertSame('pending_confirmation', $b['status'] ?? '');
        $this->assertSame('PRD-0002', $a['sku']);
        $this->assertSame('PRD-0003', $b['sku']);

        // SKU karangan agen yang bentrok dengan draft lain atau produk (arsip) ditolak dengan saran pengganti.
        $dupDraft = $prepare(['name' => 'Teh Celup', 'sku' => 'prd-0002']);
        $this->assertStringContainsString('sudah dipakai draft', (string) ($dupDraft['error'] ?? ''));
        $this->assertSame('PRD-0004', $dupDraft['suggested_sku'] ?? null);

        $dupProduct = $prepare(['name' => 'Teh Celup', 'sku' => 'PRD-0001']);
        $this->assertStringContainsString('Teh Lama', (string) ($dupProduct['error'] ?? ''));

        // Konfirmasi urutan terbalik: keduanya tersimpan dengan SKU berbeda.
        foreach ([$b, $a] as $draft) {
            $res = $actionSvc->resolve($this->ownerId, $this->tenantId, (string) $draft['pending_action']['token'], 'confirm');
            $this->assertTrue($res['ok'], (string) ($res['error'] ?? ''));
        }
        $skus = array_column($this->db->table('products')->where('tenant_id', $this->tenantId)->orderBy('sku')->get()->getResultArray(), 'sku');
        $this->assertSame(['PRD-0001', 'PRD-0002', 'PRD-0003'], $skus);

        // SKU otomatis yang keburu dipakai produk lain sebelum draft dikonfirmasi diganti SKU baru.
        $c = $prepare(['name' => 'Minyak Goreng']);
        $this->db->table('products')->insert([
            'tenant_id'  => $this->tenantId,
            'sku'        => (string) $c['sku'],
            'name'       => 'Dibuat Manual',
            'unit_id'    => $unitId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $res = $actionSvc->resolve($this->ownerId, $this->tenantId, (string) $c['pending_action']['token'], 'confirm');
        $this->assertTrue($res['ok'], (string) ($res['error'] ?? ''));
        $minyak = $this->db->table('products')->where('tenant_id', $this->tenantId)->where('name', 'Minyak Goreng')->get()->getRowArray();
        $this->assertNotSame($c['sku'], $minyak['sku']);
    }

    public function testWhatsAppFormatConversionAndPdfTool(): void
    {
        $fmt = new ReflectionMethod(WhatsAppAgentService::class, 'formatForWhatsApp');
        $fmt->setAccessible(true);
        $out = $fmt->invoke(null, "## Laporan **Stok**\n| Produk | Sisa |\n|---|---|\n| Kopi | 5 kg |\n- __Gula__ ~~habis~~\n[Detail](https://agenstok.my.id)");
        $this->assertStringContainsString('*Laporan Stok*', $out);
        $this->assertStringContainsString('Kopi, 5 kg', $out);
        $this->assertStringContainsString('- *Gula* ~habis~', $out);
        $this->assertStringNotContainsString('**', $out);
        $this->assertStringNotContainsString('##', $out);
        $this->assertStringNotContainsString('|', $out);

        $calls     = [];
        $transport = Closure::fromCallable(function (string $method, string $url, ?array $body) use (&$calls): array {
            $calls[] = [$method, $url, $body];

            return ['status' => 200, 'body' => json_encode(['ok' => true, 'id' => 'WA-PDF'])];
        });
        $registry = new AiToolRegistry(null, null, new WhatsAppGateway('http://gateway.test', 'rahasia', $transport));
        $names    = array_column($registry->getDeclarationsForUser($this->ownerId, $this->tenantId, UserRole::OWNER), 'name');
        $this->assertNotContains('send_whatsapp_file', $names, 'Tool berkas tidak muncul di luar WhatsApp.');

        $registry->setWhatsAppRecipient('6281200000001');
        $names = array_column($registry->getDeclarationsForUser($this->ownerId, $this->tenantId, UserRole::OWNER), 'name');
        $this->assertContains('send_whatsapp_file', $names);

        $res = $registry->execute('send_whatsapp_file', [
            'title'   => 'Laporan Stok',
            'content' => "Kopi Arabika: 5 kg\nGula Aren: 20 kg",
        ], $this->ownerId, $this->tenantId, UserRole::OWNER);
        $this->assertTrue($res['ok'] ?? false, json_encode($res));
        $this->assertStringEndsWith('/send-document', $calls[0][1]);
        $this->assertSame('laporan-stok.pdf', $calls[0][2]['file_name']);
        $this->assertStringStartsWith('%PDF', (string) base64_decode((string) $calls[0][2]['base64']));
    }

    public function testWhatsAppStockCardPdfUsesOfficialTemplate(): void
    {
        $now = gmdate('Y-m-d H:i:s');
        $this->db->table('units')->insert([
            'tenant_id'     => $this->tenantId,
            'name'          => 'liter',
            'allow_decimal' => 1,
            'created_at'    => $now,
            'updated_at'    => $now,
        ]);
        $unitId = (int) $this->db->insertID();
        $this->db->table('products')->insert([
            'tenant_id'      => $this->tenantId,
            'sku'            => 'SKU-RICE-MILK-1L',
            'name'           => 'Susu Beras / Rice Milk 1L',
            'unit_id'        => $unitId,
            'purchase_price' => 28000,
            'selling_price'  => 36000,
            'created_at'     => $now,
            'updated_at'     => $now,
        ]);
        $productId   = (int) $this->db->insertID();
        $warehouseId = (int) $this->db->table('warehouses')->where('tenant_id', $this->tenantId)->get()->getRowArray()['id'];

        $calls     = [];
        $transport = Closure::fromCallable(function (string $method, string $url, ?array $body) use (&$calls): array {
            $calls[] = [$method, $url, $body];

            return ['status' => 200, 'body' => json_encode(['ok' => true, 'id' => 'WA-KARTU'])];
        });
        $registry = new AiToolRegistry(null, null, new WhatsAppGateway('http://gateway.test', 'rahasia', $transport));

        $names = array_column($registry->getDeclarationsForUser($this->ownerId, $this->tenantId, UserRole::OWNER), 'name');
        $this->assertNotContains('send_stock_card_pdf', $names, 'Tool kartu stok tidak muncul di luar WhatsApp.');

        $registry->setWhatsAppRecipient('6281200000001');
        $names = array_column($registry->getDeclarationsForUser($this->ownerId, $this->tenantId, UserRole::OWNER), 'name');
        $this->assertContains('send_stock_card_pdf', $names);

        $res = $registry->execute('send_stock_card_pdf', [
            'warehouse_id' => $warehouseId,
            'product_id'   => $productId,
        ], $this->ownerId, $this->tenantId, UserRole::OWNER);
        $this->assertTrue($res['ok'] ?? false, json_encode($res));
        $this->assertSame('kartu-stok-SKU-RICE-MILK-1L.pdf', $res['file_name']);
        $this->assertStringEndsWith('/send-document', $calls[0][1]);
        $this->assertSame('kartu-stok-SKU-RICE-MILK-1L.pdf', $calls[0][2]['file_name']);
        $pdf = (string) base64_decode((string) $calls[0][2]['base64']);
        $this->assertStringStartsWith('%PDF', $pdf);
        // A4 landscape: lebar halaman lebih besar dari tinggi.
        $this->assertMatchesRegularExpression('/MediaBox \[0\.000 0\.000 841\.\d+ 595\.\d+\]/', $pdf);

        // Produk tenant lain / tidak ada harus ditolak, bukan terkirim.
        $res = $registry->execute('send_stock_card_pdf', [
            'warehouse_id' => $warehouseId,
            'product_id'   => 999999,
        ], $this->ownerId, $this->tenantId, UserRole::OWNER);
        $this->assertArrayHasKey('error', $res);
        $this->assertCount(1, $calls);
    }
}
