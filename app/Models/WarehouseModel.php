<?php

namespace App\Models;

class WarehouseModel extends TenantModel
{
    protected $table            = 'warehouses';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;
    protected $createdField     = 'created_at';
    protected $updatedField     = 'updated_at';
    protected $dateFormat       = 'datetime';

    protected $allowedFields = [
        'uuid',
        'code',
        'name',
        'address',
        'phone',
        'is_active',
        'archived_at',
    ];
}
