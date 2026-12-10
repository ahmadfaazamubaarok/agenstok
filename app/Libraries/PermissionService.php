<?php

namespace App\Libraries;

use App\Enums\PermissionKey;
use App\Enums\UserRole;
use Config\Database;

class PermissionService
{
    /** @var array<string, array<string, mixed>|null> */
    private static array $userCache = [];

    /** @var array<string, list<string>> */
    private static array $permCache = [];

    /** @var array<string, list<array<string, mixed>>> */
    private static array $warehouseCache = [];

    public static function clearCache(): void
    {
        self::$userCache      = [];
        self::$permCache      = [];
        self::$warehouseCache = [];
    }

    /**
     * Buang cache satu user (dan cache gudangnya) setelah data user/permission
     * atau keanggotaan gudang berubah di request yang sama.
     */
    public static function forgetUser(int $tenantId, int $userId): void
    {
        $key = $tenantId . ':' . $userId;
        unset(self::$userCache[$key], self::$permCache[$key], self::$warehouseCache[$key]);
    }

    /**
     * Buang seluruh cache gudang untuk satu tenant (setelah gudang berubah status/arsip).
     */
    public static function forgetTenantWarehouses(int $tenantId): void
    {
        $prefix = $tenantId . ':';
        foreach (array_keys(self::$warehouseCache) as $key) {
            if (str_starts_with((string) $key, $prefix)) {
                unset(self::$warehouseCache[$key]);
            }
        }
    }

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            PermissionKey::STOCK_VIEW       => 'Lihat Stok Gudang',
            PermissionKey::STOCK_IN         => 'Catat Stok Masuk',
            PermissionKey::STOCK_OUT        => 'Catat Stok Keluar',
            PermissionKey::STOCK_ADJUST     => 'Catat Penyesuaian / Stok Opname',
            PermissionKey::TRANSACTION_VIEW => 'Lihat Riwayat Transaksi',
            PermissionKey::REPORT_VIEW      => 'Lihat Laporan Gudang',
        ];
    }

    public function hasPermission(int $userId, string $permissionKey, ?int $tenantId = null): bool
    {
        return in_array($permissionKey, $this->getPermissions($userId, $tenantId), true);
    }

    /**
     * @return list<string>
     */
    public function getPermissions(int $userId, ?int $tenantId = null): array
    {
        $tid  = $tenantId ?? TenantContext::id();
        $user = $this->findActiveTenantUser($userId, $tid);
        if ($user === null) {
            return [];
        }

        if ($user['role'] === UserRole::OWNER) {
            return PermissionKey::ALL;
        }

        if ($user['role'] !== UserRole::WAREHOUSE_ADMIN) {
            return [];
        }

        $cacheKey = (int) $tid . ':' . $userId;
        if (isset(self::$permCache[$cacheKey])) {
            return self::$permCache[$cacheKey];
        }

        $rows = Database::connect()->table('user_permissions')
            ->select('permission_key')
            ->where('tenant_id', (int) $tid)
            ->where('user_id', $userId)
            ->get()
            ->getResultArray();

        return self::$permCache[$cacheKey] = array_values(array_map(static fn (array $r): string => (string) $r['permission_key'], $rows));
    }

    public function hasWarehouseAccess(int $userId, int $warehouseId, ?int $tenantId = null): bool
    {
        $tid  = $tenantId ?? TenantContext::id();
        $user = $this->findActiveTenantUser($userId, $tid);
        if ($user === null) {
            return false;
        }

        $db = Database::connect();

        if ($user['role'] === UserRole::OWNER) {
            return $db->table('warehouses')
                ->where('tenant_id', (int) $tid)
                ->where('id', $warehouseId)
                ->where('archived_at IS NULL', null, false)
                ->countAllResults() > 0;
        }

        if ($user['role'] !== UserRole::WAREHOUSE_ADMIN) {
            return false;
        }

        return $db->table('warehouse_user_access wua')
            ->join('warehouses w', 'w.tenant_id = wua.tenant_id AND w.id = wua.warehouse_id')
            ->where('wua.tenant_id', (int) $tid)
            ->where('wua.user_id', $userId)
            ->where('wua.warehouse_id', $warehouseId)
            ->where('w.archived_at IS NULL', null, false)
            ->where('w.is_active', 1)
            ->countAllResults() > 0;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getAccessibleWarehouses(int $userId, ?int $tenantId = null): array
    {
        $tid  = $tenantId ?? TenantContext::id();
        $user = $this->findActiveTenantUser($userId, $tid);
        if ($user === null) {
            return [];
        }

        $cacheKey = (int) $tid . ':' . $userId;
        if (isset(self::$warehouseCache[$cacheKey])) {
            return self::$warehouseCache[$cacheKey];
        }

        $db = Database::connect();

        if ($user['role'] === UserRole::OWNER) {
            return self::$warehouseCache[$cacheKey] = $db->table('warehouses')
                ->where('tenant_id', (int) $tid)
                ->where('archived_at IS NULL', null, false)
                ->where('is_active', 1)
                ->orderBy('name', 'ASC')
                ->get()
                ->getResultArray();
        }

        if ($user['role'] !== UserRole::WAREHOUSE_ADMIN) {
            return self::$warehouseCache[$cacheKey] = [];
        }

        return self::$warehouseCache[$cacheKey] = $db->table('warehouse_user_access wua')
            ->select('w.*')
            ->join('warehouses w', 'w.tenant_id = wua.tenant_id AND w.id = wua.warehouse_id')
            ->where('wua.tenant_id', (int) $tid)
            ->where('wua.user_id', $userId)
            ->where('w.archived_at IS NULL', null, false)
            ->where('w.is_active', 1)
            ->orderBy('w.name', 'ASC')
            ->get()
            ->getResultArray();
    }

    /**
     * @return list<int>
     */
    public function getAccessibleWarehouseIds(int $userId, ?int $tenantId = null): array
    {
        return array_map(
            static fn (array $w): int => (int) $w['id'],
            $this->getAccessibleWarehouses($userId, $tenantId)
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    private function findActiveTenantUser(int $userId, ?int $tenantId): ?array
    {
        if ($tenantId === null) {
            return null;
        }

        $cacheKey = $tenantId . ':' . $userId;
        if (array_key_exists($cacheKey, self::$userCache)) {
            return self::$userCache[$cacheKey];
        }

        $row = Database::connect()->table('users')
            ->select('id, tenant_id, role, is_active')
            ->where('id', $userId)
            ->where('tenant_id', $tenantId)
            ->where('is_active', 1)
            ->get()
            ->getRowArray();

        return self::$userCache[$cacheKey] = is_array($row) ? $row : null;
    }
}
