<?php

namespace Tests\Feature;

use App\Enums\TenantStatus;
use App\Enums\UserRole;
use App\Libraries\AgentSettingsService;
use App\Libraries\AiActionService;
use App\Libraries\AiToolRegistry;
use App\Libraries\PermissionService;
use App\Libraries\PurchaseOrderService;
use App\Libraries\SupplierMessageService;
use App\Libraries\SupplierService;
use App\Libraries\TenantContext;
use App\Libraries\WhatsAppGateway;
use App\Models\TenantEntityModel;
use Closure;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use Config\AiAgent;
use Config\Services;

/**
 * Kelola supplier + WhatsApp agen (gateway perangkat tertaut, cadangan wa.me, balasan supplier).
 */
final class SupplierWhatsAppTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $migrate     = true;
    protected $migrateOnce = false;
    protected $refresh     = true;
    protected $namespace   = 'App';

    private int $tenantId;
    private int $otherTenantId;
    private int $ownerId;
    private int $whId;
    /** @var array<string, int> */
    private array $products = [];

    protected function setUp(): void
    {
        parent::setUp();
        TenantContext::reset();
        PermissionService::clearCache();
        AgentSettingsService::clearCache();
        Services::cache()->clean();
        // Test tidak boleh bergantung pada gateway WhatsApp yang sedang berjalan.
        $this->setEnv('WA_GATEWAY_URL', '');

        $tenants             = new TenantEntityModel();
        $this->tenantId      = (int) $tenants->insert(['name' => 'Toko WA', 'subdomain' => 'tokowa', 'status' => TenantStatus::ACTIVE, 'plan' => 'trial'], true);
        $this->otherTenantId = (int) $tenants->insert(['name' => 'Toko Lain', 'subdomain' => 'tokolain', 'status' => TenantStatus::ACTIVE, 'plan' => 'trial'], true);
        TenantContext::setTenant($tenants->find($this->tenantId), 'tokowa.localhost');

        $now = gmdate('Y-m-d H:i:s');
        $this->db->table('users')->insert([
            'tenant_id' => $this->tenantId, 'role' => UserRole::OWNER, 'name' => 'Owner WA', 'email' => 'owner@wa.test',
            'password_hash' => password_hash('Secret123!', PASSWORD_DEFAULT), 'must_change_password' => 0, 'is_active' => 1,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->ownerId = (int) $this->db->insertID();
        $this->db->table('warehouses')->insert(['tenant_id' => $this->tenantId, 'code' => 'GDG-1', 'name' => 'Gudang Satu', 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $this->whId = (int) $this->db->insertID();
        $this->db->table('units')->insert(['tenant_id' => $this->tenantId, 'name' => 'kg', 'allow_decimal' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $unitId = (int) $this->db->insertID();
        foreach (['KOPI' => 'Kopi Arabika', 'GULA' => 'Gula Aren', 'BOX' => 'Box Kemasan'] as $sku => $name) {
            $this->db->table('products')->insert([
                'tenant_id' => $this->tenantId, 'sku' => $sku, 'name' => $name, 'unit_id' => $unitId,
                'purchase_price' => 10000, 'created_at' => $now, 'updated_at' => $now,
            ]);
            $this->products[$sku] = (int) $this->db->insertID();
        }
    }

    protected function tearDown(): void
    {
        $this->setEnv('WA_GATEWAY_URL', null);
        $this->setEnv('WA_GATEWAY_TOKEN', null);
        parent::tearDown();
    }

    private function setEnv(string $key, ?string $value): void
    {
        if ($value === null) {
            putenv($key);
            unset($_ENV[$key], $_SERVER[$key]);

            return;
        }
        putenv($key . '=' . $value);
        $_ENV[$key]    = $value;
        $_SERVER[$key] = $value;
    }

    /**
     * Gateway palsu: merekam permintaan dan membalas sesuai skenario.
     *
     * @param list<array{0: string, 1: string, 2: array<string, mixed>|null}> $calls
     */
    private function fakeGateway(string $state, array &$calls, bool $sendOk = true): WhatsAppGateway
    {
        $transport = Closure::fromCallable(function (string $method, string $url, ?array $body) use ($state, &$calls, $sendOk): array {
            $calls[] = [$method, $url, $body];
            if (str_ends_with($url, '/send')) {
                return ['status' => $sendOk ? 200 : 422, 'body' => json_encode($sendOk ? ['ok' => true, 'id' => 'WA-1'] : ['ok' => false, 'error' => 'Nomor tidak terdaftar di WhatsApp.'])];
            }

            return ['status' => 200, 'body' => json_encode(['state' => $state, 'qr' => null, 'me' => ['phone' => '6281111111111', 'name' => 'Toko']])];
        });

        return new WhatsAppGateway('http://gateway.test', 'rahasia', $transport);
    }

    private function supplier(string $name, string $phone, array $skus = []): int
    {
        $res = (new SupplierService())->create($this->tenantId, [
            'name' => $name, 'contact_name' => 'Pak ' . $name, 'phone' => $phone, 'lead_time_days' => 4,
            'product_ids' => array_map(fn (string $s): int => $this->products[$s], $skus),
        ], $this->ownerId);
        $this->assertTrue($res['ok'], json_encode($res));

        return (int) $res['id'];
    }

    public function testPhoneNormalizationAndValidation(): void
    {
        $this->assertSame('6281234567890', SupplierService::normalizePhone('0812-3456-7890'));
        $this->assertSame('6281234567890', SupplierService::normalizePhone('+62 812 3456 7890'));
        $this->assertSame('6281234567890', SupplierService::normalizePhone('81234567890'));
        $this->assertNull(SupplierService::normalizePhone('12'));
        $this->assertSame('+62 8123-4567-890', SupplierService::formatPhone('6281234567890'));

        $svc = new SupplierService();
        $this->supplier('CV Kopi', '081234567890', ['KOPI']);
        $dup = $svc->create($this->tenantId, ['name' => 'Lain', 'phone' => '+6281234567890'], $this->ownerId);
        $this->assertFalse($dup['ok']);
        $this->assertArrayHasKey('phone', $dup['errors']);
        $bad = $svc->create($this->tenantId, ['name' => '', 'phone' => 'abc', 'email' => 'x', 'lead_time_days' => 999], $this->ownerId);
        $this->assertSame(['name', 'phone', 'email', 'lead_time_days'], array_keys($bad['errors']));
    }

    public function testRestockOrderIsSplitPerSupplierWithDraftMessage(): void
    {
        $kopi = $this->supplier('CV Kopi', '081200000001', ['KOPI']);
        $gula = $this->supplier('UD Gula', '081200000002', ['GULA']);

        $res = (new PurchaseOrderService())->createPerSupplier($this->ownerId, $this->tenantId, $this->whId, [
            ['product_id' => $this->products['KOPI'], 'qty' => 10],
            ['product_id' => $this->products['GULA'], 'qty' => 5],
            ['product_id' => $this->products['BOX'], 'qty' => 50],
        ], ['source' => 'agent']);

        $this->assertTrue($res['ok']);
        $this->assertCount(3, $res['orders'], 'Satu PO per supplier + satu PO untuk produk tanpa supplier.');
        $bySupplier = array_column($res['orders'], 'supplier_id', 'po_no');
        $this->assertContains($kopi, $bySupplier);
        $this->assertContains($gula, $bySupplier);
        $this->assertContains(null, $bySupplier);

        // Draft pesan berisi nomor PO, barang, dan gudang tujuan.
        $kopiPo = array_values(array_filter($res['orders'], static fn ($o) => $o['supplier_id'] === $kopi))[0];
        $po     = (new PurchaseOrderService())->findByUuid($this->ownerId, $this->tenantId, $kopiPo['uuid']);
        $draft  = SupplierMessageService::draftForPo($po, (new SupplierService())->find($this->tenantId, $kopi), 'Toko WA');
        $this->assertStringContainsString('Halo Pak CV Kopi', $draft);
        $this->assertStringContainsString($kopiPo['po_no'], $draft);
        $this->assertStringContainsString('Kopi Arabika — 10 kg', $draft);
        $this->assertStringContainsString('Gudang Satu', $draft);
    }

    public function testCreatePerSupplierRollsBackEarlierOrderWhenLaterGroupFails(): void
    {
        $this->supplier('CV Kopi', '081200000009', ['KOPI']);

        // Grup supplier pertama valid dan tersimpan lebih dulu; grup kedua berisi
        // produk yang tidak ada sehingga gagal. All-or-nothing: PO pertama harus
        // ikut ter-rollback, bukan dilaporkan sukses sebagian.
        $res = (new PurchaseOrderService())->createPerSupplier($this->ownerId, $this->tenantId, $this->whId, [
            ['product_id' => $this->products['KOPI'], 'qty' => 10],
            ['product_id' => 999999, 'qty' => 1],
        ], ['source' => 'agent']);

        $this->assertFalse($res['ok']);
        $this->assertSame(0, $this->db->table('purchase_orders')->where('tenant_id', $this->tenantId)->countAllResults());
        $this->assertSame(0, $this->db->table('purchase_order_items')->where('tenant_id', $this->tenantId)->countAllResults());
        $this->assertSame(0, $this->db->table('activity_logs')->where('tenant_id', $this->tenantId)->where('action', 'purchase_order.created')->countAllResults());
    }

    public function testSendUsesGatewayWhenConnectedAndLinkOtherwise(): void
    {
        $sid = $this->supplier('CV Kopi', '081200000001', ['KOPI']);
        $po  = (new PurchaseOrderService())->create($this->ownerId, $this->tenantId, $this->whId, [['product_id' => $this->products['KOPI'], 'qty' => 3]]);

        $calls = [];
        $sent  = (new SupplierMessageService($this->fakeGateway('connected', $calls)))->send($this->ownerId, $this->tenantId, $sid, "Halo,\nPesan PO", (int) $po['id']);
        $this->assertTrue($sent['ok']);
        $this->assertSame('gateway', $sent['mode']);
        $sendCall = array_values(array_filter($calls, static fn ($c) => str_ends_with($c[1], '/send')))[0];
        $this->assertSame('http://gateway.test/sessions/t' . $this->tenantId . '/send', $sendCall[1]);
        $this->assertSame(['to' => '6281200000001', 'text' => "Halo,\nPesan PO"], $sendCall[2]);
        $row = $this->db->table('supplier_messages')->where('id', $sent['id'])->get()->getRowArray();
        $this->assertSame(['out', 'sent', 'WA-1'], [$row['direction'], $row['status'], $row['wa_message_id']]);

        // Gateway menolak: tercatat gagal dan error diteruskan.
        $calls  = [];
        $failed = (new SupplierMessageService($this->fakeGateway('connected', $calls, false)))->send($this->ownerId, $this->tenantId, $sid, 'Halo');
        $this->assertFalse($failed['ok']);
        $this->assertStringContainsString('tidak terdaftar', $failed['error']);

        // Belum tersambung: cadangan tautan wa.me.
        $calls = [];
        $link  = (new SupplierMessageService($this->fakeGateway('disconnected', $calls)))->send($this->ownerId, $this->tenantId, $sid, 'Halo & salam');
        $this->assertSame('link', $link['mode']);
        $this->assertSame('https://wa.me/6281200000001?text=Halo%20%26%20salam', $link['link']);
        $this->assertEmpty(array_filter($calls, static fn ($c) => str_ends_with($c[1], '/send')), 'Tidak boleh mengirim lewat gateway saat belum tersambung.');

        $types = array_column($this->db->table('agent_events')->where('tenant_id', $this->tenantId)->get()->getResultArray(), 'event_type');
        $this->assertContains('supplier.message_sent', $types);
    }

    public function testIncomingRepliesOnlyStoredForRegisteredSuppliers(): void
    {
        $sid = $this->supplier('CV Kopi', '081200000001', ['KOPI']);
        $po  = (new PurchaseOrderService())->create($this->ownerId, $this->tenantId, $this->whId, [['product_id' => $this->products['KOPI'], 'qty' => 3]]);
        $calls = [];
        $svc   = new SupplierMessageService($this->fakeGateway('connected', $calls));
        $svc->send($this->ownerId, $this->tenantId, $sid, 'Pesanan kami', (int) $po['id']);

        $cfg               = new AiAgent();
        $cfg->geminiApiKey = '';
        $noAi              = new \App\Libraries\GeminiAgentService($cfg);

        $stored = $svc->receive($this->tenantId, '6281200000001', 'Siap, kirim Jumat', 'IN-1', $noAi);
        $this->assertNotNull($stored);
        $this->assertSame((int) $po['id'], $stored['purchase_order_id'], 'Balasan dikaitkan ke PO pesan terakhir.');
        $this->assertNull($svc->receive($this->tenantId, '6281200000001', 'Siap, kirim Jumat', 'IN-1', $noAi), 'Pesan duplikat diabaikan.');
        $this->assertNull($svc->receive($this->tenantId, '6289999999999', 'Chat pribadi', 'IN-2', $noAi), 'Nomor bukan supplier tidak disimpan.');
        $this->assertNull($svc->receive($this->otherTenantId, '6281200000001', 'Tenant lain', 'IN-3', $noAi), 'Supplier tenant lain tidak cocok.');

        $old = $this->supplier('Supplier Lama', '081200000009');
        $this->db->table('suppliers')->where('id', $old)->update(['archived_at' => gmdate('Y-m-d H:i:s')]);
        $this->assertNull($svc->receive($this->tenantId, '6281200000009', 'Halo', 'IN-4', $noAi), 'Supplier yang diarsipkan tidak cocok.');

        $this->assertSame(1, $svc->unreadCount($this->tenantId));
        $thread = $svc->thread($this->tenantId, null, (int) $po['id']);
        $this->assertSame(['out', 'in'], array_column($thread, 'direction'));
        $svc->markRead($this->tenantId, $sid);
        $this->assertSame(0, $svc->unreadCount($this->tenantId));
    }

    public function testWebhookRequiresTokenAndStoresReply(): void
    {
        $this->setEnv('WA_GATEWAY_TOKEN', 'token-uji');
        $geminiKey = getenv('GEMINI_API_KEY');
        $this->setEnv('GEMINI_API_KEY', ''); // ringkasan AI tidak dipanggil dalam test
        $this->supplier('CV Kopi', '081200000001', ['KOPI']);
        $payload = json_encode(['session' => 't' . $this->tenantId, 'from' => '6281200000001', 'text' => 'Barang ready', 'id' => 'WH-1']);

        $denied = $this->withHeaders(['X-Gateway-Token' => 'salah', 'Content-Type' => 'application/json'])->withBody($payload)->post('/webhooks/wa');
        $denied->assertStatus(401);

        $ok = $this->withHeaders(['X-Gateway-Token' => 'token-uji', 'Content-Type' => 'application/json'])->withBody($payload)->post('/webhooks/wa');
        $ok->assertStatus(200);
        $this->assertTrue(json_decode($ok->getJSON(), true)['stored']);
        $this->assertSame(1, $this->db->table('supplier_messages')->where('tenant_id', $this->tenantId)->where('direction', 'in')->countAllResults());
        $this->setEnv('GEMINI_API_KEY', $geminiKey === false ? null : $geminiKey);
    }

    public function testChatToolPreparesDraftAndConfirmSends(): void
    {
        $sid      = $this->supplier('CV Kopi', '081200000001', ['KOPI']);
        $registry = new AiToolRegistry();
        $names    = array_column($registry->getDeclarationsForUser($this->ownerId, $this->tenantId, UserRole::OWNER), 'name');
        $this->assertContains('prepare_supplier_message', $names);
        $this->assertContains('list_suppliers', $names);
        $this->assertNotContains('prepare_supplier_message', array_column($registry->getDeclarationsForUser($this->ownerId, $this->tenantId, UserRole::WAREHOUSE_ADMIN), 'name'));

        $list = $registry->execute('list_suppliers', [], $this->ownerId, $this->tenantId, UserRole::OWNER);
        $this->assertSame('CV Kopi', $list['suppliers'][0]['name']);
        $this->assertSame(['Kopi Arabika'], $list['suppliers'][0]['products']);

        $denied = $registry->execute('prepare_supplier_message', ['supplier_id' => $sid, 'message' => 'x'], $this->ownerId, $this->tenantId, UserRole::WAREHOUSE_ADMIN);
        $this->assertArrayHasKey('error', $denied);

        $draft = $registry->execute('prepare_supplier_message', ['supplier_id' => $sid, 'message' => 'Apakah kopi ready?'], $this->ownerId, $this->tenantId, UserRole::OWNER);
        $this->assertSame('supplier_message', $draft['pending_action']['action_type']);
        $this->assertSame(0, $this->db->table('supplier_messages')->countAllResults(), 'Belum ada pesan sebelum dikonfirmasi.');

        $long = $registry->execute('prepare_supplier_message', ['supplier_id' => $sid, 'message' => implode("\n", array_map(static fn (int $i): string => 'Baris ' . $i, range(1, 30)))], $this->ownerId, $this->tenantId, UserRole::OWNER);
        $this->assertContains('Baris 30', $long['pending_action']['summary_lines'], 'Seluruh isi pesan harus terlihat sebelum dikonfirmasi.');

        // Tanpa gateway (tidak dikonfigurasi di test): konfirmasi menghasilkan tautan wa.me.
        $res = (new AiActionService())->resolve($this->ownerId, $this->tenantId, $draft['pending_action']['token'], 'confirm');
        $this->assertTrue($res['ok']);
        $this->assertStringStartsWith('https://wa.me/6281200000001', (string) $res['link']);
        $this->assertSame(1, $this->db->table('supplier_messages')->where('status', 'link')->countAllResults());
    }

    public function testSendImageAndDocumentHitGatewayEndpoints(): void
    {
        $calls     = [];
        $transport = Closure::fromCallable(function (string $method, string $url, ?array $body) use (&$calls): array {
            $calls[] = [$method, $url, $body];

            return ['status' => 200, 'body' => json_encode(['ok' => true, 'id' => 'WA-MEDIA'])];
        });
        $gateway = new WhatsAppGateway('http://gateway.test', 'rahasia', $transport);

        $img = $gateway->sendImage($this->tenantId, '6281200000001', base64_encode('jpeg'), 'image/jpeg', 'Foto produk');
        $doc = $gateway->sendDocument($this->tenantId, '6281200000001', base64_encode('%PDF'), 'kartu-stok.pdf');

        $this->assertTrue($img['ok']);
        $this->assertTrue($doc['ok']);
        $this->assertStringEndsWith('/sessions/t' . $this->tenantId . '/send-image', $calls[0][1]);
        $this->assertSame('Foto produk', $calls[0][2]['caption']);
        $this->assertStringEndsWith('/send-document', $calls[1][1]);
        $this->assertSame('kartu-stok.pdf', $calls[1][2]['file_name']);
        $this->assertFalse($gateway->sendImage($this->tenantId, '6281200000001', '')['ok']);
    }
}
