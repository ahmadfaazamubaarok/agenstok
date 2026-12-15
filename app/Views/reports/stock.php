<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<div class="page-header">
    <h1 class="page-title"><?= esc($title) ?></h1>
    <div style="display:flex;gap:var(--space-sm);flex-wrap:wrap;">
        <?= ask_agent_button('Ringkas kondisi stok saat ini di semua gudang yang bisa saya akses: berapa produk aman, menipis, dan habis, lalu sebutkan 3 hal yang paling perlu ditindaklanjuti.', 'Ringkas dengan agen') ?>
        <a href="/reports/stock?<?= esc(http_build_query(['warehouse_id' => $warehouseId, 'status' => $status, 'export' => 'csv'])) ?>" class="btn btn-solid-emerald">Ekspor CSV</a>
    </div>
</div>

<?= $this->include('reports/_nav') ?>

<?php $activeFilterCount = ((int) $warehouseId > 0 ? 1 : 0) + ($status !== '' ? 1 : 0); ?>
<div class="stoq-filter-trigger-bar">
    <button type="button" class="btn btn-outline" data-modal-open="modalFilterReportStock">
        <svg width="16" height="16" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 3c2.755 0 5.455.232 8.083.678.533.09.917.556.917 1.096v1.044a2.25 2.25 0 01-.659 1.591l-5.432 5.432a2.25 2.25 0 00-.659 1.591v2.927a2.25 2.25 0 01-1.244 2.013L9.75 21v-6.568a2.25 2.25 0 00-.659-1.591L3.659 7.409A2.25 2.25 0 013 5.818V4.774c0-.54.384-1.006.917-1.096A48.32 48.32 0 0112 3z" />
        </svg>
        <?= esc(lang('App.filter')) ?>
        <?php if ($activeFilterCount > 0): ?>
            <span class="stoq-filter-badge"><?= $activeFilterCount ?></span>
        <?php endif; ?>
    </button>
    <?php if ($activeFilterCount > 0): ?>
        <a href="/reports/stock" class="btn btn-outline"><?= esc(lang('App.reset')) ?></a>
    <?php endif; ?>
</div>

<div class="stoq-modal-backdrop" id="modalFilterReportStock" role="dialog" aria-modal="true" aria-labelledby="modalFilterReportStockTitle">
    <div class="stoq-modal">
        <div class="stoq-modal-handle" aria-hidden="true"></div>
        <div class="stoq-modal-header">
            <h2 class="stoq-modal-title" id="modalFilterReportStockTitle">Filter Laporan Stok</h2>
            <button type="button" class="stoq-modal-close" data-modal-close aria-label="Tutup">&times;</button>
        </div>
        <form method="get" action="/reports/stock">
            <div class="stoq-modal-body">
                <div class="form-group">
                    <label class="form-label" for="filter_rs_wh">Gudang</label>
                    <select id="filter_rs_wh" name="warehouse_id" class="form-input">
                        <option value="">Semua Gudang</option>
                        <?php foreach ($warehouses as $w): ?>
                            <option value="<?= (int) $w['id'] ?>" <?= (int) $warehouseId === (int) $w['id'] ? 'selected' : '' ?>><?= esc($w['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label" for="filter_rs_status">Status Stok</label>
                    <select id="filter_rs_status" name="status" class="form-input">
                        <option value="">Semua Status</option>
                        <option value="available" <?= $status === 'available' ? 'selected' : '' ?>>Tersedia</option>
                        <option value="low" <?= $status === 'low' ? 'selected' : '' ?>>Menipis</option>
                        <option value="out" <?= $status === 'out' ? 'selected' : '' ?>>Habis</option>
                    </select>
                </div>
            </div>
            <div class="stoq-modal-footer">
                <a href="/reports/stock" class="btn btn-outline"><?= esc(lang('App.reset')) ?></a>
                <button type="submit" class="btn btn-primary"><?= esc(lang('App.filter')) ?></button>
            </div>
        </form>
    </div>
</div>

<div class="table-wrap">
    <?php if ($rows === []): ?>
        <div class="empty-state">Tidak ada data stok yang sesuai filter.</div>
    <?php else: ?>
        <table class="data-table">
            <thead>
                <tr>
                    <th>Gudang</th>
                    <th>SKU</th>
                    <th>Produk</th>
                    <th class="num">Stok</th>
                    <th class="num">Min. Stok</th>
                    <th>Satuan</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $r): ?>
                    <?php
                    $dec = (int) $r['allow_decimal'] === 1 ? 3 : 0;
                    $badge = match ($r['stock_status']) {
                        'available' => ['badge-active', '● Tersedia'],
                        'low'       => ['badge-inactive', '▲ Menipis'],
                        default     => ['badge-suspended', '× Habis'],
                    };
                    ?>
                    <tr>
                        <td><?= esc($r['warehouse_name']) ?></td>
                        <td class="mono"><?= esc($r['sku']) ?></td>
                        <td><strong><?= esc($r['product_name']) ?></strong></td>
                        <td class="num"><?= esc(format_id_number($r['quantity'], $dec)) ?></td>
                        <td class="num"><?= esc(format_id_number($r['min_stock'], $dec)) ?></td>
                        <td><?= esc($r['unit_name']) ?></td>
                        <td><span class="badge <?= $badge[0] ?>"><?= esc($badge[1]) ?></span></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>

<?= view('partials/_pagination', [
    'baseUrl'     => '/reports/stock',
    'queryParams' => ['warehouse_id' => $warehouseId, 'status' => $status],
    'total'       => $total ?? 0,
    'page'        => $page ?? 1,
    'perPage'     => $perPage ?? 20,
]) ?>
<?= $this->endSection() ?>
