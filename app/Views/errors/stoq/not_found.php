<?= $this->extend('layouts/auth') ?>

<?= $this->section('content') ?>
<p class="mono" style="margin:0 0 var(--space-sm);color:var(--color-ink-muted);">404</p>
<h1 class="auth-title"><?= esc(lang('App.notFoundTitle')) ?></h1>
<p class="auth-subtitle" style="margin-bottom:var(--space-lg);"><?= esc(lang('App.notFoundBody')) ?></p>
<a href="/" class="btn btn-primary"><?= esc(lang('App.backToHome')) ?></a>
<?= $this->endSection() ?>
