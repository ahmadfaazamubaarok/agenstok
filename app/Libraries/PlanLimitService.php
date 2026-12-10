<?php

namespace App\Libraries;

use App\Enums\UserRole;
use App\Models\TenantEntityModel;
use Config\Database;

class PlanLimitService
{
    public function canCreateWarehouse(?int $tenantId = null): bool
    {
        $tenant = $this->resolveTenant($tenantId);
        if ($tenant === null || $tenant['max_warehouses'] === null) {
            return true;
        }

        $count = (int) Database::connect()->table('warehouses')
            ->where('tenant_id', (int) $tenant['id'])
            ->where('archived_at IS NULL', null, false)
            ->countAllResults();

        return $count < (int) $tenant['max_warehouses'];
    }

    public function canCreateProduct(?int $tenantId = null): bool
    {
        $tenant = $this->resolveTenant($tenantId);
        if ($tenant === null || $tenant['max_products'] === null) {
            return true;
        }

        $count = (int) Database::connect()->table('products')
            ->where('tenant_id', (int) $tenant['id'])
            ->where('archived_at IS NULL', null, false)
            ->countAllResults();

        return $count < (int) $tenant['max_products'];
    }

    public function canCreateUser(?int $tenantId = null): bool
    {
        $tenant = $this->resolveTenant($tenantId);
        if ($tenant === null || $tenant['max_users'] === null) {
            return true;
        }

        $count = (int) Database::connect()->table('users')
            ->where('tenant_id', (int) $tenant['id'])
            ->where('role !=', UserRole::SUPER_ADMIN)
            ->countAllResults();

        return $count < (int) $tenant['max_users'];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function resolveTenant(?int $tenantId): ?array
    {
        $id = $tenantId ?? TenantContext::id();
        if ($id === null) {
            return null;
        }

        $row = (new TenantEntityModel())->find($id);

        return is_array($row) ? $row : null;
    }
}
