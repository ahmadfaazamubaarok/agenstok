<?php

namespace App\Libraries;

use App\Enums\AdjustmentReason;
use App\Enums\PermissionKey;
use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Enums\UserRole;
use Config\Database;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

class StockService
{
    private const MAX_DEADLOCK_RETRIES = 3;

    private PermissionService $permissions;
    private ActivityLogger $logger;

    public function __construct(?PermissionService $permissions = null, ?ActivityLogger $logger = null)
    {
        // Pesan error (mis. "stok tidak mencukupi") memakai format_id_number dari helper ini.
        helper('format');

        $this->permissions = $permissions ?? new PermissionService();
        $this->logger      = $logger ?? new ActivityLogger();
    }

    /**
     * @param list<array{product_id: int|string, quantity?: float|int|string, counted_qty?: float|int|string, line_notes?: string|null}> $items
     * @param array{transaction_date?: string, reason?: string|null, reference_no?: string|null, notes?: string|null} $meta
     * @return array{ok: bool, error?: string, transaction_id?: int, transaction_no?: string}
     */
    public function post(
        int $userId,
        string $type,
        int $warehouseId,
        array $items,
        array $meta = [],
        ?int $tenantId = null
    ): array {
        $tid = $tenantId ?? TenantContext::id();
        if ($tid === null) {
            return ['ok' => false, 'error' => 'Konteks tenant tidak valid.'];
        }

        $requiredPerm = match ($type) {
            TransactionType::IN         => PermissionKey::STOCK_IN,
            TransactionType::OUT        => PermissionKey::STOCK_OUT,
            TransactionType::ADJUSTMENT => PermissionKey::STOCK_ADJUST,
            default                     => null,
        };

        if ($requiredPerm === null) {
            return ['ok' => false, 'error' => 'Tipe transaksi tidak valid.'];
        }

        if (
            ! $this->permissions->hasPermission($userId, $requiredPerm, $tid)
            || ! $this->permissions->hasWarehouseAccess($userId, $warehouseId, $tid)
        ) {
            return ['ok' => false, 'error' => 'Anda tidak memiliki izin untuk melakukan transaksi di gudang ini.'];
        }

        $db        = Database::connect();
        $warehouse = $db->table('warehouses')
            ->where('tenant_id', $tid)
            ->where('id', $warehouseId)
            ->where('is_active', 1)
            ->where('archived_at IS NULL', null, false)
            ->get()
            ->getRowArray();

        if (! is_array($warehouse)) {
            return ['ok' => false, 'error' => 'Gudang tidak ditemukan atau tidak aktif.'];
        }

        $txDate = trim((string) ($meta['transaction_date'] ?? ''));
        if ($txDate === '') {
            $txDate = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d');
        }

        $todayWib = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d');
        if (! self::isValidDate($txDate) || $txDate > $todayWib) {
            return ['ok' => false, 'error' => 'Tanggal transaksi tidak valid atau berada di masa depan.'];
        }

        $reason = null;
        if ($type === TransactionType::ADJUSTMENT) {
            $reason = trim((string) ($meta['reason'] ?? ''));
            if (! in_array($reason, AdjustmentReason::ALL, true)) {
                return ['ok' => false, 'error' => 'Alasan penyesuaian stok wajib dipilih.'];
            }
        }

        $prepared = $this->prepareItems($db, $tid, $type, $items);
        if (! $prepared['ok']) {
            return ['ok' => false, 'error' => $prepared['error']];
        }

        $sortedItems = $prepared['items'];
        $refNo       = $this->nullableTrim($meta['reference_no'] ?? null);
        $notes       = $this->nullableTrim($meta['notes'] ?? null);

        $prefix = match ($type) {
            TransactionType::IN         => 'IN',
            TransactionType::OUT        => 'OUT',
            TransactionType::ADJUSTMENT => 'ADJ',
        };

        return $this->runWithDeadlockRetry(function () use ($db, $tid, $userId, $type, $warehouseId, $txDate, $reason, $refNo, $notes, $prefix, $sortedItems): array {
            $db->transBegin();
            try {
                $now   = gmdate('Y-m-d H:i:s');
                $txNo  = $this->nextTransactionNo($db, $tid, $prefix, $txDate);

                $db->table('stock_transactions')->insert([
                    'uuid'             => Uuid::v4(),
                    'tenant_id'        => $tid,
                    'transaction_no'   => $txNo,
                    'type'             => $type,
                    'warehouse_id'     => $warehouseId,
                    'status'           => TransactionStatus::POSTED,
                    'reason'           => $reason,
                    'reference_no'     => $refNo,
                    'notes'            => $notes,
                    'transaction_date' => $txDate,
                    'created_by'       => $userId,
                    'created_at'       => $now,
                ]);
                $txId = (int) $db->insertID();

                $postedLines  = 0;
                $txItemsBatch = [];

                foreach ($sortedItems as $item) {
                    $productId = $item['product_id'];

                    $db->query(
                        'INSERT IGNORE INTO warehouse_stocks (tenant_id, warehouse_id, product_id, quantity, min_stock, updated_at) VALUES (?, ?, ?, 0.000, ?, ?)',
                        [$tid, $warehouseId, $productId, $item['default_min_stock'], $now]
                    );

                    $stockRow = $db->query(
                        'SELECT quantity FROM warehouse_stocks WHERE tenant_id = ? AND warehouse_id = ? AND product_id = ? FOR UPDATE',
                        [$tid, $warehouseId, $productId]
                    )->getRowArray();

                    $qtyBeforeMilli = $this->toMilli((string) ($stockRow['quantity'] ?? '0'));

                    if ($type === TransactionType::IN) {
                        $qtyChangeMilli = $item['qty_milli'];
                    } elseif ($type === TransactionType::OUT) {
                        $qtyChangeMilli = -$item['qty_milli'];
                    } else {
                        $qtyChangeMilli = $item['qty_milli'] - $qtyBeforeMilli;
                    }

                    if ($type === TransactionType::ADJUSTMENT && $qtyChangeMilli === 0) {
                        continue;
                    }

                    $qtyAfterMilli = $qtyBeforeMilli + $qtyChangeMilli;
                    if ($qtyAfterMilli < 0) {
                        $db->transRollback();
                        $avail = format_id_number($qtyBeforeMilli / 1000, $item['allow_decimal'] ? 3 : 0);

                        return [
                            'ok'    => false,
                            'error' => sprintf('Stok %s tidak mencukupi (tersedia: %s %s).', $item['name'], $avail, $item['unit_name']),
                        ];
                    }

                    $db->query(
                        'UPDATE warehouse_stocks SET quantity = ?, updated_at = ? WHERE tenant_id = ? AND warehouse_id = ? AND product_id = ?',
                        [$this->fromMilli($qtyAfterMilli), $now, $tid, $warehouseId, $productId]
                    );

                    $txItemsBatch[] = [
                        'tenant_id'      => $tid,
                        'transaction_id' => $txId,
                        'product_id'     => $productId,
                        'qty_change'     => $this->fromMilli($qtyChangeMilli),
                        'qty_before'     => $this->fromMilli($qtyBeforeMilli),
                        'qty_after'      => $this->fromMilli($qtyAfterMilli),
                        'unit_price'     => $item['unit_price'],
                        'line_notes'     => $item['line_notes'],
                    ];

                    $postedLines++;
                }

                if ($txItemsBatch !== []) {
                    $db->table('stock_transaction_items')->insertBatch($txItemsBatch);
                }

                if ($type === TransactionType::ADJUSTMENT && $postedLines === 0) {
                    $db->transRollback();

                    return ['ok' => false, 'error' => 'Tidak ada selisih stok untuk disesuaikan.'];
                }

                if ($db->transStatus() === false) {
                    $db->transRollback();

                    return ['ok' => false, 'error' => 'Gagal menyimpan transaksi stok.'];
                }

                $db->transCommit();
            } catch (Throwable $e) {
                $db->transRollback();
                throw $e;
            }

            $this->logger->log('stock.posted', 'stock_transaction', $txId, [
                'transaction_no' => $txNo,
                'type'           => $type,
                'warehouse_id'   => $warehouseId,
            ], $tid, $userId);

            return [
                'ok'             => true,
                'transaction_id' => $txId,
                'transaction_no' => $txNo,
            ];
        });
    }

    /**
     * @return array{ok: bool, error?: string, transaction_id?: int, transaction_no?: string}
     */
    public function reverse(int $userId, int $transactionId, string $reasonNotes, ?int $tenantId = null): array
    {
        $tid = $tenantId ?? TenantContext::id();
        if ($tid === null) {
            return ['ok' => false, 'error' => 'Konteks tenant tidak valid.'];
        }

        $db   = Database::connect();
        $user = $db->table('users')
            ->select('role, is_active')
            ->where('tenant_id', $tid)
            ->where('id', $userId)
            ->where('is_active', 1)
            ->get()
            ->getRowArray();

        if (! is_array($user) || $user['role'] !== UserRole::OWNER) {
            return ['ok' => false, 'error' => 'Hanya Owner yang berhak melakukan reversal transaksi.'];
        }

        $reasonNotes = trim($reasonNotes);
        if ($reasonNotes === '') {
            return ['ok' => false, 'error' => 'Alasan pembatalan (reversal) wajib diisi.'];
        }

        return $this->runWithDeadlockRetry(function () use ($db, $tid, $userId, $transactionId, $reasonNotes): array {
            $db->transBegin();
            try {
                $orig = $db->query(
                    'SELECT * FROM stock_transactions WHERE tenant_id = ? AND id = ? FOR UPDATE',
                    [$tid, $transactionId]
                )->getRowArray();

                if (! is_array($orig)) {
                    $db->transRollback();

                    return ['ok' => false, 'error' => 'Transaksi tidak ditemukan.'];
                }

                if ($orig['type'] === TransactionType::REVERSAL) {
                    $db->transRollback();

                    return ['ok' => false, 'error' => 'Transaksi bertipe reversal tidak dapat dibatalkan lagi.'];
                }

                if ($orig['status'] === TransactionStatus::REVERSED) {
                    $db->transRollback();

                    return ['ok' => false, 'error' => 'Transaksi ini sudah pernah di-reversal.'];
                }

                $origItems = $db->table('stock_transaction_items sti')
                    ->select('sti.*, p.name AS product_name, u.name AS unit_name, u.allow_decimal')
                    ->join('products p', 'p.tenant_id = sti.tenant_id AND p.id = sti.product_id')
                    ->join('units u', 'u.tenant_id = p.tenant_id AND u.id = p.unit_id')
                    ->where('sti.tenant_id', $tid)
                    ->where('sti.transaction_id', $transactionId)
                    ->orderBy('sti.product_id', 'ASC')
                    ->get()
                    ->getResultArray();

                $todayWib    = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d');
                $now         = gmdate('Y-m-d H:i:s');
                $revNo       = $this->nextTransactionNo($db, $tid, 'REV', $todayWib);
                $warehouseId = (int) $orig['warehouse_id'];

                $db->table('stock_transactions')->insert([
                    'uuid'                    => Uuid::v4(),
                    'tenant_id'               => $tid,
                    'transaction_no'          => $revNo,
                    'type'                    => TransactionType::REVERSAL,
                    'warehouse_id'            => $warehouseId,
                    'status'                  => TransactionStatus::POSTED,
                    'reason'                  => null,
                    'reference_no'            => $orig['transaction_no'],
                    'notes'                   => $reasonNotes,
                    'transaction_date'        => $todayWib,
                    'reverses_transaction_id' => $transactionId,
                    'created_by'              => $userId,
                    'created_at'              => $now,
                ]);
                $revId = (int) $db->insertID();

                foreach ($origItems as $item) {
                    $productId = (int) $item['product_id'];
                    $stockRow  = $db->query(
                        'SELECT quantity FROM warehouse_stocks WHERE tenant_id = ? AND warehouse_id = ? AND product_id = ? FOR UPDATE',
                        [$tid, $warehouseId, $productId]
                    )->getRowArray();

                    $qtyBeforeMilli = $this->toMilli((string) ($stockRow['quantity'] ?? '0'));
                    $qtyChangeMilli = -$this->toMilli((string) $item['qty_change']);
                    $qtyAfterMilli  = $qtyBeforeMilli + $qtyChangeMilli;

                    if ($qtyAfterMilli < 0) {
                        $db->transRollback();
                        $avail = format_id_number($qtyBeforeMilli / 1000, ((int) $item['allow_decimal'] === 1) ? 3 : 0);

                        return [
                            'ok'    => false,
                            'error' => sprintf(
                                'Reversal ditolak: stok %s akan menjadi negatif (tersedia: %s %s).',
                                $item['product_name'],
                                $avail,
                                $item['unit_name']
                            ),
                        ];
                    }

                    $db->query(
                        'UPDATE warehouse_stocks SET quantity = ?, updated_at = ? WHERE tenant_id = ? AND warehouse_id = ? AND product_id = ?',
                        [$this->fromMilli($qtyAfterMilli), $now, $tid, $warehouseId, $productId]
                    );

                    $db->table('stock_transaction_items')->insert([
                        'tenant_id'      => $tid,
                        'transaction_id' => $revId,
                        'product_id'     => $productId,
                        'qty_change'     => $this->fromMilli($qtyChangeMilli),
                        'qty_before'     => $this->fromMilli($qtyBeforeMilli),
                        'qty_after'      => $this->fromMilli($qtyAfterMilli),
                        'unit_price'     => $item['unit_price'] ?? null,
                        'line_notes'     => 'Reversal ' . $orig['transaction_no'],
                    ]);
                }

                $db->table('stock_transactions')
                    ->where('tenant_id', $tid)
                    ->where('id', $transactionId)
                    ->update(['status' => TransactionStatus::REVERSED]);

                if ($db->transStatus() === false) {
                    $db->transRollback();

                    return ['ok' => false, 'error' => 'Gagal menyimpan transaksi reversal.'];
                }

                $db->transCommit();
            } catch (Throwable $e) {
                $db->transRollback();
                throw $e;
            }

            $this->logger->log('stock.reversed', 'stock_transaction', $revId, [
                'reversal_no'             => $revNo,
                'reverses_transaction_id' => $transactionId,
                'reverses_transaction_no' => $orig['transaction_no'],
            ], $tid, $userId);

            return [
                'ok'             => true,
                'transaction_id' => $revId,
                'transaction_no' => $revNo,
            ];
        });
    }

    /**
     * @param \CodeIgniter\Database\BaseConnection $db
     * @param list<array<string, mixed>>           $rawItems
     * @return array{ok: bool, error?: string, items?: list<array<string, mixed>>}
     */
    private function prepareItems($db, int $tenantId, string $type, array $rawItems): array
    {
        if ($rawItems === []) {
            return ['ok' => false, 'error' => 'Minimal satu produk harus ditambahkan.'];
        }

        $productIds = [];
        foreach ($rawItems as $row) {
            $pid = (int) ($row['product_id'] ?? 0);
            if ($pid <= 0) {
                return ['ok' => false, 'error' => 'Produk tidak valid.'];
            }
            $productIds[] = $pid;
        }
        $productIds = array_values(array_unique($productIds));

        $productRows = $db->table('products p')
            ->select('p.id, p.name, p.default_min_stock, u.name AS unit_name, u.allow_decimal')
            ->join('units u', 'u.tenant_id = p.tenant_id AND u.id = p.unit_id')
            ->where('p.tenant_id', $tenantId)
            ->where('p.archived_at IS NULL', null, false)
            ->whereIn('p.id', $productIds)
            ->get()
            ->getResultArray();

        $productsById = [];
        foreach ($productRows as $p) {
            $productsById[(int) $p['id']] = $p;
        }

        $merged = [];
        foreach ($rawItems as $row) {
            $pid = (int) $row['product_id'];
            if (! isset($productsById[$pid])) {
                return ['ok' => false, 'error' => 'Terdapat produk yang tidak ditemukan atau sudah diarsipkan.'];
            }

            $product      = $productsById[$pid];
            $allowDecimal = (int) $product['allow_decimal'] === 1;
            $rawQty       = $type === TransactionType::ADJUSTMENT
                ? ($row['counted_qty'] ?? $row['quantity'] ?? '')
                : ($row['quantity'] ?? '');

            $normalized = str_replace(',', '.', trim((string) $rawQty));
            if ($normalized === '' || ! is_numeric($normalized)) {
                return ['ok' => false, 'error' => sprintf('Kuantitas untuk %s harus berupa angka.', $product['name'])];
            }

            $floatVal = (float) $normalized;
            if ($type === TransactionType::ADJUSTMENT) {
                if ($floatVal < 0) {
                    return ['ok' => false, 'error' => sprintf('Jumlah hitung fisik %s tidak boleh negatif.', $product['name'])];
                }
            } elseif ($floatVal <= 0) {
                return ['ok' => false, 'error' => sprintf('Kuantitas %s harus lebih dari 0.', $product['name'])];
            }

            if (! $allowDecimal && floor($floatVal) != $floatVal) {
                return ['ok' => false, 'error' => sprintf('Satuan %s (%s) tidak mengizinkan desimal.', $product['name'], $product['unit_name'])];
            }

            $milli     = $this->toMilli($normalized);
            $lineNotes = $this->nullableTrim($row['line_notes'] ?? null);
            $unitPrice = null;

            if ($type === TransactionType::OUT && isset($row['unit_price']) && trim((string) $row['unit_price']) !== '') {
                $priceNorm = str_replace(',', '.', trim((string) $row['unit_price']));
                if (! is_numeric($priceNorm) || (float) $priceNorm < 0) {
                    return ['ok' => false, 'error' => sprintf('Harga jual untuk %s harus berupa angka >= 0.', $product['name'])];
                }
                $unitPrice = number_format((float) $priceNorm, 2, '.', '');
            }

            if (isset($merged[$pid])) {
                if ($type === TransactionType::ADJUSTMENT) {
                    $merged[$pid]['qty_milli'] = $milli;
                } else {
                    $merged[$pid]['qty_milli'] += $milli;
                }
                if ($lineNotes !== null) {
                    $merged[$pid]['line_notes'] = $lineNotes;
                }
                if ($unitPrice !== null) {
                    $merged[$pid]['unit_price'] = $unitPrice;
                }
            } else {
                $merged[$pid] = [
                    'product_id'        => $pid,
                    'name'              => (string) $product['name'],
                    'unit_name'         => (string) $product['unit_name'],
                    'allow_decimal'     => $allowDecimal,
                    'default_min_stock' => (string) $product['default_min_stock'],
                    'qty_milli'         => $milli,
                    'unit_price'        => $unitPrice,
                    'line_notes'        => $lineNotes,
                ];
            }
        }

        ksort($merged, SORT_NUMERIC);

        return ['ok' => true, 'items' => array_values($merged)];
    }

    /**
     * @param \CodeIgniter\Database\BaseConnection $db
     */
    private function nextTransactionNo($db, int $tenantId, string $prefix, string $txDate): string
    {
        $ym         = substr(str_replace('-', '', $txDate), 0, 6);
        $counterKey = $prefix . '-' . $ym;

        $db->query(
            'INSERT INTO tenant_counters (tenant_id, counter_key, last_number) VALUES (?, ?, 0) ON DUPLICATE KEY UPDATE last_number = last_number',
            [$tenantId, $counterKey]
        );

        $row = $db->query(
            'SELECT last_number FROM tenant_counters WHERE tenant_id = ? AND counter_key = ? FOR UPDATE',
            [$tenantId, $counterKey]
        )->getRowArray();

        $next = ((int) ($row['last_number'] ?? 0)) + 1;

        $db->query(
            'UPDATE tenant_counters SET last_number = ? WHERE tenant_id = ? AND counter_key = ?',
            [$next, $tenantId, $counterKey]
        );

        return sprintf('%s-%s-%04d', $prefix, $ym, $next);
    }

    /**
     * @template T
     * @param callable(): array<string, mixed> $fn
     * @return array<string, mixed>
     */
    private function runWithDeadlockRetry(callable $fn): array
    {
        for ($attempt = 1; $attempt <= self::MAX_DEADLOCK_RETRIES; $attempt++) {
            try {
                return $fn();
            } catch (Throwable $e) {
                $code = (int) $e->getCode();
                $msg  = $e->getMessage();
                $isLockError = in_array($code, [1205, 1213], true)
                    || str_contains($msg, 'Deadlock')
                    || str_contains($msg, 'Lock wait timeout');

                if (! $isLockError) {
                    log_message('error', 'StockService gagal: ' . get_class($e) . ': ' . $msg);

                    return ['ok' => false, 'error' => 'Transaksi gagal diproses. Silakan coba lagi atau hubungi admin.'];
                }
                if ($attempt === self::MAX_DEADLOCK_RETRIES) {
                    return ['ok' => false, 'error' => 'Transaksi gagal diproses karena antrean kunci database. Silakan coba lagi.'];
                }

                usleep(50000 * $attempt);
            }
        }

        return ['ok' => false, 'error' => 'Transaksi gagal diproses.'];
    }

    private static function isValidDate(string $date): bool
    {
        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m)) {
            return false;
        }

        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }

    private function toMilli(string $decimal): int
    {
        return (int) round((float) $decimal * 1000);
    }

    private function fromMilli(int $milli): string
    {
        return number_format($milli / 1000, 3, '.', '');
    }

    private function nullableTrim(mixed $val): ?string
    {
        $trimmed = trim((string) ($val ?? ''));

        return $trimmed === '' ? null : $trimmed;
    }
}
