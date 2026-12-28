<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Agenstok — Banyak Gudang, Satu Kendali</title>
    <meta name="description" content="Agenstok adalah platform manajemen gudang dan inventori multi-owner dengan Agen AI proaktif: satu katalog terpusat, saldo stok per gudang, ledger mutasi permanen, dan asisten WhatsApp.">
    <?= $this->include('partials/_pwa_head') ?>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:ital,wght@0,400;0,500;0,600;0,700;1,400&family=Montserrat:wght@600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/assets/css/stoq.css">
    <link rel="stylesheet" href="/assets/css/landing.css">
</head>
<body class="landing-light">

<header class="site-nav">
    <a href="#beranda" class="site-brand" aria-label="Agenstok — Beranda">
        <img src="/assets/icons/logo-agenstok.svg" alt="" width="30" height="30" aria-hidden="true">
        <span class="site-brand-word">Agenstok</span>
    </a>

    <nav class="site-nav-links" aria-label="Navigasi utama">
        <a href="#beranda">Beranda</a>
        <a href="#usaha">Usaha</a>
        <a href="#fitur">Fitur</a>
        <a href="#agen-ai">Agen AI</a>
        <a href="#paket">Paket</a>
        <a href="/docs">Dokumentasi</a>
    </nav>

    <a href="<?= esc($platformLoginUrl) ?>" class="nav-cta">Masuk</a>
</header>

<main>

    <!-- Hero -->
    <section id="beranda" class="hero">
        <div class="landing-container">
            <h1 class="hero-title">
                Banyak Gudang,<br>
                <span class="hl">Satu</span> Kendali.
            </h1>

            <div class="hero-stage" role="img" aria-label="Tiga tampilan aplikasi Agenstok di ponsel: ringkasan dashboard, riwayat transaksi, dan inventori stok.">
                <img class="hero-ellipse" src="/assets/img/landing/hero-ellipse.png" alt="" aria-hidden="true" width="1574" height="958">
                <picture>
                    <source type="image/webp" srcset="/assets/img/landing/hero-phone-left.webp">
                    <img class="hero-phone hero-phone--left" src="/assets/img/landing/hero-phone-left.png" alt="" aria-hidden="true" width="592" height="938">
                </picture>
                <picture>
                    <source type="image/webp" srcset="/assets/img/landing/hero-phone-center.webp">
                    <img class="hero-phone hero-phone--center" src="/assets/img/landing/hero-phone-center.png" alt="" aria-hidden="true" width="468" height="896" fetchpriority="high">
                </picture>
                <picture>
                    <source type="image/webp" srcset="/assets/img/landing/hero-phone-right.webp">
                    <img class="hero-phone hero-phone--right" src="/assets/img/landing/hero-phone-right.png" alt="" aria-hidden="true" width="572" height="933">
                </picture>
            </div>
        </div>
    </section>

    <!-- Satu sistem untuk berbagai bisnis -->
    <section id="usaha" class="section section-usaha">
        <div class="landing-container">
            <h2 class="section-title section-title--center">
                Satu <span class="hl">sistem</span> untuk<br>
                berbagai bisnis
            </h2>

            <div class="biz-grid">
                <article class="biz-card">
                    <div class="biz-folder biz-folder--lime">
                        <p class="biz-label">Ritel &amp; Toko</p>
                        <h3 class="biz-title">Toko Multi Cabang</h3>
                    </div>
                    <p class="biz-desc">Pantau saldo barang di Gudang Pusat dan etalase cabang secara terpisah lewat matriks stok tanpa perlu duplikasi SKU.</p>
                </article>

                <article class="biz-card">
                    <div class="biz-folder biz-folder--blue">
                        <p class="biz-label">Distributor</p>
                        <h3 class="biz-title">Grosir &amp; Logistik</h3>
                    </div>
                    <p class="biz-desc">Catat barang masuk dan keluar banyak item sekaligus. Satuan mendukung desimal (kg, liter) maupun bulat (pcs, dus).</p>
                </article>

                <article class="biz-card">
                    <div class="biz-folder biz-folder--violet">
                        <p class="biz-label">UMKM &amp; Produksi</p>
                        <h3 class="biz-title">Stok Bahan Baku</h3>
                    </div>
                    <p class="biz-desc">Atur batas minimum stok per produk per gudang agar status Tersedia, Menipis, dan Habis langsung terlihat di dashboard.</p>
                </article>

                <article class="biz-card">
                    <div class="biz-folder biz-folder--amber">
                        <p class="biz-label">Tim Lapangan</p>
                        <h3 class="biz-title">Operasional Terdelegasi</h3>
                    </div>
                    <p class="biz-desc">Tugaskan Admin Gudang khusus untuk lokasi tertentu dengan kontrol 6 izin aksi agar data gudang lain tetap terjaga.</p>
                </article>
            </div>
        </div>
    </section>

    <!-- Subdomain -->
    <section id="subdomain" class="section section-subdomain">
        <img class="subdomain-swoosh" src="/assets/img/landing/swoosh.svg" alt="" aria-hidden="true">

        <div class="landing-container">
            <div class="subdomain-head">
                <h2 class="section-title">
                    <span class="hl">Subdomain</span> untuk<br>
                    setiap bisnis
                </h2>
                <p class="section-sub">Setiap owner atau usaha memiliki subdomain khusus untuk identitas bisnisnya sendiri.</p>
            </div>

            <div class="browser-bleed">
                <div class="browser" role="img" aria-label="Contoh alamat subdomain bisnis: https://bisniskamu.<?= esc($baseDomain) ?>">
                    <div class="browser-dots" aria-hidden="true">
                        <span class="dot dot--red"></span>
                        <span class="dot dot--yellow"></span>
                        <span class="dot dot--green"></span>
                    </div>

                    <div class="browser-urlbar">
                        <span class="url-proto">https://</span><span class="url-highlight"><span class="url-word" id="urlWord">bisniskamu</span><img class="browser-cursor" id="urlCursor" src="/assets/img/landing/cursor.svg" alt="" aria-hidden="true"></span><span class="url-rest">.agenstok.com</span>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Fitur (scroll-pinned) -->
    <section id="fitur" class="section-features">
        <div class="features-track" id="featuresTrack">
            <div class="features-sticky">
                <div class="landing-container features-grid">
                    <div class="features-copy">
                        <div class="features-slides">
                            <article class="feature-slide is-active">
                                <h2 class="section-title">
                                    <span class="hl">Dashboard</span><br>
                                    Overview
                                </h2>
                                <p class="section-sub">Halaman utama dashboard owner untuk melihat ringkasan data gudang.</p>
                            </article>

                            <article class="feature-slide">
                                <h2 class="section-title">
                                    <span class="hl">Inventori</span> Stok
                                </h2>
                                <p class="section-sub">Melihat informasi stok dan gudang.</p>
                            </article>

                            <article class="feature-slide">
                                <h2 class="section-title">
                                    <span class="hl">Transaksi</span> Stok
                                </h2>
                                <p class="section-sub">Halaman transaksi stok keluar dan masuk barang.</p>
                            </article>

                            <article class="feature-slide">
                                <h2 class="section-title">
                                    <span class="hl">Admin</span> Gudang
                                </h2>
                                <p class="section-sub">Tugaskan admin khusus untuk mengelola gudang.</p>
                            </article>
                        </div>

                        <div class="feature-dots" aria-label="Pilih fitur Agenstok">
                            <button type="button" class="feature-dot is-active" aria-label="Dashboard Overview" aria-current="true" data-feature="0"></button>
                            <button type="button" class="feature-dot" aria-label="Inventori Stok" data-feature="1"></button>
                            <button type="button" class="feature-dot" aria-label="Transaksi Stok" data-feature="2"></button>
                            <button type="button" class="feature-dot" aria-label="Admin Gudang" data-feature="3"></button>
                        </div>
                    </div>

                    <div class="features-stage">
                        <img class="feature-blob" src="/assets/img/landing/feature-blob.svg" alt="" aria-hidden="true" width="1407" height="1275">
                        <div class="features-phones">
                            <picture>
                                <source type="image/webp" srcset="/assets/img/landing/feature-dashboard.webp">
                                <img class="feature-phone" src="/assets/img/landing/feature-dashboard.png" alt="Dashboard overview Agenstok di ponsel" width="630" height="1284" data-rank="0" loading="lazy">
                            </picture>
                            <picture>
                                <source type="image/webp" srcset="/assets/img/landing/feature-inventori.webp">
                                <img class="feature-phone" src="/assets/img/landing/feature-inventori.png" alt="Informasi inventori stok dan gudang di ponsel" width="630" height="1279" data-rank="1" loading="lazy">
                            </picture>
                            <picture>
                                <source type="image/webp" srcset="/assets/img/landing/feature-transaksi.webp">
                                <img class="feature-phone" src="/assets/img/landing/feature-transaksi.png" alt="Riwayat transaksi stok keluar dan masuk barang di ponsel" width="630" height="1278" data-rank="2" loading="lazy">
                            </picture>
                            <picture>
                                <source type="image/webp" srcset="/assets/img/landing/feature-admin.webp">
                                <img class="feature-phone" src="/assets/img/landing/feature-admin.png" alt="Pengelolaan admin gudang di ponsel" width="630" height="1279" data-rank="3" loading="lazy">
                            </picture>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Agen AI di WhatsApp (full-page alternating bubbles) -->
    <section id="agen-ai" class="section section-wa-flow">
        <div class="wa-wallpaper" aria-hidden="true"></div>
        <div class="landing-container wa-flow-inner">
            <h2 class="section-title section-title--center">
                Agen AI di <span class="hl">WhatsApp</span>
            </h2>

            <?php $waTicks = '<svg class="wa-ticks" viewBox="0 0 18 11" width="16" height="10" aria-hidden="true"><path d="M1 5.8L4.3 9.1L11.2 1.8" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/><path d="M5.8 5.8L9.1 9.1L16 1.8" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>'; ?>

            <div class="wa-flow" id="waFlow" aria-label="Simulasi percakapan WhatsApp dengan Agen AI Agenstok">
                <div class="wa-item wa-item--out" data-wa-reveal>
                    <div class="wa-msg-row">
                        <code class="wa-cmd">HUBUNGKAN 739204</code>
                        <span class="wa-meta">08.12 <?= $waTicks ?></span>
                    </div>
                </div>

                <div class="wa-item wa-item--in" data-wa-reveal>
                    <strong>Nomor terverifikasi</strong>
                    <div class="wa-msg-row">
                        <p>Admin Gudang · Gudang Barat</p>
                        <span class="wa-meta">08.12</span>
                    </div>
                </div>

                <div class="wa-item wa-item--out" data-wa-reveal>
                    <div class="wa-msg-row">
                        <p>Cek stok gula aren di Gudang Barat</p>
                        <span class="wa-meta">08.13 <?= $waTicks ?></span>
                    </div>
                </div>

                <div class="wa-item wa-item--in" data-wa-reveal>
                    <div class="wa-voice" aria-hidden="true">
                        <span class="wa-play">▶</span>
                        <span class="wa-wave"><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i></span>
                        <span class="wa-dur">0.05</span>
                    </div>
                    <div class="wa-msg-row">
                        <p>Stok <strong>Gula Aren</strong> saat ini <strong>18,5 kg</strong> (Tersedia)</p>
                        <span class="wa-meta">08.13</span>
                    </div>
                </div>

                <div class="wa-item wa-item--out" data-wa-reveal>
                    <div class="wa-attachment">
                        <span class="wa-att-icon" aria-hidden="true">IMG</span>
                        <span class="wa-att-meta">
                            <strong>nota-supplier.jpg</strong>
                            <span>Catat ke Gudang Barat</span>
                        </span>
                    </div>
                    <span class="wa-meta wa-meta--solo">08.14 <?= $waTicks ?></span>
                </div>

                <div class="wa-item wa-item--in" data-wa-reveal>
                    <strong>Draf #4821 siap</strong>
                    <div class="wa-msg-row">
                        <p>Kopi Robusta <strong>+15 kg</strong> · Susu UHT <strong>+12 karton</strong></p>
                        <span class="wa-meta">08.14</span>
                    </div>
                </div>

                <div class="wa-item wa-item--out" data-wa-reveal>
                    <div class="wa-msg-row">
                        <code class="wa-cmd">YA</code>
                        <span class="wa-meta">08.15 <?= $waTicks ?></span>
                    </div>
                </div>

                <div class="wa-item wa-item--in" data-wa-reveal>
                    <strong>✓ Tercatat ke ledger</strong>
                    <div class="wa-msg-row">
                        <p>Stok masuk #4821 tersimpan di Gudang Barat</p>
                        <span class="wa-meta">08.15</span>
                    </div>
                </div>

                <div class="wa-item wa-item--out" data-wa-reveal>
                    <div class="wa-msg-row">
                        <p>Buatkan rekap transaksi bulan ini dalam PDF dan Excel</p>
                        <span class="wa-meta">08.16 <?= $waTicks ?></span>
                    </div>
                </div>

                <div class="wa-item wa-item--in" data-wa-reveal>
                    <div class="wa-file-list">
                        <div class="wa-file wa-file--pdf">
                            <span class="wa-file-badge">PDF</span>
                            <span>rekap-transaksi-des.pdf</span>
                        </div>
                        <div class="wa-file wa-file--xls">
                            <span class="wa-file-badge">XLSX</span>
                            <span>data-transaksi-des.xlsx</span>
                        </div>
                    </div>
                    <span class="wa-meta wa-meta--solo">08.16</span>
                </div>
            </div>
        </div>
    </section>

    <!-- Kantor AI 3D (scroll-driven sky-to-office camera tour) -->
    <section id="kantor-ai" class="section-office-tour" aria-label="Tur 3D Kantor Agen AI Agenstok">
        <div class="office-tour-track" id="officeTourTrack">
            <div class="office-tour-sticky">
                <div class="office-tour-wrap" id="landingOfficeWrap">
                    <canvas id="landingOfficeCanvas" class="office-tour-canvas" aria-label="Visualisasi 3D markas dan gudang Agen AI"></canvas>
                    <div class="office-tour-sky" id="officeTourSky" aria-hidden="true"></div>
                    <div class="office-tour-loading" id="landingOfficeLoading" role="status">Menyiapkan Kantor AI 3D…</div>
                    <div class="office-tour-fallback" id="landingOfficeFallback" hidden>
                        Perangkat ini belum mendukung WebGL untuk tampilan 3D Kantor AI.
                    </div>
                </div>

                <div class="office-tour-overlay">
                    <div class="office-tour-caps" aria-live="polite">
                        <div class="office-tour-cap is-active">
                            <h2 class="office-tour-title">Masuk ke <span class="hl">Kantor AI</span></h2>
                            <p class="office-tour-sub">Di balik layar, ada tim agen yang terus bekerja.</p>
                        </div>
                        <div class="office-tour-cap">
                            <h2 class="office-tour-title">Satu markas,<br><span class="hl">semua gudang</span></h2>
                            <p class="office-tour-sub">Pantau kondisi stok dan aktivitas dalam satu ruang.</p>
                        </div>
                        <div class="office-tour-cap">
                            <h2 class="office-tour-title">Ruang kerja <span class="hl">agen</span></h2>
                            <p class="office-tour-sub">Menyiapkan draf restock, audit, dan laporan otomatis.</p>
                        </div>
                        <div class="office-tour-cap">
                            <h2 class="office-tour-title">Area <span class="hl">gudang</span></h2>
                            <p class="office-tour-sub">Setiap perubahan stok tetap menunggu persetujuan Anda.</p>
                        </div>
                    </div>

                    <div class="office-tour-dots" aria-label="Pilih sudut kamera Kantor AI">
                        <button type="button" class="office-tour-dot is-active" aria-label="Langit" aria-current="true" data-office-step="0"></button>
                        <button type="button" class="office-tour-dot" aria-label="Overview markas" data-office-step="1"></button>
                        <button type="button" class="office-tour-dot" aria-label="Ruang kerja agen" data-office-step="2"></button>
                        <button type="button" class="office-tour-dot" aria-label="Area gudang" data-office-step="3"></button>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Paket -->
    <section id="paket" class="section section-paket">
        <div class="landing-container">
            <h2 class="section-title section-title--center">
                Pilih <span class="hl">paket</span> untuk<br>
                bisnis Anda
            </h2>

            <div class="plan-grid">
                <article class="plan plan--trial">
                    <p class="plan-label">Trial</p>
                    <h3 class="plan-name">Uji Coba</h3>
                    <ul class="plan-list">
                        <li>Subdomain owner terisolasi</li>
                        <li>Katalog terpusat &amp; ledger stok</li>
                        <li>Asisten AI berbasis draf konfirmasi</li>
                        <li>Kuota gudang, user &amp; laporan terukur</li>
                    </ul>
                    <a href="<?= esc($platformLoginUrl) ?>" class="plan-btn plan-btn--outline">Gratis 7 Hari</a>
                </article>

                <article class="plan plan--standard">
                    <p class="plan-label">Standard</p>
                    <h3 class="plan-name">Produksi</h3>
                    <ul class="plan-list">
                        <li>Semua fitur paket Trial</li>
                        <li>Rapat Agen proaktif &amp; Inbox Persetujuan</li>
                        <li>WhatsApp Agen (nota, voice note &amp; PO)</li>
                        <li>Opsi API key Gemini platform / sendiri</li>
                    </ul>
                    <a href="<?= esc($platformLoginUrl) ?>" class="plan-btn plan-btn--dark">Rp 249.000 / bln</a>
                </article>
            </div>
        </div>
    </section>

    <!-- Agenstok di semua perangkat -->
    <section id="perangkat" class="section section-devices">
        <div class="landing-container">
            <div class="devices-head">
                <h2 class="section-title section-title--center">Agenstok di semua perangkat.</h2>
                <p class="section-sub section-sub--center">Data yang sama, tampilan yang menyesuaikan. Kelola gudang dari laptop di kantor maupun ponsel saat mengecek stok di lapangan.</p>
            </div>

            <div class="devices-stage">
                <div class="device-phone">
                    <picture>
                        <source type="image/webp" srcset="/assets/img/landing/showcase-phone.webp">
                        <img src="/assets/img/landing/showcase-phone.png"
                             alt="Dashboard owner Agenstok di layar ponsel."
                             width="520" height="1049" loading="lazy">
                    </picture>
                </div>
                <div class="device-laptop">
                    <picture>
                        <source type="image/webp" srcset="/assets/img/landing/showcase-laptop.webp">
                        <img src="/assets/img/landing/showcase-laptop.png"
                             alt="Dashboard owner Agenstok di layar laptop dengan menu inventori, transaksi, laporan, dan gudang."
                             width="1600" height="849" loading="lazy">
                    </picture>
                </div>
            </div>
        </div>
    </section>

    <!-- Blog & panduan -->
    <section id="blog" class="section section-blog">
        <div class="landing-container">
            <div style="display:flex;justify-content:space-between;align-items:flex-end;gap:16px;flex-wrap:wrap;margin-bottom:8px;">
                <div>
                    <h2 class="section-title" style="margin-bottom:8px;">Dokumentasi &amp; panduan layanan.</h2>
                    <p class="section-sub" style="margin-bottom:0;">Tutorial lengkap seputar manajemen inventori multi-gudang, audit ledger, dan kontrol akses tim operasional.</p>
                </div>
                <a href="/docs" class="blog-read-btn" style="text-decoration:none;display:inline-flex;align-items:center;gap:6px;white-space:nowrap;">Semua Dokumentasi →</a>
            </div>

            <div class="blog-grid">
                <?php if (! empty($landingArticles)): ?>
                    <?php foreach ($landingArticles as $art): ?>
                        <article class="blog-card">
                            <div>
                                <?php if (! empty($art['cover_image'])): ?>
                                    <a href="/docs/<?= esc($art['slug']) ?>" style="display:block;margin:-24px -24px 18px;overflow:hidden;border-radius:20px 20px 0 0;">
                                        <img src="<?= esc($art['cover_image']) ?>" alt="<?= esc($art['title']) ?>" style="width:100%;aspect-ratio:16/9;object-fit:cover;display:block;" loading="lazy">
                                    </a>
                                <?php endif; ?>
                                <div class="blog-meta">
                                    <span class="blog-cat"><?= esc($art['category_name'] ?? 'Panduan') ?></span>
                                    <span><?= esc((string) ($art['reading_minutes'] ?? 1)) ?> menit baca</span>
                                </div>
                                <h3><?= esc($art['title']) ?></h3>
                                <p><?= esc($art['excerpt'] ?? '') ?></p>
                            </div>
                            <a href="/docs/<?= esc($art['slug']) ?>" class="blog-read-btn" style="text-decoration:none;display:inline-block;text-align:center;">Baca Panduan</a>
                        </article>
                    <?php endforeach; ?>
                <?php else: ?>
                    <article class="blog-card">
                        <div>
                            <div class="blog-meta">
                                <span class="blog-cat">Ledger &amp; Audit</span>
                                <span>Panduan Inti</span>
                            </div>
                            <h3>Mengapa Transaksi Stok di Agenstok Tidak Bisa Dihapus?</h3>
                            <p>Mengenal prinsip append-only ledger, penguncian baris FOR UPDATE untuk mencegah stok minus, serta cara mengoreksi salah input lewat Reversal.</p>
                        </div>
                        <button type="button" class="blog-read-btn" data-article="ledger">Baca Panduan</button>
                    </article>

                    <article class="blog-card">
                        <div>
                            <div class="blog-meta">
                                <span class="blog-cat">Hak Akses</span>
                                <span>Operasional</span>
                            </div>
                            <h3>Membagi Tugas Admin Gudang dengan 6 Izin Granular</h3>
                            <p>Cara membatasi staf gudang agar hanya melihat lokasi tugasnya dan menjalankan aksi spesifik seperti stok masuk, keluar, atau opname.</p>
                        </div>
                        <button type="button" class="blog-read-btn" data-article="akses">Baca Panduan</button>
                    </article>

                    <article class="blog-card">
                        <div>
                            <div class="blog-meta">
                                <span class="blog-cat">Laporan</span>
                                <span>Analitik CSV</span>
                            </div>
                            <h3>4 Laporan Wajib &amp; Membaca Kartu Stok dari Ledger</h3>
                            <p>Panduan memantau saldo awal, mutasi masuk-keluar, produk menipis, hingga mengunduh rekap CSV yang aman dibuka di spreadsheet.</p>
                        </div>
                        <button type="button" class="blog-read-btn" data-article="laporan">Baca Panduan</button>
                    </article>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <!-- CTA -->
    <section class="section section-cta">
        <div class="landing-container">
            <div class="cta-panel">
                <div>
                    <h2 class="cta-title">Siap merapikan stok multi-gudang bersama Agen AI?</h2>
                    <p class="cta-sub">Aktifkan subdomain, susun katalog, dan hubungkan agen gudang maupun WhatsApp Anda hari ini.</p>
                </div>
                <a href="<?= esc($platformLoginUrl) ?>" class="cta-btn">Masuk Platform</a>
            </div>
        </div>
    </section>

</main>

<footer class="site-footer">
    <div class="landing-container">
        <div class="footer-grid">
            <div class="footer-brand-col">
                <a href="#beranda" class="site-brand" aria-label="Agenstok">
                    <img src="/assets/icons/logo-agenstok.svg" alt="" width="30" height="30" aria-hidden="true">
                    <span class="site-brand-word">Agenstok</span>
                </a>
                <p>Platform SaaS manajemen gudang dan inventori multi-owner dengan katalog terpusat, ledger stok permanen, dan Agen AI.</p>
            </div>

            <div>
                <h3 class="footer-heading">Produk</h3>
                <ul class="footer-links">
                    <li><a href="#usaha">Jenis Usaha</a></li>
                    <li><a href="#fitur">Dashboard</a></li>
                    <li><a href="#agen-ai">Agen AI</a></li>
                    <li><a href="#paket">Paket Layanan</a></li>
                    <li><a href="#perangkat">Semua Perangkat</a></li>
                </ul>
            </div>

            <div>
                <h3 class="footer-heading">Informasi</h3>
                <ul class="footer-links">
                    <li><a href="/docs">Dokumentasi &amp; Tutorial</a></li>
                    <li><a href="#subdomain">Subdomain Bisnis</a></li>
                    <li><a href="#blog">Panduan Layanan</a></li>
                </ul>
            </div>
        </div>

        <div class="footer-bottom">
            <div>&copy; <?= date('Y') ?> Agenstok — SaaS Manajemen Gudang Multi-Owner</div>
            <div>Waktu sistem: UTC · Tampilan: Asia/Jakarta (WIB)</div>
        </div>
    </div>
</footer>

<!-- Blog Article Reader Modal -->
<div class="blog-modal-backdrop" id="blogModalBackdrop" role="dialog" aria-modal="true" aria-labelledby="blogModalTitle">
    <div class="blog-modal">
        <div class="blog-modal-header">
            <div>
                <p class="blog-cat" id="blogModalCat"></p>
                <h2 id="blogModalTitle"></h2>
            </div>
            <button type="button" class="blog-modal-close" id="blogModalClose" aria-label="Tutup panduan">&times;</button>
        </div>
        <div class="blog-modal-body" id="blogModalBody"></div>
    </div>
</div>

<img class="subdomain-cursor" id="subdomainCursor" src="/assets/img/landing/cursor.svg" alt="" aria-hidden="true" width="124" height="162">

<script>
(function () {
    var articles = {
        ledger: {
            cat: 'Ledger & Audit',
            title: 'Mengapa Transaksi Stok di Agenstok Tidak Bisa Dihapus?',
            html: '<p>Di Agenstok, setiap perubahan stok dicatat sebagai baris permanen (<em>append-only</em>) pada tabel transaksi dan item ledger. Setiap baris menyimpan nilai <strong>qty_before</strong>, <strong>qty_change</strong>, dan <strong>qty_after</strong>.</p>' +
                  '<ul><li><strong>Anti Stok Negatif:</strong> Saldo gudang dikunci dengan <code>SELECT ... FOR UPDATE</code> saat transaksi diposting sehingga permintaan paralel tidak pernah membuat stok menjadi minus.</li>' +
                  '<li><strong>Koreksi via Reversal:</strong> Jika Admin Gudang salah mencatat jumlah, Owner dapat membuat transaksi <code>Reversal</code> yang membalik mutasi lama sambil tetap menjaga jejak audit.</li>' +
                  '<li><strong>Penyesuaian Opname:</strong> Selisih stok fisik dicatat melalui tipe transaksi <code>Adjustment</code> dengan alasan yang terekam di Activity Log.</li></ul>'
        },
        akses: {
            cat: 'Hak Akses',
            title: 'Membagi Tugas Admin Gudang dengan 6 Izin Granular',
            html: '<p>Pemilik usaha (Owner) memiliki akses penuh ke seluruh gudang dan fitur usahanya. Untuk tim lapangan, Owner dapat membuat akun <strong>Admin Gudang</strong> dan menentukan gudang mana saja yang boleh diakses.</p>' +
                  '<ul><li><code>stock.view</code> — Melihat daftar saldo stok di gudang yang ditugaskan.</li>' +
                  '<li><code>stock.in</code> &amp; <code>stock.out</code> — Mencatat barang masuk dan keluar (mendukung banyak item sekaligus).</li>' +
                  '<li><code>stock.adjust</code> — Melakukan stok opname / penyesuaian saldo.</li>' +
                  '<li><code>transaction.view</code> &amp; <code>report.view</code> — Melihat riwayat transaksi dan laporan khusus gudang tugasnya.</li></ul>' +
                  '<p>Setiap perubahan izin langsung dicek ke database pada request berikutnya, tanpa menunggu pengguna logout.</p>'
        },
        laporan: {
            cat: 'Laporan & Analitik CSV',
            title: '4 Laporan Wajib & Membaca Kartu Stok dari Ledger',
            html: '<p>Agenstok menyediakan empat laporan inti yang dapat difilter berdasarkan gudang, produk, dan rentang tanggal (waktu Indonesia Barat / WIB):</p>' +
                  '<ul><li><strong>Stok Saat Ini:</strong> Ringkasan saldo aktif per gudang atau matriks seluruh gudang.</li>' +
                  '<li><strong>Kartu Stok:</strong> Riwayat kronologis saldo awal, masuk, keluar, dan saldo akhir per produk di satu gudang langsung dari ledger.</li>' +
                  '<li><strong>Rekap Pergerakan:</strong> Total kuantitas masuk dan keluar per produk pada periode tertentu.</li>' +
                  '<li><strong>Produk Menipis / Habis:</strong> Daftar SKU yang menyentuh batas minimum stok agar segera dilakukan pengadaan.</li></ul>' +
                  '<p>Seluruh laporan dapat diekspor ke format <strong>CSV</strong> dengan sanitasi formula untuk keamanan saat dibuka di Excel atau Google Sheets.</p>'
        }
    };

    var backdrop = document.getElementById('blogModalBackdrop');
    var titleEl  = document.getElementById('blogModalTitle');
    var catEl    = document.getElementById('blogModalCat');
    var bodyEl   = document.getElementById('blogModalBody');
    var closeBtn = document.getElementById('blogModalClose');

    function closeModal() {
        backdrop.classList.remove('is-open');
    }

    document.querySelectorAll('.blog-read-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var data = articles[btn.getAttribute('data-article')];
            if (!data) return;
            catEl.textContent   = data.cat;
            titleEl.textContent = data.title;
            bodyEl.innerHTML    = data.html;
            backdrop.classList.add('is-open');
            closeBtn.focus();
        });
    });

    closeBtn.addEventListener('click', closeModal);
    backdrop.addEventListener('click', function (e) {
        if (e.target === backdrop) closeModal();
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && backdrop.classList.contains('is-open')) {
            closeModal();
        }
    });
})();
</script>

<script>
(function () {
    var section = document.getElementById('fitur');
    if (!section) return;

    var track  = document.getElementById('featuresTrack');
    var slides = Array.prototype.slice.call(section.querySelectorAll('.feature-slide'));
    var dots   = Array.prototype.slice.call(section.querySelectorAll('.feature-dot'));
    var phones = Array.prototype.slice.call(section.querySelectorAll('.feature-phone'));
    var count  = slides.length;
    var active = -1;
    var ticking = false;

    function setActive(index) {
        if (index === active) return;
        active = index;

        slides.forEach(function (el, i) {
            el.classList.toggle('is-active', i === index);
        });

        dots.forEach(function (el, i) {
            var on = i === index;
            el.classList.toggle('is-active', on);
            if (on) {
                el.setAttribute('aria-current', 'true');
            } else {
                el.removeAttribute('aria-current');
            }
        });

        phones.forEach(function (el, i) {
            el.setAttribute('data-rank', String((i - index + count) % count));
        });
    }

    function progress() {
        var rect = track.getBoundingClientRect();
        var top = window.pageYOffset + rect.top;
        var travel = track.offsetHeight - window.innerHeight;
        if (travel <= 0) return 0;
        return Math.max(0, Math.min(0.9999, (window.pageYOffset - top) / travel));
    }

    function update() {
        ticking = false;
        setActive(Math.min(count - 1, Math.floor(progress() * count)));
    }

    function onScroll() {
        if (!ticking) {
            ticking = true;
            window.requestAnimationFrame(update);
        }
    }

    dots.forEach(function (dot) {
        dot.addEventListener('click', function () {
            var index = parseInt(dot.getAttribute('data-feature'), 10) || 0;
            var top = window.pageYOffset + track.getBoundingClientRect().top;
            var travel = track.offsetHeight - window.innerHeight;
            var target = top + travel * ((index + 0.5) / count);
            window.scrollTo({ top: target, behavior: 'smooth' });
        });
    });

    window.addEventListener('scroll', onScroll, { passive: true });
    window.addEventListener('resize', onScroll);
    update();
})();
</script>

<script>
(function () {
    var section = document.getElementById('agen-ai');
    var items = Array.prototype.slice.call(document.querySelectorAll('[data-wa-reveal]'));
    if (!section || !items.length) return;

    if (
        (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) ||
        !('IntersectionObserver' in window)
    ) {
        section.classList.add('is-wa-active');
        items.forEach(function (el) { el.classList.add('is-in'); });
        return;
    }

    var bgObserver = new IntersectionObserver(function (entries) {
        entries.forEach(function (entry) {
            section.classList.toggle('is-wa-active', entry.isIntersecting);
        });
    }, {
        rootMargin: '-12% 0px -12% 0px',
        threshold: 0.02
    });
    bgObserver.observe(section);

    var bubbleObserver = new IntersectionObserver(function (entries) {
        entries.forEach(function (entry) {
            if (entry.isIntersecting) {
                entry.target.classList.add('is-in');
            } else if (entry.boundingClientRect.top > window.innerHeight * 0.55) {
                entry.target.classList.remove('is-in');
            }
        });
    }, {
        rootMargin: '0px 0px -45% 0px',
        threshold: 0
    });

    items.forEach(function (el) { bubbleObserver.observe(el); });
})();
</script>

<script>
(function () {
    var section = document.getElementById('subdomain');
    if (!section) return;
    if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;

    var word    = document.getElementById('urlWord');
    var inline  = document.getElementById('urlCursor');
    var overlay = document.getElementById('subdomainCursor');
    if (!word || !inline || !overlay) return;

    var names = ['bisniskamu', 'warungmakmur', 'tokobangunan', 'apoteksehat', 'gudangberkah'];
    var nameIndex = 0;
    var charCount = names[0].length;
    var deleting = true;
    var typing = false;
    var typingTimer = null;

    var active = false;
    var pos = 0;
    var raf = null;
    var ticking = false;
    var lastWidth = -1;

    function easeInOutCubic(t) {
        return t < 0.5 ? 4 * t * t * t : 1 - Math.pow(-2 * t + 2, 3) / 2;
    }

    function cursorTip() {
        var r = inline.getBoundingClientRect();
        return { x: r.left, y: r.top, w: r.width };
    }

    function pointOnRoute(t, tip) {
        var W = window.innerWidth;
        var H = window.innerHeight;
        var end = { x: tip.x, y: tip.y };
        var s = Math.min(2, Math.floor(t * 3));
        var u = t * 3 - s;
        var a, b, c, d;

        if (s === 0) {
            a = { x: -90, y: H * 0.42 };
            b = { x: W * 0.01, y: H * 0.12 };
            c = { x: W * 0.20, y: -110 };
            d = { x: W * 0.50, y: -110 };
        } else if (s === 1) {
            a = { x: W * 0.50, y: -110 };
            b = { x: W * 0.80, y: -110 };
            c = { x: W + 110, y: H * 0.14 };
            d = { x: W * 0.94, y: H * 0.56 };
        } else {
            a = { x: W * 0.94, y: H * 0.56 };
            b = { x: W * 0.90, y: H * 0.98 };
            c = { x: W * 0.62, y: H * 1.04 };
            d = end;
        }

        var m = 1 - u;
        return {
            x: m * m * m * a.x + 3 * m * m * u * b.x + 3 * m * u * u * c.x + u * u * u * d.x,
            y: m * m * m * a.y + 3 * m * m * u * b.y + 3 * m * u * u * c.y + u * u * u * d.y
        };
    }

    function render() {
        var tip = cursorTip();
        var w = Math.max(tip.w, 18);
        if (tip.w > 0 && Math.abs(w - lastWidth) > 0.1) {
            overlay.style.width = w + 'px';
            lastWidth = w;
        }
        var p = pointOnRoute(pos, tip);
        overlay.style.transform = 'translate3d(' + p.x + 'px,' + p.y + 'px,0)';
    }

    function startTyping() {
        if (typing) return;
        typing = true;
        typingTimer = setTimeout(typeTick, 1600);
    }

    function schedule(ms) {
        clearTimeout(typingTimer);
        typingTimer = setTimeout(typeTick, ms);
    }

    function typeTick() {
        var name = names[nameIndex];

        if (deleting) {
            charCount = Math.max(0, charCount - 1);
            word.textContent = name.slice(0, charCount);
            if (charCount === 0) {
                deleting = false;
                nameIndex = (nameIndex + 1) % names.length;
                schedule(560);
            } else {
                schedule(45);
            }
        } else {
            charCount += 1;
            word.textContent = names[nameIndex].slice(0, charCount);
            if (charCount >= names[nameIndex].length) {
                deleting = true;
                schedule(2200);
            } else {
                schedule(95);
            }
        }
    }

    function land() {
        overlay.classList.remove('is-visible');
        inline.style.opacity = '1';
        startTyping();
    }

    function conceal() {
        overlay.classList.remove('is-visible');
    }

    function flyTo(target) {
        if (raf) {
            cancelAnimationFrame(raf);
            raf = null;
        }

        var from = pos;
        if (from === target) {
            if (target === 1) land();
            else conceal();
            return;
        }

        overlay.classList.add('is-visible');
        inline.style.opacity = '0';

        var duration = Math.abs(target - from) * (target === 1 ? 2100 : 1500) + 300;
        var started = performance.now();

        function step(now) {
            var p = Math.min(1, (now - started) / duration);
            pos = from + (target - from) * easeInOutCubic(p);
            render();

            if (p < 1) {
                raf = requestAnimationFrame(step);
            } else {
                raf = null;
                pos = target;
                if (target === 1) land();
                else conceal();
            }
        }

        raf = requestAnimationFrame(step);
    }

    function evaluate() {
        ticking = false;
        var r = inline.getBoundingClientRect();
        var vh = window.innerHeight;
        var next = r.top < vh && r.bottom > 0;

        if (next === active) return;
        active = next;
        flyTo(active ? 1 : 0);
    }

    function onScroll() {
        if (ticking) return;
        ticking = true;
        requestAnimationFrame(evaluate);
    }

    window.addEventListener('scroll', onScroll, { passive: true });
    window.addEventListener('resize', onScroll);
    window.addEventListener('load', function () {
        requestAnimationFrame(evaluate);
    });
})();
</script>

<script>
(function () {
    var links = Array.prototype.slice.call(document.querySelectorAll('.site-nav-links a'));
    if (!links.length) return;

    var ids = links.map(function (a) {
        return (a.getAttribute('href') || '').replace('#', '');
    }).filter(function (id) {
        return id && document.getElementById(id);
    });
    if (!ids.length) return;

    var current = null;
    var ticking = false;

    function update() {
        ticking = false;
        var line = window.innerHeight * 0.4;
        var activeId = ids[0];

        for (var i = 0; i < ids.length; i++) {
            var top = document.getElementById(ids[i]).getBoundingClientRect().top;
            if (top <= line) activeId = ids[i];
        }

        if (window.innerHeight + window.pageYOffset >= document.documentElement.scrollHeight - 2) {
            activeId = ids[ids.length - 1];
        }

        if (activeId === current) return;
        current = activeId;

        links.forEach(function (a) {
            var on = (a.getAttribute('href') || '').replace('#', '') === activeId;
            a.classList.toggle('is-active', on);
            if (on) {
                a.setAttribute('aria-current', 'true');
            } else {
                a.removeAttribute('aria-current');
            }
        });
    }

    function onScroll() {
        if (ticking) return;
        ticking = true;
        requestAnimationFrame(update);
    }

    window.addEventListener('scroll', onScroll, { passive: true });
    window.addEventListener('resize', onScroll);
    update();
})();
</script>

<?php
$officeImports = [
    'three'         => '/assets/vendor/three/three.module.min.js',
    'three/addons/' => '/assets/vendor/three/addons/',
];
foreach (glob(FCPATH . 'assets/js/office/*.js') ?: [] as $file) {
    $url                 = '/assets/js/office/' . basename($file);
    $officeImports[$url] = $url . '?v=' . filemtime($file);
}
?>
<script type="importmap"><?= json_encode(['imports' => $officeImports], JSON_UNESCAPED_SLASHES) ?></script>
<?php // Harus setelah importmap. Semua modul diunduh bersamaan, tidak berantai. ?>
<?php foreach ([
    $officeImports['three'],
    '/assets/vendor/three/addons/environments/RoomEnvironment.js',
    '/assets/vendor/three/addons/loaders/GLTFLoader.js',
    '/assets/vendor/three/addons/utils/BufferGeometryUtils.js',
    '/assets/vendor/three/addons/utils/SkeletonUtils.js',
    ...array_map(static fn (string $m): string => $officeImports['/assets/js/office/' . $m . '.js'], ['util', 'nav', 'room', 'screens', 'warehouse', 'staff']),
] as $moduleUrl): ?>
<link rel="modulepreload" href="<?= esc($moduleUrl, 'attr') ?>">
<?php endforeach; ?>
<script type="module" src="/assets/js/landing-office-tour.js?v=<?= @filemtime(FCPATH . 'assets/js/landing-office-tour.js') ?: '1' ?>"></script>

</body>
</html>
