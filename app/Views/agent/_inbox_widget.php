<?php
/**
 * Kotak "Usulan agen hari ini" untuk dashboard owner.
 *
 * @var list<array<string, mixed>> $agentPending
 * @var int                        $agentPendingCount
 * @var array<string, mixed>|null  $agentLastRun
 */
$shown = array_slice($agentPending, 0, 3);
?>
<section class="stoq-agent-inbox" aria-labelledby="agentInboxTitle">
    <div class="stoq-agent-inbox-head">
        <div>
            <h2 class="stoq-agent-inbox-title" id="agentInboxTitle">Usulan agen hari ini</h2>
            <div class="stoq-agent-inbox-sub">
                <?php if ($agentLastRun !== null): ?>
                    Rapat agen terakhir <?= esc(format_wib($agentLastRun['finished_at'] ?? $agentLastRun['started_at'])) ?> ·
                    <?= esc((string) ($agentLastRun['summary'] ?? '')) ?>
                <?php else: ?>
                    Agen belum pernah menjalankan rapat. Jalankan sekarang untuk memeriksa semua gudang.
                <?php endif; ?>
            </div>
        </div>
        <div class="stoq-agent-inbox-tools">
            <?php if ($agentPendingCount > 0): ?>
                <span class="stoq-agent-count"><?= esc((string) $agentPendingCount) ?> butuh keputusan</span>
            <?php endif; ?>
            <form method="post" action="/agent/run">
                <?= csrf_field() ?>
                <input type="hidden" name="return_to" value="/dashboard">
                <button type="submit" class="btn btn-outline">Jalankan rapat agen</button>
            </form>
        </div>
    </div>

    <?php if ($shown === []): ?>
        <div class="stoq-agent-empty">
            Semua aman. Agen akan memeriksa gudang lagi pada rapat berikutnya dan menaruh usulan di sini bila ada yang perlu diputuskan.
        </div>
    <?php else: ?>
        <div class="stoq-agent-list">
            <?php foreach ($shown as $p): ?>
                <?= view('agent/_proposal_card', ['p' => $p, 'returnTo' => '/dashboard']) ?>
            <?php endforeach; ?>
        </div>
        <?php if ($agentPendingCount > count($shown)): ?>
            <a href="/agent/inbox" class="stoq-agent-more">Lihat <?= esc((string) ($agentPendingCount - count($shown))) ?> usulan lainnya di Inbox Agen →</a>
        <?php endif; ?>
    <?php endif; ?>
</section>
