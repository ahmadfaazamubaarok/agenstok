<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<div class="page-header">
    <h1 class="page-title"><?= esc($title) ?></h1>
    <span style="display:flex;gap:var(--space-sm);flex-wrap:wrap;">
    <?= ask_agent_button('Dari daftar stok menipis dan habis saat ini, susun prioritas restock: mana yang paling mendesak, berapa yang perlu dipesan, dan berapa perkiraan biayanya?', 'Susun prioritas restock') ?>
    <span data-live-results="low-stock-export">
        <a href="/reports/low-stock?<?= esc(http_build_query(['warehouse_id' => $warehouseId, 'export' => 'csv'])) ?>" class="btn btn-solid-emerald">Ekspor CSV</a>
    </span>
    </span>
</div>

<?= $this->include('reports/_nav') ?>

<div class="stoq-live-results-pad" data-live-results="low-stock">
<div class="table-wrap">
    <?php if ($rows === []): ?>
        <div class="empty-state">Semua produk memiliki stok mencukupi.</div>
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
                    <?php $dec = (int) $r['allow_decimal'] === 1 ? 3 : 0; ?>
                    <tr>
                        <td><?= esc($r['warehouse_name']) ?></td>
                        <td class="mono"><?= esc($r['sku']) ?></td>
                        <td><strong><?= esc($r['product_name']) ?></strong></td>
                        <td class="num"><?= esc(format_id_number($r['quantity'], $dec)) ?></td>
                        <td class="num"><?= esc(format_id_number($r['min_stock'], $dec)) ?></td>
                        <td><?= esc($r['unit_name']) ?></td>
                        <td>
                            <?php if ($r['stock_status'] === 'out'): ?>
                                <span class="badge badge-suspended">× Habis</span>
                            <?php else: ?>
                                <span class="badge badge-inactive">▲ Menipis</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>

<?= view('partials/_pagination', [
    'baseUrl'     => '/reports/low-stock',
    'queryParams' => ['warehouse_id' => $warehouseId],
    'total'       => $total ?? 0,
    'page'        => $page ?? 1,
    'perPage'     => $perPage ?? 20,
]) ?>
</div>

<div class="stoq-inv-search-wrap">
    <form method="get" action="/reports/low-stock" class="stoq-inv-search" data-live-filter>
        <select name="warehouse_id" aria-label="Gudang">
            <option value="">Semua Gudang</option>
            <?php foreach ($warehouses as $w): ?>
                <option value="<?= (int) $w['id'] ?>" <?= (int) $warehouseId === (int) $w['id'] ? 'selected' : '' ?>><?= esc($w['name']) ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="stoq-inv-search-btn" aria-label="<?= esc(lang('App.filter')) ?>">
            <svg width="20" height="20" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 3c2.755 0 5.455.232 8.083.678.533.09.917.556.917 1.096v1.044a2.25 2.25 0 01-.659 1.591l-5.432 5.432a2.25 2.25 0 00-.659 1.591v2.927a2.25 2.25 0 01-1.244 2.013L9.75 21v-6.568a2.25 2.25 0 00-.659-1.591L3.659 7.409A2.25 2.25 0 013 5.818V4.774c0-.54.384-1.006.917-1.096A48.32 48.32 0 0112 3z" />
            </svg>
        </button>
    </form>
</div>
<?= $this->endSection() ?>
