<?php

namespace App\Database\Seeds;

use App\Libraries\Uuid;
use CodeIgniter\Database\Seeder;

class ArticleSeeder extends Seeder
{
    public function run()
    {
        $now = date('Y-m-d H:i:s');

        $categories = [
            [
                'slug'        => 'memulai',
                'name'        => 'Memulai',
                'description' => 'Langkah cepat menyiapkan subdomain, gudang, dan katalog produk pertama.',
                'sort_order'  => 1,
            ],
            [
                'slug'        => 'ledger-audit',
                'name'        => 'Ledger & Audit',
                'description' => 'Prinsip append-only ledger, anti stok negatif, dan prosedur reversal.',
                'sort_order'  => 2,
            ],
            [
                'slug'        => 'hak-akses',
                'name'        => 'Hak Akses & Tim',
                'description' => 'Mengatur peran Owner, Admin Gudang, dan 6 izin operasional granular.',
                'sort_order'  => 3,
            ],
            [
                'slug'        => 'laporan',
                'name'        => 'Laporan & Analitik',
                'description' => 'Membaca Kartu Stok, stok menipis, rekap mutasi, dan ekspor CSV/PDF.',
                'sort_order'  => 4,
            ],
        ];

        $catMap = [];
        foreach ($categories as $cat) {
            $existing = $this->db->table('article_categories')->where('slug', $cat['slug'])->get()->getRowArray();
            if ($existing) {
                $catMap[$cat['slug']] = (int) $existing['id'];
                continue;
            }
            $this->db->table('article_categories')->insert([
                'uuid'        => Uuid::v4(),
                'name'        => $cat['name'],
                'slug'        => $cat['slug'],
                'description' => $cat['description'],
                'sort_order'  => $cat['sort_order'],
                'is_active'   => 1,
                'created_at'  => $now,
                'updated_at'  => $now,
            ]);
            $catMap[$cat['slug']] = (int) $this->db->insertID();
        }

        $articles = [
            [
                'category_slug' => 'memulai',
                'title'         => 'Panduan Cepat Memulai dengan Agenstok',
                'slug'          => 'panduan-cepat-memulai-agenstok',
                'excerpt'       => 'Ikuti 5 langkah praktis untuk menyiapkan gudang, katalog produk, tim admin, dan transaksi stok pertama Anda.',
                'is_featured'   => 1,
                'sort_order'    => 1,
                'content'       => <<<'MD'
Selamat datang di **Agenstok**. Panduan ini membantu Anda menyiapkan operasional gudang multi-cabang hanya dalam beberapa menit.

## 1. Buat Gudang Pertama
Masuk ke menu **Gudang** lalu klik **Tambah Gudang**. Sistem akan menyiapkan kode default seperti `GDG-01` yang tetap bisa Anda sesuaikan.

## 2. Susun Kategori & Satuan
Buka menu **Kategori** dan **Satuan** untuk mengelompokkan barang (misalnya *Pcs*, *Dus*, *Kg*, atau *Liter*). Satuan mendukung angka desimal maupun bulat.

## 3. Tambahkan Katalog Produk
Tambahkan SKU produk beserta **harga beli** dan **harga jual** agar perhitungan nilai persediaan dan laba/rugi di Kartu Stok berjalan otomatis.

> **Tips:** Gunakan kode SKU yang konsisten, misalnya `PRD-0001`, agar mudah dicari oleh admin lapangan dan AI Agent.

## 4. Atur Batas Minimum Stok
Masuk ke menu **Inventori**, pilih gudang, lalu tentukan nilai *minimum stock* untuk setiap produk. Produk yang menyentuh batas ini otomatis masuk ke peringatan **Stok Menipis**.

## 5. Catat Transaksi Pertama
Buka menu **Transaksi** dan gunakan tombol tambah untuk mencatat **Stok Masuk**, **Stok Keluar**, atau **Stok Opname**. Semua mutasi langsung tercatat ke ledger permanen.
MD,
            ],
            [
                'category_slug' => 'ledger-audit',
                'title'         => 'Mengapa Transaksi Stok di Agenstok Tidak Bisa Dihapus?',
                'slug'          => 'mengapa-transaksi-stok-tidak-bisa-dihapus',
                'excerpt'       => 'Mengenal prinsip append-only ledger, penguncian baris FOR UPDATE untuk mencegah stok minus, serta cara mengoreksi salah input lewat Reversal.',
                'is_featured'   => 1,
                'sort_order'    => 1,
                'content'       => <<<'MD'
Di Agenstok, setiap perubahan stok dicatat sebagai baris permanen (*append-only*) pada tabel transaksi dan item ledger. Setiap baris menyimpan nilai `qty_before`, `qty_change`, dan `qty_after`.

## Mengapa tidak ada tombol hapus?
Menghapus riwayat transaksi merusak jejak audit, membuat Kartu Stok tidak akurat, dan menyulitkan penelusuran selisih barang antar gudang.

## Perlindungan Anti Stok Negatif
Saat transaksi diposting, saldo gudang dikunci dengan mekanisme `SELECT ... FOR UPDATE`. Dua permintaan yang datang bersamaan tetap diproses satu per satu sehingga stok tidak pernah menjadi minus.

## Cara Mengoreksi Kesalahan Input
Jika Admin Gudang salah mencatat jumlah:
1. Owner membuka detail transaksi yang keliru.
2. Klik **Reversal** dan masukkan alasan koreksi.
3. Sistem membuat transaksi pembalik yang mengembalikan saldo sekaligus mempertahankan riwayat aslinya.

> **Catatan:** Untuk selisih fisik hasil perhitungan gudang, gunakan tipe transaksi **Adjustment (Stok Opname)**, bukan Reversal.
MD,
            ],
            [
                'category_slug' => 'hak-akses',
                'title'         => 'Membagi Tugas Admin Gudang dengan 6 Izin Granular',
                'slug'          => 'membagi-tugas-admin-gudang-dengan-6-izin-granular',
                'excerpt'       => 'Cara membatasi staf gudang agar hanya melihat lokasi tugasnya dan menjalankan aksi spesifik seperti stok masuk, keluar, atau opname.',
                'is_featured'   => 1,
                'sort_order'    => 1,
                'content'       => <<<'MD'
Pemilik usaha (**Owner**) memiliki akses penuh ke seluruh gudang dan fitur bisnisnya. Untuk tim lapangan, buat akun **Admin Gudang** dan tentukan gudang mana saja yang boleh diakses.

## Daftar 6 Izin Operasional

| Izin | Fungsi |
| :--- | :--- |
| `stock.view` | Melihat saldo stok di gudang yang ditugaskan |
| `stock.in` | Mencatat barang masuk (termasuk multi-item) |
| `stock.out` | Mencatat barang keluar |
| `stock.adjust` | Melakukan stok opname / penyesuaian saldo |
| `transaction.view` | Melihat riwayat transaksi gudang tugasnya |
| `report.view` | Membuka dan mengekspor laporan gudang tugasnya |

## Perubahan Izin Langsung Aktif
Setiap kali Owner mengubah izin atau mencabut akses gudang, Agenstok mengeceknya langsung ke database pada permintaan berikutnya. Staf tidak perlu logout terlebih dahulu.

> **Penting:** Admin Gudang tidak dapat melakukan Reversal transaksi maupun mengubah harga master produk. Wewenang tersebut khusus untuk Owner.
MD,
            ],
            [
                'category_slug' => 'laporan',
                'title'         => '4 Laporan Wajib & Membaca Kartu Stok dari Ledger',
                'slug'          => '4-laporan-wajib-dan-membaca-kartu-stok',
                'excerpt'       => 'Panduan memantau saldo awal, mutasi masuk-keluar, produk menipis, hingga mengunduh rekap CSV dan PDF yang aman.',
                'is_featured'   => 0,
                'sort_order'    => 1,
                'content'       => <<<'MD'
Agenstok menyediakan empat laporan inti yang dapat difilter berdasarkan gudang, produk, dan rentang tanggal dalam zona waktu **WIB (Asia/Jakarta)**.

## 1. Stok Saat Ini
Ringkasan saldo aktif per gudang atau matriks lintas gudang dalam satu tampilan cepat.

## 2. Kartu Stok
Riwayat kronologis saldo awal, mutasi masuk, mutasi keluar, dan saldo akhir per produk langsung dari ledger transaksi. Dilengkapi nilai persediaan serta estimasi **laba/rugi** dan ekspor **PDF A4 Landscape**.

## 3. Rekap Pergerakan
Total kuantitas masuk dan keluar per produk dalam periode tertentu untuk membantu analisis perputaran barang.

## 4. Produk Menipis / Habis
Daftar SKU yang sudah menyentuh atau di bawah batas minimum stok agar tim pengadaan bisa segera melakukan *restock*.

> **Info:** Seluruh file CSV sudah disanitasi terhadap *formula injection* sehingga aman dibuka di Microsoft Excel maupun Google Sheets.
MD,
            ],
        ];

        foreach ($articles as $art) {
            $exists = $this->db->table('articles')->where('slug', $art['slug'])->get()->getRowArray();
            if ($exists) {
                continue;
            }
            $this->db->table('articles')->insert([
                'uuid'         => Uuid::v4(),
                'category_id'  => $catMap[$art['category_slug']] ?? null,
                'author_id'    => null,
                'title'        => $art['title'],
                'slug'         => $art['slug'],
                'excerpt'      => $art['excerpt'],
                'content'      => $art['content'],
                'cover_image'  => null,
                'status'       => 'published',
                'is_featured'  => $art['is_featured'],
                'sort_order'   => $art['sort_order'],
                'view_count'   => 0,
                'published_at' => $now,
                'created_at'   => $now,
                'updated_at'   => $now,
            ]);
        }
    }
}
