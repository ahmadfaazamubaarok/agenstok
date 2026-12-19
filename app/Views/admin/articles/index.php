<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<div class="page-head">
    <div>
        <h1 class="page-title">Artikel &amp; Dokumentasi</h1>
        <p class="page-sub">Kelola tutorial, panduan penggunaan, dan dokumentasi publik yang tampil di web utama.</p>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
        <a href="<?= esc($publicDocsUrl) ?>" target="_blank" rel="noopener" class="btn btn-outline">Lihat Halaman Docs ↗</a>
        <a href="/admin/article-categories" class="btn btn-outline">Kelola Kategori</a>
        <a href="/admin/articles/new" class="btn stoq-btn-lime">+ Tulis Artikel</a>
    </div>
</div>

<div class="kpi-grid" style="margin-bottom:18px;">
    <a href="/admin/articles" class="stoq-inv-folder stoq-dash-folder">
        <div class="stoq-kpi-top">
            <span class="stoq-inv-folder-code">Aktif (Non-Arsip)</span>
        </div>
        <div>
            <div class="kpi-value"><?= esc((string) $counts['total']) ?></div>
            <div class="kpi-meta">Terbit &amp; draf</div>
        </div>
    </a>
    <a href="/admin/articles?status=published" class="stoq-inv-folder stoq-dash-folder stoq-inv-folder--sky">
        <div class="stoq-kpi-top">
            <span class="stoq-inv-folder-code">Terbit</span>
        </div>
        <div>
            <div class="kpi-value"><?= esc((string) $counts['published']) ?></div>
            <div class="kpi-meta">Tampil di /docs</div>
        </div>
    </a>
    <a href="/admin/articles?status=draft" class="stoq-inv-folder stoq-dash-folder stoq-inv-folder--amber">
        <div class="stoq-kpi-top">
            <span class="stoq-inv-folder-code">Draf</span>
        </div>
        <div>
            <div class="kpi-value"><?= esc((string) $counts['draft']) ?></div>
            <div class="kpi-meta">Belum dipublikasikan</div>
        </div>
    </a>
    <a href="/admin/articles?status=archived" class="stoq-inv-folder stoq-dash-folder stoq-inv-folder--slate">
        <div class="stoq-kpi-top">
            <span class="stoq-inv-folder-code">Diarsipkan</span>
        </div>
        <div>
            <div class="kpi-value"><?= esc((string) $counts['archived']) ?></div>
            <div class="kpi-meta">Dapat dipulihkan</div>
        </div>
    </a>
</div>

<div class="card">
    <form method="get" action="/admin/articles" style="display:flex;gap:10px;flex-wrap:wrap;margin-bottom:16px;align-items:center;">
        <input type="text" name="q" value="<?= esc($search) ?>" class="input" placeholder="Cari judul, slug, atau ringkasan..." style="flex:1;min-width:220px;">
        <select name="category" class="input" style="width:auto;min-width:170px;">
            <option value="">Semua Kategori</option>
            <?php foreach ($categories as $cat): ?>
                <option value="<?= esc($cat['uuid']) ?>" <?= $categoryUuid === $cat['uuid'] ? 'selected' : '' ?>>
                    <?= esc($cat['name']) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <select name="status" class="input" style="width:auto;min-width:150px;">
            <option value="">Semua Aktif</option>
            <option value="published" <?= $status === 'published' ? 'selected' : '' ?>>Terbit</option>
            <option value="draft" <?= $status === 'draft' ? 'selected' : '' ?>>Draf</option>
            <option value="archived" <?= $status === 'archived' ? 'selected' : '' ?>>Diarsipkan</option>
        </select>
        <button type="submit" class="btn btn-primary">Filter</button>
        <?php if ($search !== '' || $status !== '' || $categoryUuid !== ''): ?>
            <a href="/admin/articles" class="btn btn-outline">Reset</a>
        <?php endif; ?>
    </form>

    <?php if (empty($articles)): ?>
        <div style="text-align:center;padding:42px 16px;">
            <p style="font-weight:600;margin-bottom:6px;">Belum ada artikel yang cocok</p>
            <p style="color:var(--text-muted);font-size:0.9rem;margin-bottom:16px;">Mulai tulis tutorial atau panduan pertama Anda untuk halaman dokumentasi publik.</p>
            <a href="/admin/articles/new" class="btn stoq-btn-lime">+ Tulis Artikel</a>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Artikel</th>
                        <th>Kategori</th>
                        <th>Status</th>
                        <th style="text-align:right;">Dilihat</th>
                        <th>Diperbarui</th>
                        <th style="text-align:right;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($articles as $art): ?>
                        <?php
                        $stLabel = match ($art['status']) {
                            'published' => 'Terbit',
                            'archived'  => 'Arsip',
                            default     => 'Draf',
                        };
                        $stClass = match ($art['status']) {
                            'published' => 'badge-success',
                            'archived'  => 'badge-neutral',
                            default     => 'badge-warning',
                        };
                        ?>
                        <tr>
                            <td>
                                <div style="display:flex;gap:12px;align-items:center;">
                                    <?php if (! empty($art['cover_image'])): ?>
                                        <img src="<?= esc($art['cover_image']) ?>" alt="" style="width:52px;height:36px;object-fit:cover;border-radius:8px;flex-shrink:0;border:1px solid var(--border-subtle);" loading="lazy">
                                    <?php else: ?>
                                        <div style="width:52px;height:36px;border-radius:8px;flex-shrink:0;background:var(--surface-2);display:grid;place-items:center;color:var(--text-muted);font-size:11px;font-weight:600;border:1px solid var(--border-subtle);">DOC</div>
                                    <?php endif; ?>
                                    <div style="min-width:0;">
                                        <a href="/admin/articles/<?= esc($art['uuid']) ?>/edit" style="font-weight:600;color:var(--text-primary);text-decoration:none;display:block;">
                                            <?= esc($art['title']) ?>
                                            <?php if ((int) ($art['is_featured'] ?? 0) === 1): ?>
                                                <span class="badge" style="margin-left:6px;background:rgba(194,239,78,0.35);color:#150f23;font-size:11px;">Unggulan</span>
                                            <?php endif; ?>
                                        </a>
                                        <span style="font-size:0.78rem;color:var(--text-muted);font-family:var(--font-code);">/docs/<?= esc($art['slug']) ?></span>
                                    </div>
                                </div>
                            </td>
                            <td><?= esc($art['category_name'] ?? '—') ?></td>
                            <td><span class="badge <?= esc($stClass) ?>"><?= esc($stLabel) ?></span></td>
                            <td style="text-align:right;font-variant-numeric:tabular-nums;"><?= esc((string) number_format((int) ($art['view_count'] ?? 0))) ?></td>
                            <td style="white-space:nowrap;font-size:0.85rem;color:var(--text-muted);"><?= esc(format_wib($art['updated_at'] ?? null)) ?></td>
                            <td style="text-align:right;white-space:nowrap;">
                                <div style="display:inline-flex;gap:6px;align-items:center;">
                                    <?php if ($art['status'] === 'published'): ?>
                                        <a href="<?= esc($publicDocsUrl . '/' . $art['slug']) ?>" target="_blank" rel="noopener" class="btn btn-outline btn-sm" title="Buka halaman publik">Buka ↗</a>
                                    <?php endif; ?>
                                    <a href="/admin/articles/<?= esc($art['uuid']) ?>/edit" class="btn btn-outline btn-sm">Edit</a>
                                    <form method="post" action="/admin/articles/<?= esc($art['uuid']) ?>/status" style="display:inline;">
                                        <?= csrf_field() ?>
                                        <?php if ($art['status'] === 'published'): ?>
                                            <input type="hidden" name="status" value="draft">
                                            <button type="submit" class="btn btn-outline btn-sm">Jadikan Draf</button>
                                        <?php elseif ($art['status'] === 'draft'): ?>
                                            <input type="hidden" name="status" value="published">
                                            <button type="submit" class="btn stoq-btn-lime btn-sm">Terbitkan</button>
                                        <?php else: ?>
                                            <input type="hidden" name="status" value="draft">
                                            <button type="submit" class="btn btn-outline btn-sm">Pulihkan</button>
                                        <?php endif; ?>
                                    </form>
                                    <?php if ($art['status'] !== 'archived'): ?>
                                        <form method="post" action="/admin/articles/<?= esc($art['uuid']) ?>/status" style="display:inline;" onsubmit="return confirm('Arsipkan artikel ini?');">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="status" value="archived">
                                            <button type="submit" class="btn btn-outline btn-sm" style="color:var(--danger);">Arsipkan</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($pager !== null): ?>
            <?= view('partials/_pagination', [
                'baseUrl'     => '/admin/articles',
                'queryParams' => ['q' => $search, 'status' => $status, 'category' => $categoryUuid],
                'pager'       => $pager,
                'perPage'     => $perPage ?? 25,
            ]) ?>
        <?php endif; ?>
    <?php endif; ?>
</div>
<?= $this->endSection() ?>
