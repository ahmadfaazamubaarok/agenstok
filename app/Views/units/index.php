<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<div class="page-header">
    <h1 class="page-title"><?= esc(lang('Catalog.unitsTitle')) ?></h1>
    <div class="stoq-desktop-actions">
        <button type="button" class="btn btn-primary" data-modal-open="modalCreateUnit">+ Tambah Satuan</button>
    </div>
</div>

<div class="stoq-live-results-pad" data-live-results="units">
<?php if ($units === []): ?>
    <?= view('partials/_empty_state', [
        'variant'     => 'default',
        'title'       => 'Belum ada satuan pada filter ini',
        'description' => 'Tambahkan satuan hitung barang seperti pcs, kg, dus, atau liter.',
        'ctaLabel'    => '+ Tambah Satuan',
        'ctaModal'    => 'modalCreateUnit',
    ]) ?>
<?php else: ?>
    <div class="stoq-wh-folder-grid">
        <?php foreach ($units as $u): ?>
            <?php $isArchived = $u['archived_at'] !== null; ?>
            <button type="button"
                    class="stoq-inv-folder stoq-inv-folder--sky js-edit-unit <?= $isArchived ? 'is-archived' : '' ?>"
                    data-id="<?= esc($u['uuid']) ?>"
                    data-name="<?= esc($u['name']) ?>"
                    data-decimal="<?= (int) $u['allow_decimal'] ?>"
                    data-archived="<?= $isArchived ? '1' : '0' ?>">
                <div class="stoq-wh-folder-top">
                    <span class="stoq-inv-folder-code"><?= (int) $u['allow_decimal'] === 1 ? 'Desimal' : 'Bulat' ?></span>
                    <span title="<?= $isArchived ? 'Diarsipkan' : 'Aktif' ?>" style="font-size:11px;"><?= $isArchived ? '○' : '●' ?></span>
                </div>
                <div class="stoq-inv-folder-name"><?= esc($u['name']) ?></div>
            </button>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
</div>

<div class="stoq-inv-search-wrap stoq-inv-search-wrap--with-fab">
    <form method="get" action="/units" class="stoq-inv-search" data-live-filter>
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

<!-- Modal Tambah Satuan -->
<div class="stoq-modal-backdrop" id="modalCreateUnit" role="dialog" aria-modal="true" aria-labelledby="modalCreateUnitTitle">
    <div class="stoq-modal">
        <div class="stoq-modal-handle" aria-hidden="true"></div>
        <div class="stoq-modal-header">
            <h2 class="stoq-modal-title" id="modalCreateUnitTitle">Tambah Satuan</h2>
            <button type="button" class="stoq-modal-close" data-modal-close aria-label="Tutup">&times;</button>
        </div>
        <div class="stoq-modal-body">
            <form method="post" action="/units">
                <?= csrf_field() ?>
                <div class="form-group">
                    <label class="form-label" for="create_unit_name">Nama Satuan</label>
                    <input class="form-input" type="text" id="create_unit_name" name="name" value="<?= esc((string) old('name')) ?>" placeholder="mis. dus, meter" required>
                    <?php if (! empty($errors['name'])): ?>
                        <div class="field-error"><?= esc($errors['name']) ?></div>
                    <?php endif; ?>
                </div>
                <div class="form-group">
                    <label style="display:flex;align-items:center;gap:8px;font-size:14px;cursor:pointer;">
                        <input type="checkbox" name="allow_decimal" value="1" <?= old('allow_decimal') ? 'checked' : '' ?>>
                        Izinkan angka desimal (mis. kg, liter)
                    </label>
                </div>
                <div class="stoq-modal-footer">
                    <button type="button" class="btn btn-outline" data-modal-close><?= esc(lang('App.cancel')) ?></button>
                    <button type="submit" class="btn btn-primary"><?= esc(lang('App.save')) ?></button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Ubah Satuan -->
<div class="stoq-modal-backdrop" id="modalEditUnit" role="dialog" aria-modal="true" aria-labelledby="modalEditUnitTitle">
    <div class="stoq-modal">
        <div class="stoq-modal-handle" aria-hidden="true"></div>
        <div class="stoq-modal-header">
            <h2 class="stoq-modal-title" id="modalEditUnitTitle">Ubah Satuan</h2>
            <button type="button" class="stoq-modal-close" data-modal-close aria-label="Tutup">&times;</button>
        </div>
        <div class="stoq-modal-body">
            <form method="post" action="/units/0" id="formEditUnit">
                <?= csrf_field() ?>
                <div class="form-group">
                    <label class="form-label" for="edit_unit_name">Nama Satuan</label>
                    <input class="form-input" type="text" id="edit_unit_name" name="name" required>
                </div>
                <div class="form-group">
                    <label style="display:flex;align-items:center;gap:8px;font-size:14px;cursor:pointer;">
                        <input type="checkbox" id="edit_unit_decimal" name="allow_decimal" value="1">
                        Izinkan angka desimal (mis. kg, liter)
                    </label>
                </div>
                <div class="stoq-modal-footer">
                    <button type="button" class="btn btn-outline" data-modal-close><?= esc(lang('App.cancel')) ?></button>
                    <button type="submit" class="btn btn-primary"><?= esc(lang('App.save')) ?></button>
                </div>
            </form>
            <form method="post" action="/units/0/archive" id="formArchiveUnit" style="margin-top:var(--space-md);padding-top:var(--space-md);border-top:1px solid var(--color-hairline-cloud);display:flex;justify-content:flex-end;">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-danger" id="btnArchiveUnit">Arsipkan</button>
            </form>
        </div>
    </div>
</div>

<script>
document.addEventListener('click', function (e) {
    var btn = e.target.closest('.js-edit-unit');
    if (!btn) return;
    var uuid = btn.getAttribute('data-id');
    var isArchived = btn.getAttribute('data-archived') === '1';
    document.getElementById('formEditUnit').action = '/units/' + uuid;
    document.getElementById('edit_unit_name').value = btn.getAttribute('data-name') || '';
    document.getElementById('edit_unit_decimal').checked = btn.getAttribute('data-decimal') === '1';

    var archForm = document.getElementById('formArchiveUnit');
    var archBtn = document.getElementById('btnArchiveUnit');
    if (isArchived) {
        archForm.action = '/units/' + uuid + '/restore';
        archForm.removeAttribute('data-confirm');
        archBtn.className = 'btn btn-outline';
        archBtn.textContent = 'Aktifkan Kembali';
    } else {
        archForm.action = '/units/' + uuid + '/archive';
        archForm.setAttribute('data-confirm', 'Arsipkan satuan ini?');
        archBtn.className = 'btn btn-danger';
        archBtn.textContent = 'Arsipkan';
    }
    window.stoqModal.open('modalEditUnit');
});
</script>

<div class="stoq-fab-wrap">
    <button type="button" class="stoq-fab-main" data-modal-open="modalCreateUnit" aria-label="Tambah Satuan" title="Tambah Satuan">
        <svg class="stoq-fab-plus" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
        </svg>
    </button>
</div>
<?= $this->endSection() ?>
