<?php

namespace App\Models;

class WarehouseStockModel extends TenantModel
{
    protected $table            = 'warehouse_stocks';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = false;

    protected $allowedFields = [
        'warehouse_id',
        'product_id',
        'quantity',
        'min_stock',
        'updated_at',
    ];
}
