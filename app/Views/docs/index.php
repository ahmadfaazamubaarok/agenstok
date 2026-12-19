<?= $this->extend('docs/layout') ?>

<?= $this->section('content') ?>
<section class="docs-hero">
    <div class="docs-container">
        <span class="docs-hero-eyebrow">Pusat Bantuan &amp; Tutorial</span>
        <?php if (! empty($activeCategory)): ?>
            <h1><?= esc($activeCategory['name']) ?></h1>
            <p><?= esc($activeCategory['description'] ?: 'Kumpulan panduan dan dokumentasi lengkap dalam kategori ini.') ?></p>
        <?php else: ?>
            <h1>Dokumentasi &amp; Panduan Agenstok</h1>
            <p>Pelajari cara menyiapkan gudang, mengelola katalog produk, mengatur hak akses tim, dan membaca laporan dari ledger stok.</p>
        <?php endif; ?>

        <form class="docs-search-form" method="get" action="/docs">
            <input type="search" name="q" value="<?= esc($search ?? '') ?>" placeholder="Cari tutorial, panduan, atau topik...">
            <button type="submit">Cari</button>
        </form>
    </div>
</section>

<div class="docs-container">
    <?php if (empty($activeCategory) && empty($search) && ! empty($categories)): ?>
        <section class="docs-section">
            <h2 class="docs-section-title">Jelajahi Kategori</h2>
            <div class="docs-cat-grid">
                <?php foreach ($categories as $cat): ?>
                    <a class="docs-cat-card" href="/docs/category/<?= esc($cat['slug']) ?>">
                        <div class="docs-cat-icon" aria-hidden="true"><?= esc(mb_strtoupper(mb_substr($cat['name'], 0, 1))) ?></div>
                        <h3><?= esc($cat['name']) ?></h3>
                        <p><?= esc($cat['description'] ?: 'Panduan lengkap seputar ' . $cat['name']) ?></p>
                        <span class="docs-cat-count"><?= esc((string) ((int) ($cat['article_count'] ?? 0))) ?> artikel →</span>
                    </a>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

    <section class="docs-section" style="padding-top:<?= empty($activeCategory) && empty($search) ? '8px' : '36px' ?>;">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:18px;">
            <h2 class="docs-section-title" style="margin:0;">
                <?php if (! empty($search)): ?>
                    Hasil pencarian untuk "<?= esc($search) ?>"
                <?php elseif (! empty($activeCategory)): ?>
                    Artikel di <?= esc($activeCategory['name']) ?>
                <?php else: ?>
                    Artikel &amp; Tutorial Terbaru
                <?php endif; ?>
            </h2>
            <?php if (! empty($search) || ! empty($activeCategory)): ?>
                <a href="/docs" style="font-size:0.88rem;font-weight:600;color:var(--docs-ink);text-decoration:none;">← Semua Dokumentasi</a>
            <?php endif; ?>
        </div>

        <?php if (empty($articles)): ?>
            <div style="background:var(--docs-surface);border:1px solid var(--docs-border);border-radius:18px;padding:48px 20px;text-align:center;">
                <p style="font-weight:600;font-size:1.05rem;margin:0 0 6px;">Belum ada artikel yang ditemukan</p>
                <p style="color:var(--docs-muted);margin:0;">Coba kata kunci lain atau jelajahi kategori yang tersedia.</p>
            </div>
        <?php else: ?>
            <div class="docs-art-grid">
                <?php foreach ($articles as $art): ?>
                    <a class="docs-art-card" href="/docs/<?= esc($art['slug']) ?>">
                        <?php if (! empty($art['cover_image'])): ?>
                            <img class="docs-art-cover" src="<?= esc($art['cover_image']) ?>" alt="<?= esc($art['title']) ?>" loading="lazy">
                        <?php endif; ?>
                        <div class="docs-art-body">
                            <div class="docs-art-meta">
                                <?php if (! empty($art['category_name'])): ?>
                                    <span class="docs-pill"><?= esc($art['category_name']) ?></span>
                                <?php endif; ?>
                                <span><?= esc((string) ($art['reading_minutes'] ?? 1)) ?> menit baca</span>
                            </div>
                            <h3><?= esc($art['title']) ?></h3>
                            <p><?= esc($art['excerpt'] ?? '') ?></p>
                            <span class="docs-read-more">Baca selengkapnya →</span>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>
<?= $this->endSection() ?>
