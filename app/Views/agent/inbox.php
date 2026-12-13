<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<div class="page-header">
    <div>
        <h1 class="page-title">Inbox Agen</h1>
        <div style="color:var(--color-ink-muted);font-size:14px;margin-top:4px;">
            Usulan yang disiapkan agen tanpa diminta. Agen tidak mengubah data sebelum Anda memutuskan.
        </div>
    </div>
    <form method="post" action="/agent/run">
        <?= csrf_field() ?>
        <input type="hidden" name="return_to" value="/agent/inbox">
        <button type="submit" class="btn btn-primary">Jalankan rapat agen</button>
    </form>
</div>

<?= view('agent/_tabs', ['active' => 'inbox']) ?>

<?php if ($lastRun !== null): ?>
    <div class="stoq-agent-run card">
        <div class="stoq-agent-run-label">Rapat agen terakhir · <?= esc(format_wib($lastRun['finished_at'] ?? $lastRun['started_at'])) ?> · <?= esc($lastRun['triggered_by'] === 'cron' ? 'terjadwal' : 'dijalankan manual') ?></div>
        <div><?= esc((string) $lastRun['summary']) ?></div>
    </div>
<?php endif; ?>

<h2 class="stoq-agent-section">Menunggu keputusan (<?= esc((string) count($pending)) ?>)</h2>
<?php if ($pending === []): ?>
    <div class="stoq-agent-empty">Tidak ada usulan yang menunggu. Agen akan menaruh usulan baru di sini setelah rapat berikutnya.</div>
<?php else: ?>
    <div class="stoq-agent-list">
        <?php foreach ($pending as $p): ?>
            <?= view('agent/_proposal_card', ['p' => $p, 'returnTo' => '/agent/inbox']) ?>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php if ($decided !== []): ?>
    <h2 class="stoq-agent-section">Riwayat keputusan</h2>
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Usulan</th>
                    <th>Keputusan</th>
                    <th>Hasil</th>
                    <th>Waktu</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($decided as $d): ?>
                    <tr>
                        <td><?= esc($d['title']) ?></td>
                        <td>
                            <span class="badge <?= $d['status'] === 'approved' ? 'badge-active' : ($d['status'] === 'rejected' ? 'badge-suspended' : 'badge-inactive') ?>"><?= esc($d['status_label']) ?></span>
                            <?php if (! empty($d['decider_name'])): ?>
                                <div style="font-size:12px;color:var(--color-ink-muted);">oleh <?= esc($d['decider_name']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?= esc((string) ($d['decision_note'] ?? '')) ?>
                            <?php if (! empty($d['result_ref'])): ?>
                                <div class="mono" style="font-size:12px;"><?= esc($d['result_ref']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td><?= esc(format_wib($d['decided_at'] ?? $d['updated_at'])) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
<?= $this->endSection() ?>
