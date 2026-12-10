<?php

namespace App\Libraries;

use App\Enums\TenantStatus;
use App\Enums\UserRole;
use Config\Database;

class PlatformDashboardService
{
    /**
     * @return array{
     *     total_tenants: int,
     *     active_tenants: int,
     *     suspended_tenants: int,
     *     inactive_tenants: int,
     *     total_users: int,
     *     total_warehouses: int,
     *     total_products: int
     * }
     */
    public function getStats(): array
    {
        $db = Database::connect();

        $tenantRow = $db->table('tenants')
            ->select([
                'COUNT(*) AS total_tenants',
                "SUM(CASE WHEN status = '" . TenantStatus::ACTIVE . "' THEN 1 ELSE 0 END) AS active_tenants",
                "SUM(CASE WHEN status = '" . TenantStatus::SUSPENDED . "' THEN 1 ELSE 0 END) AS suspended_tenants",
                "SUM(CASE WHEN status = '" . TenantStatus::INACTIVE . "' THEN 1 ELSE 0 END) AS inactive_tenants",
            ])
            ->get()
            ->getRowArray() ?? [];

        $totalTenants     = (int) ($tenantRow['total_tenants'] ?? 0);
        $activeTenants    = (int) ($tenantRow['active_tenants'] ?? 0);
        $suspendedTenants = (int) ($tenantRow['suspended_tenants'] ?? 0);
        $inactiveTenants  = (int) ($tenantRow['inactive_tenants'] ?? 0);

        $totalUsers = (int) $db->table('users')
            ->where('role !=', UserRole::SUPER_ADMIN)
            ->countAllResults();

        $totalWarehouses = (int) $db->table('warehouses')
            ->where('archived_at IS NULL', null, false)
            ->countAllResults();

        $totalProducts = (int) $db->table('products')
            ->where('archived_at IS NULL', null, false)
            ->countAllResults();

        return [
            'total_tenants'     => $totalTenants,
            'active_tenants'    => $activeTenants,
            'suspended_tenants' => $suspendedTenants,
            'inactive_tenants'  => $inactiveTenants,
            'total_users'       => $totalUsers,
            'total_warehouses'  => $totalWarehouses,
            'total_products'    => $totalProducts,
        ];
    }
}
