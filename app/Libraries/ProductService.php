<?php

namespace App\Libraries;

use App\Models\CategoryModel;
use App\Models\ProductModel;
use App\Models\UnitModel;
use App\Models\WarehouseStockModel;
use Config\Database;

class ProductService
{
    private ActivityLogger $logger;
    private PlanLimitService $limits;

    public function __construct(?ActivityLogger $logger = null, ?PlanLimitService $limits = null)
    {
        $this->logger = $logger ?? new ActivityLogger();
        $this->limits = $limits ?? new PlanLimitService();
    }

    /**
     * @return array{items: list<array<string, mixed>>, pager: \CodeIgniter\Pager\Pager}
     */
    public function list(
        string $search = '',
        ?int $categoryId = null,
        string $archiveFilter = 'active',
        string $sort = 'name_asc',
        int $perPage = 20
    ): array {
        $model  = new ProductModel();
        $search = trim($search);

        $model->select('products.*, categories.name AS category_name, units.name AS unit_name, units.allow_decimal')
            ->join('categories', 'categories.tenant_id = products.tenant_id AND categories.id = products.category_id', 'left')
            ->join('units', 'units.tenant_id = products.tenant_id AND units.id = products.unit_id');

        if ($search !== '') {
            $model->groupStart()
                ->like('products.name', $search)
                ->orLike('products.sku', $search)
                ->orLike('products.barcode', $search)
                ->groupEnd();
        }

        if ($categoryId !== null && $categoryId > 0) {
            $model->where('products.category_id', $categoryId);
        }

        if ($archiveFilter === 'active') {
            $model->where('products.archived_at IS NULL', null, false);
        } elseif ($archiveFilter === 'archived') {
            $model->where('products.archived_at IS NOT NULL', null, false);
        }

        match ($sort) {
            'name_desc'   => $model->orderBy('products.name', 'DESC'),
            'sku_asc'     => $model->orderBy('products.sku', 'ASC'),
            'newest'      => $model->orderBy('products.id', 'DESC'),
            default       => $model->orderBy('products.name', 'ASC'),
        };

        return [
            'items' => $model->paginate($perPage),
            'pager' => $model->pager,
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{ok: bool, errors?: array<string, string>, id?: int}
     */
    public function create(array $input, int $actorUserId): array
    {
        if (! $this->limits->canCreateProduct()) {
            return ['ok' => false, 'errors' => ['general' => lang('Catalog.planLimitReached')]];
        }

        $errors = $this->validate($input);
        if ($errors !== []) {
            return ['ok' => false, 'errors' => $errors];
        }

        $sku         = strtoupper(trim((string) $input['sku']));
        $barcode     = $this->nullableTrim($input['barcode'] ?? null);
        $categoryId  = $this->nullableInt($input['category_id'] ?? null);
        $unitId      = (int) $input['unit_id'];
        $minStockRaw      = trim((string) ($input['default_min_stock'] ?? '0'));
        $minStock         = $minStockRaw === '' ? '0.000' : number_format((float) str_replace(',', '.', $minStockRaw), 3, '.', '');
        $purchasePrice    = $this->normalizeMoney($input['purchase_price'] ?? '0');
        $sellingPrice     = $this->normalizeMoney($input['selling_price'] ?? '0');

        $id = (int) (new ProductModel())->insert([
            'sku'               => $sku,
            'barcode'           => $barcode,
            'name'              => trim((string) $input['name']),
            'description'       => $this->nullableTrim($input['description'] ?? null),
            'category_id'       => $categoryId,
            'unit_id'           => $unitId,
            'default_min_stock' => $minStock,
            'purchase_price'    => $purchasePrice,
            'selling_price'     => $sellingPrice,
        ], true);

        $this->logger->log('product.created', 'product', $id, ['sku' => $sku], null, $actorUserId);

        return ['ok' => true, 'id' => $id];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{ok: bool, errors?: array<string, string>}
     */
    public function update(int $id, array $input, int $actorUserId): array
    {
        $existing = (new ProductModel())->find($id);
        if (! is_array($existing)) {
            return ['ok' => false, 'errors' => ['general' => lang('Catalog.productNotFound')]];
        }

        $errors = $this->validate($input, $id);
        if ($errors !== []) {
            return ['ok' => false, 'errors' => $errors];
        }

        $newUnitId = (int) $input['unit_id'];
        if ($newUnitId !== (int) $existing['unit_id'] && $this->hasTransactions($id)) {
            return ['ok' => false, 'errors' => ['unit_id' => lang('Catalog.productUnitLocked')]];
        }

        $sku         = strtoupper(trim((string) $input['sku']));
        $barcode     = $this->nullableTrim($input['barcode'] ?? null);
        $categoryId  = $this->nullableInt($input['category_id'] ?? null);
        $minStockRaw      = trim((string) ($input['default_min_stock'] ?? '0'));
        $minStock         = $minStockRaw === '' ? '0.000' : number_format((float) str_replace(',', '.', $minStockRaw), 3, '.', '');
        $purchasePrice    = $this->normalizeMoney($input['purchase_price'] ?? '0');
        $sellingPrice     = $this->normalizeMoney($input['selling_price'] ?? '0');

        (new ProductModel())->update($id, [
            'sku'               => $sku,
            'barcode'           => $barcode,
            'name'              => trim((string) $input['name']),
            'description'       => $this->nullableTrim($input['description'] ?? null),
            'category_id'       => $categoryId,
            'unit_id'           => $newUnitId,
            'default_min_stock' => $minStock,
            'purchase_price'    => $purchasePrice,
            'selling_price'     => $sellingPrice,
        ]);

        $this->logger->log('product.updated', 'product', $id, ['sku' => $sku], null, $actorUserId);

        return ['ok' => true];
    }

    /**
     * @return array{ok: bool, error?: string}
     */
    public function archive(int $id, int $actorUserId): array
    {
        $existing = (new ProductModel())->find($id);
        if (! is_array($existing)) {
            return ['ok' => false, 'error' => lang('Catalog.productNotFound')];
        }

        if ($existing['archived_at'] !== null) {
            return ['ok' => true];
        }

        $hasStock = (new WarehouseStockModel())
            ->where('product_id', $id)
            ->where('quantity >', 0)
            ->countAllResults() > 0;

        if ($hasStock) {
            return ['ok' => false, 'error' => lang('Catalog.productArchiveHasStock')];
        }

        if ((new PurchaseOrderService())->hasOpenOrder((int) $existing['tenant_id'], 'i.product_id', $id)) {
            return ['ok' => false, 'error' => lang('Catalog.productArchiveHasOpenOrder')];
        }

        (new ProductModel())->update($id, ['archived_at' => gmdate('Y-m-d H:i:s')]);
        $this->logger->log('product.archived', 'product', $id, [], null, $actorUserId);

        return ['ok' => true];
    }

    /**
     * @return array{ok: bool, error?: string}
     */
    public function restore(int $id, int $actorUserId): array
    {
        $existing = (new ProductModel())->find($id);
        if (! is_array($existing)) {
            return ['ok' => false, 'error' => lang('Catalog.productNotFound')];
        }

        if ($existing['archived_at'] === null) {
            return ['ok' => true];
        }

        if (! $this->limits->canCreateProduct()) {
            return ['ok' => false, 'error' => lang('Catalog.planLimitReached')];
        }

        (new ProductModel())->update($id, ['archived_at' => null]);
        $this->logger->log('product.restored', 'product', $id, [], null, $actorUserId);

        return ['ok' => true];
    }

    /**
     * @return array{
     *     product: array<string, mixed>,
     *     stocks: list<array<string, mixed>>,
     *     total_stock: string,
     *     movements: list<array<string, mixed>>,
     *     unit_locked: bool
     * }|null
     */
    public function detail(int $id): ?array
    {
        $product = (new ProductModel())
            ->select('products.*, categories.name AS category_name, units.name AS unit_name, units.allow_decimal')
            ->join('categories', 'categories.tenant_id = products.tenant_id AND categories.id = products.category_id', 'left')
            ->join('units', 'units.tenant_id = products.tenant_id AND units.id = products.unit_id')
            ->where('products.id', $id)
            ->first();

        if (! is_array($product)) {
            return null;
        }

        $tenantId = (int) TenantContext::id();
        $db       = Database::connect();

        $stocks = $db->table('warehouse_stocks ws')
            ->select('ws.quantity, ws.min_stock, w.id AS warehouse_id, w.uuid AS warehouse_uuid, w.code AS warehouse_code, w.name AS warehouse_name')
            ->join('warehouses w', 'w.tenant_id = ws.tenant_id AND w.id = ws.warehouse_id')
            ->where('ws.tenant_id', $tenantId)
            ->where('ws.product_id', $id)
            ->orderBy('w.name', 'ASC')
            ->get()
            ->getResultArray();

        $totalMilli = 0;
        foreach ($stocks as $row) {
            $totalMilli += (int) round((float) $row['quantity'] * 1000);
        }
        $total = number_format($totalMilli / 1000, 3, '.', '');

        $movements = $db->table('stock_transaction_items sti')
            ->select('sti.*, st.transaction_no, st.type, st.transaction_date, w.name AS warehouse_name')
            ->join('stock_transactions st', 'st.tenant_id = sti.tenant_id AND st.id = sti.transaction_id')
            ->join('warehouses w', 'w.tenant_id = st.tenant_id AND w.id = st.warehouse_id')
            ->where('sti.tenant_id', $tenantId)
            ->where('sti.product_id', $id)
            ->orderBy('st.id', 'DESC')
            ->limit(20)
            ->get()
            ->getResultArray();

        return [
            'product'     => $product,
            'stocks'      => $stocks,
            'total_stock' => $total,
            'movements'   => $movements,
            'unit_locked' => $this->hasTransactions($id),
        ];
    }

    /** Lama SKU draft agen dicadangkan (detik); sedikit lebih lama dari masa berlaku draft. */
    private const SKU_RESERVE_TTL = 900;

    /**
     * Saran SKU berikutnya (PRD-0001, PRD-0002, ...) yang belum dipakai produk mana pun
     * (termasuk yang diarsipkan) dan belum dicadangkan draft agen yang menunggu konfirmasi.
     */
    public function suggestSku(): string
    {
        $row = Database::connect()->table('products')
            ->select('MAX(CAST(SUBSTRING(sku, 5) AS UNSIGNED)) AS max_num', false)
            ->where('tenant_id', (int) TenantContext::id())
            ->like('sku', 'PRD-', 'after')
            ->get()
            ->getRowArray();

        $max = (int) ($row['max_num'] ?? 0);
        foreach ($this->reservedSkus() as $reserved) {
            if (preg_match('/^PRD-(\d+)$/', $reserved, $m) === 1) {
                $max = max($max, (int) $m[1]);
            }
        }

        $next = max(1, $max + 1);
        do {
            $sku = 'PRD-' . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
            $next++;
        } while ($this->findBySku($sku) !== null || $this->isSkuReserved($sku));

        return $sku;
    }

    /**
     * Produk (aktif maupun arsip) di tenant ini yang memakai SKU tersebut.
     *
     * @return array{id: int, name: string, sku: string}|null
     */
    public function findBySku(string $sku, ?int $excludeId = null): ?array
    {
        $q = Database::connect()->table('products')
            ->select('id, name, sku')
            ->where('tenant_id', (int) TenantContext::id())
            ->where('sku', strtoupper(trim($sku)));
        if ($excludeId !== null) {
            $q->where('id !=', $excludeId);
        }
        $row = $q->get()->getRowArray();

        return is_array($row) ? ['id' => (int) $row['id'], 'name' => (string) $row['name'], 'sku' => (string) $row['sku']] : null;
    }

    /**
     * Cadangkan SKU untuk draft produk agen, agar draft lain yang dibuat sebelum dikonfirmasi
     * tidak mendapat SKU yang sama.
     */
    public function reserveSku(string $sku): void
    {
        $list = $this->reservedList();
        $list[strtoupper(trim($sku))] = time() + self::SKU_RESERVE_TTL;
        cache()->save($this->reserveKey(), $list, self::SKU_RESERVE_TTL);
    }

    public function releaseSku(string $sku): void
    {
        $list = $this->reservedList();
        unset($list[strtoupper(trim($sku))]);
        cache()->save($this->reserveKey(), $list, self::SKU_RESERVE_TTL);
    }

    public function isSkuReserved(string $sku): bool
    {
        return array_key_exists(strtoupper(trim($sku)), $this->reservedList());
    }

    /**
     * @return list<string>
     */
    public function reservedSkus(): array
    {
        return array_keys($this->reservedList());
    }

    /**
     * @return array<string, int> SKU => waktu kedaluwarsa
     */
    private function reservedList(): array
    {
        $list = cache($this->reserveKey());
        if (! is_array($list)) {
            return [];
        }
        $now = time();

        return array_filter($list, static fn ($exp): bool => (int) $exp > $now);
    }

    private function reserveKey(): string
    {
        return 'ai_sku_reserved_' . (int) TenantContext::id();
    }

    public function hasTransactions(int $productId): bool
    {
        return Database::connect()->table('stock_transaction_items')
            ->select('id')
            ->where('tenant_id', (int) TenantContext::id())
            ->where('product_id', $productId)
            ->countAllResults() > 0;
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, string>
     */
    private function validate(array $input, ?int $excludeId = null): array
    {
        $errors  = [];
        $sku     = strtoupper(trim((string) ($input['sku'] ?? '')));
        $barcode = $this->nullableTrim($input['barcode'] ?? null);
        $name    = trim((string) ($input['name'] ?? ''));
        $catId   = $this->nullableInt($input['category_id'] ?? null);
        $unitId  = (int) ($input['unit_id'] ?? 0);

        if ($sku === '' || mb_strlen($sku) > 64) {
            $errors['sku'] = 'SKU wajib diisi (maks. 64 karakter).';
        } else {
            // Cek langsung ke tabel (termasuk produk arsip), sesuai indeks unik (tenant_id, sku).
            if ($this->findBySku($sku, $excludeId) !== null) {
                $errors['sku'] = 'SKU sudah digunakan oleh produk lain.';
            }
        }

        if ($barcode !== null) {
            if (mb_strlen($barcode) > 64) {
                $errors['barcode'] = 'Barcode maksimal 64 karakter.';
            } else {
                $q = (new ProductModel())->where('barcode', $barcode);
                if ($excludeId !== null) {
                    $q->where('id !=', $excludeId);
                }
                if ($q->first() !== null) {
                    $errors['barcode'] = 'Barcode sudah digunakan oleh produk lain.';
                }
            }
        }

        if ($name === '' || mb_strlen($name) > 200) {
            $errors['name'] = 'Nama produk wajib diisi (maks. 200 karakter).';
        }

        if ($catId !== null) {
            $cat = (new CategoryModel())->where('archived_at IS NULL', null, false)->find($catId);
            if (! is_array($cat)) {
                $errors['category_id'] = 'Kategori tidak valid untuk tenant ini.';
            }
        }

        $unit = $unitId > 0 ? (new UnitModel())->where('archived_at IS NULL', null, false)->find($unitId) : null;
        if (! is_array($unit)) {
            $errors['unit_id'] = 'Satuan wajib dipilih dan harus valid untuk tenant ini.';
        }

        $minRaw = str_replace(',', '.', trim((string) ($input['default_min_stock'] ?? '0')));
        if ($minRaw !== '' && (! is_numeric($minRaw) || (float) $minRaw < 0)) {
            $errors['default_min_stock'] = 'Minimum stok default harus berupa angka >= 0.';
        } elseif (is_array($unit) && (int) $unit['allow_decimal'] === 0 && $minRaw !== '' && floor((float) $minRaw) != (float) $minRaw) {
            $errors['default_min_stock'] = 'Satuan ini tidak mengizinkan angka desimal.';
        }

        $purchaseRaw = str_replace(',', '.', trim((string) ($input['purchase_price'] ?? '0')));
        if ($purchaseRaw !== '' && (! is_numeric($purchaseRaw) || (float) $purchaseRaw < 0)) {
            $errors['purchase_price'] = 'Harga beli harus berupa angka >= 0.';
        }

        $sellingRaw = str_replace(',', '.', trim((string) ($input['selling_price'] ?? '0')));
        if ($sellingRaw !== '' && (! is_numeric($sellingRaw) || (float) $sellingRaw < 0)) {
            $errors['selling_price'] = 'Harga jual harus berupa angka >= 0.';
        }

        return $errors;
    }

    private function normalizeMoney(mixed $val): string
    {
        $raw = str_replace(',', '.', trim((string) ($val ?? '0')));
        if ($raw === '' || ! is_numeric($raw)) {
            return '0.00';
        }

        return number_format((float) $raw, 2, '.', '');
    }

    private function nullableTrim(mixed $val): ?string
    {
        $trimmed = trim((string) ($val ?? ''));

        return $trimmed === '' ? null : $trimmed;
    }

    private function nullableInt(mixed $val): ?int
    {
        $raw = trim((string) ($val ?? ''));

        return $raw === '' ? null : (int) $raw;
    }
}
