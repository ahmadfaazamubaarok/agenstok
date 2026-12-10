<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<div class="page-header">
    <h1 class="page-title"><?= esc(lang('Tenant.editTitle')) ?></h1>
    <a href="/admin/tenants/<?= esc($tenant['uuid']) ?>" class="btn btn-outline"><?= esc(lang('App.back')) ?></a>
</div>

<div class="card" style="max-width: 720px;">
    <form method="post" action="/admin/tenants/<?= esc($tenant['uuid']) ?>">
        <?= csrf_field() ?>

        <div class="form-grid-2">
            <div class="form-group">
                <label class="form-label" for="name"><?= esc(lang('Tenant.name')) ?></label>
                <input class="form-input" type="text" id="name" name="name" value="<?= esc((string) old('name', $tenant['name'])) ?>" required>
                <?php if (! empty($errors['name'])): ?>
                    <div class="field-error"><?= esc($errors['name']) ?></div>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label class="form-label" for="subdomain"><?= esc(lang('Tenant.subdomain')) ?></label>
                <input class="form-input mono" type="text" id="subdomain" name="subdomain" value="<?= esc((string) old('subdomain', $tenant['subdomain'])) ?>" placeholder="contoh: budi-jaya" required>
                <div class="form-hint">Akan diakses via <span class="mono">&lt;subdomain&gt;.<?= esc($baseDomain) ?></span></div>
                <?php if (! empty($errors['subdomain'])): ?>
                    <div class="field-error"><?= esc($errors['subdomain']) ?></div>
                <?php endif; ?>
            </div>
        </div>

        <div class="form-grid-2">
            <div class="form-group">
                <label class="form-label" for="plan"><?= esc(lang('Tenant.plan')) ?></label>
                <select class="form-input" id="plan" name="plan">
                    <option value="trial" <?= old('plan', $tenant['plan']) === 'trial' ? 'selected' : '' ?>><?= esc(lang('Tenant.planTrial')) ?></option>
                    <option value="standard" <?= old('plan', $tenant['plan']) === 'standard' ? 'selected' : '' ?>><?= esc(lang('Tenant.planStandard')) ?></option>
                </select>
                <?php if (! empty($errors['plan'])): ?>
                    <div class="field-error"><?= esc($errors['plan']) ?></div>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label class="form-label" for="trial_ends_at"><?= esc(lang('Tenant.trialEndsAt')) ?></label>
                <?php
                $trialDate = '';
                if (! empty($tenant['trial_ends_at'])) {
                    $trialDate = substr((string) $tenant['trial_ends_at'], 0, 10);
                }
                ?>
                <input class="form-input" type="date" id="trial_ends_at" name="trial_ends_at" value="<?= esc((string) old('trial_ends_at', $trialDate)) ?>">
            </div>
        </div>

        <div class="form-grid-2" style="grid-template-columns: repeat(3, minmax(0, 1fr));">
            <div class="form-group">
                <label class="form-label" for="max_warehouses"><?= esc(lang('Tenant.maxWarehouses')) ?></label>
                <input class="form-input" type="number" min="1" id="max_warehouses" name="max_warehouses" value="<?= esc((string) old('max_warehouses', (string) ($tenant['max_warehouses'] ?? ''))) ?>" placeholder="Tanpa batas">
                <?php if (! empty($errors['max_warehouses'])): ?>
                    <div class="field-error"><?= esc($errors['max_warehouses']) ?></div>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label class="form-label" for="max_users"><?= esc(lang('Tenant.maxUsers')) ?></label>
                <input class="form-input" type="number" min="1" id="max_users" name="max_users" value="<?= esc((string) old('max_users', (string) ($tenant['max_users'] ?? ''))) ?>" placeholder="Tanpa batas">
                <?php if (! empty($errors['max_users'])): ?>
                    <div class="field-error"><?= esc($errors['max_users']) ?></div>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label class="form-label" for="max_products"><?= esc(lang('Tenant.maxProducts')) ?></label>
                <input class="form-input" type="number" min="1" id="max_products" name="max_products" value="<?= esc((string) old('max_products', (string) ($tenant['max_products'] ?? ''))) ?>" placeholder="Tanpa batas">
                <?php if (! empty($errors['max_products'])): ?>
                    <div class="field-error"><?= esc($errors['max_products']) ?></div>
                <?php endif; ?>
            </div>
        </div>

        <hr style="border:none;border-top:1px solid var(--color-hairline-cloud);margin:var(--space-xl) 0;">

        <h2 style="margin:0 0 var(--space-lg);font-size:18px;font-weight:600;"><?= esc(lang('Tenant.ownerSection')) ?></h2>

        <div class="form-grid-2">
            <div class="form-group">
                <label class="form-label" for="owner_name"><?= esc(lang('Tenant.ownerName')) ?></label>
                <input class="form-input" type="text" id="owner_name" name="owner_name" value="<?= esc((string) old('owner_name', $owner['name'] ?? '')) ?>" required>
                <?php if (! empty($errors['owner_name'])): ?>
                    <div class="field-error"><?= esc($errors['owner_name']) ?></div>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label class="form-label" for="owner_email"><?= esc(lang('Tenant.ownerEmail')) ?></label>
                <input class="form-input" type="email" id="owner_email" name="owner_email" value="<?= esc((string) old('owner_email', $owner['email'] ?? '')) ?>" required>
                <?php if (! empty($errors['owner_email'])): ?>
                    <div class="field-error"><?= esc($errors['owner_email']) ?></div>
                <?php endif; ?>
            </div>
        </div>

        <div class="form-group" style="max-width:360px;">
            <label class="form-label" for="owner_password">Password Baru Owner (opsional)</label>
            <input class="form-input" type="password" id="owner_password" name="owner_password" minlength="8" placeholder="Kosongkan jika tidak ingin mengubah password">
            <div class="form-hint">Minimal 8 karakter jika diisi.</div>
            <?php if (! empty($errors['owner_password'])): ?>
                <div class="field-error"><?= esc($errors['owner_password']) ?></div>
            <?php endif; ?>
        </div>

        <div style="display:flex;gap:var(--space-sm);margin-top:var(--space-xl);">
            <button type="submit" class="btn btn-primary"><?= esc(lang('App.save')) ?></button>
            <a href="/admin/tenants/<?= esc($tenant['uuid']) ?>" class="btn btn-outline"><?= esc(lang('App.cancel')) ?></a>
        </div>
    </form>
</div>
<?= $this->endSection() ?>
