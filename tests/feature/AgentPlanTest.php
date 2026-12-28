<?php

namespace Tests\Feature;

use App\Enums\TenantStatus;
use App\Enums\UserRole;
use App\Libraries\AgentPlanService;
use App\Libraries\AgentSettingsService;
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

/**
 * Tahap 3: rencana kerja bertahap agen (task decomposition + approval gate).
 */
final class AgentPlanTest extends CIUnitTestCase
{
    use DatabaseTestTrait;

    protected $migrate     = true;
    protected $migrateOnce = false;
    protected $refresh     = true;
    protected $namespace   = 'App';

    private int $tenantId;
    private int $ownerId;
    private int $otherOwnerId;

    protected function setUp(): void
    {
        parent::setUp();
        TenantContext::reset();
        PermissionService::clearCache();
        AgentSettingsService::clearCache();
        Services::cache()->clean();

        $tenants        = new TenantEntityModel();
        $this->tenantId = (int) $tenants->insert([
            'name'      => 'Toko Rencana',
            'subdomain' => 'rencanatest',
            'status'    => TenantStatus::ACTIVE,
            'plan'      => 'trial',
        ], true);
        TenantContext::setTenant($tenants->find($this->tenantId), 'rencanatest.localhost');

        $now = gmdate('Y-m-d H:i:s');
        foreach (['owner@rencana.test', 'owner2@rencana.test'] as $i => $email) {
            $this->db->table('users')->insert([
                'tenant_id'            => $this->tenantId,
                'role'                 => UserRole::OWNER,
                'name'                 => 'Owner ' . $i,
                'email'                => $email,
                'password_hash'        => password_hash('Secret123!', PASSWORD_DEFAULT),
                'must_change_password' => 0,
                'is_active'            => 1,
                'created_at'           => $now,
                'updated_at'           => $now,
            ]);
            if ($i === 0) {
                $this->ownerId = (int) $this->db->insertID();
            } else {
                $this->otherOwnerId = (int) $this->db->insertID();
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
    }

    /**
     * @param list<array<string, mixed>> $parts
     */
    private function geminiResponse(array $parts): Response
    {
        $resp = new Response(Services::app());
        $resp->setStatusCode(200);
        $resp->setBody((string) json_encode([
            'candidates' => [['content' => ['role' => 'model', 'parts' => $parts]]],
        ]));

        return $resp;
    }

    /**
     * @param list<Response> $responses
     * @param list<string>   $bodies    Diisi body request yang dikirim ke Gemini.
     */
    private function agentWith(array $responses, array &$bodies = []): GeminiAgentService
    {
        $cfg               = new AiAgent();
        $cfg->geminiApiKey = 'fake-test-key';

        $mock = $this->createMock(CURLRequest::class);
        $mock->method('request')->willReturnCallback(function (string $method, string $url, array $opts) use (&$responses, &$bodies): Response {
            $bodies[] = (string) ($opts['body'] ?? '');

            return array_shift($responses);
        });

        return new GeminiAgentService($cfg, new AiToolRegistry(), $mock);
    }

    private function threeStepPlan(?int $sessionId = null): array
    {
        return (new AgentPlanService())->create($this->tenantId, $this->ownerId, $sessionId, 'Siapkan stok bulan depan', [
            ['title' => 'Cek stok gudang', 'instruction' => 'Cek stok semua produk di Gudang Utama.'],
            ['title' => 'Hitung kebutuhan', 'instruction' => 'Hitung kebutuhan 30 hari.'],
            ['title' => 'Siapkan kategori baru', 'instruction' => 'Siapkan draft kategori Musiman.'],
        ], 'Tolong siapkan stok untuk bulan depan');
    }

    public function testAgentProposesPlanInsteadOfWorkingDirectly(): void
    {
        $bodies = [];
        $agent  = $this->agentWith([
            $this->geminiResponse([
                ['text' => 'Ini butuh beberapa langkah.'],
                ['functionCall' => ['name' => 'propose_plan', 'args' => [
                    'goal'  => 'Siapkan stok cabang untuk bulan depan',
                    'steps' => [
                        ['title' => 'Cek stok cabang', 'instruction' => 'Cek stok Gudang Cabang'],
                        ['title' => 'Hitung kebutuhan', 'instruction' => 'Hitung kebutuhan 30 hari'],
                        ['title' => 'Siapkan pesanan', 'instruction' => 'Siapkan draft restock'],
                    ],
                ]]],
            ]),
        ], $bodies);

        $result = $agent->chat($this->ownerId, $this->tenantId, UserRole::OWNER, 'Toko Rencana', 'Siapkan stok cabang bulan depan');

        $this->assertTrue($result['ok']);
        $this->assertSame('Siapkan stok cabang untuk bulan depan', $result['plan']['goal']);
        $this->assertCount(3, $result['plan']['steps']);
        $this->assertSame('Ini butuh beberapa langkah.', $result['reply']);
        $this->assertSame('propose_plan', $result['steps'][0]['tool']);
        $this->assertSame([], $result['pending_actions']);

        // Hanya satu panggilan Gemini: rencana dikembalikan ke pengguna sebelum dikerjakan.
        $this->assertCount(1, $bodies);
        $this->assertStringContainsString('"name":"propose_plan"', $bodies[0]);
        $this->assertStringContainsString('RENCANA DULU', $bodies[0]);
    }

    public function testInvalidPlanIsReturnedToModelAsError(): void
    {
        $bodies = [];
        $agent  = $this->agentWith([
            $this->geminiResponse([['functionCall' => ['name' => 'propose_plan', 'args' => [
                'goal'  => 'Cek stok',
                'steps' => [['title' => 'Cek stok', 'instruction' => 'cek']],
            ]]]]),
            $this->geminiResponse([['text' => 'Stok aman.']]),
        ], $bodies);

        $result = $agent->chat($this->ownerId, $this->tenantId, UserRole::OWNER, 'Toko Rencana', 'Cek stok');

        $this->assertTrue($result['ok']);
        $this->assertArrayNotHasKey('plan', $result);
        $this->assertSame('error', $result['steps'][0]['status']);
        $this->assertStringContainsString('minimal 2 langkah', $result['steps'][0]['note']);

        $tooMany = AgentPlanService::normalizeProposal(['goal' => 'x', 'steps' => array_fill(0, 7, ['title' => 'a', 'instruction' => 'b'])]);
        $this->assertFalse($tooMany['ok']);
        $this->assertFalse(AgentPlanService::normalizeProposal(['goal' => '', 'steps' => []])['ok']);
    }

    public function testPlanLifecycleWithSkippedStepAndApprovalGate(): void
    {
        $history = new AiChatHistoryService();
        $session = $history->createSession($this->ownerId, $this->tenantId, 'web');
        $svc     = new AgentPlanService();
        $plan    = $this->threeStepPlan((int) $session['id']);

        $this->assertSame('proposed', $plan['status']);

        // Belum disetujui: tidak boleh dijalankan.
        $blocked = $svc->runNextStep($plan, $this->agentWith([]), UserRole::OWNER, 'Toko Rencana');
        $this->assertFalse($blocked['ok']);

        // Semua langkah dicoret: ditolak.
        $this->assertFalse($svc->approve($plan, [0, 1, 2])['ok']);

        // Setujui dengan melewati langkah 2.
        $approved = $svc->approve($plan, [1]);
        $this->assertTrue($approved['ok']);
        $plan = $approved['plan'];
        $this->assertSame('running', $plan['status']);
        $this->assertSame('skipped', $plan['steps'][1]['status']);
        $this->assertFalse($svc->approve($plan, [])['ok'], 'Rencana yang sudah disetujui tidak bisa disetujui ulang.');

        // Langkah 1: hanya membaca data.
        $bodies = [];
        $agent  = $this->agentWith([
            $this->geminiResponse([['functionCall' => ['name' => 'get_accessible_warehouses', 'args' => new \stdClass()]]]),
            $this->geminiResponse([['text' => "Ada 1 gudang: Gudang Utama.\n- Stok aman"]]),
        ], $bodies);
        $res = $svc->runNextStep($plan, $agent, UserRole::OWNER, 'Toko Rencana');

        $this->assertTrue($res['ok']);
        $this->assertSame(0, $res['ran_index']);
        $this->assertSame('done', $res['plan']['steps'][0]['status']);
        $this->assertStringContainsString("Gudang Utama.\n- Stok aman", $res['plan']['steps'][0]['result']);
        $this->assertSame('get_accessible_warehouses', $res['plan']['steps'][0]['trace'][0]['tool']);
        $this->assertSame(['done' => 1, 'total' => 2], $res['plan']['progress']);
        // Saat menjalankan langkah, agen diberi konteks rencana dan tidak boleh membuat rencana baru.
        $this->assertStringContainsString('RENCANA KERJA', $bodies[0]);
        $this->assertStringContainsString('HANYA langkah 1 dari 3', $bodies[0]);
        $this->assertStringNotContainsString('"name":"propose_plan"', $bodies[0]);

        // Langkah 3 (langkah 2 dilewati): menyiapkan draft → rencana berhenti menunggu persetujuan.
        $plan   = $svc->findByUuid($this->tenantId, $this->ownerId, $plan['uuid']);
        $bodies = [];
        $agent  = $this->agentWith([
            $this->geminiResponse([['functionCall' => ['name' => 'prepare_create_category', 'args' => ['name' => 'Musiman']]]]),
            $this->geminiResponse([['text' => 'Draft kategori Musiman siap.']]),
        ], $bodies);
        $res = $svc->runNextStep($plan, $agent, UserRole::OWNER, 'Toko Rencana');

        $this->assertSame(2, $res['ran_index']);
        $this->assertSame('waiting', $res['plan']['status']);
        $this->assertSame('awaiting_approval', $res['plan']['steps'][2]['status']);
        $this->assertCount(1, $res['plan']['steps'][2]['pending_actions']);
        $this->assertStringContainsString('Hasil langkah 1', $bodies[0], 'Hasil langkah sebelumnya ikut jadi konteks.');
        $token = (string) $res['plan']['steps'][2]['pending_actions'][0]['token'];

        // Selama menunggu, langkah berikutnya tidak dijalankan.
        $plan    = $svc->findByUuid($this->tenantId, $this->ownerId, $plan['uuid']);
        $waiting = $svc->runNextStep($plan, $this->agentWith([]), UserRole::OWNER, 'Toko Rencana');
        $this->assertTrue($waiting['ok']);
        $this->assertNull($waiting['ran_index']);
        $this->assertSame('waiting', $waiting['plan']['status']);

        // Pengguna menyetujui draft lewat jalur konfirmasi biasa.
        $confirm = (new AiActionService())->resolve($this->ownerId, $this->tenantId, $token, 'confirm');
        $this->assertTrue($confirm['ok']);
        $svc->onActionResolved($this->tenantId, $this->ownerId, $token, 'confirmed', 'Disetujui');
        $this->assertSame(1, $this->db->table('categories')->where('tenant_id', $this->tenantId)->where('name', 'Musiman')->countAllResults());

        $plan = $svc->findByUuid($this->tenantId, $this->ownerId, $plan['uuid']);
        $this->assertSame('running', $plan['status']);
        $this->assertSame('done', $plan['steps'][2]['status']);

        // Tidak ada langkah tersisa: rencana selesai dan ringkasannya masuk riwayat chat.
        $final = $svc->runNextStep($plan, $this->agentWith([]), UserRole::OWNER, 'Toko Rencana');
        $this->assertSame('done', $final['plan']['status']);
        $this->assertSame('confirmed', $final['plan']['steps'][2]['outcomes'][0]['outcome']);

        $messages = $history->getMessages((int) $session['id'], $this->tenantId);
        $this->assertStringContainsString('Siapkan stok bulan depan', (string) end($messages)['content']);

        $types = array_column($this->db->table('agent_events')->where('tenant_id', $this->tenantId)->get()->getResultArray(), 'event_type');
        $this->assertContains('plan.proposed', $types);
        $this->assertContains('plan.approved', $types);
        $this->assertContains('plan.completed', $types);
    }

    public function testNextStepReceivesQuantitiesTheUserApproved(): void
    {
        $svc  = new AgentPlanService();
        $plan = $svc->approve($this->threeStepPlan(), [])['plan'];
        $res  = $svc->runNextStep($plan, $this->agentWith([
            $this->geminiResponse([['functionCall' => ['name' => 'prepare_create_category', 'args' => ['name' => 'Kopi']]]]),
            $this->geminiResponse([['text' => 'Draft 36,13 kg siap.']]),
        ]), UserRole::OWNER, 'Toko Rencana');
        $token = (string) $res['plan']['steps'][0]['pending_actions'][0]['token'];
        // Catatan lebih dari 200 karakter: jumlah final di ujungnya tidak boleh terpotong.
        $svc->onActionResolved($this->tenantId, $this->ownerId, $token, 'confirmed', str_repeat('x', 250) . ' Arabika 40 kg');

        $bodies = [];
        $plan   = $svc->findByUuid($this->tenantId, $this->ownerId, $plan['uuid']);
        $svc->runNextStep($plan, $this->agentWith([$this->geminiResponse([['text' => 'Selesai.']])], $bodies), UserRole::OWNER, 'Toko Rencana');

        $this->assertStringContainsString('Arabika 40 kg', $bodies[0]);
    }

    public function testCancelledDraftSkipsStepAndFailedStepCanBeRetried(): void
    {
        $svc  = new AgentPlanService();
        $plan = $svc->approve($this->threeStepPlan(), [])['plan'];

        // Langkah 1 gagal karena Gemini error → rencana terhenti.
        $cfg               = new AiAgent();
        $cfg->geminiApiKey = '';
        $res = $svc->runNextStep($plan, new GeminiAgentService($cfg), UserRole::OWNER, 'Toko Rencana');
        $this->assertSame('failed', $res['plan']['status']);
        $this->assertSame('error', $res['plan']['steps'][0]['status']);

        // Coba lagi: langkah yang gagal dijalankan ulang.
        $plan = $svc->findByUuid($this->tenantId, $this->ownerId, $plan['uuid']);
        $res  = $svc->runNextStep($plan, $this->agentWith([$this->geminiResponse([['text' => 'Stok dicek.']])]), UserRole::OWNER, 'Toko Rencana');
        $this->assertSame(0, $res['ran_index']);
        $this->assertSame('done', $res['plan']['steps'][0]['status']);
        $this->assertSame('running', $res['plan']['status']);

        // Langkah 2 membuat draft, lalu pengguna membatalkannya → langkah dilewati, rencana lanjut.
        $plan  = $svc->findByUuid($this->tenantId, $this->ownerId, $plan['uuid']);
        $res   = $svc->runNextStep($plan, $this->agentWith([
            $this->geminiResponse([['functionCall' => ['name' => 'prepare_create_category', 'args' => ['name' => 'Batal']]]]),
            $this->geminiResponse([['text' => 'Draft siap.']]),
        ]), UserRole::OWNER, 'Toko Rencana');
        $token = (string) $res['plan']['steps'][1]['pending_actions'][0]['token'];
        $svc->onActionResolved($this->tenantId, $this->ownerId, $token, 'cancelled', 'Dibatalkan');

        $plan = $svc->findByUuid($this->tenantId, $this->ownerId, $plan['uuid']);
        $this->assertSame('running', $plan['status']);
        $this->assertSame('skipped', $plan['steps'][1]['status']);

        // Rencana dihentikan pengguna: sisa langkah dilewati.
        $cancelled = $svc->cancel($plan);
        $this->assertTrue($cancelled['ok']);
        $this->assertSame('cancelled', $cancelled['plan']['status']);
        $this->assertSame('skipped', $cancelled['plan']['steps'][2]['status']);
        $this->assertFalse($svc->cancel($cancelled['plan'])['ok']);
    }

    public function testExpiredDraftReleasesWaitingPlan(): void
    {
        $svc  = new AgentPlanService();
        $plan = $svc->approve($this->threeStepPlan(), [0, 1])['plan'];

        $res = $svc->runNextStep($plan, $this->agentWith([
            $this->geminiResponse([['functionCall' => ['name' => 'prepare_create_category', 'args' => ['name' => 'Lama']]]]),
            $this->geminiResponse([['text' => 'Draft siap.']]),
        ]), UserRole::OWNER, 'Toko Rencana');
        $this->assertSame('waiting', $res['plan']['status']);
        $this->assertFalse($res['plan']['steps'][2]['drafts_expired']);

        // Mundurkan waktu tunggu melewati masa berlaku draft.
        $plan                                  = $svc->findByUuid($this->tenantId, $this->ownerId, $plan['uuid']);
        $plan['steps'][2]['awaiting_since']    = time() - AiActionService::TTL_SECONDS - 10;
        $this->db->table('agent_plans')->where('id', $plan['id'])->update(['steps_json' => json_encode($plan['steps'])]);

        $plan = $svc->findByUuid($this->tenantId, $this->ownerId, $plan['uuid']);
        $this->assertTrue($svc->present($plan)['steps'][2]['drafts_expired']);
        $this->assertSame([], $svc->present($plan)['steps'][2]['pending_actions']);

        $res = $svc->runNextStep($plan, $this->agentWith([]), UserRole::OWNER, 'Toko Rencana');
        $this->assertSame('done', $res['plan']['status']);
        $this->assertSame('skipped', $res['plan']['steps'][2]['status']);
        $this->assertSame('expired', $res['plan']['steps'][2]['outcomes'][0]['outcome']);
    }

    public function testAskAgentButtonRespectsRoleAndEscapesPrompt(): void
    {
        helper('agent');

        session()->remove('auth_role');
        $this->assertSame('', ask_agent_button('Cek stok'), 'Tanpa login tidak ada tombol.');

        session()->set('auth_role', UserRole::OWNER);
        $html = ask_agent_button('Analisis "Kopi" <b>', 'Tanya Agen', 'sm');
        $this->assertStringContainsString('data-ask-agent="Analisis &quot;Kopi&quot; &lt;b&gt;"', $html);
        $this->assertStringContainsString('btn-ask-agent--sm', $html);
        $this->assertStringNotContainsString('<b>', $html);
        $this->assertSame('', ask_agent_button('   '));

        session()->set('auth_role', UserRole::WAREHOUSE_ADMIN);
        $this->assertNotSame('', ask_agent_button('Cek stok'));

        session()->remove('auth_role');
    }

    public function testPlanIsPrivateToItsOwner(): void
    {
        $plan = $this->threeStepPlan();
        $svc  = new AgentPlanService();

        $this->assertNotNull($svc->findByUuid($this->tenantId, $this->ownerId, $plan['uuid']));
        $this->assertNull($svc->findByUuid($this->tenantId, $this->otherOwnerId, $plan['uuid']));
        $this->assertNull($svc->findByUuid($this->tenantId, $this->ownerId, 'bukan-uuid'));

        // Keputusan draft dari pengguna lain tidak memengaruhi rencana ini.
        $svc->onActionResolved($this->tenantId, $this->otherOwnerId, str_repeat('a', 32), 'confirmed', 'x');
        $this->assertSame('proposed', $svc->findByUuid($this->tenantId, $this->ownerId, $plan['uuid'])['status']);
    }
}
