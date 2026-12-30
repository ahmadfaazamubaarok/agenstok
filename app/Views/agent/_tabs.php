<?php
/** @var string $active inbox|activity|settings */
$tabs = [
    'inbox'    => ['/agent/inbox', 'Persetujuan', 'M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z'],
    'activity' => ['/agent/activity', 'Aktivitas', 'M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z'],
    'settings' => ['/agent/settings', 'Setting', 'M10.5 6h9.75M10.5 6a1.5 1.5 0 11-3 0m3 0a1.5 1.5 0 10-3 0M3.75 6H7.5m3 12h9.75m-9.75 0a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m-3.75 0H7.5m9-6h3.75m-3.75 0a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m-9.75 0h9.75'],
];
?>
<nav class="stoq-po-tabs stoq-agent-tabs" aria-label="Menu markas agen" id="stoqAgentTabs">
    <?php foreach ($tabs as $key => [$url, $label, $icon]): ?>
        <a href="<?= esc($url) ?>"
           data-agent-tab="<?= esc($key) ?>"
           class="btn btn-sm <?= $active === $key ? 'btn-primary' : 'btn-outline' ?>"
           <?= $active === $key ? 'aria-current="page"' : '' ?>>
            <svg width="17" height="17" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="<?= $icon ?>" /></svg>
            <span><?= esc($label) ?></span>
        </a>
    <?php endforeach; ?>
</nav>
