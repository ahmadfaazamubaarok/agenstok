<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<div class="page-header">
    <h1 class="page-title"><?= esc(lang('Users.editTitle')) ?></h1>
    <a href="/users/<?= esc($user['uuid']) ?>" class="btn btn-outline"><?= esc(lang('App.back')) ?></a>
</div>

<div class="card" style="max-width: 720px;">
    <form method="post" action="/users/<?= esc($user['uuid']) ?>">
        <?= csrf_field() ?>

        <div class="form-grid-2">
            <div class="form-group">
                <label class="form-label" for="name">Nama Lengkap</label>
                <input class="form-input" type="text" id="name" name="name" value="<?= esc((string) old('name', $user['name'])) ?>" required>
                <?php if (! empty($errors['name'])): ?>
                    <div class="field-error"><?= esc($errors['name']) ?></div>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label class="form-label" for="email">Email</label>
                <input class="form-input" type="email" id="email" name="email" value="<?= esc((string) old('email', $user['email'])) ?>" required>
                <?php if (! empty($errors['email'])): ?>
                    <div class="field-error"><?= esc($errors['email']) ?></div>
                <?php endif; ?>
            </div>
        </div>

        <div class="form-grid-2">
            <div class="form-group">
                <label class="form-label">Gudang yang Ditugaskan</label>
                <?php if ($warehouses === []): ?>
                    <p style="margin:0;color:var(--color-ink-muted);font-size:14px;">Belum ada gudang aktif.</p>
                <?php else: ?>
                    <?php $selectedWh = old('warehouses') !== null ? (array) old('warehouses') : array_map('strval', $assignedIds); ?>
                    <?php foreach ($warehouses as $w): ?>
                        <label style="display:flex;align-items:center;gap:8px;margin-bottom:6px;font-size:14px;cursor:pointer;">
                            <input type="checkbox" name="warehouses[]" value="<?= (int) $w['id'] ?>" <?= in_array((string) $w['id'], array_map('strval', $selectedWh), true) ? 'checked' : '' ?>>
                            <span><?= esc($w['name']) ?> <span class="mono" style="color:var(--color-ink-muted);">(<?= esc($w['code']) ?>)</span></span>
                        </label>
                    <?php endforeach; ?>
                <?php endif; ?>
                <?php if (! empty($errors['warehouses'])): ?>
                    <div class="field-error"><?= esc($errors['warehouses']) ?></div>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label class="form-label">Hak Akses (Permission)</label>
                <?php $selectedPerms = old('permissions') !== null ? (array) old('permissions') : $assignedPerms; ?>
                <?php foreach ($permissionLabels as $key => $label): ?>
                    <label style="display:flex;align-items:center;gap:8px;margin-bottom:6px;font-size:14px;cursor:pointer;">
                        <input type="checkbox" name="permissions[]" value="<?= esc($key) ?>" <?= in_array($key, $selectedPerms, true) ? 'checked' : '' ?>>
                        <span><?= esc($label) ?></span>
                    </label>
                <?php endforeach; ?>
                <?php if (! empty($errors['permissions'])): ?>
                    <div class="field-error"><?= esc($errors['permissions']) ?></div>
                <?php endif; ?>
            </div>
        </div>

        <div style="display:flex;gap:var(--space-sm);margin-top:var(--space-lg);">
            <button type="submit" class="btn btn-primary"><?= esc(lang('App.save')) ?></button>
            <a href="/users/<?= esc($user['uuid']) ?>" class="btn btn-outline"><?= esc(lang('App.cancel')) ?></a>
        </div>
    </form>
</div>
<?= $this->endSection() ?>
