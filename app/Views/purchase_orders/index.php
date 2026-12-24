<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<?php
$tabs = [
    'open'      => 'Belum diterima',
    'received'  => 'Diterima',
    'cancelled' => 'Dibatalkan',
    'all'       => 'Semua',
];
$statusBadge = static function (string $status): string {
    return match ($status) {
        'ordered'   => '<span class="badge badge-inactive">Dipesan</span>',
        'partial'   => '<span class="badge badge-inactive">Diterima sebagian</span>',
        'received'  => '<span class="badge badge-active">Diterima</span>',
        'cancelled' => '<span class="badge badge-suspended">Dibatalkan</span>',
        default     => '<span class="badge">' . esc($status) . '</span>',
    };
};
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Pesanan Pembelian</h1>
        <div style="color:var(--color-ink-muted);font-size:14px;margin-top:4px;">
            Pesanan dibuat saat usulan restock disetujui. Stok bertambah setelah barang diterima di gudang.
        </div>
    </div>
</div>

<div class="stoq-po-tabs" role="tablist" aria-label="Status pesanan">
    <?php foreach ($tabs as $key => $label): ?>
        <a href="/purchase-orders?status=<?= esc($key) ?>" class="btn <?= $status === $key ? 'btn-primary' : 'btn-outline' ?>" role="tab" aria-selected="<?= $status === $key ? 'true' : 'false' ?>"><?= esc($label) ?></a>
    <?php endforeach; ?>
</div>

<?php if ($orders === []): ?>
    <?= view('partials/_empty_state', [
        'variant'     => 'transaction',
        'title'       => $status === 'open' ? 'Tidak ada pesanan yang menunggu barang' : 'Belum ada pesanan di sini',
        'description' => 'Setujui usulan restock dari agen di dashboard, atau minta Asisten AI menyiapkan pesanan restock.',
    ]) ?>
<?php else: ?>
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>No. Pesanan</th>
                    <th>Gudang</th>
                    <th>Status</th>
                    <th style="text-align:right;">Produk</th>
                    <th style="text-align:right;">Estimasi</th>
                    <th>Dibuat</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($orders as $o): ?>
                    <tr class="stoq-clickable-row" data-row-href="/purchase-orders/<?= esc($o['uuid']) ?>">
                        <td>
                            <a href="/purchase-orders/<?= esc($o['uuid']) ?>" class="mono"><?= esc($o['po_no']) ?></a>
                            <?php if ($o['source'] === 'agent'): ?>
                                <span class="stoq-po-source" title="Dibuat dari usulan rapat pagi agen">Usulan agen</span>
                            <?php elseif ($o['source'] === 'agent_auto'): ?>
                                <span class="stoq-po-source is-auto" title="Dibuat otomatis oleh agen karena di bawah batas otonomi">Otomatis oleh agen</span>
                            <?php elseif ($o['source'] === 'chat'): ?>
                                <span class="stoq-po-source" title="Dibuat lewat Asisten AI">Asisten AI</span>
                            <?php endif; ?>
                        </td>
                        <td><?= esc($o['warehouse_name']) ?></td>
                        <td><?= $statusBadge((string) $o['status']) ?></td>
                        <td style="text-align:right;"><?= esc((string) $o['item_count']) ?></td>
                        <td style="text-align:right;">Rp <?= esc(number_format((float) $o['total_estimate'], 0, ',', '.')) ?></td>
                        <td><?= esc(format_wib($o['created_at'])) ?> · <?= esc((string) ($o['creator_name'] ?? '-')) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
<?= $this->endSection() ?>
