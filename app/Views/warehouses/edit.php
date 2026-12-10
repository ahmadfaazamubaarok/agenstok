<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<div class="page-header">
    <h1 class="page-title"><?= esc(lang('Catalog.warehouseEditTitle')) ?></h1>
    <a href="/warehouses/<?= esc($warehouse['uuid']) ?>" class="btn btn-outline"><?= esc(lang('App.back')) ?></a>
</div>

<div class="card" style="max-width: 640px;">
    <form method="post" action="/warehouses/<?= esc($warehouse['uuid']) ?>">
        <?= csrf_field() ?>

        <div class="form-grid-2">
            <div class="form-group">
                <label class="form-label" for="code">Kode Gudang</label>
                <input class="form-input mono" type="text" id="code" name="code" value="<?= esc((string) old('code', $warehouse['code'])) ?>" required>
                <?php if (! empty($errors['code'])): ?>
                    <div class="field-error"><?= esc($errors['code']) ?></div>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label class="form-label" for="name">Nama Gudang</label>
                <input class="form-input" type="text" id="name" name="name" value="<?= esc((string) old('name', $warehouse['name'])) ?>" required>
                <?php if (! empty($errors['name'])): ?>
                    <div class="field-error"><?= esc($errors['name']) ?></div>
                <?php endif; ?>
            </div>
        </div>

        <div class="form-grid-2">
            <div class="form-group">
                <label class="form-label" for="phone">Telepon</label>
                <input class="form-input" type="text" id="phone" name="phone" value="<?= esc((string) old('phone', (string) ($warehouse['phone'] ?? ''))) ?>">
            </div>

            <div class="form-group">
                <label class="form-label" for="is_active">Status Operasional</label>
                <select class="form-input" id="is_active" name="is_active">
                    <option value="1" <?= (string) old('is_active', (string) $warehouse['is_active']) === '1' ? 'selected' : '' ?>>Aktif</option>
                    <option value="0" <?= (string) old('is_active', (string) $warehouse['is_active']) === '0' ? 'selected' : '' ?>>Nonaktif</option>
                </select>
            </div>
        </div>

        <div class="form-group">
            <label class="form-label" for="address">Alamat</label>
            <textarea class="form-input" id="address" name="address" rows="3"><?= esc((string) old('address', (string) ($warehouse['address'] ?? ''))) ?></textarea>
        </div>

        <div style="display:flex;gap:var(--space-sm);">
            <button type="submit" class="btn btn-primary"><?= esc(lang('App.save')) ?></button>
            <a href="/warehouses/<?= esc($warehouse['uuid']) ?>" class="btn btn-outline"><?= esc(lang('App.cancel')) ?></a>
        </div>
    </form>
</div>
<?= $this->endSection() ?>
