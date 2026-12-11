<?php

namespace App\Libraries;

use Config\Database;

/**
 * Layanan penyimpanan dan manajemen riwayat sesi percakapan AI Agent per tenant & user.
 */
class AiChatHistoryService
{
    /**
     * @return list<array<string, mixed>>
     */
    public function listSessions(int $userId, int $tenantId, int $limit = 30): array
    {
        $rows = Database::connect()->table('ai_chat_sessions')
            ->select('uuid, channel, title, created_at, updated_at')
            ->where('tenant_id', $tenantId)
            ->where('user_id', $userId)
            ->orderBy('updated_at', 'DESC')
            ->orderBy('id', 'DESC')
            ->limit(max(1, min(50, $limit)))
            ->get()
            ->getResultArray();

        return $rows;
    }

    /**
     * @return array<string, mixed>
     */
    public function createSession(int $userId, int $tenantId, string $channel = 'web', string $title = 'Percakapan Baru'): array
    {
        $db   = Database::connect();
        $uuid = Uuid::v4();
        $now  = gmdate('Y-m-d H:i:s');
        $safeTitle = $this->truncateTitle($title);

        $db->table('ai_chat_sessions')->insert([
            'uuid'       => $uuid,
            'tenant_id'  => $tenantId,
            'user_id'    => $userId,
            'channel'    => $channel,
            'title'      => $safeTitle,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $id = (int) $db->insertID();

        return [
            'id'         => $id,
            'uuid'       => $uuid,
            'tenant_id'  => $tenantId,
            'user_id'    => $userId,
            'channel'    => $channel,
            'title'      => $safeTitle,
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findSessionByUuid(int $userId, int $tenantId, string $uuid): ?array
    {
        $uuid = trim($uuid);
        if ($uuid === '') {
            return null;
        }

        $row = Database::connect()->table('ai_chat_sessions')
            ->where('tenant_id', $tenantId)
            ->where('user_id', $userId)
            ->where('uuid', $uuid)
            ->get()
            ->getRowArray();

        return is_array($row) ? $row : null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getMessages(int $sessionId, int $tenantId, int $limit = 60): array
    {
        $rows = Database::connect()->table('ai_chat_messages')
            ->select('id, role, content, meta_json, created_at')
            ->where('tenant_id', $tenantId)
            ->where('session_id', $sessionId)
            ->orderBy('id', 'ASC')
            ->limit(max(1, min(100, $limit)))
            ->get()
            ->getResultArray();

        $expiredBefore = gmdate('Y-m-d H:i:s', time() - AiActionService::TTL_SECONDS);

        foreach ($rows as &$row) {
            $meta = null;
            if (! empty($row['meta_json'])) {
                $decoded = json_decode((string) $row['meta_json'], true);
                if (is_array($decoded)) {
                    $meta = $decoded;
                }
            }

            if (is_array($meta['steps'] ?? null)) {
                $isOld = (string) $row['created_at'] < $expiredBefore;
                foreach ($meta['steps'] as &$step) {
                    // Draft yang tidak pernah diputuskan dan sudah lewat masa berlakunya.
                    if ($isOld && ($step['status'] ?? '') === 'draft') {
                        $step['status'] = 'expired';
                        $step['note']   = 'Draft kedaluwarsa, tidak dikonfirmasi dalam 5 menit.';
                    }
                    // Token persetujuan tidak dibutuhkan lagi saat riwayat dibuka ulang.
                    unset($step['action_token']);
                }
                unset($step);
            }

            $row['meta'] = $meta;
            unset($row['meta_json']);
        }
        unset($row);

        return $rows;
    }

    /**
     * Perbarui status langkah draft pada jejak agen setelah pengguna mengonfirmasi atau membatalkan.
     */
    public function updateStepStatus(int $sessionId, int $tenantId, string $actionToken, string $status, string $note): bool
    {
        if ($actionToken === '') {
            return false;
        }

        $db   = Database::connect();
        $rows = $db->table('ai_chat_messages')
            ->select('id, meta_json')
            ->where('tenant_id', $tenantId)
            ->where('session_id', $sessionId)
            ->where('role', 'model')
            ->like('meta_json', $actionToken)
            ->orderBy('id', 'DESC')
            ->limit(5)
            ->get()
            ->getResultArray();

        foreach ($rows as $row) {
            $meta = json_decode((string) $row['meta_json'], true);
            if (! is_array($meta) || ! is_array($meta['steps'] ?? null)) {
                continue;
            }

            $changed = false;
            foreach ($meta['steps'] as &$step) {
                if (($step['action_token'] ?? '') === $actionToken) {
                    $step['status'] = $status;
                    $step['note']   = mb_strlen($note) > 160 ? mb_substr($note, 0, 160) . '…' : $note;
                    unset($step['action_token']);
                    $changed = true;
                }
            }
            unset($step);

            if ($changed) {
                $db->table('ai_chat_messages')
                    ->where('id', (int) $row['id'])
                    ->update(['meta_json' => json_encode($meta, JSON_UNESCAPED_UNICODE)]);

                return true;
            }
        }

        return false;
    }

    /**
     * @return list<array{role: string, text: string}>
     */
    public function getRecentHistoryForGemini(int $sessionId, int $tenantId, int $limit = 10): array
    {
        $rows = Database::connect()->table('ai_chat_messages')
            ->select('role, content')
            ->where('tenant_id', $tenantId)
            ->where('session_id', $sessionId)
            ->orderBy('id', 'DESC')
            ->limit(max(1, min(20, $limit)))
            ->get()
            ->getResultArray();

        $rows = array_reverse($rows);

        return array_map(static fn (array $r): array => [
            'role' => $r['role'] === 'model' ? 'model' : 'user',
            'text' => (string) $r['content'],
        ], $rows);
    }

    /**
     * @param array<string, mixed>|null $meta
     */
    public function appendMessage(int $sessionId, int $tenantId, string $role, string $content, ?array $meta = null): void
    {
        $db  = Database::connect();
        $now = gmdate('Y-m-d H:i:s');

        $db->table('ai_chat_messages')->insert([
            'session_id' => $sessionId,
            'tenant_id'  => $tenantId,
            'role'       => $role === 'model' ? 'model' : 'user',
            'content'    => $content,
            'meta_json'  => $meta !== null ? json_encode($meta, JSON_UNESCAPED_UNICODE) : null,
            'created_at' => $now,
        ]);

        $updateData = ['updated_at' => $now];

        if ($role === 'user') {
            $session = $db->table('ai_chat_sessions')
                ->select('title')
                ->where('id', $sessionId)
                ->where('tenant_id', $tenantId)
                ->get()
                ->getRowArray();

            if (is_array($session) && ($session['title'] ?? '') === 'Percakapan Baru') {
                $updateData['title'] = $this->truncateTitle($content);
            }
        }

        $db->table('ai_chat_sessions')
            ->where('id', $sessionId)
            ->where('tenant_id', $tenantId)
            ->update($updateData);
    }

    public function deleteSession(int $userId, int $tenantId, string $uuid): bool
    {
        $session = $this->findSessionByUuid($userId, $tenantId, $uuid);
        if ($session === null) {
            return false;
        }

        Database::connect()->table('ai_chat_sessions')
            ->where('id', (int) $session['id'])
            ->where('tenant_id', $tenantId)
            ->where('user_id', $userId)
            ->delete();

        return true;
    }

    private function truncateTitle(string $text): string
    {
        $clean = trim(preg_replace('/\s+/', ' ', $text) ?? '');
        if ($clean === '') {
            return 'Percakapan Baru';
        }

        if (mb_strlen($clean) > 64) {
            return mb_substr($clean, 0, 61) . '...';
        }

        return $clean;
    }
}
