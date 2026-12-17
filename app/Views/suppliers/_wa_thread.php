<?php
/**
 * Percakapan WhatsApp dengan supplier + form kirim (pesan selalu dikirim oleh tombol pengguna).
 *
 * @var list<array<string, mixed>> $thread
 * @var array<string, mixed>       $waStatus
 * @var string                     $action    URL POST kirim
 * @var string                     $draft     isi awal pesan
 * @var array<string, mixed>|null  $supplier
 * @var string                     $emptyNote
 */
$connected = ($waStatus['state'] ?? '') === 'connected';
$waLink    = session()->getFlashdata('wa_link');
?>
<div class="stoq-wa-box">
    <div class="stoq-wa-status <?= $connected ? 'is-on' : 'is-off' ?>">
        <span class="stoq-wa-dot" aria-hidden="true"></span>
        <?php if ($connected): ?>
            WhatsApp agen tersambung<?= ! empty($waStatus['phone']) ? ' sebagai ' . esc(\App\Libraries\SupplierService::formatPhone($waStatus['phone'])) : '' ?>. Pesan terkirim langsung dari nomor toko.
        <?php else: ?>
            WhatsApp agen belum tersambung, jadi pesan akan dibuka di WhatsApp Anda. <a href="/agent/settings#whatsapp">Hubungkan WhatsApp</a>
        <?php endif; ?>
    </div>

    <?php if (is_string($waLink) && $waLink !== ''): ?>
        <div class="alert alert-success stoq-wa-linkbox">
            Pesan sudah disiapkan.
            <a class="btn btn-sm stoq-wa-send-btn" href="<?= esc($waLink, 'attr') ?>" target="_blank" rel="noopener">Buka di WhatsApp</a>
        </div>
    <?php endif; ?>

    <div class="stoq-wa-thread" aria-label="Percakapan WhatsApp">
        <?php if ($thread === []): ?>
            <div class="stoq-wa-empty"><?= esc($emptyNote ?? 'Belum ada percakapan.') ?></div>
        <?php endif; ?>
        <?php foreach ($thread as $m): ?>
            <?php $out = $m['direction'] === 'out'; ?>
            <div class="stoq-wa-msg <?= $out ? 'is-out' : 'is-in' ?>">
                <div class="stoq-wa-bubble"><?= nl2br(esc((string) $m['body'])) ?></div>
                <div class="stoq-wa-meta">
                    <?= esc(format_wib($m['created_at'])) ?>
                    <?php if ($out): ?>
                        · <?= esc(match ($m['status']) { 'sent' => '✓ terkirim', 'failed' => '✕ gagal', 'link' => 'dibuka lewat WhatsApp', default => $m['status'] }) ?>
                        <?php if (! empty($m['sender_name'])): ?>· disetujui <?= esc($m['sender_name']) ?><?php endif; ?>
                    <?php else: ?>
                        · dari <?= esc((string) ($m['supplier_name'] ?? 'supplier')) ?>
                    <?php endif; ?>
                    <?php if (! empty($m['po_no']) && empty($hidePo)): ?>· <a href="/purchase-orders/<?= esc($m['po_uuid']) ?>"><?= esc($m['po_no']) ?></a><?php endif; ?>
                </div>
                <?php if (! $out && ! empty($m['agent_summary'])): ?>
                    <div class="stoq-wa-summary"><strong>Ringkasan agen:</strong> <?= esc($m['agent_summary']) ?></div>
                <?php endif; ?>
                <?php if ($out && $m['status'] === 'failed' && ! empty($m['error'])): ?>
                    <div class="stoq-wa-error"><?= esc($m['error']) ?></div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>

    <?php if ($supplier !== null && empty($supplier['archived_at'])): ?>
        <?php if (empty($supplier['phone'])): ?>
            <div class="alert alert-warning">Supplier ini belum punya nomor WhatsApp. <a href="/suppliers/<?= esc($supplier['uuid']) ?>/edit">Tambahkan nomor</a></div>
        <?php else: ?>
            <form method="post" action="<?= esc($action) ?>" class="stoq-wa-form">
                <?= csrf_field() ?>
                <input type="hidden" name="supplier_id" value="<?= (int) $supplier['id'] ?>">
                <label class="form-label" for="wa_message">Pesan ke <?= esc($supplier['name']) ?> (<?= esc(\App\Libraries\SupplierService::formatPhone($supplier['phone'])) ?>)</label>
                <textarea class="form-input" id="wa_message" name="message" rows="7" maxlength="2000" required><?= esc((string) old('message', $draft ?? '')) ?></textarea>
                <div class="stoq-wa-form-foot">
                    <span class="form-hint">Disusun agen. Periksa dan ubah bila perlu. Pesan baru terkirim setelah Anda menekan tombol.</span>
                    <button type="submit" class="btn stoq-wa-send-btn"><?= $connected ? 'Kirim via WhatsApp' : 'Siapkan di WhatsApp' ?></button>
                </div>
            </form>
        <?php endif; ?>
    <?php endif; ?>
</div>
