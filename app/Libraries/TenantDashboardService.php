<?php

namespace App\Libraries;

use Config\Database;

class TenantDashboardService
{
    private PermissionService $permissions;

    public function __construct(?PermissionService $permissions = null)
    {
        $this->permissions = $permissions ?? new PermissionService();
    }

    /**
     * @return array{
     *     warehouse_count: int,
     *     active_product_count: int,
     *     total_quantity: string,
     *     low_stock_count: int,
     *     out_of_stock_count: int,
     *     low_stock_items: list<array<string, mixed>>,
     *     recent_transactions: list<array<string, mixed>>,
     *     warehouse_summaries: list<array<string, mixed>>
     * }
     */
    public function getDashboard(int $userId, ?int $tenantId = null): array
    {
        $tid          = $tenantId ?? (int) TenantContext::id();
        $db           = Database::connect();
        $warehouses   = $this->permissions->getAccessibleWarehouses($userId, $tid);
        $warehouseIds = array_map(static fn (array $w): int => (int) $w['id'], $warehouses);

        $activeProductCount = (int) $db->table('products')
            ->where('tenant_id', $tid)
            ->where('archived_at IS NULL', null, false)
            ->countAllResults();

        if ($warehouseIds === []) {
            return [
                'warehouse_count'      => 0,
                'active_product_count' => $activeProductCount,
                'total_quantity'       => '0.000',
                'low_stock_count'      => 0,
                'out_of_stock_count'   => 0,
                'low_stock_items'      => [],
                'recent_transactions'  => [],
                'warehouse_summaries'  => [],
            ];
        }

        $aggRows = $db->table('warehouse_stocks ws')
            ->select(
                'ws.warehouse_id, '
                . 'COUNT(*) AS item_count, '
                . 'COALESCE(SUM(ws.quantity), 0) AS total_qty, '
                . 'SUM(CASE WHEN ws.quantity <= 0 THEN 1 ELSE 0 END) AS out_count, '
                . 'SUM(CASE WHEN ws.quantity > 0 AND ws.min_stock > 0 AND ws.quantity <= ws.min_stock THEN 1 ELSE 0 END) AS low_count',
                false
            )
            ->join('products p', 'p.tenant_id = ws.tenant_id AND p.id = ws.product_id')
            ->where('ws.tenant_id', $tid)
            ->whereIn('ws.warehouse_id', $warehouseIds)
            ->where('p.archived_at IS NULL', null, false)
            ->groupBy('ws.warehouse_id')
            ->get()
            ->getResultArray();

        $aggByWh = [];
        foreach ($aggRows as $r) {
            $aggByWh[(int) $r['warehouse_id']] = $r;
        }

        $totalMilli         = 0;
        $lowCount           = 0;
        $outCount           = 0;
        $warehouseSummaries = [];

        foreach ($warehouses as $w) {
            $wid    = (int) $w['id'];
            $r      = $aggByWh[$wid] ?? null;
            $milli  = $r !== null ? (int) round((float) $r['total_qty'] * 1000) : 0;
            $whLow  = $r !== null ? (int) $r['low_count'] : 0;
            $whOut  = $r !== null ? (int) $r['out_count'] : 0;
            $totalMilli += $milli;
            $lowCount   += $whLow;
            $outCount   += $whOut;

            $warehouseSummaries[] = [
                'id'             => $wid,
                'uuid'           => (string) ($w['uuid'] ?? ''),
                'code'           => $w['code'],
                'name'           => $w['name'],
                'item_count'     => $r !== null ? (int) $r['item_count'] : 0,
                'alert_count'    => $whLow + $whOut,
                'total_quantity' => number_format($milli / 1000, 3, '.', ''),
            ];
        }

        $lowItems = $db->table('warehouse_stocks ws')
            ->select('ws.warehouse_id, ws.product_id, ws.quantity, ws.min_stock, w.name AS warehouse_name, w.code AS warehouse_code, p.sku, p.name AS product_name, u.name AS unit_name, u.allow_decimal')
            ->join('warehouses w', 'w.tenant_id = ws.tenant_id AND w.id = ws.warehouse_id')
            ->join('products p', 'p.tenant_id = ws.tenant_id AND p.id = ws.product_id')
            ->join('units u', 'u.tenant_id = p.tenant_id AND u.id = p.unit_id')
            ->where('ws.tenant_id', $tid)
            ->whereIn('ws.warehouse_id', $warehouseIds)
            ->where('p.archived_at IS NULL', null, false)
            ->where('(ws.quantity <= 0 OR (ws.min_stock > 0 AND ws.quantity <= ws.min_stock))', null, false)
            ->orderBy('ws.quantity', 'ASC')
            ->limit(10)
            ->get()
            ->getResultArray();

        foreach ($lowItems as &$row) {
            $row['stock_status'] = InventoryService::stockStatus((float) $row['quantity'], (float) $row['min_stock']);
        }
        unset($row);

        $recentTransactions = $db->table('stock_transactions st')
            ->select('st.*, w.name AS warehouse_name, u.name AS creator_name')
            ->join('warehouses w', 'w.tenant_id = st.tenant_id AND w.id = st.warehouse_id')
            ->join('users u', 'u.tenant_id = st.tenant_id AND u.id = st.created_by')
            ->where('st.tenant_id', $tid)
            ->whereIn('st.warehouse_id', $warehouseIds)
            ->orderBy('st.id', 'DESC')
            ->limit(10)
            ->get()
            ->getResultArray();

        return [
            'warehouse_count'      => count($warehouses),
            'active_product_count' => $activeProductCount,
            'total_quantity'       => number_format($totalMilli / 1000, 3, '.', ''),
            'low_stock_count'      => $lowCount,
            'out_of_stock_count'   => $outCount,
            'low_stock_items'      => $lowItems,
            'recent_transactions'  => $recentTransactions,
            'warehouse_summaries'  => $warehouseSummaries,
        ];
    }

    /**
     * Computes live onboarding quest progress for tenant Owner from database state.
     *
     * @return array{
     *     completed_count: int,
     *     total_count: int,
     *     percent: int,
     *     all_done: bool,
     *     steps: list<array{key: string, title: string, description: string, url: string, cta: string, done: bool}>
     * }
     */
    public function getOnboardingQuest(?int $tenantId = null): array
    {
        $tid = $tenantId ?? (int) TenantContext::id();
        $db  = Database::connect();

        $hasWarehouse = $db->table('warehouses')
            ->select('id')
            ->where('tenant_id', $tid)
            ->where('archived_at IS NULL', null, false)
            ->limit(1)
            ->get()
            ->getRowArray() !== null;

        $hasProduct = $db->table('products')
            ->select('id')
            ->where('tenant_id', $tid)
            ->where('archived_at IS NULL', null, false)
            ->limit(1)
            ->get()
            ->getRowArray() !== null;

        $txTypes = $db->table('stock_transactions')
            ->select('type')
            ->where('tenant_id', $tid)
            ->whereIn('type', ['in', 'out', 'adjustment'])
            ->groupBy('type')
            ->get()
            ->getResultArray();
        $txTypeSet        = array_column($txTypes, 'type');
        $hasStockIn       = in_array('in', $txTypeSet, true);
        $hasStockOutOrAdj = in_array('out', $txTypeSet, true) || in_array('adjustment', $txTypeSet, true);

        $hasTeam = $db->table('users')
            ->select('id')
            ->where('tenant_id', $tid)
            ->where('role', 'warehouse_admin')
            ->limit(1)
            ->get()
            ->getRowArray() !== null;

        $hasAgentSettings = $db->table('agent_settings')
            ->select('tenant_id')
            ->where('tenant_id', $tid)
            ->get()
            ->getRowArray() !== null;

        $steps = [
            [
                'key'         => 'warehouse',
                'title'       => 'Buat Gudang Pertama',
                'description' => 'Tambahkan minimal 1 lokasi gudang atau toko tempat barang disimpan.',
                'url'         => '/warehouses?open=create',
                'cta'         => 'Buat Gudang',
                'done'        => $hasWarehouse,
            ],
            [
                'key'         => 'product',
                'title'       => 'Daftarkan Produk Pertama',
                'description' => 'Buat minimal 1 produk lengkap dengan SKU, satuan, dan minimum stok.',
                'url'         => '/products?open=create',
                'cta'         => 'Tambah Produk',
                'done'        => $hasProduct,
            ],
            [
                'key'         => 'stock_in',
                'title'       => 'Catat Stok Masuk Awal',
                'description' => 'Masukkan saldo awal barang ke gudang lewat transaksi Stok Masuk.',
                'url'         => '/transactions?open_tx=in',
                'cta'         => 'Stok Masuk',
                'done'        => $hasStockIn,
            ],
            [
                'key'         => 'stock_out',
                'title'       => 'Catat Stok Keluar atau Opname',
                'description' => 'Uji pencatatan barang keluar atau stok opname untuk melihat riwayat ledger.',
                'url'         => '/transactions?open_tx=out',
                'cta'         => 'Stok Keluar',
                'done'        => $hasStockOutOrAdj,
            ],
            [
                'key'         => 'team',
                'title'       => 'Undang Admin Gudang',
                'description' => 'Buat akun Admin Gudang dan atur gudang serta permission yang diizinkan.',
                'url'         => '/users?open=create',
                'cta'         => 'Tambah Admin',
                'done'        => $hasTeam,
            ],
            [
                'key'         => 'agent',
                'title'       => 'Atur Otonomi Agen',
                'description' => 'Tentukan kapan agen boleh membuat pesanan sendiri, kapan harus bertanya, dan aksi apa yang tidak boleh ia lakukan.',
                'url'         => '/agent/settings',
                'cta'         => 'Atur Agen',
                'done'        => $hasAgentSettings,
            ],
        ];

        $completed = count(array_filter($steps, static fn (array $s): bool => $s['done']));
        $total     = count($steps);

        return [
            'completed_count' => $completed,
            'total_count'     => $total,
            'percent'         => (int) round(($completed / $total) * 100),
            'all_done'        => $completed === $total,
            'steps'           => $steps,
        ];
    }
}
