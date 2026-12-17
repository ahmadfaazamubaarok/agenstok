<?php

namespace App\Controllers;

use App\Libraries\AgentActivityService;
use App\Libraries\SupplierService;
use App\Libraries\TenantContext;
use App\Libraries\WhatsAppGateway;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Menautkan WhatsApp toko ke agen (perangkat tertaut lewat QR) — khusus owner.
 */
class WhatsAppController extends BaseController
{
    public function status(): ResponseInterface
    {
        return $this->json((new WhatsAppGateway())->status((int) TenantContext::id()));
    }

    public function connect(): ResponseInterface
    {
        $tenantId = (int) TenantContext::id();
        $gateway  = new WhatsAppGateway();
        if (! $gateway->isConfigured()) {
            return $this->json(['state' => 'unavailable', 'available' => false, 'error' => 'Gateway WhatsApp belum dikonfigurasi.'], 503);
        }
        $gateway->start($tenantId);

        return $this->json($gateway->status($tenantId));
    }

    public function logout(): ResponseInterface
    {
        $tenantId = (int) TenantContext::id();
        $gateway  = new WhatsAppGateway();
        $before   = $gateway->status($tenantId);
        $gateway->logout($tenantId);
        if (($before['state'] ?? '') === 'connected') {
            (new AgentActivityService())->log($tenantId, 'user', (int) session()->get('auth_user_id'), 'whatsapp.disconnected', 'WhatsApp agen diputus', 'Nomor ' . SupplierService::formatPhone($before['phone'] ?? null) . ' tidak lagi tertaut.');
        }

        return $this->json($gateway->status($tenantId));
    }

    /**
     * @param array<string, mixed> $data
     */
    private function json(array $data, int $status = 200): ResponseInterface
    {
        if (($data['state'] ?? '') === 'connected' && ! empty($data['phone'])) {
            $data['phone_label'] = SupplierService::formatPhone((string) $data['phone']);
        }

        return $this->response->setStatusCode($status)->setJSON($data + ['csrf_hash' => csrf_hash()]);
    }
}
