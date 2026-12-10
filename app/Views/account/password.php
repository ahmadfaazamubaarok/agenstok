<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<h1 class="page-title"><?= esc(lang('Auth.changePasswordTitle')) ?></h1>

<div class="card" style="max-width: 520px;">
    <p style="margin-top:0;color:var(--color-ink-muted);font-size:14px;">
        <?= esc(lang('Auth.changePasswordSubtitle')) ?>
    </p>

    <form method="post" action="/account/password">
        <?= csrf_field() ?>

        <div class="form-group">
            <label class="form-label" for="current_password"><?= esc(lang('Auth.currentPasswordLabel')) ?></label>
            <input class="form-input" type="password" id="current_password" name="current_password" autocomplete="current-password" required>
        </div>

        <div class="form-group">
            <label class="form-label" for="new_password"><?= esc(lang('Auth.newPasswordLabel')) ?></label>
            <input class="form-input" type="password" id="new_password" name="new_password" autocomplete="new-password" minlength="8" required>
        </div>

        <div class="form-group">
            <label class="form-label" for="confirm_password"><?= esc(lang('Auth.confirmPasswordLabel')) ?></label>
            <input class="form-input" type="password" id="confirm_password" name="confirm_password" autocomplete="new-password" minlength="8" required>
        </div>

        <button type="submit" class="btn btn-primary">
            <?= esc(lang('App.save')) ?>
        </button>
    </form>
</div>
<?= $this->endSection() ?>
