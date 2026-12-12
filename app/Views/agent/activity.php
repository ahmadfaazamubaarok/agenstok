<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<div class="page-header">
    <div>
        <h1 class="page-title">Aktivitas Agen</h1>
        <div style="color:var(--color-ink-muted);font-size:14px;margin-top:4px;">
            Semua yang dikerjakan agen dan semua keputusan manusia atas usulannya, dari yang terbaru.
        </div>
    </div>
</div>

<?= view('agent/_tabs', ['active' => 'activity']) ?>

<h2 class="stoq-agent-section" style="margin-top:0;">Dampak agen 30 hari terakhir</h2>
<?= view('agent/_impact', ['impact' => $impact]) ?>
<p class="stoq-agent-assumption"><?= esc((string) $impact['assumption']) ?></p>

<div class="stoq-agent-filter" role="group" aria-label="Saring aktivitas">
    <?php foreach (\App\Libraries\AgentActivityService::FILTERS as $key => $label): ?>
        <a href="/agent/activity?filter=<?= esc($key) ?>" class="stoq-agent-chip<?= $filter === $key ? ' is-active' : '' ?>" <?= $filter === $key ? 'aria-current="true"' : '' ?>><?= esc($label) ?></a>
    <?php endforeach; ?>
</div>

<?php if ($events === []): ?>
    <div class="stoq-agent-empty">Belum ada aktivitas. Jalankan rapat agen atau gunakan Asisten AI untuk mulai mengisi catatan ini.</div>
<?php else: ?>
    <ol class="stoq-agent-timeline">
        <?php foreach ($events as $e): ?>
            <?php
            $isAuto = $e['event_type'] === 'proposal.auto_approved';
            $who    = $e['actor'] === 'agent' ? 'Agen' : (string) ($e['user_name'] ?? 'Pengguna');
            ?>
            <li class="stoq-agent-event is-<?= esc($e['actor']) ?><?= $isAuto ? ' is-auto' : '' ?>">
                <span class="stoq-agent-event-dot" aria-hidden="true"></span>
                <div class="stoq-agent-event-body">
                    <div class="stoq-agent-event-meta">
                        <span class="stoq-agent-event-type"><?= esc($e['type_label']) ?></span>
                        <span><?= esc($who) ?> · <?= esc(format_wib($e['created_at'])) ?></span>
                    </div>
                    <div class="stoq-agent-event-title">
                        <?php if (! empty($e['link'])): ?>
                            <a href="<?= esc($e['link']) ?>"><?= esc($e['title']) ?></a>
                        <?php else: ?>
                            <?= esc($e['title']) ?>
                        <?php endif; ?>
                    </div>
                    <?php if (! empty($e['detail'])): ?>
                        <div class="stoq-agent-event-detail"><?= esc($e['detail']) ?></div>
                    <?php endif; ?>
                </div>
            </li>
        <?php endforeach; ?>
    </ol>

    <?php $pages = (int) ceil($total / $perPage); ?>
    <?php if ($pages > 1): ?>
        <nav class="stoq-po-tabs" aria-label="Halaman aktivitas" style="margin-top:var(--space-lg);">
            <?php if ($page > 1): ?>
                <a class="btn btn-outline" href="/agent/activity?filter=<?= esc($filter) ?>&page=<?= $page - 1 ?>">Sebelumnya</a>
            <?php endif; ?>
            <span style="align-self:center;font-size:14px;color:var(--color-ink-muted);">Halaman <?= $page ?> dari <?= $pages ?></span>
            <?php if ($page < $pages): ?>
                <a class="btn btn-outline" href="/agent/activity?filter=<?= esc($filter) ?>&page=<?= $page + 1 ?>">Berikutnya</a>
            <?php endif; ?>
        </nav>
    <?php endif; ?>
<?php endif; ?>
<?= $this->endSection() ?>
