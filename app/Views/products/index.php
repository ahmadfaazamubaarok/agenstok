<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<div class="page-header">
    <h1 class="page-title"><?= esc(lang('Catalog.productsTitle')) ?></h1>
    <div class="stoq-desktop-actions">
        <button type="button" class="btn btn-primary" data-modal-open="modalCreateProduct">+ Tambah Produk</button>
    </div>
</div>

<?php $activeFilterCount = ($search !== '' ? 1 : 0) + ($categoryId > 0 ? 1 : 0) + ($archive !== 'active' ? 1 : 0) + ($sort !== 'name_asc' ? 1 : 0); ?>
<div class="stoq-filter-trigger-bar">
    <button type="button" class="btn btn-outline" data-modal-open="modalFilterProducts">
        <svg width="16" height="16" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 3c2.755 0 5.455.232 8.083.678.533.09.917.556.917 1.096v1.044a2.25 2.25 0 01-.659 1.591l-5.432 5.432a2.25 2.25 0 00-.659 1.591v2.927a2.25 2.25 0 01-1.244 2.013L9.75 21v-6.568a2.25 2.25 0 00-.659-1.591L3.659 7.409A2.25 2.25 0 013 5.818V4.774c0-.54.384-1.006.917-1.096A48.32 48.32 0 0112 3z" />
        </svg>
        <?= esc(lang('App.filter')) ?>
        <?php if ($activeFilterCount > 0): ?>
            <span class="stoq-filter-badge"><?= $activeFilterCount ?></span>
        <?php endif; ?>
    </button>
    <?php if ($activeFilterCount > 0): ?>
        <a href="/products" class="btn btn-outline"><?= esc(lang('App.reset')) ?></a>
    <?php endif; ?>
</div>

<div class="stoq-modal-backdrop" id="modalFilterProducts" role="dialog" aria-modal="true" aria-labelledby="modalFilterProductsTitle">
    <div class="stoq-modal">
        <div class="stoq-modal-handle" aria-hidden="true"></div>
        <div class="stoq-modal-header">
            <h2 class="stoq-modal-title" id="modalFilterProductsTitle">Filter Produk</h2>
            <button type="button" class="stoq-modal-close" data-modal-close aria-label="Tutup">&times;</button>
        </div>
        <form method="get" action="/products">
            <div class="stoq-modal-body">
                <div class="form-group">
                    <label class="form-label" for="filter_prod_q">Cari Produk</label>
                    <input type="search" id="filter_prod_q" name="q" value="<?= esc($search) ?>" class="form-input" placeholder="Cari nama, SKU, atau barcode...">
                </div>
                <div class="form-group">
                    <label class="form-label" for="filter_prod_cat">Kategori</label>
                    <select id="filter_prod_cat" name="category_id" class="form-input">
                        <option value="">Semua Kategori</option>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?= (int) $cat['id'] ?>" <?= (int) $categoryId === (int) $cat['id'] ? 'selected' : '' ?>>
                                <?= esc($cat['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label" for="filter_prod_archive">Status Arsip</label>
                        <select id="filter_prod_archive" name="archive" class="form-input">
                            <option value="active" <?= $archive === 'active' ? 'selected' : '' ?>>Aktif</option>
                            <option value="archived" <?= $archive === 'archived' ? 'selected' : '' ?>>Diarsipkan</option>
                            <option value="all" <?= $archive === 'all' ? 'selected' : '' ?>>Semua</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="filter_prod_sort">Urutkan</label>
                        <select id="filter_prod_sort" name="sort" class="form-input">
                            <option value="name_asc" <?= $sort === 'name_asc' ? 'selected' : '' ?>>Nama A-Z</option>
                            <option value="name_desc" <?= $sort === 'name_desc' ? 'selected' : '' ?>>Nama Z-A</option>
                            <option value="sku_asc" <?= $sort === 'sku_asc' ? 'selected' : '' ?>>SKU A-Z</option>
                            <option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>Terbaru</option>
                        </select>
                    </div>
                </div>
            </div>
            <div class="stoq-modal-footer">
                <a href="/products" class="btn btn-outline"><?= esc(lang('App.reset')) ?></a>
                <button type="submit" class="btn btn-primary"><?= esc(lang('App.filter')) ?></button>
            </div>
        </form>
    </div>
</div>

<?php if ($products === []): ?>
    <?= view('partials/_empty_state', [
        'variant'     => 'product',
        'title'       => 'Belum ada produk pada filter ini',
        'description' => 'Tambahkan produk pertama agar siap dicatat dalam transaksi masuk & keluar.',
        'ctaLabel'    => '+ Tambah Produk',
        'ctaModal'    => 'modalCreateProduct',
    ]) ?>
<?php else: ?>
    <div class="stoq-wh-folder-grid">
        <?php foreach ($products as $p): ?>
            <?php $isArchived = $p['archived_at'] !== null; ?>
            <a href="/products/<?= esc($p['uuid']) ?>"
               class="stoq-inv-folder stoq-inv-folder--violet <?= $isArchived ? 'is-archived' : '' ?>"
               data-detail-drawer
               data-drawer-title="Detail Produk">
                <div class="stoq-wh-folder-top">
                    <span class="stoq-inv-folder-code"><?= esc($p['sku']) ?></span>
                    <span title="<?= $isArchived ? 'Diarsipkan' : 'Aktif' ?>" style="font-size:11px;"><?= $isArchived ? '○' : '●' ?></span>
                </div>
                <div>
                    <div class="stoq-inv-folder-name"><?= esc($p['name']) ?></div>
                    <div class="stoq-inv-folder-sub"><?= esc($p['unit_name']) ?> · <?= esc(format_idr($p['selling_price'] ?? 0)) ?></div>
                </div>
            </a>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php if ($pager !== null): ?>
    <?= view('partials/_pagination', [
        'baseUrl'     => '/products',
        'queryParams' => ['q' => $search, 'category_id' => $categoryId, 'archive' => $archive, 'sort' => $sort],
        'pager'       => $pager,
        'perPage'     => $perPage ?? 25,
    ]) ?>
<?php endif; ?>

<!-- Modal Tambah Produk -->
<div class="stoq-modal-backdrop" id="modalCreateProduct" role="dialog" aria-modal="true" aria-labelledby="modalCreateProductTitle">
    <div class="stoq-modal stoq-modal-lg">
        <div class="stoq-modal-handle" aria-hidden="true"></div>
        <div class="stoq-modal-header">
            <h2 class="stoq-modal-title" id="modalCreateProductTitle"><?= esc(lang('Catalog.productCreateTitle')) ?></h2>
            <button type="button" class="stoq-modal-close" data-modal-close aria-label="Tutup">&times;</button>
        </div>
        <div class="stoq-modal-body">
            <form method="post" action="/products">
                <?= csrf_field() ?>
                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label" for="create_prod_sku">SKU</label>
                        <input class="form-input mono" type="text" id="create_prod_sku" name="sku" value="<?= esc((string) old('sku', $defaultSku ?? '')) ?>" required>
                        <?php if (! empty($errors['sku'])): ?>
                            <div class="field-error"><?= esc($errors['sku']) ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="create_prod_barcode">Barcode (opsional)</label>
                        <input class="form-input mono" type="text" id="create_prod_barcode" name="barcode" value="<?= esc((string) old('barcode')) ?>">
                        <?php if (! empty($errors['barcode'])): ?>
                            <div class="field-error"><?= esc($errors['barcode']) ?></div>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label" for="create_prod_name">Nama Produk</label>
                    <input class="form-input" type="text" id="create_prod_name" name="name" value="<?= esc((string) old('name')) ?>" required>
                    <?php if (! empty($errors['name'])): ?>
                        <div class="field-error"><?= esc($errors['name']) ?></div>
                    <?php endif; ?>
                </div>
                <div class="form-grid-2" style="grid-template-columns: repeat(3, minmax(0, 1fr));">
                    <div class="form-group">
                        <label class="form-label" for="create_prod_cat">Kategori</label>
                        <select class="form-input" id="create_prod_cat" name="category_id">
                            <option value="">Tanpa Kategori</option>
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?= (int) $cat['id'] ?>" <?= (string) old('category_id') === (string) $cat['id'] ? 'selected' : '' ?>>
                                    <?= esc($cat['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="create_prod_unit">Satuan</label>
                        <select class="form-input" id="create_prod_unit" name="unit_id" required>
                            <option value="">Pilih Satuan</option>
                            <?php foreach ($units as $unit): ?>
                                <option value="<?= (int) $unit['id'] ?>" <?= (string) old('unit_id') === (string) $unit['id'] ? 'selected' : '' ?>>
                                    <?= esc($unit['name']) ?><?= (int) $unit['allow_decimal'] === 1 ? ' (desimal)' : '' ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?php if (! empty($errors['unit_id'])): ?>
                            <div class="field-error"><?= esc($errors['unit_id']) ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="create_prod_min">Min. Stok Default</label>
                        <input class="form-input" type="text" id="create_prod_min" name="default_min_stock" value="<?= esc((string) old('default_min_stock', '0')) ?>">
                    </div>
                </div>
                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label" for="create_prod_purchase_price">Harga Beli (Rp)</label>
                        <input class="form-input" type="number" step="0.01" min="0" id="create_prod_purchase_price" name="purchase_price" value="<?= esc((string) old('purchase_price', '0')) ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="create_prod_selling_price">Harga Jual (Rp)</label>
                        <input class="form-input" type="number" step="0.01" min="0" id="create_prod_selling_price" name="selling_price" value="<?= esc((string) old('selling_price', '0')) ?>">
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label" for="create_prod_desc">Deskripsi (opsional)</label>
                    <textarea class="form-input" id="create_prod_desc" name="description" rows="3"><?= esc((string) old('description')) ?></textarea>
                </div>
                <div class="stoq-modal-footer">
                    <button type="button" class="btn btn-outline" data-modal-close><?= esc(lang('App.cancel')) ?></button>
                    <button type="submit" class="btn btn-primary"><?= esc(lang('App.save')) ?></button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Ubah Produk -->
<div class="stoq-modal-backdrop" id="modalEditProduct" role="dialog" aria-modal="true" aria-labelledby="modalEditProductTitle">
    <div class="stoq-modal stoq-modal-lg">
        <div class="stoq-modal-handle" aria-hidden="true"></div>
        <div class="stoq-modal-header">
            <h2 class="stoq-modal-title" id="modalEditProductTitle"><?= esc(lang('Catalog.productEditTitle')) ?></h2>
            <button type="button" class="stoq-modal-close" data-modal-close aria-label="Tutup">&times;</button>
        </div>
        <div class="stoq-modal-body">
            <form method="post" action="/products/0" id="formEditProduct">
                <?= csrf_field() ?>
                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label" for="edit_prod_sku">SKU</label>
                        <input class="form-input mono" type="text" id="edit_prod_sku" name="sku" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="edit_prod_barcode">Barcode (opsional)</label>
                        <input class="form-input mono" type="text" id="edit_prod_barcode" name="barcode">
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label" for="edit_prod_name">Nama Produk</label>
                    <input class="form-input" type="text" id="edit_prod_name" name="name" required>
                </div>
                <div class="form-grid-2" style="grid-template-columns: repeat(3, minmax(0, 1fr));">
                    <div class="form-group">
                        <label class="form-label" for="edit_prod_cat">Kategori</label>
                        <select class="form-input" id="edit_prod_cat" name="category_id">
                            <option value="">Tanpa Kategori</option>
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?= (int) $cat['id'] ?>"><?= esc($cat['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="edit_prod_unit">Satuan</label>
                        <select class="form-input" id="edit_prod_unit" name="unit_id" required>
                            <?php foreach ($units as $unit): ?>
                                <option value="<?= (int) $unit['id'] ?>">
                                    <?= esc($unit['name']) ?><?= (int) $unit['allow_decimal'] === 1 ? ' (desimal)' : '' ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="edit_prod_min">Min. Stok Default</label>
                        <input class="form-input" type="text" id="edit_prod_min" name="default_min_stock">
                    </div>
                </div>
                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label" for="edit_prod_purchase_price">Harga Beli (Rp)</label>
                        <input class="form-input" type="number" step="0.01" min="0" id="edit_prod_purchase_price" name="purchase_price">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="edit_prod_selling_price">Harga Jual (Rp)</label>
                        <input class="form-input" type="number" step="0.01" min="0" id="edit_prod_selling_price" name="selling_price">
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label" for="edit_prod_desc">Deskripsi (opsional)</label>
                    <textarea class="form-input" id="edit_prod_desc" name="description" rows="3"></textarea>
                </div>
                <div class="stoq-modal-footer">
                    <button type="button" class="btn btn-outline" data-modal-close><?= esc(lang('App.cancel')) ?></button>
                    <button type="submit" class="btn btn-primary"><?= esc(lang('App.save')) ?></button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
document.querySelectorAll('.js-edit-product').forEach(function (btn) {
    btn.addEventListener('click', function () {
        document.getElementById('formEditProduct').action = '/products/' + btn.getAttribute('data-id');
        document.getElementById('edit_prod_sku').value = btn.getAttribute('data-sku') || '';
        document.getElementById('edit_prod_barcode').value = btn.getAttribute('data-barcode') || '';
        document.getElementById('edit_prod_name').value = btn.getAttribute('data-name') || '';
        document.getElementById('edit_prod_cat').value = btn.getAttribute('data-category-id') || '';
        document.getElementById('edit_prod_unit').value = btn.getAttribute('data-unit-id') || '';
        document.getElementById('edit_prod_min').value = btn.getAttribute('data-min-stock') || '0';
        document.getElementById('edit_prod_purchase_price').value = btn.getAttribute('data-purchase-price') || '0';
        document.getElementById('edit_prod_selling_price').value = btn.getAttribute('data-selling-price') || '0';
        document.getElementById('edit_prod_desc').value = btn.getAttribute('data-description') || '';
        window.stoqModal.open('modalEditProduct');
    });
});
</script>

<div class="stoq-fab-wrap">
    <button type="button" class="stoq-fab-main" data-modal-open="modalCreateProduct" aria-label="Tambah Produk" title="Tambah Produk">
        <svg class="stoq-fab-plus" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
        </svg>
    </button>
</div>
<?= $this->endSection() ?>
