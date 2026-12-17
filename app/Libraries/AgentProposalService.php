<?php

namespace App\Libraries;

use App\Enums\UserRole;
use Config\Database;

/**
 * Inbox persetujuan: usulan yang dibuat agen secara proaktif dan menunggu keputusan manusia.
 * Berbeda dengan draft chat (cache 5 menit), usulan disimpan permanen sampai diputuskan.
 */
class AgentProposalService
{
    public const KIND_RESTOCK = 'restock';
    public const KIND_ANOMALY = 'anomaly';
    public const KIND_DEAD    = 'dead_stock';

    public const STATUS_PENDING   = 'pending';
    public const STATUS_APPROVED  = 'approved';
    public const STATUS_REJECTED  = 'rejected';
    public const STATUS_DISMISSED = 'dismissed';
    public const STATUS_EXPIRED   = 'expired';

    public const STATUS_LABELS = [
        self::STATUS_PENDING   => 'Menunggu keputusan',
        self::STATUS_APPROVED  => 'Disetujui',
        self::STATUS_REJECTED  => 'Ditolak',
        self::STATUS_DISMISSED => 'Ditandai wajar / diabaikan',
        self::STATUS_EXPIRED   => 'Tidak diperlukan lagi',
    ];

    private const SEVERITY_ORDER = "FIELD(severity, 'high', 'medium', 'low')";

    /**
     * Simpan usulan. Mode "refresh": perbarui usulan tertunda dengan kunci yang sama (mis. restock per gudang).
     * Mode "once": lewati bila kunci yang sama pernah dibuat dalam $cooldownDays hari terakhir.
     *
     * @param array<string, mixed> $payload
     * @return array{action: string, id?: int}
     */
    public function upsert(
        int $tenantId,
        ?int $runId,
        string $kind,
        string $severity,
        ?int $warehouseId,
        string $title,
        string $summary,
        array $payload,
        string $dedupeKey,
        string $mode = 'refresh',
        int $cooldownDays = 3650
    ): array {
        $db  = Database::connect();
        $now = gmdate('Y-m-d H:i:s');

        if ($mode === 'refresh') {
            $existing = $db->table('agent_proposals')
                ->select('id')
                ->where('tenant_id', $tenantId)
                ->where('dedupe_key', $dedupeKey)
                ->where('status', self::STATUS_PENDING)
                ->get()
                ->getRowArray();

            if (is_array($existing)) {
                $db->table('agent_proposals')->where('id', (int) $existing['id'])->update([
                    'run_id'       => $runId,
                    'severity'     => $severity,
                    'title'        => mb_substr($title, 0, 200),
                    'summary'      => mb_substr($summary, 0, 500),
                    'payload_json' => json_encode($payload, JSON_UNESCAPED_UNICODE),
                    'updated_at'   => $now,
                ]);

                return ['action' => 'updated', 'id' => (int) $existing['id']];
            }
        } else {
            $since = gmdate('Y-m-d H:i:s', time() - $cooldownDays * 86400);
            $seen  = $db->table('agent_proposals')
                ->where('tenant_id', $tenantId)
                ->where('dedupe_key', $dedupeKey)
                ->where('created_at >=', $since)
                ->countAllResults();
            if ($seen > 0) {
                return ['action' => 'skipped'];
            }
        }

        $db->table('agent_proposals')->insert([
            'uuid'         => Uuid::v4(),
            'tenant_id'    => $tenantId,
            'run_id'       => $runId,
            'kind'         => $kind,
            'severity'     => $severity,
            'status'       => self::STATUS_PENDING,
            'warehouse_id' => $warehouseId,
            'title'        => mb_substr($title, 0, 200),
            'summary'      => mb_substr($summary, 0, 500),
            'payload_json' => json_encode($payload, JSON_UNESCAPED_UNICODE),
            'dedupe_key'   => $dedupeKey,
            'created_at'   => $now,
            'updated_at'   => $now,
        ]);

        return ['action' => 'created', 'id' => (int) $db->insertID()];
    }

    /**
     * Tandai usulan tertunda yang sudah tidak relevan (mis. stok sudah cukup) sebagai kedaluwarsa.
     *
     * @param list<string> $keepKeys
     */
    public function expireStale(int $tenantId, string $kind, array $keepKeys, string $note): int
    {
        $builder = Database::connect()->table('agent_proposals')
            ->where('tenant_id', $tenantId)
            ->where('kind', $kind)
            ->where('status', self::STATUS_PENDING);
        if ($keepKeys !== []) {
            $builder->whereNotIn('dedupe_key', $keepKeys);
        }
        $builder->update([
            'status'        => self::STATUS_EXPIRED,
            'decision_note' => $note,
            'decided_at'    => gmdate('Y-m-d H:i:s'),
            'updated_at'    => gmdate('Y-m-d H:i:s'),
        ]);

        return Database::connect()->affectedRows();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listPending(int $tenantId, int $limit = 20): array
    {
        $rows = Database::connect()->table('agent_proposals')
            ->where('tenant_id', $tenantId)
            ->where('status', self::STATUS_PENDING)
            ->orderBy(self::SEVERITY_ORDER, '', false)
            ->orderBy('created_at', 'DESC')
            ->limit(max(1, min(100, $limit)))
            ->get()
            ->getResultArray();

        return array_map([$this, 'hydrate'], $rows);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listDecided(int $tenantId, int $limit = 20): array
    {
        $rows = Database::connect()->table('agent_proposals p')
            ->select('p.*, u.name AS decider_name')
            ->join('users u', 'u.id = p.decided_by', 'left')
            ->where('p.tenant_id', $tenantId)
            ->where('p.status !=', self::STATUS_PENDING)
            ->orderBy('p.updated_at', 'DESC')
            ->limit(max(1, min(100, $limit)))
            ->get()
            ->getResultArray();

        return array_map([$this, 'hydrate'], $rows);
    }

    public function countPending(int $tenantId): int
    {
        return Database::connect()->table('agent_proposals')
            ->where('tenant_id', $tenantId)
            ->where('status', self::STATUS_PENDING)
            ->countAllResults();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByUuid(int $tenantId, string $uuid): ?array
    {
        $row = Database::connect()->table('agent_proposals')
            ->where('tenant_id', $tenantId)
            ->where('uuid', $uuid)
            ->get()
            ->getRowArray();

        return is_array($row) ? $this->hydrate($row) : null;
    }

    /**
     * Setujui usulan restock: buat Pesanan Pembelian dari pilihan & jumlah pengguna.
     *
     * @param list<array<string, mixed>>|null $overrides
     * @return array{ok: bool, error?: string, message?: string, po_uuid?: string}
     */
    public function approveRestock(int $userId, int $tenantId, string $uuid, ?array $overrides): array
    {
        $proposal = $this->pendingForOwner($userId, $tenantId, $uuid);
        if (isset($proposal['error'])) {
            return ['ok' => false, 'error' => $proposal['error']];
        }
        if ($proposal['kind'] !== self::KIND_RESTOCK) {
            return ['ok' => false, 'error' => 'Usulan ini tidak bisa dijadikan pesanan.'];
        }

        $res = $this->createOrderFromProposal($tenantId, $userId, $proposal, $overrides, 'agent');
        if (! $res['ok']) {
            return $res;
        }

        $this->markDecided((int) $proposal['id'], $userId, self::STATUS_APPROVED, 'Pesanan dibuat: ' . $res['detail'], $res['po_no']);
        (new ActivityLogger())->log('agent_proposal.approved', 'agent_proposal', (int) $proposal['id'], [
            'kind'  => $proposal['kind'],
            'po_no' => $res['po_no'],
        ], $tenantId, $userId);
        (new AgentActivityService())->log($tenantId, 'user', $userId, 'proposal.approved', $proposal['title'], 'Pesanan ' . $res['po_no'] . ' dibuat (' . $res['detail'] . ').', '/purchase-orders/' . $res['po_uuid'], [
            'proposal_id' => (int) $proposal['id'],
            'po_no'       => $res['po_no'],
            'total'       => $res['total'],
        ]);

        return [
            'ok'      => true,
            'message' => 'Pesanan ' . $res['po_no'] . ' dibuat (' . $res['detail'] . '). Stok bertambah saat barang diterima.',
            'po_uuid' => (string) $res['po_uuid'],
        ];
    }

    /**
     * Dijalankan oleh rapat agen bila total usulan di bawah batas otonomi: PO dibuat tanpa menunggu owner.
     * Stok tetap baru bertambah saat barang diterima.
     *
     * @return array{ok: bool, error?: string, po_no?: string}
     */
    public function autoApproveRestock(int $tenantId, int $actorUserId, int $proposalId, float $limit): array
    {
        $row = Database::connect()->table('agent_proposals')
            ->where('tenant_id', $tenantId)
            ->where('id', $proposalId)
            ->where('status', self::STATUS_PENDING)
            ->get()
            ->getRowArray();
        if (! is_array($row)) {
            return ['ok' => false, 'error' => 'Usulan tidak ditemukan.'];
        }
        $proposal = $this->hydrate($row);
        if ((float) ($proposal['payload']['total_cost'] ?? PHP_INT_MAX) > $limit) {
            return ['ok' => false, 'error' => 'Total usulan di atas batas otonomi.'];
        }

        $res = $this->createOrderFromProposal($tenantId, $actorUserId, $proposal, null, 'agent_auto');
        if (! $res['ok']) {
            return $res;
        }

        $note = 'Dijalankan otomatis oleh agen (total Rp ' . number_format((float) $res['total'], 0, ',', '.')
            . ' di bawah batas Rp ' . number_format($limit, 0, ',', '.') . ').';
        $this->markDecided($proposalId, null, self::STATUS_APPROVED, $note, $res['po_no']);
        (new AgentActivityService())->log($tenantId, 'agent', null, 'proposal.auto_approved', 'Agen membuat pesanan ' . $res['po_no'] . ' secara otomatis', $proposal['title'] . '. ' . $note, '/purchase-orders/' . $res['po_uuid'], [
            'proposal_id' => $proposalId,
            'po_no'       => $res['po_no'],
            'total'       => $res['total'],
        ]);

        return ['ok' => true, 'po_no' => $res['po_no']];
    }

    /**
     * @param array<string, mixed>            $proposal
     * @param list<array<string, mixed>>|null $overrides
     * @return array{ok: bool, error?: string, po_no?: string, po_uuid?: string, total?: float, detail?: string}
     */
    private function createOrderFromProposal(int $tenantId, int $userId, array $proposal, ?array $overrides, string $source): array
    {
        $payload = $proposal['payload'];
        $applied = AiActionService::applyRestockOverrides($payload['items'] ?? [], $overrides);
        if (! $applied['ok']) {
            return ['ok' => false, 'error' => $applied['error']];
        }

        $res = (new PurchaseOrderService())->createPerSupplier($userId, $tenantId, (int) $payload['warehouse_id'], $applied['items'], [
            'source'      => $source,
            'proposal_id' => (int) $proposal['id'],
            'notes'       => $source === 'agent_auto' ? 'Dibuat otomatis oleh agen (di bawah batas otonomi)' : 'Dari usulan rapat pagi agen',
        ]);
        if (! ($res['ok'] ?? false)) {
            return ['ok' => false, 'error' => (string) ($res['error'] ?? 'Gagal membuat pesanan.')];
        }

        return [
            'ok'      => true,
            'po_no'   => (string) $res['po_no'],
            'po_uuid' => (string) $res['uuid'],
            'total'   => (float) $res['total'],
            'detail'  => $applied['detail'],
        ];
    }

    /**
     * Tolak (restock) atau tandai wajar/abaikan (anomali, stok tidak bergerak).
     *
     * @return array{ok: bool, error?: string, message?: string}
     */
    public function decide(int $userId, int $tenantId, string $uuid, string $status, string $note = ''): array
    {
        if (! in_array($status, [self::STATUS_REJECTED, self::STATUS_DISMISSED], true)) {
            return ['ok' => false, 'error' => 'Keputusan tidak valid.'];
        }
        $proposal = $this->pendingForOwner($userId, $tenantId, $uuid);
        if (isset($proposal['error'])) {
            return ['ok' => false, 'error' => $proposal['error']];
        }

        $defaultNote = $status === self::STATUS_REJECTED ? 'Ditolak owner' : 'Ditandai wajar oleh owner';
        $this->markDecided((int) $proposal['id'], $userId, $status, trim($note) !== '' ? trim($note) : $defaultNote, null);

        (new ActivityLogger())->log('agent_proposal.' . $status, 'agent_proposal', (int) $proposal['id'], [
            'kind' => $proposal['kind'],
        ], $tenantId, $userId);
        (new AgentActivityService())->log($tenantId, 'user', $userId, 'proposal.' . $status, $proposal['title'], trim($note) !== '' ? trim($note) : $defaultNote, '/agent/inbox');

        return ['ok' => true, 'message' => $status === self::STATUS_REJECTED ? 'Usulan ditolak.' : 'Usulan ditandai wajar.'];
    }

    /**
     * @return array<string, mixed>
     */
    private function pendingForOwner(int $userId, int $tenantId, string $uuid): array
    {
        $owner = Database::connect()->table('users')
            ->select('role')
            ->where('id', $userId)
            ->where('tenant_id', $tenantId)
            ->where('is_active', 1)
            ->get()
            ->getRowArray();
        if (! is_array($owner) || $owner['role'] !== UserRole::OWNER) {
            return ['error' => 'Hanya Owner yang dapat memutuskan usulan agen.'];
        }

        $proposal = $this->findByUuid($tenantId, $uuid);
        if ($proposal === null) {
            return ['error' => 'Usulan tidak ditemukan.'];
        }
        if ($proposal['status'] !== self::STATUS_PENDING) {
            return ['error' => 'Usulan ini sudah diputuskan sebelumnya.'];
        }

        return $proposal;
    }

    private function markDecided(int $id, ?int $userId, string $status, string $note, ?string $resultRef): void
    {
        $now = gmdate('Y-m-d H:i:s');
        Database::connect()->table('agent_proposals')->where('id', $id)->update([
            'status'        => $status,
            'decided_by'    => $userId,
            'decided_at'    => $now,
            'decision_note' => mb_substr($note, 0, 500),
            'result_ref'    => $resultRef,
            'updated_at'    => $now,
        ]);
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function hydrate(array $row): array
    {
        $payload        = json_decode((string) ($row['payload_json'] ?? ''), true);
        $row['payload'] = is_array($payload) ? $payload : [];
        unset($row['payload_json']);
        $row['status_label'] = self::STATUS_LABELS[$row['status']] ?? $row['status'];

        return $row;
    }
}
