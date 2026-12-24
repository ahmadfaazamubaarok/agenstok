<?php
/**
 * Menautkan WhatsApp toko ke agen (perangkat tertaut lewat QR). Status dimuat & diperbarui oleh stoq.js.
 */
?>
<section class="card stoq-wa-connect" id="whatsapp" data-wa-connect>
    <div class="stoq-wa-connect-head">
        <div>
            <h2 class="stoq-agent-settings-title">WhatsApp Agen</h2>
            <p class="stoq-agent-settings-desc" style="margin-bottom:0;">
                Tautkan WhatsApp toko untuk kirim PO &amp; baca balasan supplier.
            </p>
        </div>
        <span class="stoq-wa-pill" data-wa-pill>Memeriksa…</span>
    </div>

    <div class="stoq-wa-connect-body">
        <div class="stoq-wa-qr" data-wa-qr hidden>
            <img alt="QR code untuk menautkan WhatsApp" data-wa-qr-img width="240" height="240">
            <ol class="stoq-wa-steps">
                <li>Buka WhatsApp di HP yang nomornya dipakai toko.</li>
                <li>Ketuk <strong>⋮ / Setelan → Perangkat tertaut → Tautkan perangkat</strong>.</li>
                <li>Arahkan kamera ke QR ini. QR diperbarui otomatis.</li>
            </ol>
        </div>
        <div class="stoq-wa-info" data-wa-info></div>
    </div>

    <div class="stoq-wa-connect-actions">
        <button type="button" class="btn btn-primary" data-wa-connect-btn hidden>Hubungkan WhatsApp</button>
        <button type="button" class="btn btn-outline" data-wa-logout-btn hidden>Putuskan</button>
    </div>
    <p class="form-hint" style="margin-top:var(--space-sm);">
        Memakai perangkat tertaut (seperti WhatsApp Web), disarankan nomor khusus toko.
    </p>

    <hr style="border:0;border-top:1px solid var(--color-border, rgba(21,15,35,0.08));margin:var(--space-md) 0;">

    <div class="stoq-wa-user-link">
        <h3 style="margin:0 0 6px;font-size:14px;font-weight:700;">Chat Agen dari Nomor Pribadi Anda</h3>
        <?php if (! empty($waLink)): ?>
            <p class="stoq-agent-settings-desc" style="margin-bottom:var(--space-sm);">
                Terhubung ke <strong><?= esc(\App\Libraries\SupplierService::formatPhone((string) $waLink['phone'])) ?></strong>.
                Hak akses otomatis mengikuti akun Anda.
            </p>
            <form method="post" action="/agent/settings/whatsapp-link">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="unlink">
                <button type="submit" class="btn btn-outline btn-sm">Putuskan nomor saya</button>
            </form>
        <?php else: ?>
            <p class="stoq-agent-settings-desc" style="margin-bottom:var(--space-sm);">
                Verifikasi nomor Anda agar agen bisa membalas pesan WA sesuai role &amp; gudang yang Anda pegang.
            </p>
            <?php if (! empty($waLinkOtp)): ?>
                <div class="card" style="padding:10px 14px;margin-bottom:var(--space-sm);font-size:13.5px;">
                    Kirim pesan ini ke nomor WhatsApp toko (berlaku 10 menit):
                    <div class="mono" style="margin-top:4px;font-size:16px;font-weight:700;">HUBUNGKAN <?= esc((string) $waLinkOtp) ?></div>
                </div>
            <?php endif; ?>
            <form method="post" action="/agent/settings/whatsapp-link">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="generate">
                <button type="submit" class="btn btn-outline btn-sm"><?= ! empty($waLinkOtp) ? 'Buat kode baru' : 'Hubungkan nomor saya' ?></button>
            </form>
        <?php endif; ?>
    </div>
</section>
