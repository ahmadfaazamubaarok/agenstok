<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<div class="page-header">
    <h1 class="page-title"><?= esc(lang('Catalog.categoriesTitle')) ?></h1>
    <div class="stoq-desktop-actions">
        <button type="button" class="btn btn-primary" data-modal-open="modalCreateCategory">+ Tambah Kategori</button>
    </div>
</div>

<div class="stoq-live-results-pad" data-live-results="categories">
<?php if ($categories === []): ?>
    <?= view('partials/_empty_state', [
        'variant'     => 'default',
        'title'       => 'Belum ada kategori pada filter ini',
        'description' => 'Kelompokkan produk agar lebih mudah dicari dan difilter di laporan.',
        'ctaLabel'    => '+ Tambah Kategori',
        'ctaModal'    => 'modalCreateCategory',
    ]) ?>
<?php else: ?>
    <div class="stoq-wh-folder-grid">
        <?php foreach ($categories as $cat): ?>
            <?php $isArchived = $cat['archived_at'] !== null; ?>
            <button type="button"
                    class="stoq-inv-folder stoq-inv-folder--pink js-edit-category <?= $isArchived ? 'is-archived' : '' ?>"
                    data-id="<?= esc($cat['uuid']) ?>"
                    data-name="<?= esc($cat['name']) ?>"
                    data-archived="<?= $isArchived ? '1' : '0' ?>">
                <div class="stoq-wh-folder-top">
                    <span class="stoq-inv-folder-code"><?= $isArchived ? 'Diarsipkan' : 'Aktif' ?></span>
                    <span title="<?= $isArchived ? 'Diarsipkan' : 'Aktif' ?>" style="font-size:11px;"><?= $isArchived ? '○' : '●' ?></span>
                </div>
                <div class="stoq-inv-folder-name"><?= esc($cat['name']) ?></div>
            </button>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
</div>

<div class="stoq-inv-search-wrap stoq-inv-search-wrap--with-fab">
    <form method="get" action="/categories" class="stoq-inv-search" data-live-filter>
        <select name="archive" aria-label="Filter arsip">
            <option value="active" <?= $archive === 'active' ? 'selected' : '' ?>>Status: Aktif</option>
            <option value="archived" <?= $archive === 'archived' ? 'selected' : '' ?>>Status: Diarsipkan</option>
            <option value="all" <?= $archive === 'all' ? 'selected' : '' ?>>Status: Semua</option>
        </select>
        <button type="submit" class="stoq-inv-search-btn" aria-label="<?= esc(lang('App.filter')) ?>">
            <svg width="20" height="20" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 3c2.755 0 5.455.232 8.083.678.533.09.917.556.917 1.096v1.044a2.25 2.25 0 01-.659 1.591l-5.432 5.432a2.25 2.25 0 00-.659 1.591v2.927a2.25 2.25 0 01-1.244 2.013L9.75 21v-6.568a2.25 2.25 0 00-.659-1.591L3.659 7.409A2.25 2.25 0 013 5.818V4.774c0-.54.384-1.006.917-1.096A48.32 48.32 0 0112 3z" />
            </svg>
        </button>
    </form>
</div>

<!-- Modal Tambah Kategori -->
<div class="stoq-modal-backdrop" id="modalCreateCategory" role="dialog" aria-modal="true" aria-labelledby="modalCreateCategoryTitle">
    <div class="stoq-modal">
        <div class="stoq-modal-handle" aria-hidden="true"></div>
        <div class="stoq-modal-header">
            <h2 class="stoq-modal-title" id="modalCreateCategoryTitle">Tambah Kategori</h2>
            <button type="button" class="stoq-modal-close" data-modal-close aria-label="Tutup">&times;</button>
        </div>
        <div class="stoq-modal-body">
            <form method="post" action="/categories">
                <?= csrf_field() ?>
                <div class="form-group">
                    <label class="form-label" for="create_cat_name">Nama Kategori</label>
                    <input class="form-input" type="text" id="create_cat_name" name="name" value="<?= esc((string) old('name')) ?>" required>
                    <?php if (! empty($errors['name'])): ?>
                        <div class="field-error"><?= esc($errors['name']) ?></div>
                    <?php endif; ?>
                </div>
                <div class="stoq-modal-footer">
                    <button type="button" class="btn btn-outline" data-modal-close><?= esc(lang('App.cancel')) ?></button>
                    <button type="submit" class="btn btn-primary"><?= esc(lang('App.save')) ?></button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Ubah Kategori -->
<div class="stoq-modal-backdrop" id="modalEditCategory" role="dialog" aria-modal="true" aria-labelledby="modalEditCategoryTitle">
    <div class="stoq-modal">
        <div class="stoq-modal-handle" aria-hidden="true"></div>
        <div class="stoq-modal-header">
            <h2 class="stoq-modal-title" id="modalEditCategoryTitle">Ubah Kategori</h2>
            <button type="button" class="stoq-modal-close" data-modal-close aria-label="Tutup">&times;</button>
        </div>
        <div class="stoq-modal-body">
            <form method="post" action="/categories/0" id="formEditCategory">
                <?= csrf_field() ?>
                <div class="form-group">
                    <label class="form-label" for="edit_cat_name">Nama Kategori</label>
                    <input class="form-input" type="text" id="edit_cat_name" name="name" required>
                </div>
                <div class="stoq-modal-footer">
                    <button type="button" class="btn btn-outline" data-modal-close><?= esc(lang('App.cancel')) ?></button>
                    <button type="submit" class="btn btn-primary"><?= esc(lang('App.save')) ?></button>
                </div>
            </form>
            <form method="post" action="/categories/0/archive" id="formArchiveCategory" style="margin-top:var(--space-md);padding-top:var(--space-md);border-top:1px solid var(--color-hairline-cloud);display:flex;justify-content:flex-end;">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-danger" id="btnArchiveCategory">Arsipkan</button>
            </form>
        </div>
    </div>
</div>

<script>
document.addEventListener('click', function (e) {
    var btn = e.target.closest('.js-edit-category');
    if (!btn) return;
    var uuid = btn.getAttribute('data-id');
    var isArchived = btn.getAttribute('data-archived') === '1';
    document.getElementById('formEditCategory').action = '/categories/' + uuid;
    document.getElementById('edit_cat_name').value = btn.getAttribute('data-name') || '';

    var archForm = document.getElementById('formArchiveCategory');
    var archBtn = document.getElementById('btnArchiveCategory');
    if (isArchived) {
        archForm.action = '/categories/' + uuid + '/restore';
        archForm.removeAttribute('data-confirm');
        archBtn.className = 'btn btn-outline';
        archBtn.textContent = 'Aktifkan Kembali';
    } else {
        archForm.action = '/categories/' + uuid + '/archive';
        archForm.setAttribute('data-confirm', 'Arsipkan kategori ini?');
        archBtn.className = 'btn btn-danger';
        archBtn.textContent = 'Arsipkan';
    }
    window.stoqModal.open('modalEditCategory');
});
</script>

<div class="stoq-fab-wrap">
    <button type="button" class="stoq-fab-main" data-modal-open="modalCreateCategory" aria-label="Tambah Kategori" title="Tambah Kategori">
        <svg class="stoq-fab-plus" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
        </svg>
    </button>
</div>
<?= $this->endSection() ?>
