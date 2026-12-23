<?php

namespace App\Database\Seeds;

use App\Enums\TransactionType;
use App\Enums\UserRole;
use App\Libraries\ProductService;
use App\Libraries\StockService;
use App\Libraries\TenantContext;
use App\Libraries\UnitService;
use App\Models\TenantEntityModel;
use CodeIgniter\Database\Seeder;
use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;

class KopiBongkarDummySeeder extends Seeder
{
    public function run()
    {
        if (ENVIRONMENT === 'production') {
            throw new RuntimeException('Seeder dummy hanya boleh dijalankan di environment development/testing.');
        }

        $tenant = (new TenantEntityModel())->findBySubdomain('sarah');
        if (! is_array($tenant)) {
            throw new RuntimeException('Tenant Sarah (subdomain: sarah) belum ada. Jalankan DemoSeeder terlebih dahulu.');
        }

        $tenantId = (int) $tenant['id'];
        $owner    = $this->db->table('users')
            ->where('tenant_id', $tenantId)
            ->where('role', UserRole::OWNER)
            ->where('is_active', 1)
            ->get()
            ->getRowArray();

        if (! is_array($owner)) {
            throw new RuntimeException('Owner milik tenant Sarah tidak ditemukan.');
        }

        $ownerId = (int) $owner['id'];

        TenantContext::setTenant($tenant, 'sarah.localhost');

        $warehouse = $this->db->table('warehouses')
            ->where('tenant_id', $tenantId)
            ->where('is_active', 1)
            ->where('archived_at IS NULL', null, false)
            ->orderBy('id', 'ASC')
            ->get()
            ->getRowArray();

        if (! is_array($warehouse)) {
            throw new RuntimeException('Gudang aktif untuk tenant Sarah tidak ditemukan.');
        }
        $warehouseId = (int) $warehouse['id'];

        $product = $this->db->table('products')
            ->where('tenant_id', $tenantId)
            ->groupStart()
                ->where('sku', 'KOPI-BGK')
                ->orLike('name', 'Kopi Bongkar')
            ->groupEnd()
            ->get()
            ->getRowArray();

        if (! is_array($product)) {
            $units  = (new UnitService())->list('active');
            $pcsRow = array_values(array_filter($units, static fn (array $u): bool => strtolower((string) $u['name']) === 'pcs'))[0]
                ?? $units[0];

            $res = (new ProductService())->create([
                'sku'               => 'KOPI-BGK',
                'barcode'           => '899000900001',
                'name'              => 'Kopi Bongkar',
                'unit_id'           => (string) $pcsRow['id'],
                'default_min_stock' => '15',
                'purchase_price'    => '18000',
                'selling_price'     => '25000',
                'description'       => 'Produk kopi kemasan siap seduh (data dummy).',
            ], $ownerId);

            if (! $res['ok']) {
                throw new RuntimeException('Gagal membuat produk Kopi Bongkar: ' . json_encode($res['errors'] ?? []));
            }
            $productId = (int) $res['id'];
        } else {
            $productId = (int) $product['id'];
            if ((float) ($product['purchase_price'] ?? 0) <= 0 || (float) ($product['selling_price'] ?? 0) <= 0) {
                $this->db->table('products')
                    ->where('tenant_id', $tenantId)
                    ->where('id', $productId)
                    ->update([
                        'purchase_price' => '18000.00',
                        'selling_price'  => '25000.00',
                    ]);
            }
        }

        // Read current stock in warehouse so we never go negative
        $wsRow = $this->db->table('warehouse_stocks')
            ->where('tenant_id', $tenantId)
            ->where('warehouse_id', $warehouseId)
            ->where('product_id', $productId)
            ->get()
            ->getRowArray();
        $currentStock = (int) round((float) ($wsRow['quantity'] ?? 0));

        $stockSvc = new StockService();
        $todayWib = new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta'));

        $inNotes = [
            'Kulak dari Supplier Kopi Nusantara',
            'Restok mingguan gudang',
            'Pembelian batch baru',
            'Kulak tambahan persiapan akhir pekan',
        ];
        $outNotes = [
            'Penjualan harian toko',
            'Order pelanggan grosir',
            'Penjualan online marketplace',
            'Pengiriman ke reseller',
            'Penjualan promo akhir bulan',
        ];

        $postedCount = 0;

        for ($i = 1; $i <= 100; $i++) {
            $daysAgo = (int) floor((100 - $i) / 3);
            $txDate  = $todayWib->modify('-' . $daysAgo . ' days')->format('Y-m-d');

            // Ensure first transaction or low stock always does IN
            if ($i === 1 || $currentStock < 20 || $i % 5 === 0) {
                $qty  = random_int(25, 60);
                $note = $inNotes[array_rand($inNotes)];
                $res  = $stockSvc->post($ownerId, TransactionType::IN, $warehouseId, [
                    ['product_id' => $productId, 'quantity' => (string) $qty],
                ], [
                    'transaction_date' => $txDate,
                    'notes'            => $note,
                ], $tenantId);

                if ($res['ok']) {
                    $currentStock += $qty;
                    $postedCount++;
                }
            } elseif ($i % 17 === 0 && $currentStock >= 3) {
                // Occasional stock opname adjustment (-1 or +2)
                $delta      = -1;
                $countedQty = $currentStock + $delta;
                $res        = $stockSvc->post($ownerId, TransactionType::ADJUSTMENT, $warehouseId, [
                    [
                        'product_id'  => $productId,
                        'counted_qty' => (string) $countedQty,
                        'line_notes'  => 'Kemasan rusak saat sortir',
                    ],
                ], [
                    'transaction_date' => $txDate,
                    'reason'           => 'damaged',
                ], $tenantId);

                if ($res['ok']) {
                    $currentStock = $countedQty;
                    $postedCount++;
                }
            } else {
                $maxOut = min(15, $currentStock);
                $qty    = random_int(1, max(1, $maxOut));
                $note   = $outNotes[array_rand($outNotes)];

                // Vary selling price occasionally (promo/grosir/normal)
                $pricePool = ['25000', '25000', '25000', '24000', '26000', '17000'];
                $unitPrice = $pricePool[array_rand($pricePool)];

                $res = $stockSvc->post($ownerId, TransactionType::OUT, $warehouseId, [
                    [
                        'product_id' => $productId,
                        'quantity'   => (string) $qty,
                        'unit_price' => $unitPrice,
                    ],
                ], [
                    'transaction_date' => $txDate,
                    'notes'            => $note,
                ], $tenantId);

                if ($res['ok']) {
                    $currentStock -= $qty;
                    $postedCount++;
                }
            }

            // Waktu catat ikut tanggal transaksi agar data dummy tidak dianggap janggal oleh agen.
            if ($res['ok'] && $daysAgo > 0) {
                $this->db->table('stock_transactions')
                    ->where('id', $res['transaction_id'])
                    ->update(['created_at' => $txDate . ' 03:00:00']);
            }
        }

        TenantContext::reset();

        echo "Berhasil menyuntikkan {$postedCount} transaksi dummy untuk produk Kopi Bongkar (ID: {$productId}) di tenant {$tenant['name']} (Stok akhir: {$currentStock}).\n";
    }
}
