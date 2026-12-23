<?php

namespace App\Libraries;

use App\Models\WarehouseModel;
use App\Models\WarehouseStockModel;
use Config\Database;

class WarehouseService
{
    private WarehouseModel $warehouses;
    private ActivityLogger $logger;
    private PlanLimitService $limits;

    public function __construct(
        ?WarehouseModel $warehouses = null,
        ?ActivityLogger $logger = null,
        ?PlanLimitService $limits = null
    ) {
        $this->warehouses = $warehouses ?? new WarehouseModel();
        $this->logger     = $logger ?? new ActivityLogger();
        $this->limits     = $limits ?? new PlanLimitService();
    }

    private function forgetWarehouseCache(): void
    {
        $tenantId = TenantContext::id();
        if ($tenantId !== null) {
            PermissionService::forgetTenantWarehouses((int) $tenantId);
        }
    }

    /**
     * @return array{items: list<array<string, mixed>>, pager: \CodeIgniter\Pager\Pager}
     */
    public function list(string $search = '', string $archiveFilter = 'active', int $perPage = 20): array
    {
        $model  = new WarehouseModel();
        $search = trim($search);

        if ($search !== '') {
            $model->groupStart()
                ->like('name', $search)
                ->orLike('code', $search)
                ->groupEnd();
        }

        if ($archiveFilter === 'active') {
            $model->where('archived_at IS NULL', null, false);
        } elseif ($archiveFilter === 'archived') {
            $model->where('archived_at IS NOT NULL', null, false);
        }

        $model->orderBy('name', 'ASC');

        return [
            'items' => $model->paginate($perPage),
            'pager' => $model->pager,
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{ok: bool, errors?: array<string, string>, id?: int}
     */
    public function create(array $input, int $actorUserId): array
    {
        if (! $this->limits->canCreateWarehouse()) {
            return ['ok' => false, 'errors' => ['general' => lang('Catalog.planLimitReached')]];
        }

        $errors = $this->validate($input);
        if ($errors !== []) {
            return ['ok' => false, 'errors' => $errors];
        }

        $code = strtoupper(trim((string) $input['code']));
        $id   = (int) (new WarehouseModel())->insert([
            'code'      => $code,
            'name'      => trim((string) $input['name']),
            'address'   => $this->nullableText($input['address'] ?? null),
            'phone'     => $this->nullableText($input['phone'] ?? null),
            'is_active' => 1,
        ], true);

        $this->logger->log('warehouse.created', 'warehouse', $id, ['code' => $code], null, $actorUserId);
        $this->forgetWarehouseCache();

        return ['ok' => true, 'id' => $id];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{ok: bool, errors?: array<string, string>}
     */
    public function update(int $id, array $input, int $actorUserId): array
    {
        $existing = (new WarehouseModel())->find($id);
        if (! is_array($existing)) {
            return ['ok' => false, 'errors' => ['general' => lang('Catalog.warehouseNotFound')]];
        }

        $errors = $this->validate($input, $id);
        if ($errors !== []) {
            return ['ok' => false, 'errors' => $errors];
        }

        $code = strtoupper(trim((string) $input['code']));
        (new WarehouseModel())->update($id, [
            'code'      => $code,
            'name'      => trim((string) $input['name']),
            'address'   => $this->nullableText($input['address'] ?? null),
            'phone'     => $this->nullableText($input['phone'] ?? null),
            'is_active' => isset($input['is_active']) && (string) $input['is_active'] === '0' ? 0 : 1,
        ]);

        $this->logger->log('warehouse.updated', 'warehouse', $id, ['code' => $code], null, $actorUserId);
        $this->forgetWarehouseCache();

        return ['ok' => true];
    }

    /**
     * @return array{ok: bool, error?: string}
     */
    public function archive(int $id, int $actorUserId): array
    {
        $existing = (new WarehouseModel())->find($id);
        if (! is_array($existing)) {
            return ['ok' => false, 'error' => lang('Catalog.warehouseNotFound')];
        }

        if ($existing['archived_at'] !== null) {
            return ['ok' => true];
        }

        $hasStock = (new WarehouseStockModel())
            ->where('warehouse_id', $id)
            ->where('quantity >', 0)
            ->countAllResults() > 0;

        if ($hasStock) {
            return ['ok' => false, 'error' => lang('Catalog.warehouseArchiveHasStock')];
        }

        if ((new PurchaseOrderService())->hasOpenOrder((int) $existing['tenant_id'], 'po.warehouse_id', $id)) {
            return ['ok' => false, 'error' => lang('Catalog.warehouseArchiveHasOpenOrder')];
        }

        (new WarehouseModel())->update($id, [
            'archived_at' => gmdate('Y-m-d H:i:s'),
            'is_active'   => 0,
        ]);

        $this->logger->log('warehouse.archived', 'warehouse', $id, [], null, $actorUserId);
        $this->forgetWarehouseCache();

        return ['ok' => true];
    }

    /**
     * @return array{ok: bool, error?: string}
     */
    public function restore(int $id, int $actorUserId): array
    {
        $existing = (new WarehouseModel())->find($id);
        if (! is_array($existing)) {
            return ['ok' => false, 'error' => lang('Catalog.warehouseNotFound')];
        }

        if ($existing['archived_at'] === null) {
            return ['ok' => true];
        }

        if (! $this->limits->canCreateWarehouse()) {
            return ['ok' => false, 'error' => lang('Catalog.planLimitReached')];
        }

        (new WarehouseModel())->update($id, [
            'archived_at' => null,
            'is_active'   => 1,
        ]);

        $this->logger->log('warehouse.restored', 'warehouse', $id, [], null, $actorUserId);
        $this->forgetWarehouseCache();

        return ['ok' => true];
    }

    /**
     * @return array{
     *     warehouse: array<string, mixed>,
     *     stocks: list<array<string, mixed>>,
     *     recent_transactions: list<array<string, mixed>>,
     *     assigned_admins: list<array<string, mixed>>
     * }|null
     */
    public function detail(int $id): ?array
    {
        $warehouse = (new WarehouseModel())->find($id);
        if (! is_array($warehouse)) {
            return null;
        }

        $tenantId = (int) TenantContext::id();
        $db       = Database::connect();

        $stocks = $db->table('warehouse_stocks ws')
            ->select('ws.quantity, ws.min_stock, p.id AS product_id, p.sku, p.name AS product_name, u.name AS unit_name, u.allow_decimal')
            ->join('products p', 'p.tenant_id = ws.tenant_id AND p.id = ws.product_id')
            ->join('units u', 'u.tenant_id = p.tenant_id AND u.id = p.unit_id')
            ->where('ws.tenant_id', $tenantId)
            ->where('ws.warehouse_id', $id)
            ->orderBy('p.name', 'ASC')
            ->limit(50)
            ->get()
            ->getResultArray();

        $recentTransactions = $db->table('stock_transactions')
            ->where('tenant_id', $tenantId)
            ->where('warehouse_id', $id)
            ->orderBy('id', 'DESC')
            ->limit(10)
            ->get()
            ->getResultArray();

        $assignedAdmins = $db->table('warehouse_user_access wua')
            ->select('u.id, u.name, u.email, u.is_active')
            ->join('users u', 'u.tenant_id = wua.tenant_id AND u.id = wua.user_id')
            ->where('wua.tenant_id', $tenantId)
            ->where('wua.warehouse_id', $id)
            ->orderBy('u.name', 'ASC')
            ->get()
            ->getResultArray();

        return [
            'warehouse'           => $warehouse,
            'stocks'              => $stocks,
            'recent_transactions' => $recentTransactions,
            'assigned_admins'     => $assignedAdmins,
        ];
    }

    public function suggestCode(): string
    {
        $row = Database::connect()->table('warehouses')
            ->select('MAX(CAST(SUBSTRING(code, 5) AS UNSIGNED)) AS max_num', false)
            ->where('tenant_id', (int) TenantContext::id())
            ->like('code', 'GDG-', 'after')
            ->get()
            ->getRowArray();

        $next = max(1, (int) ($row['max_num'] ?? 0) + 1);

        return 'GDG-' . str_pad((string) $next, 2, '0', STR_PAD_LEFT);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, string>
     */
    private function validate(array $input, ?int $excludeId = null): array
    {
        $errors = [];
        $code   = strtoupper(trim((string) ($input['code'] ?? '')));
        $name   = trim((string) ($input['name'] ?? ''));

        if ($code === '' || ! preg_match('/^[A-Z0-9_-]{2,32}$/', $code)) {
            $errors['code'] = 'Kode gudang wajib 2–32 karakter (huruf kapital, angka, _ atau -).';
        } else {
            $q = (new WarehouseModel())->where('code', $code);
            if ($excludeId !== null) {
                $q->where('id !=', $excludeId);
            }
            if ($q->first() !== null) {
                $errors['code'] = 'Kode gudang sudah digunakan.';
            }
        }

        if ($name === '' || mb_strlen($name) > 150) {
            $errors['name'] = 'Nama gudang wajib diisi (maks. 150 karakter).';
        }

        return $errors;
    }

    private function nullableText(mixed $val): ?string
    {
        $trimmed = trim((string) ($val ?? ''));

        return $trimmed === '' ? null : $trimmed;
    }
}
