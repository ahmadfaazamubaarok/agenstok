# Daftar upload ke Hostinger — setelah deploy terakhir (2026-12-03 21:59 WIB)

> Diverifikasi langsung ke produksi: `https://bakekok.web.id/assets/css/stoq.css`
> ber-`last-modified Thu, 03 Dec 2026 14:59:34 GMT`, dan **tidak** mengandung
> `stoq-inv-folder`, `data-theme`, `stoq-desktop-actions`, `filter-bar-single`.
> Artinya semua pekerjaan tanggal 2026-12-04 belum naik (66 file).
> `sw.js`, `manifest.webmanifest`, `offline.html`, `assets/js/stoq.js`,
> `assets/icons/*` semuanya masih **404** di produksi.

## 1. Ke `public_html/` (12 file)

```
assets/css/stoq.css                                        <- PALING PENTING (CSS baru, 69 KB vs 49 KB di prod)
assets/js/stoq.js                                          <- BARU (JS diekstrak dari inline layouts/app.php)
assets/icons/logo-stoq.svg                                 <- BARU
assets/icons/logo-stoq-white.svg                           <- BARU
assets/icons/logo-stoq.png                                 <- BARU
assets/icons/icon-192.png                                  <- BARU
assets/icons/icon-512.png                                  <- BARU
assets/icons/icon-maskable.png                             <- BARU
favicon.ico
manifest.webmanifest                                       <- BARU (PWA)
sw.js                                                      <- BARU (PWA)
offline.html                                               <- BARU (PWA)
```

## 2. Ke `stoq/` (54 file app/)

### 2.1 Wajib — fitur/keamanan
```
app/Config/Session.php                                     ($regenerateDestroy = true)
app/Config/Routes.php                                      (login terpusat /auth/handoff)
app/Filters/AuthFilter.php                                 (validasi session_version)
app/Models/UserModel.php                                   (allowedFields session_version)
app/Controllers/AuthController.php                         (handoff)
app/Controllers/BaseController.php                         (resolvePerPage 25/50/100)
app/Controllers/Admin/ActivityLogController.php            (BARU)
app/Controllers/Admin/TenantController.php                 (edit tenant lengkap)
app/Controllers/InventoryController.php
app/Controllers/ProductController.php
app/Controllers/ReportController.php                       (CSV sanitasi + PDF + paginasi)
app/Controllers/TransactionController.php
app/Controllers/UserController.php
app/Controllers/WarehouseController.php
app/Libraries/AuthService.php                              (rate limit, OAuth, session_version)
app/Libraries/PermissionService.php                        (memoization + forgetUser)
app/Libraries/TenantUserService.php                        (invalidasi cache)
app/Libraries/WarehouseService.php                         (invalidasi cache)
app/Libraries/TenantService.php
app/Libraries/PlatformDashboardService.php
app/Libraries/TenantDashboardService.php
app/Libraries/InventoryService.php
app/Libraries/ProductService.php
app/Libraries/ReportService.php                            (escapeCsvCell)
app/Libraries/StockService.php
app/Libraries/ActivityLogService.php
app/Language/id/Auth.php
```

### 2.2 Wajib — migrasi (jalankan `php spark migrate`)
```
app/Database/Migrations/2026-12-04-000017_AddPerformanceIndexes.php
app/Database/Migrations/2026-12-04-000018_AddSecurityAndPerformanceIndexes.php   <- wajib (session_version + 5 index)
```

### 2.3 View (tampilan baru: kartu folder, dark mode, PWA head)
```
app/Views/layouts/app.php                                  (sidebar, bottom-nav, FAB, theme toggle, stoq.js)
app/Views/layouts/auth.php                                 (logo + link ke landing)
app/Views/partials/_pwa_head.php                           <- BARU
app/Views/partials/_pagination.php                         <- BARU
app/Views/landing/index.php
app/Views/dashboard/index.php
app/Views/admin/dashboard.php
app/Views/admin/tenants/index.php
app/Views/admin/activity_logs/index.php                    <- BARU
app/Views/warehouses/index.php
app/Views/products/index.php
app/Views/categories/index.php
app/Views/units/index.php
app/Views/users/index.php
app/Views/inventory/index.php
app/Views/inventory/warehouse.php
app/Views/reports/stock.php
app/Views/reports/stock_card.php
app/Views/reports/low_stock.php
app/Views/reports/movements.php
app/Views/transactions/index.php
```

### 2.4 JANGAN upload (dev-only / tidak perlu)
```
app/Database/Seeds/KopiBongkarDummySeeder.php   (data dummy tenant Sarah)
app/Database/bisa_arman_dummy.sql                (sudah di-import lewat phpMyAdmin)
tests/                                          (tidak dipakai di produksi)
.agents/                                        (dokumentasi internal)
```

## 3. Langkah setelah upload

1. SSH ke `~/domains/bakekok.web.id/stoq` lalu `php spark migrate`
   (migrasi 000017 & 000018 belum ada di DB produksi).
2. Verifikasi di browser (hard refresh Ctrl+Shift+R untuk membuang cache CSS/JS lama):
   - `https://bakekok.web.id/assets/js/stoq.js` → 200
   - `https://bakekok.web.id/sw.js` → 200
   - `https://bakekok.web.id/manifest.webmanifest` → 200
   - `https://app.bakekok.web.id/login` → subtitle "Masuk ke platform", logo tampil, ada tombol Google
   - `https://bisa.bakekok.web.id/login` → dashboard dengan sidebar + dark mode toggle
3. Klik "Install app" di Chrome mobile untuk menguji PWA.

## 4. Catatan

- `composer require dompdf/dompdf` sudah ada di lokal (`vendor/dompdf/`).
  Kalau `vendor/` di produksi belum punya dompdf, jalankan di SSH:
  `composer install --no-dev --optimize-autoloader` (atau upload folder `vendor/dompdf/`
  + `vendor/autoload.php` + `composer.json`/`composer.lock`).
  Tanpa ini, tombol **Ekspor PDF** akan error.
- Migrasi 000018 aman diulang (idempoten: cek `fieldExists` & `SHOW INDEX`).
- Cache service worker PWA di sisi pengguna memakai `stoq-pwa-v3`; setelah upload
  pertamakali, minta pengguna reload sekali agar SW baru aktif.
