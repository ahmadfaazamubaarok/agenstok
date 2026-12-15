<?php

namespace App\Controllers;

use App\Libraries\AiActionService;
use App\Libraries\AiChatHistoryService;
use App\Libraries\GeminiAgentService;
use App\Libraries\TenantContext;
use CodeIgniter\HTTP\ResponseInterface;

class AiAgentController extends BaseController
{
    public function sessions(): ResponseInterface
    {
        $userId   = (int) session()->get('auth_user_id');
        $tenantId = (int) TenantContext::id();

        if ($userId <= 0 || $tenantId <= 0) {
            return $this->unauthorizedJson();
        }

        $historySvc = new AiChatHistoryService();

        return $this->response->setJSON([
            'ok'        => true,
            'sessions'  => $historySvc->listSessions($userId, $tenantId),
            'csrf_hash' => csrf_hash(),
        ]);
    }

    public function createSession(): ResponseInterface
    {
        $userId   = (int) session()->get('auth_user_id');
        $tenantId = (int) TenantContext::id();

        if ($userId <= 0 || $tenantId <= 0) {
            return $this->unauthorizedJson();
        }

        $session = (new AiChatHistoryService())->createSession($userId, $tenantId, 'web');

        return $this->response->setStatusCode(201)->setJSON([
            'ok'        => true,
            'session'   => [
                'uuid'       => $session['uuid'],
                'title'      => $session['title'],
                'updated_at' => $session['updated_at'],
            ],
            'csrf_hash' => csrf_hash(),
        ]);
    }

    public function showSession(string $uuid): ResponseInterface
    {
        $userId   = (int) session()->get('auth_user_id');
        $tenantId = (int) TenantContext::id();

        if ($userId <= 0 || $tenantId <= 0) {
            return $this->unauthorizedJson();
        }

        $historySvc = new AiChatHistoryService();
        $session    = $historySvc->findSessionByUuid($userId, $tenantId, $uuid);

        if ($session === null) {
            return $this->response->setStatusCode(404)->setJSON([
                'ok'        => false,
                'error'     => 'Sesi percakapan tidak ditemukan.',
                'csrf_hash' => csrf_hash(),
            ]);
        }

        return $this->response->setJSON([
            'ok'      => true,
            'session' => [
                'uuid'       => $session['uuid'],
                'title'      => $session['title'],
                'updated_at' => $session['updated_at'],
            ],
            'messages'  => $historySvc->getMessages((int) $session['id'], $tenantId),
            'csrf_hash' => csrf_hash(),
        ]);
    }

    public function deleteSession(string $uuid): ResponseInterface
    {
        $userId   = (int) session()->get('auth_user_id');
        $tenantId = (int) TenantContext::id();

        if ($userId <= 0 || $tenantId <= 0) {
            return $this->unauthorizedJson();
        }

        $deleted = (new AiChatHistoryService())->deleteSession($userId, $tenantId, $uuid);
        if (! $deleted) {
            return $this->response->setStatusCode(404)->setJSON([
                'ok'        => false,
                'error'     => 'Sesi percakapan tidak ditemukan.',
                'csrf_hash' => csrf_hash(),
            ]);
        }

        return $this->response->setJSON([
            'ok'        => true,
            'csrf_hash' => csrf_hash(),
        ]);
    }

    public function chat(): ResponseInterface
    {
        $userId     = (int) session()->get('auth_user_id');
        $tenantId   = (int) TenantContext::id();
        $userRole   = (string) session()->get('auth_role');
        $tenantName = TenantContext::name();

        if ($userId <= 0 || $tenantId <= 0) {
            return $this->unauthorizedJson();
        }

        $payload = $this->request->getJSON(true);
        if (! is_array($payload)) {
            $payload = $this->request->getPost();
        }

        $message     = trim((string) ($payload['message'] ?? ''));
        $sessionUuid = trim((string) ($payload['session_uuid'] ?? ''));

        if ($message === '') {
            return $this->response->setStatusCode(422)->setJSON([
                'ok'        => false,
                'error'     => 'Pertanyaan tidak boleh kosong.',
                'csrf_hash' => csrf_hash(),
            ]);
        }

        $historySvc = new AiChatHistoryService();
        $session    = $sessionUuid !== '' ? $historySvc->findSessionByUuid($userId, $tenantId, $sessionUuid) : null;
        if ($session === null) {
            $session = $historySvc->createSession($userId, $tenantId, 'web');
        }

        $sessionId = (int) $session['id'];
        $history   = $historySvc->getRecentHistoryForGemini($sessionId, $tenantId, 10);

        $agent  = new GeminiAgentService();
        $result = $agent->chat($userId, $tenantId, $userRole, $tenantName, $message, $history, 'web');

        if ($result['ok'] ?? false) {
            $historySvc->appendMessage($sessionId, $tenantId, 'user', $message);
            $historySvc->appendMessage(
                $sessionId,
                $tenantId,
                'model',
                (string) ($result['reply'] ?? ''),
                [
                    'tools_used' => $result['tools_used'] ?? [],
                    'steps'      => $result['steps'] ?? [],
                ]
            );
            $updatedSession = $historySvc->findSessionByUuid($userId, $tenantId, (string) $session['uuid']);
        } else {
            $updatedSession = $session;
        }

        $status = ($result['ok'] ?? false) ? 200 : 400;

        $activity = new \App\Libraries\AgentActivityService();
        foreach ($result['pending_actions'] ?? [] as $pending) {
            $activity->log($tenantId, 'agent', $userId, 'chat.draft_created', 'Agen menyiapkan: ' . (string) ($pending['title'] ?? 'draft'), implode(' · ', array_slice((array) ($pending['summary_lines'] ?? []), 0, 3)), null, ['action_token_hint' => substr((string) ($pending['token'] ?? ''), 0, 8), 'message' => mb_substr($message, 0, 200)]);
        }

        return $this->response->setStatusCode($status)->setJSON([
            'ok'              => (bool) ($result['ok'] ?? false),
            'reply'           => $result['reply'] ?? null,
            'error'           => $result['error'] ?? null,
            'tools_used'      => $result['tools_used'] ?? [],
            'steps'           => $result['steps'] ?? [],
            'pending_actions' => $result['pending_actions'] ?? [],
            'session'         => [
                'uuid'       => $updatedSession['uuid'] ?? $session['uuid'],
                'title'      => $updatedSession['title'] ?? $session['title'],
                'updated_at' => $updatedSession['updated_at'] ?? $session['updated_at'],
            ],
            'csrf_hash'       => csrf_hash(),
        ]);
    }

    public function confirm(): ResponseInterface
    {
        $userId   = (int) session()->get('auth_user_id');
        $tenantId = (int) TenantContext::id();

        if ($userId <= 0 || $tenantId <= 0) {
            return $this->unauthorizedJson();
        }

        $payload = $this->request->getJSON(true);
        if (! is_array($payload)) {
            $payload = $this->request->getPost();
        }

        $token       = trim((string) ($payload['token'] ?? ''));
        $decision    = trim((string) ($payload['decision'] ?? ''));
        $sessionUuid = trim((string) ($payload['session_uuid'] ?? ''));

        if ($token === '' || ! in_array($decision, ['confirm', 'cancel'], true)) {
            return $this->response->setStatusCode(422)->setJSON([
                'ok'        => false,
                'error'     => 'Parameter konfirmasi tidak valid.',
                'csrf_hash' => csrf_hash(),
            ]);
        }

        $itemOverrides = isset($payload['items']) && is_array($payload['items']) ? array_values($payload['items']) : null;

        $result = (new AiActionService())->resolve($userId, $tenantId, $token, $decision, $itemOverrides);
        $status = ($result['ok'] ?? false) ? 200 : 400;

        $isOk = (bool) ($result['ok'] ?? false);
        if ($decision === 'cancel') {
            $stepStatus = 'cancelled';
            $stepNote   = 'Dibatalkan oleh Anda';
        } elseif ($isOk) {
            $stepStatus = 'confirmed';
            $stepNote   = 'Disetujui dan dijalankan: ' . (string) ($result['message'] ?? '');
        } else {
            $stepStatus = 'error';
            $stepNote   = 'Gagal dijalankan: ' . (string) ($result['error'] ?? '');
        }

        $eventType = match ($stepStatus) {
            'cancelled' => 'chat.action_cancelled',
            'confirmed' => 'chat.action_confirmed',
            default     => 'chat.action_failed',
        };
        (new \App\Libraries\AgentActivityService())->log($tenantId, 'user', $userId, $eventType, $stepNote, null, null, ['action_token_hint' => substr($token, 0, 8)]);

        if ($sessionUuid !== '') {
            $historySvc = new AiChatHistoryService();
            $session    = $historySvc->findSessionByUuid($userId, $tenantId, $sessionUuid);
            if ($session !== null) {
                $historySvc->updateStepStatus((int) $session['id'], $tenantId, $token, $stepStatus, $stepNote);
                if ($isOk && ! empty($result['message'])) {
                    $historySvc->appendMessage((int) $session['id'], $tenantId, 'model', (string) $result['message']);
                }
            }
        }

        return $this->response->setStatusCode($status)->setJSON([
            'ok'          => $isOk,
            'message'     => $result['message'] ?? null,
            'error'       => $result['error'] ?? null,
            'step_status' => $stepStatus,
            'step_note'   => $stepNote,
            'action_type' => $result['action_type'] ?? null,
            'action_meta' => $result['meta'] ?? null,
            'csrf_hash'   => csrf_hash(),
        ]);
    }

    public function officeState(): ResponseInterface
    {
        $userId   = (int) session()->get('auth_user_id');
        $tenantId = (int) TenantContext::id();

        if ($userId <= 0 || $tenantId <= 0) {
            return $this->unauthorizedJson();
        }

        $db           = \Config\Database::connect();
        $warehouseIds = (new \App\Libraries\PermissionService())->getAccessibleWarehouseIds($userId, $tenantId);
        $warehouses   = [];
        if ($warehouseIds !== []) {
            $warehouses = $db->table('warehouses')
                ->select('id, code, name')
                ->where('tenant_id', $tenantId)
                ->whereIn('id', $warehouseIds)
                ->where('archived_at IS NULL', null, false)
                ->orderBy('name', 'ASC')
                ->get(6)
                ->getResultArray();
        }

        $pending = (new \App\Libraries\AgentProposalService())->listPending($tenantId, 50);
        $counts  = ['restock' => 0, 'anomaly' => 0, 'dead_stock' => 0, 'total' => count($pending)];
        foreach ($pending as $p) {
            $k = (string) ($p['kind'] ?? '');
            if (isset($counts[$k])) {
                $counts[$k]++;
            }
        }

        $lastRun = (new \App\Libraries\AgentBriefingService(null, false))->lastRun($tenantId);
        $events  = (new \App\Libraries\AgentActivityService())->list($tenantId, 'all', 1, 5)['items'];

        return $this->response->setJSON([
            'ok'             => true,
            'warehouses'     => $warehouses,
            'pending_counts' => $counts,
            'last_run'       => $lastRun,
            'recent_events'  => $events,
            'csrf_hash'      => csrf_hash(),
        ]);
    }

    private function unauthorizedJson(): ResponseInterface
    {
        return $this->response->setStatusCode(401)->setJSON([
            'ok'        => false,
            'error'     => lang('Auth.unauthorized'),
            'csrf_hash' => csrf_hash(),
        ]);
    }
}
