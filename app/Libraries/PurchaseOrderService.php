<?php

namespace App\Libraries;

use App\Enums\PermissionKey;
use App\Enums\TransactionType;
use App\Enums\UserRole;
use Config\Database;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/**
 * Pesanan pembelian (PO).
 *
 * Menyetujui restock hanya membuat PO berstatus "ordered" — stok belum berubah.
 * Stok baru bertambah saat gudang menerima barang (receive), lewat StockService
 * sebagai transaksi stok masuk dengan reference_no = nomor PO.
 */
class PurchaseOrderService
{
    public const STATUS_ORDERED   = 'ordered';
    public const STATUS_PARTIAL   = 'partial';
    public const STATUS_RECEIVED  = 'received';
    public const STATUS_CANCELLED = 'cancelled';

    public const OPEN_STATUSES = [self::STATUS_ORDERED, self::STATUS_PARTIAL];

    public const STATUS_LABELS = [
        self::STATUS_ORDERED   => 'Dipesan',
        self::STATUS_PARTIAL   => 'Diterima sebagian',
        self::STATUS_RECEIVED  => 'Diterima',
        self::STATUS_CANCELLED => 'Dibatalkan',
    ];

    private PermissionService $permissions;
    private ActivityLogger $logger;

    public function __construct(?PermissionService $permissions = null, ?ActivityLogger $logger = null)
    {
        $this->permissions = $permissions ?? new PermissionService();
        $this->logger      = $logger ?? new ActivityLogger();
    }

    /**
     * @param list<array<string, mixed>> $items  [{product_id, qty, unit_price?, reason?}]
     * @param array<string, mixed>       $meta   {supplier_name?, notes?, expected_date?, source?, proposal_id?}
     * @return array{ok: bool, error?: string, id?: int, uuid?: string, po_no?: string, total?: float}
     */
    public function create(int $userId, int $tenantId, int $warehouseId, array $items, array $meta = []): array
    {
        if (! $this->permissions->hasPermission($userId, PermissionKey::STOCK_IN, $tenantId)
            || ! $this->permissions->hasWarehouseAccess($userId, $warehouseId, $tenantId)) {
            return ['ok' => false, 'error' => 'Anda tidak memiliki izin membuat pesanan untuk gudang ini.'];
        }

        $db        = Database::connect();
        $warehouse = $db->table('warehouses')
            ->select('id, name')
            ->where('tenant_id', $tenantId)
            ->where('id', $warehouseId)
            ->where('archived_at IS NULL', null, false)
            ->get()
            ->getRowArray();
        if (! is_array($warehouse)) {
            return ['ok' => false, 'error' => 'Gudang tidak ditemukan atau sudah diarsipkan.'];
        }

        $productIds = array_values(array_unique(array_filter(array_map(
            static fn ($it): int => (int) ($it['product_id'] ?? 0),
            $items
        ))));
        if ($productIds === []) {
            return ['ok' => false, 'error' => 'Pesanan harus berisi minimal satu produk.'];
        }

        $rows = $db->table('products p')
            ->select('p.id, p.name, p.purchase_price, p.default_supplier_id, u.name AS unit_name, u.allow_decimal')
            ->join('units u', 'u.tenant_id = p.tenant_id AND u.id = p.unit_id')
            ->where('p.tenant_id', $tenantId)
            ->where('p.archived_at IS NULL', null, false)
            ->whereIn('p.id', $productIds)
            ->get()
            ->getResultArray();
        $products = [];
        foreach ($rows as $row) {
            $products[(int) $row['id']] = $row;
        }

        $lines = [];
        foreach ($items as $it) {
            $pid = (int) ($it['product_id'] ?? 0);
            if (! isset($products[$pid])) {
                return ['ok' => false, 'error' => 'Produk ID ' . $pid . ' tidak ditemukan atau diarsipkan.'];
            }
            $prod = $products[$pid];
            $qty  = $this->validQty($it['qty'] ?? null, (int) $prod['allow_decimal'] === 1);
            if ($qty === null) {
                return ['ok' => false, 'error' => 'Jumlah pesanan untuk ' . $prod['name'] . ' tidak valid.'];
            }
            $price = isset($it['unit_price']) && is_numeric($it['unit_price'])
                ? max(0.0, (float) $it['unit_price'])
                : (float) ($prod['purchase_price'] ?? 0);

            if (isset($lines[$pid])) {
                $lines[$pid]['ordered_qty'] += $qty;
                continue;
            }
            $lines[$pid] = [
                'product_id'  => $pid,
                'ordered_qty' => $qty,
                'unit_price'  => $price,
                'reason'      => mb_substr(trim((string) ($it['reason'] ?? '')), 0, 160) ?: null,
            ];
        }

        // Supplier: dari meta, atau otomatis bila semua produk punya supplier utama yang sama.
        $supplier = null;
        if (! empty($meta['supplier_id'])) {
            $supplier = (new SupplierService())->find($tenantId, (int) $meta['supplier_id']);
        } else {
            $sids = array_values(array_unique(array_map(static fn (array $p) => $p['default_supplier_id'], array_intersect_key($products, $lines))));
            if (count($sids) === 1 && $sids[0] !== null) {
                $supplier = (new SupplierService())->find($tenantId, (int) $sids[0]);
            }
        }
        if ($supplier !== null && $supplier['archived_at'] !== null) {
            $supplier = null;
        }

        $total        = array_sum(array_map(static fn (array $l): float => $l['ordered_qty'] * $l['unit_price'], $lines));
        $expectedDate = trim((string) ($meta['expected_date'] ?? ''));
        if ($expectedDate !== '' && ! self::isValidDate($expectedDate)) {
            $expectedDate = '';
        }

        $db->transBegin();
        try {
            $now  = gmdate('Y-m-d H:i:s');
            $poNo = $this->nextPoNumber($db, $tenantId);
            $uuid = Uuid::v4();

            $db->table('purchase_orders')->insert([
                'uuid'           => $uuid,
                'tenant_id'      => $tenantId,
                'po_no'          => $poNo,
                'warehouse_id'   => $warehouseId,
                'status'         => self::STATUS_ORDERED,
                'source'         => in_array($meta['source'] ?? '', ['agent', 'agent_auto', 'chat', 'manual'], true) ? $meta['source'] : 'manual',
                'proposal_id'    => isset($meta['proposal_id']) ? (int) $meta['proposal_id'] : null,
                'supplier_id'    => $supplier !== null ? (int) $supplier['id'] : null,
                'supplier_name'  => $supplier !== null ? $supplier['name'] : $this->nullable($meta['supplier_name'] ?? null, 120),
                'notes'          => $this->nullable($meta['notes'] ?? null, 2000),
                'expected_date'  => $expectedDate !== '' ? $expectedDate : null,
                'total_estimate' => round($total, 2),
                'created_by'     => $userId,
                'created_at'     => $now,
                'updated_at'     => $now,
            ]);
            $poId = (int) $db->insertID();

            foreach ($lines as $line) {
                $db->table('purchase_order_items')->insert([
                    'tenant_id'         => $tenantId,
                    'purchase_order_id' => $poId,
                    'product_id'        => $line['product_id'],
                    'ordered_qty'       => $line['ordered_qty'],
                    'received_qty'      => 0,
                    'unit_price'        => $line['unit_price'],
                    'reason'            => $line['reason'],
                ]);
            }

            if ($db->transStatus() === false) {
                $db->transRollback();

                return ['ok' => false, 'error' => 'Gagal menyimpan pesanan.'];
            }
            $db->transCommit();
        } catch (Throwable $e) {
            $db->transRollback();
            log_message('error', 'PurchaseOrderService::create gagal: ' . $e->getMessage());

            return ['ok' => false, 'error' => 'Gagal menyimpan pesanan.'];
        }

        $this->logger->log('purchase_order.created', 'purchase_order', $poId, [
            'po_no'        => $poNo,
            'warehouse_id' => $warehouseId,
            'source'       => $meta['source'] ?? 'manual',
            'items'        => count($lines),
        ], $tenantId, $userId);

        return [
            'ok'            => true,
            'id'            => $poId,
            'uuid'          => $uuid,
            'po_no'         => $poNo,
            'total'         => round($total, 2),
            'supplier_id'   => $supplier !== null ? (int) $supplier['id'] : null,
            'supplier_name' => $supplier !== null ? (string) $supplier['name'] : null,
        ];
    }

    /**
     * Buat pesanan yang dipecah per supplier utama produk (satu PO untuk tiap supplier,
     * produk tanpa supplier dikumpulkan dalam satu PO tersendiri).
     *
     * @param list<array<string, mixed>> $items
     * @param array<string, mixed>       $meta
     * @return array{ok: bool, error?: string, orders?: list<array<string, mixed>>, po_no?: string, uuid?: string, total?: float}
     */
    public function createPerSupplier(int $userId, int $tenantId, int $warehouseId, array $items, array $meta = []): array
    {
        $ids = array_values(array_unique(array_filter(array_map(static fn ($it): int => (int) ($it['product_id'] ?? 0), $items))));
        $map = [];
        if ($ids !== []) {
            foreach (Database::connect()->table('products p')
                ->select('p.id, p.default_supplier_id')
                ->join('suppliers s', 's.id = p.default_supplier_id AND s.archived_at IS NULL', 'left')
                ->select('s.id AS active_supplier')
                ->where('p.tenant_id', $tenantId)
                ->whereIn('p.id', $ids)
                ->get()->getResultArray() as $r) {
                $map[(int) $r['id']] = $r['active_supplier'] !== null ? (int) $r['active_supplier'] : 0;
            }
        }

        $groups = [];
        foreach ($items as $it) {
            $groups[$map[(int) ($it['product_id'] ?? 0)] ?? 0][] = $it;
        }
        if (count($groups) <= 1) {
            $res = $this->create($userId, $tenantId, $warehouseId, $items, $meta);

            return $res['ok'] ? $res + ['orders' => [$res]] : $res;
        }

        // All-or-nothing: owner menyetujui satu paket usulan, jadi PO supplier
        // yang sudah tersimpan tidak boleh tertinggal bila grup berikutnya gagal.
        // Transaksi bersarang CodeIgniter hanya commit/rollback di lapisan terluar,
        // sehingga transaksi di dalam create() ikut transaksi ini.
        $db = Database::connect();
        $db->transBegin();
        $orders = [];
        foreach ($groups as $sid => $groupItems) {
            $res = $this->create($userId, $tenantId, $warehouseId, $groupItems, $meta + ($sid > 0 ? ['supplier_id' => $sid] : []));
            if (! $res['ok']) {
                $db->transRollback();

                return $res;
            }
            $orders[] = $res;
        }
        $db->transCommit();

        return [
            'ok'     => true,
            'orders' => $orders,
            'po_no'  => implode(', ', array_column($orders, 'po_no')),
            'uuid'   => (string) $orders[0]['uuid'],
            'total'  => round(array_sum(array_column($orders, 'total')), 2),
        ];
    }

    /**
     * Terima barang dari PO. Jumlah boleh kurang dari sisa pesanan (diterima sebagian).
     *
     * @param array<int, mixed> $receivedByProduct product_id => qty diterima
     * @return array{ok: bool, error?: string, transaction_no?: string, status?: string}
     */
    public function receive(int $userId, int $tenantId, string $uuid, array $receivedByProduct, string $notes = ''): array
    {
        $po = $this->findByUuid($userId, $tenantId, $uuid);
        if ($po === null) {
            return ['ok' => false, 'error' => 'Pesanan tidak ditemukan.'];
        }
        if (! in_array($po['status'], self::OPEN_STATUSES, true)) {
            return ['ok' => false, 'error' => 'Pesanan ini sudah ' . strtolower(self::STATUS_LABELS[$po['status']] ?? $po['status']) . '.'];
        }
        if (! $this->permissions->hasPermission($userId, PermissionKey::STOCK_IN, $tenantId)) {
            return ['ok' => false, 'error' => 'Anda tidak memiliki izin mencatat stok masuk.'];
        }

        $stockItems = [];
        $increments = [];
        foreach ($po['items'] as $item) {
            $pid = (int) $item['product_id'];
            $raw = $receivedByProduct[$pid] ?? null;
            if ($raw === null || $raw === '' || (is_numeric($raw) && (float) $raw == 0.0)) {
                continue;
            }
            $qty = $this->validQty($raw, (bool) $item['allow_decimal']);
            if ($qty === null) {
                return ['ok' => false, 'error' => 'Jumlah diterima untuk ' . $item['product_name'] . ' tidak valid.'];
            }
            if ($qty > $item['remaining_qty'] + 1e-9) {
                return ['ok' => false, 'error' => 'Jumlah diterima ' . $item['product_name'] . ' melebihi sisa pesanan (' . $this->fmt($item['remaining_qty']) . ' ' . $item['unit_name'] . ').'];
            }
            $stockItems[]     = ['product_id' => $pid, 'quantity' => (string) $qty];
            $increments[$pid] = $qty;
        }

        if ($stockItems === []) {
            return ['ok' => false, 'error' => 'Isi jumlah barang yang diterima untuk minimal satu produk.'];
        }

        // Klaim jumlah diterima secara atomik sebelum stok masuk dicatat, agar
        // klik ganda / dua penerimaan bersamaan tidak menerima melebihi pesanan.
        $db      = Database::connect();
        $claimed = [];
        foreach ($increments as $pid => $qty) {
            $db->query(
                'UPDATE purchase_order_items i
                   JOIN purchase_orders po ON po.id = i.purchase_order_id
                    SET i.received_qty = i.received_qty + ?
                  WHERE i.tenant_id = ? AND i.purchase_order_id = ? AND i.product_id = ?
                    AND po.tenant_id = ? AND po.status IN (?, ?)
                    AND i.received_qty + ? <= i.ordered_qty + 0.0005',
                [$qty, $tenantId, (int) $po['id'], $pid, $tenantId, self::STATUS_ORDERED, self::STATUS_PARTIAL, $qty]
            );
            if ($db->affectedRows() !== 1) {
                $this->revertReceivedClaims($tenantId, (int) $po['id'], $claimed);

                return ['ok' => false, 'error' => 'Pesanan ini sudah diterima atau dibatalkan oleh proses lain. Muat ulang halaman untuk melihat sisa pesanan.'];
            }
            $claimed[$pid] = $qty;
        }

        $note = trim($notes);
        try {
            $res = (new StockService($this->permissions))->post($userId, TransactionType::IN, (int) $po['warehouse_id'], $stockItems, [
                'reference_no' => $po['po_no'],
                'notes'        => 'Penerimaan ' . $po['po_no'] . ($note !== '' ? ' — ' . $note : ''),
            ], $tenantId);
        } catch (Throwable $e) {
            $this->revertReceivedClaims($tenantId, (int) $po['id'], $claimed);

            throw $e;
        }
        if (! ($res['ok'] ?? false)) {
            $this->revertReceivedClaims($tenantId, (int) $po['id'], $claimed);

            return ['ok' => false, 'error' => (string) ($res['error'] ?? 'Gagal mencatat penerimaan barang.')];
        }

        $now = gmdate('Y-m-d H:i:s');

        $remaining = $db->table('purchase_order_items')
            ->select('SUM(GREATEST(ordered_qty - received_qty, 0)) AS remaining', false)
            ->where('purchase_order_id', (int) $po['id'])
            ->get()
            ->getRowArray();
        $status = ((float) ($remaining['remaining'] ?? 0)) <= 0.0005 ? self::STATUS_RECEIVED : self::STATUS_PARTIAL;

        $db->table('purchase_orders')
            ->where('tenant_id', $tenantId)
            ->where('id', (int) $po['id'])
            ->whereIn('status', self::OPEN_STATUSES)
            ->update([
                'status'      => $status,
                'updated_at'  => $now,
                'received_at' => $status === self::STATUS_RECEIVED ? $now : null,
            ]);

        $this->logger->log('purchase_order.received', 'purchase_order', (int) $po['id'], [
            'po_no'          => $po['po_no'],
            'transaction_no' => $res['transaction_no'] ?? null,
            'status'         => $status,
        ], $tenantId, $userId);

        (new AgentActivityService())->log($tenantId, 'user', $userId, 'po.received', 'Barang ' . $po['po_no'] . ' diterima di ' . $po['warehouse_name'], ($status === self::STATUS_RECEIVED ? 'Diterima lengkap' : 'Diterima sebagian') . '. Stok masuk ' . ($res['transaction_no'] ?? '') . '.', '/purchase-orders/' . $po['uuid']);

        return ['ok' => true, 'transaction_no' => (string) ($res['transaction_no'] ?? ''), 'status' => $status];
    }

    /**
     * @return array{ok: bool, error?: string}
     */
    public function cancel(int $userId, int $tenantId, string $uuid, string $reason = ''): array
    {
        if (! $this->isOwner($userId, $tenantId)) {
            return ['ok' => false, 'error' => 'Hanya Owner yang dapat membatalkan pesanan.'];
        }
        $po = $this->findByUuid($userId, $tenantId, $uuid);
        if ($po === null) {
            return ['ok' => false, 'error' => 'Pesanan tidak ditemukan.'];
        }
        if (! in_array($po['status'], self::OPEN_STATUSES, true)) {
            return ['ok' => false, 'error' => 'Hanya pesanan yang masih terbuka yang bisa dibatalkan.'];
        }

        $now   = gmdate('Y-m-d H:i:s');
        $notes = trim($reason) !== '' ? trim((string) $po['notes'] . "\nDibatalkan: " . trim($reason)) : $po['notes'];
        $db    = Database::connect();
        $db->table('purchase_orders')
            ->where('tenant_id', $tenantId)
            ->where('id', (int) $po['id'])
            ->whereIn('status', self::OPEN_STATUSES)
            ->update([
                'status'       => self::STATUS_CANCELLED,
                'notes'        => $notes,
                'cancelled_at' => $now,
                'updated_at'   => $now,
            ]);
        if ($db->affectedRows() !== 1) {
            return ['ok' => false, 'error' => 'Pesanan ini sudah selesai atau dibatalkan oleh proses lain.'];
        }

        $this->logger->log('purchase_order.cancelled', 'purchase_order', (int) $po['id'], ['po_no' => $po['po_no']], $tenantId, $userId);
        (new AgentActivityService())->log($tenantId, 'user', $userId, 'po.cancelled', 'Pesanan ' . $po['po_no'] . ' dibatalkan', trim($reason) !== '' ? trim($reason) : null, '/purchase-orders/' . $po['uuid']);

        return ['ok' => true];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function list(int $userId, int $tenantId, string $status = '', int $limit = 50): array
    {
        $warehouseIds = $this->permissions->getAccessibleWarehouseIds($userId, $tenantId);
        if ($warehouseIds === []) {
            return [];
        }

        $builder = Database::connect()->table('purchase_orders po')
            ->select('po.id, po.uuid, po.po_no, po.status, po.source, po.supplier_name, po.expected_date, po.total_estimate, po.created_at, po.received_at, w.name AS warehouse_name, u.name AS creator_name, COUNT(i.id) AS item_count, SUM(i.ordered_qty) AS ordered_total, SUM(i.received_qty) AS received_total', false)
            ->join('warehouses w', 'w.tenant_id = po.tenant_id AND w.id = po.warehouse_id')
            ->join('users u', 'u.id = po.created_by', 'left')
            ->join('purchase_order_items i', 'i.purchase_order_id = po.id', 'left')
            ->where('po.tenant_id', $tenantId)
            ->whereIn('po.warehouse_id', $warehouseIds)
            ->groupBy('po.id')
            ->orderBy('po.created_at', 'DESC')
            ->limit(max(1, min(200, $limit)));

        if ($status === 'open') {
            $builder->whereIn('po.status', self::OPEN_STATUSES);
        } elseif (isset(self::STATUS_LABELS[$status])) {
            $builder->where('po.status', $status);
        }

        return $builder->get()->getResultArray();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByUuid(int $userId, int $tenantId, string $uuid): ?array
    {
        $db = Database::connect();
        $po = $db->table('purchase_orders po')
            ->select('po.*, w.name AS warehouse_name, w.code AS warehouse_code, u.name AS creator_name')
            ->join('warehouses w', 'w.tenant_id = po.tenant_id AND w.id = po.warehouse_id')
            ->join('users u', 'u.id = po.created_by', 'left')
            ->where('po.tenant_id', $tenantId)
            ->where('po.uuid', $uuid)
            ->get()
            ->getRowArray();

        if (! is_array($po) || ! $this->permissions->hasWarehouseAccess($userId, (int) $po['warehouse_id'], $tenantId)) {
            return null;
        }

        $items = $db->table('purchase_order_items i')
            ->select('i.product_id, i.ordered_qty, i.received_qty, i.unit_price, i.reason, p.sku, p.name AS product_name, un.name AS unit_name, un.allow_decimal')
            ->join('products p', 'p.tenant_id = i.tenant_id AND p.id = i.product_id')
            ->join('units un', 'un.tenant_id = p.tenant_id AND un.id = p.unit_id')
            ->where('i.purchase_order_id', (int) $po['id'])
            ->orderBy('p.name', 'ASC')
            ->get()
            ->getResultArray();

        foreach ($items as &$item) {
            $item['ordered_qty']   = (float) $item['ordered_qty'];
            $item['received_qty']  = (float) $item['received_qty'];
            $item['remaining_qty'] = max(0.0, $item['ordered_qty'] - $item['received_qty']);
            $item['allow_decimal'] = (int) $item['allow_decimal'] === 1;
        }
        unset($item);

        $po['items']        = $items;
        $po['status_label'] = self::STATUS_LABELS[$po['status']] ?? $po['status'];

        return $po;
    }

    /**
     * Jumlah yang sudah dipesan tetapi belum diterima, per gudang & produk.
     *
     * @param list<int> $warehouseIds
     * @return array<string, float> kunci "warehouseId:productId"
     */
    public function openOrderQuantities(int $tenantId, array $warehouseIds): array
    {
        if ($warehouseIds === []) {
            return [];
        }

        $rows = Database::connect()->table('purchase_order_items i')
            ->select('po.warehouse_id, i.product_id, SUM(GREATEST(i.ordered_qty - i.received_qty, 0)) AS open_qty', false)
            ->join('purchase_orders po', 'po.id = i.purchase_order_id')
            ->where('po.tenant_id', $tenantId)
            ->whereIn('po.warehouse_id', $warehouseIds)
            ->whereIn('po.status', self::OPEN_STATUSES)
            ->groupBy(['po.warehouse_id', 'i.product_id'])
            ->get()
            ->getResultArray();

        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row['warehouse_id'] . ':' . (int) $row['product_id']] = (float) $row['open_qty'];
        }

        return $map;
    }

    /**
     * Masih ada pesanan terbuka dengan sisa barang untuk produk atau gudang ini?
     */
    public function hasOpenOrder(int $tenantId, string $column, int $id): bool
    {
        return Database::connect()->table('purchase_order_items i')
            ->join('purchase_orders po', 'po.id = i.purchase_order_id')
            ->where('po.tenant_id', $tenantId)
            ->where($column, $id)
            ->whereIn('po.status', self::OPEN_STATUSES)
            ->where('i.ordered_qty > i.received_qty', null, false)
            ->countAllResults() > 0;
    }

    public function countOpen(int $userId, int $tenantId): int
    {
        $warehouseIds = $this->permissions->getAccessibleWarehouseIds($userId, $tenantId);
        if ($warehouseIds === []) {
            return 0;
        }

        return (int) Database::connect()->table('purchase_orders')
            ->where('tenant_id', $tenantId)
            ->whereIn('warehouse_id', $warehouseIds)
            ->whereIn('status', self::OPEN_STATUSES)
            ->countAllResults();
    }

    private function nextPoNumber($db, int $tenantId): string
    {
        $ym         = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Ym');
        $counterKey = 'PO-' . $ym;

        $db->query(
            'INSERT INTO tenant_counters (tenant_id, counter_key, last_number) VALUES (?, ?, 0) ON DUPLICATE KEY UPDATE last_number = last_number',
            [$tenantId, $counterKey]
        );
        $row  = $db->query('SELECT last_number FROM tenant_counters WHERE tenant_id = ? AND counter_key = ? FOR UPDATE', [$tenantId, $counterKey])->getRowArray();
        $next = ((int) ($row['last_number'] ?? 0)) + 1;
        $db->query('UPDATE tenant_counters SET last_number = ? WHERE tenant_id = ? AND counter_key = ?', [$next, $tenantId, $counterKey]);

        return sprintf('PO-%s-%04d', $ym, $next);
    }

    /**
     * @param array<int, float> $claimed product_id => qty yang sudah diklaim
     */
    private function revertReceivedClaims(int $tenantId, int $poId, array $claimed): void
    {
        $db = Database::connect();
        foreach ($claimed as $pid => $qty) {
            $db->query(
                'UPDATE purchase_order_items
                    SET received_qty = GREATEST(received_qty - ?, 0)
                  WHERE tenant_id = ? AND purchase_order_id = ? AND product_id = ?',
                [$qty, $tenantId, $poId, $pid]
            );
        }
    }

    private static function isValidDate(string $date): bool
    {
        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m)) {
            return false;
        }

        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }

    private function validQty(mixed $raw, bool $allowDecimal): ?float
    {
        if (! is_numeric($raw)) {
            return null;
        }
        $qty = round((float) $raw, 3);
        if ($qty <= 0 || $qty > 1000000000) {
            return null;
        }
        if (! $allowDecimal && floor($qty) != $qty) {
            return null;
        }

        return $qty;
    }

    private function isOwner(int $userId, int $tenantId): bool
    {
        $row = Database::connect()->table('users')
            ->select('role')
            ->where('id', $userId)
            ->where('tenant_id', $tenantId)
            ->where('is_active', 1)
            ->get()
            ->getRowArray();

        return is_array($row) && $row['role'] === UserRole::OWNER;
    }

    private function nullable(mixed $value, int $max): ?string
    {
        $text = trim((string) ($value ?? ''));

        return $text === '' ? null : mb_substr($text, 0, $max);
    }

    private function fmt(float $n): string
    {
        return rtrim(rtrim(number_format($n, 3, ',', '.'), '0'), ',');
    }
}
