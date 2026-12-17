<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<?php
$fmtQty = static fn (float $n): string => rtrim(rtrim(number_format($n, 3, ',', '.'), '0'), ',');
$badge  = match ($po['status']) {
    'received'  => 'badge-active',
    'cancelled' => 'badge-suspended',
    default     => 'badge-inactive',
};
$sourceLabel = match ($po['source']) {
    'agent' => 'Usulan rapat pagi agen',
    'agent_auto' => 'Dibuat otomatis oleh agen (di bawah batas otonomi)',
    'chat'  => 'Asisten AI',
    default => 'Manual',
};
?>
<div class="page-header">
    <div>
        <h1 class="page-title mono"><?= esc($po['po_no']) ?></h1>
        <div style="color:var(--color-ink-muted);font-size:14px;margin-top:4px;">
            Pesanan pembelian · <?= esc($po['warehouse_name']) ?>
        </div>
    </div>
    <div style="display:flex;gap:var(--space-sm);flex-wrap:wrap;">
        <?= ask_agent_button('Tinjau pesanan ' . $po['po_no'] . ' untuk ' . $po['warehouse_name'] . ': bagaimana status penerimaannya, dan apakah jumlah yang dipesan masih sesuai dengan stok dan pemakaian saat ini?') ?>
        <a href="/purchase-orders" class="btn btn-outline"><?= esc(lang('App.back')) ?></a>
    </div>
</div>

<div class="detail-grid">
    <div class="card">
        <h2 style="margin:0 0 var(--space-md);font-size:18px;">Informasi Pesanan</h2>
        <div class="dl-row"><span class="dl-label">Status</span><span class="dl-value"><span class="badge <?= $badge ?>"><?= esc($po['status_label']) ?></span></span></div>
        <div class="dl-row"><span class="dl-label">Gudang tujuan</span><span class="dl-value"><?= esc($po['warehouse_name']) ?> (<?= esc($po['warehouse_code']) ?>)</span></div>
        <div class="dl-row"><span class="dl-label">Sumber</span><span class="dl-value"><?= esc($sourceLabel) ?></span></div>
        <div class="dl-row"><span class="dl-label">Dibuat</span><span class="dl-value"><?= esc(format_wib($po['created_at'])) ?> · <?= esc((string) ($po['creator_name'] ?? '-')) ?></span></div>
        <?php if (! empty($po['received_at'])): ?>
            <div class="dl-row"><span class="dl-label">Diterima lengkap</span><span class="dl-value"><?= esc(format_wib($po['received_at'])) ?></span></div>
        <?php endif; ?>
        <div class="dl-row"><span class="dl-label">Estimasi biaya</span><span class="dl-value">Rp <?= esc(number_format((float) $po['total_estimate'], 0, ',', '.')) ?></span></div>
        <?php if (! empty($po['notes'])): ?>
            <div class="dl-row"><span class="dl-label">Catatan</span><span class="dl-value" style="white-space:pre-line;"><?= esc($po['notes']) ?></span></div>
        <?php endif; ?>
        <?php if (in_array($po['status'], ['received', 'partial'], true)): ?>
            <div class="dl-row">
                <span class="dl-label">Stok masuk</span>
                <span class="dl-value">Tercatat di menu Transaksi dengan No. Referensi <span class="mono"><?= esc($po['po_no']) ?></span></span>
            </div>
        <?php endif; ?>
    </div>

    <div class="card">
        <h2 style="margin:0 0 var(--space-md);font-size:18px;">
            <?= $canReceive ? 'Terima Barang' : 'Daftar Barang' ?>
        </h2>
        <?php if ($canReceive): ?>
            <p style="margin:0 0 var(--space-md);color:var(--color-ink-muted);font-size:14px;">
                Isi jumlah barang yang benar-benar datang. Boleh kurang dari pesanan; sisanya tetap tercatat sebagai belum diterima.
            </p>
            <form method="post" action="/purchase-orders/<?= esc($po['uuid']) ?>/receive">
                <?= csrf_field() ?>
        <?php endif; ?>

        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Produk</th>
                        <th style="text-align:right;">Dipesan</th>
                        <th style="text-align:right;">Diterima</th>
                        <?php if ($canReceive): ?><th style="text-align:right;">Terima sekarang</th><?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($po['items'] as $item): ?>
                        <tr>
                            <td>
                                <div><?= esc($item['product_name']) ?> <span class="mono" style="color:var(--color-ink-muted);">(<?= esc($item['sku']) ?>)</span></div>
                                <?php if (! empty($item['reason'])): ?>
                                    <div style="font-size:12px;color:var(--color-ink-muted);"><?= esc($item['reason']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td style="text-align:right;white-space:nowrap;"><?= esc($fmtQty($item['ordered_qty'])) ?> <?= esc($item['unit_name']) ?></td>
                            <td style="text-align:right;white-space:nowrap;"><?= esc($fmtQty($item['received_qty'])) ?> <?= esc($item['unit_name']) ?></td>
                            <?php if ($canReceive): ?>
                                <td style="text-align:right;">
                                    <?php if ($item['remaining_qty'] > 0): ?>
                                        <input type="number"
                                               class="form-input stoq-po-qty"
                                               name="received[<?= esc((string) $item['product_id']) ?>]"
                                               value="<?= esc((string) old('received.' . $item['product_id'], rtrim(rtrim(number_format($item['remaining_qty'], 3, '.', ''), '0'), '.'))) ?>"
                                               min="0"
                                               max="<?= esc((string) $item['remaining_qty']) ?>"
                                               step="<?= $item['allow_decimal'] ? '0.001' : '1' ?>"
                                               aria-label="Jumlah <?= esc($item['product_name']) ?> yang diterima">
                                    <?php else: ?>
                                        <span class="badge badge-active">Lengkap</span>
                                    <?php endif; ?>
                                </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($canReceive): ?>
                <div class="form-group" style="margin-top:var(--space-md);">
                    <label class="form-label" for="po_receive_notes">Catatan penerimaan (opsional)</label>
                    <input type="text" id="po_receive_notes" name="notes" class="form-input" maxlength="200" placeholder="Contoh: datang dari CV Kopi Nusantara, 1 karung basah">
                </div>
                <button type="submit" class="btn btn-primary">Terima barang & tambah stok</button>
            </form>
        <?php endif; ?>

        <?php if ($canCancel): ?>
            <form method="post" action="/purchase-orders/<?= esc($po['uuid']) ?>/cancel" style="margin-top:var(--space-md);" onsubmit="return confirm('Batalkan sisa pesanan ini? Barang yang sudah diterima tetap tercatat.');">
                <?= csrf_field() ?>
                <input type="hidden" name="reason" value="Dibatalkan owner">
                <button type="submit" class="btn btn-outline">Batalkan pesanan</button>
            </form>
        <?php endif; ?>
    </div>
</div>

<?php if (! empty($isOwner)): ?>
<div class="card stoq-po-supplier" id="supplier-whatsapp" style="margin-top:var(--space-lg);">
    <div class="stoq-po-supplier-head">
        <div>
            <h2 style="margin:0;font-size:18px;">Supplier & WhatsApp</h2>
            <div style="color:var(--color-ink-muted);font-size:13px;">Agen menyusun pesan pesanan. Anda memeriksa, lalu mengirimkannya ke supplier.</div>
        </div>
        <form method="post" action="/purchase-orders/<?= esc($po['uuid']) ?>/supplier" class="stoq-po-supplier-pick">
            <?= csrf_field() ?>
            <label class="sr-only" for="po_supplier">Supplier</label>
            <select id="po_supplier" name="supplier_id" class="form-input" onchange="this.form.submit()">
                <option value="">— Pilih supplier —</option>
                <?php foreach ($supplierOptions as $opt): ?>
                    <option value="<?= (int) $opt['id'] ?>" <?= $supplier !== null && (int) $supplier['id'] === $opt['id'] ? 'selected' : '' ?>><?= esc($opt['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <noscript><button type="submit" class="btn btn-outline btn-sm">Simpan</button></noscript>
        </form>
    </div>
    <?php if ($supplierOptions === []): ?>
        <div class="alert alert-warning" style="margin-top:var(--space-md);">Belum ada supplier. <a href="/suppliers">Tambah supplier</a> beserta nomor WhatsApp-nya.</div>
    <?php elseif ($supplier === null): ?>
        <p style="margin:var(--space-md) 0 0;color:var(--color-ink-muted);font-size:14px;">Pilih supplier tujuan pesanan ini untuk menyiapkan pesan WhatsApp.</p>
    <?php else: ?>
        <?php if ($po['supplier_id'] === null): ?>
            <div class="form-hint" style="margin-top:var(--space-sm);">Disarankan agen: <?= esc($supplier['name']) ?> (supplier utama semua produk di pesanan ini).</div>
        <?php endif; ?>
        <div style="margin-top:var(--space-md);">
            <?= view('suppliers/_wa_thread', [
                'thread'    => $thread,
                'waStatus'  => $waStatus,
                'action'    => '/purchase-orders/' . $po['uuid'] . '/whatsapp',
                'draft'     => in_array($po['status'], ['ordered', 'partial'], true) && array_filter($thread, static fn ($m) => $m['direction'] === 'out') === [] ? $draft : '',
                'supplier'  => $supplier,
                'hidePo'    => true,
                'emptyNote' => 'Pesanan ini belum dikirim ke supplier.',
            ]) ?>
        </div>
    <?php endif; ?>
</div>
<?php endif; ?>
<?= $this->endSection() ?>
