<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<?php $tempPassword = session()->getFlashdata('temp_password'); ?>
<div class="page-header">
    <div>
        <h1 class="page-title"><?= esc($user['name']) ?></h1>
        <div class="mono" style="color:var(--color-ink-muted);margin-top:4px;"><?= esc($user['email']) ?></div>
    </div>
    <div style="display:flex;gap:var(--space-sm);flex-wrap:wrap;">
        <button type="button" class="btn btn-outline" data-modal-open="modalEditUser"><?= esc(lang('App.edit')) ?></button>
        <a href="/users" class="btn btn-outline"><?= esc(lang('App.back')) ?></a>
    </div>
</div>

<?php if (! empty($tempPassword)): ?>
    <div class="alert alert-warning" role="status">
        <div style="font-weight:600;margin-bottom:4px;">Password Sementara Admin Gudang:</div>
        <code class="mono" style="font-size:16px;font-weight:700;background:#fff;padding:4px 8px;border-radius:4px;border:1px solid var(--color-warning-border);"><?= esc((string) $tempPassword) ?></code>
    </div>
<?php endif; ?>

<div class="detail-grid">
    <div class="card">
        <h2 style="margin:0 0 var(--space-md);font-size:18px;">Informasi Akun</h2>
        <div class="dl-row">
            <span class="dl-label">Status</span>
            <span class="dl-value">
                <?php if ((int) $user['is_active'] === 1): ?>
                    <span class="badge badge-active">● Aktif</span>
                <?php else: ?>
                    <span class="badge badge-inactive">○ Nonaktif</span>
                <?php endif; ?>
            </span>
        </div>
        <div class="dl-row">
            <span class="dl-label">Wajib Ganti Password</span>
            <span class="dl-value"><?= (int) $user['must_change_password'] === 1 ? 'Ya' : 'Tidak' ?></span>
        </div>
        <div class="dl-row">
            <span class="dl-label">Login Terakhir</span>
            <span class="dl-value"><?= esc(format_wib($user['last_login_at'] ?? null)) ?></span>
        </div>
    </div>

    <div class="card">
        <h2 style="margin:0 0 var(--space-md);font-size:18px;">Gudang &amp; Hak Akses</h2>
        <p style="margin:0 0 var(--space-xs);font-size:13px;color:var(--color-ink-muted);">Gudang Ditugaskan:</p>
        <?php if ($warehouses === []): ?>
            <p style="margin:0 0 var(--space-md);font-size:14px;">Belum ada gudang ditugaskan.</p>
        <?php else: ?>
            <p style="margin:0 0 var(--space-md);font-size:14px;font-weight:500;">
                <?= esc(implode(', ', array_map(static fn (array $w): string => $w['name'], $warehouses))) ?>
            </p>
        <?php endif; ?>

        <p style="margin:0 0 var(--space-xs);font-size:13px;color:var(--color-ink-muted);">Permission:</p>
        <?php if ($permissions === []): ?>
            <p style="margin:0;font-size:14px;">Tidak ada permission.</p>
        <?php else: ?>
            <div style="display:flex;flex-wrap:wrap;gap:var(--space-xs);">
                <?php foreach ($permissions as $perm): ?>
                    <span class="badge badge-active">✓ <?= esc($permissionLabels[$perm] ?? $perm) ?></span>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<div class="card">
    <h2 style="margin:0 0 var(--space-md);font-size:18px;">Kontrol Akun</h2>
    <div style="display:flex;gap:var(--space-sm);flex-wrap:wrap;">
        <?php if ((int) $user['is_active'] === 1): ?>
            <form method="post" action="/users/<?= esc($user['uuid']) ?>/status" data-confirm="Nonaktifkan akun admin gudang ini?">
                <?= csrf_field() ?>
                <input type="hidden" name="is_active" value="0">
                <button type="submit" class="btn btn-danger">Nonaktifkan Akun</button>
            </form>
        <?php else: ?>
            <form method="post" action="/users/<?= esc($user['uuid']) ?>/status">
                <?= csrf_field() ?>
                <input type="hidden" name="is_active" value="1">
                <button type="submit" class="btn btn-primary">Aktifkan Akun</button>
            </form>
        <?php endif; ?>

        <form method="post" action="/users/<?= esc($user['uuid']) ?>/reset-password" data-confirm="Reset password akun ini?">
            <?= csrf_field() ?>
            <button type="submit" class="btn btn-outline">Reset Password</button>
        </form>
    </div>
</div>
<!-- Modal Ubah Admin Gudang -->
<div class="stoq-modal-backdrop" id="modalEditUser" role="dialog" aria-modal="true" aria-labelledby="modalEditUserTitle">
    <div class="stoq-modal stoq-modal-lg">
        <div class="stoq-modal-handle" aria-hidden="true"></div>
        <div class="stoq-modal-header">
            <h2 class="stoq-modal-title" id="modalEditUserTitle"><?= esc(lang('Users.editTitle')) ?></h2>
            <button type="button" class="stoq-modal-close" data-modal-close aria-label="Tutup">&times;</button>
        </div>
        <div class="stoq-modal-body">
            <form method="post" action="/users/<?= esc($user['uuid']) ?>">
                <?= csrf_field() ?>
                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label" for="edit_user_name">Nama Lengkap</label>
                        <input class="form-input" type="text" id="edit_user_name" name="name" value="<?= esc((string) old('name', $user['name'])) ?>" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="edit_user_email">Email</label>
                        <input class="form-input" type="email" id="edit_user_email" name="email" value="<?= esc((string) old('email', $user['email'])) ?>" required>
                    </div>
                </div>
                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label">Gudang yang Ditugaskan</label>
                        <?php if ($allWarehouses === []): ?>
                            <p style="margin:0;color:var(--color-ink-muted);font-size:14px;">Belum ada gudang aktif.</p>
                        <?php else: ?>
                            <?php foreach ($allWarehouses as $w): ?>
                                <label style="display:flex;align-items:center;gap:8px;margin-bottom:6px;font-size:14px;cursor:pointer;">
                                    <input type="checkbox" name="warehouses[]" value="<?= (int) $w['id'] ?>" <?= in_array((int) $w['id'], $assignedWarehouseIds, true) ? 'checked' : '' ?>>
                                    <span><?= esc($w['name']) ?> <span class="mono" style="color:var(--color-ink-muted);">(<?= esc($w['code']) ?>)</span></span>
                                </label>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Hak Akses (Permission)</label>
                        <?php foreach ($permissionLabels as $key => $label): ?>
                            <label style="display:flex;align-items:center;gap:8px;margin-bottom:6px;font-size:14px;cursor:pointer;">
                                <input type="checkbox" name="permissions[]" value="<?= esc($key) ?>" <?= in_array($key, $permissions, true) ? 'checked' : '' ?>>
                                <span><?= esc($label) ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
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
