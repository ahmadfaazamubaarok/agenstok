<?php

namespace App\Libraries;

use Config\Database;

/**
 * Rencana kerja bertahap agen (task decomposition yang terlihat dan bisa disetujui).
 *
 * Alur: agen mengusulkan rencana (proposed) → pengguna memilih langkah lalu menyetujui (running)
 * → langkah dijalankan satu per satu → langkah yang menyiapkan perubahan data berhenti di
 * persetujuan draft (waiting) → selesai (done). Rencana juga bisa dibatalkan atau gagal di satu langkah.
 */
class AgentPlanService
{
    public const MIN_STEPS = 2;
    public const MAX_STEPS = 6;

    /** Batas waktu satu langkah dianggap macet sehingga boleh dijalankan ulang. */
    private const RUN_LOCK_SECONDS = 180;

    public const PLAN_LABELS = [
        'proposed'  => 'Menunggu persetujuan rencana',
        'running'   => 'Sedang dikerjakan',
        'waiting'   => 'Menunggu persetujuan draft',
        'done'      => 'Selesai',
        'cancelled' => 'Dibatalkan',
        'failed'    => 'Terhenti karena kendala',
    ];

    /**
     * Periksa dan rapikan argumen tool `propose_plan` dari Gemini.
     *
     * @param array<string, mixed> $args
     * @return array{ok: bool, error?: string, goal?: string, steps?: list<array{title: string, instruction: string}>}
     */
    public static function normalizeProposal(array $args): array
    {
        $goal = self::clean((string) ($args['goal'] ?? ''), 200);
        if ($goal === '') {
            return ['ok' => false, 'error' => 'Isi `goal` dengan tujuan rencana.'];
        }

        $steps = [];
        foreach (is_array($args['steps'] ?? null) ? $args['steps'] : [] as $raw) {
            if (! is_array($raw)) {
                continue;
            }
            $title       = self::clean((string) ($raw['title'] ?? ''), 120);
            $instruction = self::clean((string) ($raw['instruction'] ?? ''), 500);
            if ($title === '') {
                continue;
            }
            $steps[] = ['title' => $title, 'instruction' => $instruction !== '' ? $instruction : $title];
        }

        if (count($steps) < self::MIN_STEPS) {
            return ['ok' => false, 'error' => 'Rencana minimal ' . self::MIN_STEPS . ' langkah. Untuk permintaan sederhana, kerjakan langsung tanpa propose_plan.'];
        }
        if (count($steps) > self::MAX_STEPS) {
            return ['ok' => false, 'error' => 'Rencana maksimal ' . self::MAX_STEPS . ' langkah. Gabungkan langkah yang mirip.'];
        }

        return ['ok' => true, 'goal' => $goal, 'steps' => $steps];
    }

    /**
     * @param list<array{title: string, instruction: string}> $steps
     * @return array<string, mixed>
     */
    public function create(int $tenantId, int $userId, ?int $chatSessionId, string $goal, array $steps, string $requestText = ''): array
    {
        $now  = gmdate('Y-m-d H:i:s');
        $rows = [];
        foreach (array_values($steps) as $i => $step) {
            $rows[] = [
                'index'       => $i,
                'title'       => (string) $step['title'],
                'instruction' => (string) $step['instruction'],
                'status'      => 'pending',
                'result'      => '',
                'trace'       => [],
                'actions'     => [],
            ];
        }

        $uuid = Uuid::v4();
        Database::connect()->table('agent_plans')->insert([
            'uuid'            => $uuid,
            'tenant_id'       => $tenantId,
            'user_id'         => $userId,
            'chat_session_id' => $chatSessionId,
            'goal'            => mb_substr($goal, 0, 255),
            'request_text'    => $requestText !== '' ? mb_substr($requestText, 0, 1000) : null,
            'status'          => 'proposed',
            'steps_json'      => json_encode($rows, JSON_UNESCAPED_UNICODE),
            'created_at'      => $now,
            'updated_at'      => $now,
        ]);

        (new AgentActivityService())->log($tenantId, 'agent', $userId, 'plan.proposed', 'Agen menyusun rencana: ' . $goal, count($rows) . ' langkah: ' . implode(' → ', array_column($rows, 'title')));

        return (array) $this->findByUuid($tenantId, $userId, $uuid);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByUuid(int $tenantId, int $userId, string $uuid): ?array
    {
        if (! preg_match('/^[0-9a-f-]{36}$/i', $uuid)) {
            return null;
        }

        $row = Database::connect()->table('agent_plans')
            ->where('tenant_id', $tenantId)
            ->where('user_id', $userId)
            ->where('uuid', $uuid)
            ->get()
            ->getRowArray();

        return is_array($row) ? $this->hydrate($row) : null;
    }

    /**
     * Setujui rencana: langkah yang dicoret pengguna dilewati, sisanya siap dijalankan.
     *
     * @param list<int> $skipIndexes
     * @return array{ok: bool, error?: string, plan?: array<string, mixed>}
     */
    public function approve(array $plan, array $skipIndexes): array
    {
        if ($plan['status'] !== 'proposed') {
            return ['ok' => false, 'error' => 'Rencana ini sudah diputuskan sebelumnya.'];
        }

        $skip   = array_map('intval', $skipIndexes);
        $active = 0;
        foreach ($plan['steps'] as &$step) {
            if (in_array((int) $step['index'], $skip, true)) {
                $step['status'] = 'skipped';
                $step['result'] = 'Dilewati sesuai pilihan Anda.';
            } else {
                $active++;
            }
        }
        unset($step);

        if ($active === 0) {
            return ['ok' => false, 'error' => 'Pilih minimal satu langkah untuk dijalankan.'];
        }

        $now = gmdate('Y-m-d H:i:s');
        if (! $this->save($plan, ['status' => 'running', 'approved_at' => $now], ['proposed'])) {
            return ['ok' => false, 'error' => 'Rencana ini sudah diputuskan sebelumnya.'];
        }

        (new AgentActivityService())->log((int) $plan['tenant_id'], 'user', (int) $plan['user_id'], 'plan.approved', 'Rencana disetujui: ' . $plan['goal'], $active . ' langkah dijalankan' . ($skip !== [] ? ', ' . count($skip) . ' dilewati' : '') . '.');

        return ['ok' => true, 'plan' => $this->reload($plan)];
    }

    /**
     * @return array{ok: bool, error?: string, plan?: array<string, mixed>}
     */
    public function cancel(array $plan): array
    {
        if (in_array($plan['status'], ['done', 'cancelled'], true)) {
            return ['ok' => false, 'error' => 'Rencana ini sudah selesai.'];
        }

        foreach ($plan['steps'] as &$step) {
            if (in_array($step['status'], ['pending', 'running', 'awaiting_approval', 'error'], true)) {
                $step['status']  = 'skipped';
                $step['result']  = 'Dihentikan karena rencana dibatalkan.';
                $step['actions'] = [];
            }
        }
        unset($step);

        if (! $this->save($plan, ['status' => 'cancelled', 'finished_at' => gmdate('Y-m-d H:i:s'), 'running_since' => null], ['proposed', 'running', 'waiting', 'failed'])) {
            return ['ok' => false, 'error' => 'Rencana ini sudah selesai.'];
        }

        (new AgentActivityService())->log((int) $plan['tenant_id'], 'user', (int) $plan['user_id'], 'plan.cancelled', 'Rencana dibatalkan: ' . $plan['goal']);

        return ['ok' => true, 'plan' => $this->reload($plan)];
    }

    /**
     * Jalankan langkah berikutnya. Satu panggilan = satu langkah, agar UI bisa menampilkan kemajuan.
     *
     * @return array{ok: bool, error?: string, plan?: array<string, mixed>, ran_index?: int|null, reply?: string, steps?: list<array<string, mixed>>, pending_actions?: list<array<string, mixed>>}
     */
    public function runNextStep(array $plan, GeminiAgentService $agent, string $userRole, string $tenantName): array
    {
        $plan = $this->releaseExpiredDrafts($plan);

        if ($plan['status'] === 'failed') {
            // Coba lagi: langkah yang gagal dijadikan antre kembali.
            foreach ($plan['steps'] as &$step) {
                if ($step['status'] === 'error') {
                    $step['status'] = 'pending';
                    $step['result'] = '';
                }
            }
            unset($step);
            $this->save($plan, ['status' => 'running'], ['failed']);
            $plan = $this->reload($plan);
        }

        if ($plan['status'] === 'waiting') {
            return ['ok' => true, 'plan' => $this->present($plan), 'ran_index' => null];
        }
        if ($plan['status'] !== 'running') {
            return ['ok' => false, 'error' => 'Rencana tidak sedang berjalan (' . (self::PLAN_LABELS[$plan['status']] ?? $plan['status']) . ').', 'plan' => $this->present($plan)];
        }

        $index = null;
        foreach ($plan['steps'] as $i => $step) {
            if ($step['status'] === 'pending') {
                $index = $i;
                break;
            }
        }

        if ($index === null) {
            $plan = $this->finish($plan);

            return ['ok' => true, 'plan' => $this->present($plan), 'ran_index' => null];
        }

        if (! $this->acquireLock($plan)) {
            return ['ok' => false, 'error' => 'Langkah sebelumnya masih dikerjakan. Tunggu sebentar.', 'plan' => $this->present($plan)];
        }

        $plan['steps'][$index]['status'] = 'running';
        $this->save($plan, [], ['running']);

        $result = $agent->chat(
            (int) $plan['user_id'],
            (int) $plan['tenant_id'],
            $userRole,
            $tenantName,
            $this->stepPrompt($plan, $index),
            [],
            'web',
            ['allow_plan' => false, 'plan_context' => $this->planContext($plan, $index)]
        );

        $step = &$plan['steps'][$index];
        $step['trace'] = $result['steps'] ?? [];
        $pending       = $result['pending_actions'] ?? [];

        if (! ($result['ok'] ?? false)) {
            $step['status'] = 'error';
            $step['result'] = (string) ($result['error'] ?? 'Langkah gagal dijalankan.');
            unset($step);
            $this->save($plan, ['status' => 'failed', 'running_since' => null], ['running']);
            (new AgentActivityService())->log((int) $plan['tenant_id'], 'agent', (int) $plan['user_id'], 'plan.step_failed', 'Langkah gagal: ' . $plan['steps'][$index]['title'], $plan['steps'][$index]['result']);

            return ['ok' => true, 'plan' => $this->present($this->reload($plan)), 'ran_index' => $index, 'steps' => $result['steps'] ?? []];
        }

        $step['result'] = self::cleanBlock((string) ($result['reply'] ?? ''), 1500);
        $newStatus      = 'running';
        if ($pending !== []) {
            $step['status']          = 'awaiting_approval';
            $step['awaiting_since']  = time();
            $step['actions']         = array_map(static fn (array $a): array => $a + ['outcome' => null], $pending);
            $newStatus               = 'waiting';
        } else {
            $step['status'] = 'done';
        }
        unset($step);

        $this->save($plan, ['status' => $newStatus, 'running_since' => null], ['running']);
        $plan = $this->reload($plan);

        if ($newStatus === 'running' && $this->nextPendingIndex($plan) === null) {
            $plan = $this->finish($plan);
        }

        return [
            'ok'              => true,
            'plan'            => $this->present($plan),
            'ran_index'       => $index,
            'reply'           => (string) ($plan['steps'][$index]['result'] ?? ''),
            'steps'           => $result['steps'] ?? [],
            'pending_actions' => $pending,
        ];
    }

    /**
     * Dipanggil setelah pengguna memutuskan draft dari langkah rencana (lewat /api/ai/confirm).
     *
     * @param string $outcome confirmed|cancelled|error
     */
    public function onActionResolved(int $tenantId, int $userId, string $token, string $outcome, string $note): void
    {
        if ($token === '') {
            return;
        }

        $rows = Database::connect()->table('agent_plans')
            ->where('tenant_id', $tenantId)
            ->where('user_id', $userId)
            ->where('status', 'waiting')
            ->like('steps_json', $token)
            ->orderBy('id', 'DESC')
            ->limit(3)
            ->get()
            ->getResultArray();

        foreach ($rows as $row) {
            $plan  = $this->hydrate($row);
            $found = false;
            foreach ($plan['steps'] as &$step) {
                foreach ($step['actions'] as &$action) {
                    if (($action['token'] ?? '') === $token && $action['outcome'] === null) {
                        $action['outcome'] = $outcome;
                        $action['note']    = self::clean($note, 3000);
                        $found             = true;
                    }
                }
                unset($action);

                if ($found && $step['status'] === 'awaiting_approval') {
                    $this->settleStep($step);
                }
            }
            unset($step);

            if ($found) {
                $this->save($plan, ['status' => $this->hasAwaiting($plan) ? 'waiting' : ($this->hasError($plan) ? 'failed' : 'running')], ['waiting']);

                return;
            }
        }
    }

    /**
     * Bentuk data rencana yang dikirim ke UI (token hanya untuk draft yang masih berlaku).
     *
     * @return array<string, mixed>
     */
    public function present(array $plan): array
    {
        $steps = [];
        foreach ($plan['steps'] as $step) {
            $pending = [];
            $expired = $step['status'] === 'awaiting_approval'
                && (int) ($step['awaiting_since'] ?? 0) <= time() - AiActionService::TTL_SECONDS;
            if ($step['status'] === 'awaiting_approval' && ! $expired) {
                foreach ($step['actions'] as $action) {
                    if ($action['outcome'] === null) {
                        $clean = $action;
                        unset($clean['outcome'], $clean['note']);
                        $pending[] = $clean;
                    }
                }
            }

            $steps[] = [
                'index'           => (int) $step['index'],
                'title'           => (string) $step['title'],
                'instruction'     => (string) $step['instruction'],
                'status'          => (string) $step['status'],
                'result'          => (string) $step['result'],
                'trace'           => array_map(static function (array $t): array {
                    unset($t['action_token']);

                    return $t;
                }, is_array($step['trace']) ? $step['trace'] : []),
                'pending_actions' => $pending,
                'drafts_expired'  => $expired,
                'outcomes'        => array_values(array_filter(array_map(static fn (array $a): ?array => $a['outcome'] === null ? null : [
                    'title'   => (string) ($a['title'] ?? ''),
                    'outcome' => (string) $a['outcome'],
                    'note'    => self::clean((string) ($a['note'] ?? ''), 200),
                ], $step['actions']))),
            ];
        }

        $done  = count(array_filter($steps, static fn (array $s): bool => $s['status'] === 'done'));
        $total = count(array_filter($steps, static fn (array $s): bool => $s['status'] !== 'skipped'));

        return [
            'uuid'         => (string) $plan['uuid'],
            'goal'         => (string) $plan['goal'],
            'status'       => (string) $plan['status'],
            'status_label' => self::PLAN_LABELS[$plan['status']] ?? (string) $plan['status'],
            'progress'     => ['done' => $done, 'total' => $total],
            'steps'        => $steps,
            'created_at'   => (string) $plan['created_at'],
        ];
    }

    /**
     * Ringkasan hasil rencana untuk riwayat chat (agar pertanyaan lanjutan punya konteks).
     */
    public function summaryText(array $plan): string
    {
        $lines = ['Rencana "' . $plan['goal'] . '" ' . mb_strtolower(self::PLAN_LABELS[$plan['status']] ?? $plan['status']) . '.'];
        foreach ($plan['steps'] as $step) {
            if ($step['status'] === 'skipped') {
                continue;
            }
            $result  = $step['result'] !== '' ? ': ' . self::clean($step['result'], 220) : '';
            $lines[] = '- ' . $step['title'] . $result;
        }

        return implode("\n", $lines);
    }

    // ------------------------------------------------------------------

    private function stepPrompt(array $plan, int $index): string
    {
        $step = $plan['steps'][$index];

        return 'Kerjakan langkah ' . ($index + 1) . ': ' . $step['title'] . "\nInstruksi: " . $step['instruction'];
    }

    private function planContext(array $plan, int $index): string
    {
        $total = count($plan['steps']);
        $lines = [
            'Kamu sedang menjalankan RENCANA KERJA yang sudah disetujui pengguna.',
            'Tujuan rencana: ' . $plan['goal'],
        ];
        if (! empty($plan['request_text'])) {
            $lines[] = 'Permintaan awal pengguna: ' . $plan['request_text'];
        }
        $lines[] = 'Semua langkah:';
        foreach ($plan['steps'] as $i => $s) {
            $lines[] = ($i + 1) . '. ' . $s['title'] . ($s['status'] === 'skipped' ? ' (dilewati pengguna)' : '');
        }

        $prior = [];
        foreach ($plan['steps'] as $i => $s) {
            if ($i >= $index || $s['status'] === 'skipped') {
                continue;
            }
            $outcomes = array_values(array_filter(array_map(static fn (array $a): ?string => $a['outcome'] === null ? null : ($a['title'] ?? 'draft') . ' → ' . $a['outcome'] . (($a['note'] ?? '') !== '' ? ' (' . $a['note'] . ')' : ''), $s['actions'])));
            $prior[]  = 'Hasil langkah ' . ($i + 1) . ': ' . self::clean((string) $s['result'], 700) . ($outcomes !== [] ? ' [Keputusan draft: ' . implode('; ', $outcomes) . ']' : '');
        }
        if ($prior !== []) {
            $lines[] = 'Hasil langkah sebelumnya (pakai data ini, jangan ulangi pengecekan yang sama bila tidak perlu; bila angka di "Keputusan draft" berbeda dari ringkasan langkah, pakai angka Keputusan draft karena pengguna boleh mengubahnya):';
            array_push($lines, ...$prior);
        }

        $lines[] = 'Sekarang kerjakan HANYA langkah ' . ($index + 1) . ' dari ' . $total . '. Jangan mengerjakan langkah lain.';
        $lines[] = 'Bila langkah ini mengubah data, siapkan draft lewat tool prepare_* (pengguna akan menyetujuinya). Bila tidak ada yang perlu diubah, katakan itu.';
        $lines[] = 'Akhiri dengan ringkasan hasil langkah ini dalam 1–4 kalimat berisi angka penting. Sertakan nama lengkap dan ID produk, gudang, atau supplier yang dipakai langkah berikutnya.';

        return implode("\n", $lines);
    }

    /**
     * Draft yang kedaluwarsa (tidak diputuskan dalam 5 menit) dianggap dilewati agar rencana bisa lanjut.
     */
    private function releaseExpiredDrafts(array $plan): array
    {
        if ($plan['status'] !== 'waiting') {
            return $plan;
        }

        $changed = false;
        foreach ($plan['steps'] as &$step) {
            if ($step['status'] !== 'awaiting_approval') {
                continue;
            }
            if ((int) ($step['awaiting_since'] ?? 0) > time() - AiActionService::TTL_SECONDS) {
                continue;
            }
            foreach ($step['actions'] as &$action) {
                if ($action['outcome'] === null) {
                    $action['outcome'] = 'expired';
                    $action['note']    = 'Draft kedaluwarsa, tidak diputuskan dalam 5 menit.';
                }
            }
            unset($action);
            $this->settleStep($step);
            $changed = true;
        }
        unset($step);

        if (! $changed) {
            return $plan;
        }

        $this->save($plan, ['status' => $this->hasAwaiting($plan) ? 'waiting' : 'running'], ['waiting']);

        return $this->reload($plan);
    }

    /**
     * Tentukan status langkah setelah semua draft-nya diputuskan.
     *
     * @param array<string, mixed> $step
     */
    private function settleStep(array &$step): void
    {
        $outcomes = array_column($step['actions'], 'outcome');
        if (in_array(null, $outcomes, true)) {
            return;
        }

        if (in_array('confirmed', $outcomes, true)) {
            $step['status'] = 'done';
        } elseif (in_array('error', $outcomes, true)) {
            $step['status'] = 'error';
        } else {
            $step['status'] = 'skipped';
        }
    }

    private function finish(array $plan): array
    {
        if (! $this->save($plan, ['status' => 'done', 'finished_at' => gmdate('Y-m-d H:i:s'), 'running_since' => null], ['running'])) {
            return $this->reload($plan);
        }
        $plan = $this->reload($plan);

        $done = count(array_filter($plan['steps'], static fn (array $s): bool => $s['status'] === 'done'));
        (new AgentActivityService())->log((int) $plan['tenant_id'], 'agent', (int) $plan['user_id'], 'plan.completed', 'Rencana selesai: ' . $plan['goal'], $done . ' dari ' . count($plan['steps']) . ' langkah selesai.');

        if (! empty($plan['chat_session_id'])) {
            (new AiChatHistoryService())->appendMessage((int) $plan['chat_session_id'], (int) $plan['tenant_id'], 'model', $this->summaryText($plan));
        }

        return $plan;
    }

    private function acquireLock(array $plan): bool
    {
        $now   = gmdate('Y-m-d H:i:s');
        $stale = gmdate('Y-m-d H:i:s', time() - self::RUN_LOCK_SECONDS);
        $db    = Database::connect();

        $db->table('agent_plans')
            ->where('id', (int) $plan['id'])
            ->where('status', 'running')
            ->groupStart()
            ->where('running_since', null)
            ->orWhere('running_since <', $stale)
            ->groupEnd()
            ->update(['running_since' => $now]);

        return $db->affectedRows() === 1;
    }

    private function nextPendingIndex(array $plan): ?int
    {
        foreach ($plan['steps'] as $i => $step) {
            if ($step['status'] === 'pending') {
                return $i;
            }
        }

        return null;
    }

    private function hasAwaiting(array $plan): bool
    {
        return in_array('awaiting_approval', array_column($plan['steps'], 'status'), true);
    }

    private function hasError(array $plan): bool
    {
        return in_array('error', array_column($plan['steps'], 'status'), true);
    }

    /**
     * Simpan perubahan rencana. Bila $expectedStatuses diisi, update hanya
     * terjadi bila status di database masih salah satu dari itu (klaim atomik),
     * sehingga approve/cancel/resolusi yang datang bersamaan tidak saling
     * menimpa steps_json. Mengembalikan false bila klaim kalah.
     *
     * @param array<string, mixed> $fields
     * @param list<string>         $expectedStatuses
     */
    private function save(array $plan, array $fields, array $expectedStatuses = []): bool
    {
        $db = Database::connect();
        $b  = $db->table('agent_plans')->where('id', (int) $plan['id']);
        if ($expectedStatuses !== []) {
            $b->whereIn('status', $expectedStatuses);
        }
        $b->update($fields + [
            'steps_json' => json_encode(array_values($plan['steps']), JSON_UNESCAPED_UNICODE),
            'updated_at' => gmdate('Y-m-d H:i:s'),
        ]);

        return $db->affectedRows() === 1;
    }

    private function reload(array $plan): array
    {
        $row = Database::connect()->table('agent_plans')->where('id', (int) $plan['id'])->get()->getRowArray();

        return is_array($row) ? $this->hydrate($row) : $plan;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function hydrate(array $row): array
    {
        $steps = json_decode((string) ($row['steps_json'] ?? '[]'), true);
        $steps = is_array($steps) ? array_values($steps) : [];
        foreach ($steps as $i => &$step) {
            $step += ['index' => $i, 'title' => '', 'instruction' => '', 'status' => 'pending', 'result' => '', 'trace' => [], 'actions' => []];
            $step['actions'] = array_map(static fn (array $a): array => $a + ['outcome' => null], is_array($step['actions']) ? $step['actions'] : []);
        }
        unset($step);

        $row['steps'] = $steps;
        unset($row['steps_json']);

        return $row;
    }

    /** Seperti clean(), tetapi baris baru dipertahankan agar daftar/markdown tetap terbaca. */
    private static function cleanBlock(string $text, int $max): string
    {
        $text = trim(preg_replace("/[ \t]+/u", ' ', str_replace("\r\n", "\n", $text)) ?? '');
        $text = preg_replace("/\n{3,}/", "\n\n", $text) ?? $text;

        return mb_strlen($text) > $max ? mb_substr($text, 0, $max - 1) . '…' : $text;
    }

    private static function clean(string $text, int $max): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');

        return mb_strlen($text) > $max ? mb_substr($text, 0, $max - 1) . '…' : $text;
    }
}
