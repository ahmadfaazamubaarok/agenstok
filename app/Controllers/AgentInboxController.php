<?php

namespace App\Controllers;

use App\Libraries\AgentBriefingService;
use App\Libraries\AgentProposalService;
use App\Libraries\TenantContext;
use CodeIgniter\HTTP\RedirectResponse;

/**
 * Inbox Persetujuan: usulan proaktif dari rapat pagi agen yang menunggu keputusan Owner.
 */
class AgentInboxController extends BaseController
{
    public function index(): string
    {
        helper('format');

        $tenantId  = (int) TenantContext::id();
        $proposals = new AgentProposalService();

        return view('agent/inbox', [
            'title'    => 'Inbox Agen',
            'pending'  => $proposals->listPending($tenantId, 50),
            'decided'  => $proposals->listDecided($tenantId, 20),
            'lastRun'  => (new AgentBriefingService(null, false))->lastRun($tenantId),
        ]);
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
    public function run(): RedirectResponse
    {
        $res = (new AgentBriefingService())->run((int) TenantContext::id(), 'manual');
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
