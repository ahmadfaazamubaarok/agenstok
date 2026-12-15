<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<div class="page-header">
    <div>
        <h1 class="page-title">Stok Gudang: <?= esc($warehouse['name']) ?></h1>
        <div class="mono" style="color:var(--color-ink-muted);margin-top:4px;"><?= esc($warehouse['code']) ?></div>
    </div>
    <a href="/inventory" class="btn btn-outline">Matriks Semua Gudang</a>
</div>

<?php $activeFilterCount = ($search !== '' ? 1 : 0) + ($status !== '' ? 1 : 0); ?>
<div class="stoq-filter-trigger-bar">
    <button type="button" class="btn btn-outline" data-modal-open="modalFilterWhStock">
        <svg width="16" height="16" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 3c2.755 0 5.455.232 8.083.678.533.09.917.556.917 1.096v1.044a2.25 2.25 0 01-.659 1.591l-5.432 5.432a2.25 2.25 0 00-.659 1.591v2.927a2.25 2.25 0 01-1.244 2.013L9.75 21v-6.568a2.25 2.25 0 00-.659-1.591L3.659 7.409A2.25 2.25 0 013 5.818V4.774c0-.54.384-1.006.917-1.096A48.32 48.32 0 0112 3z" />
        </svg>
        <?= esc(lang('App.filter')) ?>
        <?php if ($activeFilterCount > 0): ?>
            <span class="stoq-filter-badge"><?= $activeFilterCount ?></span>
        <?php endif; ?>
    </button>
    <?php if ($activeFilterCount > 0): ?>
        <a href="/inventory/warehouse/<?= esc($warehouse['uuid']) ?>" class="btn btn-outline"><?= esc(lang('App.reset')) ?></a>
    <?php endif; ?>
</div>

<div class="stoq-modal-backdrop" id="modalFilterWhStock" role="dialog" aria-modal="true" aria-labelledby="modalFilterWhStockTitle">
    <div class="stoq-modal">
        <div class="stoq-modal-handle" aria-hidden="true"></div>
        <div class="stoq-modal-header">
            <h2 class="stoq-modal-title" id="modalFilterWhStockTitle">Filter Stok Gudang</h2>
            <button type="button" class="stoq-modal-close" data-modal-close aria-label="Tutup">&times;</button>
        </div>
        <form method="get" action="/inventory/warehouse/<?= esc($warehouse['uuid']) ?>">
            <div class="stoq-modal-body">
                <div class="form-group">
                    <label class="form-label" for="filter_ws_q">Cari Produk</label>
                    <input type="search" id="filter_ws_q" name="q" value="<?= esc($search) ?>" class="form-input" placeholder="Cari nama, SKU, atau barcode...">
                </div>
                <div class="form-group">
                    <label class="form-label" for="filter_ws_status">Status Stok</label>
                    <select id="filter_ws_status" name="status" class="form-input">
                        <option value="">Semua Status</option>
                        <option value="available" <?= $status === 'available' ? 'selected' : '' ?>>Tersedia</option>
                        <option value="low" <?= $status === 'low' ? 'selected' : '' ?>>Menipis</option>
                        <option value="out" <?= $status === 'out' ? 'selected' : '' ?>>Habis</option>
                    </select>
                </div>
            </div>
            <div class="stoq-modal-footer">
                <a href="/inventory/warehouse/<?= esc($warehouse['uuid']) ?>" class="btn btn-outline"><?= esc(lang('App.reset')) ?></a>
                <button type="submit" class="btn btn-primary"><?= esc(lang('App.filter')) ?></button>
            </div>
        </form>
    </div>
</div>

<?php if ($items === []): ?>
    <?= view('partials/_empty_state', [
        'variant'     => 'product',
        'title'       => 'Tidak ada produk yang sesuai filter',
        'description' => 'Coba ubah kata kunci pencarian atau filter status stok.',
    ]) ?>
<?php else: ?>
    <div class="stoq-card-grid">
        <?php foreach ($items as $row): ?>
            <?php
            $dec = (int) $row['allow_decimal'] === 1 ? 3 : 0;
            $st  = $row['stock_status'];
            $badge = match ($st) {
                'available' => ['badge-active', '● Tersedia', 'stoq-stock-bar-fill--ok', 'stoq-icon-chip--success'],
                'low'       => ['badge-inactive', '▲ Menipis', 'stoq-stock-bar-fill--low', 'stoq-icon-chip--warning'],
                default     => ['badge-suspended', '× Habis', 'stoq-stock-bar-fill--out', 'stoq-icon-chip--danger'],
            };
            $qtyNum = (float) $row['quantity'];
            $minNum = (float) $row['min_stock'];
            $pct = $qtyNum <= 0 ? 0 : ($minNum > 0 ? min(100, max(12, (int) round(($qtyNum / ($minNum * 2)) * 100))) : 100);
            ?>
            <article class="stoq-entity-card">
                <div class="stoq-card-top">
                    <div style="display:flex;align-items:center;gap:12px;min-width:0;">
                        <span class="stoq-icon-chip <?= $badge[3] ?>" aria-hidden="true">
                            <svg width="19" height="19" fill="none" viewBox="0 0 24 24" stroke-width="1.9" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M20.25 7.5l-.625 10.632a2.25 2.25 0 01-2.247 2.118H6.622a2.25 2.25 0 01-2.247-2.118L3.75 7.5M10 11.25h4M3.375 7.5h17.25c.621 0 1.125-.504 1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125H3.375c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125z" />
                            </svg>
                        </span>
                        <div style="min-width:0;">
                            <div class="mono" style="font-size:12px;color:var(--color-ink-muted);"><?= esc($row['sku']) ?></div>
                            <h2 class="stoq-card-title"><?= esc($row['product_name']) ?></h2>
                        </div>
                    </div>
                    <span class="badge <?= $badge[0] ?>"><?= esc($badge[1]) ?></span>
                </div>

                <div>
                    <div style="display:flex;justify-content:space-between;align-items:baseline;margin-bottom:6px;">
                        <span style="font-family:var(--font-display);font-size:24px;font-weight:700;color:var(--color-ink-deep);">
                            <?= esc(format_id_number($row['quantity'], $dec)) ?>
                            <span style="font-size:13px;font-weight:500;color:var(--color-ink-muted);"><?= esc($row['unit_name']) ?></span>
                        </span>
                        <?php if ($minNum > 0): ?>
                            <span style="font-size:12px;color:var(--color-ink-muted);">
                                Min: <?= esc(format_id_number($row['min_stock'], $dec)) ?>
                            </span>
                        <?php endif; ?>
                    </div>
                    <div class="stoq-stock-bar" aria-hidden="true">
                        <div class="stoq-stock-bar-fill <?= $badge[2] ?>" style="width:<?= $pct ?>%;"></div>
                    </div>
                </div>

                <?php if ($isOwner || $st !== 'available'): ?>
                    <div class="stoq-card-footer" style="justify-content:flex-end;gap:8px;flex-wrap:wrap;">
                        <?php if ($st !== 'available'): ?>
                            <?= ask_agent_button('Stok ' . $row['product_name'] . ' (SKU ' . $row['sku'] . ') di ' . $warehouse['name'] . ' sekarang ' . format_id_number($row['quantity'], $dec) . ' ' . $row['unit_name'] . ($st === 'low' ? ' (menipis)' : ' (habis)') . '. Hitung rekomendasi restock-nya dan siapkan draft pesanan bila perlu.', 'Tanya restock', 'sm') ?>
                        <?php endif; ?>
                        <?php if ($isOwner): ?>
                        <button type="button"
                                class="btn btn-outline js-edit-min-stock"
                                style="min-height:34px;padding:4px 10px;"
                                data-product-id="<?= (int) $row['product_id'] ?>"
                                data-product-name="<?= esc($row['product_name']) ?>"
                                data-unit="<?= esc($row['unit_name']) ?>"
                                data-min-stock="<?= esc((string) ($dec > 0 ? $row['min_stock'] : (int) $row['min_stock'])) ?>"
                                data-step="<?= $dec > 0 ? '0.001' : '1' ?>">
                            Atur Min. Stok
                        </button>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?= view('partials/_pagination', [
    'baseUrl'     => '/inventory/warehouse/' . $warehouse['uuid'],
    'queryParams' => ['q' => $search, 'status' => $status],
    'total'       => $total ?? 0,
    'page'        => $page ?? 1,
    'perPage'     => $perPage ?? 20,
]) ?>
<?php if ($isOwner): ?>
<div class="stoq-modal-backdrop" id="modalMinStock" role="dialog" aria-modal="true" aria-labelledby="modalMinStockTitle">
    <div class="stoq-modal">
        <div class="stoq-modal-handle"></div>
        <div class="stoq-modal-header">
            <h2 class="stoq-modal-title" id="modalMinStockTitle">Atur Minimum Stok</h2>
            <button type="button" class="stoq-modal-close" data-modal-close aria-label="Tutup">&times;</button>
        </div>
        <form method="post" action="/inventory/min-stock">
            <?= csrf_field() ?>
            <input type="hidden" name="warehouse_id" value="<?= (int) $warehouse['id'] ?>">
            <input type="hidden" name="product_id" id="min_stock_product_id" value="">
            <div class="stoq-modal-body">
                <p style="margin:0 0 var(--space-md);font-size:14px;color:var(--color-ink-muted);">
                    Produk: <strong id="min_stock_product_label" style="color:var(--color-ink-deep);">—</strong>
                </p>
                <div class="form-group">
                    <label class="form-label" for="min_stock_input">Minimum Stok (<span id="min_stock_unit_label"></span>)</label>
                    <input class="form-input" type="number" step="1" min="0" id="min_stock_input" name="min_stock" required>
                </div>
            </div>
            <div class="stoq-modal-footer">
                <button type="button" class="btn btn-outline" data-modal-close>Batal</button>
                <button type="submit" class="btn btn-primary"><?= esc(lang('App.save')) ?></button>
            </div>
        </form>
    </div>
</div>

<script>
(function () {
    document.querySelectorAll('.js-edit-min-stock').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.getElementById('min_stock_product_id').value = btn.getAttribute('data-product-id') || '';
            document.getElementById('min_stock_product_label').textContent = btn.getAttribute('data-product-name') || '—';
            document.getElementById('min_stock_unit_label').textContent = btn.getAttribute('data-unit') || '';
            var input = document.getElementById('min_stock_input');
            input.step = btn.getAttribute('data-step') || '1';
            input.value = btn.getAttribute('data-min-stock') || '0';
            if (window.stoqModal) {
                window.stoqModal.open('modalMinStock');
            }
        });
    });
})();
</script>
<?php endif; ?>
<?= $this->endSection() ?>
