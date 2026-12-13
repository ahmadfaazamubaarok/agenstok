<?php
/** @var string $active inbox|activity|settings */
$tabs = [
    'inbox'    => ['/agent/inbox', 'Inbox'],
    'activity' => ['/agent/activity', 'Aktivitas'],
    'settings' => ['/agent/settings', 'Otonomi'],
];
?>
<nav class="stoq-po-tabs" aria-label="Menu agen">
    <?php foreach ($tabs as $key => [$url, $label]): ?>
        <a href="<?= esc($url) ?>" class="btn <?= $active === $key ? 'btn-primary' : 'btn-outline' ?>" <?= $active === $key ? 'aria-current="page"' : '' ?>><?= esc($label) ?></a>
    <?php endforeach; ?>
</nav>
