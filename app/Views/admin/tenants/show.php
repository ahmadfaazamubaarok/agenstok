<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<?php
$st = (string) $tenant['status'];
$badgeClass = match ($st) {
    'active'    => 'badge-active',
    'suspended' => 'badge-suspended',
    default     => 'badge-inactive',
};
$badgeLabel = match ($st) {
    'active'    => '● ' . lang('Tenant.statusActive'),
    'suspended' => '▲ ' . lang('Tenant.statusSuspended'),
    default     => '○ ' . lang('Tenant.statusInactive'),
};
$tempPassword = session()->getFlashdata('temp_password');
?>
<div class="page-header">
    <div>
        <h1 class="page-title"><?= esc($tenant['name']) ?></h1>
        <div class="mono" style="color:var(--color-ink-muted);margin-top:4px;">
            <?= esc($tenant['subdomain'] . '.' . $baseDomain) ?>
        </div>
    </div>
    <div style="display:flex;gap:var(--space-sm);flex-wrap:wrap;">
        <?php if ($st === 'active' && $owner !== null && (int) ($owner['is_active'] ?? 0) === 1): ?>
            <form method="post" action="/admin/tenants/<?= esc($tenant['uuid']) ?>/impersonate" style="margin:0;">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-primary">Masuk sebagai Owner</button>
            </form>
        <?php endif; ?>
        <button type="button" class="btn btn-outline" data-modal-open="modalEditTenant"><?= esc(lang('App.edit')) ?></button>
        <a href="/admin/tenants" class="btn btn-outline"><?= esc(lang('App.back')) ?></a>
    </div>
</div>

<?php if (! empty($tempPassword)): ?>
    <div class="alert alert-warning" role="status">
        <div style="font-weight:600;margin-bottom:4px;">Password Sementara Owner:</div>
        <code class="mono" style="font-size:16px;font-weight:700;background:#fff;padding:4px 8px;border-radius:4px;border:1px solid var(--color-warning-border);"><?= esc((string) $tempPassword) ?></code>
    </div>
<?php endif; ?>

<div class="kpi-grid" style="grid-template-columns: repeat(3, minmax(0, 1fr));">
    <div class="kpi-card">
        <div class="kpi-label">Jumlah User</div>
        <div class="kpi-value"><?= esc((string) $stats['users']) ?></div>
        <div class="kpi-meta">Maks: <?= $tenant['max_users'] !== null ? esc((string) $tenant['max_users']) : 'Tanpa batas' ?></div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label">Jumlah Gudang</div>
        <div class="kpi-value"><?= esc((string) $stats['warehouses']) ?></div>
        <div class="kpi-meta">Maks: <?= $tenant['max_warehouses'] !== null ? esc((string) $tenant['max_warehouses']) : 'Tanpa batas' ?></div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label">Jumlah Produk</div>
        <div class="kpi-value"><?= esc((string) $stats['products']) ?></div>
        <div class="kpi-meta">Maks: <?= $tenant['max_products'] !== null ? esc((string) $tenant['max_products']) : 'Tanpa batas' ?></div>
    </div>
</div>

<div class="detail-grid">
    <div class="card">
        <h2 style="margin:0 0 var(--space-md);font-size:18px;">Informasi Owner</h2>
        <div class="dl-row">
            <span class="dl-label"><?= esc(lang('Tenant.status')) ?></span>
            <span class="dl-value"><span class="badge <?= $badgeClass ?>"><?= esc($badgeLabel) ?></span></span>
        </div>
        <div class="dl-row">
            <span class="dl-label"><?= esc(lang('Tenant.plan')) ?></span>
            <span class="dl-value"><?= esc(ucfirst((string) $tenant['plan'])) ?></span>
        </div>
        <div class="dl-row">
            <span class="dl-label"><?= esc(lang('Tenant.trialEndsAt')) ?></span>
            <span class="dl-value"><?= esc(format_wib($tenant['trial_ends_at'] ?? null)) ?></span>
        </div>
        <div class="dl-row">
            <span class="dl-label"><?= esc(lang('App.createdAt')) ?></span>
            <span class="dl-value"><?= esc(format_wib($tenant['created_at'] ?? null)) ?></span>
        </div>
    </div>

    <div class="card">
        <h2 style="margin:0 0 var(--space-md);font-size:18px;"><?= esc(lang('Tenant.ownerSection')) ?></h2>
        <?php if ($owner !== null): ?>
            <div class="dl-row">
                <span class="dl-label"><?= esc(lang('Tenant.ownerName')) ?></span>
                <span class="dl-value"><?= esc($owner['name']) ?></span>
            </div>
            <div class="dl-row">
                <span class="dl-label"><?= esc(lang('Tenant.ownerEmail')) ?></span>
                <span class="dl-value mono"><?= esc($owner['email']) ?></span>
            </div>
            <div class="dl-row">
                <span class="dl-label">Wajib Ganti Password</span>
                <span class="dl-value"><?= (int) $owner['must_change_password'] === 1 ? 'Ya' : 'Tidak' ?></span>
            </div>
            <div class="dl-row">
                <span class="dl-label">Login Terakhir</span>
                <span class="dl-value"><?= esc(format_wib($owner['last_login_at'] ?? null)) ?></span>
            </div>
        <?php else: ?>
            <p style="margin:0;color:var(--color-ink-muted);">Data Owner tidak tersedia.</p>
        <?php endif; ?>
    </div>
</div>

<div class="card">
    <h2 style="margin:0 0 var(--space-md);font-size:18px;">Kontrol Status &amp; Keamanan</h2>
    <div style="display:flex;gap:var(--space-sm);flex-wrap:wrap;">
        <?php if ($st !== 'active'): ?>
            <form method="post" action="/admin/tenants/<?= esc($tenant['uuid']) ?>/status" data-confirm="Aktifkan kembali owner ini?">
                <?= csrf_field() ?>
                <input type="hidden" name="status" value="active">
                <button type="submit" class="btn btn-primary">Aktifkan Owner</button>
            </form>
        <?php endif; ?>

        <?php if ($st !== 'suspended'): ?>
            <form method="post" action="/admin/tenants/<?= esc($tenant['uuid']) ?>/status" data-confirm="Tangguhkan owner ini? Semua user owner tidak akan bisa login.">
                <?= csrf_field() ?>
                <input type="hidden" name="status" value="suspended">
                <button type="submit" class="btn btn-danger">Tangguhkan Owner</button>
            </form>
        <?php endif; ?>

        <?php if ($st !== 'inactive'): ?>
            <form method="post" action="/admin/tenants/<?= esc($tenant['uuid']) ?>/status" data-confirm="Nonaktifkan owner ini?">
                <?= csrf_field() ?>
                <input type="hidden" name="status" value="inactive">
                <button type="submit" class="btn btn-outline">Nonaktifkan</button>
            </form>
        <?php endif; ?>

        <form method="post" action="/admin/tenants/<?= esc($tenant['uuid']) ?>/reset-owner-password" data-confirm="Reset password Owner dan buat password sementara baru?">
            <?= csrf_field() ?>
            <button type="submit" class="btn btn-outline">Reset Password Owner</button>
        </form>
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
            <form method="post" action="/admin/tenants/<?= esc($tenant['uuid']) ?>">
                <?= csrf_field() ?>
                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label" for="edit_t_name"><?= esc(lang('Tenant.name')) ?></label>
                        <input class="form-input" type="text" id="edit_t_name" name="name" value="<?= esc((string) old('name', $tenant['name'])) ?>" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="edit_t_sub"><?= esc(lang('Tenant.subdomain')) ?></label>
                        <input class="form-input mono" type="text" id="edit_t_sub" name="subdomain" value="<?= esc((string) old('subdomain', $tenant['subdomain'])) ?>" placeholder="contoh: budi-jaya" required>
                        <div class="form-hint">Akan diakses via <span class="mono">&lt;subdomain&gt;.<?= esc($baseDomain) ?></span></div>
                    </div>
                </div>
                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label" for="edit_t_plan"><?= esc(lang('Tenant.plan')) ?></label>
                        <select class="form-input" id="edit_t_plan" name="plan">
                            <option value="trial" <?= old('plan', $tenant['plan']) === 'trial' ? 'selected' : '' ?>><?= esc(lang('Tenant.planTrial')) ?></option>
                            <option value="standard" <?= old('plan', $tenant['plan']) === 'standard' ? 'selected' : '' ?>><?= esc(lang('Tenant.planStandard')) ?></option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="edit_t_trial"><?= esc(lang('Tenant.trialEndsAt')) ?></label>
                        <input class="form-input" type="date" id="edit_t_trial" name="trial_ends_at" value="<?= esc((string) old('trial_ends_at', $tenant['trial_ends_at'] ? date('Y-m-d', strtotime($tenant['trial_ends_at'])) : '')) ?>">
                    </div>
                </div>
                <div class="form-grid-2" style="grid-template-columns: repeat(3, minmax(0, 1fr));">
                    <div class="form-group">
                        <label class="form-label" for="edit_t_mwh"><?= esc(lang('Tenant.maxWarehouses')) ?></label>
                        <input class="form-input" type="number" min="1" id="edit_t_mwh" name="max_warehouses" value="<?= esc((string) old('max_warehouses', $tenant['max_warehouses'] ?? '')) ?>" placeholder="Tanpa batas">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="edit_t_mus"><?= esc(lang('Tenant.maxUsers')) ?></label>
                        <input class="form-input" type="number" min="1" id="edit_t_mus" name="max_users" value="<?= esc((string) old('max_users', $tenant['max_users'] ?? '')) ?>" placeholder="Tanpa batas">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="edit_t_mpr"><?= esc(lang('Tenant.maxProducts')) ?></label>
                        <input class="form-input" type="number" min="1" id="edit_t_mpr" name="max_products" value="<?= esc((string) old('max_products', $tenant['max_products'] ?? '')) ?>" placeholder="Tanpa batas">
                    </div>
                </div>
                <hr style="border:none;border-top:1px solid var(--color-hairline-cloud);margin:var(--space-lg) 0;">
                <h3 style="margin:0 0 var(--space-md);font-size:16px;font-weight:600;"><?= esc(lang('Tenant.ownerSection')) ?></h3>
                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label" for="edit_t_oname"><?= esc(lang('Tenant.ownerName')) ?></label>
                        <input class="form-input" type="text" id="edit_t_oname" name="owner_name" value="<?= esc((string) old('owner_name', $owner['name'] ?? '')) ?>" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="edit_t_oemail"><?= esc(lang('Tenant.ownerEmail')) ?></label>
                        <input class="form-input" type="email" id="edit_t_oemail" name="owner_email" value="<?= esc((string) old('owner_email', $owner['email'] ?? '')) ?>" required>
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
<?= $this->endSection() ?>
