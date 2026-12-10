<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<div class="page-header">
    <div>
        <h1 class="page-title"><?= esc($warehouse['name']) ?></h1>
        <div class="mono" style="color:var(--color-ink-muted);margin-top:4px;"><?= esc($warehouse['code']) ?></div>
    </div>
    <div style="display:flex;gap:var(--space-sm);flex-wrap:wrap;">
        <button type="button" class="btn btn-outline" data-modal-open="modalEditWarehouse"><?= esc(lang('App.edit')) ?></button>
        <?php if ($warehouse['archived_at'] === null): ?>
            <form method="post" action="/warehouses/<?= esc($warehouse['uuid']) ?>/archive" data-confirm="Arsipkan gudang ini?">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-danger">Arsipkan</button>
            </form>
        <?php else: ?>
            <form method="post" action="/warehouses/<?= esc($warehouse['uuid']) ?>/restore">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-primary">Aktifkan Kembali</button>
            </form>
        <?php endif; ?>
        <a href="/warehouses" class="btn btn-outline"><?= esc(lang('App.back')) ?></a>
    </div>
</div>

<div class="detail-grid">
    <div class="card">
        <h2 style="margin:0 0 var(--space-md);font-size:18px;">Informasi Gudang</h2>
        <div class="dl-row">
            <span class="dl-label">Status</span>
            <span class="dl-value">
                <?php if ($warehouse['archived_at'] !== null): ?>
                    <span class="badge badge-inactive">○ Diarsipkan</span>
                <?php elseif ((int) $warehouse['is_active'] === 1): ?>
                    <span class="badge badge-active">● Aktif</span>
                <?php else: ?>
                    <span class="badge badge-suspended">▲ Nonaktif</span>
                <?php endif; ?>
            </span>
        </div>
        <div class="dl-row">
            <span class="dl-label">Telepon</span>
            <span class="dl-value"><?= esc($warehouse['phone'] ?? '—') ?></span>
        </div>
        <div class="dl-row">
            <span class="dl-label">Alamat</span>
            <span class="dl-value"><?= esc($warehouse['address'] ?? '—') ?></span>
        </div>
        <div class="dl-row">
            <span class="dl-label"><?= esc(lang('App.createdAt')) ?></span>
            <span class="dl-value"><?= esc(format_wib($warehouse['created_at'] ?? null)) ?></span>
        </div>
    </div>

    <div class="card">
        <h2 style="margin:0 0 var(--space-md);font-size:18px;">Admin Ditugaskan</h2>
        <?php if ($assignedAdmins === []): ?>
            <p style="margin:0;color:var(--color-ink-muted);font-size:14px;">Belum ada Warehouse Admin yang ditugaskan.</p>
        <?php else: ?>
            <?php foreach ($assignedAdmins as $admin): ?>
                <div class="dl-row">
                    <span><?= esc($admin['name']) ?></span>
                    <span class="mono"><?= esc($admin['email']) ?></span>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<div class="table-wrap">
    <?php if ($stocks === []): ?>
        <div class="empty-state">Belum ada stok tercatat di gudang ini.</div>
    <?php else: ?>
        <table class="data-table">
            <thead>
                <tr>
                    <th>SKU</th>
                    <th>Produk</th>
                    <th class="num">Stok</th>
                    <th class="num">Min. Stok</th>
                    <th>Satuan</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($stocks as $st): ?>
                    <?php $dec = (int) $st['allow_decimal'] === 1 ? 3 : 0; ?>
                    <tr>
                        <td class="mono"><?= esc($st['sku']) ?></td>
                        <td><a href="/products/<?= (int) $st['product_id'] ?>"><?= esc($st['product_name']) ?></a></td>
                        <td class="num"><?= esc(format_id_number($st['quantity'], $dec)) ?></td>
                        <td class="num"><?= esc(format_id_number($st['min_stock'], $dec)) ?></td>
                        <td><?= esc($st['unit_name']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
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
            <form method="post" action="/warehouses/<?= esc($warehouse['uuid']) ?>">
                <?= csrf_field() ?>
                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label" for="edit_wh_code">Kode Gudang</label>
                        <input class="form-input mono" type="text" id="edit_wh_code" name="code" value="<?= esc((string) old('code', $warehouse['code'])) ?>" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="edit_wh_name">Nama Gudang</label>
                        <input class="form-input" type="text" id="edit_wh_name" name="name" value="<?= esc((string) old('name', $warehouse['name'])) ?>" required>
                    </div>
                </div>
                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label" for="edit_wh_phone">Telepon</label>
                        <input class="form-input" type="text" id="edit_wh_phone" name="phone" value="<?= esc((string) old('phone', $warehouse['phone'] ?? '')) ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="edit_wh_active">Status Operasional</label>
                        <select class="form-input" id="edit_wh_active" name="is_active">
                            <option value="1" <?= (string) old('is_active', (string) $warehouse['is_active']) === '1' ? 'selected' : '' ?>>Aktif</option>
                            <option value="0" <?= (string) old('is_active', (string) $warehouse['is_active']) === '0' ? 'selected' : '' ?>>Nonaktif</option>
                        </select>
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label" for="edit_wh_address">Alamat</label>
                    <textarea class="form-input" id="edit_wh_address" name="address" rows="3"><?= esc((string) old('address', $warehouse['address'] ?? '')) ?></textarea>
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
