<?php

namespace App\Libraries;

use App\Models\ProductModel;
use App\Models\UnitModel;

class UnitService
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
        $model = new UnitModel();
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

        $name         = trim((string) $input['name']);
        $allowDecimal = ! empty($input['allow_decimal']) ? 1 : 0;

        $id = (int) (new UnitModel())->insert([
            'name'          => $name,
            'allow_decimal' => $allowDecimal,
        ], true);

        $this->logger->log('unit.created', 'unit', $id, ['name' => $name], null, $actorUserId);

        return ['ok' => true, 'id' => $id];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{ok: bool, errors?: array<string, string>}
     */
    public function update(int $id, array $input, int $actorUserId): array
    {
        $existing = (new UnitModel())->find($id);
        if (! is_array($existing)) {
            return ['ok' => false, 'errors' => ['general' => lang('Catalog.unitNotFound')]];
        }

        $errors = $this->validate($input, $id);
        if ($errors !== []) {
            return ['ok' => false, 'errors' => $errors];
        }

        $name         = trim((string) $input['name']);
        $allowDecimal = ! empty($input['allow_decimal']) ? 1 : 0;

        (new UnitModel())->update($id, [
            'name'          => $name,
            'allow_decimal' => $allowDecimal,
        ]);

        $this->logger->log('unit.updated', 'unit', $id, ['name' => $name], null, $actorUserId);

        return ['ok' => true];
    }

    /**
     * @return array{ok: bool, error?: string}
     */
    public function archive(int $id, int $actorUserId): array
    {
        $existing = (new UnitModel())->find($id);
        if (! is_array($existing)) {
            return ['ok' => false, 'error' => lang('Catalog.unitNotFound')];
        }

        if ($existing['archived_at'] !== null) {
            return ['ok' => true];
        }

        $inUse = (new ProductModel())
            ->where('unit_id', $id)
            ->where('archived_at IS NULL', null, false)
            ->countAllResults() > 0;

        if ($inUse) {
            return ['ok' => false, 'error' => lang('Catalog.unitInUse')];
        }

        (new UnitModel())->update($id, ['archived_at' => gmdate('Y-m-d H:i:s')]);
        $this->logger->log('unit.archived', 'unit', $id, [], null, $actorUserId);

        return ['ok' => true];
    }

    /**
     * @return array{ok: bool, error?: string}
     */
    public function restore(int $id, int $actorUserId): array
    {
        $existing = (new UnitModel())->find($id);
        if (! is_array($existing)) {
            return ['ok' => false, 'error' => lang('Catalog.unitNotFound')];
        }

        (new UnitModel())->update($id, ['archived_at' => null]);
        $this->logger->log('unit.restored', 'unit', $id, [], null, $actorUserId);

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

        if ($name === '' || mb_strlen($name) > 50) {
            $errors['name'] = 'Nama satuan wajib diisi (maks. 50 karakter).';
        } else {
            $q = (new UnitModel())->where('name', $name);
            if ($excludeId !== null) {
                $q->where('id !=', $excludeId);
            }
            if ($q->first() !== null) {
                $errors['name'] = 'Nama satuan sudah ada.';
            }
        }

        return $errors;
    }
}
