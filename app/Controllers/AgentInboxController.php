<?php

namespace App\Controllers;

use App\Libraries\AgentActivityService;
use App\Libraries\AgentBriefingService;
use App\Libraries\AgentImpactService;
use App\Libraries\AgentProposalService;
use App\Libraries\AgentSettingsService;
use App\Libraries\GeminiAgentService;
use App\Libraries\PermissionService;
use App\Libraries\TenantContext;
use App\Libraries\TenantGeminiKey;
use App\Libraries\WhatsAppAgentService;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;

/**
 * Markas Agen AI terpadu: visualisasi kantor agen, chat gerbang utama,
 * Inbox Persetujuan, Aktivitas, dan Pengaturan Otonomi dalam 1 halaman.
 */
class AgentInboxController extends BaseController
{
    public function index(): string
    {
        return $this->renderWorkspace('inbox');
    }

    public function activity(): string
    {
        return $this->renderWorkspace('activity');
    }

    public function settings(): string
    {
        return $this->renderWorkspace('settings');
    }

    private function renderWorkspace(string $activeTab): string
    {
        helper('format');

        $tenantId  = (int) TenantContext::id();
        $userId    = (int) session()->get('auth_user_id');
        $proposals = new AgentProposalService();

        $filter = (string) ($this->request->getGet('filter') ?? 'all');
        if (! isset(AgentActivityService::FILTERS[$filter])) {
            $filter = 'all';
        }
        $page    = max(1, (int) ($this->request->getGet('page') ?? 1));
        $perPage = 30;
        $events  = (new AgentActivityService())->list($tenantId, $filter, $page, $perPage);

        $warehouseIds = (new PermissionService())->getAccessibleWarehouseIds($userId, $tenantId);
        $warehouses   = [];
        if ($warehouseIds !== []) {
            $warehouses = Database::connect()->table('warehouses')
                ->select('id, code, name')
                ->where('tenant_id', $tenantId)
                ->whereIn('id', $warehouseIds)
                ->where('archived_at IS NULL', null, false)
                ->orderBy('name', 'ASC')
                ->get(6)
                ->getResultArray();
            $warehouses = $this->attachStockHealth($tenantId, $warehouses);
        }

        $titles = [
            'inbox'    => 'Markas Agen AI',
            'activity' => 'Markas Agen AI · Aktivitas',
            'settings' => 'Markas Agen AI · Setting',
        ];

        $settings = (new AgentSettingsService())->get($tenantId);
        $waLink   = null;
        try {
            $waLink = (new WhatsAppAgentService())->findLinkForUser($userId, $tenantId);
        } catch (\Throwable) {
            // Tabel user_whatsapp_links belum dimigrasi.
        }

        return view('agent/inbox', [
            'title'           => $titles[$activeTab] ?? 'Markas Agen AI',
            'activeTab'       => $activeTab,
            'impact'          => (new AgentImpactService())->summary($tenantId, 30),
            'pending'         => $proposals->listPending($tenantId, 50),
            'decided'         => $proposals->listDecided($tenantId, 20),
            'lastRun'         => (new AgentBriefingService(null, false))->lastRun($tenantId),
            'events'          => $events['items'],
            'total'           => $events['total'],
            'page'            => $page,
            'perPage'         => $perPage,
            'filter'          => $filter,
            'hasGeminiKey'    => TenantGeminiKey::exists($tenantId),
            'hasPlatformKey'  => GeminiAgentService::hasPlatformKey(),
            'geminiKeySource' => GeminiAgentService::keySourceForTenant($tenantId),
            'geminiKeyMode'   => (string) ($settings['gemini_key_mode'] ?? AgentSettingsService::GEMINI_MODE_PLATFORM),
            'aiAvailable'     => GeminiAgentService::isAvailableForTenant($tenantId),
            'waLink'          => $waLink,
            'waLinkOtp'       => session()->getFlashdata('wa_link_otp'),
            'settings'        => $settings,
            'warehouses'      => $warehouses,
            'openPo'          => (new \App\Libraries\PurchaseOrderService())->countOpen($userId, $tenantId),
        ]);
    }

    /**
     * Ringkasan kondisi stok per gudang untuk kantor 3D: jumlah produk aktif, yang habis, dan yang menipis.
     *
     * @param list<array<string, mixed>> $warehouses
     * @return list<array<string, mixed>>
     */
    private function attachStockHealth(int $tenantId, array $warehouses): array
    {
        $ids = array_map(static fn (array $w): int => (int) $w['id'], $warehouses);
        if ($ids === []) {
            return $warehouses;
        }

        $rows = Database::connect()->table('warehouses w')
            ->select('w.id, COUNT(p.id) AS total_products')
            ->select('SUM(CASE WHEN COALESCE(ws.quantity, 0) <= 0 THEN 1 ELSE 0 END) AS out_count', false)
            ->select('SUM(CASE WHEN COALESCE(ws.quantity, 0) > 0 AND COALESCE(ws.min_stock, p.default_min_stock) > 0 AND COALESCE(ws.quantity, 0) <= COALESCE(ws.min_stock, p.default_min_stock) THEN 1 ELSE 0 END) AS low_count', false)
            ->join('products p', 'p.tenant_id = w.tenant_id AND p.archived_at IS NULL')
            ->join('warehouse_stocks ws', 'ws.tenant_id = w.tenant_id AND ws.warehouse_id = w.id AND ws.product_id = p.id', 'left')
            ->where('w.tenant_id', $tenantId)
            ->whereIn('w.id', $ids)
            ->groupBy('w.id')
            ->get()
            ->getResultArray();

        $byId = [];
        foreach ($rows as $row) {
            $byId[(int) $row['id']] = $row;
        }

        foreach ($warehouses as &$w) {
            $h          = $byId[(int) $w['id']] ?? [];
            $w['total'] = (int) ($h['total_products'] ?? 0);
            $w['out']   = (int) ($h['out_count'] ?? 0);
            $w['low']   = (int) ($h['low_count'] ?? 0);
        }
        unset($w);

        return $warehouses;
    }

    public function geminiKey(): ResponseInterface
    {
        $action = (string) ($this->request->getPost('action') ?? '');
        $input  = $this->request->getPost('gemini_key');
        // Hindari pencatatan API key oleh debug toolbar.
        $this->request->setGlobal('post', []);

        if (session()->get('impersonator_id') !== null) {
            return $this->response->setStatusCode(403);
        }

        $tenantId = (int) TenantContext::id();
        $userId   = (int) session()->get('auth_user_id');
        $settings = new AgentSettingsService();
        $back     = redirect()->to('/agent/settings#gemini');

        try {
            if ($action === 'use_platform') {
                if (! GeminiAgentService::hasPlatformKey()) {
                    return $back->with('error', lang('Gemini.platformUnavailable'));
                }
                $saved = $settings->setGeminiMode($tenantId, $userId, AgentSettingsService::GEMINI_MODE_PLATFORM);

                return $saved
                    ? $back->with('success', lang('Gemini.switchedPlatform'))
                    : $back->with('error', lang('Gemini.failed'));
            }

            if ($action === 'use_own') {
                $saved = $settings->setGeminiMode($tenantId, $userId, AgentSettingsService::GEMINI_MODE_OWN);

                return $saved
                    ? $back->with('success', lang(TenantGeminiKey::exists($tenantId) ? 'Gemini.saved' : 'Gemini.switchedOwn'))
                    : $back->with('error', lang('Gemini.failed'));
            }

            if ($action === 'remove') {
                $saved = TenantGeminiKey::remove($tenantId);
                if ($saved && GeminiAgentService::hasPlatformKey()) {
                    $settings->setGeminiMode($tenantId, $userId, AgentSettingsService::GEMINI_MODE_PLATFORM);
                }
            } else {
                $key = is_string($input) ? trim($input) : '';
                if (! preg_match('/^[A-Za-z0-9._-]{20,256}$/D', $key) || ! (new GeminiAgentService())->verifyKey($key)) {
                    return $back->with('error', lang('Gemini.invalid'));
                }
                $saved = TenantGeminiKey::save($tenantId, $key);
                if ($saved) {
                    $settings->setGeminiMode($tenantId, $userId, AgentSettingsService::GEMINI_MODE_OWN);
                }
            }
        } catch (\Throwable) {
            $saved = false;
        }

        if (! $saved) {
            return $back->with('error', lang('Gemini.failed'));
        }

        return $back->with('success', lang($action === 'remove' ? 'Gemini.removed' : 'Gemini.saved'));
    }

    public function whatsappLink(): RedirectResponse
    {
        $tenantId = (int) TenantContext::id();
        $userId   = (int) session()->get('auth_user_id');
        $action   = (string) ($this->request->getPost('action') ?? 'generate');
        $svc      = new WhatsAppAgentService();
        $back     = redirect()->to('/agent/settings#whatsapp');

        try {
            if ($action === 'unlink') {
                $svc->unlink($userId, $tenantId);

                return $back->with('success', 'Tautan WhatsApp pribadi Anda diputuskan.');
            }

            $code = $svc->generateLinkCode($userId, $tenantId);

            return $back->with('wa_link_otp', $code)->with('success', 'Kode tautan dibuat. Kirim "HUBUNGKAN ' . $code . '" ke nomor WhatsApp toko dalam 10 menit.');
        } catch (\Throwable) {
            return $back->with('error', 'Gagal memproses tautan WhatsApp. Pastikan migrasi database sudah dijalankan.');
        }
    }

    public function saveSettings(): RedirectResponse
    {
        $res = (new AgentSettingsService())->save(
            (int) TenantContext::id(),
            (int) session()->get('auth_user_id'),
            (array) $this->request->getPost()
        );

        if (! $res['ok']) {
            return redirect()->back()->withInput()->with('error', $res['error']);
        }

        return redirect()->to('/agent/settings')->with('success', 'Pengaturan otonomi agen disimpan.');
    }

    public function approve(string $uuid): RedirectResponse
    {
        $overrides = [];
        $posted    = $this->request->getPost('items');
        foreach (is_array($posted) ? $posted : [] as $productId => $row) {
            if (! is_array($row) || empty($row['selected'])) {
                continue;
            }
            $overrides[] = ['product_id' => (int) $productId, 'qty' => $row['qty'] ?? null];
        }

        $res = (new AgentProposalService())->approveRestock(
            (int) session()->get('auth_user_id'),
            (int) TenantContext::id(),
            $uuid,
            $overrides
        );

        if (! $res['ok']) {
            return redirect()->back()->with('error', $res['error']);
        }

        return redirect()->to($this->returnTo())->with('success', $res['message']);
    }

    public function reject(string $uuid): RedirectResponse
    {
        return $this->decide($uuid, AgentProposalService::STATUS_REJECTED);
    }

    public function dismiss(string $uuid): RedirectResponse
    {
        return $this->decide($uuid, AgentProposalService::STATUS_DISMISSED);
    }

    /**
     * Jalankan rapat pagi sekarang (tanpa menunggu jadwal cron).
     */
    public function run(): RedirectResponse|ResponseInterface
    {
        $res = (new AgentBriefingService())->run((int) TenantContext::id(), 'manual');
        if ($this->request->isAJAX()) {
            return $this->response->setStatusCode(($res['ok'] ?? false) ? 200 : 400)->setJSON([
                'ok'        => (bool) ($res['ok'] ?? false),
                'summary'   => $res['summary'] ?? null,
                'stats'     => $res['stats'] ?? null,
                'error'     => $res['error'] ?? null,
                'csrf_hash' => csrf_hash(),
            ]);
        }

        if (! $res['ok']) {
            return redirect()->back()->with('error', $res['error'] ?? 'Rapat pagi gagal dijalankan.');
        }

        return redirect()->to($this->returnTo())->with('success', 'Rapat agen selesai. ' . $res['summary']);
    }

    private function decide(string $uuid, string $status): RedirectResponse
    {
        $res = (new AgentProposalService())->decide(
            (int) session()->get('auth_user_id'),
            (int) TenantContext::id(),
            $uuid,
            $status,
            (string) ($this->request->getPost('note') ?? '')
        );

        if (! $res['ok']) {
            return redirect()->back()->with('error', $res['error']);
        }

        return redirect()->to($this->returnTo())->with('success', $res['message']);
    }

    private function returnTo(): string
    {
        $to = (string) ($this->request->getPost('return_to') ?? '');

        return in_array($to, ['/dashboard', '/agent/inbox'], true) ? $to : '/agent/inbox';
    }
}
