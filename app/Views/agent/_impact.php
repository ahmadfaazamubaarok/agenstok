<?php
/**
 * Angka dampak agen.
 *
 * @var array<string, mixed> $impact
 * @var bool                 $compact
 */
$compact = $compact ?? false;
$hours   = intdiv((int) $impact['minutes_saved'], 60);
$minutes = (int) $impact['minutes_saved'] % 60;
$saved   = $hours > 0 ? $hours . ' jam' . ($minutes > 0 ? ' ' . $minutes . ' mnt' : '') : $minutes . ' mnt';
?>
<div class="stoq-agent-impact-grid<?= $compact ? ' is-compact' : '' ?>" aria-label="Dampak agen <?= esc((string) $impact['days']) ?> hari terakhir">
    <div class="stoq-agent-metric">
        <div class="stoq-agent-metric-label">Produk kritis sudah dipesan</div>
        <div class="stoq-agent-metric-value"><?= esc((string) $impact['critical_secured']) ?></div>
    </div>
    <div class="stoq-agent-metric">
        <div class="stoq-agent-metric-label">Usulan disetujui</div>
        <div class="stoq-agent-metric-value"><?= $impact['approval_rate'] === null ? '–' : esc((string) $impact['approval_rate']) . '%' ?></div>
    </div>
    <div class="stoq-agent-metric">
        <div class="stoq-agent-metric-label">Pesanan dari agen</div>
        <div class="stoq-agent-metric-value"><?= esc((string) $impact['agent_orders']) ?></div>
        <?php if (! $compact): ?>
            <div class="stoq-agent-metric-sub">Rp <?= esc(number_format((float) $impact['agent_order_value'], 0, ',', '.')) ?> · <?= esc((string) $impact['auto_approved']) ?> otomatis</div>
        <?php endif; ?>
    </div>
    <div class="stoq-agent-metric">
        <div class="stoq-agent-metric-label">Perkiraan waktu dihemat</div>
        <div class="stoq-agent-metric-value"><?= esc($saved) ?></div>
        <?php if (! $compact): ?>
            <div class="stoq-agent-metric-sub" title="<?= esc((string) $impact['assumption']) ?>"><?= esc((string) $impact['runs']) ?> rapat · <?= esc((string) $impact['chat_actions']) ?> aksi chat</div>
        <?php endif; ?>
    </div>
</div>
