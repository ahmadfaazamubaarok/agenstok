<?php

namespace App\Libraries;

use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use Config\Database;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Menghitung rekomendasi restock per gudang berdasarkan kecepatan pemakaian (barang keluar) historis.
 *
 * Rumus per produk di satu gudang:
 *   rata-rata harian = total barang keluar dalam N hari terakhir / N
 *   sisa hari        = stok sekarang / rata-rata harian
 *   target stok      = rata-rata harian × hari cakupan + minimum stok (stok pengaman)
 *                      (tanpa riwayat pemakaian: 2 × minimum stok)
 *   rekomendasi      = target stok − stok sekarang − barang yang sudah dipesan (PO terbuka)
 *                      (dibulatkan ke atas bila satuan tidak boleh desimal)
 */
class RestockService
{
    public const DEFAULT_LOOKBACK_DAYS = 30;
    public const DEFAULT_COVER_DAYS    = 14;

    private PermissionService $permissions;

    public function __construct(?PermissionService $permissions = null)
    {
        $this->permissions = $permissions ?? new PermissionService();
    }

    /**
     * @return array{ok: bool, error?: string, lookback_days?: int, cover_days?: int, period_start?: string, items?: list<array<string, mixed>>, warehouses?: list<array<string, mixed>>}
     */
    public function recommend(
        int $userId,
        int $tenantId,
        ?int $warehouseId = null,
        int $lookbackDays = self::DEFAULT_LOOKBACK_DAYS,
        int $coverDays = self::DEFAULT_COVER_DAYS,
        bool $onlyNeeded = true,
        int $limit = 30
    ): array {
        $lookbackDays = max(7, min(180, $lookbackDays));
        $coverDays    = max(1, min(90, $coverDays));
        $limit        = max(1, min(50, $limit));

        $accessibleIds = $this->permissions->getAccessibleWarehouseIds($userId, $tenantId);
        if ($warehouseId !== null) {
            if (! in_array($warehouseId, $accessibleIds, true)) {
                return ['ok' => false, 'error' => 'Gudang tidak ditemukan atau Anda tidak memiliki akses ke gudang tersebut.'];
            }
            $warehouseIds = [$warehouseId];
        } else {
            $warehouseIds = $accessibleIds;
        }

        $tz          = new DateTimeZone('Asia/Jakarta');
        $today       = new DateTimeImmutable('today', $tz);
        $periodStart = $today->modify('-' . ($lookbackDays - 1) . ' days')->format('Y-m-d');

        $base = [
            'ok'            => true,
            'lookback_days' => $lookbackDays,
            'cover_days'    => $coverDays,
            'period_start'  => $periodStart,
        ];

        if ($warehouseIds === []) {
            return $base + ['items' => [], 'warehouses' => []];
        }

        $db = Database::connect();

        $stocks = $db->table('warehouse_stocks ws')
            ->select('ws.warehouse_id, ws.product_id, ws.quantity, ws.min_stock, w.code AS warehouse_code, w.name AS warehouse_name, p.sku, p.name AS product_name, p.purchase_price, u.name AS unit_name, u.allow_decimal')
            ->join('warehouses w', 'w.tenant_id = ws.tenant_id AND w.id = ws.warehouse_id')
            ->join('products p', 'p.tenant_id = ws.tenant_id AND p.id = ws.product_id')
            ->join('units u', 'u.tenant_id = p.tenant_id AND u.id = p.unit_id')
            ->where('ws.tenant_id', $tenantId)
            ->whereIn('ws.warehouse_id', $warehouseIds)
            ->where('w.archived_at IS NULL', null, false)
            ->where('p.archived_at IS NULL', null, false)
            ->get()
            ->getResultArray();

        // Barang keluar yang masih berlaku (transaksi yang sudah di-reversal tidak dihitung).
        $usageRows = $db->table('stock_transaction_items i')
            ->select('t.warehouse_id, i.product_id, SUM(-i.qty_change) AS out_qty')
            ->join('stock_transactions t', 't.tenant_id = i.tenant_id AND t.id = i.transaction_id')
            ->where('i.tenant_id', $tenantId)
            ->whereIn('t.warehouse_id', $warehouseIds)
            ->where('t.type', TransactionType::OUT)
            ->where('t.status', TransactionStatus::POSTED)
            ->where('t.transaction_date >=', $periodStart)
            ->groupBy(['t.warehouse_id', 'i.product_id'])
            ->get()
            ->getResultArray();

        $usage = [];
        foreach ($usageRows as $row) {
            $usage[(int) $row['warehouse_id'] . ':' . (int) $row['product_id']] = max(0.0, (float) $row['out_qty']);
        }

        // Barang yang sudah dipesan tetapi belum datang tidak boleh diusulkan lagi.
        $onOrder = (new PurchaseOrderService($this->permissions))->openOrderQuantities($tenantId, $warehouseIds);

        $items = [];
        foreach ($stocks as $row) {
            $key  = (int) $row['warehouse_id'] . ':' . (int) $row['product_id'];
            $item = $this->computeItem($row, $usage[$key] ?? 0.0, $onOrder[$key] ?? 0.0, $lookbackDays, $coverDays);
            if ($onlyNeeded && $item['recommended_qty'] <= 0) {
                continue;
            }
            $items[] = $item;
        }

        $urgencyRank = ['habis' => 0, 'kritis' => 1, 'perlu' => 2, 'aman' => 3];
        usort($items, static function (array $a, array $b) use ($urgencyRank): int {
            $byUrgency = $urgencyRank[$a['urgency']] <=> $urgencyRank[$b['urgency']];
            if ($byUrgency !== 0) {
                return $byUrgency;
            }

            return ($a['days_left'] ?? PHP_INT_MAX) <=> ($b['days_left'] ?? PHP_INT_MAX);
        });
        $items = array_slice($items, 0, $limit);

        $warehouses = [];
        foreach ($items as $item) {
            $wid = $item['warehouse_id'];
            if (! isset($warehouses[$wid])) {
                $warehouses[$wid] = [
                    'warehouse_id'        => $wid,
                    'warehouse_name'      => $item['warehouse_name'],
                    'items_to_restock'    => 0,
                    'estimated_cost'      => 0.0,
                ];
            }
            if ($item['recommended_qty'] > 0) {
                $warehouses[$wid]['items_to_restock']++;
                $warehouses[$wid]['estimated_cost'] += $item['estimated_cost'];
            }
        }

        return $base + ['items' => $items, 'warehouses' => array_values($warehouses)];
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function computeItem(array $row, float $outQty, float $onOrderQty, int $lookbackDays, int $coverDays): array
    {
        $qty          = (float) $row['quantity'];
        $minStock     = (float) $row['min_stock'];
        $allowDecimal = (int) ($row['allow_decimal'] ?? 0) === 1;
        $avgDaily     = $outQty / $lookbackDays;
        $daysLeft     = $avgDaily > 0 ? round(max(0.0, $qty) / $avgDaily, 1) : null;

        if ($avgDaily > 0) {
            $target = $avgDaily * $coverDays + $minStock;
            $basis  = sprintf(
                'Rata-rata keluar %s/hari selama %d hari terakhir. Target %d hari + stok minimum %s.',
                $this->fmt($avgDaily),
                $lookbackDays,
                $coverDays,
                $this->fmt($minStock)
            );
        } else {
            $target = $minStock * 2;
            $basis  = $minStock > 0
                ? 'Tidak ada barang keluar dalam ' . $lookbackDays . ' hari terakhir. Target 2 × stok minimum.'
                : 'Tidak ada barang keluar dan stok minimum belum diatur.';
        }

        $recommended = max(0.0, $target - $qty - $onOrderQty);
        $recommended = $allowDecimal ? round($recommended, 2) : (float) ceil($recommended - 1e-9);

        if ($qty <= 0 && ($avgDaily > 0 || $minStock > 0)) {
            $urgency = 'habis';
        } elseif (($daysLeft !== null && $daysLeft <= 3) || ($minStock > 0 && $qty <= $minStock)) {
            $urgency = 'kritis';
        } elseif ($recommended > 0) {
            $urgency = 'perlu';
        } else {
            $urgency = 'aman';
        }

        $price = (float) ($row['purchase_price'] ?? 0);

        return [
            'warehouse_id'    => (int) $row['warehouse_id'],
            'warehouse_name'  => (string) $row['warehouse_name'],
            'product_id'      => (int) $row['product_id'],
            'sku'             => (string) $row['sku'],
            'product_name'    => (string) $row['product_name'],
            'unit_name'       => (string) $row['unit_name'],
            'allow_decimal'   => $allowDecimal,
            'current_qty'     => $qty,
            'on_order_qty'    => round($onOrderQty, 3),
            'min_stock'       => $minStock,
            'out_qty_period'  => round($outQty, 2),
            'avg_daily_out'   => round($avgDaily, 2),
            'days_left'       => $daysLeft,
            'recommended_qty' => $recommended,
            'estimated_cost'  => round($recommended * $price, 2),
            'urgency'         => $urgency,
            'basis'           => $basis,
        ];
    }

    private function fmt(float $n): string
    {
        return rtrim(rtrim(number_format($n, 2, ',', '.'), '0'), ',');
    }
}
