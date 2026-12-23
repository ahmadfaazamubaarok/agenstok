<?php

namespace App\Libraries;

use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Enums\UserRole;
use Config\Database;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/**
 * "Rapat pagi" agen gudang: berjalan tanpa diperintah (cron / tombol manual),
 * memeriksa semua gudang, lalu menaruh usulan di Inbox Persetujuan.
 *
 * Pemeriksaan:
 *  1. Restock      — produk yang akan habis / di bawah minimum (memperhitungkan PO yang belum datang).
 *  2. Anomali      — barang keluar 24 jam terakhir yang jauh di atas kebiasaan atau di luar jam kerja.
 *  3. Tidak bergerak — stok yang tidak keluar sama sekali 30 hari (modal tertahan).
 */
class AgentBriefingService
{
    public const KIND = 'morning_briefing';

    private const ANOMALY_MIN_QTY     = 10;
    private const ANOMALY_MULTIPLIER  = 4;
    private const DEAD_STOCK_DAYS     = 30;
    private const DEAD_STOCK_MAX      = 5;
    private const WORK_HOUR_START_WIB = 6;
    private const WORK_HOUR_END_WIB   = 22;

    private AgentProposalService $proposals;
    private bool $useAi;

    public function __construct(?AgentProposalService $proposals = null, ?bool $useAi = null)
    {
        $this->proposals = $proposals ?? new AgentProposalService();
        $this->useAi     = $useAi ?? true;
    }

    /**
     * @return array{ok: bool, error?: string, run_id?: int, summary?: string, stats?: array<string, int|float>}
     */
    public function run(int $tenantId, string $trigger = 'cron'): array
    {
        $db    = Database::connect();
        $actor = $db->table('users')
            ->select('id')
            ->where('tenant_id', $tenantId)
            ->where('role', UserRole::OWNER)
            ->where('is_active', 1)
            ->orderBy('id', 'ASC')
            ->get()
            ->getRowArray();
        if (! is_array($actor)) {
            return ['ok' => false, 'error' => 'Tenant tidak memiliki owner aktif.', 'tenant_id' => $tenantId];
        }
        $actorId = (int) $actor['id'];

        $db->table('agent_runs')->insert([
            'tenant_id'    => $tenantId,
            'kind'         => self::KIND,
            'triggered_by' => in_array($trigger, ['cron', 'manual', 'seed'], true) ? $trigger : 'cron',
            'status'       => 'running',
            'started_at'   => gmdate('Y-m-d H:i:s'),
        ]);
        $runId = (int) $db->insertID();

        try {
            $stats = [
                'restock_proposals'  => 0,
                'restock_items'      => 0,
                'restock_cost'       => 0.0,
                'anomalies'          => 0,
                'dead_stock'         => 0,
                'expired'            => 0,
                'warehouses_checked' => count((new PermissionService())->getAccessibleWarehouseIds($actorId, $tenantId)),
            ];

            $stats['auto_orders']     = 0;
            $stats['auto_order_cost'] = 0.0;

            $settings = (new AgentSettingsService())->get($tenantId);

            if ($settings['restock_mode'] === AgentSettingsService::RESTOCK_OFF) {
                $stats['expired'] += $this->proposals->expireStale($tenantId, AgentProposalService::KIND_RESTOCK, [], 'Usulan restock dinonaktifkan di pengaturan otonomi.');
            } else {
                $this->checkRestock($tenantId, $actorId, $runId, $stats, $settings);
            }
            if (! empty($settings['detect_anomaly'])) {
                $this->checkAnomalies($tenantId, $actorId, $runId, $stats);
            }
            if (! empty($settings['detect_dead_stock'])) {
                $this->checkDeadStock($tenantId, $actorId, $runId, $stats);
            }

            $summary = $this->summarize($tenantId, $stats);

            $db->table('agent_runs')->where('id', $runId)->update([
                'status'      => 'done',
                'summary'     => $summary,
                'stats_json'  => json_encode($stats),
                'finished_at' => gmdate('Y-m-d H:i:s'),
            ]);

            $activity = new AgentActivityService();
            if ($stats['expired'] > 0) {
                $activity->log($tenantId, 'agent', null, 'proposal.expired', $stats['expired'] . ' usulan ditutup otomatis', 'Stok sudah cukup, barang sudah dipesan, atau jenis usulan dinonaktifkan.', '/agent/inbox');
            }
            $activity->log($tenantId, 'agent', null, 'run.finished', $trigger === 'cron' ? 'Rapat pagi agen selesai' : 'Rapat agen selesai', $summary, '/agent/inbox', $stats);

            return ['ok' => true, 'run_id' => $runId, 'summary' => $summary, 'stats' => $stats, 'tenant_id' => $tenantId];
        } catch (Throwable $e) {
            log_message('error', 'AgentBriefingService gagal untuk tenant ' . $tenantId . ': ' . $e->getMessage());
            $db->table('agent_runs')->where('id', $runId)->update([
                'status'      => 'failed',
                'summary'     => 'Rapat pagi gagal dijalankan.',
                'finished_at' => gmdate('Y-m-d H:i:s'),
            ]);

            return ['ok' => false, 'error' => 'Rapat pagi gagal dijalankan.', 'run_id' => $runId, 'tenant_id' => $tenantId];
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    public function lastRun(int $tenantId): ?array
    {
        $row = Database::connect()->table('agent_runs')
            ->where('tenant_id', $tenantId)
            ->where('kind', self::KIND)
            ->where('status', 'done')
            ->orderBy('id', 'DESC')
            ->get(1)
            ->getRowArray();
        if (! is_array($row)) {
            return null;
        }
        $stats        = json_decode((string) ($row['stats_json'] ?? ''), true);
        $row['stats'] = is_array($stats) ? $stats : [];

        return $row;
    }

    /**
     * @param array<string, int|float> $stats
     */
    private function checkRestock(int $tenantId, int $actorId, int $runId, array &$stats, array $settings): void
    {
        $autoMode  = $settings['restock_mode'] === AgentSettingsService::RESTOCK_AUTO;
        $autoLimit = (float) $settings['auto_restock_limit'];

        $rec = (new RestockService())->recommend($actorId, $tenantId, null, 30, 14, true, 50);
        if (! ($rec['ok'] ?? false)) {
            return;
        }

        $byWarehouse = [];
        foreach ($rec['items'] as $item) {
            $byWarehouse[$item['warehouse_id']][] = $item;
        }

        $keep = [];
        foreach ($byWarehouse as $warehouseId => $items) {
            $lines     = [];
            $total     = 0.0;
            $hasUrgent = false;
            $headline  = [];
            foreach ($items as $item) {
                $hasUrgent = $hasUrgent || in_array($item['urgency'], ['habis', 'kritis'], true);
                $total += $item['estimated_cost'];
                $lines[] = [
                    'product_id'     => $item['product_id'],
                    'sku'            => $item['sku'],
                    'name'           => $item['product_name'],
                    'unit_name'      => $item['unit_name'],
                    'allow_decimal'  => $item['allow_decimal'],
                    'current_qty'    => $item['current_qty'],
                    'on_order_qty'   => $item['on_order_qty'],
                    'min_stock'      => $item['min_stock'],
                    'avg_daily_out'  => $item['avg_daily_out'],
                    'days_left'      => $item['days_left'],
                    'urgency'        => $item['urgency'],
                    'qty'            => $item['recommended_qty'],
                    'purchase_price' => $item['estimated_cost'] > 0 && $item['recommended_qty'] > 0 ? round($item['estimated_cost'] / $item['recommended_qty'], 2) : 0.0,
                    'reason'         => $this->restockReason($item),
                    'basis'          => $item['basis'],
                ];
                if (count($headline) < 2) {
                    $headline[] = $item['product_name'] . ' ' . $this->restockReason($item);
                }
            }

            $count   = count($lines);
            $name    = (string) $items[0]['warehouse_name'];
            $key     = 'restock:w' . $warehouseId;
            $keep[]  = $key;
            $summary = implode(' · ', $headline) . ($count > 2 ? ' · +' . ($count - 2) . ' produk lain' : '')
                . ' · estimasi Rp ' . number_format($total, 0, ',', '.');

            $canAuto = $autoMode && $total <= $autoLimit;
            if ($autoMode) {
                $autonomyNote = $canAuto
                    ? 'Dijalankan otomatis: total di bawah batas Rp ' . number_format($autoLimit, 0, ',', '.') . '.'
                    : 'Butuh persetujuan: total Rp ' . number_format($total, 0, ',', '.') . ' di atas batas otomatis Rp ' . number_format($autoLimit, 0, ',', '.') . '.';
            } else {
                $autonomyNote = 'Butuh persetujuan: mode otonomi "Selalu minta persetujuan".';
            }

            $saved = $this->proposals->upsert(
                $tenantId,
                $runId,
                AgentProposalService::KIND_RESTOCK,
                $hasUrgent ? 'high' : 'medium',
                (int) $warehouseId,
                'Restock ' . $count . ' produk di ' . $name,
                $summary,
                [
                    'warehouse_id'   => (int) $warehouseId,
                    'warehouse_name' => $name,
                    'cover_days'     => $rec['cover_days'],
                    'lookback_days'  => $rec['lookback_days'],
                    'items'          => $lines,
                    'total_cost'     => round($total, 2),
                    'autonomy_note'  => $autonomyNote,
                ],
                $key,
                'refresh'
            );

            if ($saved['action'] === 'created') {
                (new AgentActivityService())->log($tenantId, 'agent', null, 'proposal.created', 'Restock ' . $count . ' produk di ' . $name, $summary, '/agent/inbox');
            }

            if ($canAuto && isset($saved['id'])) {
                $auto = $this->proposals->autoApproveRestock($tenantId, $actorId, (int) $saved['id'], $autoLimit);
                if ($auto['ok']) {
                    $stats['auto_orders']++;
                    $stats['auto_order_cost'] += round($total, 2);
                }
            }

            $stats['restock_proposals']++;
            $stats['restock_items'] += $count;
            $stats['restock_cost'] += round($total, 2);
        }

        $stats['expired'] += $this->proposals->expireStale($tenantId, AgentProposalService::KIND_RESTOCK, $keep, 'Stok sudah cukup atau barang sudah dipesan.');
    }

    /**
     * @param array<string, int|float> $stats
     */
    private function checkAnomalies(int $tenantId, int $actorId, int $runId, array &$stats): void
    {
        $warehouseIds = (new PermissionService())->getAccessibleWarehouseIds($actorId, $tenantId);
        if ($warehouseIds === []) {
            return;
        }

        $db     = Database::connect();
        $since  = gmdate('Y-m-d H:i:s', time() - 86400);
        $recent = $db->table('stock_transaction_items i')
            ->select('t.id AS tx_id, t.uuid AS tx_uuid, t.transaction_no, t.type, t.transaction_date, t.warehouse_id, t.created_at, i.product_id, -i.qty_change AS qty, p.name AS product_name, u.name AS unit_name, w.name AS warehouse_name, cu.name AS creator_name', false)
            ->join('stock_transactions t', 't.tenant_id = i.tenant_id AND t.id = i.transaction_id')
            ->join('products p', 'p.tenant_id = i.tenant_id AND p.id = i.product_id')
            ->join('units u', 'u.tenant_id = p.tenant_id AND u.id = p.unit_id')
            ->join('warehouses w', 'w.tenant_id = t.tenant_id AND w.id = t.warehouse_id')
            ->join('users cu', 'cu.id = t.created_by', 'left')
            ->where('i.tenant_id', $tenantId)
            ->whereIn('t.warehouse_id', $warehouseIds)
            // Waktu pencatatan (created_at) yang dipakai, bukan tanggal transaksi yang diisi pengguna.
            ->whereIn('t.type', [TransactionType::OUT, TransactionType::ADJUSTMENT])
            ->where('i.qty_change <', 0)
            ->where('t.status', TransactionStatus::POSTED)
            ->where('t.created_at >=', $since)
            ->get()
            ->getResultArray();

        $tz         = new DateTimeZone('Asia/Jakarta');
        $periodFrom = (new DateTimeImmutable('today', $tz))->modify('-30 days')->format('Y-m-d');

        // Satu query agregat untuk semua pasangan gudang+produk, menggantikan
        // satu query riwayat per baris (N+1). Rata-rata per baris tetap sama:
        // total grup dikurangi qty transaksi yang sedang diperiksa.
        $groupTotals  = [];
        $txProductQty = [];
        if ($recent !== []) {
            foreach ($db->table('stock_transaction_items i')
                ->select('t.warehouse_id, i.product_id, COALESCE(SUM(-i.qty_change), 0) AS out_qty', false)
                ->join('stock_transactions t', 't.tenant_id = i.tenant_id AND t.id = i.transaction_id')
                ->where('i.tenant_id', $tenantId)
                ->whereIn('t.warehouse_id', $warehouseIds)
                ->whereIn('i.product_id', array_values(array_unique(array_map(static fn ($r): int => (int) $r['product_id'], $recent))))
                ->where('t.type', TransactionType::OUT)
                ->where('t.status', TransactionStatus::POSTED)
                ->where('t.transaction_date >=', $periodFrom)
                ->groupBy(['t.warehouse_id', 'i.product_id'])
                ->get()
                ->getResultArray() as $g) {
                $groupTotals[(int) $g['warehouse_id'] . ':' . (int) $g['product_id']] = (float) $g['out_qty'];
            }
            foreach ($recent as $r) {
                $key                  = (int) $r['tx_id'] . ':' . (int) $r['product_id'];
                $txProductQty[$key]   = ($txProductQty[$key] ?? 0.0) + (float) $r['qty'];
            }
        }

        foreach ($recent as $row) {
            $qty = (float) $row['qty'];

            // Rata-rata harian 30 hari sebelumnya, tanpa transaksi yang sedang diperiksa.
            $histTotal = $groupTotals[(int) $row['warehouse_id'] . ':' . (int) $row['product_id']] ?? 0.0;
            if ($row['type'] === TransactionType::OUT && $row['transaction_date'] >= $periodFrom) {
                $histTotal -= $txProductQty[(int) $row['tx_id'] . ':' . (int) $row['product_id']] ?? 0.0;
            }
            $avg = $histTotal / 30;

            $createdWib = (new DateTimeImmutable($row['created_at'] . ' UTC'))->setTimezone($tz);
            $hour       = (int) $createdWib->format('G');
            $reasons    = [];

            if ($qty >= self::ANOMALY_MIN_QTY && $qty >= self::ANOMALY_MULTIPLIER * $avg) {
                $reasons[] = $avg > 0
                    ? 'Jumlahnya ' . $this->fmt($qty / $avg) . '× rata-rata harian (' . $this->fmt($avg) . ' ' . $row['unit_name'] . '/hari)'
                    : 'Barang ini hampir tidak pernah keluar dalam 30 hari terakhir';
            }
            if ($hour < self::WORK_HOUR_START_WIB || $hour >= self::WORK_HOUR_END_WIB) {
                $reasons[] = 'Dicatat di luar jam kerja (pukul ' . $createdWib->format('H.i') . ' WIB)';
            }
            if ($reasons === []) {
                continue;
            }

            $res = $this->proposals->upsert(
                $tenantId,
                $runId,
                AgentProposalService::KIND_ANOMALY,
                count($reasons) > 1 ? 'high' : 'medium',
                (int) $row['warehouse_id'],
                'Stok keluar janggal: ' . $row['product_name'] . ' ' . $this->fmt($qty) . ' ' . $row['unit_name'],
                $row['warehouse_name'] . ' · ' . $row['transaction_no'],
                [
                    'transaction_uuid' => $row['tx_uuid'],
                    'transaction_no'   => $row['transaction_no'],
                    'warehouse_name'   => $row['warehouse_name'],
                    'product_name'     => $row['product_name'],
                    'qty'              => $qty,
                    'unit_name'        => $row['unit_name'],
                    'avg_daily_out'    => round($avg, 2),
                    'created_at_wib'   => $createdWib->format('d/m/Y H.i'),
                    'creator_name'     => $row['creator_name'],
                    'reasons'          => $reasons,
                ],
                'anomaly:tx' . $row['tx_id'] . ':p' . $row['product_id'],
                'once'
            );
            if ($res['action'] === 'created') {
                $stats['anomalies']++;
                (new AgentActivityService())->log($tenantId, 'agent', null, 'proposal.created', 'Stok keluar janggal: ' . $row['product_name'] . ' ' . $this->fmt($qty) . ' ' . $row['unit_name'], implode('; ', $reasons), '/agent/inbox');
            }
        }
    }

    /**
     * @param array<string, int|float> $stats
     */
    private function checkDeadStock(int $tenantId, int $actorId, int $runId, array &$stats): void
    {
        $warehouseIds = (new PermissionService())->getAccessibleWarehouseIds($actorId, $tenantId);
        if ($warehouseIds === []) {
            return;
        }

        $db     = Database::connect();
        $cutoff = (new DateTimeImmutable('today', new DateTimeZone('Asia/Jakarta')))->modify('-' . self::DEAD_STOCK_DAYS . ' days')->format('Y-m-d');

        $rows = $db->query(
            'SELECT ws.warehouse_id, ws.product_id, ws.quantity, p.name AS product_name, p.purchase_price, u.name AS unit_name, w.name AS warehouse_name,
                    (ws.quantity * p.purchase_price) AS stock_value,
                    (SELECT MAX(t.transaction_date) FROM stock_transaction_items i JOIN stock_transactions t ON t.id = i.transaction_id
                      WHERE i.tenant_id = ws.tenant_id AND i.product_id = ws.product_id AND t.warehouse_id = ws.warehouse_id
                        AND t.type = ? AND t.status = ?) AS last_out_date,
                    (SELECT MIN(t2.transaction_date) FROM stock_transaction_items i2 JOIN stock_transactions t2 ON t2.id = i2.transaction_id
                      WHERE i2.tenant_id = ws.tenant_id AND i2.product_id = ws.product_id AND t2.warehouse_id = ws.warehouse_id) AS first_tx_date
               FROM warehouse_stocks ws
               JOIN products p ON p.tenant_id = ws.tenant_id AND p.id = ws.product_id AND p.archived_at IS NULL
               JOIN units u ON u.tenant_id = p.tenant_id AND u.id = p.unit_id
               JOIN warehouses w ON w.tenant_id = ws.tenant_id AND w.id = ws.warehouse_id AND w.archived_at IS NULL
              WHERE ws.tenant_id = ? AND ws.quantity > 0 AND ws.warehouse_id IN ?
              ORDER BY stock_value DESC',
            [TransactionType::OUT, TransactionStatus::POSTED, $tenantId, $warehouseIds]
        )->getResultArray();

        $created = 0;
        foreach ($rows as $row) {
            if ($created >= self::DEAD_STOCK_MAX) {
                break;
            }
            $firstTx = (string) ($row['first_tx_date'] ?? '');
            $lastOut = (string) ($row['last_out_date'] ?? '');
            // Hanya produk yang sudah ada minimal 30 hari dan tidak keluar sejak cutoff.
            if ($firstTx === '' || $firstTx > $cutoff || ($lastOut !== '' && $lastOut >= $cutoff)) {
                continue;
            }
            $value = (float) $row['stock_value'];
            if ($value <= 0) {
                continue;
            }

            $res = $this->proposals->upsert(
                $tenantId,
                $runId,
                AgentProposalService::KIND_DEAD,
                'low',
                (int) $row['warehouse_id'],
                $row['product_name'] . ' tidak bergerak ' . self::DEAD_STOCK_DAYS . ' hari',
                $row['warehouse_name'] . ' · stok ' . $this->fmt((float) $row['quantity']) . ' ' . $row['unit_name']
                    . ' · modal tertahan Rp ' . number_format($value, 0, ',', '.') . ' · usul: jangan restock dulu',
                [
                    'product_id'     => (int) $row['product_id'],
                    'product_name'   => $row['product_name'],
                    'warehouse_name' => $row['warehouse_name'],
                    'qty'            => (float) $row['quantity'],
                    'unit_name'      => $row['unit_name'],
                    'stock_value'    => round($value, 2),
                    'last_out_date'  => $lastOut !== '' ? $lastOut : null,
                ],
                'dead:w' . $row['warehouse_id'] . ':p' . $row['product_id'],
                'once',
                self::DEAD_STOCK_DAYS
            );
            if ($res['action'] === 'created') {
                $created++;
                (new AgentActivityService())->log($tenantId, 'agent', null, 'proposal.created', $row['product_name'] . ' tidak bergerak ' . self::DEAD_STOCK_DAYS . ' hari', 'Modal tertahan Rp ' . number_format($value, 0, ',', '.'), '/agent/inbox');
            }
        }
        $stats['dead_stock'] += $created;
    }

    /**
     * @param array<string, int|float> $stats
     */
    private function summarize(int $tenantId, array $stats): string
    {
        $pending = $this->proposals->countPending($tenantId);
        $parts   = [];
        if ($stats['restock_proposals'] > 0) {
            $parts[] = $stats['restock_items'] . ' produk perlu restock (estimasi Rp ' . number_format((float) $stats['restock_cost'], 0, ',', '.') . ')';
        }
        if (($stats['auto_orders'] ?? 0) > 0) {
            $parts[] = $stats['auto_orders'] . ' pesanan dibuat otomatis (Rp ' . number_format((float) $stats['auto_order_cost'], 0, ',', '.') . ', di bawah batas otonomi)';
        }
        if ($stats['anomalies'] > 0) {
            $parts[] = $stats['anomalies'] . ' transaksi keluar janggal';
        }
        if ($stats['dead_stock'] > 0) {
            $parts[] = $stats['dead_stock'] . ' stok tidak bergerak';
        }

        $template = 'Agen memeriksa ' . $stats['warehouses_checked'] . ' gudang. '
            . ($parts === [] ? 'Tidak ada temuan baru.' : 'Temuan: ' . implode(', ', $parts) . '.')
            . ' ' . $pending . ' usulan menunggu keputusan Anda.';

        if (! $this->useAi || $parts === []) {
            return $template;
        }

        $narrative = GeminiAgentService::forTenant($tenantId)->narrate(
            "Tulis ringkasan rapat pagi gudang dalam 2 kalimat Bahasa Indonesia yang ringkas untuk pemilik toko. "
            . "Jangan menambah angka di luar data. Data: " . $template
        );

        return $narrative !== null && $narrative !== '' ? mb_substr($narrative, 0, 600) : $template;
    }

    /**
     * @param array<string, mixed> $item
     */
    private function restockReason(array $item): string
    {
        if ($item['urgency'] === 'habis') {
            return 'sudah habis';
        }
        if ($item['days_left'] !== null) {
            return 'habis dalam ' . $this->fmt((float) $item['days_left']) . ' hari';
        }

        return 'di bawah stok minimum';
    }

    private function fmt(float $n): string
    {
        return rtrim(rtrim(number_format($n, 1, ',', '.'), '0'), ',');
    }
}
