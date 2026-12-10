# Stokpedia — SaaS Manajemen Gudang & Inventori Multi-Tenant

Stokpedia adalah platform SaaS manajemen gudang dan inventori multi-tenant berbasis **CodeIgniter 4** dan **MySQL 8 (InnoDB)**. Setiap bisnis (tenant) berjalan di subdomain terisolasi dengan katalog produk terpusat, saldo stok independen per gudang, ledger transaksi append-only, serta kontrol akses granular untuk Admin Gudang.

## Stack Teknologi
- **Backend**: PHP 8.3 (Apache), CodeIgniter v4.7.6
- **Database**: MySQL 8.4 (InnoDB, `utf8mb4_unicode_ci`)
- **Environment**: Docker Desktop (`compose.yaml`, `Dockerfile`)
- **Testing**: PHPUnit 10.5 (`tests/feature/`)

## Menjalankan di Lokal (Docker)

1. Pastikan **Docker Desktop** berjalan, lalu nyalakan stack:
   ```bash
   docker compose up -d --build
   ```
2. Salin `env` ke `.env` (jika belum ada) dan lengkapi kredensial database, `tenant.baseDomain`, `tenant.appHost`, serta `SUPERADMIN_EMAIL` / `SUPERADMIN_PASSWORD`.
3. Jalankan migrasi & seeder:
   ```bash
   docker compose exec app php spark migrate
   docker compose exec app php spark db:seed SuperAdminSeeder
   # Opsional (khusus development): isi data demo tenant budi & sarah
   docker compose exec app php spark db:seed DemoSeeder
   ```
4. Akses di browser:
   - **Landing Page**: `http://localhost:5000/`
   - **Super Admin (Platform)**: `http://app.localhost:5000/login` (kredensial dari `.env`)
   - **Demo Tenant Budi** (setelah `DemoSeeder`): `http://budi.localhost:5000/login`
     - Owner: `owner@budi.test` / `DemoPass123!`
     - Admin Gudang Cabang: `admin@budi.test` / `DemoPass123!`
   - **Demo Tenant Sarah**: `http://sarah.localhost:5000/login` (`owner@sarah.test` / `DemoPass123!`)

## Menjalankan Pengujian

```bash
docker compose exec app php vendor/bin/phpunit --no-coverage
```

## Checklist Deploy Produksi

- [ ] **Wildcard DNS**: Arahkan `domainanda.com`, `app.domainanda.com`, dan `*.domainanda.com` ke server aplikasi.
- [ ] **Wildcard SSL/TLS**: Pasang sertifikat wildcard `*.domainanda.com` + `domainanda.com`, dan paksa HTTPS di web server/reverse proxy.
- [ ] **Document Root**: Pastikan web server mengarah ke direktori `public/`. Verifikasi bahwa `/.env`, `/app/`, `/writable/`, `/vendor/`, dan `/docs/` mengembalikan `404` atau `403`.
- [ ] **Environment Produksi**: Set `CI_ENVIRONMENT = production`, `tenant.baseDomain`, `tenant.appHost`, dan kredensial `SUPERADMIN_*` yang kuat di `.env`.
- [ ] **Cookie & HTTPS**: `App::$forceGlobalSecureRequests` dan `Cookie::$secure` otomatis aktif saat `CI_ENVIRONMENT = production`; `Cookie::$domain` tetap kosong (host-only per subdomain).
- [ ] **Migrasi & Seeder**: Jalankan `php spark migrate` dan `php spark db:seed SuperAdminSeeder` (JANGAN jalankan `DemoSeeder` di produksi).
- [ ] **Backup Database Harian**: Jadwalkan `mysqldump --single-transaction --routines --triggers` terkompresi harian ke penyimpanan di luar server aplikasi dengan retensi rotasi (mis. 7 harian, 4 mingguan).
