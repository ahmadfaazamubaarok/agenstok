<?php
/** @var string $active inbox|activity|settings */
$tabs = [
    'inbox'    => ['/agent/inbox', 'Persetujuan'],
    'activity' => ['/agent/activity', 'Aktivitas'],
    'settings' => ['/agent/settings', 'Setting'],
];
?>
<nav class="stoq-po-tabs stoq-agent-tabs" aria-label="Menu markas agen" id="stoqAgentTabs">
    <?php foreach ($tabs as $key => [$url, $label]): ?>
        <a href="<?= esc($url) ?>"
           data-agent-tab="<?= esc($key) ?>"
           class="btn btn-sm <?= $active === $key ? 'btn-primary' : 'btn-outline' ?>"
           <?= $active === $key ? 'aria-current="page"' : '' ?>><?= esc($label) ?></a>
    <?php endforeach; ?>
</nav>
