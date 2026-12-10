<?php

namespace App\Libraries;

use App\Models\CategoryModel;
use App\Models\ProductModel;

class CategoryService
{
    private ActivityLogger $logger;

    public function __construct(?ActivityLogger $logger = null)
    {
        $this->logger = $logger ?? new ActivityLogger();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function list(string $archiveFilter = 'active'): array
    {
        $model = new CategoryModel();
        if ($archiveFilter === 'active') {
            $model->where('archived_at IS NULL', null, false);
        } elseif ($archiveFilter === 'archived') {
            $model->where('archived_at IS NOT NULL', null, false);
        }

        return $model->orderBy('name', 'ASC')->findAll();
    }

    /**
     * @param array<string, mixed> $input
     * @return array{ok: bool, errors?: array<string, string>, id?: int}
     */
    public function create(array $input, int $actorUserId): array
    {
        $errors = $this->validate($input);
        if ($errors !== []) {
            return ['ok' => false, 'errors' => $errors];
        }

        $name = trim((string) $input['name']);
        $id   = (int) (new CategoryModel())->insert(['name' => $name], true);

        $this->logger->log('category.created', 'category', $id, ['name' => $name], null, $actorUserId);

        return ['ok' => true, 'id' => $id];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{ok: bool, errors?: array<string, string>}
     */
    public function update(int $id, array $input, int $actorUserId): array
    {
        $existing = (new CategoryModel())->find($id);
        if (! is_array($existing)) {
            return ['ok' => false, 'errors' => ['general' => lang('Catalog.categoryNotFound')]];
        }

        $errors = $this->validate($input, $id);
        if ($errors !== []) {
            return ['ok' => false, 'errors' => $errors];
        }

        $name = trim((string) $input['name']);
        (new CategoryModel())->update($id, ['name' => $name]);

        $this->logger->log('category.updated', 'category', $id, ['name' => $name], null, $actorUserId);

        return ['ok' => true];
    }

    /**
     * @return array{ok: bool, error?: string}
     */
    public function archive(int $id, int $actorUserId): array
    {
        $existing = (new CategoryModel())->find($id);
        if (! is_array($existing)) {
            return ['ok' => false, 'error' => lang('Catalog.categoryNotFound')];
        }

        if ($existing['archived_at'] !== null) {
            return ['ok' => true];
        }

        $inUse = (new ProductModel())
            ->where('category_id', $id)
            ->where('archived_at IS NULL', null, false)
            ->countAllResults() > 0;

        if ($inUse) {
            return ['ok' => false, 'error' => lang('Catalog.categoryInUse')];
        }

        (new CategoryModel())->update($id, ['archived_at' => gmdate('Y-m-d H:i:s')]);
        $this->logger->log('category.archived', 'category', $id, [], null, $actorUserId);

        return ['ok' => true];
    }

    /**
     * @return array{ok: bool, error?: string}
     */
    public function restore(int $id, int $actorUserId): array
    {
        $existing = (new CategoryModel())->find($id);
        if (! is_array($existing)) {
            return ['ok' => false, 'error' => lang('Catalog.categoryNotFound')];
        }

        (new CategoryModel())->update($id, ['archived_at' => null]);
        $this->logger->log('category.restored', 'category', $id, [], null, $actorUserId);

        return ['ok' => true];
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, string>
     */
    private function validate(array $input, ?int $excludeId = null): array
    {
        $errors = [];
        $name   = trim((string) ($input['name'] ?? ''));

        if ($name === '' || mb_strlen($name) > 100) {
            $errors['name'] = 'Nama kategori wajib diisi (maks. 100 karakter).';
        } else {
            $q = (new CategoryModel())->where('name', $name);
            if ($excludeId !== null) {
                $q->where('id !=', $excludeId);
            }
            if ($q->first() !== null) {
                $errors['name'] = 'Nama kategori sudah ada.';
            }
        }

        return $errors;
    }
}
