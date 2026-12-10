<?php

namespace App\Libraries;

use App\Enums\UserRole;
use Config\Database;

class InventoryService
{
    private PermissionService $permissions;
    private ActivityLogger $logger;

    public function __construct(?PermissionService $permissions = null, ?ActivityLogger $logger = null)
    {
        $this->permissions = $permissions ?? new PermissionService();
        $this->logger      = $logger ?? new ActivityLogger();
    }

    public static function stockStatus(float $qty, float $minStock): string
    {
        if ($qty <= 0.0) {
            return 'out';
        }

        if ($minStock > 0.0 && $qty <= $minStock) {
            return 'low';
        }

        return 'available';
    }

    /**
     * @return array{
     *     warehouses: list<array<string, mixed>>,
     *     products: list<array<string, mixed>>,
     *     matrix: array<int, array<int, array{quantity: string, min_stock: string, status: string}>>,
     *     totals: array<int, string>,
     *     total: int,
     *     page: int,
     *     per_page: int
     * }
     */
    public function getMatrix(int $userId, string $search = '', ?int $tenantId = null, int $page = 1, int $perPage = 20): array
    {
        $tid        = $tenantId ?? (int) TenantContext::id();
        $warehouses = $this->permissions->getAccessibleWarehouses($userId, $tid);
        $db         = Database::connect();

        $prodBuilder = $db->table('products p')
            ->select('p.id, p.uuid, p.sku, p.name, p.default_min_stock, u.name AS unit_name, u.allow_decimal')
            ->join('units u', 'u.tenant_id = p.tenant_id AND u.id = p.unit_id')
            ->where('p.tenant_id', $tid)
            ->where('p.archived_at IS NULL', null, false);

        $search = trim($search);
        if ($search !== '') {
            $prodBuilder->groupStart()
                ->like('p.name', $search)
                ->orLike('p.sku', $search)
                ->orLike('p.barcode', $search)
                ->groupEnd();
        }

        $total  = (int) $prodBuilder->countAllResults(false);
        $offset = max(0, ($page - 1) * $perPage);
        $products = $prodBuilder->orderBy('p.name', 'ASC')->limit($perPage, $offset)->get()->getResultArray();

        $warehouseIds = array_map(static fn (array $w): int => (int) $w['id'], $warehouses);
        $productIds   = array_map(static fn (array $p): int => (int) $p['id'], $products);

        $matrix = [];
        $totals = [];

        if ($warehouseIds !== [] && $productIds !== []) {
            $rows = $db->table('warehouse_stocks')
                ->where('tenant_id', $tid)
                ->whereIn('warehouse_id', $warehouseIds)
                ->whereIn('product_id', $productIds)
                ->get()
                ->getResultArray();

            foreach ($rows as $row) {
                $pid = (int) $row['product_id'];
                $wid = (int) $row['warehouse_id'];
                $qty = (string) $row['quantity'];
                $min = (string) $row['min_stock'];

                $matrix[$pid][$wid] = [
                    'quantity'  => $qty,
                    'min_stock' => $min,
                    'status'    => self::stockStatus((float) $qty, (float) $min),
                ];
            }
        }

        foreach ($products as $p) {
            $pid        = (int) $p['id'];
            $totalMilli = 0;
            foreach ($warehouseIds as $wid) {
                if (isset($matrix[$pid][$wid])) {
                    $totalMilli += (int) round((float) $matrix[$pid][$wid]['quantity'] * 1000);
                }
            }
            $totals[$pid] = number_format($totalMilli / 1000, 3, '.', '');
        }

        return [
            'warehouses' => $warehouses,
            'products'   => $products,
            'matrix'     => $matrix,
            'totals'     => $totals,
            'total'      => $total,
            'page'       => $page,
            'per_page'   => $perPage,
        ];
    }

    /**
     * @return array{warehouse: array<string, mixed>, items: list<array<string, mixed>>, total: int, page: int, per_page: int}|null
     */
    public function getWarehouseStock(
        int $userId,
        int $warehouseId,
        string $search = '',
        string $statusFilter = '',
        ?int $tenantId = null,
        int $page = 1,
        int $perPage = 20
    ): ?array {
        $tid        = $tenantId ?? (int) TenantContext::id();
        $accessible = $this->permissions->getAccessibleWarehouses($userId, $tid);
        $warehouse  = null;
        foreach ($accessible as $w) {
            if ((int) $w['id'] === $warehouseId) {
                $warehouse = $w;
                break;
            }
        }

        if ($warehouse === null) {
            return null;
        }

        $db = Database::connect();

        $builder = $db->table('products p')
            ->select('p.id AS product_id, p.sku, p.name AS product_name, p.default_min_stock, u.name AS unit_name, u.allow_decimal, COALESCE(ws.quantity, 0.000) AS quantity, COALESCE(ws.min_stock, p.default_min_stock) AS min_stock')
            ->join('units u', 'u.tenant_id = p.tenant_id AND u.id = p.unit_id')
            ->join('warehouse_stocks ws', 'ws.tenant_id = p.tenant_id AND ws.product_id = p.id AND ws.warehouse_id = ' . $warehouseId, 'left')
            ->where('p.tenant_id', $tid)
            ->where('p.archived_at IS NULL', null, false);

        $search = trim($search);
        if ($search !== '') {
            $builder->groupStart()
                ->like('p.name', $search)
                ->orLike('p.sku', $search)
                ->orLike('p.barcode', $search)
                ->groupEnd();
        }

        if ($statusFilter === 'out') {
            $builder->where('COALESCE(ws.quantity, 0) <= 0', null, false);
        } elseif ($statusFilter === 'low') {
            $builder->where('COALESCE(ws.quantity, 0) > 0 AND COALESCE(ws.min_stock, p.default_min_stock) > 0 AND COALESCE(ws.quantity, 0) <= COALESCE(ws.min_stock, p.default_min_stock)', null, false);
        } elseif ($statusFilter === 'available') {
            $builder->where('COALESCE(ws.quantity, 0) > 0 AND (COALESCE(ws.min_stock, p.default_min_stock) <= 0 OR COALESCE(ws.quantity, 0) > COALESCE(ws.min_stock, p.default_min_stock))', null, false);
        }

        $total  = (int) $builder->countAllResults(false);
        $offset = max(0, ($page - 1) * $perPage);
        $rows   = $builder->orderBy('p.name', 'ASC')->limit($perPage, $offset)->get()->getResultArray();
        $items  = [];

        foreach ($rows as $row) {
            $row['stock_status'] = self::stockStatus((float) $row['quantity'], (float) $row['min_stock']);
            $items[]             = $row;
        }

        return [
            'warehouse' => $warehouse,
            'items'     => $items,
            'total'     => $total,
            'page'      => $page,
            'per_page'  => $perPage,
        ];
    }

    /**
     * @return array{ok: bool, error?: string}
     */
    public function updateMinStock(int $userId, int $warehouseId, int $productId, string $minStockRaw, ?int $tenantId = null): array
    {
        $tid = $tenantId ?? (int) TenantContext::id();
        $db  = Database::connect();

        $user = $db->table('users')
            ->select('role, is_active')
            ->where('tenant_id', $tid)
            ->where('id', $userId)
            ->where('is_active', 1)
            ->get()
            ->getRowArray();

        if (! is_array($user) || $user['role'] !== UserRole::OWNER) {
            return ['ok' => false, 'error' => 'Hanya Owner yang dapat mengatur minimum stok.'];
        }

        $warehouse = $db->table('warehouses')
            ->where('tenant_id', $tid)
            ->where('id', $warehouseId)
            ->where('archived_at IS NULL', null, false)
            ->get()
            ->getRowArray();
        if (! is_array($warehouse)) {
            return ['ok' => false, 'error' => 'Gudang tidak ditemukan.'];
        }

        $product = $db->table('products p')
            ->select('p.id, u.allow_decimal')
            ->join('units u', 'u.tenant_id = p.tenant_id AND u.id = p.unit_id')
            ->where('p.tenant_id', $tid)
            ->where('p.id', $productId)
            ->where('p.archived_at IS NULL', null, false)
            ->get()
            ->getRowArray();
        if (! is_array($product)) {
            return ['ok' => false, 'error' => 'Produk tidak ditemukan.'];
        }

        $normalized = str_replace(',', '.', trim($minStockRaw));
        if ($normalized === '' || ! is_numeric($normalized) || (float) $normalized < 0) {
            return ['ok' => false, 'error' => 'Minimum stok harus berupa angka >= 0.'];
        }
        if ((int) $product['allow_decimal'] === 0 && floor((float) $normalized) != (float) $normalized) {
            return ['ok' => false, 'error' => 'Satuan produk ini tidak mengizinkan desimal.'];
        }

        $formatted = number_format((float) $normalized, 3, '.', '');
        $now       = gmdate('Y-m-d H:i:s');

        $db->query(
            'INSERT INTO warehouse_stocks (tenant_id, warehouse_id, product_id, quantity, min_stock, updated_at) VALUES (?, ?, ?, 0.000, ?, ?) ON DUPLICATE KEY UPDATE min_stock = VALUES(min_stock), updated_at = VALUES(updated_at)',
            [$tid, $warehouseId, $productId, $formatted, $now]
        );

        $this->logger->log('inventory.min_stock_updated', 'warehouse_stock', null, [
            'warehouse_id' => $warehouseId,
            'product_id'   => $productId,
            'min_stock'    => $formatted,
        ], $tid, $userId);

        return ['ok' => true];
    }
}
