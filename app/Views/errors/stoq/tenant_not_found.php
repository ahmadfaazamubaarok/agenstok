<?= $this->extend('layouts/auth') ?>

<?= $this->section('content') ?>
<p class="mono" style="margin:0 0 var(--space-sm);color:var(--color-ink-muted);">404</p>
<h1 class="auth-title"><?= esc(lang('App.tenantNotFoundTitle')) ?></h1>
<p class="auth-subtitle" style="margin-bottom:0;"><?= esc(lang('App.tenantNotFoundBody')) ?></p>
<?= $this->endSection() ?>
