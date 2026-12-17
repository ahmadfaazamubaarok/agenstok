<?php

namespace App\Database\Seeds;

use App\Libraries\Uuid;
use CodeIgniter\Database\Seeder;
use RuntimeException;

/**
 * Supplier demo (fiktif) untuk tenant "budi" + contoh percakapan WhatsApp pada satu pesanan.
 * Nomor memakai awalan 62800000 yang bukan nomor seluler sungguhan.
 * Aman dijalankan ulang: dilewati bila supplier "CV Kopi Nusantara" sudah ada.
 *   php spark db:seed SupplierDemoSeeder
 */
class SupplierDemoSeeder extends Seeder
{
    public function run()
    {
        if (ENVIRONMENT === 'production') {
            throw new RuntimeException('SupplierDemoSeeder hanya untuk development/testing.');
        }

        $tenant = $this->db->table('tenants')->where('subdomain', 'budi')->get()->getRowArray();
        if (! is_array($tenant)) {
            echo "Tenant budi belum ada.\n";

            return;
        }
        $tenantId = (int) $tenant['id'];
        if ($this->db->table('suppliers')->where('tenant_id', $tenantId)->where('name', 'CV Kopi Nusantara')->countAllResults() > 0) {
            echo "Supplier demo sudah ada, dilewati.\n";

            return;
        }

        $now       = gmdate('Y-m-d H:i:s');
        $suppliers = [
            ['CV Kopi Nusantara', 'Pak Hendra', '6280000000101', 4, 'Minimal order 10 kg. Kirim Senin & Kamis.', ['KOPI-AR1', 'KOPI-RB1']],
            ['UD Gula Aren Sejahtera', 'Bu Ratna', '6280000000102', 3, 'Gula aren organik dari Banten.', ['GULA-01']],
            ['Toko Kemasan Jaya', 'Mas Dimas', '6280000000103', 2, 'Box & label kemasan, bisa cetak logo.', ['BOX-01']],
        ];
        $ids = [];
        foreach ($suppliers as [$name, $contact, $phone, $lead, $notes, $skus]) {
            $this->db->table('suppliers')->insert([
                'uuid'           => Uuid::v4(),
                'tenant_id'      => $tenantId,
                'name'           => $name,
                'contact_name'   => $contact,
                'phone'          => $phone,
                'email'          => null,
                'address'        => 'Alamat fiktif untuk demo',
                'lead_time_days' => $lead,
                'notes'          => $notes,
                'created_at'     => $now,
                'updated_at'     => $now,
            ]);
            $sid        = (int) $this->db->insertID();
            $ids[$name] = $sid;
            $this->db->table('products')->where('tenant_id', $tenantId)->whereIn('sku', $skus)->update(['default_supplier_id' => $sid]);
        }

        // Contoh percakapan: pesanan terbuka pertama dikirim ke CV Kopi Nusantara dan sudah dibalas.
        $po = $this->db->table('purchase_orders')->where('tenant_id', $tenantId)->whereIn('status', ['ordered', 'partial'])->orderBy('id', 'ASC')->get(1)->getRowArray();
        if (is_array($po)) {
            // Supplier percakapan mengikuti supplier utama produk di pesanan itu.
            $first = $this->db->table('purchase_order_items i')->select('p.default_supplier_id')->join('products p', 'p.id = i.product_id')
                ->where('i.purchase_order_id', (int) $po['id'])->get(1)->getRowArray();
            $sid     = (int) ($first['default_supplier_id'] ?? 0) ?: $ids['CV Kopi Nusantara'];
            $supRow  = $this->db->table('suppliers')->where('id', $sid)->get()->getRowArray();
            $supName = (string) $supRow['name'];
            $contact = (string) $supRow['contact_name'];
            $phone   = (string) $supRow['phone'];
            $owner = $this->db->table('users')->where('tenant_id', $tenantId)->where('role', 'owner')->get()->getRowArray();
            $this->db->table('purchase_orders')->where('id', (int) $po['id'])->update(['supplier_id' => $sid, 'supplier_name' => $supName]);
            $sent = gmdate('Y-m-d H:i:s', time() - 3 * 3600);
            $this->db->table('supplier_messages')->insert([
                'tenant_id' => $tenantId, 'supplier_id' => $sid, 'purchase_order_id' => (int) $po['id'],
                'direction' => 'out', 'channel' => 'wa_gateway', 'status' => 'sent', 'phone' => $phone,
                'body'      => 'Halo ' . $contact . ", kami dari Toko Budi Jaya.\n\nKami ingin memesan (No. " . $po['po_no'] . ").\nMohon konfirmasi ketersediaan barang, harga, dan perkiraan tanggal kirim. Terima kasih.",
                'wa_message_id' => 'DEMO-OUT-1', 'sent_by' => is_array($owner) ? (int) $owner['id'] : null, 'created_at' => $sent,
            ]);
            $this->db->table('supplier_messages')->insert([
                'tenant_id' => $tenantId, 'supplier_id' => $sid, 'purchase_order_id' => (int) $po['id'],
                'direction' => 'in', 'channel' => 'wa_gateway', 'status' => 'received', 'phone' => $phone,
                'body'      => 'Siap, barang ready. Kami kirim hari Kamis pagi ya, harga sama seperti bulan lalu.',
                'wa_message_id' => 'DEMO-IN-1',
                'agent_summary' => 'Supplier mengonfirmasi barang tersedia dengan harga sama, dikirim Kamis pagi. Saran: siapkan penerimaan barang di gudang pada hari Kamis.',
                'created_at' => gmdate('Y-m-d H:i:s', time() - 2 * 3600),
            ]);
        }

        echo "Supplier demo ditambahkan.\n";
    }
}
