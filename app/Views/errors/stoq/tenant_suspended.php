<?= $this->extend('layouts/auth') ?>

<?= $this->section('content') ?>
<p class="mono" style="margin:0 0 var(--space-sm);color:var(--color-danger-text);">403</p>
<h1 class="auth-title"><?= esc(lang('App.tenantSuspendedTitle')) ?></h1>
<p class="auth-subtitle" style="margin-bottom:0;"><?= esc(lang('App.tenantSuspendedBody')) ?></p>
<?= $this->endSection() ?>
