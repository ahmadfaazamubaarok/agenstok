<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<div class="page-header">
    <h1 class="page-title">Activity Log</h1>
</div>

<?php $activeFilterCount = count(array_filter($filters, static fn ($v): bool => $v !== '' && $v !== null)); ?>
<div class="stoq-filter-trigger-bar">
    <button type="button" class="btn btn-outline" data-modal-open="modalFilterLogs">
        <svg width="16" height="16" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 3c2.755 0 5.455.232 8.083.678.533.09.917.556.917 1.096v1.044a2.25 2.25 0 01-.659 1.591l-5.432 5.432a2.25 2.25 0 00-.659 1.591v2.927a2.25 2.25 0 01-1.244 2.013L9.75 21v-6.568a2.25 2.25 0 00-.659-1.591L3.659 7.409A2.25 2.25 0 013 5.818V4.774c0-.54.384-1.006.917-1.096A48.32 48.32 0 0112 3z" />
        </svg>
        <?= esc(lang('App.filter')) ?>
        <?php if ($activeFilterCount > 0): ?>
            <span class="stoq-filter-badge"><?= $activeFilterCount ?></span>
        <?php endif; ?>
    </button>
    <?php if ($activeFilterCount > 0): ?>
        <a href="/admin/activity-logs" class="btn btn-outline"><?= esc(lang('App.reset')) ?></a>
    <?php endif; ?>
</div>

<div class="stoq-modal-backdrop" id="modalFilterLogs" role="dialog" aria-modal="true" aria-labelledby="modalFilterLogsTitle">
    <div class="stoq-modal">
        <div class="stoq-modal-handle" aria-hidden="true"></div>
        <div class="stoq-modal-header">
            <h2 class="stoq-modal-title" id="modalFilterLogsTitle">Filter Log Aktivitas</h2>
            <button type="button" class="stoq-modal-close" data-modal-close aria-label="Tutup">&times;</button>
        </div>
        <form method="get" action="/admin/activity-logs">
            <div class="stoq-modal-body">
                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label" for="filter_log_from">Dari Tanggal</label>
                        <input type="date" id="filter_log_from" name="date_from" value="<?= esc($filters['date_from']) ?>" class="form-input">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="filter_log_to">Sampai Tanggal</label>
                        <input type="date" id="filter_log_to" name="date_to" value="<?= esc($filters['date_to']) ?>" class="form-input">
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label" for="filter_log_tenant">Tenant</label>
                    <select id="filter_log_tenant" name="tenant_id" class="form-input">
                        <option value="">Semua Tenant</option>
                        <option value="platform" <?= $filters['tenant_id'] === 'platform' ? 'selected' : '' ?>>Platform (Super Admin)</option>
                        <?php foreach ($tenants as $t): ?>
                            <option value="<?= (int) $t['id'] ?>" <?= (string) $filters['tenant_id'] === (string) $t['id'] ? 'selected' : '' ?>>
                                <?= esc($t['name']) ?> (<?= esc($t['subdomain']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label" for="filter_log_user">User</label>
                    <select id="filter_log_user" name="user_id" class="form-input">
                        <option value="">Semua User</option>
                        <?php foreach ($users as $u): ?>
                            <option value="<?= (int) $u['id'] ?>" <?= (string) $filters['user_id'] === (string) $u['id'] ? 'selected' : '' ?>>
                                <?= esc($u['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label" for="filter_log_action">Aksi</label>
                    <input type="search" id="filter_log_action" name="action" value="<?= esc($filters['action']) ?>" class="form-input" placeholder="Filter aksi (mis. stock.posted)">
                </div>
            </div>
            <div class="stoq-modal-footer">
                <a href="/admin/activity-logs" class="btn btn-outline"><?= esc(lang('App.reset')) ?></a>
                <button type="submit" class="btn btn-primary"><?= esc(lang('App.filter')) ?></button>
            </div>
        </form>
    </div>
</div>

<div class="table-wrap">
    <?php if ($logs === []): ?>
        <div class="empty-state">Belum ada catatan aktivitas yang sesuai filter.</div>
    <?php else: ?>
        <table class="data-table">
            <thead>
                <tr>
                    <th>Waktu (WIB)</th>
                    <th>Tenant</th>
                    <th>User</th>
                    <th>Aksi</th>
                    <th>Entitas</th>
                    <th>IP</th>
                    <th>Detail</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($logs as $log): ?>
                    <tr>
                        <td><?= esc(format_wib($log['created_at'])) ?></td>
                        <td>
                            <?php if (! empty($log['tenant_name'])): ?>
                                <?= esc($log['tenant_name']) ?>
                                <div class="mono" style="font-size:12px;color:var(--color-ink-muted);"><?= esc($log['tenant_subdomain']) ?></div>
                            <?php else: ?>
                                <span class="badge">Platform</span>
                            <?php endif; ?>
                        </td>
                        <td><?= esc($log['user_name'] ?? 'Sistem') ?></td>
                        <td class="mono"><?= esc($log['action']) ?></td>
                        <td class="mono"><?= esc($log['entity_type'] . ($log['entity_id'] ? ' #' . $log['entity_id'] : '')) ?></td>
                        <td class="mono"><?= esc($log['ip_address'] ?? '—') ?></td>
                        <td class="mono" style="font-size:12px;max-width:260px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">
                            <?= esc($log['metadata'] ?? '—') ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>

<?= view('partials/_pagination', [
    'baseUrl'     => '/admin/activity-logs',
    'queryParams' => $filters,
    'total'       => $total,
    'page'        => $page,
    'perPage'     => $perPage,
]) ?>
<?= $this->endSection() ?>
