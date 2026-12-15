<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<div class="page-header">
    <h1 class="page-title"><?= esc($title) ?></h1>
    <div style="display:flex;gap:var(--space-sm);flex-wrap:wrap;">
        <?= ask_agent_button('Ringkas pergerakan stok ' . ($dateFrom !== '' || $dateTo !== '' ? 'periode ' . ($dateFrom !== '' ? $dateFrom : 'awal') . ' s.d. ' . ($dateTo !== '' ? $dateTo : 'hari ini') : '30 hari terakhir') . ': produk mana yang paling banyak keluar dan masuk, adakah pola yang janggal, lalu beri 3 saran tindakan.', 'Ringkas dengan agen') ?>
        <a href="/reports/movements?<?= esc(http_build_query(['warehouse_id' => $warehouseId, 'date_from' => $dateFrom, 'date_to' => $dateTo, 'export' => 'csv'])) ?>" class="btn btn-solid-emerald">Ekspor CSV</a>
    </div>
</div>

<?= $this->include('reports/_nav') ?>

<?php $activeFilterCount = ((int) $warehouseId > 0 ? 1 : 0) + ($dateFrom !== '' ? 1 : 0) + ($dateTo !== '' ? 1 : 0); ?>
<div class="stoq-filter-trigger-bar">
    <button type="button" class="btn btn-outline" data-modal-open="modalFilterMovements">
        <svg width="16" height="16" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 3c2.755 0 5.455.232 8.083.678.533.09.917.556.917 1.096v1.044a2.25 2.25 0 01-.659 1.591l-5.432 5.432a2.25 2.25 0 00-.659 1.591v2.927a2.25 2.25 0 01-1.244 2.013L9.75 21v-6.568a2.25 2.25 0 00-.659-1.591L3.659 7.409A2.25 2.25 0 013 5.818V4.774c0-.54.384-1.006.917-1.096A48.32 48.32 0 0112 3z" />
        </svg>
        <?= esc(lang('App.filter')) ?>
        <?php if ($activeFilterCount > 0): ?>
            <span class="stoq-filter-badge"><?= $activeFilterCount ?></span>
        <?php endif; ?>
    </button>
    <?php if ($activeFilterCount > 0): ?>
        <a href="/reports/movements" class="btn btn-outline"><?= esc(lang('App.reset')) ?></a>
    <?php endif; ?>
</div>

<div class="stoq-modal-backdrop" id="modalFilterMovements" role="dialog" aria-modal="true" aria-labelledby="modalFilterMovementsTitle">
    <div class="stoq-modal">
        <div class="stoq-modal-handle" aria-hidden="true"></div>
        <div class="stoq-modal-header">
            <h2 class="stoq-modal-title" id="modalFilterMovementsTitle">Filter Rekap Pergerakan</h2>
            <button type="button" class="stoq-modal-close" data-modal-close aria-label="Tutup">&times;</button>
        </div>
        <form method="get" action="/reports/movements">
            <div class="stoq-modal-body">
                <div class="form-group">
                    <label class="form-label" for="filter_mv_wh">Gudang</label>
                    <select id="filter_mv_wh" name="warehouse_id" class="form-input">
                        <option value="">Semua Gudang</option>
                        <?php foreach ($warehouses as $w): ?>
                            <option value="<?= (int) $w['id'] ?>" <?= (int) $warehouseId === (int) $w['id'] ? 'selected' : '' ?>><?= esc($w['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label" for="filter_mv_from">Dari Tanggal</label>
                        <input type="date" id="filter_mv_from" name="date_from" value="<?= esc($dateFrom) ?>" class="form-input">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="filter_mv_to">Sampai Tanggal</label>
                        <input type="date" id="filter_mv_to" name="date_to" value="<?= esc($dateTo) ?>" class="form-input">
                    </div>
                </div>
            </div>
            <div class="stoq-modal-footer">
                <a href="/reports/movements" class="btn btn-outline"><?= esc(lang('App.reset')) ?></a>
                <button type="submit" class="btn btn-primary"><?= esc(lang('App.filter')) ?></button>
            </div>
        </form>
    </div>
</div>

<div class="table-wrap">
    <?php if ($rows === []): ?>
        <div class="empty-state">Tidak ada pergerakan stok pada rentang filter ini.</div>
    <?php else: ?>
        <table class="data-table">
            <thead>
                <tr>
                    <th>SKU</th>
                    <th>Produk</th>
                    <th class="num">Total Masuk</th>
                    <th class="num">Total Keluar</th>
                    <th>Satuan</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $r): ?>
                    <?php $dec = (int) $r['allow_decimal'] === 1 ? 3 : 0; ?>
                    <tr>
                        <td class="mono"><?= esc($r['sku']) ?></td>
                        <td><strong><?= esc($r['product_name']) ?></strong></td>
                        <td class="num" style="color:var(--color-success-text);">+<?= esc(format_id_number($r['total_in'], $dec)) ?></td>
                        <td class="num" style="color:var(--color-danger-text);">-<?= esc(format_id_number($r['total_out'], $dec)) ?></td>
                        <td><?= esc($r['unit_name']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>

<?= view('partials/_pagination', [
    'baseUrl'     => '/reports/movements',
    'queryParams' => ['warehouse_id' => $warehouseId, 'date_from' => $dateFrom, 'date_to' => $dateTo],
    'total'       => $total ?? 0,
    'page'        => $page ?? 1,
    'perPage'     => $perPage ?? 20,
]) ?>
<?= $this->endSection() ?>
