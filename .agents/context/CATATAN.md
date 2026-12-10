# CATATAN KERJA — Ringkasan Terstruktur

> Sumber mentah: `catatan.txt` di root repo (log transkrip sesi kerja dengan agen, ~2.000 baris, tidak diedit).
> File ini adalah versi terkurasi: keputusan, playbook, dan jebakan yang perlu diingat antar sesi.
> Terakhir disusun: 2026-12-04.

---

## 1. Playbook Deploy Produksi (Hostinger Shared Hosting + `bakekok.web.id`)

**Topologi yang dipakai:**

```
~/domains/bakekok.web.id/
├── public_html/          <- document root semua domain & subdomain
│   ├── index.php         <- dari public/index.php, path diubah ke ../stoq/app/Config/Paths.php
│   ├── .htaccess         <- dari public/.htaccess bawaan CI4
│   ├── assets/{css,js,icons}
│   ├── manifest.webmanifest, sw.js, offline.html, favicon.ico
└── stoq/                 <- di luar public_html (tidak bisa diakses web)
    ├── .env, spark, composer.json
    ├── app/, vendor/, writable/
```

**Langkah:**
1. Upload `public/*` → `public_html/`, sisanya → `stoq/`.
2. Edit `public_html/index.php`: `require FCPATH . '../stoq/app/Config/Paths.php';` (baris ~51).
3. hPanel → Subdomains: buat `app` dan tiap subdomain tenant, **Custom Folder = `public_html`** (bukan `public_html/app`, bukan `public_html/public`).
4. SSH masuk `stoq/` → `php spark migrate` (+ `php spark db:seed SuperAdminSeeder` pada instalasi baru).
5. Verifikasi: `https://bakekok.web.id/.env` harus 403/404.

**Jebakan yang sudah pernah kejadian:**
- Document root salah → `403 Forbidden` di domain utama (index.php tidak ketemu).
- Subdomain `app` otomatis diarahkan ke `public_html/app/` (folder CI4 yang diblokir `.htaccess`) → 403. Solusi: set Custom Folder ke `public_html`.
- `.htaccess` root yang memblokir `app/` ikut memblokir subdomain → hapus, pakai struktur `public_html/` + `stoq/`.
- `Could not open input file: spark` → sedang berada di folder yang salah, cari dengan `find . -maxdepth 3 -name spark`.
- `bisa.bakekok.web.id` sempat hanya punya record AAAA → jaringan IPv4 tidak bisa akses; tambahkan A record/CNAME di DNS Zone Editor.
- PHP di SSH bisa versi lama → cek `php -v`, kalau perlu `/usr/bin/php83 spark migrate`.
- Perubahan file di produksi harus di-upload manual (atau via SSH), tidak ada auto-deploy.

**Batasan Shared Hosting (alasan subdomain tidak otomatis):** tidak ada wildcard vhost/SSL yang bisa didaftarkan aplikasi; DNS + web server + sertifikat dipegang Hostinger. Otomatis penuh hanya di VPS + Cloudflare wildcard.

**Google OAuth (produksi):** satu callback terpusat `https://app.bakekok.web.id/auth/google/callback` untuk semua role/tenant. Authorized origins: `https://app.bakekok.web.id`, `https://bakekok.web.id`. Jika Consent Screen masih *Testing*, tambahkan Test users atau Publish App.

**Akses dari HP saat development:** `adb reverse tcp:5000 tcp:5000` (Android, USB debugging) lalu buka `*.localhost:5000`; alternatif LAN `tenant.baseDomain = '<ip>.nip.io'`.

---

## 2. Keputusan Desain & UI

- **Kartu folder** `.stoq-inv-folder` jadi pola visual utama (dashboard, gudang, produk, kategori, satuan, tenant, inventori). Varian warna: `--slate` gudang, `--violet` produk, `--pink` kategori, `--sky` satuan, `--amber` perlu perhatian; `.is-archived` untuk arsip.
- **Navigasi mobile**: bottom-nav hanya mobile (<= 1024px); sidebar drawer + swipe kanan untuk buka; user card di dalam sidebar; tombol burger tidak fixed (di kiri atas normal flow); theme toggle sejajar burger.
- **Tombol**: FAB tambah di kanan bawah (mobile), tombol biasa di header (desktop); filter >1 input lewat modal, filter 1 input jadi pill live-search dengan debounce 350ms (`data-live-filter`); FAB filter di kiri bawah saat mobile.
- **Tabel** diseragamkan: `.table-wrap` + `<table class="data-table">` di semua halaman (acuan: halaman transaksi).
- **Modal & drawer**: semua CRUD lewat modal responsif (bottom sheet di mobile), submit via AJAX tanpa reload; detail data lewat slide-over drawer kanan.
- **Notifikasi** = toast tengah atas (`window.stoqToast`), bukan flash alert.
- **Tema** gelap/terang via `data-theme` + `localStorage` (`stoq_theme`), tanpa FOUC (script di `<head>`).
- **Tipografi**: Space Grotesk (display), Rubik (UI), Ubuntu Mono/Monaco (kode).
- Sempat dicoba: list gudang dengan folder lime penuh → user minta **mundur ke desain awal** ("ini berlebihan"), lalu diselaraskan lagi dengan bentuk inventori. Pelajaran: perubahan visual besar harus bertahap & minta konfirmasi tampilan.

## 3. Aturan Domain (Stok, Harga, Laporan)

- `products.purchase_price` (harga kulak) & `products.selling_price` (harga jual) — DECIMAL(15,2), validasi >= 0.
- Stok masuk: kolom harga kulak **read-only** diambil dari master produk; nomor referensi dihilangkan.
- Stok keluar: kolom harga jual **editable**, disimpan di `stock_transaction_items.unit_price` (ikut tersalin saat reversal).
- Stok opname: catatan hanya per baris produk (`line_notes`), tanpa catatan level transaksi.
- Kartu Stok: nilai masuk = purchase_price, nilai keluar = unit_price, HPP = purchase_price × qty, laba/rugi = (unit_price − purchase_price) × qty; ringkasan dihitung 1 query agregat; kolom Awal/Masuk/Keluar/Sisa rata tengah, nominal rata kanan dengan `(Rp)` di header.
- Ekspor: CSV (sanitasi nama file + anti formula injection) dan PDF (dompdf, A4 landscape).
- Tidak ada hard delete: arsip/restore untuk master, ubah status untuk tenant/user, reversal untuk transaksi.

## 4. Data Dummy

- `KopiBongkarDummySeeder` — 100 transaksi produk Kopi Bongkar untuk tenant Sarah Wijaya (dev).
- `app/Database/bisa_arman_dummy.sql` — siap import phpMyAdmin: PT Bisa (subdomain `bisa`), owner Arman, 5 gudang (Sleman, Barsa, Purworejo, Tangerang, Bandung), 2 admin gudang, produk Kopi Bongkarr, 1.100 transaksi + saldo `warehouse_stocks` & `tenant_counters`.

## 5. Temuan Audit (2026-12-04) — Status

| # | Temuan | Status |
|---|---|---|
| 1 | Ambigu login sentral / Google OAuth saat email ada di >1 tenant | FIXED (tolak, arahkan ke subdomain) |
| 2 | Sesi lama tetap hidup setelah ganti/reset password | FIXED (`session_version` + `regenerate(true)` + `regenerateDestroy`) |
| 3 | Rate limit login digabung IP+email | FIXED (bucket terpisah 20/60s & 5/60s) |
| 4 | Nama file CSV tidak disanitasi (header injection) | FIXED |
| 5 | CSV formula injection belum lengkap (`\t`, `\r`, spasi awal) | FIXED |
| 6 | Password lemah / tanpa batas maksimum | **DIBIARKAN** (keputusan user) |
| 7 | CSP nonaktif | BELUM (butuh hapus semua script inline) |
| 8 | Query berulang per request (`PermissionService`, COUNT ganda, `suggest*`) | FIXED (memoization `forgetUser`/`forgetTenantWarehouses` ditambahkan) |
| 9 | Indeks DB hilang | FIXED (`AddPerformanceIndexes`, `AddSecurityAndPerformanceIndexes`) |
| 10 | Dropdown & ekspor tanpa batas memori | BELUM (butuh live-search & streaming) |
| 11 | `LIKE '%...%'` tidak memakai index | BELUM (kandidat FULLTEXT) |
| 12 | JS inline 640 baris | FIXED → `public/assets/js/stoq.js` |

## 6. Jebakan Produksi yang Sudah Ditemukan

| Gejala | Penyebab | Perbaikan |
|---|---|---|
| `getaddrinfo for db failed` saat `spark migrate` | `.env` **lokal (dev)** ikut ter-upload dan menimpa `.env` produksi (`database.default.hostname = db` = nama service Docker) | Isi ulang `.env` produksi: `hostname = localhost`, nama/user/password DB dari hPanel |
| **Semua halaman 404**, body 30.873 byte (tampilan login STOQ) | `tenant.baseDomain = 'localhost'` di `.env` produksi → `TenantFilter::renderNotFound()` | `tenant.baseDomain = 'bakekok.web.id'`, `tenant.appHost = 'app.bakekok.web.id'` |
| Login Google → halaman **"Whoops!"** | **Bukan cURL** (`php -m` menunjukkan `curl` ada). Akar masalah: `DatabaseException: getaddrinfo for db failed` → `.env` produksi masih `database.default.hostname = db` (nama service Docker lokal). Google sukses, lalu `attemptGoogleLogin()` → `findSuperAdminByEmail()` gagal konek DB → exception tak tertangkap → Whoops. | `database.default.hostname = localhost` di `.env` produksi (**terkonfirmasi user: ini satu-satunya penyebab**). Setelah diganti: `bisa.bakekok.web.id/login` 500 → 200, `/auth/google` 302 ke Google normal. |
| CSS/JS baru tidak tampil walau sudah upload | Cache LiteSpeed (`server: hcdn`) | Uji dengan `?cb=<random>`; hard-refresh browser |
| `Warning: chdir()` di `spark` | `spark` mengharap `stoq/public/`, padahal document root dipisah ke `public_html/` | Tidak fatal; `mkdir -p stoq/public` untuk menghilangkan warning |
| `composer install` → "30 removals" | Normal: `--no-dev` membuang PHPUnit/Faker dkk | Tidak perlu ditindaklanjuti |

**Cara membedakan 404 aplikasi vs 404 framework** (berguna untuk diagnosis cepat):
- 404 body ~30 KB bertema login STOQ = `TenantFilter::renderNotFound()` → masalah `.env` tenant config.
- 404 body ~1,7 KB = 404 bawaan CI4 → route benar-benar tidak ada.
- Aset (`/assets/*`, `/sw.js`) 200 = file sudah naik; filter tidak dilewati untuk aset.

**Cara memisahkan "halaman tampil" vs "DB benar-benar jalan"** (jangan tertipu 303):
- `POST /login` **tanpa** token CSRF → **303** = CSRF filter menolak duluan, DB belum disentuh. 303 BUKAN bukti DB sehat.
- `POST /login` **dengan** token CSRF valid (ambil `csrf_test_name` dari HTML form) → jika 500, berarti query `users` yang meledak.
- Halaman yang tidak menyentuh DB (`/`, `/login` GET) tetap 200 walau `database.hostname` salah → makanya situs "tampil normal" padahal DB mati.
- Exception saat request AJAX/tenant menghasilkan body `""` (2 byte, `content-type: application/json`) dari lapisan Hostinger — jangan dianggap handler CI4.

**Aturan `.env` produksi (jangan pernah upload `.env` lokal):**

| Key | Dev (Docker) | Produksi (Hostinger) |
|---|---|---|
| `CI_ENVIRONMENT` | `development` | `production` |
| `app.baseURL` | `http://localhost:5000/` | `https://bakekok.web.id/` |
| `tenant.baseDomain` | `localhost` | `bakekok.web.id` |
| `tenant.appHost` | `app.localhost` | `app.bakekok.web.id` |
| `database.default.hostname` | `db` | `localhost` |
| `database.default.database/username/password` | nilai Docker | nilai hPanel → Databases |

## 7. Catatan Operasional Agen

- **Jangan menyimpulkan sebelum bukti:** dua kesalahan diagnosis di sesi ini layak jadi standar kerja — (1) menuduh `ext-curl` hilang tanpa menjalankan `php -m`; (2) menganggap HTTP 303 dari `POST /login` sebagai bukti DB hidup, padahal itu CSRF filter yang menolak sebelum DB disentuh. Selalu ambil token CSRF asli lalu POST.
- **`.env` adalah sumber jebakan #1 di Hostinger.** Jangan pernah upload `.env` lokal. Setelah deploy, verifikasi dengan `?cb=<random>` (cache LiteSpeed) dan cek status per host: `bakekok.web.id`, `app.bakekok.web.id`, `<tenant>.bakekok.web.id`.
- Test `GoogleAuthTest::testAttemptGoogleLoginRespectsTenantContext` sudah disesuaikan ke perilaku login terpusat: login tenant user di host platform mengembalikan `ok=true` + `redirect_subdomain`, bukan `ok=false`.
- Host PHP 7.4.33: `php -l` gagal pada ekspresi `match` (PHP 8). Jalankan lint/test di container: `docker compose exec -T app php vendor/bin/phpunit --no-coverage`.
- Docker container kadang mati; `docker compose up -d` dulu sebelum migrate/test.
- Migrasi wajib idempoten (cek kolom/index sebelum ALTER) karena DB produksi Hostinger bisa MariaDB.
- Jangan pernah menaruh secret (`.env`, password DB, `SUPERADMIN_PASSWORD`) di dokumentasi mana pun.
- Upload ke produksi = daftar file yang berubah harus disebut eksplisit di akhir jawaban.
