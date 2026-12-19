<?= $this->extend('docs/layout') ?>

<?= $this->section('header_actions') ?>
<button type="button" class="docs-menu-btn" id="docsSidebarToggle">Menu Docs</button>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="docs-shell">
    <!-- Sidebar Kiri: Daftar Kategori & Artikel -->
    <aside class="docs-sidebar" id="docsSidebar" aria-label="Daftar dokumentasi">
        <?php foreach ($navTree as $group): ?>
            <div class="docs-sidebar-group">
                <p class="docs-sidebar-heading"><?= esc($group['name']) ?></p>
                <ul class="docs-sidebar-list">
                    <?php foreach ($group['articles'] as $item): ?>
                        <li>
                            <a href="/docs/<?= esc($item['slug']) ?>"
                               class="<?= $item['slug'] === $article['slug'] ? 'is-active' : '' ?>">
                                <?= esc($item['title']) ?>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endforeach; ?>
    </aside>

    <!-- Konten Utama -->
    <article class="docs-article">
        <nav class="docs-breadcrumb" aria-label="Breadcrumb">
            <a href="/docs">Dokumentasi</a>
            <?php if (! empty($article['category_name'])): ?>
                <span>/</span>
                <a href="/docs/category/<?= esc($article['category_slug']) ?>"><?= esc($article['category_name']) ?></a>
            <?php endif; ?>
        </nav>

        <h1 class="docs-article-title"><?= esc($article['title']) ?></h1>

        <div class="docs-article-meta">
            <?php if (! empty($article['category_name'])): ?>
                <span class="docs-pill"><?= esc($article['category_name']) ?></span>
            <?php endif; ?>
            <?php if (! empty($article['published_at'])): ?>
                <span>Diperbarui <?= esc(format_wib($article['updated_at'] ?? $article['published_at'], 'd M Y')) ?></span>
            <?php endif; ?>
            <span><?= esc((string) $readingMinutes) ?> menit baca</span>
            <span><?= esc((string) number_format((int) ($article['view_count'] ?? 0))) ?> kali dibaca</span>
        </div>

        <?php if (! empty($article['cover_image'])): ?>
            <img class="docs-hero-cover" src="<?= esc($article['cover_image']) ?>" alt="<?= esc($article['title']) ?>">
        <?php endif; ?>

        <div class="docs-prose">
            <?= $renderedHtml ?>
        </div>

        <?php if (! empty($prevArticle) || ! empty($nextArticle)): ?>
            <nav class="docs-pager" aria-label="Artikel sebelum dan sesudahnya">
                <div>
                    <?php if (! empty($prevArticle)): ?>
                        <a href="/docs/<?= esc($prevArticle['slug']) ?>">
                            <span>← Sebelumnya</span>
                            <strong><?= esc($prevArticle['title']) ?></strong>
                        </a>
                    <?php endif; ?>
                </div>
                <div class="docs-pager-next">
                    <?php if (! empty($nextArticle)): ?>
                        <a href="/docs/<?= esc($nextArticle['slug']) ?>">
                            <span>Berikutnya →</span>
                            <strong><?= esc($nextArticle['title']) ?></strong>
                        </a>
                    <?php endif; ?>
                </div>
            </nav>
        <?php endif; ?>

        <?php if (! empty($relatedArticles)): ?>
            <div style="margin-top:34px;padding-top:24px;border-top:1px solid var(--docs-border);">
                <h2 style="font-family:var(--docs-font-head);font-size:1.12rem;margin:0 0 14px;">Artikel Terkait</h2>
                <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:12px;">
                    <?php foreach ($relatedArticles as $rel): ?>
                        <a href="/docs/<?= esc($rel['slug']) ?>" style="display:block;padding:14px;border-radius:14px;border:1px solid var(--docs-border);text-decoration:none;color:inherit;background:var(--docs-bg);">
                            <?php if (! empty($rel['category_name'])): ?>
                                <span style="font-size:0.72rem;font-weight:600;color:var(--docs-muted);"><?= esc($rel['category_name']) ?></span>
                            <?php endif; ?>
                            <div style="font-weight:600;font-size:0.9rem;margin-top:4px;line-height:1.35;"><?= esc($rel['title']) ?></div>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
    </article>

    <!-- Kanan: Daftar Isi (TOC) -->
    <aside class="docs-toc" aria-label="Daftar isi halaman">
        <?php if (! empty($toc)): ?>
            <p class="docs-toc-title">Di Halaman Ini</p>
            <ul class="docs-toc-list" id="docsTocList">
                <?php foreach ($toc as $entry): ?>
                    <li class="<?= (int) $entry['level'] === 3 ? 'is-sub' : '' ?>">
                        <a href="#<?= esc($entry['id']) ?>"><?= esc($entry['text']) ?></a>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </aside>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
(function () {
    var toggleBtn = document.getElementById('docsSidebarToggle');
    var sidebar   = document.getElementById('docsSidebar');
    if (toggleBtn && sidebar) {
        toggleBtn.addEventListener('click', function () {
            sidebar.classList.toggle('is-open');
        });
    }

    var tocLinks = Array.prototype.slice.call(document.querySelectorAll('#docsTocList a'));
    if (!tocLinks.length) return;

    var headings = tocLinks.map(function (a) {
        return document.getElementById(a.getAttribute('href').slice(1));
    }).filter(Boolean);

    function updateToc() {
        var pos = window.scrollY + 120;
        var active = headings[0];
        for (var i = 0; i < headings.length; i++) {
            if (headings[i].offsetTop <= pos) {
                active = headings[i];
            }
        }
        tocLinks.forEach(function (a) {
            var match = active && a.getAttribute('href') === '#' + active.id;
            a.classList.toggle('is-active', Boolean(match));
        });
    }

    window.addEventListener('scroll', updateToc, { passive: true });
    updateToc();
})();
</script>
<?= $this->endSection() ?>
