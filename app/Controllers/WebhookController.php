<?php

namespace App\Controllers;

use App\Enums\TenantStatus;
use App\Libraries\SupplierMessageService;
use App\Libraries\TenantContext;
use App\Libraries\WhatsAppAgentService;
use App\Libraries\WhatsAppGateway;
use App\Models\TenantEntityModel;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Menerima pesan WhatsApp masuk dari layanan wa-gateway internal.
 * Rute ini tidak melewati filter tenant/CSRF, jadi wajib membawa token rahasia gateway.
 */
class WebhookController extends BaseController
{
    public function whatsapp(): ResponseInterface
    {
        $gateway = new WhatsAppGateway();
        if (! $gateway->validToken($this->request->getHeaderLine('X-Gateway-Token'))) {
            return $this->response->setStatusCode(401)->setJSON(['ok' => false, 'error' => 'Token tidak valid.']);
        }

        $payload = $this->request->getJSON(true);
        if (! is_array($payload) || ! preg_match('/^t(\d+)$/', (string) ($payload['session'] ?? ''), $m)) {
            return $this->response->setStatusCode(422)->setJSON(['ok' => false, 'error' => 'Payload tidak valid.']);
        }

        $tenant = (new TenantEntityModel())->find((int) $m[1]);
        if (! is_array($tenant) || ($tenant['status'] ?? '') !== TenantStatus::ACTIVE) {
            return $this->response->setStatusCode(404)->setJSON(['ok' => false, 'error' => 'Toko tidak ditemukan.']);
        }
        TenantContext::setTenant($tenant, (string) ($tenant['subdomain'] ?? 'webhook'));

        $from        = (string) ($payload['from'] ?? '');
        $text        = (string) ($payload['text'] ?? '');
        $waMessageId = isset($payload['id']) ? (string) $payload['id'] : null;
        $fromMe      = ! empty($payload['fromMe']);
        $audio       = is_array($payload['audio'] ?? null) ? $payload['audio'] : null;
        $image       = is_array($payload['image'] ?? null) ? $payload['image'] : null;

        // Prioritas 1: user internal terverifikasi (Owner / Admin Gudang) atau kode OTP linking.
        $agentRes = (new WhatsAppAgentService($gateway))->handleIncoming(
            (int) $tenant['id'],
            $from,
            $text,
            $waMessageId,
            $fromMe,
            $audio,
            $image
        );
        if (! empty($agentRes['handled'])) {
            return $this->response->setJSON([
                'ok'      => true,
                'agent'   => true,
                'replied' => (bool) ($agentRes['replied'] ?? false),
                'reason'  => $agentRes['reason'] ?? null,
            ]);
        }

        // Prioritas 2: balasan supplier terdaftar.
        $stored = (new SupplierMessageService($gateway))->receive(
            (int) $tenant['id'],
            $from,
            $text,
            $waMessageId
        );

        // Pengirim yang bukan supplier terdaftar sengaja diabaikan (tidak disimpan).
        return $this->response->setJSON(['ok' => true, 'stored' => $stored !== null]);
    }
}
