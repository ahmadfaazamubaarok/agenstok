# Agenstok

Agenstok adalah aplikasi SaaS manajemen gudang dan inventaris multi-tenant untuk pemilik usaha, dilengkapi agen AI yang proaktif. Agen memantau stok, menyusun usulan restock dan deteksi anomali lewat "rapat pagi", serta membantu lewat chat asisten berbasis Gemini function calling. Semua aksi yang mengubah data tetap melewati persetujuan manusia (human-in-the-loop): agen menyiapkan draft, pengguna yang memutuskan.

Aplikasi berjalan di [agenstok.my.id](https://agenstok.my.id) dan dikembangkan untuk GDGoC IPB Tech League, cabang Software Development, tema "Agentic Era: Human-AI Collaboration in the Digital Economy".

> TODO tim: tambahkan screenshot dashboard dan tautan video demo di sini.

## Fitur utama

- **Multi-tenant**: setiap usaha punya data, pengguna, peran, dan batas paket sendiri; isolasi tenant diterapkan di lapisan model dan query.
- **Master data**: produk, kategori, satuan, gudang, supplier, dan pengguna dengan peran serta izin per gudang.
- **Transaksi stok**: stok masuk, keluar, dan penyesuaian (stock opname) dengan riwayat kartu stok dan laporan.
- **Pesanan pembelian (PO)**: dibuat manual atau dari usulan agen, dipecah per supplier, penerimaan barang sebagian, dan status terlacak.
- **Supplier & WhatsApp**: draft pesan PO ke supplier lewat gateway WhatsApp perangkat tertaut (dengan cadangan tautan wa.me), balasan supplier tersimpan dan diringkas agen.
- **Agen proaktif**: rapat pagi menghasilkan usulan restock, peringatan anomali stok keluar, dan stok mati; usulan bisa disetujui, ditolak, atau — di bawah batas otonomi yang diatur pemilik — dijalankan otomatis.
- **Chat asisten AI**: Gemini function calling untuk bertanya dan menyiapkan draft aksi (transaksi, produk, gudang, PO, pesan supplier) yang wajib dikonfirmasi pengguna sebelum dieksekusi.
- **Rencana multi-langkah**: agen menyusun rencana, pengguna menyetujui langkahnya, lalu agen menjalankannya satu per satu dengan jejak yang bisa dipantau.
- **Admin platform**: pengelolaan tenant, paket, artikel/docs, dan impersonate untuk dukungan.

## Teknologi

- PHP 8.2+ dan CodeIgniter 4
- MySQL 8.4
- Gemini API (function calling) untuk agen
- Gateway WhatsApp terpisah (Node.js, folder `wa-gateway/`)
- Docker Compose untuk menjalankan semuanya

## Menjalankan secara lokal

Prasyarat: Docker dan Docker Compose.

1. Salin template environment lalu isi nilainya:

   ```bash
   cp env .env
   ```

   Variabel yang perlu diisi di `.env` (nama saja; jangan pernah commit file `.env`):

   | Variabel | Keterangan |
   |---|---|
   | `CI_ENVIRONMENT` | `development` untuk lokal, `production` di server |
   | `database.default.hostname` | `db` bila memakai Docker Compose bawaan |
   | `database.default.database` / `database.default.username` / `database.default.password` | Kredensial database aplikasi |
   | `MYSQL_PASSWORD` / `MYSQL_ROOT_PASSWORD` | Password MySQL untuk container; `MYSQL_PASSWORD` harus sama dengan `database.default.password` |
   | `WA_GATEWAY_TOKEN` | Token acak panjang, dipakai bersama aplikasi dan wa-gateway |
   | `encryption.key` | Kunci enkripsi API key per bisnis. Jalankan `php spark key:generate` sekali jika kosong dan simpan cadangannya. Owner mengaktifkan Gemini di Agen AI → Otonomi. |
   | `SUPERADMIN_EMAIL` / `SUPERADMIN_PASSWORD` / `SUPERADMIN_NAME` | Akun admin platform awal |
   | `GOOGLE_CLIENT_ID` / `GOOGLE_CLIENT_SECRET` / `GOOGLE_REDIRECT_URI` | Login Google (opsional) |
   | `tenant.baseDomain` / `tenant.appHost` | Domain dasar tenant dan host aplikasi |
   | `database.tests.password` | Sama dengan `MYSQL_PASSWORD`, hanya untuk menjalankan test |

2. Jalankan semua layanan:

   ```bash
   docker compose up -d --build
   ```

3. Jalankan migrasi dan seeder admin awal di dalam container aplikasi:

   ```bash
   docker compose exec app php spark migrate
   docker compose exec app php spark db:seed SuperAdminSeeder
   ```

4. Buka aplikasi di `http://localhost:5000`.

> TODO tim: isi akun demo untuk juri (email/password demo) di dokumen submission, bukan di README publik ini.

## Menjalankan test

Test suite PHPUnit berjalan di dalam container aplikasi, karena hostname database test (`db`) hanya dikenal di jaringan Docker:

```bash
docker compose exec app vendor/bin/phpunit
```

## Struktur proyek

- `app/Controllers` — endpoint web dan API
- `app/Libraries` — logika bisnis: stok, PO, agen (briefing, proposal, rencana, tool registry), supplier/WhatsApp
- `app/Models` — model dengan isolasi tenant
- `app/Views` — tampilan
- `app/Database/Migrations` dan `app/Database/Seeds` — skema dan data awal
- `wa-gateway/` — layanan gateway WhatsApp
- `tests/` — test PHPUnit

## Tim

Tim **Mukbang Kwetiau**:

- Farrel Hafizh Setyawan — ketua tim (Universitas Siber Muhammadiyah)
- Ahmad Faaza Mubaarok (Universitas Siber Muhammadiyah)
- Arkan Isa Alvaro (SMK Assalafiyyah Sleman)

> TODO tim: lengkapi pembagian peran dan kontribusi masing-masing anggota.

## Deklarasi penggunaan AI

Proyek ini dikembangkan dengan bantuan alat AI (termasuk untuk penulisan dan peninjauan kode serta dokumentasi) di bawah arahan dan peninjauan anggota tim. Seluruh keputusan desain, pengujian, dan tanggung jawab atas kode yang diserahkan berada pada tim. Rincian alat yang digunakan dicantumkan pada surat orisinalitas submission.

> TODO tim: sesuaikan daftar alat AI dengan yang benar-benar dipakai sebelum submission.
