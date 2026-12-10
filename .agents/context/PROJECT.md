# PROJECT CONTEXT

> Last updated: 2026-12-10 | Commit: `3db8788` + tombol pasang aplikasi PWA di sidebar Owner & Super Admin

## Ringkasan
Stokpedia (sebelumnya STOQ) adalah SaaS manajemen gudang dan inventori multi-tenant berbasis CodeIgniter 4 dan MySQL (InnoDB). Setiap pemilik usaha adalah satu tenant yang terisolasi pada tingkat baris (`tenant_id`) dan diakses lewat subdomain masing-masing.

**Status produksi:** live di Hostinger Shared Hosting (Premium) pada domain `bakekok.web.id` (didaftarkan di IDwebhost, nameserver diarahkan ke Hostinger), dengan Super Admin di `app.bakekok.web.id` dan tenant di `<subdomain>.bakekok.web.id` (mis. `bisa.bakekok.web.id` = PT Bisa / owner Arman). Struktur deploy: `~/domains/bakekok.web.id/public_html/` (document root, isi `public/`) sejajar dengan `~/domains/bakekok.web.id/stoq/` (inti proyek: `app/`, `vendor/`, `writable/`, `.env`, `spark`).

## Tech stack
- Bahasa/Framework: PHP 8.3.37 (Apache), CodeIgniter v4.7.6 (`codeigniter4/appstarter`)
- Database: MySQL 8.4 (InnoDB, `utf8mb4` / `utf8mb4_unicode_ci`); produksi Hostinger memakai MySQL/MariaDB versi shared hosting
- Frontend: HTML/CSS/JS standar CI4 views + 1 file CSS besar (`public/assets/css/stoq.css`), `landing.css`, dan JS eksternal `public/assets/js/stoq.js` (diekstrak dari inline `layouts/app.php`); landing memakai aset hasil ekspor FigCraft di `public/assets/img/landing/` (`<picture>` WebP + fallback PNG)
- Font: `--font-display` Space Grotesk, `--font-ui` Rubik, `--font-code` Ubuntu Mono/Monaco (dimuat dari CDN, juga terpasang di sistem & FigCraft); landing memakai Montserrat (heading) + Inter (body) dari Google Fonts
- PDF: `dompdf/dompdf` ^3.1 untuk ekspor Kartu Stok A4 landscape
- Environment/Container: Docker Desktop (`compose.yaml` + `Dockerfile`, nama stack `stoq`)
- Testing: PHPUnit 10.5.67 (`vendor/bin/phpunit`)

## Cara menjalankan
```bash
# jalankan container (app di port 5000, db MySQL di port 3306)
docker compose up -d --build

# cek status container
docker compose ps

# jalankan spark command di dalam container
docker compose exec app php spark migrate
docker compose exec app php spark routes

# jalankan test
docker compose exec app php vendor/bin/phpunit
```
- Akses lokal:
  - Platform / Super Admin (nantinya): `http://app.localhost:5000`
  - Tenant (nantinya): `http://<subdomain>.localhost:5000` (mis. `http://budi.localhost:5000`)
  - Default CI4 saat ini: `http://localhost:5000`
- Akses dari HP saat development: `adb reverse tcp:5000 tcp:5000` (Android, USB debugging) lalu buka `*.localhost:5000` di Chrome HP; alternatif LAN: `tenant.baseDomain = '<ip-lan>.nip.io'`.
- Deploy produksi (Hostinger Shared Hosting):
  1. Upload `public/*` ke `public_html/`, sisa proyek ke `stoq/` (sejajar `public_html/`).
  2. Ubah `public_html/index.php` → `require FCPATH . '../stoq/app/Config/Paths.php';`.
  3. Di hPanel: tiap subdomain (`app`, tiap tenant) wajib dibuat manual dengan Custom Folder = `public_html` (Shared Hosting tidak mendukung wildcard subdomain/SSL otomatis).
  4. SSH ke `stoq/` lalu `php spark migrate` (+ `php spark db:seed SuperAdminSeeder` pada instalasi baru).

## Struktur folder
- `app/` - Kode aplikasi CodeIgniter 4 (Controllers, Models, Filters, Libraries/Services, Views, Config, Language, Database/Migrations)
- `app/Database/Seeds/` - `SuperAdminSeeder`, `DemoSeeder` (dev-only), `KopiBongkarDummySeeder`
- `app/Database/bisa_arman_dummy.sql` - dump SQL siap import data dummy PT Bisa (owner Arman, 5 gudang, 1.100 transaksi)
- `public/` - Document root web server (`index.php`, `.htaccess`), aset (`assets/css/stoq.css`, `assets/css/landing.css`, `assets/js/stoq.js`, `assets/icons/`, `assets/img/landing/` hasil ekspor FigCraft), PWA (`manifest.webmanifest`, `sw.js`, `offline.html`, `favicon.ico`)
- `writable/` - Cache, logs, session, uploads (permissions writable dari container & host)
- `tests/` - PHPUnit tests (10 file di `tests/feature/`)
- `compose.yaml` & `Dockerfile` - Definisi Docker stack `stoq` (`stoq-app` + `stoq-db`)
- `PRD.md` - Spesifikasi produk & arsitektur (sumber kebenaran tunggal fungsional)
- `DESIGN.md` - Patokan visual UI/UX (token warna, tipografi, spacing, komponen)
- `catatan.txt` - Log mentah sesi kerja bersama agen (bukan dokumentasi resmi)
- `.agents/` - Aturan, skill, dan konteks proyek:
  - `.agents/context/PROJECT.md` - konteks proyek (dibaca di awal sesi)
  - `.agents/context/CATATAN.md` - kurasi terstruktur dari `catatan.txt` (playbook deploy, keputusan UI, aturan domain, status audit)
  - `.agents/context/UPLOAD-CHECKLIST.md` - daftar file yang belum diupload ke Hostinger (terakhir deploy 2026-12-03 21:59 WIB)

## Arsitektur & alur utama
- Single database multi-tenant dengan `tenant_id` dan FK komposit `(tenant_id, id)` + `TenantModel`.
- Resolusi tenant dari hostname server melalui `TenantFilter` -> `TenantContext`; `TenantContext::isPlatform()` / `isLanding()` membedakan mode.
- Mesin stok terpusat di `StockService` (append-only ledger `stock_transactions` & `stock_transaction_items`, row locking `FOR UPDATE`, anti stok negatif). `stock_transaction_items.unit_price` menyimpan harga jual per baris (editable saat stok keluar); harga kulak stok masuk diambil dari `products.purchase_price`.
- Pelaporan: `ReportService` (stok saat ini, kartu stok + laba/rugi, rekap pergerakan, stok menipis) dengan agregasi SQL, paginasi, ekspor CSV/PDF.
- Autentikasi: 1 halaman login terpusat di `app.*` untuk semua role; Owner/Admin Gudang di-handoff ke `<subdomain>/auth/handoff?token=...` (token sekali pakai 60 detik di cache). Login Google OAuth memakai satu callback terpusat `https://<appHost>/auth/google/callback`.
- Invalidasi sesi: kolom `users.session_version` + `auth_session_version` di sesi, divalidasi `AuthFilter`, dinaikkan saat ganti/reset password.
- UI: layout tunggal `layouts/app.php` (sidebar gelap, bottom-nav mobile, FAB, drawer detail, toast, modal AJAX, theme toggle gelap/terang), komponen kartu folder `.stoq-inv-folder` (varian `--slate`, `--violet`, `--pink`, `--sky`, `--amber`).
- Strategi backup DB (rencana): `mysqldump` harian terkompresi dengan retensi rotasi harian/mingguan di luar container.

## Konvensi
- Ikuti `PRD.md` bagian 0, 2, 9, 10, dan `DESIGN.md` bagian 12.
- Semua perubahan skema wajib via CI4 migration (migrasi harus idempoten: cek `fieldExists` / `SHOW INDEX` agar aman diulang).
- Semua teks UI Bahasa Indonesia lewat `app/Language/id`.
- Tidak ada hard delete: master data pakai Arsipkan/Aktifkan (`/archive`, `/restore`), tenant/user pakai Ubah Status, transaksi stok hanya bisa di-Reversal.
- Identifier URL memakai `uuid` (`CHAR(36)`), bukan id numerik.
- Semua file yang diubah harus lolos `php -l`; perubahan view/JS besar diverifikasi manual di browser karena host PHP 7.4 tidak bisa melint `match`/sintaks PHP 8.

## Env & konfigurasi
- `CI_ENVIRONMENT` - Mode environment (`development` / `production`)
- `app.baseURL` - Base URL fallback aplikasi (`http://localhost:5000/`, dioverride dinamis untuk host valid di `App::__construct`); produksi `https://bakekok.web.id/`
- `tenant.baseDomain` - Base domain tenant (`localhost` di dev, `bakekok.web.id` di produksi)
- `tenant.appHost` - Host platform Super Admin (`app.localhost` di dev, `app.bakekok.web.id` di produksi)
- `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, `GOOGLE_REDIRECT_URI` - Kredensial OAuth 2.0 Google (`GOOGLE_REDIRECT_URI` = `https://<appHost>/auth/google/callback`)
- `SUPERADMIN_NAME`, `SUPERADMIN_EMAIL`, `SUPERADMIN_PASSWORD` - Kredensial awal seeder Super Admin (hanya di `.env`, jangan dicatat nilainya)
- `database.default.hostname` - Host MySQL (`db` di Docker, `localhost` di Hostinger)
- `database.default.database` - Nama database (`stoq`)
- `database.default.username` - User database
- `database.default.password` - Password database (hanya di `.env`, jangan dicatat)
- `database.default.DBDriver` - Driver DB (`MySQLi`)
- `database.default.port` - Port MySQL (`3306`)

## Keputusan penting
- [2026-12-05] Nama produk diganti **Stokpedia** (dari STOQ). Semua teks yang tampil ke pengguna (landing, login, sidebar, manifest/PWA, offline page, laporan, label) dan aset logo ikon diganti. Wordmark landing yang sebelumnya SVG gambar huruf "STOQ" diganti ikon kubus + span teks `Stokpedia` agar mengikuti font halaman. **Identifier internal dipertahankan** (`stoq-*` di CSS, `stoq.js`, `window.stoqToast`/`stoqDrawer`, key `stoq_theme`, kelas PHP, nama container Docker `stoq-app`, DB `stoq`) karena tidak terlihat pengguna dan rename-nya berisiko merusak styling/JS tanpa manfaat.
- [2026-12-02] Environment menggunakan Docker Desktop (`compose.yaml` + `Dockerfile`: PHP 8.3-apache di port `5000:80` & MySQL 8.4 di port `3306:3306`) karena PHP host adalah 7.4.33 sedangkan CI4 v4.7.6 membutuhkan PHP >= 8.1.
- [2026-12-02] Domain development lokal memakai `*.localhost:5000` (`app.localhost:5000`, `<tenant>.localhost:5000`).
- [2026-12-02] Project CodeIgniter 4 (`codeigniter4/appstarter` v4.7.6) diinisialisasi baru karena repo awal belum memiliki codebase CI4 (berbeda dari asumsi header `PRD.md`).
- [2026-12-03] Harga jual per transaksi disimpan di `stock_transaction_items.unit_price` (bukan hanya dari master produk) agar harga jual saat itu tetap akurat pada Kartu Stok & laba/rugi meski master berubah.
- [2026-12-04] Login dipusatkan di `app.*` untuk semua role dengan token handoff sekali pakai ke subdomain tenant, karena pengguna sering tidak tahu subdomain bisnisnya.
- [2026-12-04] Tetap memakai **Hostinger Shared Hosting Premium** (bukan VPS) dengan konsekuensi subdomain & SSL ditambahkan manual di hPanel tiap ada tenant baru; wildcard subdomain/SSL dianggap tidak tersedia di paket ini.
- [2026-12-04] Tidak ada hard delete demi integritas ledger stok, audit log, dan Kartu Stok.
- [2026-12-04] Tema UI mendukung mode gelap/terang via `data-theme` di `<html>` + `localStorage` (`stoq_theme`), bukan dua stylesheet terpisah.
- [2026-12-04] Audit keamanan/efisiensi: semua temuan diperbaiki **kecuali** kebijakan panjang/kompleksitas password (user menilai aturan min. 8 karakter sudah cukup).
- [2026-12-05] Landing page di-redesign mengikuti file FigCraft `desain-stoq.figcraft` (frame `MacBook Pro 16"`, id 167). Aset wajib berasal dari elemen file itu dan diekspor ke `public/assets/img/landing/`; hero disusun dari 3 gambar ponsel + ellipse terpisah (bukan tangkapan gabungan) agar latar transparan. Desain FigCraft berhenti di bagian paket, sehingga showcase perangkat memakai aset dari frame lalu blog + CTA + footer dilanjutkan di kode dengan bahasa visual yang sama.
- [2026-12-05] Section "Dashboard Overview" diubah menjadi **section fitur scroll-pinned** berisi 4 langkah (Dashboard Overview → Inventori Stok → Transaksi Stok → Admin Gudang). Layar berhenti selama 3 tinggi viewport; teks berganti, indikator pill aktif berpindah, dan 4 gambar ponsel ditumpuk bergiliran (yang aktif ke depan, ponsel sebelumnya ke belakang). Tautan nav `#fitur` mengarah ke sini; tiap indikator dapat diklik untuk melompat ke langkahnya.
- [2026-12-05] Section subdomain memakai **kursor terbang**: saat URL bar masuk viewport (dari atas maupun bawah), kursor overlay (fixed, `cursor.svg`) masuk dari tepi kiri lalu mengorbit seluruh halaman (rute Bezier 3 segmen mengelilingi viewport) dan mendarat persis di ujung teks `bisniskamu` — begitu mendarat, kursor inline di URL bar mengambil alih. Saat URL bar keluar viewport, kursor berangkat lewat rute yang sama dibalik. Nama bisnis di URL dianimasikan ketik (hapus → ketik) berganti-ganti tanpa henti; animasi dimulai setelah pendaratan pertama. `prefers-reduced-motion` mematikan keduanya.
- [2026-12-05] Kartu folder section usaha: **grid diperlebar** hingga `min(1400px, 100vw - 48px)` (melebihi container 1200 via `margin-left: calc((100% - width)/2)` negatif — `margin: auto` tidak bekerja untuk lebar > containing block), **padding teks dihitung dari batas gambar folder yang benar-benar tergambar** (folder SVG `438.919×385` mengandung margin drop-shadow 25/25/16/34; batas tergambar = x 25..414, y 16..351) sehingga teks kini berjarak ±9,5% lebar di samping dan ±10% tinggi di bawah seperti desain, dan deskripsi sejajar lebar folder. Navbar memakai **scroll-spy**: link nav aktif (garis bawah lime + teks tebal) mengikuti section yang terakhir melewati garis 40% viewport; section tanpa link nav (subdomain, perangkat) mempertahankan link sebelumnya; di dasar halaman link terakhir aktif.

## Sedang dikerjakan
- [x] Seluruh fase MVP (Fase 0 – Fase 7) selesai.
- [x] Deploy produksi Hostinger (`bakekok.web.id`) + import data dummy PT Bisa berjalan.
- [x] Audit keamanan & performa + perbaikan (kecuali kebijakan password).
- [x] Commit pekerjaan sejak `d467d11` (2026-12-05) + push ke `origin/main`. Suite PHPUnit: **34 tests, 255 assertions — OK**.
- [ ] (Opsional) Migrasi ke VPS/Cloudflare wildcard DNS agar subdomain tenant otomatis.

## Masalah diketahui / TODO
- Host PHP lokal 7.4.33 dan Docker daemon kadang tidak aktif → PHPUnit hanya bisa dijalankan di container `stoq-app`.
- Subdomain tenant baru di produksi belum otomatis: wajib tambah di hPanel + pastikan A record IPv4 ada (pernah kejadian `bisa.bakekok.web.id` hanya punya AAAA).
- Produksi berjalan di Shared Hosting: tidak bisa memasang wildcard vhost/SSL dari aplikasi.
- `app/Config/App.php` (`$CSPEnabled = false`) — CSP belum aktif karena masih ada script inline di view.
- Pencarian masih memakai `LIKE '%...%'` (tidak bisa memakai index B-tree); kandidat optimasi FULLTEXT/prefix search.
- Ekspor CSV/PDF masih memuat seluruh baris ke memori (belum streaming/chunk).
- Bagian 19 `PRD.md` masih menyisakan konfirmasi: nama plan/batas default (`trial`, `standard`) untuk komersial.

## Changelog
- 2026-12-10 - **Tombol Pasang di Perangkat (PWA install prompt)** (`app/Views/layouts/app.php`, `public/assets/css/stoq.css`, `public/assets/js/stoq.js`): tambah tombol `#appInstalPwa` di footer sidebar untuk Owner & Super Admin, menangkap event `beforeinstallprompt`/`appinstalled`, deteksi mode standalone, dan fallback panduan manual (termasuk iOS).
- 2026-12-05 - **Rebranding STOQ → Stokpedia**: judul & meta landing, `App.appName`/`Auth.loginTitle`/`TenantContext`, fallback nama tenant di laporan & PDF, sidebar/login, `manifest.webmanifest`, `offline.html`, `_pwa_head.php`, alt/aria-label, README & PRD. Aset `logo-stoq(.white).svg` → `logo-stokpedia(.white).svg` (ikon kubus, tanpa teks); wordmark landing `assets/img/landing/logo-stoq.svg` dihapus dan diganti ikon + `.site-brand-word` (Montserrat 22px) di nav & footer; service worker `stokpedia-pwa-v4`. Identifier internal (CSS `stoq-`, `stoq.js`, container, DB) tidak diubah.
- 2026-12-05 - **Folder usaha lebih besar + tepi teks + scroll-spy navbar** (`app/Views/landing/index.php`, `public/assets/css/landing.css`): grid usaha dilebarkan ke `min(1400px, 100vw - 48px)` (folder 266→333px di 1440, teks ikut membesar via container query); `aspect-ratio` folder diganti ke ukuran penuh SVG `438.919/385` dan padding dihitung dari batas folder yang tergambar (bukan bounding SVG yang mengandung margin bayangan) → margin teks samping 9→28px, bawah 2→27px, deskripsi inset 8px simetris di dalam lebar folder. Navbar: link section aktif diberi garis bawah lime 3px + warna heading + `aria-current`, digerakkan scroll-spy (garis pemicu 40% viewport; dasar halaman → link terakhir). Terverifikasi CDP 1440/1024/390: overX false, nav berpindah benar (Beranda→Usaha→Fitur→Paket→Blog), margin konsisten di semua breakpoint.
- 2026-12-05 - **Kursor terbang + animasi ketik di section subdomain** (`app/Views/landing/index.php`, `public/assets/css/landing.css`): elemen kursor (`cursor.svg`) kini berupa overlay fixed yang terbang dari tepi kiri, mengorbit viewport (rute Bezier 3 segmen: atas → kanan → bawah) lalu mendarat pas di ujung teks URL; handoff mulus ke kursor inline saat mendarat dan sebaliknya saat berangkat (rute sama dibalik). Pemicu: rect kursor inline masuk/keluar viewport (berlaku dari kedua arah scroll). Teks `bisniskamu` diganti `<span id="urlWord">` yang dianimasikan ketik berganti nama bisnis (bisniskamu, warungmakmur, tokobangunan, apoteksehat, gudangberkah) looping; mulai setelah pendaratan pertama. Ukuran overlay mengikuti kursor inline (min 18px). Bug yang diperbaiki selama tes: penerbangan palsu saat load (evaluate() dipanggil saat layout pra-gambar belum stabil → sekarang hanya pada event `load`) dan pemicu keluar yang terlambat (band kini memakai rect kursor, bukan rect section). Diverifikasi CDP 1440/390px: masuk → orbit → mendarat (posisi overlay == inline) → ketik; keluar ke atas/bawah → orbit balik → hilang; tanpa horizontal scroll.
- 2026-12-05 - **Section fitur scroll-pinned** (`app/Views/landing/index.php`, `public/assets/css/landing.css`, `public/assets/img/landing/feature-*.{png,webp,svg}`): section `#fitur` menggantikan Dashboard Overview statis. Empat gambar ponsel dipisah (`feature-dashboard`, `feature-inventori`, `feature-transaksi`, `feature-admin`) dan ditumpuk ala fan di atas blob lime dari FigCraft. Selama scroll, sticky viewport berganti teks + indikator + urutan ponsel setiap 25% progres (3 layar scroll); indikator pill bisa diklik. Nav ditambah tautan "Fitur" (`#fitur`) dan tautan footer Dashboard diarahkan ke section ini. `dashboard-fan.png/webp` yang tidak lagi terpakai dihapus. Diverifikasi via Chrome CDP pada 1440/1024/390 px: urutan teks/rank/indikator benar di tiap tahap, klik indikator melompat tepat, tanpa horizontal scroll.
- 2026-12-05 - **Landing page baru dari desain FigCraft** (`app/Views/landing/index.php`, `public/assets/css/landing.css`, `public/assets/img/landing/`): nav → hero (3 ponsel + ellipse lime, heading Montserrat, highlight lime) → 4 kartu folder jenis usaha → subdomain browser mockup (swoosh, URL `bisniskamu.<baseDomain>`, kursor) → Dashboard Overview (fan 4 ponsel) → paket Trial/Standard (SVG folder card) → showcase ponsel+laptop yang bleed ke kanan → blog 3 artikel + modal → CTA → footer. Aset diekspor dari `desain-stoq.figcraft` frame 167; gambar besar disajikan WebP via `<picture>` (PNG fallback). Diverifikasi Chrome headless pada 1440/1024/820/390 px: tanpa horizontal scroll, semua aset ter-link.
- 2026-12-05 - **Commit + push ke `origin/main`**: 118 file (UI redesign kartu folder & dark mode, PWA + ikon STOQ, login terpusat + Google OAuth, impersonate tenant, UUID identifier, semua migrasi 000014–000018, audit keamanan/performansi, dokumentasi `.agents/context/*`). Diverifikasi sebelum commit: tidak ada secret (`.env`, `vendor/`, `writable/`, `build/` ter-ignore), tidak ada password/token nyata di `catatan.txt`, `phpunit` di container `stoq-app` → **34 tests, 255 assertions OK**. `catatan.txt` ikut di-commit (log mentah, atas permintaan alur kerja).
- 2026-12-04 - **Produksi pulih & terverifikasi.** Akar tunggal: `.env` produksi memakai `database.default.hostname = db`. Setelah diganti `localhost` + kredensial hPanel: `bakekok.web.id` 200, `app.bakekok.web.id/login` 200, `bisa.bakekok.web.id/login` 200 (sebelumnya 500), `POST /login` dengan CSRF valid tidak lagi 500, `/auth/google` 302 ke Google. Dua diagnosis salah dicatat sebagai pelajaran (lihat `CATATAN.md` §6): (a) menuduh `ext-curl` padahal ada; (b) menganggap 303 dari CSRF filter sebagai bukti DB sehat.
- 2026-12-04 - **Koreksi diagnosis:** Whoops pada login Google **bukan** karena `ext-curl` (ekstensi tersedia di produksi). Penyebab sebenarnya `DatabaseException: getaddrinfo for db failed` — `.env` produksi masih `database.default.hostname = db`. `GoogleOAuthService` tetap diperbaiki (semua HTTP call dalam `try` + fallback `streamRequest()`) sebagai lapisan defensif, ditambah 2 regression test. Suite: **34 tests, 255 assertions — OK**.
- 2026-12-04 - Fix bug memoization `PermissionService`: tambah `forgetUser()` & `forgetTenantWarehouses()` dan panggil di `TenantUserService` (create/update/status/reset password) serta `WarehouseService` (create/update/archive/restore) supaya perubahan permission/gudang langsung terlihat tanpa menunggu request baru. Update `GoogleAuthTest` ke perilaku login terpusat (`redirect_subdomain`). Suite PHPUnit: **32 tests, 251 assertions — OK**.
- 2026-12-04 - Dokumentasi: `catatan.txt` (log mentah sesi) dikurasi menjadi `.agents/context/CATATAN.md`; `PROJECT.md` diperbarui (status produksi Hostinger `bakekok.web.id`, struktur deploy `public_html/` + `stoq/`, playbook HP/adb, konvensi no-hard-delete & UUID, keputusan audit, TODO terkini). Diverifikasi: migrasi 000018 + `session_version` aktif, `stoq.js` ter-link, `dompdf` terpasang.
- 2026-12-04 - **Audit keamanan & efisiensi + perbaikan**: disambiguasi login sentral/Google OAuth (tolak jika >1 tenant cocok), invalidasi sesi via `users.session_version` + `AuthFilter` + `Session::$regenerateDestroy = true`, rate-limit terpisah per-IP (20/60s) & per-akun+tenant (5/60s), sanitasi nama file CSV + `escapeCsvCell` (tab/CR/spasi), `PermissionService` memoization, indeks tambahan (`AddSecurityAndPerformanceIndexes`), JS inline dipindah ke `public/assets/js/stoq.js`. Migrasi 000018 sudah dijalankan di DB dev.
- 2026-12-04 - Redesign UI besar: kartu folder `.stoq-inv-folder` untuk Dashboard/CRUD/Inventori/Tenant dengan warna berbeda per modul (`--slate` gudang, `--violet` produk, `--pink` kategori, `--sky` satuan, `--amber` perlu perhatian), hero SVG jadi background, tabel diseragamkan (`table-wrap` + `data-table`), filter 1 input jadi pill live-search (debounce 350ms, `data-live-filter`), filter FAB kiri-bawah + FAB tambah kanan-bawah di mobile, bottom-nav & topbar khusus mobile, user card di sidebar, swipe untuk buka sidebar, dan mode gelap/terang (`#stoqThemeToggle`).
- 2026-12-04 - Dukungan **PWA** (`public/manifest.webmanifest`, `public/sw.js` `stoq-pwa-v3`, `public/offline.html`, `app/Views/partials/_pwa_head.php` di `app.php`, `auth.php`, `landing/index.php`) serta pembuatan **logo SVG STOQ** (`public/assets/icons/logo-stoq.svg` transparan, `logo-stoq-white.svg` background putih, `icon-192.png`, `icon-512.png`, `icon-maskable.png`, `favicon.ico`).
- 2026-12-04 - Optimasi query berat (`TenantDashboardService` agregasi SQL + `LIMIT 10`, `ActivityLogService` sargable date range, dropdown `select('id, sku, name')`, dan migrasi indeks komposit `AddPerformanceIndexes`), tombol FAB khusus mobile, filter modal (>1 input) & sejajar mobile (1 input), pilihan paginasi `25/50/100` (`BaseController::resolvePerPage`, `_pagination.php`), dan link logo login ke halaman utama (`layouts/auth.php`).
- 2026-12-04 - Dukungan **1 halaman login terpusat untuk semua role** (Super Admin, Owner, Admin Gudang) di `app.*` via `AuthService::findTenantUserForCentralLogin()`, `AuthController::handoff()`, rute `/auth/handoff`, dan subtitle `Auth.loginSubtitlePlatform` (termasuk login Google).
- 2026-12-03 - Optimasi query & pagination seluruh laporan (`ReportService`, `ReportController`, `reports/*`), inventori (`InventoryService`, `InventoryController`, `inventory/*`), partial `_pagination.php`, serta ekspor PDF Kartu Stok (`dompdf/dompdf`, `stock_card_pdf.php`) dan penyempurnaan form transaksi (`index.php`, `form.php`, `StockService`).
- 2026-12-03 - Tambah harga beli & harga jual pada produk (`AddPricesToProducts`, `ProductModel`, `ProductService`, `products/*`, `format_idr()`), serta desain ulang Kartu Stok (`ReportService::stockCard`, `ReportController::stockCard`, `reports/stock_card.php`, `stoq.css`) dengan kalkulasi otomatis nilai masuk/keluar, HPP, dan laba/rugi.
- 2026-12-03 - Tambah banner hero berilustrasi SVG berwarna (`.stoq-dash-hero`), icon chip berwarna pada kartu KPI, daftar mini visual (stok menipis, ringkasan gudang, transaksi terbaru), serta empty-state berilustrasi pada `app/Views/dashboard/index.php` dan `app/Views/admin/dashboard.php`.
- 2026-12-03 - Pertajam warna ilustrasi SVG & icon chip (solid vivid `#6a5fc1`, `#c2ef4e`, `#fa7faa`, `#16a34a`, `#dc2626`, `#f59e0b` menggantikan pastel) serta penyederhanaan informasi kartu di `warehouses/index.php`, `products/index.php`, `users/index.php`, `inventory/warehouse.php`, dan `admin/tenants/index.php`.
- 2026-12-03 - Improvisasi UI daftar data dari tabel ke variasi kartu visual & ilustrasi SVG (`public/assets/css/stoq.css`, `app/Views/partials/_empty_state.php`): kartu folder di `warehouses/index.php`, kartu katalog di `products/index.php`, kartu profil di `users/index.php`, kartu tile di `categories/index.php` & `units/index.php`, feed transaksi di `transactions/index.php`, kartu kesehatan stok + bar di `inventory/warehouse.php`, strip folder gudang di `inventory/index.php`, dan kartu workspace di `admin/tenants/index.php`.
- 2026-12-03 - Konversi seluruh pesan notifikasi (`success`, `warning`, `error` dari flashdata maupun respons AJAX) menjadi **toast di tengah atas layar** yang otomatis menghilang (`#stoqToastContainer`, `window.stoqToast`) di `app/Views/layouts/app.php` + `public/assets/css/stoq.css`.
- 2026-12-03 - Konversi seluruh pengiriman form di dalam modal (`.stoq-modal-backdrop form` dan konfirmasi drawer) ke **AJAX (`fetch`)** di `app/Views/layouts/app.php` (`submitFormAjax`), lengkap dengan sinkronisasi token CSRF & `form_submission_token`, tampilan error validasi inline di modal tanpa reload, dan pembaruan konten tabel/drawer secara asinkron saat sukses.
- 2026-12-03 - Tambah generator kode default otomatis yang tetap bisa diedit pengguna saat membuat entri baru: `WarehouseService::suggestCode()` (`GDG-01`, `GDG-02`, ...) dan `ProductService::suggestSku()` (`PRD-0001`, `PRD-0002`, ...) pada modal dan form buat baru.
- 2026-12-03 - Migrasi seluruh identifier rute/URL detail, edit, update, arsip, status, reset password, impersonate, dan reversal dari `id` numerik ke **`uuid` (`CHAR(36)` `UNIQUE` `DEFAULT (UUID())`)** via migrasi `AddUuidToEntities`, `App\Libraries\Uuid`, auto-inject di Model/Service, resolusi UUID di seluruh Controller, dan pembaruan URL di seluruh View.
- 2026-12-03 - Konversi seluruh halaman detail data (`warehouses`, `products`, `users`, `transactions`, `admin/tenants`) ke **Slide-Over Drawer kanan** (`#stoqDetailDrawer`, `window.stoqDrawer`, `data-detail-drawer`) di `app/Views/layouts/app.php`, `public/assets/css/stoq.css`, dan masing-masing `index.php` (termasuk portal modal & fallback halaman penuh).
- 2026-12-03 - Pembaruan style layout aplikasi (`public/assets/css/stoq.css` & `app/Views/layouts/app.php`): sidebar gelap mengambang membulat (`22px`) dengan pill aktif lime (`#c2ef4e`), topbar menyatu dengan kanvas beserta badge avatar pengguna, serta kartu & tabel membulat (`18px`) dengan bayangan lembut.
- 2026-12-03 - Pindahkan fitur **Activity Log** ke Super Admin saja (`/admin/activity-logs`, `Admin\ActivityLogController`, `ActivityLogService::listAll`, `admin/activity_logs/index.php`), dan hapus akses serta navigasi `/activity-logs` dari seluruh tenant/klien.
- 2026-12-03 - Ubah navigasi tab laporan (`app/Views/reports/_nav.php`) menggunakan `.stoq-tab-nav` (`public/assets/css/stoq.css`) agar 1 baris dengan horizontal scroll pada mode mobile (`<= 767px`).
- 2026-12-03 - Hapus item navigasi `Stok Masuk`, `Stok Keluar`, dan `Stok Opname` dari sidebar & bottom-nav (`app/Views/layouts/app.php`) dan ganti tombol header transaksi dengan **FAB speed-dial** bergaya Google Drive mobile (`Stok Masuk`, `Stok Keluar`, `Stok Opname`) di `app/Views/transactions/index.php` + `public/assets/css/stoq.css`.
- 2026-12-03 - Konversi seluruh form non-CRUD & konfirmasi aksi ke **Modal Responsif**: transaksi stok masuk/keluar/opname (`#modalStockTx` `.stoq-modal-xl` di `transactions/index.php` + `TransactionController`), reversal transaksi (`transactions/show.php`), atur min. stok (`inventory/warehouse.php`), ubah password global (`#modalChangePassword` di `layouts/app.php`), modal edit di seluruh halaman detail (`warehouses/show.php`, `products/show.php`, `users/show.php`, `admin/tenants/show.php`), modal konfirmasi aksi global (`#modalGlobalConfirm` menggantikan `confirm()`), serta pembaruan tautan sidebar/bottom-nav, Onboarding Quest (`TenantDashboardService`), dan `admin/dashboard.php`.
- 2026-12-03 - Konversi seluruh alur CRUD (`admin/tenants`, `warehouses`, `products`, `categories`, `units`, `users`) ke **Modal Responsif** (dialog tengah di desktop, *slide-up bottom sheet* dengan *drag handle* di mobile `<= 767px`, plus auto-reopen saat validasi gagal) di `stoq.css`, `layouts/app.php`, dan masing-masing view/controller.
- 2026-12-03 - Tambah **Mobile UI 2 Jalur Navigasi** di `app/Views/layouts/app.php` & `public/assets/css/stoq.css`: sidebar drawer samping (tombol hamburger di topbar + backdrop) dan navbar bawah ergonomis (1 slot tetap `Beranda` + track scroll snap horizontal dengan persistensi posisi scroll di `sessionStorage`) mengadaptasi pola dari `salsabila/admin`.
- 2026-12-03 - Tambah fitur **Impersonate Tenant (POV Owner)** untuk Super Admin (`Admin\TenantController::impersonate`, `ImpersonateController::enter/exit`, `AuthFilter` skip `must_change_password` saat impersonate, tombol di `admin/tenants/show.php`, banner + tombol keluar di `layouts/app.php`, audit log `auth.impersonate_start`/`exit`, serta `ImpersonateTest`); dicatat di Decision Log `PRD.md` (perubahan D11 atas persetujuan user).
- 2026-12-03 - Tambah integrasi **Login dengan Google (OAuth 2.0)** multi-tenant (`Config\GoogleAuth`, `GoogleOAuthService`, `AuthService::attemptGoogleLogin`, `AuthController::googleRedirect/Callback/Complete`, tombol di `auth/login.php`, placeholder `GOOGLE_CLIENT_ID`/`GOOGLE_CLIENT_SECRET`/`GOOGLE_REDIRECT_URI` di `.env` & `env`, serta `GoogleAuthTest`).
- 2026-12-03 - Restrukturisasi **Landing Page Pemasaran** (`app/Views/landing/index.php`, `public/assets/css/landing.css`) dalam mode cerah penuh mengikuti struktur referensi `olsera.com` (Navigasi, Hero + Stat Strip, Jenis Usaha, Fitur Utama, Cara Kerja, Paket Trial/Standard, Blog & Panduan Layanan dengan modal pembaca artikel, Keamanan Isolasi Tenant, CTA Penutup, dan Footer multi-kolom) berbasis fitur aktual STOQ.
- 2026-12-03 - Ubah **Landing Page Pemasaran** (`app/Views/landing/index.php`, `public/assets/css/landing.css`) menjadi full mode cerah (*light mode*) menggunakan token permukaan terang `DESIGN.md`.
- 2026-12-02 - **Fase 7 selesai (MVP Selesai)**: Audit keamanan & query `tenant_id`, verifikasi 404 pada seluruh file sensitif, auto-aktif `forceGlobalSecureRequests` & `Cookie::$secure` di produksi, polish `:focus-visible`, `DemoSeeder` (dev-only), `README.md` + checklist deploy produksi, dan seluruh test PHPUnit lulus.
- 2026-12-02 - Tambah **Landing Page Pemasaran** pada domain utama (`localhost:5000` / `www.localhost:5000`) menggunakan sistem dua-polaritas `DESIGN.md` (`TenantContext::isLanding()`, `Home::index()`, `landing/index.php`, `landing.css`); 25 PHPUnit tests (176 assertions) lulus.
- 2026-12-02 - Tambah **Onboarding Quest** (5 langkah otomatis dari kondisi DB + progress bar + tombol Sembunyikan setelah 100%) pada dashboard Owner (`TenantDashboardService::getOnboardingQuest()`, `dashboard/index.php`, `stoq.css`); 24 PHPUnit tests (171 assertions) lulus.
- 2026-12-02 - **Fase 6 selesai**: `InventoryService` (matriks semua gudang, stok per gudang, status Tersedia/Menipis/Habis, atur `min_stock`), `ReportService` (4 laporan: stok saat ini, kartu stok dari ledger, rekap pergerakan, menipis/habis + ekspor CSV anti-formula-injection), `TenantDashboardService`, `ActivityLogService`, controller & views (`inventory/`, `reports/`, `activity_logs/`, `dashboard/`), dan 24 PHPUnit tests (168 assertions) lulus.
- 2026-12-02 - **Fase 5 selesai**: Migrasi `stock_transactions` & `stock_transaction_items`, `StockService` (in/out/adjustment/reversal, row lock `FOR UPDATE`, counter `tenant_counters`, deadlock retry, anti stok negatif), `TransactionQueryService`, `TransactionController` (form multi-item + one-time submission token + endpoint `/api/warehouse-products`), 23 PHPUnit tests (150 assertions) lulus, dan uji concurrency paralel 2 proses pada stok 10 unit (masing-masing out 8) terbukti hanya 1 berhasil dan saldo akhir 2.000.
- 2026-12-02 - **Fase 4 selesai**: Migrasi `warehouse_user_access` (FK komposit), `PermissionService` (cek langsung ke DB tanpa cache sesi), `PermissionFilter`, `TenantUserService` (CRUD Warehouse Admin, penugasan gudang, checklist permission, batas user, reset password), `UserController` + views, dashboard tenant dinamis, dan 20 PHPUnit tests (125 assertions) lulus.
- 2026-12-02 - **Fase 3 selesai**: Migrasi `warehouses`, `categories`, `products`, `warehouse_stocks` (FK komposit + `CHECK (quantity >= 0)`), `TenantModel` subclasses, `PlanLimitService`, `WarehouseService`, `CategoryService`, `UnitService`, `ProductService`, controller & views Owner (`DESIGN.md`), dan 19 PHPUnit tests (104 assertions) lulus termasuk uji isolasi tenant & arsip.
- 2026-12-02 - **Fase 2 selesai**: Migrasi `units`, `TenantProvisioningService` (buat tenant + Owner + 5 satuan default + log), `TenantService` (daftar/cari/filter/paginasi, detail, ubah, aktif/tangguhkan, reset password Owner), `PlatformDashboardService`, `Admin\TenantController`, UI Super Admin sesuai `DESIGN.md`, `format_helper` (WIB), dan 17 PHPUnit tests (80 assertions) lulus.
- 2026-12-02 - **Fase 1 selesai**: Migrasi inti (`tenants`, `users`, `user_permissions`, `tenant_counters`, `activity_logs`), `SuperAdminSeeder`, `TenantContext`, `TenantFilter`, `AuthFilter`, `RoleFilter`, `TenantModel`, `AuthService`, `ActivityLogger`, auth/password/error views (`DESIGN.md`), i18n `id`, dan 14 PHPUnit tests (52 assertions) lulus + login HTTP end-to-end di `http://app.localhost:5000` lulus.
- 2026-12-02 - Setup Docker Compose (`stoq-app` PHP 8.3-apache port 5000 + `stoq-db` MySQL 8.4), inisialisasi CodeIgniter v4.7.6, verifikasi HTTP 200, koneksi DB, `spark`, dan PHPUnit (5/5 pass). Isi `PROJECT.md` (Fase 0).
