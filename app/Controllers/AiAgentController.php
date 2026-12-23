<?php

namespace App\Controllers;

use App\Enums\UserRole;
use App\Libraries\AgentPlanService;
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
            'messages'  => $this->attachPlans($historySvc->getMessages((int) $session['id'], $tenantId), $tenantId, $userId),
            'csrf_hash' => csrf_hash(),
        ]);
    }

    /**
     * Sertakan kondisi terbaru rencana kerja pada pesan yang memuatnya (agar kartu rencana bertahan saat dibuka ulang).
     *
     * @param list<array<string, mixed>> $messages
     * @return list<array<string, mixed>>
     */
    private function attachPlans(array $messages, int $tenantId, int $userId): array
    {
        $planSvc = new AgentPlanService();
        foreach ($messages as &$msg) {
            $uuid = (string) ($msg['meta']['plan_uuid'] ?? '');
            if ($uuid === '') {
                continue;
            }
            $plan = $planSvc->findByUuid($tenantId, $userId, $uuid);
            if ($plan !== null) {
                $msg['plan'] = $planSvc->present($plan);
            }
        }
        unset($msg);

        return $messages;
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

        if (mb_strlen($message) > 4000) {
            return $this->response->setStatusCode(422)->setJSON([
                'ok'        => false,
                'error'     => 'Pertanyaan terlalu panjang (maksimal 4000 karakter).',
                'csrf_hash' => csrf_hash(),
            ]);
        }

        $agent = GeminiAgentService::forTenant($tenantId);
        if (! $agent->isConfigured()) {
            return $this->planJson(['ok' => false, 'error' => lang('Gemini.disabled')], 409);
        }

        $historySvc = new AiChatHistoryService();
        $session    = $sessionUuid !== '' ? $historySvc->findSessionByUuid($userId, $tenantId, $sessionUuid) : null;
        if ($session === null) {
            $session = $historySvc->createSession($userId, $tenantId, 'web');
        }

        $sessionId = (int) $session['id'];
        $history   = $historySvc->getRecentHistoryForGemini($sessionId, $tenantId, 10);

        $result = $agent->chat($userId, $tenantId, $userRole, $tenantName, $message, $history, 'web');

        $planData = null;
        if ($result['ok'] ?? false) {
            $meta = [
                'tools_used' => $result['tools_used'] ?? [],
                'steps'      => $result['steps'] ?? [],
            ];
            if (is_array($result['plan'] ?? null)) {
                $planSvc           = new AgentPlanService();
                $plan              = $planSvc->create($tenantId, $userId, $sessionId, (string) $result['plan']['goal'], $result['plan']['steps'], $message);
                $planData          = $planSvc->present($plan);
                $meta['plan_uuid'] = $planData['uuid'];
            }

            $historySvc->appendMessage($sessionId, $tenantId, 'user', $message);
            $historySvc->appendMessage($sessionId, $tenantId, 'model', (string) ($result['reply'] ?? ''), $meta);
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
            'plan'            => $planData,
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

        // Draft yang berasal dari langkah rencana: tandai keputusannya agar rencana bisa lanjut.
        (new AgentPlanService())->onActionResolved($tenantId, $userId, $token, $stepStatus, $stepNote);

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
            'link'        => $result['link'] ?? null,
            'csrf_hash'   => csrf_hash(),
        ]);
    }

    public function showPlan(string $uuid): ResponseInterface
    {
        [$plan, $error] = $this->loadPlan($uuid);
        if ($error !== null) {
            return $error;
        }

        return $this->planJson(['ok' => true, 'plan' => (new AgentPlanService())->present($plan)]);
    }

    public function approvePlan(string $uuid): ResponseInterface
    {
        [$plan, $error] = $this->loadPlan($uuid);
        if ($error !== null) {
            return $error;
        }

        $payload = $this->request->getJSON(true);
        $skip    = is_array($payload['skip'] ?? null) ? array_values(array_filter($payload['skip'], 'is_numeric')) : [];

        $planSvc = new AgentPlanService();
        $res     = $planSvc->approve($plan, array_map('intval', $skip));
        if (! $res['ok']) {
            return $this->planJson(['ok' => false, 'error' => $res['error'], 'plan' => $planSvc->present($plan)], 422);
        }

        return $this->planJson(['ok' => true, 'plan' => $planSvc->present($res['plan'])]);
    }

    public function runPlanStep(string $uuid): ResponseInterface
    {
        [$plan, $error] = $this->loadPlan($uuid);
        if ($error !== null) {
            return $error;
        }

        // Satu langkah bisa memanggil Gemini beberapa putaran; beri waktu lebih dari batas default.
        @set_time_limit(120);

        $res = (new AgentPlanService())->runNextStep(
            $plan,
            GeminiAgentService::forTenant((int) TenantContext::id()),
            (string) session()->get('auth_role'),
            TenantContext::name()
        );

        return $this->planJson($res, ($res['ok'] ?? false) ? 200 : 409);
    }

    public function cancelPlan(string $uuid): ResponseInterface
    {
        [$plan, $error] = $this->loadPlan($uuid);
        if ($error !== null) {
            return $error;
        }

        $planSvc = new AgentPlanService();
        $res     = $planSvc->cancel($plan);
        if (! $res['ok']) {
            return $this->planJson(['ok' => false, 'error' => $res['error'], 'plan' => $planSvc->present($plan)], 422);
        }

        return $this->planJson(['ok' => true, 'plan' => $planSvc->present($res['plan'])]);
    }

    /**
     * @return array{0: array<string, mixed>|null, 1: ResponseInterface|null}
     */
    private function loadPlan(string $uuid): array
    {
        $userId   = (int) session()->get('auth_user_id');
        $tenantId = (int) TenantContext::id();
        if ($userId <= 0 || $tenantId <= 0) {
            return [null, $this->unauthorizedJson()];
        }

        $plan = (new AgentPlanService())->findByUuid($tenantId, $userId, $uuid);
        if ($plan === null) {
            return [null, $this->planJson(['ok' => false, 'error' => 'Rencana tidak ditemukan.'], 404)];
        }

        return [$plan, null];
    }

    /**
     * @param array<string, mixed> $data
     */
    private function planJson(array $data, int $status = 200): ResponseInterface
    {
        return $this->response->setStatusCode($status)->setJSON($data + ['csrf_hash' => csrf_hash()]);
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

        // Usulan dan aktivitas mencakup semua gudang, jadi hanya untuk owner (sama seperti /agent/inbox).
        $isOwner = session()->get('auth_role') === UserRole::OWNER;
        $pending = $isOwner ? (new \App\Libraries\AgentProposalService())->listPending($tenantId, 50) : [];
        $counts  = ['restock' => 0, 'anomaly' => 0, 'dead_stock' => 0, 'total' => count($pending)];
        foreach ($pending as $p) {
            $k = (string) ($p['kind'] ?? '');
            if (isset($counts[$k])) {
                $counts[$k]++;
            }
        }

        $lastRun = $isOwner ? (new \App\Libraries\AgentBriefingService(null, false))->lastRun($tenantId) : null;
        $events  = $isOwner ? (new \App\Libraries\AgentActivityService())->list($tenantId, 'all', 1, 5)['items'] : [];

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
