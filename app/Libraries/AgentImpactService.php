<?php

namespace App\Libraries;

use Config\Database;

/**
 * Angka dampak agen dalam N hari terakhir, untuk dashboard dan proposal lomba.
 * Semua angka dihitung dari data nyata; satu-satunya perkiraan (waktu dihemat)
 * menampilkan asumsinya secara terbuka.
 */
class AgentImpactService
{
    /** Asumsi menit kerja manual yang digantikan agen, ditampilkan apa adanya ke pengguna. */
    public const MINUTES_PER_RUN    = 15;
    public const MINUTES_PER_ORDER  = 5;
    public const MINUTES_PER_ACTION = 2;

    /**
     * @return array<string, mixed>
     */
    public function summary(int $tenantId, int $days = 30): array
    {
        $db    = Database::connect();
        $since = gmdate('Y-m-d H:i:s', time() - $days * 86400);

        $decisions = $db->table('agent_proposals')
            ->select('status, (decided_by IS NULL) AS is_auto, COUNT(*) AS n', false)
            ->where('tenant_id', $tenantId)
            ->where('decided_at >=', $since)
            ->whereIn('status', [AgentProposalService::STATUS_APPROVED, AgentProposalService::STATUS_REJECTED, AgentProposalService::STATUS_DISMISSED])
            ->groupBy(['status', 'is_auto'])
            ->get()
            ->getResultArray();

        $approvedByUser = 0;
        $autoApproved   = 0;
        $rejected       = 0;
        $dismissed      = 0;
        foreach ($decisions as $row) {
            $n = (int) $row['n'];
            if ($row['status'] === AgentProposalService::STATUS_APPROVED) {
                if ((int) $row['is_auto'] === 1) {
                    $autoApproved += $n;
                } else {
                    $approvedByUser += $n;
                }
            } elseif ($row['status'] === AgentProposalService::STATUS_REJECTED) {
                $rejected += $n;
            } else {
                $dismissed += $n;
            }
        }
        $accepted     = $approvedByUser + $autoApproved;
        $approvalRate = ($accepted + $rejected) > 0 ? (int) round($accepted * 100 / ($accepted + $rejected)) : null;

        // Produk kritis (habis / hampir habis) yang sudah dipesan dari usulan agen.
        $approved = $db->table('agent_proposals')
            ->select('id, payload_json')
            ->where('tenant_id', $tenantId)
            ->where('kind', AgentProposalService::KIND_RESTOCK)
            ->where('status', AgentProposalService::STATUS_APPROVED)
            ->where('decided_at >=', $since)
            ->get()
            ->getResultArray();

        $criticalSecured = 0;
        foreach ($approved as $proposal) {
            $payload = json_decode((string) $proposal['payload_json'], true);
            $urgent  = [];
            foreach ((array) ($payload['items'] ?? []) as $item) {
                if (in_array($item['urgency'] ?? '', ['habis', 'kritis'], true)) {
                    $urgent[] = (int) $item['product_id'];
                }
            }
            if ($urgent === []) {
                continue;
            }
            $criticalSecured += $db->table('purchase_order_items i')
                ->join('purchase_orders po', 'po.id = i.purchase_order_id')
                ->where('po.tenant_id', $tenantId)
                ->where('po.proposal_id', (int) $proposal['id'])
                ->whereIn('i.product_id', $urgent)
                ->countAllResults();
        }

        $orders = $db->table('purchase_orders')
            ->select('COUNT(*) AS n, COALESCE(SUM(total_estimate), 0) AS value', false)
            ->where('tenant_id', $tenantId)
            ->whereIn('source', ['agent', 'agent_auto', 'chat'])
            ->where('status !=', PurchaseOrderService::STATUS_CANCELLED)
            ->where('created_at >=', $since)
            ->get()
            ->getRowArray();

        $counts = $db->table('agent_events')
            ->select('event_type, COUNT(*) AS n', false)
            ->where('tenant_id', $tenantId)
            ->where('created_at >=', $since)
            ->whereIn('event_type', ['run.finished', 'chat.action_confirmed'])
            ->groupBy('event_type')
            ->get()
            ->getResultArray();
        $byType = array_column($counts, 'n', 'event_type');

        $runs          = (int) ($byType['run.finished'] ?? 0);
        $chatActions   = (int) ($byType['chat.action_confirmed'] ?? 0);
        $agentOrders   = (int) ($orders['n'] ?? 0);
        $minutesSaved  = $runs * self::MINUTES_PER_RUN + $agentOrders * self::MINUTES_PER_ORDER + $chatActions * self::MINUTES_PER_ACTION;

        $anomalies = $db->table('agent_proposals')
            ->where('tenant_id', $tenantId)
            ->where('kind', AgentProposalService::KIND_ANOMALY)
            ->where('created_at >=', $since)
            ->countAllResults();

        return [
            'days'             => $days,
            'critical_secured' => $criticalSecured,
            'approval_rate'    => $approvalRate,
            'approved_by_user' => $approvedByUser,
            'auto_approved'    => $autoApproved,
            'rejected'         => $rejected,
            'dismissed'        => $dismissed,
            'agent_orders'     => $agentOrders,
            'agent_order_value'=> round((float) ($orders['value'] ?? 0), 2),
            'anomalies'        => $anomalies,
            'runs'             => $runs,
            'chat_actions'     => $chatActions,
            'minutes_saved'    => $minutesSaved,
            'assumption'       => sprintf(
                'Perkiraan: %d menit per rapat agen (cek stok manual), %d menit per pesanan yang disiapkan agen, %d menit per aksi lewat chat.',
                self::MINUTES_PER_RUN,
                self::MINUTES_PER_ORDER,
                self::MINUTES_PER_ACTION
            ),
        ];
    }
}
