<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<div class="page-header">
    <h1 class="page-title">Ubah Supplier</h1>
    <a href="/suppliers/<?= esc($supplier['uuid']) ?>" class="btn btn-outline"><?= esc(lang('App.back')) ?></a>
</div>
<div class="card" style="max-width:760px;">
    <form method="post" action="/suppliers/<?= esc($supplier['uuid']) ?>">
        <?= csrf_field() ?>
        <?= view('suppliers/_form', ['supplier' => $supplier, 'products' => $products, 'errors' => $errors, 'prefix' => 'edit']) ?>
        <div style="display:flex;gap:var(--space-sm);justify-content:flex-end;">
            <a href="/suppliers/<?= esc($supplier['uuid']) ?>" class="btn btn-outline"><?= esc(lang('App.cancel')) ?></a>
            <button type="submit" class="btn btn-primary"><?= esc(lang('App.save')) ?></button>
        </div>
    </form>
</div>
<?= $this->endSection() ?>
