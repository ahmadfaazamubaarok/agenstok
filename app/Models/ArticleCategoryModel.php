<?php

namespace App\Models;

use App\Libraries\Uuid;
use CodeIgniter\Model;

class ArticleCategoryModel extends Model
{
    protected $table            = 'article_categories';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;
    protected $allowedFields    = [
        'uuid',
        'name',
        'slug',
        'description',
        'sort_order',
        'is_active',
    ];
    protected $beforeInsert = ['ensureUuid'];

    protected function ensureUuid(array $data): array
    {
        if (empty($data['data']['uuid'])) {
            $data['data']['uuid'] = Uuid::v4();
        }

        return $data;
    }

    public function findByUuid(string $uuid): ?array
    {
        $row = $this->where('uuid', $uuid)->first();

        return is_array($row) ? $row : null;
    }

    public function findBySlug(string $slug): ?array
    {
        $row = $this->where('slug', $slug)->first();

        return is_array($row) ? $row : null;
    }
}
