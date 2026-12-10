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
    private const TTL_SECONDS = 300; // 5 menit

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
     * @return array<string, mixed>
     */
    public function createPending(
        int $userId,
        int $tenantId,
        string $actionType,
        string $title,
        array $summaryLines,
        array $payload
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

        return [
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
     * @return array{ok: bool, message?: string, error?: string, data?: array<string, mixed>}
     */
    public function resolve(int $userId, int $tenantId, string $token, string $decision): array
    {
        $token = trim($token);
        if ($token === '' || ! preg_match('/^[a-f0-9]{32}$/', $token)) {
            return ['ok' => false, 'error' => 'Token konfirmasi tidak valid.'];
        }

        $key    = $this->cacheKey($tenantId, $userId, $token);
        $record = $this->cache->get($key);

        if (! is_array($record) || (int) ($record['user_id'] ?? 0) !== $userId || (int) ($record['tenant_id'] ?? 0) !== $tenantId) {
            return ['ok' => false, 'error' => 'Draft aksi sudah kedaluwarsa atau tidak ditemukan. Silakan buat ulang permintaan.'];
        }

        // Token sekali pakai: hapus langsung agar tidak bisa dieksekusi dua kali.
        $this->cache->delete($key);

        if ($decision !== 'confirm') {
            return ['ok' => true, 'message' => 'Aksi dibatalkan. Tidak ada data yang diubah.'];
        }

        $actionType = (string) ($record['action_type'] ?? '');
        $payload    = is_array($record['payload'] ?? null) ? $record['payload'] : [];

        return match ($actionType) {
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
            default                  => ['ok' => false, 'error' => 'Jenis aksi tidak dikenal.'],
        };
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
        $res = (new ProductService())->create($payload, $userId);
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
     * @return array{ok: bool, message?: string, error?: string}
     */
    private function executeCreateWarehouse(int $userId, array $payload): array
    {
        $res = (new WarehouseService())->create($payload, $userId);
        if (! ($res['ok'] ?? false)) {
            return ['ok' => false, 'error' => $this->firstError($res, 'Gagal menambahkan gudang.')];
        }

        return ['ok' => true, 'message' => 'Gudang "' . (string) ($payload['name'] ?? '') . '" (' . (string) ($payload['code'] ?? '') . ') berhasil ditambahkan.'];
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
        $ref    = (string) ($payload['reference_number'] ?? ('#' . $txId));

        $res = (new StockService())->reverse($userId, $txId, $reason, $tenantId);
        if (! ($res['ok'] ?? false)) {
            return ['ok' => false, 'error' => (string) ($res['error'] ?? 'Gagal melakukan reversal transaksi.')];
        }

        return ['ok' => true, 'message' => 'Transaksi ' . $ref . ' berhasil di-reversal.'];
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

    private function cacheKey(int $tenantId, int $userId, string $token): string
    {
        return 'ai_pending_' . $tenantId . '_' . $userId . '_' . $token;
    }
}
