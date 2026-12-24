<?php
/**
 * Panel Samping Chat Markas Agen AI (selalu terbuka di kanan).
 */
$aiAvailable = $aiAvailable ?? $hasGeminiKey;
?>
<aside class="card stoq-ai-sidepanel is-docked<?= $aiAvailable ? '' : ' needs-key' ?>" id="stoqAiWorkspaceChat" data-ai-tenant="<?= esc(\App\Libraries\TenantContext::subdomain()) ?>" aria-label="Panel Chat Tim Agen">
    <div class="stoq-ai-workspace-head">
        <div>
            <h2 class="stoq-ai-workspace-title">Chat Tim Agen</h2>
            <div class="stoq-ai-subtitle"><?= $aiAvailable ? 'Gerbang perintah ke Manajer &amp; Staf AI' : lang('Gemini.inactive') ?></div>
        </div>
        <div class="stoq-ai-toolbar" style="border:none;padding:0;background:transparent;">
            <?php if ($aiAvailable): ?>
            <button type="button" class="btn btn-outline btn-sm stoq-ai-icon-btn" id="stoqAiNewSessionBtn" aria-label="Sesi baru" title="Sesi baru">
                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/></svg>
            </button>
            <button type="button" class="btn btn-outline btn-sm stoq-ai-icon-btn" id="stoqAiHistoryToggleBtn" aria-expanded="false" aria-label="Riwayat chat" title="Riwayat chat">
                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.9" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6l4 2m6-2a10 10 0 11-20 0 10 10 0 0120 0z"/></svg>
            </button>
            <?php endif; ?>
            <button type="button" class="stoq-ai-popup-close" id="stoqAiPopupClose" aria-label="Tutup chat">&times;</button>
        </div>
    </div>

    <?php if (! $aiAvailable): ?>
        <?= view('agent/_gemini_help') ?>
    <?php else: ?>
    <div class="stoq-ai-history-panel" id="stoqAiHistoryPanel" hidden></div>

    <div class="stoq-ai-messages stoq-ai-workspace-messages" id="stoqAiMessages">
        <div class="stoq-ai-msg stoq-ai-msg--bot">
            Halo! Ketik perintah atau pertanyaan tentang stok, transaksi, atau rencana restock.
        </div>
    </div>

    <div class="stoq-ai-quick">
        <button type="button" class="stoq-ai-chip" data-ai-prompt="Produk apa saja yang stoknya menipis atau habis saat ini?">Stok menipis</button>
        <button type="button" class="stoq-ai-chip" data-ai-prompt="Siapkan rencana restock untuk produk yang kritis.">Restock</button>
        <button type="button" class="stoq-ai-chip" data-ai-prompt="Tampilkan ringkasan kondisi stok dan transaksi terbaru.">Ringkasan</button>
    </div>

    <form class="stoq-ai-form" id="stoqAiForm" action="/api/ai/chat" method="post">
        <input type="hidden" name="<?= esc(csrf_token()) ?>" value="<?= esc(csrf_hash()) ?>" id="stoqAiCsrfInput">
        <textarea class="form-input stoq-ai-input" id="stoqAiInput" rows="1" maxlength="4000" placeholder="Ketik perintah..." autocomplete="off" required aria-label="Pesan untuk Asisten AI"></textarea>
        <button type="submit" class="btn btn-primary stoq-ai-send" id="stoqAiSendBtn">Kirim</button>
    </form>
    <?php endif; ?>
</aside>
