<?php

namespace App\Models;

use App\Libraries\Uuid;
use CodeIgniter\Model;

class TenantEntityModel extends Model
{
    protected $table            = 'tenants';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;
    protected $createdField     = 'created_at';
    protected $updatedField     = 'updated_at';
    protected $dateFormat       = 'datetime';
    protected $beforeInsert     = ['injectUuid'];

    protected $allowedFields = [
        'uuid',
        'name',
        'subdomain',
        'status',
        'plan',
        'trial_ends_at',
        'max_warehouses',
        'max_users',
        'max_products',
    ];

    protected function injectUuid(array $data): array
    {
        if (isset($data['data']) && is_array($data['data']) && empty($data['data']['uuid'])) {
            $data['data']['uuid'] = Uuid::v4();
        }

        return $data;
    }

    public function findBySubdomain(string $subdomain): ?array
    {
        $row = $this->where('subdomain', strtolower($subdomain))->first();

        return is_array($row) ? $row : null;
    }

    public function findByUuid(string $uuid): ?array
    {
        if (! Uuid::isValid($uuid)) {
            return null;
        }

        $row = $this->where('uuid', $uuid)->first();

        return is_array($row) ? $row : null;
    }
}
