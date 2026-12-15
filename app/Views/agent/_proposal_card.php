<?php
/**
 * Kartu usulan agen.
 *
 * @var array<string, mixed> $p
 * @var string               $returnTo
 */
$payload  = $p['payload'] ?? [];
$fmtQty   = static fn ($n): string => rtrim(rtrim(number_format((float) $n, 2, ',', '.'), '0'), ',');
$fmtRp    = static fn ($n): string => 'Rp ' . number_format((float) $n, 0, ',', '.');
$sevLabel = ['high' => 'Mendesak', 'medium' => 'Perlu dicek', 'low' => 'Saran'][$p['severity']] ?? 'Saran';
$kindIcon = [
    'restock'    => 'M20.25 7.5l-.625 10.632a2.25 2.25 0 01-2.247 2.118H6.622a2.25 2.25 0 01-2.247-2.118L3.75 7.5m8.25 3v6.75m0 0l-3-3m3 3l3-3M3.375 7.5h17.25c.621 0 1.125-.504 1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125H3.375c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125z',
    'anomaly'    => 'M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z',
    'dead_stock' => 'M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z',
][$p['kind']] ?? 'M12 6v6h4.5';
$formId = 'agentProposal_' . $p['uuid'];
?>
<article class="stoq-agent-card is-<?= esc($p['severity']) ?>" aria-labelledby="<?= esc($formId) ?>_title">
    <div class="stoq-agent-card-head">
        <span class="stoq-agent-card-icon" aria-hidden="true">
            <svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="<?= $kindIcon ?>" /></svg>
        </span>
        <div class="stoq-agent-card-titles">
            <h3 class="stoq-agent-card-title" id="<?= esc($formId) ?>_title"><?= esc($p['title']) ?></h3>
            <div class="stoq-agent-card-summary"><?= esc((string) $p['summary']) ?></div>
        </div>
        <span class="stoq-agent-sev is-<?= esc($p['severity']) ?>"><?= esc($sevLabel) ?></span>
        <?= ask_agent_button('Jelaskan usulan agen "' . $p['title'] . '" (' . $p['summary'] . '): data apa yang mendasarinya, apakah angkanya masuk akal, dan apa risikonya kalau tidak ditindaklanjuti?', 'Kenapa?', 'sm') ?>
    </div>

    <?php if ($p['kind'] === 'restock'): ?>
        <form method="post" action="/agent/proposals/<?= esc($p['uuid']) ?>/approve" id="<?= esc($formId) ?>" class="stoq-agent-restock" data-restock-form>
            <?= csrf_field() ?>
            <input type="hidden" name="return_to" value="<?= esc($returnTo) ?>">
            <?php foreach ($payload['items'] ?? [] as $item): ?>
                <?php
                $pid       = (int) $item['product_id'];
                $avg       = (float) ($item['avg_daily_out'] ?? 0);
                $available = (float) $item['current_qty'] + (float) ($item['on_order_qty'] ?? 0);
                ?>
                <label class="stoq-agent-row"
                       data-restock-row
                       data-available="<?= esc((string) $available) ?>"
                       data-avg="<?= esc((string) $avg) ?>"
                       data-price="<?= esc((string) ($item['purchase_price'] ?? 0)) ?>"
                       data-unit="<?= esc($item['unit_name']) ?>">
                    <input type="checkbox" name="items[<?= $pid ?>][selected]" value="1" checked aria-label="Pesan <?= esc($item['name']) ?>">
                    <span class="stoq-agent-row-main">
                        <span class="stoq-agent-row-name"><?= esc($item['name']) ?> <span class="mono">(<?= esc($item['sku']) ?>)</span></span>
                        <span class="stoq-agent-row-reason"><?= esc((string) $item['reason']) ?><?= (float) ($item['on_order_qty'] ?? 0) > 0 ? ' · sudah dipesan ' . esc($fmtQty($item['on_order_qty'])) . ' ' . esc($item['unit_name']) : '' ?></span>
                        <span class="stoq-agent-impact" data-impact>
                            Stok <?= esc($fmtQty($available)) ?> → <?= esc($fmtQty($available + (float) $item['qty'])) ?> <?= esc($item['unit_name']) ?>
                            <?php if ($avg > 0): ?>
                                · cukup <?= esc($fmtQty($available / $avg)) ?> → <?= esc($fmtQty(($available + (float) $item['qty']) / $avg)) ?> hari
                            <?php endif; ?>
                        </span>
                    </span>
                    <span class="stoq-agent-row-qty">
                        <input type="number"
                               class="form-input"
                               name="items[<?= $pid ?>][qty]"
                               value="<?= esc((string) $item['qty']) ?>"
                               min="<?= ! empty($item['allow_decimal']) ? '0.01' : '1' ?>"
                               step="<?= ! empty($item['allow_decimal']) ? '0.01' : '1' ?>"
                               aria-label="Jumlah pesanan <?= esc($item['name']) ?>">
                        <span><?= esc($item['unit_name']) ?></span>
                    </span>
                </label>
            <?php endforeach; ?>
            <div class="stoq-agent-total">Total estimasi: <strong data-total><?= esc($fmtRp($payload['total_cost'] ?? 0)) ?></strong></div>
        </form>
        <div class="stoq-agent-actions">
            <button type="submit" form="<?= esc($formId) ?>" class="btn btn-primary">Buat pesanan</button>
            <form method="post" action="/agent/proposals/<?= esc($p['uuid']) ?>/reject">
                <?= csrf_field() ?>
                <input type="hidden" name="return_to" value="<?= esc($returnTo) ?>">
                <button type="submit" class="btn btn-outline">Tolak</button>
            </form>
            <span class="stoq-agent-hint">
                <?php if (! empty($payload['autonomy_note'])): ?><?= esc($payload['autonomy_note']) ?> <?php endif; ?>
                Menyetujui hanya membuat pesanan. Stok bertambah saat barang diterima.
            </span>
        </div>

    <?php elseif ($p['kind'] === 'anomaly'): ?>
        <ul class="stoq-agent-reasons">
            <?php foreach ($payload['reasons'] ?? [] as $reason): ?>
                <li><?= esc($reason) ?></li>
            <?php endforeach; ?>
            <li>Dicatat oleh <?= esc((string) ($payload['creator_name'] ?? '-')) ?> pada <?= esc((string) ($payload['created_at_wib'] ?? '-')) ?> WIB</li>
        </ul>
        <div class="stoq-agent-actions">
            <?php if (! empty($payload['transaction_uuid'])): ?>
                <a href="/transactions/<?= esc($payload['transaction_uuid']) ?>" class="btn btn-primary">Lihat transaksi</a>
            <?php endif; ?>
            <form method="post" action="/agent/proposals/<?= esc($p['uuid']) ?>/dismiss">
                <?= csrf_field() ?>
                <input type="hidden" name="return_to" value="<?= esc($returnTo) ?>">
                <button type="submit" class="btn btn-outline">Tandai wajar</button>
            </form>
            <span class="stoq-agent-hint">Agen tidak mengubah data apa pun. Bila salah input, batalkan transaksinya (reversal).</span>
        </div>

    <?php else: ?>
        <div class="stoq-agent-actions">
            <form method="post" action="/agent/proposals/<?= esc($p['uuid']) ?>/dismiss">
                <?= csrf_field() ?>
                <input type="hidden" name="return_to" value="<?= esc($returnTo) ?>">
                <button type="submit" class="btn btn-outline">Mengerti</button>
            </form>
            <span class="stoq-agent-hint">Agen tidak akan mengusulkan restock barang ini selama stoknya masih cukup.</span>
        </div>
    <?php endif; ?>
</article>
