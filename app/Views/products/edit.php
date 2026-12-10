<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<div class="page-header">
    <h1 class="page-title"><?= esc(lang('Catalog.productEditTitle')) ?></h1>
    <a href="/products/<?= esc($product['uuid']) ?>" class="btn btn-outline"><?= esc(lang('App.back')) ?></a>
</div>

<div class="card" style="max-width: 720px;">
    <form method="post" action="/products/<?= esc($product['uuid']) ?>">
        <?= csrf_field() ?>

        <div class="form-grid-2">
            <div class="form-group">
                <label class="form-label" for="sku">SKU</label>
                <input class="form-input mono" type="text" id="sku" name="sku" value="<?= esc((string) old('sku', $product['sku'])) ?>" required>
                <?php if (! empty($errors['sku'])): ?>
                    <div class="field-error"><?= esc($errors['sku']) ?></div>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label class="form-label" for="barcode">Barcode (opsional)</label>
                <input class="form-input mono" type="text" id="barcode" name="barcode" value="<?= esc((string) old('barcode', (string) ($product['barcode'] ?? ''))) ?>">
                <?php if (! empty($errors['barcode'])): ?>
                    <div class="field-error"><?= esc($errors['barcode']) ?></div>
                <?php endif; ?>
            </div>
        </div>

        <div class="form-group">
            <label class="form-label" for="name">Nama Produk</label>
            <input class="form-input" type="text" id="name" name="name" value="<?= esc((string) old('name', $product['name'])) ?>" required>
            <?php if (! empty($errors['name'])): ?>
                <div class="field-error"><?= esc($errors['name']) ?></div>
            <?php endif; ?>
        </div>

        <div class="form-grid-2" style="grid-template-columns: repeat(3, minmax(0, 1fr));">
            <div class="form-group">
                <label class="form-label" for="category_id">Kategori</label>
                <select class="form-input" id="category_id" name="category_id">
                    <option value="">Tanpa Kategori</option>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?= (int) $cat['id'] ?>" <?= (string) old('category_id', (string) ($product['category_id'] ?? '')) === (string) $cat['id'] ? 'selected' : '' ?>>
                            <?= esc($cat['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if (! empty($errors['category_id'])): ?>
                    <div class="field-error"><?= esc($errors['category_id']) ?></div>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label class="form-label" for="unit_id">Satuan</label>
                <?php if ($unitLocked): ?>
                    <input type="hidden" name="unit_id" value="<?= (int) $product['unit_id'] ?>">
                    <input class="form-input" type="text" value="<?= esc($product['unit_name']) ?>" disabled>
                    <div class="form-hint">Satuan terkunci karena sudah ada transaksi.</div>
                <?php else: ?>
                    <select class="form-input" id="unit_id" name="unit_id" required>
                        <?php foreach ($units as $unit): ?>
                            <option value="<?= (int) $unit['id'] ?>" <?= (string) old('unit_id', (string) $product['unit_id']) === (string) $unit['id'] ? 'selected' : '' ?>>
                                <?= esc($unit['name']) ?><?= (int) $unit['allow_decimal'] === 1 ? ' (desimal)' : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                <?php endif; ?>
                <?php if (! empty($errors['unit_id'])): ?>
                    <div class="field-error"><?= esc($errors['unit_id']) ?></div>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label class="form-label" for="default_min_stock">Min. Stok Default</label>
                <input class="form-input" type="text" id="default_min_stock" name="default_min_stock" value="<?= esc((string) old('default_min_stock', (string) $product['default_min_stock'])) ?>">
                <?php if (! empty($errors['default_min_stock'])): ?>
                    <div class="field-error"><?= esc($errors['default_min_stock']) ?></div>
                <?php endif; ?>
            </div>
        </div>

        <div class="form-grid-2">
            <div class="form-group">
                <label class="form-label" for="purchase_price">Harga Beli (Rp)</label>
                <input class="form-input" type="number" step="0.01" min="0" id="purchase_price" name="purchase_price" value="<?= esc((string) old('purchase_price', (string) ($product['purchase_price'] ?? '0'))) ?>">
                <?php if (! empty($errors['purchase_price'])): ?>
                    <div class="field-error"><?= esc($errors['purchase_price']) ?></div>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label class="form-label" for="selling_price">Harga Jual (Rp)</label>
                <input class="form-input" type="number" step="0.01" min="0" id="selling_price" name="selling_price" value="<?= esc((string) old('selling_price', (string) ($product['selling_price'] ?? '0'))) ?>">
                <?php if (! empty($errors['selling_price'])): ?>
                    <div class="field-error"><?= esc($errors['selling_price']) ?></div>
                <?php endif; ?>
            </div>
        </div>

        <div class="form-group">
            <label class="form-label" for="description">Deskripsi (opsional)</label>
            <textarea class="form-input" id="description" name="description" rows="3"><?= esc((string) old('description', (string) ($product['description'] ?? ''))) ?></textarea>
        </div>

        <div style="display:flex;gap:var(--space-sm);">
            <button type="submit" class="btn btn-primary"><?= esc(lang('App.save')) ?></button>
            <a href="/products/<?= esc($product['uuid']) ?>" class="btn btn-outline"><?= esc(lang('App.cancel')) ?></a>
        </div>
    </form>
</div>
<?= $this->endSection() ?>
