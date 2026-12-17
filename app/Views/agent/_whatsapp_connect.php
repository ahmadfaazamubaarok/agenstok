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
                Tautkan WhatsApp toko agar agen bisa mengirim pesanan ke supplier dan membaca balasannya.
                Setiap pesan tetap Anda setujui dulu sebelum terkirim.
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
        Menggunakan fitur perangkat tertaut (seperti WhatsApp Web), bukan API resmi Meta. Sebaiknya pakai nomor khusus toko,
        dan hindari mengirim pesan massal agar nomor tidak dibatasi WhatsApp.
    </p>
</section>
