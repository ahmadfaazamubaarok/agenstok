# Stokpedia — Product Requirements Document (PRD) v2

**Produk:** Stokpedia — SaaS manajemen gudang & inventori multi-tenant
**Framework:** CodeIgniter 4 (project sudah ada di repo)
**Status:** Spesifikasi siap eksekusi (v2, hasil perbaikan PRD awal)
**Dokumen ini adalah sumber kebenaran tunggal.** Jika ada konflik dengan dokumen lain, dokumen ini menang, kecuali `DESIGN.md` untuk urusan visual UI.

---

## 0. Panduan untuk Agen (WAJIB DIBACA PERTAMA)

### 0.1 Urutan membaca
1. `.agents/context/PROJECT.md` (jika ada) — status terakhir & keputusan yang sudah berjalan.
2. Dokumen ini (`docs/PRD.md`) — seluruhnya.
3. `DESIGN.md` di root project — patokan visual UI (lihat bagian 12).
4. Inspeksi repo sebenarnya (Fase 0).

### 0.2 Aturan kerja
- **Jangan menebak.** Semua keputusan arsitektur penting sudah dibuat di bagian 2. Jangan tanya ulang hal yang sudah diputuskan. Tanyakan ke user hanya jika ada konflik nyata atau informasi yang tidak ada di dokumen ini.
- **Inspeksi dulu, baru kode.** Ikuti versi CodeIgniter, struktur folder, dependency, dan frontend stack yang SUDAH ada di repo. Jangan mengganti stack tanpa alasan kuat; catat alasannya di Decision Log (bagian 18).
- **Kerjakan satu fase pada satu waktu** (bagian 14). Setelah satu fase selesai: pastikan migrasi & test lulus, perbarui `.agents/context/PROJECT.md`, tulis ringkasan singkat ke user, lalu **berhenti**. Lanjut ke fase berikutnya hanya saat user meminta.
- **Jangan mengerjakan apa pun di luar MVP** (bagian 13) kecuali diminta eksplisit.
- Gunakan **migration** untuk semua perubahan skema. Jangan ubah skema manual.
- **Logika bisnis tidak boleh di controller atau view.** Gunakan Service/Library/Model.
- **Jangan pernah menaruh secret** (password, key, isi `.env`) di kode, dokumen, atau `PROJECT.md`.
- Bila repo bertentangan dengan dokumen ini, laporkan temuannya di akhir Fase 0 sebelum mengubah apa pun.

---

## 1. Ringkasan Produk

Stokpedia memungkinkan pemilik usaha mengelola banyak gudang, satu katalog produk terpusat, dan stok per gudang dalam satu platform. Setiap pemilik usaha adalah satu **tenant** yang terisolasi penuh dan diakses lewat **subdomain** sendiri (mis. `budi.stoq.test`, `sarah.stoq.test`).

### Tujuan
- Mengelola inventori banyak gudang dengan mudah.
- Katalog produk terpusat per tenant, stok dicatat terpisah per gudang.
- Riwayat transaksi stok akurat, dapat ditelusuri, dan tidak dapat dihapus diam-diam.
- Admin gudang hanya mengakses gudang yang ditugaskan.
- Fondasi SaaS multi-tenant yang aman dan siap dijual.

### Target pengguna
UMKM, toko, distributor kecil, dan bisnis dengan beberapa gudang di Indonesia. Antarmuka berbahasa Indonesia.

---

## 2. Keputusan Arsitektur (Sudah Final)

Perubahan pada tabel ini hanya boleh atas persetujuan user dan harus dicatat di Decision Log.

| # | Topik | Keputusan |
|---|---|---|
| D1 | Model multi-tenant | **Satu database, kolom `tenant_id` di semua tabel data bisnis** (row-level isolation). Bukan schema/database per tenant. |
| D2 | Entitas tenant | Tabel `tenants` menyimpan data bisnis, subdomain, status, plan. **Owner adalah user** dengan role `owner` yang terhubung ke tenant. (Berbeda dari PRD awal yang memakai tabel `owners`.) Satu tenant = tepat satu owner pada MVP. |
| D3 | Resolusi tenant | Dari **hostname request di server** lewat CI4 Filter. Tidak pernah dari parameter/body/header buatan client. |
| D4 | Domain | Super Admin di **host aplikasi utama** (mis. `app.<base_domain>`). Owner & Warehouse Admin di **subdomain tenant**. Cookie sesi **host-only** (tanpa atribut domain) agar tidak dibagi antar subdomain. |
| D5 | Unik email | Email unik **per tenant** `(tenant_id, email)`. Super Admin (tenant_id NULL) unik secara global, dijaga di service layer. |
| D6 | Tipe kuantitas | `DECIMAL(18,3)` di database. Setiap satuan (`units`) punya flag `allow_decimal`. Jika false, input desimal ditolak. |
| D7 | Ledger stok | Setiap perubahan stok = baris di `stock_transaction_items` dengan `qty_change` (bertanda), `qty_before`, `qty_after`. Saldo di `warehouse_stocks` dikunci dan diubah **dalam transaksi database yang sama**. |
| D8 | Tipe transaksi | `in`, `out`, `adjustment`, `reversal`. Transfer antar gudang **tidak** di MVP, tetapi skema tidak boleh menghalangi penambahannya. |
| D9 | Koreksi | Transaksi yang sudah posted **tidak boleh diubah/dihapus**. Koreksi lewat `reversal` atau `adjustment`. |
| D10 | Permission | Daftar permission key **tetap** (bagian 3.3), ditetapkan **per user** (berlaku di semua gudang yang ditugaskan). Akses gudang lewat tabel `warehouse_user_access`. |
| D11 | Akses Super Admin | Super Admin **tidak** melihat/mengubah data inventori tenant pada MVP; hanya data tenant & statistik agregat (jumlah gudang/user/produk). Tidak ada fitur impersonasi. |
| D12 | Billing | Tidak ada payment gateway di MVP, tetapi tabel `tenants` sudah punya `status`, `plan`, `trial_ends_at`, dan batas penggunaan yang ditegakkan aplikasi. |
| D13 | Waktu | Disimpan **UTC**, ditampilkan **Asia/Jakarta (WIB)**. |
| D14 | Bahasa | UI Bahasa Indonesia. Semua teks lewat file bahasa CI4 (`app/Language/id`) agar bisa ditambah bahasa lain. |
| D15 | Penghapusan | Tidak ada hard delete untuk data bisnis. Pakai `archived_at`. Produk/gudang yang masih punya stok > 0 tidak boleh diarsipkan. |
| D16 | ID | Primary key `BIGINT UNSIGNED AUTO_INCREMENT`. Keamanan dijaga oleh scoping tenant + otorisasi, bukan oleh ketidakterbacaan ID. |
| D17 | Database | MySQL/MariaDB dengan InnoDB. Jika repo memakai engine lain, laporkan di Fase 0. |
| D18 | Reset password | Email/SMTP **di luar MVP**. User dibuatkan password awal oleh Owner/Super Admin dan wajib menggantinya saat login pertama. Tersedia fitur "ubah password". |

---

## 3. Peran & Hak Akses

### 3.1 Super Admin
Mengelola platform. Tidak terikat tenant (`tenant_id` NULL).
- CRUD tenant (buat, lihat, ubah, aktifkan, tangguhkan).
- Membuat akun Owner saat membuat tenant.
- Mengatur plan & batas penggunaan tenant.
- Melihat statistik agregat platform.
- Reset password Owner (membuat password sementara baru).
- **Tidak** bisa melihat atau mengubah gudang, produk, stok, atau transaksi tenant (D11).

### 3.2 Owner
Pemilik dan admin utama satu tenant. Otomatis punya **semua** permission untuk **semua** gudang tenant-nya.
- Mengelola gudang, kategori, satuan, produk.
- Mengelola Warehouse Admin & penugasan gudang & permission.
- Mencatat stok masuk, stok keluar, penyesuaian, dan reversal.
- Melihat semua laporan, dashboard, dan activity log tenant.

### 3.3 Warehouse Admin
Dibuat oleh Owner. Hanya melihat/mengelola gudang yang ditugaskan.
Akses dasar (selalu ada untuk gudang yang ditugaskan): melihat info gudang dan melihat katalog produk.

| Permission key | Arti |
|---|---|
| `stock.view` | Melihat stok di gudang yang ditugaskan |
| `stock.in` | Mencatat stok masuk |
| `stock.out` | Mencatat stok keluar |
| `stock.adjust` | Mencatat penyesuaian/stok opname |
| `transaction.view` | Melihat riwayat transaksi gudang yang ditugaskan |
| `report.view` | Melihat laporan gudang yang ditugaskan |

Hanya Owner yang boleh: mengelola gudang/produk/kategori/satuan, mengelola user, dan **reversal** (`stock.reverse` tidak bisa didelegasikan di MVP).

### 3.4 Matriks ringkas

| Aksi | Super Admin | Owner | Warehouse Admin |
|---|:--:|:--:|:--:|
| Kelola tenant | ✅ | ❌ | ❌ |
| Kelola gudang/kategori/satuan/produk | ❌ | ✅ | ❌ |
| Kelola Warehouse Admin | ❌ | ✅ | ❌ |
| Lihat stok | ❌ | ✅ semua gudang | sesuai `stock.view` + gudang ditugaskan |
| Stok masuk / keluar / penyesuaian | ❌ | ✅ | sesuai permission + gudang ditugaskan |
| Reversal | ❌ | ✅ | ❌ |
| Laporan & dashboard | statistik platform | ✅ | sesuai `report.view` + gudang ditugaskan |

---

## 4. Resolusi Tenant & Routing

### 4.1 Aturan
- Konfigurasi di `.env`: `tenant.baseDomain` (mis. `stoq.test`) dan `tenant.appHost` (mis. `app.stoq.test`).
- Filter `TenantFilter` berjalan paling awal di semua request:
  1. Ambil host dari server, buang port, ubah ke huruf kecil.
  2. Jika host == `tenant.appHost` → konteks **platform** (hanya Super Admin).
  3. Jika host berakhiran `.` + `tenant.baseDomain` → ambil subdomain, cari di `tenants`.
  4. Subdomain tidak ditemukan → halaman 404 generik "Tenant tidak ditemukan".
  5. Tenant `suspended`/`inactive` → halaman "Akun ditangguhkan", login & semua aksi diblokir. Data tetap tersimpan.
  6. Simpan hasil di service `TenantContext` (read-only selama request).
- Seluruh akses data tenant **harus** memakai `TenantContext::id()`. Tidak ada kode yang membaca `tenant_id` dari input client.
- Pada setiap request terautentikasi, verifikasi `session.tenant_id == TenantContext::id()`. Jika tidak sama → logout paksa.
- Validasi `Host` terhadap pola yang diizinkan (cegah Host header injection). Perhatikan pengaturan `baseURL`/`allowedHostnames` CI4 untuk multi-host; sesuaikan dengan versi CI4 di repo.

### 4.2 Aturan subdomain
- Regex: `^[a-z0-9](?:[a-z0-9-]{1,28}[a-z0-9])$` (3–30 karakter, huruf kecil, angka, tanda hubung).
- Unik global.
- **Reserved** (tidak boleh dipakai tenant): `www, app, admin, api, mail, smtp, static, assets, cdn, staging, dev, test, demo, support, help, docs, blog, status`.

### 4.3 Development lokal
Gunakan `*.localhost` (mis. `budi.localhost:8080`) atau entri hosts. Dokumentasikan cara yang dipilih di `PROJECT.md`. Produksi membutuhkan **wildcard DNS** `*.domain` dan **wildcard SSL**; masukkan ke checklist deploy.

---

## 5. Model Data

Semua tabel data bisnis wajib punya `tenant_id` (NOT NULL, indexed). Gunakan migration. Charset `utf8mb4`.
Tabel induk yang direferensikan tabel lain **wajib punya unique index `(tenant_id, id)`** agar foreign key komposit dapat mencegah relasi lintas tenant.

### 5.1 `tenants`
`id`, `name`, `subdomain` (unique), `status` (`active|suspended|inactive`), `plan` (`trial|standard`), `trial_ends_at` NULL, `max_warehouses` NULL, `max_users` NULL, `max_products` NULL (NULL = tanpa batas), `created_at`, `updated_at`.

### 5.2 `users`
`id`, `tenant_id` NULL (NULL = Super Admin), `role` (`super_admin|owner|warehouse_admin`), `name`, `email`, `password_hash`, `must_change_password` (bool), `is_active`, `last_login_at` NULL, `created_by` NULL, `created_at`, `updated_at`.
- Unique `(tenant_id, email)`; unique `(tenant_id, id)`.
- Tepat satu `owner` per tenant (dijaga service).

### 5.3 `user_permissions`
`tenant_id`, `user_id`, `permission_key`. PK `(user_id, permission_key)`. FK komposit `(tenant_id, user_id)` → `users`.

### 5.4 `warehouses`
`id`, `tenant_id`, `code`, `name`, `address` NULL, `phone` NULL, `is_active`, `archived_at` NULL, `created_at`, `updated_at`.
- Unique `(tenant_id, code)`; unique `(tenant_id, id)`.

### 5.5 `warehouse_user_access`
`tenant_id`, `user_id`, `warehouse_id`. PK `(user_id, warehouse_id)`. FK komposit ke `users` dan `warehouses` memakai `(tenant_id, …)`.

### 5.6 `categories`
`id`, `tenant_id`, `name`, `archived_at` NULL, timestamps. Unique `(tenant_id, name)`; unique `(tenant_id, id)`. Datar (tanpa hierarki) pada MVP.

### 5.7 `units`
`id`, `tenant_id`, `name` (mis. pcs, box, kg), `allow_decimal` (bool), `archived_at` NULL, timestamps. Unique `(tenant_id, name)`; unique `(tenant_id, id)`.
Seeder default saat tenant dibuat: `pcs` (tanpa desimal), `box` (tanpa desimal), `pack` (tanpa desimal), `kg` (desimal), `liter` (desimal).

### 5.8 `products`
`id`, `tenant_id`, `sku`, `barcode` NULL, `name`, `description` NULL, `category_id` NULL, `unit_id`, `default_min_stock` DECIMAL(18,3) DEFAULT 0, `archived_at` NULL, timestamps.
- Unique `(tenant_id, sku)`; unique `(tenant_id, barcode)` bila tidak NULL; unique `(tenant_id, id)`.
- FK komposit ke `categories` dan `units`.
- Index pencarian pada `name`.

### 5.9 `warehouse_stocks`
`id`, `tenant_id`, `warehouse_id`, `product_id`, `quantity` DECIMAL(18,3) NOT NULL DEFAULT 0, `min_stock` DECIMAL(18,3) NOT NULL DEFAULT 0, `updated_at`.
- Unique `(tenant_id, warehouse_id, product_id)`.
- FK komposit ke `warehouses` dan `products`.
- `CHECK (quantity >= 0)` jika engine mendukung; **selalu** dijaga juga di service.
- Baris dibuat otomatis saat transaksi pertama atau saat Owner mengatur `min_stock`. `min_stock` awal diambil dari `products.default_min_stock`.

### 5.10 `stock_transactions` (header, append-only)
`id`, `tenant_id`, `transaction_no`, `type` (`in|out|adjustment|reversal`), `warehouse_id`, `status` (`posted|reversed`), `reason` NULL, `reference_no` NULL, `notes` NULL, `transaction_date` DATE, `reverses_transaction_id` NULL, `created_by`, `created_at`.
- Unique `(tenant_id, transaction_no)`; unique `(tenant_id, id)`.
- `reason` untuk `adjustment` wajib salah satu: `stock_opname|damaged|lost|correction|other`. Untuk `reversal` wajib berisi alasan koreksi (di `notes`).
- Satu-satunya kolom yang boleh berubah setelah posting: `status` (`posted` → `reversed`, hanya oleh proses reversal).

### 5.11 `stock_transaction_items`
`id`, `tenant_id`, `transaction_id`, `product_id`, `qty_change` DECIMAL(18,3) (≠ 0, bertanda: masuk +, keluar −), `qty_before`, `qty_after`, `line_notes` NULL.
- FK komposit ke `stock_transactions` dan `products`. Tidak pernah diubah/dihapus.

### 5.12 `tenant_counters`
`tenant_id`, `counter_key` (mis. `IN-202612`), `last_number`. PK `(tenant_id, counter_key)`. Dipakai membuat nomor transaksi berurutan dengan row lock.
Format nomor: `IN-YYYYMM-0001`, `OUT-…`, `ADJ-…`, `REV-…`.

### 5.13 `activity_logs` (append-only)
`id`, `tenant_id` NULL, `user_id` NULL, `action`, `entity_type`, `entity_id` NULL, `metadata` JSON NULL, `ip_address`, `user_agent`, `created_at`.
Catat minimal: login sukses/gagal, logout, ubah password, CRUD/arsip entitas master, ubah permission/penugasan, semua transaksi stok, perubahan status tenant. **Jangan** simpan password atau token di metadata.

---

## 6. Mesin Stok (Stock Engine)

Seluruh perubahan stok **hanya** boleh lewat `StockService`. Controller dan model lain dilarang mengubah `warehouse_stocks.quantity` langsung.

### 6.1 Algoritma posting (`in`, `out`, `adjustment`)
```
post(tenantId, userId, type, warehouseId, items[], meta):
  1. Otorisasi: user punya permission & akses ke warehouse (cek di service, bukan hanya di UI).
  2. Validasi: warehouse milik tenant & aktif; semua produk milik tenant & tidak diarsipkan;
     qty > 0 (in/out) atau counted_qty >= 0 (adjustment); desimal sesuai units.allow_decimal;
     transaction_date tidak di masa depan.
  3. Gabungkan baris produk duplikat; URUTKAN item berdasarkan product_id ASC (cegah deadlock).
  4. BEGIN TRANSACTION
     a. Ambil nomor transaksi dari tenant_counters (SELECT ... FOR UPDATE).
     b. Insert header stock_transactions.
     c. Untuk setiap item:
        - pastikan baris warehouse_stocks ada (INSERT IGNORE / ON DUPLICATE KEY).
        - SELECT quantity ... FOR UPDATE.
        - hitung qty_after. Jika qty_after < 0 → ROLLBACK, error menyebut nama produk & stok tersedia.
        - UPDATE warehouse_stocks SET quantity = qty_after.
        - Insert stock_transaction_items (qty_change, qty_before, qty_after).
     d. Insert activity_logs.
     COMMIT
  5. Jika terjadi deadlock/lock timeout: ulangi maksimal 3 kali, lalu tampilkan pesan ramah.
```

### 6.2 Aturan per tipe
- **in**: `qty_change = +qty`.
- **out**: `qty_change = −qty`; ditolak jika stok tidak cukup. Stok tidak boleh negatif dalam kondisi apa pun.
- **adjustment (stok opname)**: user mengisi **jumlah hasil hitung fisik** per produk; sistem menghitung selisih `qty_change = counted − qty_before` (dalam transaksi yang sama, setelah lock). Item dengan selisih 0 dilewati. Alasan wajib.
- **reversal**: hanya Owner. Membuat transaksi baru bertipe `reversal` dengan `qty_change` berlawanan untuk setiap item transaksi asal, `reverses_transaction_id` diisi, dan status transaksi asal menjadi `reversed`. Aturan:
  - Transaksi yang sudah `reversed` tidak bisa di-reversal lagi.
  - Transaksi bertipe `reversal` tidak bisa di-reversal.
  - Reversal ditolak (dengan pesan jelas) bila membuat stok negatif, mis. membatalkan stok masuk yang barangnya sudah keluar.
  - Alasan wajib.

### 6.3 Pencegahan ganda
- CSRF token wajib. Tombol submit dinonaktifkan setelah klik. Server menolak submit ulang dengan token form yang sama (token sekali pakai untuk form transaksi).

### 6.4 Tanggal transaksi
`transaction_date` adalah tanggal bisnis (boleh mundur, tidak boleh masa depan). `qty_before/qty_after` mengikuti **urutan posting** (id), bukan tanggal. Kartu stok diurutkan berdasarkan `id` transaksi.

### 6.5 Batas penggunaan
Sebelum membuat gudang, user, atau produk, cek batas tenant (`max_*`). Jika terlampaui, tolak dengan pesan "Batas paket tercapai".

---

## 7. Kebutuhan Fungsional per Modul

### 7.1 Autentikasi
- Login/logout, sesi, regenerate session ID saat login.
- Login per konteks: host aplikasi utama untuk Super Admin, subdomain untuk user tenant.
- Pesan error login **generik** (tidak membocorkan apakah email ada).
- Throttling login (mis. 5 percobaan/menit per IP+email) memakai Throttler CI4.
- Paksa ganti password bila `must_change_password = true`.
- Ubah password sendiri (butuh password lama). Kebijakan: minimal 8 karakter.
- Hash dengan `password_hash` (`PASSWORD_DEFAULT` atau argon2id).
- User/tenant nonaktif tidak bisa login.

### 7.2 Super Admin (host aplikasi utama)
- Dashboard: jumlah tenant (aktif/ditangguhkan), total user, total gudang, total produk (agregat saja).
- Tenant: daftar (cari, filter status, paginasi), buat (nama, subdomain, data Owner, plan, batas), ubah, aktifkan/tangguhkan, reset password Owner.
- Saat tenant dibuat: buat Owner, seed satuan default, catat activity log.

### 7.3 Pengaturan Owner
- Profil usaha (nama) dan akun. Subdomain **tidak bisa diubah** sendiri oleh Owner pada MVP (hanya Super Admin).

### 7.4 Gudang
- CRUD, arsip/aktifkan. Arsip ditolak bila masih ada stok > 0.
- Halaman detail gudang: info, ringkasan stok, transaksi terbaru, daftar admin yang ditugaskan.

### 7.5 Kategori & Satuan
- CRUD + arsip. Kategori/satuan yang dipakai produk aktif tidak boleh diarsipkan.

### 7.6 Produk
- CRUD + arsip. SKU unik per tenant, barcode opsional, kategori, satuan, minimum stok default.
- Pencarian (nama/SKU/barcode), filter (kategori, status arsip), paginasi, urut.
- Halaman detail produk: stok per gudang + total, riwayat pergerakan.
- Satuan produk tidak boleh diubah bila produk sudah pernah punya transaksi.
- Produk tidak diduplikasi per gudang; satu produk, banyak baris `warehouse_stocks`.

### 7.7 Inventori
- Stok per gudang (tabel produk × kuantitas, status stok).
- Stok semua gudang (matriks produk × gudang + total) khusus Owner.
- Status stok: **Tersedia** (qty > min), **Menipis** (0 < qty ≤ min_stock dan min_stock > 0), **Habis** (qty = 0).
- Owner dapat mengatur `min_stock` per produk per gudang.

### 7.8 Transaksi Stok
- Form stok masuk, stok keluar, penyesuaian (lihat bagian 6). Form menerima banyak item sekaligus.
- Pilihan gudang dibatasi gudang yang boleh diakses user.
- Daftar riwayat transaksi: filter tanggal, tipe, gudang, produk, pembuat; paginasi.
- Detail transaksi: header, item (sebelum/sesudah), pembuat, waktu, tautan ke transaksi reversal bila ada.
- Tombol reversal hanya untuk Owner dan hanya pada transaksi yang memenuhi syarat.
- **Tidak ada** tombol edit/hapus transaksi.

### 7.9 Manajemen Warehouse Admin (Owner)
- Buat akun (password awal + `must_change_password`), ubah data, nonaktifkan/aktifkan, reset password.
- Tugaskan satu atau lebih gudang; atur permission (checklist dari bagian 3.3).
- Perubahan penugasan/permission berlaku pada request berikutnya (cek dari database, bukan dari cache sesi yang usang).

### 7.10 Dashboard Owner & Warehouse Admin
Menghormati batas tenant dan hak akses. Warehouse Admin hanya melihat angka gudang yang ditugaskan.
- Total gudang, total produk aktif, total kuantitas, jumlah produk menipis, jumlah produk habis.
- Daftar produk menipis/habis (maks 10, tautan ke daftar lengkap).
- 10 transaksi terbaru.
- Ringkasan stok per gudang.
- Grafik sederhana pergerakan masuk vs keluar 30 hari (opsional jika sesuai stack).

### 7.11 Laporan (MVP)
Semua laporan: filter gudang/produk/tanggal, ekspor **CSV**, hormati hak akses.
1. **Stok saat ini** per gudang / semua gudang.
2. **Kartu stok** (stock card): per produk per gudang pada rentang tanggal, menampilkan saldo awal, masuk, keluar, saldo akhir dari ledger.
3. **Rekap pergerakan stok**: total masuk/keluar per produk pada rentang tanggal.
4. **Produk menipis/habis**.

### 7.12 Activity Log (Owner)
Daftar log tenant: filter tanggal, user, aksi. Hanya baca.

---

## 8. Rute (Acuan, boleh disesuaikan dengan konvensi repo)

**Platform (host aplikasi utama)**
`/login`, `/logout`, `/admin/dashboard`, `/admin/tenants`, `/admin/tenants/new`, `/admin/tenants/{id}`, `/admin/tenants/{id}/edit`, `/admin/tenants/{id}/status`, `/admin/tenants/{id}/reset-owner-password`

**Tenant (subdomain)**
`/login`, `/logout`, `/account/password`, `/dashboard`,
`/warehouses`, `/warehouses/{id}`, `/categories`, `/units`, `/products`, `/products/{id}`,
`/inventory`, `/inventory/warehouse/{id}`,
`/transactions`, `/transactions/{id}`, `/transactions/in/new`, `/transactions/out/new`, `/transactions/adjustment/new`, `/transactions/{id}/reverse`,
`/users`, `/users/{id}`, `/reports/stock`, `/reports/stock-card`, `/reports/movements`, `/reports/low-stock`, `/activity-logs`

Semua rute tulis memakai POST/PUT/DELETE + CSRF. Tidak ada aksi mengubah data lewat GET.

---

## 9. Arsitektur Kode

Ikuti konvensi CI4 dan struktur repo yang sudah ada. Pemisahan tanggung jawab yang diwajibkan:

- **Filters**: `TenantFilter` (resolusi tenant), `AuthFilter` (login + cek tenant sesi), `RoleFilter`, `PermissionFilter`.
- **Libraries/Services**: `TenantContext`, `StockService`, `PermissionService` (akses gudang & permission), `ActivityLogger`, `TenantProvisioningService` (buat tenant + owner + seed), `ReportService`.
- **Models**: semua model data bisnis mewarisi `TenantModel` (base class) yang **otomatis** menambahkan filter `tenant_id` pada find/update/delete dan mengisi `tenant_id` saat insert dari `TenantContext`. Model wajib mendefinisikan `$allowedFields` (cegah mass assignment). `tenant_id` tidak boleh ada di `$allowedFields` yang dapat diisi dari input.
- **Controllers**: tipis (validasi request → panggil service → render/redirect).
- **Views**: tanpa logika bisnis; escape semua output (`esc()`).
- **Validation**: aturan validasi di Config/Validation atau class khusus; validasi eksistensi relasi harus **tenant-scoped** (mis. `warehouse_id` harus milik tenant aktif, bukan sekadar `is_not_unique`).
- **Enum/konstanta** (role, tipe transaksi, permission key) di satu tempat.

---

## 10. Persyaratan Keamanan

- Isolasi tenant ditegakkan di **setiap** query data bisnis (lewat `TenantModel`). Query manual/Query Builder langsung wajib menyertakan `tenant_id`.
- Otorisasi di **server** untuk setiap aksi: role → permission → akses gudang → kepemilikan tenant objek. UI yang menyembunyikan tombol bukan kontrol keamanan.
- Lindungi dari IDOR: akses `/products/5` milik tenant lain harus menghasilkan 404 (bukan 403 yang membocorkan keberadaan).
- CSRF aktif global. Escape output. Validasi semua input. Parameterized query (Query Builder/Model).
- Cookie sesi: `HttpOnly`, `Secure` di produksi, `SameSite=Lax`, host-only.
- Header keamanan dasar: `X-Frame-Options`/`frame-ancestors`, `X-Content-Type-Options`, `Referrer-Policy`, dan CSP dasar jika memungkinkan.
- Paksa HTTPS di produksi.
- **Document root harus `public/`.** File `.env`, `app/`, `writable/`, `vendor/`, dan `docs/` tidak boleh dapat diakses lewat web. Sertakan verifikasi ini di checklist deploy.
- Mode produksi: `CI_ENVIRONMENT=production`, debug dimatikan, error tidak menampilkan detail.
- Seeder Super Admin membaca kredensial dari `.env` (`SUPERADMIN_EMAIL`, `SUPERADMIN_PASSWORD`); tidak boleh ada kredensial di kode. Seeder data demo hanya untuk environment development.
- Activity log tidak menyimpan data sensitif.

---

## 11. Persyaratan Non-Fungsional

- Paginasi default 20 baris (maks 100). Hindari N+1 query; beri index sesuai pola filter (`tenant_id` selalu bagian pertama index komposit).
- Semua tanggal tampil WIB; format angka sesuai locale Indonesia (pemisah ribuan titik, desimal koma) di tampilan, disimpan sebagai angka murni.
- Dokumentasikan strategi backup database harian di `PROJECT.md` (cukup rencana, bukan implementasi).
- Logging error ke `writable/logs` dengan level sesuai environment.
- Aksesibilitas: kontras minimal WCAG AA, label form, navigasi keyboard, status stok tidak bergantung warna saja.
- Responsif: Warehouse Admin kemungkinan memakai ponsel/tablet di gudang; form stok masuk/keluar harus nyaman di layar kecil.

---

## 12. Desain UI/UX

**Patokan visual utama: `DESIGN.md` di root project.** Aturan:
1. Baca `DESIGN.md` **seluruhnya sebelum menulis UI apa pun**. Ekstrak token (warna, tipografi, jarak, radius, bayangan, gaya komponen) ke variabel CSS/konfigurasi frontend yang dipakai repo.
2. **Adaptasikan** bahasa desainnya ke konteks manajemen gudang; jangan menyalin literal elemen merek/konten yang tidak relevan.
3. Bila `DESIGN.md` bertentangan dengan keterbacaan/aksesibilitas (mis. kontras kurang), prioritaskan aksesibilitas dan catat penyimpangan di Decision Log.
4. Gunakan stack frontend yang sudah ada di repo. Jika belum ada keputusan, pilih yang paling sederhana dan kompatibel dengan `DESIGN.md`, lalu catat di Decision Log.

### Prinsip
Dashboard SaaS yang bersih dan profesional, hierarki informasi jelas, minim dekorasi, efisien untuk kerja berulang.

### Komponen & pola wajib
- Layout aplikasi: sidebar/navigasi, header (nama tenant, user, logout), area konten. Menu disesuaikan role & permission.
- Tabel data: header tetap, filter bar, pencarian, paginasi, kolom kuantitas rata kanan, **empty state**, **loading state**.
- Badge status stok: Tersedia / Menipis / Habis (warna + teks/ikon).
- Form: validasi inline, pesan error jelas, input tidak hilang saat error, label jelas, tombol utama konsisten.
- Form transaksi multi-item: tambah/hapus baris, pencarian produk cepat (nama/SKU/barcode), tampilkan stok saat ini dan satuan di tiap baris, ringkasan sebelum submit.
- Konfirmasi untuk aksi berisiko (reversal, tangguhkan tenant, nonaktifkan user, arsip).
- Notifikasi sukses/error (flash message) konsisten.
- Halaman error: 403, 404, tenant ditangguhkan, tenant tidak ditemukan.
- Semua teks UI dalam Bahasa Indonesia lewat file bahasa.

---

## 13. Lingkup MVP

### Termasuk
1. Autentikasi & otorisasi (role, permission, akses gudang).
2. Super Admin: manajemen tenant.
3. Resolusi tenant & isolasi data.
4. Gudang, kategori, satuan, produk.
5. Stok per gudang & minimum stok.
6. Stok masuk, keluar, penyesuaian, reversal.
7. Riwayat transaksi & kartu stok.
8. Manajemen Warehouse Admin.
9. Dashboard & laporan dasar (ekspor CSV).
10. Activity log.

### Di luar MVP (jangan dikerjakan kecuali disetujui)
POS, penjualan & invoicing, manajemen pelanggan/pemasok, integrasi marketplace, forecasting AI, payment gateway & billing otomatis, akuntansi, procurement kompleks, harga/biaya produk, upload gambar produk, impor massal Excel, email/SMTP & reset password via email, impersonasi Super Admin, API publik, notifikasi push/email.

### Rencana lanjutan (skema jangan menghalangi)
Transfer antar gudang, batch/lot & tanggal kedaluwarsa, supplier, barcode scanning, billing langganan, impor CSV produk.

---

## 14. Fase Implementasi

Kerjakan **berurutan, satu fase per instruksi user**. Setiap fase selesai bila semua "Selesai bila" terpenuhi.

### Fase 0 — Inspeksi repo (tanpa mengubah kode)
- Periksa versi CI4, PHP, struktur folder, dependency (`composer.json`), frontend stack, konfigurasi DB, auth yang sudah ada, serta isi `DESIGN.md`.
- Bandingkan dengan dokumen ini; daftar semua perbedaan/risiko.
- Tulis temuan ke `.agents/context/PROJECT.md` (stack, cara menjalankan, struktur, strategi dev lokal untuk subdomain).
- **Selesai bila:** laporan temuan ada, `PROJECT.md` terisi, tidak ada perubahan kode.

### Fase 1 — Fondasi
- Konfigurasi env tenant, migrasi tabel inti (`tenants`, `users`, `user_permissions`, `activity_logs`, `tenant_counters`), `TenantContext`, `TenantFilter`, `TenantModel`, `AuthFilter`, login/logout, ganti password, throttling, halaman error, seeder Super Admin dari `.env`, layout dasar sesuai `DESIGN.md`.
- **Selesai bila:** Super Admin dapat login di host aplikasi; subdomain tidak dikenal → 404; tenant ditangguhkan → diblokir; test resolusi tenant & login lulus.

### Fase 2 — Super Admin & Tenant
- CRUD tenant, provisioning Owner + seed satuan default, aktif/tangguhkan, reset password Owner, dashboard platform.
- **Selesai bila:** tenant baru dapat dibuat lalu Owner login di subdomainnya (dan dipaksa ganti password); batas plan tersimpan.

### Fase 3 — Katalog & Gudang (Owner)
- Migrasi `warehouses`, `categories`, `units`, `products`, `warehouse_stocks`; CRUD + arsip + pencarian/filter; penegakan batas tenant; FK komposit.
- **Selesai bila:** Owner mengelola semua master data; data tenant A tidak terlihat/terakses oleh tenant B (diuji, termasuk akses ID langsung).

### Fase 4 — Warehouse Admin & Permission
- Migrasi `warehouse_user_access`; CRUD Warehouse Admin, penugasan gudang, checklist permission, `PermissionService`, `RoleFilter`/`PermissionFilter`, menu dinamis.
- **Selesai bila:** Warehouse Admin hanya melihat gudang tertugas dan hanya bisa aksi sesuai permission (diuji di server).

### Fase 5 — Mesin Stok & Transaksi
- Migrasi `stock_transactions`, `stock_transaction_items`; `StockService` (in/out/adjustment/reversal) sesuai bagian 6; form multi-item; riwayat & detail transaksi; penomoran.
- **Selesai bila:** stok tidak pernah negatif; setiap perubahan punya ledger; reversal berfungsi dengan aturannya; test stok & reversal lulus; uji concurrency manual dilakukan dan dicatat.

### Fase 6 — Dashboard, Inventori & Laporan
- Halaman inventori (per gudang, semua gudang), status stok, dashboard Owner/Warehouse Admin, 4 laporan + ekspor CSV, activity log viewer.
- **Selesai bila:** angka dashboard/laporan cocok dengan ledger dan menghormati hak akses/tenant.

### Fase 7 — Pengerasan & Rilis
- Review keamanan menyeluruh (bagian 10), audit query tanpa `tenant_id`, pengecekan N+1/index, polish UI/responsif/aksesibilitas, seeder demo (dev), checklist deploy (wildcard DNS/SSL, docroot, env produksi, backup), dokumentasi `README`.
- **Selesai bila:** semua kriteria penerimaan (bagian 16) terpenuhi.

---

## 15. Pengujian

Gunakan PHPUnit/CI4 test tooling yang ada.
- **Isolasi tenant:** user tenant A tidak dapat membaca/mengubah gudang, produk, stok, transaksi, user tenant B lewat ID langsung di semua modul; relasi lintas tenant ditolak (validasi + FK komposit).
- **Resolusi tenant:** host tak dikenal, reserved, ditangguhkan, session dari tenant lain.
- **Otorisasi:** matriks bagian 3.4, termasuk Warehouse Admin di gudang yang tidak ditugaskan dan tanpa permission.
- **Stok:** in/out/adjustment benar; out melebihi stok ditolak; stok tidak pernah negatif; produk duplikat dalam satu transaksi digabung; desimal ditolak pada satuan tanpa desimal; reversal (sukses, ganda, dari reversal, bikin negatif); atomik (gagal di item ke-2 → tidak ada perubahan sama sekali).
- **Concurrency:** minimal satu uji manual terdokumentasi (mis. dua request paralel stok keluar pada stok yang hanya cukup untuk satu) yang membuktikan hanya satu berhasil.
- **Batas plan** dan **arsip** (gudang/produk bersaldo tidak boleh diarsipkan).

---

## 16. Kriteria Penerimaan MVP

- Beberapa tenant beroperasi mandiri; data tidak bocor antar tenant.
- Tiap tenant mengelola banyak gudang; produk dibagi antar gudang dalam tenant yang sama.
- Stok independen per gudang dan tidak pernah negatif.
- Transaksi masuk/keluar/penyesuaian/reversal akurat dan dapat diaudit (ledger + activity log).
- Warehouse Admin hanya mengakses gudang & aksi yang diizinkan.
- Super Admin mengelola tenant tanpa akses ke data inventori tenant.
- Dashboard dan laporan sesuai ledger dan hak akses; CSV dapat diekspor.
- UI konsisten dengan `DESIGN.md`, berbahasa Indonesia, responsif.
- Semua test di bagian 15 lulus; checklist deploy terisi.

---

## 17. Glosarium

- **Tenant**: satu bisnis pelanggan (Owner) beserta seluruh datanya yang terisolasi.
- **Ledger**: catatan perubahan stok yang tidak dapat diubah (`stock_transaction_items`).
- **Reversal**: transaksi pembatalan yang menetralkan transaksi sebelumnya tanpa menghapusnya.
- **Adjustment / stok opname**: penyesuaian stok sistem terhadap hasil hitung fisik.
- **Kartu stok**: riwayat mutasi dan saldo satu produk di satu gudang.

---

## 18. Decision Log (diisi agen & user)

| Tanggal | Keputusan / Penyimpangan | Alasan | Disetujui user? |
|---|---|---|---|
| 2026-12-03 | Perubahan D11: Tambah fitur **Impersonate** untuk Super Admin masuk ke POV Owner tenant aktif (`ImpersonateController`, `Admin\TenantController::impersonate`) dengan token satu kali pakai, banner mode impersonate, dan audit log `auth.impersonate_start` / `auth.impersonate_exit`. | Super Admin perlu melihat langsung kondisi & permasalahan di akun klien. | Ya |

## 19. Pertanyaan Terbuka (isi sebelum/selama Fase 0)

- Nama domain produksi & domain dev (`tenant.baseDomain`): ____
- Konfirmasi database: MySQL/MariaDB? ____
- Stack frontend yang dipakai/diinginkan: ____
- Nama plan & batas default (`trial`, `standard`): ____
