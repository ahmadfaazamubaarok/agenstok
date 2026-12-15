<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<?php
$typeLabel = match ($tx['type']) {
    'in'         => 'Stok Masuk',
    'out'        => 'Stok Keluar',
    'adjustment' => 'Penyesuaian',
    'reversal'   => 'Reversal',
    default      => $tx['type'],
};
$reasons = \App\Enums\AdjustmentReason::labels();
?>
<div class="page-header">
    <div>
        <h1 class="page-title mono"><?= esc($tx['transaction_no']) ?></h1>
        <div style="color:var(--color-ink-muted);font-size:14px;margin-top:4px;">
            <?= esc($typeLabel) ?> · <?= esc($tx['warehouse_name']) ?>
        </div>
    </div>
    <div style="display:flex;gap:var(--space-sm);flex-wrap:wrap;">
        <?= ask_agent_button('Jelaskan transaksi ' . $tx['transaction_no'] . ' (' . $typeLabel . ' di ' . $tx['warehouse_name'] . '): apa isinya, dampaknya ke stok, dan apakah ada yang janggal dibanding pola transaksi biasanya?') ?>
        <a href="/transactions" class="btn btn-outline"><?= esc(lang('App.back')) ?></a>
    </div>
</div>

<div class="detail-grid">
    <div class="card">
        <h2 style="margin:0 0 var(--space-md);font-size:18px;">Informasi Transaksi</h2>
        <div class="dl-row">
            <span class="dl-label">Status</span>
            <span class="dl-value">
                <?php if ($tx['status'] === 'posted'): ?>
                    <span class="badge badge-active">● Posted</span>
                <?php else: ?>
                    <span class="badge badge-suspended">↺ Reversed</span>
                <?php endif; ?>
            </span>
        </div>
        <div class="dl-row">
            <span class="dl-label">Tanggal Bisnis</span>
            <span class="dl-value"><?= esc($tx['transaction_date']) ?></span>
        </div>
        <div class="dl-row">
            <span class="dl-label">Waktu Posting</span>
            <span class="dl-value"><?= esc(format_wib($tx['created_at'])) ?></span>
        </div>
        <div class="dl-row">
            <span class="dl-label">Pembuat</span>
            <span class="dl-value"><?= esc($tx['creator_name']) ?></span>
        </div>
        <?php if (! empty($tx['reason'])): ?>
            <div class="dl-row">
                <span class="dl-label">Alasan</span>
                <span class="dl-value"><?= esc($reasons[$tx['reason']] ?? $tx['reason']) ?></span>
            </div>
        <?php endif; ?>
        <?php if (! empty($tx['reference_no'])): ?>
            <div class="dl-row">
                <span class="dl-label">No. Referensi</span>
                <span class="dl-value mono"><?= esc($tx['reference_no']) ?></span>
            </div>
        <?php endif; ?>
        <?php if (! empty($tx['notes'])): ?>
            <div class="dl-row">
                <span class="dl-label">Catatan</span>
                <span class="dl-value"><?= esc($tx['notes']) ?></span>
            </div>
        <?php endif; ?>
        <?php if ($reversedBy !== null): ?>
            <div class="dl-row">
                <span class="dl-label">Dibatalkan oleh</span>
                <span class="dl-value">
                    <a href="/transactions/<?= esc($reversedBy['uuid']) ?>" class="mono"><?= esc($reversedBy['transaction_no']) ?></a>
                </span>
            </div>
        <?php endif; ?>
        <?php if ($reverses !== null): ?>
            <div class="dl-row">
                <span class="dl-label">Membatalkan</span>
                <span class="dl-value">
                    <a href="/transactions/<?= esc($reverses['uuid']) ?>" class="mono"><?= esc($reverses['transaction_no']) ?></a>
                </span>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($isOwner && $tx['status'] === 'posted' && $tx['type'] !== 'reversal'): ?>
        <div class="card" style="align-self:start;">
            <h2 style="margin:0 0 var(--space-sm);font-size:18px;">Pembatalan Transaksi (Reversal)</h2>
            <p style="margin:0 0 var(--space-md);font-size:14px;color:var(--color-ink-muted);">
                Transaksi yang sudah diposting tidak dapat diubah atau dihapus. Reversal akan membuat transaksi penyeimbang baru.
            </p>
            <button type="button" class="btn btn-danger" data-modal-open="modalReverseTx">Batalkan Transaksi (Reversal)</button>
        </div>
    <?php endif; ?>
</div>

<div class="table-wrap">
    <table class="data-table">
        <thead>
            <tr>
                <th>SKU</th>
                <th>Produk</th>
                <th class="num">Stok Sebelum</th>
                <th class="num">Perubahan</th>
                <th class="num">Stok Sesudah</th>
                <th>Satuan</th>
                <th>Catatan Baris</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($items as $item): ?>
                <?php
                $dec    = (int) $item['allow_decimal'] === 1 ? 3 : 0;
                $change = (float) $item['qty_change'];
                $prefix = $change > 0 ? '+' : '';
                ?>
                <tr>
                    <td class="mono"><?= esc($item['sku']) ?></td>
                    <td><strong><?= esc($item['product_name']) ?></strong></td>
                    <td class="num"><?= esc(format_id_number($item['qty_before'], $dec)) ?></td>
                    <td class="num" style="font-weight:600;color:<?= $change >= 0 ? 'var(--color-success-text)' : 'var(--color-danger-text)' ?>;">
                        <?= esc($prefix . format_id_number($change, $dec)) ?>
                    </td>
                    <td class="num"><strong><?= esc(format_id_number($item['qty_after'], $dec)) ?></strong></td>
                    <td><?= esc($item['unit_name']) ?></td>
                    <td><?= esc($item['line_notes'] ?? '—') ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php if ($isOwner && $tx['status'] === 'posted' && $tx['type'] !== 'reversal'): ?>
<div class="stoq-modal-backdrop" id="modalReverseTx" role="dialog" aria-modal="true" aria-labelledby="modalReverseTxTitle">
    <div class="stoq-modal">
        <div class="stoq-modal-handle"></div>
        <div class="stoq-modal-header">
            <h2 class="stoq-modal-title" id="modalReverseTxTitle">Pembatalan Transaksi (Reversal)</h2>
            <button type="button" class="stoq-modal-close" data-modal-close aria-label="Tutup">&times;</button>
        </div>
        <form method="post" action="/transactions/<?= esc($tx['uuid']) ?>/reverse">
            <?= csrf_field() ?>
            <div class="stoq-modal-body">
                <p style="margin:0 0 var(--space-md);font-size:14px;color:var(--color-ink-muted);">
                    Transaksi <strong class="mono"><?= esc($tx['transaction_no']) ?></strong> akan dibatalkan dengan membuat transaksi penyeimbang baru. Tindakan ini tidak dapat dibatalkan.
                </p>
                <div class="form-group">
                    <label class="form-label" for="reverse_notes">Alasan Reversal (wajib)</label>
                    <input class="form-input" type="text" id="reverse_notes" name="notes" placeholder="mis. Salah input kuantitas" required>
                </div>
            </div>
            <div class="stoq-modal-footer">
                <button type="button" class="btn btn-outline" data-modal-close>Batal</button>
                <button type="submit" class="btn btn-danger">Ya, Batalkan Transaksi</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>
<?= $this->endSection() ?>
