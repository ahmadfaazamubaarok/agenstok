<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<?php $dec = (int) $product['allow_decimal'] === 1 ? 3 : 0; ?>
<div class="page-header">
    <div>
        <h1 class="page-title"><?= esc($product['name']) ?></h1>
        <div class="mono" style="color:var(--color-ink-muted);margin-top:4px;">SKU: <?= esc($product['sku']) ?></div>
    </div>
    <div style="display:flex;gap:var(--space-sm);flex-wrap:wrap;">
        <?= ask_agent_button('Analisis stok produk ' . $product['name'] . ' (SKU ' . $product['sku'] . ') di semua gudang: berapa stoknya sekarang, bagaimana pergerakannya 30 hari terakhir, apakah sering habis, dan apakah perlu restock?') ?>
        <button type="button" class="btn btn-outline" data-modal-open="modalEditProduct"><?= esc(lang('App.edit')) ?></button>
        <?php if ($product['archived_at'] === null): ?>
            <form method="post" action="/products/<?= esc($product['uuid']) ?>/archive" data-confirm="Arsipkan produk ini?">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-danger">Arsipkan</button>
            </form>
        <?php else: ?>
            <form method="post" action="/products/<?= esc($product['uuid']) ?>/restore">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-primary">Aktifkan Kembali</button>
            </form>
        <?php endif; ?>
        <a href="/products" class="btn btn-outline"><?= esc(lang('App.back')) ?></a>
    </div>
</div>

<div class="detail-grid">
    <div class="card">
        <h2 style="margin:0 0 var(--space-md);font-size:18px;">Informasi Produk</h2>
        <div class="dl-row">
            <span class="dl-label">Status</span>
            <span class="dl-value">
                <?php if ($product['archived_at'] !== null): ?>
                    <span class="badge badge-inactive">○ Diarsipkan</span>
                <?php else: ?>
                    <span class="badge badge-active">● Aktif</span>
                <?php endif; ?>
            </span>
        </div>
        <div class="dl-row">
            <span class="dl-label">Barcode</span>
            <span class="dl-value mono"><?= esc($product['barcode'] ?? '—') ?></span>
        </div>
        <div class="dl-row">
            <span class="dl-label">Kategori</span>
            <span class="dl-value"><?= esc($product['category_name'] ?? '—') ?></span>
        </div>
        <div class="dl-row">
            <span class="dl-label">Satuan</span>
            <span class="dl-value"><?= esc($product['unit_name']) ?></span>
        </div>
        <div class="dl-row">
            <span class="dl-label">Min. Stok Default</span>
            <span class="dl-value"><?= esc(format_id_number($product['default_min_stock'], $dec)) ?> <?= esc($product['unit_name']) ?></span>
        </div>
        <?php $prodSupplier = ! empty($product['default_supplier_id']) ? (new \App\Libraries\SupplierService())->find((int) \App\Libraries\TenantContext::id(), (int) $product['default_supplier_id']) : null; ?>
        <div class="dl-row">
            <span class="dl-label">Supplier utama</span>
            <span class="dl-value"><?php if ($prodSupplier !== null): ?><a href="/suppliers/<?= esc($prodSupplier['uuid']) ?>"><?= esc($prodSupplier['name']) ?></a><?php else: ?><a href="/suppliers">Atur supplier</a><?php endif; ?></span>
        </div>
        <div class="dl-row">
            <span class="dl-label">Harga Beli</span>
            <span class="dl-value"><?= esc(format_idr($product['purchase_price'] ?? 0)) ?></span>
        </div>
        <div class="dl-row">
            <span class="dl-label">Harga Jual</span>
            <span class="dl-value"><?= esc(format_idr($product['selling_price'] ?? 0)) ?></span>
        </div>
    </div>

    <div class="card">
        <h2 style="margin:0 0 var(--space-md);font-size:18px;">Total Stok Semua Gudang</h2>
        <div class="kpi-value" style="margin-bottom:var(--space-sm);">
            <?= esc(format_id_number($totalStock, $dec)) ?> <span style="font-size:16px;font-weight:500;"><?= esc($product['unit_name']) ?></span>
        </div>
        <?php if (! empty($product['description'])): ?>
            <p style="margin:0;color:var(--color-ink-muted);font-size:14px;"><?= esc($product['description']) ?></p>
        <?php endif; ?>
    </div>
</div>

<div class="table-wrap">
    <?php if ($stocks === []): ?>
        <div class="empty-state">Belum ada stok tercatat di gudang mana pun.</div>
    <?php else: ?>
        <table class="data-table">
            <thead>
                <tr>
                    <th>Kode</th>
                    <th>Gudang</th>
                    <th class="num">Stok</th>
                    <th class="num">Min. Stok</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($stocks as $st): ?>
                    <tr>
                        <td class="mono"><?= esc($st['warehouse_code']) ?></td>
                        <td><a href="/warehouses/<?= esc($st['warehouse_uuid']) ?>"><?= esc($st['warehouse_name']) ?></a></td>
                        <td class="num"><?= esc(format_id_number($st['quantity'], $dec)) ?> <?= esc($product['unit_name']) ?></td>
                        <td class="num"><?= esc(format_id_number($st['min_stock'], $dec)) ?> <?= esc($product['unit_name']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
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
            <form method="post" action="/products/<?= esc($product['uuid']) ?>">
                <?= csrf_field() ?>
                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label" for="edit_prod_sku">SKU</label>
                        <input class="form-input mono" type="text" id="edit_prod_sku" name="sku" value="<?= esc((string) old('sku', $product['sku'])) ?>" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="edit_prod_barcode">Barcode (opsional)</label>
                        <input class="form-input mono" type="text" id="edit_prod_barcode" name="barcode" value="<?= esc((string) old('barcode', $product['barcode'] ?? '')) ?>">
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label" for="edit_prod_name">Nama Produk</label>
                    <input class="form-input" type="text" id="edit_prod_name" name="name" value="<?= esc((string) old('name', $product['name'])) ?>" required>
                </div>
                <div class="form-grid-2" style="grid-template-columns: repeat(3, minmax(0, 1fr));">
                    <div class="form-group">
                        <label class="form-label" for="edit_prod_cat">Kategori</label>
                        <select class="form-input" id="edit_prod_cat" name="category_id">
                            <option value="">Tanpa Kategori</option>
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?= (int) $cat['id'] ?>" <?= (string) old('category_id', (string) ($product['category_id'] ?? '')) === (string) $cat['id'] ? 'selected' : '' ?>>
                                    <?= esc($cat['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="edit_prod_unit">Satuan</label>
                        <select class="form-input" id="edit_prod_unit" name="unit_id" <?= $unitLocked ? 'disabled' : 'required' ?>>
                            <?php foreach ($units as $unit): ?>
                                <option value="<?= (int) $unit['id'] ?>" <?= (string) old('unit_id', (string) $product['unit_id']) === (string) $unit['id'] ? 'selected' : '' ?>>
                                    <?= esc($unit['name']) ?><?= (int) $unit['allow_decimal'] === 1 ? ' (desimal)' : '' ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?php if ($unitLocked): ?>
                            <input type="hidden" name="unit_id" value="<?= (int) $product['unit_id'] ?>">
                        <?php endif; ?>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="edit_prod_min">Min. Stok Default</label>
                        <input class="form-input" type="text" id="edit_prod_min" name="default_min_stock" value="<?= esc((string) old('default_min_stock', $dec > 0 ? $product['default_min_stock'] : (int) $product['default_min_stock'])) ?>">
                    </div>
                </div>
                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label" for="edit_prod_purchase_price">Harga Beli (Rp)</label>
                        <input class="form-input" type="number" step="0.01" min="0" id="edit_prod_purchase_price" name="purchase_price" value="<?= esc((string) old('purchase_price', (string) ($product['purchase_price'] ?? '0'))) ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="edit_prod_selling_price">Harga Jual (Rp)</label>
                        <input class="form-input" type="number" step="0.01" min="0" id="edit_prod_selling_price" name="selling_price" value="<?= esc((string) old('selling_price', (string) ($product['selling_price'] ?? '0'))) ?>">
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label" for="edit_prod_desc">Deskripsi (opsional)</label>
                    <textarea class="form-input" id="edit_prod_desc" name="description" rows="3"><?= esc((string) old('description', $product['description'] ?? '')) ?></textarea>
                </div>
                <div class="stoq-modal-footer">
                    <button type="button" class="btn btn-outline" data-modal-close><?= esc(lang('App.cancel')) ?></button>
                    <button type="submit" class="btn btn-primary"><?= esc(lang('App.save')) ?></button>
                </div>
            </form>
        </div>
    </div>
</div>
<?= $this->endSection() ?>
