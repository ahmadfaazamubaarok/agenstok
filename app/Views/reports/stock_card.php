<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<div class="page-header no-print">
    <h1 class="page-title"><?= esc($title) ?></h1>
    <?php if ($card['product'] !== null): ?>
        <div style="display:flex;gap:8px;flex-wrap:wrap;">
            <?= ask_agent_button('Jelaskan kartu stok ' . $card['product']['name'] . ' (SKU ' . $card['product']['sku'] . ') di ' . $card['warehouse']['name'] . ': bagaimana tren keluar-masuknya, berapa rata-rata pemakaian harian, dan kapan perkiraan stoknya habis?') ?>
            <button type="button" class="btn btn-solid-indigo" onclick="window.print()">Cetak Kartu Stok</button>
            <a href="/reports/stock-card?<?= esc(http_build_query(['warehouse_id' => $warehouseId, 'product_id' => $productId, 'date_from' => $dateFrom, 'date_to' => $dateTo, 'export' => 'pdf'])) ?>" class="btn btn-solid-rose">Ekspor PDF</a>
            <a href="/reports/stock-card?<?= esc(http_build_query(['warehouse_id' => $warehouseId, 'product_id' => $productId, 'date_from' => $dateFrom, 'date_to' => $dateTo, 'export' => 'csv'])) ?>" class="btn btn-solid-emerald">Ekspor CSV</a>
        </div>
    <?php endif; ?>
</div>

<div class="no-print">
    <?= $this->include('reports/_nav') ?>
</div>

<?php $activeFilterCount = ((int) $warehouseId > 0 ? 1 : 0) + ((int) $productId > 0 ? 1 : 0) + ($dateFrom !== '' ? 1 : 0) + ($dateTo !== '' ? 1 : 0); ?>
<div class="stoq-filter-trigger-bar no-print">
    <button type="button" class="btn btn-primary" data-modal-open="modalFilterStockCard">
        <svg width="16" height="16" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 3c2.755 0 5.455.232 8.083.678.533.09.917.556.917 1.096v1.044a2.25 2.25 0 01-.659 1.591l-5.432 5.432a2.25 2.25 0 00-.659 1.591v2.927a2.25 2.25 0 01-1.244 2.013L9.75 21v-6.568a2.25 2.25 0 00-.659-1.591L3.659 7.409A2.25 2.25 0 013 5.818V4.774c0-.54.384-1.006.917-1.096A48.32 48.32 0 0112 3z" />
        </svg>
        Pilih Gudang &amp; Produk
        <?php if ($activeFilterCount > 0): ?>
            <span class="stoq-filter-badge"><?= $activeFilterCount ?></span>
        <?php endif; ?>
    </button>
    <?php if ($activeFilterCount > 0): ?>
        <a href="/reports/stock-card" class="btn btn-outline"><?= esc(lang('App.reset')) ?></a>
    <?php endif; ?>
</div>

<div class="stoq-modal-backdrop no-print" id="modalFilterStockCard" role="dialog" aria-modal="true" aria-labelledby="modalFilterStockCardTitle">
    <div class="stoq-modal">
        <div class="stoq-modal-handle" aria-hidden="true"></div>
        <div class="stoq-modal-header">
            <h2 class="stoq-modal-title" id="modalFilterStockCardTitle">Filter Kartu Stok</h2>
            <button type="button" class="stoq-modal-close" data-modal-close aria-label="Tutup">&times;</button>
        </div>
        <form method="get" action="/reports/stock-card">
            <div class="stoq-modal-body">
                <div class="form-group">
                    <label class="form-label" for="filter_sc_wh">Gudang</label>
                    <select id="filter_sc_wh" name="warehouse_id" class="form-input" required>
                        <option value="">Pilih Gudang...</option>
                        <?php foreach ($warehouses as $w): ?>
                            <option value="<?= (int) $w['id'] ?>" <?= (int) $warehouseId === (int) $w['id'] ? 'selected' : '' ?>><?= esc($w['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label" for="filter_sc_prod">Produk</label>
                    <select id="filter_sc_prod" name="product_id" class="form-input" required>
                        <option value="">Pilih Produk...</option>
                        <?php foreach ($products as $p): ?>
                            <option value="<?= (int) $p['id'] ?>" <?= (int) $productId === (int) $p['id'] ? 'selected' : '' ?>><?= esc($p['sku'] . ' — ' . $p['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label" for="filter_sc_from">Dari Tanggal</label>
                        <input type="date" id="filter_sc_from" name="date_from" value="<?= esc($dateFrom) ?>" class="form-input">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="filter_sc_to">Sampai Tanggal</label>
                        <input type="date" id="filter_sc_to" name="date_to" value="<?= esc($dateTo) ?>" class="form-input">
                    </div>
                </div>
            </div>
            <div class="stoq-modal-footer">
                <a href="/reports/stock-card" class="btn btn-outline"><?= esc(lang('App.reset')) ?></a>
                <button type="submit" class="btn btn-primary">Tampilkan</button>
            </div>
        </form>
    </div>
</div>

<?php if ($card['product'] === null): ?>
    <div class="card"><p style="margin:0;color:var(--color-ink-muted);">Pilih gudang dan produk untuk melihat kartu stok dan perhitungan laba rugi.</p></div>
<?php else: ?>
    <?php
    $dec         = (int) $card['product']['allow_decimal'] === 1 ? 3 : 0;
    $unitName    = (string) $card['product']['unit_name'];
    $totalProfit = (float) $card['total_profit_loss'];
    $profitClass = $totalProfit > 0 ? 'stoq-sc-profit' : ($totalProfit < 0 ? 'stoq-sc-loss' : '');
    $profitLabel = $totalProfit > 0 ? 'Laba' : ($totalProfit < 0 ? 'Rugi' : 'Impas');
    $periodText  = ($dateFrom !== '' || $dateTo !== '')
        ? (($dateFrom !== '' ? $dateFrom : 'Awal') . ' s/d ' . ($dateTo !== '' ? $dateTo : 'Sekarang'))
        : 'Semua Tanggal';
    ?>

    <div class="kpi-grid no-print" style="margin-bottom:var(--space-md);">
        <div class="kpi-card">
            <div class="kpi-label">Total Pembelian (Masuk)</div>
            <div class="kpi-value" style="font-size:20px;"><?= esc(format_idr($card['total_purchase_value'])) ?></div>
            <div class="kpi-meta"><?= esc(format_id_number($card['total_in'], $dec)) ?> <?= esc($unitName) ?> @ <?= esc(format_idr($card['purchase_price'])) ?></div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">Total Penjualan (Keluar)</div>
            <div class="kpi-value" style="font-size:20px;"><?= esc(format_idr($card['total_sales_value'])) ?></div>
            <div class="kpi-meta"><?= esc(format_id_number($card['total_out'], $dec)) ?> <?= esc($unitName) ?> @ <?= esc(format_idr($card['selling_price'])) ?></div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">HPP Barang Keluar</div>
            <div class="kpi-value" style="font-size:20px;"><?= esc(format_idr($card['total_cogs_value'])) ?></div>
            <div class="kpi-meta">Modal per unit: <?= esc(format_idr($card['purchase_price'])) ?></div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">Otomatis <?= esc($profitLabel) ?></div>
            <div class="kpi-value <?= esc($profitClass) ?>" style="font-size:20px;"><?= esc(format_idr($card['total_profit_loss'])) ?></div>
            <div class="kpi-meta">Nilai sisa stok: <?= esc(format_idr($card['closing_stock_value'])) ?></div>
        </div>
    </div>

    <div class="stoq-stock-card-sheet">
        <div class="stoq-sc-header">
            <div>
                <div class="stoq-sc-brand"><?= esc($tenantName ?? 'Agenstok') ?></div>
                <div style="font-size:12px;color:#475569;">Laporan Pergerakan &amp; Laba Rugi Persediaan</div>
            </div>
        </div>

        <h2 class="stoq-sc-title">KARTU STOCK BARANG</h2>

        <div class="stoq-sc-meta-grid">
            <div>
                <div class="stoq-sc-meta-row">
                    <span class="stoq-sc-meta-label">Kode Barang</span>
                    <span class="stoq-sc-meta-val mono">:<?= esc($card['product']['sku']) ?></span>
                </div>
                <div class="stoq-sc-meta-row">
                    <span class="stoq-sc-meta-label">Nama Barang</span>
                    <span class="stoq-sc-meta-val">: <?= esc($card['product']['name']) ?></span>
                </div>
                <div class="stoq-sc-meta-row">
                    <span class="stoq-sc-meta-label">Satuan</span>
                    <span class="stoq-sc-meta-val">: <?= esc($unitName) ?></span>
                </div>
                <div class="stoq-sc-meta-row">
                    <span class="stoq-sc-meta-label">Harga Beli</span>
                    <span class="stoq-sc-meta-val">: <?= esc(format_idr($card['purchase_price'])) ?></span>
                </div>
                <div class="stoq-sc-meta-row">
                    <span class="stoq-sc-meta-label">Harga Jual</span>
                    <span class="stoq-sc-meta-val">: <?= esc(format_idr($card['selling_price'])) ?></span>
                </div>
            </div>
            <div>
                <div class="stoq-sc-meta-row">
                    <span class="stoq-sc-meta-label">Lokasi</span>
                    <span class="stoq-sc-meta-val">: <?= esc($card['warehouse']['name']) ?> (<?= esc($card['warehouse']['code']) ?>)</span>
                </div>
                <div class="stoq-sc-meta-row">
                    <span class="stoq-sc-meta-label">Periode</span>
                    <span class="stoq-sc-meta-val">: <?= esc($periodText) ?></span>
                </div>
                <div class="stoq-sc-meta-row">
                    <span class="stoq-sc-meta-label">Stock Awal</span>
                    <span class="stoq-sc-meta-val">: <?= esc(format_id_number($card['opening_balance'], $dec)) ?> <?= esc($unitName) ?></span>
                </div>
                <div class="stoq-sc-meta-row">
                    <span class="stoq-sc-meta-label">Stock Akhir</span>
                    <span class="stoq-sc-meta-val">: <?= esc(format_id_number($card['closing_balance'], $dec)) ?> <?= esc($unitName) ?></span>
                </div>
                <div class="stoq-sc-meta-row">
                    <span class="stoq-sc-meta-label">Total <?= esc($profitLabel) ?></span>
                    <span class="stoq-sc-meta-val <?= esc($profitClass) ?>">: <?= esc(format_idr($card['total_profit_loss'])) ?></span>
                </div>
            </div>
        </div>

        <div class="table-wrap" style="border:none;box-shadow:none;border-radius:0;">
            <?php if ($card['movements'] === []): ?>
                <div class="empty-state">Tidak ada pergerakan stok pada rentang tanggal ini.</div>
            <?php else: ?>
                <table class="stoq-sc-table">
                    <thead>
                        <tr>
                            <th rowspan="2" style="width:42px;">No.</th>
                            <th rowspan="2">Tanggal</th>
                            <th colspan="3">Stock</th>
                            <th rowspan="2">Sisa</th>
                            <th rowspan="2">Harga Satuan (Rp)</th>
                            <th rowspan="2">Total Nilai (Rp)</th>
                            <th rowspan="2">Laba / Rugi (Rp)</th>
                            <th rowspan="2" style ="width:35%">Catatan</th>
                        </tr>
                        <tr>
                            <th>Awal</th>
                            <th>Masuk</th>
                            <th>Keluar</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $rowOffset = ((int) ($card['page'] ?? 1) - 1) * max(1, (int) ($card['per_page'] ?? 20)); ?>
                        <?php foreach ($card['movements'] as $idx => $m): ?>
                            <?php
                            $qtyIn      = (float) $m['qty_in'];
                            $qtyOut     = (float) $m['qty_out'];
                            $rowPl      = (float) $m['profit_loss'];
                            $rowPlClass = $rowPl > 0 ? 'stoq-sc-profit' : ($rowPl < 0 ? 'stoq-sc-loss' : '');
                            $noteDisplay = ! empty($m['notes']) ? (string) $m['notes'] : (! empty($m['line_notes']) ? (string) $m['line_notes'] : '—');
                            ?>
                            <tr>
                                <td style="text-align:center;"><?= $rowOffset + $idx + 1 ?></td>
                                <td style="white-space:nowrap;"><?= esc($m['transaction_date']) ?></td>
                                <td style="text-align:center;"><?= esc(format_id_number($m['qty_before'], $dec)) ?></td>
                                <td style="text-align:center;"><?= $qtyIn > 0 ? esc(format_id_number($qtyIn, $dec)) : '—' ?></td>
                                <td style="text-align:center;"><?= $qtyOut > 0 ? esc(format_id_number($qtyOut, $dec)) : '—' ?></td>
                                <td style="text-align:center;"><strong><?= esc(format_id_number($m['qty_after'], $dec)) ?></strong></td>
                                <td class="num" style="text-align:right;white-space:nowrap;"><?= esc(format_id_number($m['unit_price'], 0)) ?></td>
                                <td class="num" style="text-align:right;white-space:nowrap;"><?= esc(format_id_number($m['total_value'], 0)) ?></td>
                                <td class="num <?= esc($rowPlClass) ?>" style="text-align:right;white-space:nowrap;">
                                    <?= $rowPl !== 0.0 ? esc(format_id_number($rowPl, 0)) : '—' ?>
                                </td>
                                <td><?= esc($noteDisplay) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="3" style="text-align:right;">Total Pergerakan</td>
                            <td style="text-align:center;"><?= esc(format_id_number($card['total_in'], $dec)) ?></td>
                            <td style="text-align:center;"><?= esc(format_id_number($card['total_out'], $dec)) ?></td>
                            <td style="text-align:center;"><?= esc(format_id_number($card['closing_balance'], $dec)) ?></td>
                            <td class="num" style="text-align:right;">—</td>
                            <td class="num" style="text-align:right;white-space:nowrap;"><?= esc(format_id_number($card['total_sales_value'], 0)) ?></td>
                            <td class="num <?= esc($profitClass) ?>" style="text-align:right;white-space:nowrap;"><?= esc(format_id_number($card['total_profit_loss'], 0)) ?></td>
                            <td><?= esc($profitLabel) ?></td>
                        </tr>
                    </tfoot>
                </table>
            <?php endif; ?>
        </div>
    </div>

    <?= view('partials/_pagination', [
        'baseUrl'     => '/reports/stock-card',
        'queryParams' => ['warehouse_id' => $warehouseId, 'product_id' => $productId, 'date_from' => $dateFrom, 'date_to' => $dateTo],
        'total'       => $card['total_movements'] ?? 0,
        'page'        => $card['page'] ?? 1,
        'perPage'     => $card['per_page'] ?? 20,
    ]) ?>
<?php endif; ?>
<?= $this->endSection() ?>
