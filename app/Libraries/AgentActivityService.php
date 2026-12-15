<?php

namespace App\Libraries;

use Config\Database;
use Throwable;

/**
 * Catatan aktivitas agen: semua yang dilakukan agen (sendiri atau lewat chat)
 * dan semua keputusan manusia atas usulan agen. Dipakai halaman Aktivitas Agen
 * dan perhitungan dampak.
 */
class AgentActivityService
{
    public const TYPE_LABELS = [
        'run.finished'           => 'Rapat agen',
        'proposal.created'       => 'Usulan baru',
        'proposal.auto_approved' => 'Dijalankan otomatis',
        'proposal.approved'      => 'Disetujui',
        'proposal.rejected'      => 'Ditolak',
        'proposal.dismissed'     => 'Ditandai wajar',
        'proposal.expired'       => 'Ditutup otomatis',
        'chat.draft_created'     => 'Draft dari chat',
        'chat.action_confirmed'  => 'Disetujui lewat chat',
        'chat.action_cancelled'  => 'Dibatalkan lewat chat',
        'chat.action_failed'     => 'Gagal dijalankan',
        'po.received'            => 'Barang diterima',
        'po.cancelled'           => 'Pesanan dibatalkan',
        'settings.updated'       => 'Pengaturan otonomi',
        'plan.proposed'          => 'Rencana disusun',
        'plan.approved'          => 'Rencana disetujui',
        'plan.cancelled'         => 'Rencana dibatalkan',
        'plan.step_failed'       => 'Langkah rencana gagal',
        'plan.completed'         => 'Rencana selesai',
    ];

    public const FILTERS = [
        'all'      => 'Semua',
        'agent'    => 'Dikerjakan agen',
        'user'     => 'Keputusan manusia',
        'auto'     => 'Aksi otomatis',
    ];

    /**
     * Catat satu aktivitas. Kegagalan mencatat tidak boleh menggagalkan aksi utama.
     *
     * @param array<string, mixed> $meta
     */
    public function log(
        int $tenantId,
        string $actor,
        ?int $userId,
        string $type,
        string $title,
        ?string $detail = null,
        ?string $link = null,
        array $meta = []
    ): void {
        try {
            Database::connect()->table('agent_events')->insert([
                'tenant_id'  => $tenantId,
                'actor'      => $actor === 'user' ? 'user' : 'agent',
                'user_id'    => $userId,
                'event_type' => mb_substr($type, 0, 40),
                'title'      => mb_substr($title, 0, 255),
                'detail'     => $detail !== null ? mb_substr($detail, 0, 600) : null,
                'link'       => $link,
                'meta_json'  => $meta !== [] ? json_encode($meta, JSON_UNESCAPED_UNICODE) : null,
                'created_at' => gmdate('Y-m-d H:i:s'),
            ]);
        } catch (Throwable $e) {
            log_message('error', 'AgentActivityService::log gagal: ' . $e->getMessage());
        }
    }

    /**
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function list(int $tenantId, string $filter = 'all', int $page = 1, int $perPage = 30): array
    {
        $builder = Database::connect()->table('agent_events e')
            ->select('e.*, u.name AS user_name')
            ->join('users u', 'u.id = e.user_id', 'left')
            ->where('e.tenant_id', $tenantId);

        if ($filter === 'agent') {
            $builder->where('e.actor', 'agent');
        } elseif ($filter === 'user') {
            $builder->where('e.actor', 'user');
        } elseif ($filter === 'auto') {
            $builder->where('e.event_type', 'proposal.auto_approved');
        }

        $total = (clone $builder)->countAllResults();
        $rows  = $builder->orderBy('e.id', 'DESC')
            ->limit(max(1, min(100, $perPage)), max(0, ($page - 1) * $perPage))
            ->get()
            ->getResultArray();

        foreach ($rows as &$row) {
            $row['type_label'] = self::TYPE_LABELS[$row['event_type']] ?? $row['event_type'];
            $meta              = json_decode((string) ($row['meta_json'] ?? ''), true);
            $row['meta']       = is_array($meta) ? $meta : [];
            unset($row['meta_json']);
        }
        unset($row);

        return ['items' => $rows, 'total' => $total];
    }
}
