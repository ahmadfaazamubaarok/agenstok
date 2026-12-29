<div align="center">

<img src="public/assets/icons/icon-192.png" alt="Logo Agenstok" width="88">

# Agenstok

**Tim agen AI yang membantu pemilik UMKM mengelola stok, pesanan, dan supplier. Agen yang mengerjakan, pemilik yang memutuskan.**

![PHP 8.3](https://img.shields.io/badge/PHP-8.3-777BB4?logo=php&logoColor=white)
![CodeIgniter 4.7](https://img.shields.io/badge/CodeIgniter-4.7-EF4223?logo=codeigniter&logoColor=white)
![MySQL 8.4](https://img.shields.io/badge/MySQL-8.4-4479A1?logo=mysql&logoColor=white)
![Gemini](https://img.shields.io/badge/Gemini-function%20calling-8E75B2?logo=googlegemini&logoColor=white)
![Three.js r170](https://img.shields.io/badge/Three.js-r170-000000?logo=threedotjs&logoColor=white)
![Docker Compose](https://img.shields.io/badge/Docker-Compose-2496ED?logo=docker&logoColor=white)
[![Lisensi MIT](https://img.shields.io/badge/Lisensi-MIT-C5F04A)](LICENSE)

[Buka aplikasi](https://agenstok.my.id) · [Dokumentasi pengguna](https://agenstok.my.id/docs) · [Akun demo](#akun-demo) · [Cara menjalankan](#cara-menjalankan)

</div>

![Kantor agen 3D dan panel chat Agenstok](docs/screenshots/kantor-agen.webp)

Agenstok adalah aplikasi web pengelola gudang *multi-tenant* untuk pemilik UMKM. Agen AI di dalamnya memantau stok, menghitung kebutuhan, menyusun pesanan, dan menyiapkan pesan ke supplier. Setiap aksi yang mengubah data berhenti dulu sebagai *draft* sampai disetujui manusia (*human-in-the-loop*).

Karya tim **Mukbang Kwetiau** untuk Tech League 2026 GDGoC IPB, cabang Software Development, dengan tema "Agentic Era: Human-AI Collaboration in the Digital Economy".

## Daftar isi

1. [Fitur utama](#fitur-utama)
2. [Tech stack](#tech-stack)
3. [Prasyarat sistem](#prasyarat-sistem)
4. [Environment variables](#environment-variables)
5. [Cara menjalankan](#cara-menjalankan)
6. [Contoh penggunaan](#contoh-penggunaan)
7. [Akun demo](#akun-demo)
8. [Arsitektur dan pengujian](#arsitektur-dan-pengujian)
9. [Tim dan deklarasi](#tim-dan-deklarasi)
10. [Lisensi dan ucapan terima kasih](#lisensi-dan-ucapan-terima-kasih)

## Fitur utama

- **Chat agen dengan *tool calling*.** Perintah ditulis dengan bahasa sehari-hari. Gemini memilih dari 30 *tool*, dan jejak *tool* yang dipakai ditampilkan ke pengguna.
- **Rencana kerja bertahap.** Tugas besar dipecah menjadi 2–6 langkah. Pemilik bisa mencoret langkah sebelum agen bekerja.
- **Rapat pagi dan Inbox Persetujuan.** Agen memeriksa semua gudang, lalu mengusulkan *restock* dan menandai transaksi janggal serta stok yang tidak bergerak.
- **Tingkat otonomi.** Pemilik menentukan apakah usulan *restock* selalu menunggu persetujuan, berjalan otomatis di bawah batas biaya, atau dimatikan.
- **Agen di WhatsApp.** Pemilik bisa bertanya lewat teks atau *voice note*, mengirim foto nota untuk dijadikan *draft* transaksi, dan meminta laporan PDF.
- **Pesan ke supplier.** Agen menulis pesan dari pesanan pembelian, pemilik menyetujui, lalu balasan supplier diringkas.
- **Kantor agen 3D.** Pekerjaan agen terlihat sebagai staf yang bekerja di kantor, lengkap dengan rak gudang yang memerah saat stok habis.
- **Inventori multi-gudang.** Stok masuk, keluar, dan opname, kartu stok, pesanan pembelian dengan penerimaan sebagian, laporan, serta hak akses per gudang.

## Tech stack

| Lapisan | Teknologi |
|---|---|
| *Backend* | PHP 8.3, CodeIgniter 4.7.6 |
| *Database* | MySQL 8.4 |
| Agen AI | Gemini API dengan *function calling* (`gemini-3.5-flash-lite`), serta Gemini TTS untuk balasan suara |
| WhatsApp | Node.js 22, Baileys 7.2.3 (folder `wa-gateway/`) |
| *Frontend* | HTML, CSS, JavaScript tanpa *framework*, Three.js r170 |
| Laporan | Dompdf 3.1 |
| Pengujian | PHPUnit 10.5 |
| Infrastruktur | Docker Compose |

## Prasyarat sistem

- Git
- Docker Desktop, atau Docker Engine dengan Docker Compose v2
- Port `5000` dan `3307` tidak sedang dipakai
- API key Gemini dari [Google AI Studio](https://aistudio.google.com/apikey) untuk fitur agen
- Nomor WhatsApp, hanya bila ingin mencoba agen di WhatsApp

PHP, Composer, MySQL, dan Node.js tidak perlu dipasang karena sudah ada di dalam *container*.

## Environment variables

Salin `env` menjadi `.env`, lalu isi nilainya. Jangan pernah *commit* file `.env`.

| Variabel | Wajib | Keterangan |
|---|---|---|
| `CI_ENVIRONMENT` | Ya | `development` di lokal, `production` di server |
| `MYSQL_PASSWORD` | Ya | Password *database* untuk *container*, harus sama dengan `database.default.password` |
| `MYSQL_ROOT_PASSWORD` | Ya | Password *root* MySQL |
| `WA_GATEWAY_TOKEN` | Ya | Token acak panjang yang dipakai bersama oleh aplikasi dan gateway WhatsApp |
| `database.default.*` | Ya | Koneksi *database*, sudah terisi untuk Docker lokal |
| `tenant.baseDomain`, `tenant.appHost` | Ya | Domain dasar toko dan *host* halaman login, sudah terisi untuk lokal |
| `SUPERADMIN_EMAIL`, `SUPERADMIN_PASSWORD`, `SUPERADMIN_NAME` | Ya | Akun admin platform pertama |
| `GEMINI_API_KEY` | Untuk agen | API key tingkat platform. Pemilik toko juga bisa memasang key sendiri di menu Agen AI → Setting |
| `encryption.key` | Untuk key sendiri | Mengenkripsi API key milik toko. Dibuat dengan `php spark key:generate` |
| `GEMINI_MODEL`, `GEMINI_TIMEOUT`, `GEMINI_MAX_TOOL_ROUNDS` | Tidak | Bawaan: `gemini-3.5-flash-lite`, 25 detik, 5 putaran |
| `GEMINI_TTS_MODEL`, `GEMINI_TTS_VOICE` | Tidak | Model dan suara untuk balasan *voice note* |
| `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, `GOOGLE_REDIRECT_URI` | Tidak | Login dengan Google |
| `database.tests.password` | Untuk *test* | Sama dengan `MYSQL_PASSWORD` |

## Cara menjalankan

1. Ambil kode dan siapkan `.env`:

   ```bash
   git clone https://github.com/ahmadfaazamubaarok/agenstok.git
   cd agenstok
   cp env .env
   ```

2. Tambahkan baris berikut di akhir `.env`, lalu ganti nilainya:

   ```ini
   MYSQL_PASSWORD = stoq_dev_password
   MYSQL_ROOT_PASSWORD = ganti_password_root
   WA_GATEWAY_TOKEN = ganti_dengan_token_acak_panjang
   database.tests.password = stoq_dev_password
   GEMINI_API_KEY = isi_api_key_gemini
   ```

3. Nyalakan layanan dan pasang dependensi:

   ```bash
   docker compose up -d --build
   docker compose exec app composer install
   docker compose exec app php spark key:generate
   ```

4. Siapkan *database* dan data contoh:

   ```bash
   docker compose exec app php spark migrate
   docker compose exec app php spark db:seed DemoSeeder
   ```

   `DemoSeeder` membuat akun admin platform dan dua toko fiktif, dan hanya berjalan di luar mode `production`. Untuk server produksi, gunakan `SuperAdminSeeder`.

5. Buka `http://localhost:5000` untuk halaman depan, atau `http://app.localhost:5000/login` untuk masuk dengan [akun demo](#akun-demo).

Bila di Linux muncul galat izin tulis, jalankan `docker compose exec app chown -R www-data:www-data writable`.

**Rapat pagi otomatis.** Jadwalkan perintah berikut lewat *cron*, misalnya setiap pukul 06.00 WIB:

```bash
php spark agen:rapat-pagi
```

**WhatsApp.** Masuk sebagai pemilik toko, buka Agen AI → Setting, lalu hubungkan nomor dengan memindai kode QR. Untuk mencoba tanpa WhatsApp sungguhan, isi `WA_MOCK = 1` di `.env`.

## Contoh penggunaan

Skenario berikut sama dengan alur utama di video demonstrasi.

1. Masuk sebagai pemilik toko dan buka menu **Agen AI**.
2. Tulis perintah di panel chat:

   > Buat rencana 3 langkah untuk susu segar di Gudang Utama: hitung restock 2 minggu, buat pesanannya, lalu siapkan pesan ke supplier.

3. **Persetujuan 1, rencana kerja.** Periksa langkahnya, coret yang tidak perlu, lalu klik **Jalankan rencana**.

   ![Kartu rencana kerja yang menunggu persetujuan](docs/screenshots/persetujuan-rencana.webp)

4. **Persetujuan 2, pesanan pembelian.** Agen menghitung kebutuhan dari rata-rata barang keluar. Jumlahnya masih bisa diubah sebelum klik **Buat pesanan**.

   ![Draft pesanan dengan jumlah yang bisa diubah](docs/screenshots/persetujuan-pesanan.webp)

5. **Persetujuan 3, pesan ke supplier.** Periksa isi pesan, lalu klik **Kirim via WhatsApp**.

   ![Draft pesan WhatsApp ke supplier](docs/screenshots/pesan-supplier.webp)

6. Pesanan baru tercatat di menu **Pesanan**. Stok baru bertambah setelah barang diterima di gudang.

   ![Daftar pesanan pembelian](docs/screenshots/pesanan-pembelian.webp)

Perintah lain yang bisa dicoba:

| Perintah | Yang dilakukan agen |
|---|---|
| "Barang apa saja yang hampir habis?" | Membaca stok semua gudang yang boleh diakses |
| "Catat barang masuk 20 kg gula ke gudang pusat" | Menyiapkan *draft* transaksi untuk disetujui |
| "Tampilkan kartu stok kopi arabika bulan ini" | Membaca riwayat pergerakan barang |
| Klik **Rapat Agen** | Memeriksa semua gudang dan mengisi Inbox Persetujuan |

Di WhatsApp, *draft* disetujui dengan membalas `YA` diikuti kode empat angka, atau dibatalkan dengan `BATAL` diikuti kodenya.

## Akun demo

Semua data pada akun demo bersifat fiktif.

**Aplikasi live**

| Alamat | Email | Password |
|---|---|---|
| [susu.agenstok.my.id/login](https://susu.agenstok.my.id/login) | _diisi tim sebelum pengumpulan_ | _diisi tim sebelum pengumpulan_ |

**Lokal**, setelah menjalankan `DemoSeeder`:

| Peran | Toko | Email | Password |
|---|---|---|---|
| Pemilik | Toko Budi Jaya | `owner@budi.test` | `DemoPass123!` |
| Admin gudang | Toko Budi Jaya | `admin@budi.test` | `DemoPass123!` |
| Pemilik | CV Sarah Distribusi | `owner@sarah.test` | `DemoPass123!` |
| Admin platform | Semua toko | Sesuai `SUPERADMIN_EMAIL` | Sesuai `SUPERADMIN_PASSWORD` |

## Arsitektur dan pengujian

```mermaid
flowchart LR
    U[Pemilik dan admin gudang] -->|Web| A
    U -->|WhatsApp| W[wa-gateway<br>Node.js]
    S[Supplier] <-->|WhatsApp| W
    W <-->|REST dan webhook bertoken| A
    subgraph A[Aplikasi CodeIgniter 4]
        F[Filter tenant dan hak akses] --> G[Agen dan 30 tool]
        G -->|membuat draft| H{Persetujuan manusia}
        H -->|disetujui| I[Layanan stok, PO, dan pesan]
    end
    G <-->|function calling| M[Gemini API]
    G -->|hanya membaca| D[(MySQL)]
    I -->|menulis| D
    C[Cron rapat pagi] --> G
```

- Model tidak pernah menulis langsung ke *database*. *Tool* `prepare_*` hanya membuat *draft* sekali pakai yang berlaku lima menit, dan hak akses diperiksa lagi saat *draft* dijalankan.
- Data setiap toko dipisahkan lewat `tenant_id` yang ditentukan dari *subdomain*.

| Folder | Isi |
|---|---|
| `app/Controllers` | Halaman web, API, dan *webhook* |
| `app/Libraries` | Logika stok, PO, agen, rencana, supplier, dan WhatsApp |
| `app/Models` | Model dengan pemisahan data per toko |
| `app/Database` | Migrasi dan data contoh |
| `public/assets/js/office` | Kantor agen 3D |
| `wa-gateway` | Layanan WhatsApp |
| `tests` | *Test* otomatis |

Menjalankan *test*:

```bash
docker compose exec app vendor/bin/phpunit
```

*Test* mencakup mesin stok, perhitungan *restock*, persetujuan *draft*, rencana agen, pemisahan data antar-toko, login, dan pesan WhatsApp.

## Tim dan deklarasi

| Anggota | Peran | Kontribusi utama |
|---|---|---|
| Farrel Hafizh Setyawan (ketua), Universitas Siber Muhammadiyah | *Backend* dan agen AI | Agen proaktif, Inbox, PO, tingkat otonomi, rencana bertahap, supplier, pengembangan kantor 3D, keamanan |
| Ahmad Faaza Mubaarok, Universitas Siber Muhammadiyah | *Full-stack* dan integrasi AI | Fondasi inventori, integrasi awal Gemini, versi pertama kantor 3D, artikel, agen WhatsApp dan *voice note*, halaman depan |
| Arkan Isa Alvaro, SMK Assalafiyyah Sleman | Antarmuka dan keandalan sistem | Komponen antarmuka, pencegahan aksi ganda, API key per toko, foto nota, laporan PDF di WhatsApp |

**Karya sebelumnya.** Agenstok dikembangkan dari aplikasi inventori buatan tim sendiri, Stokpedia. Sistem *multi-tenant*, data master, transaksi stok, dan laporan berasal dari sana. Seluruh fitur agen AI dibangun selama periode lomba, mulai 10 Desember 2026, dan riwayatnya bisa dilihat pada *commit*.

**Penggunaan AI.** Tim memakai Claude (Anthropic) sebagai alat bantu penulisan kode, peninjauan, *debugging*, dan dokumentasi. Keputusan desain dan tanggung jawab atas kode berada pada tim. Rinciannya dicantumkan pada Surat Pernyataan Orisinalitas. Di dalam aplikasi, agen memakai Gemini API dari Google.

## Lisensi dan ucapan terima kasih

Kode proyek ini dirilis dengan [lisensi MIT](LICENSE). Terima kasih kepada pembuat komponen berikut:

| Komponen | Lisensi |
|---|---|
| [CodeIgniter 4](https://github.com/codeigniter4/CodeIgniter4) | MIT |
| [Three.js](https://github.com/mrdoob/three.js) | MIT |
| [Baileys](https://github.com/WhiskeySockets/Baileys), [pino](https://github.com/pinojs/pino), [qrcode](https://github.com/soldair/node-qrcode) | MIT |
| [Dompdf](https://github.com/dompdf/dompdf) | LGPL-2.1 |
| [PHPUnit](https://github.com/sebastianbergmann/phpunit) | BSD-3-Clause |
| [Faker](https://github.com/FakerPHP/Faker) | MIT |
| [Kenney Mini Characters](https://kenney.nl) untuk karakter 3D | CC0 1.0 |
| [Google Fonts](https://fonts.google.com): Inter, Montserrat, Rubik, Space Grotesk | SIL Open Font License 1.1 |

Terima kasih juga kepada GDGoC IPB sebagai penyelenggara Tech League 2026.
