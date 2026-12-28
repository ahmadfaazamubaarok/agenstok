<?php

namespace App\Libraries;

use CodeIgniter\Cache\CacheInterface;
use Config\Services;

/**
 * Mengelola draft aksi mutasi data (Human-in-the-Loop) dari AI Agent.
 * Draft disimpan sementara di cache dengan token sekali pakai sebelum dieksekusi ke Service.
 */
class AiActionService
{
    public const TTL_SECONDS = 300; // 5 menit

    private CacheInterface $cache;

    public function __construct(?CacheInterface $cache = null)
    {
        $this->cache = $cache ?? Services::cache();
    }

    /**
     * Simpan draft aksi ke cache dan kembalikan metadata ringkas untuk UI / Telegram.
     *
     * @param array<string, mixed> $payload
     * @param list<string>         $summaryLines
     * @param array<string, mixed> $display Data tambahan untuk kartu persetujuan (mis. editable_items).
     * @return array<string, mixed>
     */
    public function createPending(
        int $userId,
        int $tenantId,
        string $actionType,
        string $title,
        array $summaryLines,
        array $payload,
        array $display = []
    ): array {
        $token = bin2hex(random_bytes(16));
        $key   = $this->cacheKey($tenantId, $userId, $token);

        $record = [
            'token'         => $token,
            'user_id'       => $userId,
            'tenant_id'     => $tenantId,
            'action_type'   => $actionType,
            'title'         => $title,
            'summary_lines' => $summaryLines,
            'payload'       => $payload,
            'created_at'    => date('c'),
        ];

        $this->cache->save($key, $record, self::TTL_SECONDS);

        return $display + [
            'token'         => $token,
            'action_type'   => $actionType,
            'title'         => $title,
            'summary_lines' => $summaryLines,
            'expires_in'    => self::TTL_SECONDS,
        ];
    }

    /**
     * Eksekusi atau batalkan draft aksi berdasarkan token.
     *
     * @param list<array<string, mixed>>|null $itemOverrides Pilihan & jumlah hasil suntingan pengguna (khusus restock_plan).
     * @return array{ok: bool, message?: string, error?: string, data?: array<string, mixed>}
     */
    public function resolve(int $userId, int $tenantId, string $token, string $decision, ?array $itemOverrides = null): array
    {
        $token = trim($token);
        if ($token === '' || ! preg_match('/^[a-f0-9]{32}$/', $token)) {
            return ['ok' => false, 'error' => 'Token konfirmasi tidak valid.'];
        }

        $key = $this->cacheKey($tenantId, $userId, $token);

        // Token sekali pakai: ambil + hapus di bawah kunci file agar dua konfirmasi
        // bersamaan tidak sama-sama mengeksekusi draft yang sama.
        // shortcut: flock hanya mengunci satu server (cache juga file di server yang sama);
        // pindah ke cache/DB bersama bila aplikasi jalan di banyak server.
        $lock   = $this->acquireTokenLock();
        $record = $this->cache->get($key);
        if (is_array($record)) {
            $this->cache->delete($key);
        }
        $this->releaseTokenLock($lock);

        if (! is_array($record) || (int) ($record['user_id'] ?? 0) !== $userId || (int) ($record['tenant_id'] ?? 0) !== $tenantId) {
            return ['ok' => false, 'error' => 'Draft aksi sudah kedaluwarsa atau tidak ditemukan. Silakan buat ulang permintaan.'];
        }

        if ($decision !== 'confirm') {
            return ['ok' => true, 'message' => 'Aksi dibatalkan. Tidak ada data yang diubah.'];
        }

        $actionType = (string) ($record['action_type'] ?? '');
        $payload    = is_array($record['payload'] ?? null) ? $record['payload'] : [];

        $result = match ($actionType) {
            'stock_transaction'      => $this->executeStockTransaction($userId, $tenantId, $payload),
            'update_min_stock'       => $this->executeUpdateMinStock($userId, $tenantId, $payload),
            'create_product'         => $this->executeCreateProduct($userId, $payload),
            'update_product'         => $this->executeUpdateProduct($userId, $payload),
            'create_warehouse'       => $this->executeCreateWarehouse($userId, $payload),
            'update_warehouse'       => $this->executeUpdateWarehouse($userId, $payload),
            'create_category'        => $this->executeCreateCategory($userId, $payload),
            'update_category'        => $this->executeUpdateCategory($userId, $payload),
            'create_unit'            => $this->executeCreateUnit($userId, $payload),
            'update_unit'            => $this->executeUpdateUnit($userId, $payload),
            'archive_restore_entity' => $this->executeArchiveRestore($userId, $payload),
            'reverse_transaction'    => $this->executeReverseTransaction($userId, $tenantId, $payload),
            'restock_plan'           => $this->executeRestockPlan($userId, $tenantId, $payload, $itemOverrides),
            'supplier_message'       => $this->executeSupplierMessage($userId, $tenantId, $payload),
            default                 => ['ok' => false, 'error' => 'Jenis aksi tidak dikenal.'],
        };

        if ($result['ok'] ?? false) {
            $result['action_type'] = $actionType;
            $result['meta']        = [
                'warehouse_id' => (int) ($payload['warehouse_id'] ?? 0),
                'tx_type'      => (string) ($payload['type'] ?? ''),
                'item_count'   => is_array($payload['items'] ?? null) ? count($payload['items']) : 1,
            ];
            // Gudang baru: kantor 3D membangun raknya langsung tanpa muat ulang halaman.
            if (isset($result['warehouse'])) {
                $result['meta']['warehouse'] = $result['warehouse'];
                unset($result['warehouse']);
            }
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{ok: bool, message?: string, error?: string, data?: array<string, mixed>}
     */
    private function executeStockTransaction(int $userId, int $tenantId, array $payload): array
    {
        $type        = (string) ($payload['type'] ?? '');
        $warehouseId = (int) ($payload['warehouse_id'] ?? 0);
        $items       = is_array($payload['items'] ?? null) ? $payload['items'] : [];
        $meta        = is_array($payload['meta'] ?? null) ? $payload['meta'] : [];

        $res = (new StockService())->post($userId, $type, $warehouseId, $items, $meta, $tenantId);
        if (! ($res['ok'] ?? false)) {
            return ['ok' => false, 'error' => (string) ($res['error'] ?? 'Gagal menyimpan transaksi stok.')];
        }

        $ref = (string) ($res['transaction_no'] ?? ('#' . ($res['transaction_id'] ?? '')));

        return [
            'ok'      => true,
            'message' => 'Transaksi stok berhasil disimpan (No. Referensi: ' . $ref . ').',
            'data'    => $res,
        ];
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{ok: bool, message?: string, error?: string}
     */
    private function executeUpdateMinStock(int $userId, int $tenantId, array $payload): array
    {
        $warehouseId = (int) ($payload['warehouse_id'] ?? 0);
        $productId   = (int) ($payload['product_id'] ?? 0);
        $minStock    = (string) ($payload['min_stock'] ?? '0');

        $res = (new InventoryService())->updateMinStock($userId, $warehouseId, $productId, $minStock, $tenantId);
        if (! ($res['ok'] ?? false)) {
            return ['ok' => false, 'error' => (string) ($res['error'] ?? 'Gagal memperbarui minimum stok.')];
        }

        return [
            'ok'      => true,
            'message' => 'Batas minimum stok berhasil diperbarui menjadi ' . $minStock . '.',
        ];
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{ok: bool, message?: string, error?: string, data?: array<string, mixed>}
     */
    private function executeCreateProduct(int $userId, array $payload): array
    {
        $svc = new ProductService();
        $sku = (string) ($payload['sku'] ?? '');
        // SKU otomatis yang ternyata sudah terpakai (mis. produk dibuat manual setelah draft) diganti SKU baru.
        if (! empty($payload['sku_auto']) && $svc->findBySku($sku) !== null) {
            $svc->releaseSku($sku);
            $payload['sku'] = $svc->suggestSku();
        }
        unset($payload['sku_auto']);

        $res = $svc->create($payload, $userId);
        $svc->releaseSku($sku);
        if (! ($res['ok'] ?? false)) {
            $errors = is_array($res['errors'] ?? null) ? $res['errors'] : [];
            $first  = $errors !== [] ? (string) reset($errors) : 'Gagal membuat produk baru.';

            return ['ok' => false, 'error' => $first];
        }

        return [
            'ok'      => true,
            'message' => 'Produk baru "' . (string) ($payload['name'] ?? '') . '" (SKU: ' . (string) ($payload['sku'] ?? '') . ') berhasil ditambahkan.',
            'data'    => ['id' => $res['id'] ?? null],
        ];
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{ok: bool, message?: string, error?: string}
     */
    private function executeUpdateProduct(int $userId, array $payload): array
    {
        $id  = (int) ($payload['id'] ?? 0);
        $res = (new ProductService())->update($id, $payload, $userId);
        if (! ($res['ok'] ?? false)) {
            return ['ok' => false, 'error' => $this->firstError($res, 'Gagal memperbarui produk.')];
        }

        return ['ok' => true, 'message' => 'Produk "' . (string) ($payload['name'] ?? '') . '" berhasil diperbarui.'];
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{ok: bool, message?: string, error?: string, warehouse?: array{id: int, code: string, name: string}}
     */
    private function executeCreateWarehouse(int $userId, array $payload): array
    {
        $res = (new WarehouseService())->create($payload, $userId);
        if (! ($res['ok'] ?? false)) {
            return ['ok' => false, 'error' => $this->firstError($res, 'Gagal menambahkan gudang.')];
        }

        return [
            'ok'        => true,
            'message'   => 'Gudang "' . (string) ($payload['name'] ?? '') . '" (' . (string) ($payload['code'] ?? '') . ') berhasil ditambahkan.',
            'warehouse' => [
                'id'   => (int) ($res['id'] ?? 0),
                'code' => (string) ($payload['code'] ?? ''),
                'name' => (string) ($payload['name'] ?? ''),
            ],
        ];
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{ok: bool, message?: string, error?: string}
     */
    private function executeUpdateWarehouse(int $userId, array $payload): array
    {
        $id  = (int) ($payload['id'] ?? 0);
        $res = (new WarehouseService())->update($id, $payload, $userId);
        if (! ($res['ok'] ?? false)) {
            return ['ok' => false, 'error' => $this->firstError($res, 'Gagal memperbarui gudang.')];
        }

        return ['ok' => true, 'message' => 'Gudang "' . (string) ($payload['name'] ?? '') . '" berhasil diperbarui.'];
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{ok: bool, message?: string, error?: string}
     */
    private function executeCreateCategory(int $userId, array $payload): array
    {
        $res = (new CategoryService())->create($payload, $userId);
        if (! ($res['ok'] ?? false)) {
            return ['ok' => false, 'error' => $this->firstError($res, 'Gagal menambahkan kategori.')];
        }

        return ['ok' => true, 'message' => 'Kategori "' . (string) ($payload['name'] ?? '') . '" berhasil ditambahkan.'];
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{ok: bool, message?: string, error?: string}
     */
    private function executeUpdateCategory(int $userId, array $payload): array
    {
        $id  = (int) ($payload['id'] ?? 0);
        $res = (new CategoryService())->update($id, $payload, $userId);
        if (! ($res['ok'] ?? false)) {
            return ['ok' => false, 'error' => $this->firstError($res, 'Gagal memperbarui kategori.')];
        }

        return ['ok' => true, 'message' => 'Kategori "' . (string) ($payload['name'] ?? '') . '" berhasil diperbarui.'];
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{ok: bool, message?: string, error?: string}
     */
    private function executeCreateUnit(int $userId, array $payload): array
    {
        $res = (new UnitService())->create($payload, $userId);
        if (! ($res['ok'] ?? false)) {
            return ['ok' => false, 'error' => $this->firstError($res, 'Gagal menambahkan satuan.')];
        }

        return ['ok' => true, 'message' => 'Satuan "' . (string) ($payload['name'] ?? '') . '" berhasil ditambahkan.'];
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{ok: bool, message?: string, error?: string}
     */
    private function executeUpdateUnit(int $userId, array $payload): array
    {
        $id  = (int) ($payload['id'] ?? 0);
        $res = (new UnitService())->update($id, $payload, $userId);
        if (! ($res['ok'] ?? false)) {
            return ['ok' => false, 'error' => $this->firstError($res, 'Gagal memperbarui satuan.')];
        }

        return ['ok' => true, 'message' => 'Satuan "' . (string) ($payload['name'] ?? '') . '" berhasil diperbarui.'];
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{ok: bool, message?: string, error?: string}
     */
    private function executeArchiveRestore(int $userId, array $payload): array
    {
        $entityType = (string) ($payload['entity_type'] ?? '');
        $action     = (string) ($payload['action'] ?? '');
        $id         = (int) ($payload['id'] ?? 0);
        $label      = (string) ($payload['label'] ?? ('#' . $id));

        $svc = match ($entityType) {
            'product'   => new ProductService(),
            'warehouse' => new WarehouseService(),
            'category'  => new CategoryService(),
            'unit'      => new UnitService(),
            default     => null,
        };

        if ($svc === null || ! in_array($action, ['archive', 'restore'], true)) {
            return ['ok' => false, 'error' => 'Target arsip/pulihkan tidak valid.'];
        }

        $res = $action === 'archive' ? $svc->archive($id, $userId) : $svc->restore($id, $userId);
        if (! ($res['ok'] ?? false)) {
            return ['ok' => false, 'error' => (string) ($res['error'] ?? 'Gagal memproses arsip/pulihkan.')];
        }

        $verb = $action === 'archive' ? 'diarsipkan' : 'dipulihkan';

        return ['ok' => true, 'message' => ucfirst($entityType) . ' "' . $label . '" berhasil ' . $verb . '.'];
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{ok: bool, message?: string, error?: string}
     */
    private function executeReverseTransaction(int $userId, int $tenantId, array $payload): array
    {
        $txId   = (int) ($payload['transaction_id'] ?? 0);
        $reason = (string) ($payload['reason_notes'] ?? '');
        $ref    = (string) ($payload['transaction_no'] ?? $payload['reference_number'] ?? ('#' . $txId));

        $res = (new StockService())->reverse($userId, $txId, $reason, $tenantId);
        if (! ($res['ok'] ?? false)) {
            return ['ok' => false, 'error' => (string) ($res['error'] ?? 'Gagal melakukan reversal transaksi.')];
        }

        return ['ok' => true, 'message' => 'Transaksi ' . $ref . ' berhasil di-reversal.'];
    }

    /**
     * Rencana restock yang disetujui menjadi Pesanan Pembelian (PO) berstatus "Dipesan".
     * Stok belum berubah: stok baru bertambah saat gudang menerima barang dari PO.
     * Pengguna boleh menghapus produk dan mengubah jumlah, tetapi tidak boleh menambah produk di luar draft.
     *
     * @param array<string, mixed>                 $payload
     * @param list<array<string, mixed>>|null      $overrides
     * @return array{ok: bool, message?: string, error?: string, data?: array<string, mixed>}
     */
    private function executeRestockPlan(int $userId, int $tenantId, array $payload, ?array $overrides): array
    {
        $applied = self::applyRestockOverrides(is_array($payload['items'] ?? null) ? $payload['items'] : [], $overrides);
        if (! $applied['ok']) {
            return ['ok' => false, 'error' => $applied['error']];
        }

        $res = (new PurchaseOrderService())->createPerSupplier($userId, $tenantId, (int) ($payload['warehouse_id'] ?? 0), $applied['items'], [
            'source' => (string) ($payload['source'] ?? 'chat'),
            'notes'  => trim((string) ($payload['notes'] ?? '')) ?: 'Dibuat dari rekomendasi Asisten AI',
        ]);
        if (! ($res['ok'] ?? false)) {
            return ['ok' => false, 'error' => (string) ($res['error'] ?? 'Gagal membuat pesanan.')];
        }

        // Jumlah final ikut di pesan: langkah rencana berikutnya (mis. pesan ke supplier) membacanya dari sini.
        $drafts = array_column($payload['items'], null, 'product_id');
        $final  = implode(', ', array_map(static fn (array $i): string => $drafts[$i['product_id']]['name'] . ' ' . str_replace('.', ',', (string) $i['qty']) . ' ' . $drafts[$i['product_id']]['unit_name'], $applied['items']));

        return [
            'ok'      => true,
            'message' => 'Pesanan ' . $res['po_no'] . ' dibuat (' . $applied['detail'] . ', estimasi Rp ' . number_format((float) $res['total'], 0, ',', '.') . '). Dipesan: ' . $final . '. Stok bertambah saat barang diterima di gudang.'
                . (count($res['orders'] ?? []) > 1 ? ' Pesanan dipecah per supplier.' : '')
                . ' Kirim pesanan ke supplier lewat WhatsApp dari halaman pesanan.',
            'data'    => $res,
        ];
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function executeSupplierMessage(int $userId, int $tenantId, array $payload): array
    {
        $res = (new SupplierMessageService())->send(
            $userId,
            $tenantId,
            (int) ($payload['supplier_id'] ?? 0),
            (string) ($payload['message'] ?? ''),
            isset($payload['po_id']) ? (int) $payload['po_id'] : null
        );
        if (! $res['ok']) {
            return ['ok' => false, 'error' => $res['error']];
        }

        return ['ok' => true, 'message' => $res['message'], 'link' => $res['link'] ?? null];
    }

    /**
     * Terapkan pilihan & jumlah hasil suntingan pengguna pada daftar item draft restock.
     *
     * @param list<array<string, mixed>>      $draftList
     * @param list<array<string, mixed>>|null $overrides
     * @return array{ok: bool, error?: string, items?: list<array<string, mixed>>, detail?: string}
     */
    public static function applyRestockOverrides(array $draftList, ?array $overrides): array
    {
        $draftItems = [];
        foreach ($draftList as $item) {
            $draftItems[(int) $item['product_id']] = $item;
        }

        if ($overrides === null) {
            $overrides = array_map(static fn (array $i): array => ['product_id' => $i['product_id'], 'qty' => $i['qty']], array_values($draftItems));
        }

        $items  = [];
        $edited = 0;
        foreach ($overrides as $override) {
            if (! is_array($override)) {
                continue;
            }
            $pid = (int) ($override['product_id'] ?? 0);
            if (! isset($draftItems[$pid])) {
                return ['ok' => false, 'error' => 'Produk yang dipilih tidak ada di draft restock.'];
            }
            $draft = $draftItems[$pid];
            $raw   = $override['qty'] ?? null;
            if (! is_numeric($raw)) {
                return ['ok' => false, 'error' => 'Jumlah untuk ' . $draft['name'] . ' tidak valid.'];
            }
            $qty = (float) $raw;
            if ($qty <= 0 || $qty > 1000000000) {
                return ['ok' => false, 'error' => 'Jumlah untuk ' . $draft['name'] . ' harus lebih dari 0.'];
            }
            if (empty($draft['allow_decimal']) && floor($qty) != $qty) {
                return ['ok' => false, 'error' => 'Satuan ' . $draft['unit_name'] . ' untuk ' . $draft['name'] . ' tidak boleh desimal.'];
            }
            if (abs($qty - (float) $draft['qty']) > 1e-9) {
                $edited++;
            }
            $items[$pid] = [
                'product_id' => $pid,
                'qty'        => $qty,
                'unit_price' => $draft['purchase_price'] ?? null,
                'reason'     => $draft['reason'] ?? null,
            ];
        }

        if ($items === []) {
            return ['ok' => false, 'error' => 'Pilih minimal satu produk untuk dipesan.'];
        }

        $detail = count($items) . ' dari ' . count($draftItems) . ' produk';
        if ($edited > 0) {
            $detail .= ', ' . $edited . ' jumlah diubah pengguna';
        }

        return ['ok' => true, 'items' => array_values($items), 'detail' => $detail];
    }

    /**
     * @param array<string, mixed> $res
     */
    private function firstError(array $res, string $fallback): string
    {
        if (! empty($res['error'])) {
            return (string) $res['error'];
        }
        $errors = is_array($res['errors'] ?? null) ? $res['errors'] : [];

        return $errors !== [] ? (string) reset($errors) : $fallback;
    }

    /** @return resource|null */
    private function acquireTokenLock()
    {
        $dir = WRITEPATH . 'cache';
        if (! is_dir($dir)) {
            return null;
        }
        // Satu berkas kunci bersama: bagian kritisnya hanya ambil+hapus cache (milidetik),
        // jadi tidak perlu berkas per token yang menumpuk di writable/cache.
        $handle = @fopen($dir . DIRECTORY_SEPARATOR . 'ai_action.lock', 'c');
        if ($handle === false) {
            return null;
        }
        flock($handle, LOCK_EX);

        return $handle;
    }

    /** @param resource|null $handle */
    private function releaseTokenLock($handle): void
    {
        if (is_resource($handle)) {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    private function cacheKey(int $tenantId, int $userId, string $token): string
    {
        return 'ai_pending_' . $tenantId . '_' . $userId . '_' . $token;
    }
}
