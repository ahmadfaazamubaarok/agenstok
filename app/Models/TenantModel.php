<?php

namespace App\Models;

use App\Libraries\TenantContext;
use App\Libraries\Uuid;
use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Model;
use RuntimeException;

/**
 * Base model for all tenant-scoped business tables.
 * Automatically scopes all reads/updates/deletes by TenantContext::id()
 * and injects tenant_id on insert.
 */
abstract class TenantModel extends Model
{
    protected $beforeInsert = ['injectTenantId'];
    protected $beforeUpdate = ['guardTenantIdNotMutable'];

    public function builder(?string $table = null)
    {
        $hadBuilder = $this->builder instanceof BaseBuilder;
        $builder    = parent::builder($table);
        $target     = ((string) $table === '') ? $this->table : $table;

        if (! $hadBuilder || ($table !== null && $table !== $this->table)) {
            $tenantId = $this->requireTenantId();
            $builder->where($target . '.tenant_id', $tenantId);
        }

        return $builder;
    }

    public function findByUuid(string $uuid): ?array
    {
        if (! Uuid::isValid($uuid)) {
            return null;
        }

        $row = $this->where('uuid', $uuid)->first();

        return is_array($row) ? $row : null;
    }

    protected function injectTenantId(array $data): array
    {
        $tenantId = $this->requireTenantId();

        if (isset($data['data']) && is_array($data['data'])) {
            $data['data']['tenant_id'] = $tenantId;
            if (empty($data['data']['uuid'])) {
                $data['data']['uuid'] = Uuid::v4();
            }
        }

        return $data;
    }

    protected function guardTenantIdNotMutable(array $data): array
    {
        if (isset($data['data']) && is_array($data['data'])) {
            unset($data['data']['tenant_id']);
        }

        return $data;
    }

    protected function requireTenantId(): int
    {
        $tenantId = TenantContext::id();
        if ($tenantId === null) {
            throw new RuntimeException('TenantContext belum diset untuk model tenant: ' . static::class);
        }

        return $tenantId;
    }
}
