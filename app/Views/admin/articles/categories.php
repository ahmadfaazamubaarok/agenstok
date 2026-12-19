<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<div class="page-header" style="align-items:flex-start;flex-wrap:wrap;gap:12px;">
    <div>
        <a href="/admin/articles" style="font-size:13px;color:var(--color-ink-muted);text-decoration:none;">← Kembali ke Daftar Artikel</a>
        <h1 class="page-title" style="margin-top:4px;">Kategori Dokumentasi</h1>
        <p class="form-hint" style="margin:4px 0 0;">Kelompokkan tutorial agar mudah dijelajahi pengguna di halaman dokumentasi.</p>
    </div>
    <button type="button" class="btn stoq-btn-lime" onclick="openCatModal()">+ Tambah Kategori</button>
</div>

<div class="card">
    <?php if (empty($categories)): ?>
        <div class="empty-state" style="text-align:center;padding:36px 16px;">
            <p style="font-weight:600;margin:0 0 6px;">Belum ada kategori</p>
            <p style="color:var(--color-ink-muted);font-size:14px;margin:0;">Tambahkan kategori pertama seperti <em>Memulai</em> atau <em>Panduan Transaksi</em>.</p>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Nama Kategori</th>
                        <th>Slug</th>
                        <th>Deskripsi</th>
                        <th style="text-align:right;">Urutan</th>
                        <th style="text-align:right;">Artikel</th>
                        <th>Status</th>
                        <th style="text-align:right;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($categories as $cat): ?>
                        <tr>
                            <td style="font-weight:600;"><?= esc($cat['name']) ?></td>
                            <td style="font-family:var(--font-code);font-size:13px;color:var(--color-ink-muted);"><?= esc($cat['slug']) ?></td>
                            <td style="font-size:14px;color:var(--color-ink-muted);max-width:280px;"><?= esc($cat['description'] ?? '—') ?></td>
                            <td style="text-align:right;"><?= esc((string) ($cat['sort_order'] ?? 0)) ?></td>
                            <td style="text-align:right;"><?= esc((string) ($cat['article_count'] ?? 0)) ?></td>
                            <td>
                                <span class="badge <?= (int) $cat['is_active'] === 1 ? 'badge-active' : 'badge-inactive' ?>">
                                    <?= (int) $cat['is_active'] === 1 ? 'Aktif' : 'Nonaktif' ?>
                                </span>
                            </td>
                            <td style="text-align:right;white-space:nowrap;">
                                <button type="button" class="btn btn-outline" style="padding:6px 10px;font-size:12px;min-height:0;"
                                        onclick='openCatModal(<?= esc(json_encode([
                                            'uuid'        => $cat['uuid'],
                                            'name'        => $cat['name'],
                                            'slug'        => $cat['slug'],
                                            'description' => $cat['description'] ?? '',
                                            'sort_order'  => (int) ($cat['sort_order'] ?? 0),
                                        ])) ?>)'>Edit</button>
                                <form method="post" action="/admin/article-categories/<?= esc($cat['uuid']) ?>/toggle" style="display:inline;">
                                    <?= csrf_field() ?>
                                    <button type="submit" class="btn btn-outline" style="padding:6px 10px;font-size:12px;min-height:0;">
                                        <?= (int) $cat['is_active'] === 1 ? 'Nonaktifkan' : 'Aktifkan' ?>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<div class="stoq-modal-backdrop" id="modalArticleCat" role="dialog" aria-modal="true" aria-labelledby="modalArticleCatTitle">
    <div class="stoq-modal">
        <div class="stoq-modal-handle" aria-hidden="true"></div>
        <div class="stoq-modal-header">
            <h2 id="modalArticleCatTitle" class="stoq-modal-title">Tambah Kategori</h2>
            <button type="button" class="stoq-modal-close" onclick="closeCatModal()" aria-label="Tutup">&times;</button>
        </div>
        <form id="catForm" method="post" action="/admin/article-categories">
            <?= csrf_field() ?>
            <div class="stoq-modal-body">
                <div class="form-group">
                    <label class="form-label" for="catName">Nama Kategori</label>
                    <input id="catName" type="text" name="name" class="form-input" required maxlength="100" placeholder="Contoh: Panduan Gudang">
                </div>
                <div class="form-group">
                    <label class="form-label" for="catSlug">Slug <span style="font-weight:400;color:var(--color-ink-muted);">(opsional)</span></label>
                    <input id="catSlug" type="text" name="slug" class="form-input" maxlength="120" placeholder="panduan-gudang">
                </div>
                <div class="form-group">
                    <label class="form-label" for="catDesc">Deskripsi Singkat</label>
                    <textarea id="catDesc" name="description" class="form-input" rows="2" maxlength="255" placeholder="Penjelasan singkat isi kategori..."></textarea>
                </div>
                <div class="form-group" style="margin-bottom:0;">
                    <label class="form-label" for="catSort">Urutan Tampil</label>
                    <input id="catSort" type="number" name="sort_order" class="form-input" value="0" min="0">
                </div>
            </div>
            <div class="stoq-modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeCatModal()">Batal</button>
                <button type="submit" class="btn stoq-btn-lime">Simpan</button>
            </div>
        </form>
    </div>
</div>

<script>
function openCatModal(cat) {
    var modal = document.getElementById('modalArticleCat');
    var form  = document.getElementById('catForm');
    var title = document.getElementById('modalArticleCatTitle');
    if (cat && cat.uuid) {
        title.textContent = 'Edit Kategori';
        form.action = '/admin/article-categories/' + cat.uuid;
        document.getElementById('catName').value = cat.name || '';
        document.getElementById('catSlug').value = cat.slug || '';
        document.getElementById('catDesc').value = cat.description || '';
        document.getElementById('catSort').value = cat.sort_order || 0;
    } else {
        title.textContent = 'Tambah Kategori';
        form.action = '/admin/article-categories';
        document.getElementById('catName').value = '';
        document.getElementById('catSlug').value = '';
        document.getElementById('catDesc').value = '';
        document.getElementById('catSort').value = 0;
    }
    modal.classList.add('is-open');
}
function closeCatModal() {
    document.getElementById('modalArticleCat').classList.remove('is-open');
}
</script>
<?= $this->endSection() ?>
