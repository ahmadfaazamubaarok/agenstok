<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Kartu Stock Barang - <?= esc($card['product']['sku']) ?></title>
    <style>
        @page { margin: 18px 22px; }
        body {
            font-family: DejaVu Sans, Arial, sans-serif;
            font-size: 10.5px;
            color: #0f172a;
            margin: 0;
        }
        .header-table {
            width: 100%;
            border-collapse: collapse;
            border-bottom: 3px double #334155;
            margin-bottom: 12px;
        }
        .header-table td {
            padding-bottom: 8px;
            vertical-align: top;
        }
        .brand {
            display: inline-block;
            background: #6cc24a;
            color: #ffffff;
            font-weight: bold;
            font-size: 15px;
            padding: 5px 12px;
            border-radius: 6px;
            margin-bottom: 4px;
        }
        .subtitle {
            font-size: 10px;
            color: #475569;
        }
        .title {
            text-align: center;
            font-size: 15px;
            font-weight: bold;
            letter-spacing: 0.5px;
            margin: 8px 0 12px;
            text-transform: uppercase;
        }
        .meta-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 14px;
        }
        .meta-table td {
            padding: 3px 6px 3px 0;
            vertical-align: bottom;
        }
        .meta-label {
            width: 110px;
            font-weight: bold;
            text-transform: uppercase;
            font-size: 9.5px;
            color: #334155;
        }
        .meta-val {
            border-bottom: 1px solid #94a3b8;
            padding-bottom: 2px;
        }
        .meta-spacer {
            width: 24px;
        }
        .sc-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 10px;
        }
        .sc-table th,
        .sc-table td {
            border: 1px solid #334155;
            padding: 5px 6px;
        }
        .sc-table thead th {
            background: #84c341;
            color: #0f172a;
            font-weight: bold;
            text-align: center;
        }
        .sc-table tr.total-row td {
            background: #f8fafc;
            font-weight: bold;
        }
        .sc-table tbody tr { page-break-inside: avoid; }
        .sc-table td.note { word-wrap: break-word; }
        .summary-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 6px 0;
            margin: 0 -6px 14px;
        }
        .summary-table td {
            width: 25%;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            padding: 7px 10px;
            vertical-align: top;
        }
        .summary-label { font-size: 9px; color: #475569; }
        .summary-value { font-size: 14px; font-weight: bold; margin: 2px 0; }
        .summary-meta { font-size: 9px; color: #475569; }
        .num { text-align: right; }
        .center { text-align: center; }
        .profit { color: #15803d; font-weight: bold; }
        .loss { color: #dc2626; font-weight: bold; }
    </style>
</head>
<body>
<?php
$dec         = (int) $card['product']['allow_decimal'] === 1 ? 3 : 0;
$unitName    = (string) $card['product']['unit_name'];
$totalProfit = (float) $card['total_profit_loss'];
$profitClass = $totalProfit > 0 ? 'profit' : ($totalProfit < 0 ? 'loss' : '');
$profitLabel = $totalProfit > 0 ? 'Laba' : ($totalProfit < 0 ? 'Rugi' : 'Impas');
$periodText  = ($dateFrom !== '' || $dateTo !== '')
    ? (($dateFrom !== '' ? $dateFrom : 'Awal') . ' s/d ' . ($dateTo !== '' ? $dateTo : 'Sekarang'))
    : 'Semua Tanggal';
?>
    <table class="header-table">
        <tr>
            <td>
                <div class="brand"><?= esc($tenantName ?? 'Agenstok') ?></div>
                <div class="subtitle">Laporan Pergerakan &amp; Laba Rugi Persediaan</div>
            </td>
            <td style="text-align:right;font-size:9.5px;color:#475569;">
                Dicetak: <?= esc(date('d/m/Y H:i')) ?>
            </td>
        </tr>
    </table>

    <div class="title">KARTU STOCK BARANG</div>

    <table class="meta-table">
        <tr>
            <td class="meta-label">Kode Barang</td>
            <td class="meta-val">: <?= esc($card['product']['sku']) ?></td>
            <td class="meta-spacer"></td>
            <td class="meta-label">Lokasi</td>
            <td class="meta-val">: <?= esc($card['warehouse']['name']) ?> (<?= esc($card['warehouse']['code']) ?>)</td>
        </tr>
        <tr>
            <td class="meta-label">Nama Barang</td>
            <td class="meta-val">: <?= esc($card['product']['name']) ?></td>
            <td class="meta-spacer"></td>
            <td class="meta-label">Periode</td>
            <td class="meta-val">: <?= esc($periodText) ?></td>
        </tr>
        <tr>
            <td class="meta-label">Satuan</td>
            <td class="meta-val">: <?= esc($unitName) ?></td>
            <td class="meta-spacer"></td>
            <td class="meta-label">Stock Awal</td>
            <td class="meta-val">: <?= esc(format_id_number($card['opening_balance'], $dec)) ?> <?= esc($unitName) ?></td>
        </tr>
        <tr>
            <td class="meta-label">Harga Beli</td>
            <td class="meta-val">: <?= esc(format_idr($card['purchase_price'])) ?></td>
            <td class="meta-spacer"></td>
            <td class="meta-label">Stock Akhir</td>
            <td class="meta-val">: <?= esc(format_id_number($card['closing_balance'], $dec)) ?> <?= esc($unitName) ?></td>
        </tr>
        <tr>
            <td class="meta-label">Harga Jual</td>
            <td class="meta-val">: <?= esc(format_idr($card['selling_price'])) ?></td>
            <td class="meta-spacer"></td>
            <td class="meta-label">Total <?= esc($profitLabel) ?></td>
            <td class="meta-val <?= esc($profitClass) ?>">: <?= esc(format_idr($card['total_profit_loss'])) ?></td>
        </tr>
    </table>

    <table class="summary-table">
        <tr>
            <td>
                <div class="summary-label">Total Pembelian (Masuk)</div>
                <div class="summary-value"><?= esc(format_idr($card['total_purchase_value'])) ?></div>
                <div class="summary-meta"><?= esc(format_id_number($card['total_in'], $dec)) ?> <?= esc($unitName) ?> @ <?= esc(format_idr($card['purchase_price'])) ?></div>
            </td>
            <td>
                <div class="summary-label">Total Penjualan (Keluar)</div>
                <div class="summary-value"><?= esc(format_idr($card['total_sales_value'])) ?></div>
                <div class="summary-meta"><?= esc(format_id_number($card['total_out'], $dec)) ?> <?= esc($unitName) ?> @ <?= esc(format_idr($card['selling_price'])) ?></div>
            </td>
            <td>
                <div class="summary-label">HPP Barang Keluar</div>
                <div class="summary-value"><?= esc(format_idr($card['total_cogs_value'])) ?></div>
                <div class="summary-meta">Modal per unit: <?= esc(format_idr($card['purchase_price'])) ?></div>
            </td>
            <td>
                <div class="summary-label">Otomatis <?= esc($profitLabel) ?></div>
                <div class="summary-value <?= esc($profitClass) ?>"><?= esc(format_idr($card['total_profit_loss'])) ?></div>
                <div class="summary-meta">Nilai sisa stok: <?= esc(format_idr($card['closing_stock_value'])) ?></div>
            </td>
        </tr>
    </table>

    <table class="sc-table">
        <thead>
            <tr>
                <th rowspan="2" style="width:28px;">No.</th>
                <th rowspan="2" style="width:72px;">Tanggal</th>
                <th colspan="3">Stock</th>
                <th rowspan="2">Sisa</th>
                <th rowspan="2">Harga Satuan (Rp)</th>
                <th rowspan="2">Total Nilai (Rp)</th>
                <th rowspan="2">Laba / Rugi (Rp)</th>
                <th rowspan="2">Catatan</th>
            </tr>
            <tr>
                <th>Awal</th>
                <th>Masuk</th>
                <th>Keluar</th>
            </tr>
        </thead>
        <tbody>
            <?php if ($card['movements'] === []): ?>
                <tr>
                    <td colspan="10" class="center">Tidak ada pergerakan stok pada rentang tanggal ini.</td>
                </tr>
            <?php else: ?>
                <?php foreach ($card['movements'] as $idx => $m): ?>
                    <?php
                    $qtyIn       = (float) $m['qty_in'];
                    $qtyOut      = (float) $m['qty_out'];
                    $rowPl       = (float) $m['profit_loss'];
                    $rowPlClass  = $rowPl > 0 ? 'profit' : ($rowPl < 0 ? 'loss' : '');
                    $noteDisplay = ! empty($m['notes']) ? (string) $m['notes'] : (! empty($m['line_notes']) ? (string) $m['line_notes'] : '—');
                    ?>
                    <tr>
                        <td class="center"><?= $idx + 1 ?></td>
                        <td style="white-space:nowrap;"><?= esc($m['transaction_date']) ?></td>
                        <td class="center"><?= esc(format_id_number($m['qty_before'], $dec)) ?></td>
                        <td class="center"><?= $qtyIn > 0 ? esc(format_id_number($qtyIn, $dec)) : '—' ?></td>
                        <td class="center"><?= $qtyOut > 0 ? esc(format_id_number($qtyOut, $dec)) : '—' ?></td>
                        <td class="center"><strong><?= esc(format_id_number($m['qty_after'], $dec)) ?></strong></td>
                        <td class="num" style="white-space:nowrap;"><?= esc(format_id_number($m['unit_price'], 0)) ?></td>
                        <td class="num" style="white-space:nowrap;"><?= esc(format_id_number($m['total_value'], 0)) ?></td>
                        <td class="num <?= esc($rowPlClass) ?>" style="white-space:nowrap;">
                            <?= $rowPl !== 0.0 ? esc(format_id_number($rowPl, 0)) : '—' ?>
                        </td>
                        <td class="note"><?= esc($noteDisplay) ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            <tr class="total-row">
                <td colspan="3" class="num">Total Pergerakan</td>
                <td class="center"><?= esc(format_id_number($card['total_in'], $dec)) ?></td>
                <td class="center"><?= esc(format_id_number($card['total_out'], $dec)) ?></td>
                <td class="center"><?= esc(format_id_number($card['closing_balance'], $dec)) ?></td>
                <td class="num">—</td>
                <td class="num" style="white-space:nowrap;"><?= esc(format_id_number($card['total_sales_value'], 0)) ?></td>
                <td class="num <?= esc($profitClass) ?>" style="white-space:nowrap;"><?= esc(format_id_number($card['total_profit_loss'], 0)) ?></td>
                <td><?= esc($profitLabel) ?></td>
            </tr>
        </tbody>
    </table>
</body>
</html>
