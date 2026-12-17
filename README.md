# Agenstok

**Manajemen gudang & inventori multi-tenant dengan Asisten AI agentic yang bekerja bersama manusia.**

Agenstok membantu UMKM dan distributor mengelola stok di banyak gudang. Asisten AI (Google Gemini, *function calling*) tidak hanya menjawab pertanyaan: ia memecah perintah menjadi langkah kerja, memanggil *tool* untuk membaca data stok, lalu **menyiapkan draft perubahan data**. Draft itu baru disimpan setelah pengguna menekan **Konfirmasi** (*human-in-the-loop*).

---

## Key Features

- **Rapat pagi agen (proaktif).** Tanpa diperintah, agen memeriksa semua gudang setiap pagi (cron `php spark agen:rapat-pagi`) dan menaruh usulan di **Inbox Agen** di dashboard: produk yang perlu restock, transaksi keluar yang janggal (jauh di atas kebiasaan atau di luar jam kerja), dan stok yang tidak bergerak 30 hari. Usulan tersimpan permanen sampai diputuskan, tidak dibuat ganda, dan otomatis ditutup bila sudah tidak relevan.
- **Alur restock yang realistis: Usulan → Pesanan → Terima barang.** Menyetujui usulan restock hanya membuat **Pesanan Pembelian (PO)**; stok baru bertambah saat gudang menerima barang (bisa sebagian). Barang yang sudah dipesan tidak diusulkan lagi. Owner memutuskan pembelian, Admin Gudang mengonfirmasi barang yang datang.
- **Tingkat otonomi yang diatur Owner.** Halaman **Otonomi Agen** menentukan pembagian peran manusia dan AI: restock *selalu minta persetujuan*, *buat pesanan otomatis di bawah batas biaya* (mis. Rp 300.000), atau *nonaktif*; deteksi transaksi janggal dan stok tidak bergerak bisa dimatikan; aksi berisiko lewat chat (stok opname, ubah master data, arsip, reversal) bisa dilarang sama sekali. Larangan ini ditegakkan di server, bukan hanya di prompt. Agen tidak pernah menambah stok sendiri, bahkan dalam mode otomatis.
- **Aktivitas & dampak agen.** Halaman **Aktivitas Agen** mencatat semua yang dikerjakan agen (rapat, usulan, pesanan otomatis, draft chat) dan semua keputusan manusia, lengkap dengan filter. Angka dampak 30 hari terakhir: produk kritis yang sudah dipesan, persentase usulan disetujui, pesanan dari agen, dan perkiraan waktu yang dihemat (asumsi perhitungannya ditampilkan terbuka).
- **Pratinjau dampak sebelum menyetujui.** Setiap usulan restock menampilkan stok sebelum → sesudah, cukup untuk berapa hari, dan total biaya; ikut berubah saat jumlah atau pilihan produk diubah.
- **Rencana kerja bertahap (*task decomposition* yang terlihat).** Untuk permintaan besar, misalnya *"siapkan stok Gudang Cabang untuk 2 minggu ke depan"*, agen tidak langsung bertindak. Ia menyusun rencana 2–6 langkah (tool `propose_plan`), lalu pengguna mencoret langkah yang tidak perlu dan menekan **Jalankan rencana**. Langkah dijalankan satu per satu dengan hasil langkah sebelumnya sebagai konteks. Status tiap langkah tampil langsung (menunggu → dikerjakan → selesai), dan langkah yang mengubah data berhenti di gerbang persetujuan draft. Rencana tersimpan di database, bisa dihentikan, dicoba ulang bila gagal, dan tetap ada saat halaman dibuka ulang.
- **Kelola Supplier + agen menghubungi supplier lewat WhatsApp.** Menu **Supplier** menyimpan kontak, nomor WhatsApp, lama pengiriman, dan produk yang dipasok. Restock otomatis dipecah satu PO per supplier. Di halaman PO, agen menyusun pesan pesanan (barang, jumlah, gudang tujuan); Anda memeriksa lalu menekan **Kirim via WhatsApp**. WhatsApp toko ditautkan sekali lewat **scan QR** (perangkat tertaut, seperti WhatsApp Web) di tab Otonomi. Balasan supplier masuk ke halaman PO dan supplier, dirangkum agen (mis. "stok hanya 30 kg, harga naik, dikirim Jumat"), dan tercatat di Aktivitas Agen. Hanya pesan dari nomor supplier terdaftar yang disimpan; chat pribadi lain diabaikan. Lewat chat pun bisa: *"Tanyakan ke CV Kopi Nusantara apakah Robusta ready minggu ini"*. Bila WhatsApp belum tertaut, pesan dibuka lewat tautan wa.me.
- **Tombol "Tanya Agen" di setiap halaman.** Detail produk, transaksi, pesanan, laporan, kartu stok, stok gudang (produk menipis/habis), dan kartu usulan agen punya tombol yang langsung membuka chat dengan pertanyaan sesuai halaman, misalnya *"Kenapa agen mengusulkan ini?"* atau *"Hitung restock Gula Aren di Gudang Cabang"*.
- **Markas Agen AI 3D.** Kantor virtual (Three.js) tempat tim agen terlihat bekerja. Empat robot beranimasi (manajer, staf stok, staf audit, logistik) berjalan memutari perabot, duduk di meja, melambai, dan menari sesuai perintah chat dan langkah rencana yang sedang berjalan; klik robot untuk melihat tugasnya. Isi rak dan lampu status mengikuti kondisi stok asli tiap gudang, TV dinding menampilkan angka stok, forklift mengantar box saat transaksi disetujui, dan truk supplier datang saat pesanan dibuat. Siang/malam mengikuti jam WIB. Mode **Layar Penuh** menampilkan kantor dari ujung ke ujung dengan chat sebagai pop-up di kanan, ada **Tur** 9 langkah, dan kualitas grafis menyesuaikan perangkat secara otomatis.
- **Asisten AI agentic (Gemini *function calling*).** 25 *tool*: 11 *tool* baca (cek stok per gudang, stok menipis, kartu stok, pergerakan stok, transaksi terbaru, rekomendasi restock, dan lainnya), 13 *tool* `prepare_*` untuk menyiapkan draft perubahan data, dan 1 *tool* `propose_plan` untuk menyusun rencana bertahap. Agen menjalankan hingga 5 putaran pemanggilan *tool* secara berurutan untuk satu perintah.
- **Rekomendasi restock berbasis data.** Agen menghitung rata-rata barang keluar per hari, perkiraan sisa hari sebelum stok habis, dan jumlah yang perlu dibeli (dikurangi barang yang sudah dipesan) beserta estimasi biayanya.
- **Gerbang persetujuan (*human-in-the-loop*).** Setiap perubahan data dari AI muncul sebagai kartu draft yang harus disetujui. Draft chat memakai token sekali pakai yang kedaluwarsa dalam 5 menit, terikat ke pengguna dan tenant, dan izin pengguna dicek ulang saat aksi dieksekusi.
- **Jejak langkah agen.** Panel AI menampilkan setiap *tool* yang dipanggil agen beserta argumennya dan statusnya (berhasil, ditolak, atau draft yang menunggu persetujuan). Jejak ini juga tersimpan di riwayat percakapan.
- **Multi-tenant berbasis subdomain.** Setiap bisnis berjalan di subdomain terisolasi (`namabisnis.domain.com`).
- **Ledger stok *append-only*.** Saldo stok per gudang, transaksi masuk/keluar/penyesuaian, dan reversal tanpa menghapus riwayat.
- **Hak akses granular.** Peran Owner dan Admin Gudang, izin per fitur, dan akses per gudang. Hak akses yang sama berlaku untuk AI.
- **Laporan.** Stok, stok menipis, pergerakan stok, dan kartu stok (ekspor PDF).
- **PWA**, sehingga bisa dipasang di ponsel atau desktop.

## Tech Stack

| Komponen | Versi |
|---|---|
| PHP (Apache) | 8.3 |
| CodeIgniter | 4.7 |
| MySQL (InnoDB, `utf8mb4`) | 8.4 |
| Google Gemini API (*function calling*) | `gemini-3.5-flash-lite` (bisa diganti lewat `.env`) |
| Dompdf | 3.1 |
| PHPUnit | 10.5 |
| Docker & Docker Compose | lingkungan pengembangan |
| Frontend | HTML, CSS, JavaScript murni (tanpa *framework*) |

## System Prerequisites

- [Docker Desktop](https://www.docker.com/products/docker-desktop/) (sudah termasuk Docker Compose)
- Port **5000** (aplikasi) dan **3307** (MySQL) dalam keadaan kosong
- API key Gemini dari [Google AI Studio](https://aistudio.google.com/apikey) untuk fitur Asisten AI

PHP, Composer, dan MySQL tidak perlu dipasang di komputer karena semuanya berjalan di dalam container.

## Environment Variables

Salin `env` menjadi `.env`, lalu isi variabel berikut:

| Variabel | Wajib | Keterangan |
|---|---|---|
| `CI_ENVIRONMENT` | Ya | `development` untuk lokal, `production` untuk server |
| `database.default.hostname` | Ya | `db` (nama service MySQL di Docker) |
| `database.default.database` | Ya | `stoq` |
| `database.default.username` | Ya | `stoq` |
| `database.default.password` | Ya | Sama dengan `MYSQL_PASSWORD` di `compose.yaml` |
| `database.default.DBDriver` | Ya | `MySQLi` |
| `tenant.baseDomain` | Ya | Domain utama, mis. `localhost` |
| `tenant.appHost` | Ya | Host panel platform, mis. `app.localhost` |
| `SUPERADMIN_EMAIL` | Ya | Email akun Super Admin pertama |
| `SUPERADMIN_PASSWORD` | Ya | Password akun Super Admin pertama |
| `SUPERADMIN_NAME` | Tidak | Nama Super Admin (bawaan: `Super Admin`) |
| `GEMINI_API_KEY` | Untuk AI | API key Google Gemini |
| `GEMINI_MODEL` | Tidak | Nama model Gemini (bawaan: `gemini-3.5-flash-lite`) |
| `GEMINI_MAX_TOOL_ROUNDS` | Tidak | Batas putaran *tool calling* per perintah, 1–10 (bawaan: 5) |
| `GEMINI_TIMEOUT` | Tidak | Timeout panggilan API dalam detik, 5–60 (bawaan: 25) |
| `WA_GATEWAY_URL` | Untuk WhatsApp | Alamat layanan `wa-gateway` (di Docker sudah diisi `compose.yaml`: `http://wa-gateway:3001`) |
| `WA_GATEWAY_TOKEN` | Untuk WhatsApp | Token rahasia bersama aplikasi ↔ gateway. Di Docker diambil dari variabel lingkungan `WA_GATEWAY_TOKEN` (bawaan pengembangan: `agenstok-dev-wa-token`); **wajib diganti di produksi** |
| `WA_MOCK` | Tidak | `1` = gateway berjalan dalam mode tiruan (tanpa WhatsApp sungguhan) untuk pengujian |
| `GOOGLE_CLIENT_ID` | Tidak | Untuk login dengan Google |
| `GOOGLE_CLIENT_SECRET` | Tidak | Untuk login dengan Google |
| `GOOGLE_REDIRECT_URI` | Tidak | Untuk login dengan Google |

Contoh `.env` untuk lokal:

```ini
CI_ENVIRONMENT = development

database.default.hostname = db
database.default.database = stoq
database.default.username = stoq
database.default.password = stoq_dev_password
database.default.DBDriver = MySQLi

tenant.baseDomain = localhost
tenant.appHost = app.localhost

SUPERADMIN_EMAIL = admin@example.test
SUPERADMIN_PASSWORD = ganti_password_ini

GEMINI_API_KEY = isi_api_key_anda
```

Jangan pernah meng-*commit* file `.env`.

## Getting Started

Jalankan semua perintah dari folder proyek.

1. **Nyalakan container** (pertama kali butuh beberapa menit):
   ```bash
   docker compose up -d --build
   ```
2. **Pasang dependency PHP:**
   ```bash
   docker compose exec app composer install
   ```
3. **Buat tabel database:**
   ```bash
   docker compose exec app php spark migrate
   ```
4. **Buat akun Super Admin** (dari `SUPERADMIN_EMAIL` dan `SUPERADMIN_PASSWORD`):
   ```bash
   docker compose exec app php spark db:seed SuperAdminSeeder
   ```
5. **Isi data demo** (khusus pengembangan, jangan di produksi):
   ```bash
   docker compose exec app php spark db:seed DemoSeeder
   ```
   Data demo sudah berisi riwayat transaksi 30 hari, satu transaksi janggal, satu pesanan yang menunggu barang, dan hasil rapat agen. Untuk database yang sudah berisi data demo lama, jalankan `docker compose exec app php spark db:seed AgentDemoSeeder`.
6. **Buka di browser:**
   - Landing page: `http://localhost:5000/`
   - Panel Super Admin: `http://app.localhost:5000/login`
   - Tenant demo: `http://budi.localhost:5000/login`

**Rapat pagi agen** bisa dijalankan kapan saja dari tombol **Jalankan rapat agen** di dashboard, atau dari terminal:

```bash
docker compose exec app php spark agen:rapat-pagi
```

Subdomain `*.localhost` otomatis mengarah ke komputer sendiri di Chrome, Edge, dan Firefox, jadi tidak perlu mengubah file `hosts`.

**Menjalankan test:**

```bash
docker compose exec app php vendor/bin/phpunit --no-coverage
```

**Mematikan container** (data database tetap tersimpan):

```bash
docker compose down
```

## Usage Example

### A. Agen bekerja tanpa diperintah (Inbox Agen)

1. Login ke `http://budi.localhost:5000/login` sebagai Owner. Kotak **Usulan agen hari ini** di dashboard sudah berisi temuan rapat pagi, misalnya:
   - *Restock 1 produk di Gudang Pusat* — Kopi Arabika habis dalam 5,7 hari
   - *Stok keluar janggal: Kopi Arabika 15 kg* — 5,8× rata-rata harian, dicatat pukul 23.10 WIB
   - *Kopi Robusta tidak bergerak 30 hari* — modal tertahan Rp 1.500.000
2. Pada kartu restock, centang produk dan ubah jumlah bila perlu; pratinjau stok dan total biaya ikut berubah. Klik **Buat pesanan**. Stok **belum** berubah.
3. Buka menu **Pesanan**, pilih pesanan tadi, isi jumlah yang benar-benar datang, lalu klik **Terima barang & tambah stok**. Stok masuk tercatat dengan No. Referensi nomor pesanan.
4. Klik **Jalankan rapat agen** lagi: produk yang sudah dipesan tidak diusulkan ulang.
5. Buka **Inbox Agen → Otonomi**, pilih *Buat pesanan otomatis di bawah batas biaya* dengan batas Rp 3.500.000, simpan, lalu jalankan rapat agen. Usulan di bawah batas langsung menjadi pesanan berlabel **Otomatis oleh agen**, dan tercatat di **Inbox Agen → Aktivitas**.
6. Matikan *Membatalkan (reversal) transaksi* di halaman Otonomi, lalu minta Asisten AI membatalkan transaksi: agen menolak dan menjelaskan bahwa Owner menonaktifkannya.

### B. Memberi perintah lewat Asisten AI

1. Login ke `http://budi.localhost:5000/login` sebagai Owner.
2. Klik tombol **Asisten AI**, lalu ketik perintah, misalnya:

   > Kopi Arabika Gayo masuk 20 kg ke Gudang Pusat dari supplier CV Kopi Nusantara.

3. Agen bekerja dan menampilkan jejak langkahnya:

   ```
   Langkah agen: 3 aksi · 1 draft menunggu persetujuan
   1. ✓ Mencari produk                          search_products       search: Kopi Arabika
   2. ✓ Mengambil daftar gudang yang bisa diakses get_accessible_warehouses
   3. ⏸ Menyiapkan draft transaksi stok          prepare_stock_transaction  type: in · warehouse_id: 1 · items: 1 item
         Menunggu persetujuan Anda
   ```

4. Kartu draft muncul berisi ringkasan transaksi. Periksa isinya, lalu klik **Konfirmasi & Simpan** untuk menyimpan, atau **Batal** untuk membatalkan. Tidak ada data yang berubah sebelum Anda mengonfirmasi.

### C. Rencana kerja bertahap

1. Buka menu **Agen AI**, lalu ketik di panel **Chat Tim Agen**:

   > Siapkan stok Gudang Cabang untuk 2 minggu ke depan: cek stoknya, bandingkan dengan Gudang Pusat, lalu siapkan pesanan untuk yang kurang.

2. Agen membalas dengan **kartu rencana** berisi 3–6 langkah. Hapus centang langkah yang tidak perlu, lalu klik **Jalankan rencana**.
3. Langkah dikerjakan satu per satu. Hasil tiap langkah dan jejak *tool*-nya muncul di kartu, sementara staf di kantor 3D berjalan ke rak gudang yang sedang diperiksa.
4. Pada langkah yang menyiapkan pesanan, rencana berhenti dan menampilkan draft. Setujui draft untuk membuat PO, dan rencana lanjut sampai selesai.

### D. Agen menghubungi supplier lewat WhatsApp

1. Buka **Agen AI → Otonomi → WhatsApp Agen**, tekan **Hubungkan WhatsApp**, lalu pindai QR dari HP: *WhatsApp → Perangkat tertaut → Tautkan perangkat*. Gunakan nomor khusus toko.
2. Buka **Supplier**: data demo sudah berisi tiga supplier fiktif beserta produk yang dipasok.
3. Buka **Pesanan**, pilih pesanan yang masih terbuka. Di bagian **Supplier & WhatsApp**, agen sudah memilih supplier dan menyusun pesan. Periksa, lalu tekan **Kirim via WhatsApp**.
4. Saat supplier membalas, balasan muncul di percakapan pesanan beserta **ringkasan agen**, dan menu Supplier diberi lencana.
5. Atau lewat chat: *"Tanyakan ke CV Kopi Nusantara apakah Kopi Robusta ready 20 kg minggu ini"* → agen mencari supplier, menyiapkan draft, dan baru mengirim setelah Anda menekan **Kirim via WhatsApp**.

> WhatsApp ditautkan sebagai perangkat tertaut memakai pustaka [Baileys](https://github.com/WhiskeySockets/Baileys) (bukan API resmi Meta). Pakai nomor khusus toko dan hindari pesan massal agar nomor tidak dibatasi WhatsApp.

Contoh perintah lain:

- "Produk apa saja yang stoknya menipis di semua gudang?"
- "Tampilkan kartu stok Gula Aren Organik bulan ini."
- "Ubah minimum stok Box Kemasan 250gr di Gudang Cabang Selatan jadi 100."
- "Batalkan transaksi terakhir karena salah input." (khusus Owner)

## Demo Credentials

Tersedia setelah menjalankan `DemoSeeder`. Semua data demo bersifat **fiktif**.

| Peran | URL | Email | Password |
|---|---|---|---|
| Owner (Toko Budi Jaya) | `http://budi.localhost:5000/login` | `owner@budi.test` | `DemoPass123!` |
| Admin Gudang Cabang | `http://budi.localhost:5000/login` | `admin@budi.test` | `DemoPass123!` |
| Owner (CV Sarah Distribusi) | `http://sarah.localhost:5000/login` | `owner@sarah.test` | `DemoPass123!` |
| Super Admin | `http://app.localhost:5000/login` | dari `SUPERADMIN_EMAIL` | dari `SUPERADMIN_PASSWORD` |

Login sebagai Admin Gudang untuk melihat bahwa AI mengikuti hak akses: *tool* yang tidak diizinkan akan ditolak dan tercatat di jejak agen. Admin Gudang Cabang juga bisa menerima pesanan **PO** yang menunggu barang di Gudang Cabang Selatan (menu **Pesanan**).

## License & Acknowledgments

Proyek ini dirilis dengan lisensi **MIT**. Lihat [LICENSE](LICENSE).

Terima kasih kepada proyek dan layanan berikut:

- [CodeIgniter 4](https://codeigniter.com/) — framework PHP (MIT)
- [Dompdf](https://github.com/dompdf/dompdf) — pembuat PDF laporan (LGPL-2.1)
- [Google Gemini API](https://ai.google.dev/) — model AI dan *function calling*
- [PHPUnit](https://phpunit.de/) (BSD-3-Clause), [Faker](https://fakerphp.org/) (MIT), [vfsStream](https://github.com/bovigo/vfsStream) (BSD-3-Clause) — pengujian
- [MySQL](https://www.mysql.com/) dan [Docker](https://www.docker.com/) — basis data dan lingkungan pengembangan
- [Baileys](https://github.com/WhiskeySockets/Baileys) (MIT) dan [node-qrcode](https://github.com/soldair/node-qrcode) (MIT) — gateway WhatsApp perangkat tertaut (`wa-gateway/`)
- [three.js](https://threejs.org/) beserta addon resminya (GLTFLoader, SkeletonUtils, BufferGeometryUtils, RoomEnvironment, OrbitControls) — grafis 3D (MIT)
- Model robot **RobotExpressive** karya [Tomás Laulhé (Quaternius)](https://quaternius.com/), dimodifikasi oleh [Don McCurdy](https://donmccurdy.com/) — CC0 1.0, disalin dari repositori three.js (`public/assets/models/robot/`)

---

## Checklist Deploy Produksi

- [ ] **Wildcard DNS**: arahkan `domainanda.com`, `app.domainanda.com`, dan `*.domainanda.com` ke server aplikasi.
- [ ] **Wildcard SSL/TLS**: pasang sertifikat `*.domainanda.com` + `domainanda.com`, dan paksa HTTPS.
- [ ] **Document root** mengarah ke folder `public/`. Pastikan `/.env`, `/app/`, `/writable/`, dan `/vendor/` mengembalikan `403` atau `404`.
- [ ] **`.env` produksi**: `CI_ENVIRONMENT = production`, `tenant.baseDomain`, `tenant.appHost`, `GEMINI_API_KEY`, dan kredensial `SUPERADMIN_*` yang kuat.
- [ ] **Cookie & HTTPS**: `App::$forceGlobalSecureRequests` dan `Cookie::$secure` otomatis aktif saat `production`; `Cookie::$domain` tetap kosong (*host-only* per subdomain).
- [ ] **Migrasi & seeder**: jalankan `php spark migrate` dan `php spark db:seed SuperAdminSeeder`. **Jangan** jalankan `DemoSeeder` di produksi.
- [ ] **WhatsApp agen**: jalankan layanan `wa-gateway` (Node 20+, ikut di `compose.yaml`) dengan volume persisten untuk sesi, set `WA_GATEWAY_TOKEN` yang panjang dan acak (sama di app dan gateway), dan pastikan gateway bisa memanggil `POST /webhooks/wa` pada aplikasi. Port 3001 cukup internal, jangan dibuka ke publik.
- [ ] **Cron rapat pagi agen**: jadwalkan setiap pukul 06.00 WIB, contoh `0 6 * * * cd /path/ke/agenstok && php spark agen:rapat-pagi >> writable/logs/agen.log 2>&1` (di Hostinger: hPanel → Advanced → Cron Jobs).
- [ ] **Backup database harian**: `mysqldump --single-transaction --routines --triggers`, dikompresi dan disimpan di luar server aplikasi dengan rotasi (mis. 7 harian, 4 mingguan).
