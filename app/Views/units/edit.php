<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<div class="page-header">
    <h1 class="page-title">Ubah Satuan</h1>
    <a href="/units" class="btn btn-outline"><?= esc(lang('App.back')) ?></a>
</div>

<div class="card" style="max-width: 480px;">
    <form method="post" action="/units/<?= esc($unit['uuid']) ?>">
        <?= csrf_field() ?>
        <div class="form-group">
            <label class="form-label" for="name">Nama Satuan</label>
            <input class="form-input" type="text" id="name" name="name" value="<?= esc((string) old('name', $unit['name'])) ?>" required>
            <?php if (! empty($errors['name'])): ?>
                <div class="field-error"><?= esc($errors['name']) ?></div>
            <?php endif; ?>
        </div>
        <div class="form-group">
            <label style="display:flex;align-items:center;gap:8px;font-size:14px;cursor:pointer;">
                <input type="checkbox" name="allow_decimal" value="1" <?= old('allow_decimal', (string) $unit['allow_decimal']) ? 'checked' : '' ?>>
                Izinkan angka desimal
            </label>
        </div>
        <button type="submit" class="btn btn-primary"><?= esc(lang('App.save')) ?></button>
    </form>
</div>
<?= $this->endSection() ?>
