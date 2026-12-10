<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<div class="page-header">
    <h1 class="page-title"><?= esc(lang('Tenant.title')) ?></h1>
    <div class="stoq-desktop-actions">
        <button type="button" class="btn btn-primary" data-modal-open="modalCreateTenant">+ Buat Owner</button>
    </div>
</div>

<?php $activeFilterCount = ($search !== '' ? 1 : 0) + ($status !== '' ? 1 : 0); ?>
<div class="stoq-filter-trigger-bar">
    <button type="button" class="btn btn-outline" data-modal-open="modalFilterTenants">
        <svg width="16" height="16" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 3c2.755 0 5.455.232 8.083.678.533.09.917.556.917 1.096v1.044a2.25 2.25 0 01-.659 1.591l-5.432 5.432a2.25 2.25 0 00-.659 1.591v2.927a2.25 2.25 0 01-1.244 2.013L9.75 21v-6.568a2.25 2.25 0 00-.659-1.591L3.659 7.409A2.25 2.25 0 013 5.818V4.774c0-.54.384-1.006.917-1.096A48.32 48.32 0 0112 3z" />
        </svg>
        <?= esc(lang('App.filter')) ?>
        <?php if ($activeFilterCount > 0): ?>
            <span class="stoq-filter-badge"><?= $activeFilterCount ?></span>
        <?php endif; ?>
    </button>
    <?php if ($activeFilterCount > 0): ?>
        <a href="/admin/tenants" class="btn btn-outline"><?= esc(lang('App.reset')) ?></a>
    <?php endif; ?>
</div>

<div class="stoq-modal-backdrop" id="modalFilterTenants" role="dialog" aria-modal="true" aria-labelledby="modalFilterTenantsTitle">
    <div class="stoq-modal">
        <div class="stoq-modal-handle" aria-hidden="true"></div>
        <div class="stoq-modal-header">
            <h2 class="stoq-modal-title" id="modalFilterTenantsTitle">Filter Owner / Tenant</h2>
            <button type="button" class="stoq-modal-close" data-modal-close aria-label="Tutup">&times;</button>
        </div>
        <form method="get" action="/admin/tenants">
            <div class="stoq-modal-body">
                <div class="form-group">
                    <label class="form-label" for="filter_t_q">Cari Owner / Bisnis</label>
                    <input type="search" id="filter_t_q" name="q" value="<?= esc($search) ?>" class="form-input" placeholder="Cari nama bisnis atau subdomain...">
                </div>
                <div class="form-group">
                    <label class="form-label" for="filter_t_status">Status</label>
                    <select id="filter_t_status" name="status" class="form-input">
                        <option value=""><?= esc(lang('App.all')) ?> Status</option>
                        <option value="active" <?= $status === 'active' ? 'selected' : '' ?>><?= esc(lang('Tenant.statusActive')) ?></option>
                        <option value="suspended" <?= $status === 'suspended' ? 'selected' : '' ?>><?= esc(lang('Tenant.statusSuspended')) ?></option>
                        <option value="inactive" <?= $status === 'inactive' ? 'selected' : '' ?>><?= esc(lang('Tenant.statusInactive')) ?></option>
                    </select>
                </div>
            </div>
            <div class="stoq-modal-footer">
                <a href="/admin/tenants" class="btn btn-outline"><?= esc(lang('App.reset')) ?></a>
                <button type="submit" class="btn btn-primary"><?= esc(lang('App.filter')) ?></button>
            </div>
        </form>
    </div>
</div>

<?php if ($tenants === []): ?>
    <?= view('partials/_empty_state', [
        'variant'     => 'warehouse',
        'title'       => lang('Tenant.emptyList'),
        'description' => 'Buat akun Owner baru untuk mulai menyediakan workspace inventori tenant.',
        'ctaLabel'    => '+ Buat Owner',
        'ctaModal'    => 'modalCreateTenant',
    ]) ?>
<?php else: ?>
    <div class="stoq-wh-folder-grid">
        <?php foreach ($tenants as $row): ?>
            <?php
            $st = (string) $row['status'];
            $folderTone = $st === 'suspended' ? 'stoq-inv-folder--amber' : '';
            $statusSym  = $st === 'active' ? '●' : ($st === 'suspended' ? '▲' : '○');
            $statusTitle = $st === 'active' ? lang('Tenant.statusActive') : ($st === 'suspended' ? lang('Tenant.statusSuspended') : lang('Tenant.statusInactive'));
            ?>
            <a href="/admin/tenants/<?= esc($row['uuid']) ?>"
               class="stoq-inv-folder <?= $folderTone ?> <?= $st === 'inactive' ? 'is-archived' : '' ?>"
               data-detail-drawer
               data-drawer-title="Detail Tenant">
                <div class="stoq-wh-folder-top">
                    <span class="stoq-inv-folder-code"><?= esc($row['subdomain']) ?></span>
                    <span title="<?= esc($statusTitle) ?>" style="font-size:11px;"><?= $statusSym ?></span>
                </div>
                <div>
                    <div class="stoq-inv-folder-name"><?= esc($row['name']) ?></div>
                    <div class="stoq-inv-folder-sub"><?= esc(ucfirst((string) $row['plan'])) ?> · <?= esc($statusTitle) ?></div>
                </div>
            </a>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php if ($pager !== null): ?>
    <?= view('partials/_pagination', [
        'baseUrl'     => '/admin/tenants',
        'queryParams' => ['q' => $search, 'status' => $status],
        'pager'       => $pager,
        'perPage'     => $perPage ?? 25,
    ]) ?>
<?php endif; ?>

<!-- Modal Buat Tenant -->
<div class="stoq-modal-backdrop" id="modalCreateTenant" role="dialog" aria-modal="true" aria-labelledby="modalCreateTenantTitle">
    <div class="stoq-modal stoq-modal-lg">
        <div class="stoq-modal-handle" aria-hidden="true"></div>
        <div class="stoq-modal-header">
            <h2 class="stoq-modal-title" id="modalCreateTenantTitle"><?= esc(lang('Tenant.createTitle')) ?></h2>
            <button type="button" class="stoq-modal-close" data-modal-close aria-label="Tutup">&times;</button>
        </div>
        <div class="stoq-modal-body">
            <form method="post" action="/admin/tenants">
                <?= csrf_field() ?>
                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label" for="create_t_name"><?= esc(lang('Tenant.name')) ?></label>
                        <input class="form-input" type="text" id="create_t_name" name="name" value="<?= esc((string) old('name')) ?>" required>
                        <?php if (! empty($errors['name'])): ?>
                            <div class="field-error"><?= esc($errors['name']) ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="create_t_sub"><?= esc(lang('Tenant.subdomain')) ?></label>
                        <input class="form-input mono" type="text" id="create_t_sub" name="subdomain" value="<?= esc((string) old('subdomain')) ?>" placeholder="contoh: budi-jaya" required>
                        <div class="form-hint">Akan diakses via <span class="mono">&lt;subdomain&gt;.<?= esc($baseDomain) ?></span></div>
                        <?php if (! empty($errors['subdomain'])): ?>
                            <div class="field-error"><?= esc($errors['subdomain']) ?></div>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label" for="create_t_plan"><?= esc(lang('Tenant.plan')) ?></label>
                        <select class="form-input" id="create_t_plan" name="plan">
                            <option value="trial" <?= old('plan', 'trial') === 'trial' ? 'selected' : '' ?>><?= esc(lang('Tenant.planTrial')) ?></option>
                            <option value="standard" <?= old('plan') === 'standard' ? 'selected' : '' ?>><?= esc(lang('Tenant.planStandard')) ?></option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="create_t_trial"><?= esc(lang('Tenant.trialEndsAt')) ?></label>
                        <input class="form-input" type="date" id="create_t_trial" name="trial_ends_at" value="<?= esc((string) old('trial_ends_at')) ?>">
                    </div>
                </div>
                <div class="form-grid-2" style="grid-template-columns: repeat(3, minmax(0, 1fr));">
                    <div class="form-group">
                        <label class="form-label" for="create_t_mwh"><?= esc(lang('Tenant.maxWarehouses')) ?></label>
                        <input class="form-input" type="number" min="1" id="create_t_mwh" name="max_warehouses" value="<?= esc((string) old('max_warehouses')) ?>" placeholder="Tanpa batas">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="create_t_mus"><?= esc(lang('Tenant.maxUsers')) ?></label>
                        <input class="form-input" type="number" min="1" id="create_t_mus" name="max_users" value="<?= esc((string) old('max_users')) ?>" placeholder="Tanpa batas">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="create_t_mpr"><?= esc(lang('Tenant.maxProducts')) ?></label>
                        <input class="form-input" type="number" min="1" id="create_t_mpr" name="max_products" value="<?= esc((string) old('max_products')) ?>" placeholder="Tanpa batas">
                    </div>
                </div>
                <hr style="border:none;border-top:1px solid var(--color-hairline-cloud);margin:var(--space-lg) 0;">
                <h3 style="margin:0 0 var(--space-md);font-size:16px;font-weight:600;"><?= esc(lang('Tenant.ownerSection')) ?></h3>
                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label" for="create_t_oname"><?= esc(lang('Tenant.ownerName')) ?></label>
                        <input class="form-input" type="text" id="create_t_oname" name="owner_name" value="<?= esc((string) old('owner_name')) ?>" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="create_t_oemail"><?= esc(lang('Tenant.ownerEmail')) ?></label>
                        <input class="form-input" type="email" id="create_t_oemail" name="owner_email" value="<?= esc((string) old('owner_email')) ?>" required>
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label" for="create_t_opass"><?= esc(lang('Tenant.ownerPassword')) ?></label>
                    <input class="form-input" type="password" id="create_t_opass" name="owner_password" minlength="8" required>
                    <div class="form-hint"><?= esc(lang('Tenant.ownerPasswordHint')) ?></div>
                </div>
                <div class="stoq-modal-footer">
                    <button type="button" class="btn btn-outline" data-modal-close><?= esc(lang('App.cancel')) ?></button>
                    <button type="submit" class="btn btn-primary"><?= esc(lang('App.save')) ?></button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Ubah Tenant -->
<div class="stoq-modal-backdrop" id="modalEditTenant" role="dialog" aria-modal="true" aria-labelledby="modalEditTenantTitle">
    <div class="stoq-modal stoq-modal-lg">
        <div class="stoq-modal-handle" aria-hidden="true"></div>
        <div class="stoq-modal-header">
            <h2 class="stoq-modal-title" id="modalEditTenantTitle"><?= esc(lang('Tenant.editTitle')) ?></h2>
            <button type="button" class="stoq-modal-close" data-modal-close aria-label="Tutup">&times;</button>
        </div>
        <div class="stoq-modal-body">
            <form method="post" action="/admin/tenants/0" id="formEditTenant">
                <?= csrf_field() ?>
                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label" for="edit_t_name"><?= esc(lang('Tenant.name')) ?></label>
                        <input class="form-input" type="text" id="edit_t_name" name="name" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="edit_t_sub"><?= esc(lang('Tenant.subdomain')) ?></label>
                        <input class="form-input mono" type="text" id="edit_t_sub" name="subdomain" placeholder="contoh: budi-jaya" required>
                        <div class="form-hint">Akan diakses via <span class="mono">&lt;subdomain&gt;.<?= esc($baseDomain) ?></span></div>
                    </div>
                </div>
                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label" for="edit_t_plan"><?= esc(lang('Tenant.plan')) ?></label>
                        <select class="form-input" id="edit_t_plan" name="plan">
                            <option value="trial"><?= esc(lang('Tenant.planTrial')) ?></option>
                            <option value="standard"><?= esc(lang('Tenant.planStandard')) ?></option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="edit_t_trial"><?= esc(lang('Tenant.trialEndsAt')) ?></label>
                        <input class="form-input" type="date" id="edit_t_trial" name="trial_ends_at">
                    </div>
                </div>
                <div class="form-grid-2" style="grid-template-columns: repeat(3, minmax(0, 1fr));">
                    <div class="form-group">
                        <label class="form-label" for="edit_t_mwh"><?= esc(lang('Tenant.maxWarehouses')) ?></label>
                        <input class="form-input" type="number" min="1" id="edit_t_mwh" name="max_warehouses" placeholder="Tanpa batas">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="edit_t_mus"><?= esc(lang('Tenant.maxUsers')) ?></label>
                        <input class="form-input" type="number" min="1" id="edit_t_mus" name="max_users" placeholder="Tanpa batas">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="edit_t_mpr"><?= esc(lang('Tenant.maxProducts')) ?></label>
                        <input class="form-input" type="number" min="1" id="edit_t_mpr" name="max_products" placeholder="Tanpa batas">
                    </div>
                </div>
                <hr style="border:none;border-top:1px solid var(--color-hairline-cloud);margin:var(--space-lg) 0;">
                <h3 style="margin:0 0 var(--space-md);font-size:16px;font-weight:600;"><?= esc(lang('Tenant.ownerSection')) ?></h3>
                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label" for="edit_t_oname"><?= esc(lang('Tenant.ownerName')) ?></label>
                        <input class="form-input" type="text" id="edit_t_oname" name="owner_name" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="edit_t_oemail"><?= esc(lang('Tenant.ownerEmail')) ?></label>
                        <input class="form-input" type="email" id="edit_t_oemail" name="owner_email" required>
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label" for="edit_t_opass">Password Baru Owner (opsional)</label>
                    <input class="form-input" type="password" id="edit_t_opass" name="owner_password" minlength="8" placeholder="Kosongkan jika tidak ingin mengubah password">
                    <div class="form-hint">Minimal 8 karakter jika diisi.</div>
                </div>
                <div class="stoq-modal-footer">
                    <button type="button" class="btn btn-outline" data-modal-close><?= esc(lang('App.cancel')) ?></button>
                    <button type="submit" class="btn btn-primary"><?= esc(lang('App.save')) ?></button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
document.querySelectorAll('.js-edit-tenant').forEach(function (btn) {
    btn.addEventListener('click', function () {
        document.getElementById('formEditTenant').action = '/admin/tenants/' + btn.getAttribute('data-id');
        document.getElementById('edit_t_name').value = btn.getAttribute('data-name') || '';
        document.getElementById('edit_t_sub').value = btn.getAttribute('data-subdomain') || '';
        document.getElementById('edit_t_plan').value = btn.getAttribute('data-plan') || 'trial';
        document.getElementById('edit_t_trial').value = btn.getAttribute('data-trial') || '';
        document.getElementById('edit_t_mwh').value = btn.getAttribute('data-max-wh') || '';
        document.getElementById('edit_t_mus').value = btn.getAttribute('data-max-users') || '';
        document.getElementById('edit_t_mpr').value = btn.getAttribute('data-max-prod') || '';
        document.getElementById('edit_t_oname').value = btn.getAttribute('data-owner-name') || '';
        document.getElementById('edit_t_oemail').value = btn.getAttribute('data-owner-email') || '';
        document.getElementById('edit_t_opass').value = '';
        window.stoqModal.open('modalEditTenant');
    });
});
</script>

<div class="stoq-fab-wrap">
    <button type="button" class="stoq-fab-main" data-modal-open="modalCreateTenant" aria-label="Buat Owner" title="Buat Owner">
        <svg class="stoq-fab-plus" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
        </svg>
    </button>
</div>
<?= $this->endSection() ?>
