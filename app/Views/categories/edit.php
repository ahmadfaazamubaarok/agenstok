<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<div class="page-header">
    <h1 class="page-title">Ubah Kategori</h1>
    <a href="/categories" class="btn btn-outline"><?= esc(lang('App.back')) ?></a>
</div>

<div class="card" style="max-width: 480px;">
    <form method="post" action="/categories/<?= esc($category['uuid']) ?>">
        <?= csrf_field() ?>
        <div class="form-group">
            <label class="form-label" for="name">Nama Kategori</label>
            <input class="form-input" type="text" id="name" name="name" value="<?= esc((string) old('name', $category['name'])) ?>" required>
            <?php if (! empty($errors['name'])): ?>
                <div class="field-error"><?= esc($errors['name']) ?></div>
            <?php endif; ?>
        </div>
        <button type="submit" class="btn btn-primary"><?= esc(lang('App.save')) ?></button>
    </form>
</div>
<?= $this->endSection() ?>
