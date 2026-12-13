<?php

namespace App\Database\Seeds;

use App\Enums\TransactionType;
use App\Enums\UserRole;
use App\Libraries\AgentBriefingService;
use App\Libraries\ProductService;
use App\Libraries\PurchaseOrderService;
use App\Libraries\StockService;
use App\Libraries\TenantContext;
use App\Libraries\UnitService;
use CodeIgniter\Database\Seeder;
use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;

/**
 * Data demo untuk fitur agen proaktif (tenant "budi"): riwayat pemakaian 30 hari,
 * satu transaksi keluar janggal, satu stok tidak bergerak, satu pesanan yang menunggu barang,
 * lalu menjalankan rapat agen sehingga Inbox Agen langsung berisi usulan saat juri login.
 *
 * Semua data fiktif. Aman dijalankan ulang: dilewati bila produk KOPI-RB1 sudah ada.
 *   php spark db:seed AgentDemoSeeder
 */
class AgentDemoSeeder extends Seeder
{
    public function run()
    {
        if (ENVIRONMENT === 'production') {
            throw new RuntimeException('AgentDemoSeeder hanya boleh dijalankan di environment development/testing.');
        }

        $tenant = $this->db->table('tenants')->where('subdomain', 'budi')->get()->getRowArray();
        if (! is_array($tenant)) {
            echo "Tenant budi belum ada. Jalankan DemoSeeder terlebih dahulu.\n";

            return;
        }
        $tenantId = (int) $tenant['id'];

        if ($this->db->table('products')->where('tenant_id', $tenantId)->where('sku', 'KOPI-RB1')->countAllResults() > 0) {
            echo "Data demo agen sudah ada, dilewati.\n";

            return;
        }

        TenantContext::setTenant($tenant, 'budi.localhost');

        $ownerId = (int) $this->db->table('users')->where('tenant_id', $tenantId)->where('role', UserRole::OWNER)->get()->getRowArray()['id'];
        $whMain  = $this->idBy('warehouses', $tenantId, 'code', 'GDG-PST');
        $whCab   = $this->idBy('warehouses', $tenantId, 'code', 'GDG-CBG');
        $arabika = $this->idBy('products', $tenantId, 'sku', 'KOPI-AR1');
        $gula    = $this->idBy('products', $tenantId, 'sku', 'GULA-01');
        $box     = $this->idBy('products', $tenantId, 'sku', 'BOX-01');

        $tz    = new DateTimeZone('Asia/Jakarta');
        $today = new DateTimeImmutable('today', $tz);
        $stock = new StockService();

        // Stok tambahan 40 hari lalu, supaya riwayat pemakaian 30 hari bisa berjalan.
        $this->post($stock, $ownerId, TransactionType::IN, $whMain, [
            ['product_id' => $arabika, 'quantity' => '60'],
            ['product_id' => $gula, 'quantity' => '30'],
            ['product_id' => $box, 'quantity' => '40'],
        ], $today->modify('-40 days'), 'Pembelian awal bulan', 'PO-DEMO-010');

        // Produk yang tidak pernah keluar: modal tertahan.
        $units  = (new UnitService())->list('active');
        $kgRow  = array_values(array_filter($units, static fn (array $u): bool => $u['name'] === 'kg'))[0];
        $robust = (int) (new ProductService())->create([
            'sku'               => 'KOPI-RB1',
            'name'              => 'Kopi Robusta Lampung',
            'unit_id'           => (string) $kgRow['id'],
            'default_min_stock' => '5',
            'purchase_price'    => '60000',
            'selling_price'     => '85000',
        ], $ownerId)['id'];
        $this->post($stock, $ownerId, TransactionType::IN, $whMain, [
            ['product_id' => $robust, 'quantity' => '25'],
        ], $today->modify('-45 days'), 'Stok musiman', 'PO-DEMO-011');

        // Pemakaian harian 29 hari terakhir (penjualan ke kedai).
        for ($d = 29; $d >= 2; $d--) {
            $this->post($stock, $ownerId, TransactionType::OUT, $whMain, [
                ['product_id' => $arabika, 'quantity' => $d % 3 === 0 ? '3' : '2'],
                ['product_id' => $gula, 'quantity' => '1'],
                ['product_id' => $box, 'quantity' => (string) (5 + ($d % 3))],
            ], $today->modify('-' . $d . ' days'), 'Penjualan harian kedai', null);

            if ($d % 2 === 0) {
                $this->post($stock, $ownerId, TransactionType::OUT, $whCab, [
                    ['product_id' => $box, 'quantity' => '2'],
                ], $today->modify('-' . $d . ' days'), 'Penjualan cabang', null);
            }
        }

        // Transaksi janggal: 15 kg kopi keluar kemarin pukul 23.10 WIB.
        $yesterday = $today->modify('-1 day');
        $txId      = $this->post($stock, $ownerId, TransactionType::OUT, $whMain, [
            ['product_id' => $arabika, 'quantity' => '15'],
        ], $yesterday, 'Keluar untuk acara', 'SJ-DEMO-099');
        $this->db->table('stock_transactions')->where('id', $txId)->update([
            'created_at' => $yesterday->setTime(23, 10)->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
        ]);

        // Pesanan yang sedang dalam perjalanan ke gudang cabang (untuk dicoba diterima admin gudang).
        (new PurchaseOrderService())->create($ownerId, $tenantId, $whCab, [
            ['product_id' => $box, 'qty' => 60, 'reason' => 'Persediaan kemasan cabang'],
        ], [
            'source'        => 'manual',
            'supplier_name' => 'CV Kemasan Prima',
            'notes'         => 'Dipesan via WhatsApp supplier',
            'expected_date' => $today->modify('+1 day')->format('Y-m-d'),
        ]);

        $res = (new AgentBriefingService(null, false))->run($tenantId, 'seed');
        echo 'Rapat agen demo: ' . ($res['summary'] ?? ($res['error'] ?? '-')) . "\n";

        TenantContext::reset();
    }

    /**
     * @param list<array<string, mixed>> $items
     */
    private function post(StockService $stock, int $userId, string $type, int $warehouseId, array $items, DateTimeImmutable $date, string $notes, ?string $ref): int
    {
        $res = $stock->post($userId, $type, $warehouseId, $items, [
            'transaction_date' => $date->format('Y-m-d'),
            'notes'            => $notes,
            'reference_no'     => $ref,
        ]);
        if (! ($res['ok'] ?? false)) {
            throw new RuntimeException('Gagal membuat data demo: ' . ($res['error'] ?? '-'));
        }

        // Samakan waktu pencatatan dengan tanggal bisnis (pukul 10.00 WIB) agar riwayat terlihat wajar.
        $this->db->table('stock_transactions')->where('id', (int) $res['transaction_id'])->update([
            'created_at' => $date->setTime(10, 0)->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
        ]);

        return (int) $res['transaction_id'];
    }

    private function idBy(string $table, int $tenantId, string $column, string $value): int
    {
        $row = $this->db->table($table)->select('id')->where('tenant_id', $tenantId)->where($column, $value)->get()->getRowArray();
        if (! is_array($row)) {
            throw new RuntimeException('Data demo dasar tidak lengkap: ' . $table . ' ' . $value . ' tidak ditemukan.');
        }

        return (int) $row['id'];
    }
}
