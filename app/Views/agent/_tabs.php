<?php
/** @var string $active inbox|activity|settings */
$tabs = [
    'inbox'    => ['/agent/inbox', 'Persetujuan'],
    'activity' => ['/agent/activity', 'Aktivitas & Dampak'],
    'settings' => ['/agent/settings', 'Otonomi'],
];
?>
<nav class="stoq-po-tabs" aria-label="Menu markas agen" id="stoqAgentTabs">
    <?php foreach ($tabs as $key => [$url, $label]): ?>
        <a href="<?= esc($url) ?>"
           data-agent-tab="<?= esc($key) ?>"
           class="btn <?= $active === $key ? 'btn-primary' : 'btn-outline' ?>"
           <?= $active === $key ? 'aria-current="page"' : '' ?>><?= esc($label) ?></a>
    <?php endforeach; ?>
</nav>
