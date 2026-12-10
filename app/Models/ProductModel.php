<?php

namespace App\Models;

class ProductModel extends TenantModel
{
    protected $table            = 'products';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;
    protected $createdField     = 'created_at';
    protected $updatedField     = 'updated_at';
    protected $dateFormat       = 'datetime';

    protected $allowedFields = [
        'uuid',
        'sku',
        'barcode',
        'name',
        'description',
        'category_id',
        'unit_id',
        'default_min_stock',
        'purchase_price',
        'selling_price',
        'archived_at',
    ];
}
