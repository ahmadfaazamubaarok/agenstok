<?php

namespace App\Libraries;

use App\Enums\TransactionType;
use Config\Database;

class TransactionQueryService
{
    private PermissionService $permissions;

    public function __construct(?PermissionService $permissions = null)
    {
        $this->permissions = $permissions ?? new PermissionService();
    }

    /**
     * @param array<string, mixed> $filters
     * @return array{items: list<array<string, mixed>>, total: int, page: int, per_page: int}
     */
    public function listTransactions(int $userId, array $filters = [], int $page = 1, int $perPage = 20): array
    {
        $tenantId     = (int) TenantContext::id();
        $warehouseIds = $this->permissions->getAccessibleWarehouseIds($userId, $tenantId);

        if ($warehouseIds === []) {
            return ['items' => [], 'total' => 0, 'page' => $page, 'per_page' => $perPage];
        }

        $db      = Database::connect();
        $builder = $db->table('stock_transactions st')
            ->select('st.*, w.name AS warehouse_name, w.code AS warehouse_code, u.name AS creator_name')
            ->join('warehouses w', 'w.tenant_id = st.tenant_id AND w.id = st.warehouse_id')
            ->join('users u', 'u.tenant_id = st.tenant_id AND u.id = st.created_by')
            ->where('st.tenant_id', $tenantId)
            ->whereIn('st.warehouse_id', $warehouseIds);

        if (! empty($filters['date_from'])) {
            $builder->where('st.transaction_date >=', (string) $filters['date_from']);
        }
        if (! empty($filters['date_to'])) {
            $builder->where('st.transaction_date <=', (string) $filters['date_to']);
        }
        if (! empty($filters['type']) && in_array((string) $filters['type'], TransactionType::ALL, true)) {
            $builder->where('st.type', (string) $filters['type']);
        }
        if (! empty($filters['warehouse_id'])) {
            $wid = (int) $filters['warehouse_id'];
            if (in_array($wid, $warehouseIds, true)) {
                $builder->where('st.warehouse_id', $wid);
            } else {
                return ['items' => [], 'total' => 0, 'page' => $page, 'per_page' => $perPage];
            }
        }
        if (! empty($filters['created_by'])) {
            $builder->where('st.created_by', (int) $filters['created_by']);
        }
        if (! empty($filters['product_id'])) {
            $pid = (int) $filters['product_id'];
            $builder->where(
                'EXISTS (SELECT 1 FROM stock_transaction_items sti WHERE sti.tenant_id = st.tenant_id AND sti.transaction_id = st.id AND sti.product_id = ' . $pid . ')',
                null,
                false
            );
        }

        $total  = (int) $builder->countAllResults(false);
        $offset = max(0, ($page - 1) * $perPage);
        $items  = $builder->orderBy('st.id', 'DESC')->limit($perPage, $offset)->get()->getResultArray();

        return [
            'items'    => $items,
            'total'    => $total,
            'page'     => $page,
            'per_page' => $perPage,
        ];
    }

    public function findDetailByUuid(int $userId, string $uuid): ?array
    {
        if (! Uuid::isValid($uuid)) {
            return null;
        }

        $row = Database::connect()->table('stock_transactions')
            ->select('id')
            ->where('tenant_id', (int) TenantContext::id())
            ->where('uuid', $uuid)
            ->get()
            ->getRowArray();

        if (! is_array($row)) {
            return null;
        }

        return $this->findDetail($userId, (int) $row['id']);
    }

    /**
     * @return array{
     *     transaction: array<string, mixed>,
     *     items: list<array<string, mixed>>,
     *     reversed_by: array<string, mixed>|null,
     *     reverses: array<string, mixed>|null
     * }|null
     */
    public function findDetail(int $userId, int $transactionId): ?array
    {
        $tenantId = (int) TenantContext::id();
        $db       = Database::connect();

        $tx = $db->table('stock_transactions st')
            ->select('st.*, w.name AS warehouse_name, w.code AS warehouse_code, u.name AS creator_name')
            ->join('warehouses w', 'w.tenant_id = st.tenant_id AND w.id = st.warehouse_id')
            ->join('users u', 'u.tenant_id = st.tenant_id AND u.id = st.created_by')
            ->where('st.tenant_id', $tenantId)
            ->where('st.id', $transactionId)
            ->get()
            ->getRowArray();

        if (! is_array($tx)) {
            return null;
        }

        if (! $this->permissions->hasWarehouseAccess($userId, (int) $tx['warehouse_id'], $tenantId)) {
            return null;
        }

        $items = $db->table('stock_transaction_items sti')
            ->select('sti.*, p.sku, p.name AS product_name, u.name AS unit_name, u.allow_decimal')
            ->join('products p', 'p.tenant_id = sti.tenant_id AND p.id = sti.product_id')
            ->join('units u', 'u.tenant_id = p.tenant_id AND u.id = p.unit_id')
            ->where('sti.tenant_id', $tenantId)
            ->where('sti.transaction_id', $transactionId)
            ->orderBy('sti.id', 'ASC')
            ->get()
            ->getResultArray();

        $reversedBy = $db->table('stock_transactions')
            ->select('id, uuid, transaction_no, created_at')
            ->where('tenant_id', $tenantId)
            ->where('reverses_transaction_id', $transactionId)
            ->get()
            ->getRowArray();

        $reverses = null;
        if ($tx['reverses_transaction_id'] !== null) {
            $reverses = $db->table('stock_transactions')
                ->select('id, uuid, transaction_no')
                ->where('tenant_id', $tenantId)
                ->where('id', (int) $tx['reverses_transaction_id'])
                ->get()
                ->getRowArray();
        }

        return [
            'transaction' => $tx,
            'items'       => $items,
            'reversed_by' => is_array($reversedBy) ? $reversedBy : null,
            'reverses'    => is_array($reverses) ? $reverses : null,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getWarehouseProducts(int $userId, int $warehouseId, string $search = ''): array
    {
        $tenantId = (int) TenantContext::id();
        if (! $this->permissions->hasWarehouseAccess($userId, $warehouseId, $tenantId)) {
            return [];
        }

        $db      = Database::connect();
        $builder = $db->table('products p')
            ->select('p.id, p.sku, p.barcode, p.name, p.purchase_price, p.selling_price, u.name AS unit_name, u.allow_decimal, COALESCE(ws.quantity, 0.000) AS current_stock')
            ->join('units u', 'u.tenant_id = p.tenant_id AND u.id = p.unit_id')
            ->join('warehouse_stocks ws', 'ws.tenant_id = p.tenant_id AND ws.product_id = p.id AND ws.warehouse_id = ' . $warehouseId, 'left')
            ->where('p.tenant_id', $tenantId)
            ->where('p.archived_at IS NULL', null, false);

        $search = trim($search);
        if ($search !== '') {
            $builder->groupStart()
                ->like('p.name', $search)
                ->orLike('p.sku', $search)
                ->orLike('p.barcode', $search)
                ->groupEnd();
        }

        return $builder->orderBy('p.name', 'ASC')->limit(100)->get()->getResultArray();
    }
}
