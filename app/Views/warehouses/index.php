<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<div class="page-header">
    <h1 class="page-title"><?= esc(lang('Catalog.warehousesTitle')) ?></h1>
    <div class="stoq-desktop-actions">
        <button type="button" class="btn btn-primary" data-modal-open="modalCreateWarehouse">+ Tambah Gudang</button>
    </div>
</div>

<?php $activeFilterCount = ($search !== '' ? 1 : 0) + ($archive !== 'active' ? 1 : 0); ?>
<div class="stoq-filter-trigger-bar">
    <button type="button" class="btn btn-outline" data-modal-open="modalFilterWarehouses">
        <svg width="16" height="16" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 3c2.755 0 5.455.232 8.083.678.533.09.917.556.917 1.096v1.044a2.25 2.25 0 01-.659 1.591l-5.432 5.432a2.25 2.25 0 00-.659 1.591v2.927a2.25 2.25 0 01-1.244 2.013L9.75 21v-6.568a2.25 2.25 0 00-.659-1.591L3.659 7.409A2.25 2.25 0 013 5.818V4.774c0-.54.384-1.006.917-1.096A48.32 48.32 0 0112 3z" />
        </svg>
        <?= esc(lang('App.filter')) ?>
        <?php if ($activeFilterCount > 0): ?>
            <span class="stoq-filter-badge"><?= $activeFilterCount ?></span>
        <?php endif; ?>
    </button>
    <?php if ($activeFilterCount > 0): ?>
        <a href="/warehouses" class="btn btn-outline"><?= esc(lang('App.reset')) ?></a>
    <?php endif; ?>
</div>

<div class="stoq-modal-backdrop" id="modalFilterWarehouses" role="dialog" aria-modal="true" aria-labelledby="modalFilterWarehousesTitle">
    <div class="stoq-modal">
        <div class="stoq-modal-handle" aria-hidden="true"></div>
        <div class="stoq-modal-header">
            <h2 class="stoq-modal-title" id="modalFilterWarehousesTitle">Filter Gudang</h2>
            <button type="button" class="stoq-modal-close" data-modal-close aria-label="Tutup">&times;</button>
        </div>
        <form method="get" action="/warehouses">
            <div class="stoq-modal-body">
                <div class="form-group">
                    <label class="form-label" for="filter_wh_q">Cari Gudang</label>
                    <input type="search" id="filter_wh_q" name="q" value="<?= esc($search) ?>" class="form-input" placeholder="Cari nama atau kode gudang...">
                </div>
                <div class="form-group">
                    <label class="form-label" for="filter_wh_archive">Status Arsip</label>
                    <select id="filter_wh_archive" name="archive" class="form-input">
                        <option value="active" <?= $archive === 'active' ? 'selected' : '' ?>>Aktif</option>
                        <option value="archived" <?= $archive === 'archived' ? 'selected' : '' ?>>Diarsipkan</option>
                        <option value="all" <?= $archive === 'all' ? 'selected' : '' ?>>Semua</option>
                    </select>
                </div>
            </div>
            <div class="stoq-modal-footer">
                <a href="/warehouses" class="btn btn-outline"><?= esc(lang('App.reset')) ?></a>
                <button type="submit" class="btn btn-primary"><?= esc(lang('App.filter')) ?></button>
            </div>
        </form>
    </div>
</div>

<?php if ($warehouses === []): ?>
    <?= view('partials/_empty_state', [
        'variant'     => 'warehouse',
        'title'       => 'Belum ada gudang pada filter ini',
        'description' => 'Buat gudang pertama untuk mulai menyimpan dan memantau stok barang.',
        'ctaLabel'    => '+ Tambah Gudang',
        'ctaModal'    => 'modalCreateWarehouse',
    ]) ?>
<?php else: ?>
    <div class="stoq-wh-folder-grid">
        <?php foreach ($warehouses as $w): ?>
            <?php $isArchived = $w['archived_at'] !== null; ?>
            <a href="/warehouses/<?= esc($w['uuid']) ?>"
               class="stoq-inv-folder stoq-inv-folder--slate <?= $isArchived ? 'is-archived' : '' ?>"
               data-detail-drawer
               data-drawer-title="Detail Gudang">
                <div class="stoq-wh-folder-top">
                    <span class="stoq-inv-folder-code"><?= esc($w['code']) ?></span>
                    <?php if ($isArchived): ?>
                        <span title="Diarsipkan" style="font-size:11px;">○</span>
                    <?php elseif ((int) $w['is_active'] === 1): ?>
                        <span title="Aktif" style="font-size:11px;">●</span>
                    <?php else: ?>
                        <span title="Nonaktif" style="font-size:11px;">▲</span>
                    <?php endif; ?>
                </div>
                <div>
                    <div class="stoq-inv-folder-name"><?= esc($w['name']) ?></div>
                    <?php if (! empty($w['address']) || ! empty($w['phone'])): ?>
                        <div class="stoq-inv-folder-sub"><?= esc(! empty($w['address']) ? $w['address'] : $w['phone']) ?></div>
                    <?php endif; ?>
                </div>
            </a>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php if ($pager !== null): ?>
    <?= view('partials/_pagination', [
        'baseUrl'     => '/warehouses',
        'queryParams' => ['q' => $search, 'archive' => $archive],
        'pager'       => $pager,
        'perPage'     => $perPage ?? 25,
    ]) ?>
<?php endif; ?>

<!-- Modal Tambah Gudang -->
<div class="stoq-modal-backdrop" id="modalCreateWarehouse" role="dialog" aria-modal="true" aria-labelledby="modalCreateWarehouseTitle">
    <div class="stoq-modal">
        <div class="stoq-modal-handle" aria-hidden="true"></div>
        <div class="stoq-modal-header">
            <h2 class="stoq-modal-title" id="modalCreateWarehouseTitle"><?= esc(lang('Catalog.warehouseCreateTitle')) ?></h2>
            <button type="button" class="stoq-modal-close" data-modal-close aria-label="Tutup">&times;</button>
        </div>
        <div class="stoq-modal-body">
            <form method="post" action="/warehouses">
                <?= csrf_field() ?>
                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label" for="create_wh_code">Kode Gudang</label>
                        <input class="form-input mono" type="text" id="create_wh_code" name="code" value="<?= esc((string) old('code', $defaultCode ?? '')) ?>" placeholder="GDG-01" required>
                        <?php if (! empty($errors['code'])): ?>
                            <div class="field-error"><?= esc($errors['code']) ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="create_wh_name">Nama Gudang</label>
                        <input class="form-input" type="text" id="create_wh_name" name="name" value="<?= esc((string) old('name')) ?>" required>
                        <?php if (! empty($errors['name'])): ?>
                            <div class="field-error"><?= esc($errors['name']) ?></div>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label" for="create_wh_phone">Telepon</label>
                    <input class="form-input" type="text" id="create_wh_phone" name="phone" value="<?= esc((string) old('phone')) ?>">
                </div>
                <div class="form-group">
                    <label class="form-label" for="create_wh_address">Alamat</label>
                    <textarea class="form-input" id="create_wh_address" name="address" rows="3"><?= esc((string) old('address')) ?></textarea>
                </div>
                <div class="stoq-modal-footer">
                    <button type="button" class="btn btn-outline" data-modal-close><?= esc(lang('App.cancel')) ?></button>
                    <button type="submit" class="btn btn-primary"><?= esc(lang('App.save')) ?></button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Ubah Gudang -->
<div class="stoq-modal-backdrop" id="modalEditWarehouse" role="dialog" aria-modal="true" aria-labelledby="modalEditWarehouseTitle">
    <div class="stoq-modal">
        <div class="stoq-modal-handle" aria-hidden="true"></div>
        <div class="stoq-modal-header">
            <h2 class="stoq-modal-title" id="modalEditWarehouseTitle"><?= esc(lang('Catalog.warehouseEditTitle')) ?></h2>
            <button type="button" class="stoq-modal-close" data-modal-close aria-label="Tutup">&times;</button>
        </div>
        <div class="stoq-modal-body">
            <form method="post" action="/warehouses/0" id="formEditWarehouse">
                <?= csrf_field() ?>
                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label" for="edit_wh_code">Kode Gudang</label>
                        <input class="form-input mono" type="text" id="edit_wh_code" name="code" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="edit_wh_name">Nama Gudang</label>
                        <input class="form-input" type="text" id="edit_wh_name" name="name" required>
                    </div>
                </div>
                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label" for="edit_wh_phone">Telepon</label>
                        <input class="form-input" type="text" id="edit_wh_phone" name="phone">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="edit_wh_active">Status Operasional</label>
                        <select class="form-input" id="edit_wh_active" name="is_active">
                            <option value="1">Aktif</option>
                            <option value="0">Nonaktif</option>
                        </select>
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label" for="edit_wh_address">Alamat</label>
                    <textarea class="form-input" id="edit_wh_address" name="address" rows="3"></textarea>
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
document.querySelectorAll('.js-edit-warehouse').forEach(function (btn) {
    btn.addEventListener('click', function () {
        document.getElementById('formEditWarehouse').action = '/warehouses/' + btn.getAttribute('data-id');
        document.getElementById('edit_wh_code').value = btn.getAttribute('data-code') || '';
        document.getElementById('edit_wh_name').value = btn.getAttribute('data-name') || '';
        document.getElementById('edit_wh_phone').value = btn.getAttribute('data-phone') || '';
        document.getElementById('edit_wh_address').value = btn.getAttribute('data-address') || '';
        document.getElementById('edit_wh_active').value = btn.getAttribute('data-active') || '1';
        window.stoqModal.open('modalEditWarehouse');
    });
});
</script>

<div class="stoq-fab-wrap">
    <button type="button" class="stoq-fab-main" data-modal-open="modalCreateWarehouse" aria-label="Tambah Gudang" title="Tambah Gudang">
        <svg class="stoq-fab-plus" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
        </svg>
    </button>
</div>
<?= $this->endSection() ?>
