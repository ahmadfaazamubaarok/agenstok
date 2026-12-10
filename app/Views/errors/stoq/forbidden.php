<?= $this->extend('layouts/auth') ?>

<?= $this->section('content') ?>
<p class="mono" style="margin:0 0 var(--space-sm);color:var(--color-ink-muted);">403</p>
<h1 class="auth-title"><?= esc(lang('App.forbiddenTitle')) ?></h1>
<p class="auth-subtitle" style="margin-bottom:var(--space-lg);"><?= esc(lang('App.forbiddenBody')) ?></p>
<a href="/" class="btn btn-primary"><?= esc(lang('App.backToHome')) ?></a>
<?= $this->endSection() ?>
