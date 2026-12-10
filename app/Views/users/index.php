<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<div class="page-header">
    <h1 class="page-title"><?= esc(lang('Users.title')) ?></h1>
    <div class="stoq-desktop-actions">
        <button type="button" class="btn btn-primary" data-modal-open="modalCreateUser">+ Tambah Admin Gudang</button>
    </div>
</div>

<?php $activeFilterCount = ($search !== '' ? 1 : 0) + ($status !== '' ? 1 : 0); ?>
<div class="stoq-filter-trigger-bar">
    <button type="button" class="btn btn-outline" data-modal-open="modalFilterUsers">
        <svg width="16" height="16" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 3c2.755 0 5.455.232 8.083.678.533.09.917.556.917 1.096v1.044a2.25 2.25 0 01-.659 1.591l-5.432 5.432a2.25 2.25 0 00-.659 1.591v2.927a2.25 2.25 0 01-1.244 2.013L9.75 21v-6.568a2.25 2.25 0 00-.659-1.591L3.659 7.409A2.25 2.25 0 013 5.818V4.774c0-.54.384-1.006.917-1.096A48.32 48.32 0 0112 3z" />
        </svg>
        <?= esc(lang('App.filter')) ?>
        <?php if ($activeFilterCount > 0): ?>
            <span class="stoq-filter-badge"><?= $activeFilterCount ?></span>
        <?php endif; ?>
    </button>
    <?php if ($activeFilterCount > 0): ?>
        <a href="/users" class="btn btn-outline"><?= esc(lang('App.reset')) ?></a>
    <?php endif; ?>
</div>

<div class="stoq-modal-backdrop" id="modalFilterUsers" role="dialog" aria-modal="true" aria-labelledby="modalFilterUsersTitle">
    <div class="stoq-modal">
        <div class="stoq-modal-handle" aria-hidden="true"></div>
        <div class="stoq-modal-header">
            <h2 class="stoq-modal-title" id="modalFilterUsersTitle">Filter Admin Gudang</h2>
            <button type="button" class="stoq-modal-close" data-modal-close aria-label="Tutup">&times;</button>
        </div>
        <form method="get" action="/users">
            <div class="stoq-modal-body">
                <div class="form-group">
                    <label class="form-label" for="filter_user_q">Cari Admin</label>
                    <input type="search" id="filter_user_q" name="q" value="<?= esc($search) ?>" class="form-input" placeholder="Cari nama atau email...">
                </div>
                <div class="form-group">
                    <label class="form-label" for="filter_user_status">Status</label>
                    <select id="filter_user_status" name="status" class="form-input">
                        <option value=""><?= esc(lang('App.all')) ?> Status</option>
                        <option value="active" <?= $status === 'active' ? 'selected' : '' ?>>Aktif</option>
                        <option value="inactive" <?= $status === 'inactive' ? 'selected' : '' ?>>Nonaktif</option>
                    </select>
                </div>
            </div>
            <div class="stoq-modal-footer">
                <a href="/users" class="btn btn-outline"><?= esc(lang('App.reset')) ?></a>
                <button type="submit" class="btn btn-primary"><?= esc(lang('App.filter')) ?></button>
            </div>
        </form>
    </div>
</div>

<?php if ($users === []): ?>
    <?= view('partials/_empty_state', [
        'variant'     => 'user',
        'title'       => lang('Users.emptyList'),
        'description' => 'Tambahkan Admin Gudang untuk membantu operasional stok sesuai hak akses yang Anda tentukan.',
        'ctaLabel'    => '+ Tambah Admin Gudang',
        'ctaModal'    => 'modalCreateUser',
    ]) ?>
<?php else: ?>
    <div class="stoq-card-grid">
        <?php foreach ($users as $u): ?>
            <?php
            $uid       = (int) $u['id'];
            $whNames   = $warehousesByUser[$uid] ?? [];
            $whIds     = $warehouseIdsByUser[$uid] ?? [];
            $userPerms = $permsByUser[$uid] ?? [];
            $permCount = count($userPerms);
            $trimmed   = trim((string) $u['name']);
            $initial   = $trimmed !== '' ? mb_strtoupper(mb_substr($trimmed, 0, 1)) : 'U';
            $isActive  = (int) $u['is_active'] === 1;
            ?>
            <article class="stoq-entity-card <?= $isActive ? '' : 'is-archived' ?>">
                <div class="stoq-card-top">
                    <div style="display:flex;align-items:center;gap:12px;min-width:0;">
                        <span class="stoq-icon-chip <?= $isActive ? 'stoq-icon-chip--lime' : 'stoq-icon-chip--slate' ?>" aria-hidden="true">
                            <?= esc($initial) ?>
                        </span>
                        <div style="min-width:0;">
                            <h2 class="stoq-card-title"><?= esc($u['name']) ?></h2>
                            <div class="mono" style="font-size:12px;color:var(--color-ink-muted);overflow:hidden;text-overflow:ellipsis;white-space:nowrap;"><?= esc($u['email']) ?></div>
                        </div>
                    </div>
                    <div>
                        <?php if ($isActive): ?>
                            <span class="badge badge-active">● Aktif</span>
                        <?php else: ?>
                            <span class="badge badge-inactive">○ Nonaktif</span>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="stoq-card-meta">
                    <span class="stoq-pill"><?= esc((string) $permCount) ?> Akses</span>
                    <?php foreach (array_slice($whNames, 0, 2) as $wn): ?>
                        <span class="stoq-pill"><?= esc($wn) ?></span>
                    <?php endforeach; ?>
                    <?php if (count($whNames) > 2): ?>
                        <span class="stoq-pill">+<?= count($whNames) - 2 ?></span>
                    <?php endif; ?>
                </div>

                <div class="stoq-card-footer" style="justify-content:flex-end;">
                    <div style="display:flex;gap:6px;">
                        <button
                            type="button"
                            class="btn btn-outline js-edit-user"
                            style="min-height:34px;padding:4px 10px;"
                            data-id="<?= esc($u['uuid']) ?>"
                            data-name="<?= esc($u['name']) ?>"
                            data-email="<?= esc($u['email']) ?>"
                            data-warehouses="<?= esc(json_encode($whIds)) ?>"
                            data-perms="<?= esc(json_encode($userPerms)) ?>"
                        ><?= esc(lang('App.edit')) ?></button>
                        <a href="/users/<?= esc($u['uuid']) ?>" class="btn btn-outline" style="min-height:34px;padding:4px 10px;" data-detail-drawer data-drawer-title="Detail Admin Gudang">
                            <?= esc(lang('App.detail')) ?>
                        </a>
                    </div>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php if ($pager !== null): ?>
    <?= view('partials/_pagination', [
        'baseUrl'     => '/users',
        'queryParams' => ['q' => $search, 'status' => $status],
        'pager'       => $pager,
        'perPage'     => $perPage ?? 25,
    ]) ?>
<?php endif; ?>

<!-- Modal Tambah Admin Gudang -->
<div class="stoq-modal-backdrop" id="modalCreateUser" role="dialog" aria-modal="true" aria-labelledby="modalCreateUserTitle">
    <div class="stoq-modal stoq-modal-lg">
        <div class="stoq-modal-handle" aria-hidden="true"></div>
        <div class="stoq-modal-header">
            <h2 class="stoq-modal-title" id="modalCreateUserTitle"><?= esc(lang('Users.createTitle')) ?></h2>
            <button type="button" class="stoq-modal-close" data-modal-close aria-label="Tutup">&times;</button>
        </div>
        <div class="stoq-modal-body">
            <form method="post" action="/users">
                <?= csrf_field() ?>
                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label" for="create_user_name">Nama Lengkap</label>
                        <input class="form-input" type="text" id="create_user_name" name="name" value="<?= esc((string) old('name')) ?>" required>
                        <?php if (! empty($errors['name'])): ?>
                            <div class="field-error"><?= esc($errors['name']) ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="create_user_email">Email</label>
                        <input class="form-input" type="email" id="create_user_email" name="email" value="<?= esc((string) old('email')) ?>" required>
                        <?php if (! empty($errors['email'])): ?>
                            <div class="field-error"><?= esc($errors['email']) ?></div>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label" for="create_user_password">Password Awal</label>
                    <input class="form-input" type="password" id="create_user_password" name="password" minlength="8" required>
                    <div class="form-hint">Minimal 8 karakter. Wajib diganti saat login pertama.</div>
                    <?php if (! empty($errors['password'])): ?>
                        <div class="field-error"><?= esc($errors['password']) ?></div>
                    <?php endif; ?>
                </div>
                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label">Gudang yang Ditugaskan</label>
                        <?php if ($warehouses === []): ?>
                            <p style="margin:0;color:var(--color-ink-muted);font-size:14px;">Belum ada gudang aktif.</p>
                        <?php else: ?>
                            <?php $oldWh = (array) old('warehouses', []); ?>
                            <?php foreach ($warehouses as $w): ?>
                                <label style="display:flex;align-items:center;gap:8px;margin-bottom:6px;font-size:14px;cursor:pointer;">
                                    <input type="checkbox" name="warehouses[]" value="<?= (int) $w['id'] ?>" <?= in_array((string) $w['id'], array_map('strval', $oldWh), true) ? 'checked' : '' ?>>
                                    <span><?= esc($w['name']) ?> <span class="mono" style="color:var(--color-ink-muted);">(<?= esc($w['code']) ?>)</span></span>
                                </label>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Hak Akses (Permission)</label>
                        <?php $oldPerms = (array) old('permissions', []); ?>
                        <?php foreach ($permissionLabels as $key => $label): ?>
                            <label style="display:flex;align-items:center;gap:8px;margin-bottom:6px;font-size:14px;cursor:pointer;">
                                <input type="checkbox" name="permissions[]" value="<?= esc($key) ?>" <?= in_array($key, $oldPerms, true) ? 'checked' : '' ?>>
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

<!-- Modal Ubah Admin Gudang -->
<div class="stoq-modal-backdrop" id="modalEditUser" role="dialog" aria-modal="true" aria-labelledby="modalEditUserTitle">
    <div class="stoq-modal stoq-modal-lg">
        <div class="stoq-modal-handle" aria-hidden="true"></div>
        <div class="stoq-modal-header">
            <h2 class="stoq-modal-title" id="modalEditUserTitle"><?= esc(lang('Users.editTitle')) ?></h2>
            <button type="button" class="stoq-modal-close" data-modal-close aria-label="Tutup">&times;</button>
        </div>
        <div class="stoq-modal-body">
            <form method="post" action="/users/0" id="formEditUser">
                <?= csrf_field() ?>
                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label" for="edit_user_name">Nama Lengkap</label>
                        <input class="form-input" type="text" id="edit_user_name" name="name" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="edit_user_email">Email</label>
                        <input class="form-input" type="email" id="edit_user_email" name="email" required>
                    </div>
                </div>
                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label">Gudang yang Ditugaskan</label>
                        <?php if ($warehouses === []): ?>
                            <p style="margin:0;color:var(--color-ink-muted);font-size:14px;">Belum ada gudang aktif.</p>
                        <?php else: ?>
                            <?php foreach ($warehouses as $w): ?>
                                <label style="display:flex;align-items:center;gap:8px;margin-bottom:6px;font-size:14px;cursor:pointer;">
                                    <input type="checkbox" class="js-edit-user-wh" name="warehouses[]" value="<?= (int) $w['id'] ?>">
                                    <span><?= esc($w['name']) ?> <span class="mono" style="color:var(--color-ink-muted);">(<?= esc($w['code']) ?>)</span></span>
                                </label>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Hak Akses (Permission)</label>
                        <?php foreach ($permissionLabels as $key => $label): ?>
                            <label style="display:flex;align-items:center;gap:8px;margin-bottom:6px;font-size:14px;cursor:pointer;">
                                <input type="checkbox" class="js-edit-user-perm" name="permissions[]" value="<?= esc($key) ?>">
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

<script>
document.querySelectorAll('.js-edit-user').forEach(function (btn) {
    btn.addEventListener('click', function () {
        document.getElementById('formEditUser').action = '/users/' + btn.getAttribute('data-id');
        document.getElementById('edit_user_name').value = btn.getAttribute('data-name') || '';
        document.getElementById('edit_user_email').value = btn.getAttribute('data-email') || '';

        var whList   = JSON.parse(btn.getAttribute('data-warehouses') || '[]').map(String);
        var permList = JSON.parse(btn.getAttribute('data-perms') || '[]');

        document.querySelectorAll('.js-edit-user-wh').forEach(function (cb) {
            cb.checked = whList.indexOf(cb.value) !== -1;
        });
        document.querySelectorAll('.js-edit-user-perm').forEach(function (cb) {
            cb.checked = permList.indexOf(cb.value) !== -1;
        });

        window.stoqModal.open('modalEditUser');
    });
});
</script>

<div class="stoq-fab-wrap">
    <button type="button" class="stoq-fab-main" data-modal-open="modalCreateUser" aria-label="Tambah Admin Gudang" title="Tambah Admin Gudang">
        <svg class="stoq-fab-plus" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
        </svg>
    </button>
</div>
<?= $this->endSection() ?>
