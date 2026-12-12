<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<div class="stoq-dash-hero">
    <div class="stoq-dash-hero-body">
        <span class="stoq-brand-chip"><?= esc(\App\Libraries\TenantContext::name()) ?></span>
        <h1 class="stoq-dash-hero-title">Halo, <?= esc((string) session()->get('auth_user_name')) ?></h1>
        <p class="stoq-dash-hero-sub">
            <?= esc((string) $dash['warehouse_count']) ?> gudang aktif ·
            <?= esc((string) $dash['active_product_count']) ?> produk ·
            <?= esc((string) ($dash['low_stock_count'] + $dash['out_of_stock_count'])) ?> stok perlu perhatian
        </p>
        <div class="stoq-dash-hero-actions">
            <?php if ($canViewTransactions): ?>
                <a href="/transactions" class="btn stoq-btn-lime">+ Transaksi</a>
            <?php endif; ?>
            <?php if ($canViewStock): ?>
                <a href="/inventory" class="btn btn-outline" style="background:rgba(255,255,255,0.1);color:#fff;border-color:rgba(255,255,255,0.22);">Lihat Inventori</a>
            <?php endif; ?>
        </div>
    </div>
    <div class="stoq-dash-hero-art" aria-hidden="true">
        <svg width="168" height="118" viewBox="0 0 168 118" fill="none">
            <circle cx="122" cy="58" r="46" fill="#6A5FC1" fill-opacity="0.35"/>
            <circle cx="38" cy="24" r="7" fill="#FA7FAA"/>
            <circle cx="152" cy="24" r="5" fill="#C2EF4E"/>
            <rect x="28" y="34" width="96" height="68" rx="14" fill="#FFFFFF" stroke="#150F23" stroke-width="2"/>
            <rect x="42" y="72" width="14" height="18" rx="4" fill="#6A5FC1"/>
            <rect x="62" y="58" width="14" height="32" rx="4" fill="#FA7FAA"/>
            <rect x="82" y="46" width="14" height="44" rx="4" fill="#C2EF4E"/>
            <rect x="102" y="64" width="14" height="26" rx="4" fill="#38BDF8"/>
            <rect x="96" y="16" width="52" height="36" rx="10" fill="#C2EF4E" stroke="#150F23" stroke-width="2"/>
            <path d="M108 35L117 42L136 25" stroke="#150F23" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/>
        </svg>
    </div>
</div>

<?php if ($isOwner): ?>
    <?= view('agent/_inbox_widget', [
        'agentPending'      => $agentPending,
        'agentPendingCount' => $agentPendingCount,
        'agentLastRun'      => $agentLastRun,
        'agentImpact'       => $agentImpact,
    ]) ?>
<?php endif; ?>

<?php if (! empty($quest)): ?>
    <?php
    $questStorageKey = 'stoq_quest_dismissed_' . \App\Libraries\TenantContext::subdomain();
    $foundNext       = false;
    ?>
    <section class="quest-card" id="onboarding-quest-card" aria-label="Panduan Memulai Agenstok">
        <div class="quest-header">
            <div>
                <div style="display:flex;align-items:center;gap:var(--space-sm);margin-bottom:4px;">
                    <span class="stoq-brand-chip">Panduan Mulai</span>
                    <span style="font-size:13px;font-weight:600;color:var(--color-ink-muted);">
                        <?= esc((string) $quest['completed_count']) ?> / <?= esc((string) $quest['total_count']) ?> langkah selesai (<?= esc((string) $quest['percent']) ?>%)
                    </span>
                </div>
                <h2 style="margin:0;font-size:20px;font-weight:600;color:var(--color-ink-deep);">
                    <?= $quest['all_done'] ? 'Setup dasar gudang Anda sudah lengkap' : 'Lengkapi data awal agar gudang siap digunakan' ?>
                </h2>
            </div>

            <?php if ($quest['all_done']): ?>
                <button type="button" id="dismiss-quest-btn" class="btn btn-outline" style="min-height:36px;padding:6px 12px;">
                    Sembunyikan
                </button>
            <?php endif; ?>
        </div>

        <div class="quest-progress-track" role="progressbar" aria-valuenow="<?= esc((string) $quest['percent']) ?>" aria-valuemin="0" aria-valuemax="100">
            <div class="quest-progress-fill" style="width: <?= esc((string) $quest['percent']) ?>%;"></div>
        </div>

        <div class="quest-list">
            <?php foreach ($quest['steps'] as $idx => $step): ?>
                <?php
                $isDone = (bool) $step['done'];
                $isNext = ! $isDone && ! $foundNext;
                if ($isNext) {
                    $foundNext = true;
                }
                ?>
                <div class="quest-item <?= $isDone ? 'is-done' : ($isNext ? 'is-next' : '') ?>">
                    <div class="quest-item-body">
                        <span class="quest-step-num"><?= $isDone ? '✓' : (string) ($idx + 1) ?></span>
                        <div>
                            <div class="quest-item-title"><?= esc($step['title']) ?></div>
                            <div class="quest-item-desc"><?= esc($step['description']) ?></div>
                        </div>
                    </div>
                    <div>
                        <?php if ($isDone): ?>
                            <span class="badge badge-active">✓ Selesai</span>
                        <?php else: ?>
                            <a href="<?= esc($step['url']) ?>" class="btn <?= $isNext ? 'btn-primary' : 'btn-outline' ?>" style="min-height:38px;padding:6px 14px;white-space:nowrap;">
                                <?= esc($step['cta']) ?>
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <?php if ($quest['all_done']): ?>
        <script>
        (function () {
            const key = <?= json_encode($questStorageKey) ?>;
            const card = document.getElementById('onboarding-quest-card');
            const btn = document.getElementById('dismiss-quest-btn');
            if (localStorage.getItem(key) === '1' && card) {
                card.style.display = 'none';
            }
            if (btn && card) {
                btn.addEventListener('click', function () {
                    localStorage.setItem(key, '1');
                    card.style.display = 'none';
                });
            }
        })();
        </script>
    <?php endif; ?>
<?php endif; ?>

<?php
$isOwnerDash = session()->get('auth_role') === \App\Enums\UserRole::OWNER;
$whUrl       = $isOwnerDash ? '/warehouses' : ($canViewStock ? '/inventory' : '');
$prodUrl     = $isOwnerDash ? '/products' : ($canViewStock ? '/inventory' : '');
$stockUrl    = $canViewStock ? '/inventory' : '';
$lowUrl      = $canViewReports ? '/reports/low-stock' : ($canViewStock ? '/inventory' : '');
?>
<div class="kpi-grid" style="padding-top:12px;">
    <<?= $whUrl !== '' ? 'a href="' . esc($whUrl) . '"' : 'div' ?> class="stoq-inv-folder stoq-dash-folder stoq-inv-folder--slate">
        <div class="stoq-kpi-top">
            <span class="stoq-inv-folder-code">Gudang Aktif</span>
            <svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 21h19.5m-18-18v18m10.5-18v18m6-13.5V21" />
            </svg>
        </div>
        <div class="kpi-value"><?= esc((string) $dash['warehouse_count']) ?></div>
    </<?= $whUrl !== '' ? 'a' : 'div' ?>>

    <<?= $prodUrl !== '' ? 'a href="' . esc($prodUrl) . '"' : 'div' ?> class="stoq-inv-folder stoq-dash-folder stoq-inv-folder--violet">
        <div class="stoq-kpi-top">
            <span class="stoq-inv-folder-code">Produk Aktif</span>
            <svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M20.25 7.5l-.625 10.632a2.25 2.25 0 01-2.247 2.118H6.622a2.25 2.25 0 01-2.247-2.118L3.75 7.5" />
            </svg>
        </div>
        <div class="kpi-value"><?= esc((string) $dash['active_product_count']) ?></div>
    </<?= $prodUrl !== '' ? 'a' : 'div' ?>>

    <<?= $stockUrl !== '' ? 'a href="' . esc($stockUrl) . '"' : 'div' ?> class="stoq-inv-folder stoq-dash-folder">
        <div class="stoq-kpi-top">
            <span class="stoq-inv-folder-code">Total Stok</span>
            <svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 013 19.875v-6.75zM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V4.125z" />
            </svg>
        </div>
        <div class="kpi-value"><?= esc(format_id_number($dash['total_quantity'], 0)) ?></div>
    </<?= $stockUrl !== '' ? 'a' : 'div' ?>>

    <<?= $lowUrl !== '' ? 'a href="' . esc($lowUrl) . '"' : 'div' ?> class="stoq-inv-folder stoq-dash-folder stoq-inv-folder--amber">
        <div class="stoq-kpi-top">
            <span class="stoq-inv-folder-code">Perlu Perhatian</span>
            <svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" />
            </svg>
        </div>
        <div>
            <div class="kpi-value"><?= esc((string) ($dash['low_stock_count'] + $dash['out_of_stock_count'])) ?></div>
            <div class="kpi-meta">
                Menipis: <?= esc((string) $dash['low_stock_count']) ?> ·
                Habis: <?= esc((string) $dash['out_of_stock_count']) ?>
            </div>
        </div>
    </<?= $lowUrl !== '' ? 'a' : 'div' ?>>
</div>

<div class="detail-grid">
    <div class="card">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:var(--space-md);">
            <h2 style="margin:0;font-size:18px;">Produk Menipis / Habis</h2>
            <?php if ($canViewReports): ?>
                <a href="/reports/low-stock" style="font-size:14px;">Lihat Semua</a>
            <?php endif; ?>
        </div>
        <?php if ($dash['low_stock_items'] === []): ?>
            <div style="display:flex;align-items:center;gap:14px;padding:12px 0;">
                <svg width="56" height="56" viewBox="0 0 56 56" fill="none" aria-hidden="true">
                    <circle cx="28" cy="28" r="24" fill="#16A34A" fill-opacity="0.14"/>
                    <circle cx="28" cy="28" r="16" fill="#C2EF4E" stroke="#150F23" stroke-width="1.8"/>
                    <path d="M21 28.5L26 33.5L36 23.5" stroke="#150F23" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
                <div>
                    <div style="font-weight:600;color:var(--color-ink-deep);">Semua stok aman</div>
                    <div style="font-size:13px;color:var(--color-ink-muted);">Tidak ada produk yang menipis atau habis.</div>
                </div>
            </div>
        <?php else: ?>
            <div class="stoq-mini-list">
                <?php foreach ($dash['low_stock_items'] as $item): ?>
                    <?php $dec = (int) $item['allow_decimal'] === 1 ? 3 : 0; ?>
                    <div class="stoq-mini-row">
                        <div class="stoq-mini-row-left">
                            <span class="stoq-icon-chip <?= $item['stock_status'] === 'out' ? 'stoq-icon-chip--danger' : 'stoq-icon-chip--warning' ?>" style="width:34px;height:34px;border-radius:10px;" aria-hidden="true">
                                <?= $item['stock_status'] === 'out' ? '!' : '▲' ?>
                            </span>
                            <div style="min-width:0;">
                                <div style="font-weight:600;font-size:14px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><?= esc($item['product_name']) ?></div>
                                <div style="font-size:12px;color:var(--color-ink-muted);"><?= esc($item['warehouse_name']) ?></div>
                            </div>
                        </div>
                        <div style="text-align:right;flex-shrink:0;">
                            <div style="font-weight:700;font-size:14px;"><?= esc(format_id_number($item['quantity'], $dec)) ?> <?= esc($item['unit_name']) ?></div>
                            <span class="badge <?= $item['stock_status'] === 'out' ? 'badge-suspended' : 'badge-inactive' ?>">
                                <?= $item['stock_status'] === 'out' ? '× Habis' : '▲ Menipis' ?>
                            </span>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <div class="card">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:var(--space-md);">
            <h2 style="margin:0;font-size:18px;">Ringkasan per Gudang</h2>
            <?php if ($canViewStock): ?>
                <a href="/inventory" style="font-size:14px;">Matriks Stok</a>
            <?php endif; ?>
        </div>
        <?php if ($dash['warehouse_summaries'] === []): ?>
            <?= view('partials/_empty_state', [
                'variant' => 'warehouse',
                'title'   => 'Belum ada gudang aktif',
            ]) ?>
        <?php else: ?>
            <div class="stoq-mini-list">
                <?php foreach ($dash['warehouse_summaries'] as $ws): ?>
                    <div class="stoq-mini-row">
                        <div class="stoq-mini-row-left">
                            <span class="stoq-icon-chip stoq-icon-chip--lime" style="width:34px;height:34px;border-radius:10px;" aria-hidden="true">
                                <svg width="16" height="16" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 21h19.5m-18-18v18m10.5-18v18m6-13.5V21" />
                                </svg>
                            </span>
                            <div style="min-width:0;">
                                <?php if ($canViewStock): ?>
                                    <a href="/inventory/warehouse/<?= esc($ws['uuid']) ?>" style="font-weight:600;font-size:14px;text-decoration:none;"><?= esc($ws['name']) ?></a>
                                <?php else: ?>
                                    <strong style="font-size:14px;"><?= esc($ws['name']) ?></strong>
                                <?php endif; ?>
                                <div style="font-size:12px;color:var(--color-ink-muted);"><?= esc((string) $ws['item_count']) ?> item · <?= esc(format_id_number($ws['total_quantity'], 0)) ?> qty</div>
                            </div>
                        </div>
                        <?php if ((int) $ws['alert_count'] > 0): ?>
                            <span class="badge badge-suspended"><?= esc((string) $ws['alert_count']) ?> alert</span>
                        <?php else: ?>
                            <span class="badge badge-active">● Aman</span>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<div class="card">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:var(--space-md);">
        <h2 style="margin:0;font-size:18px;">10 Transaksi Terbaru</h2>
        <?php if ($canViewTransactions): ?>
            <a href="/transactions" style="font-size:14px;">Semua Transaksi</a>
        <?php endif; ?>
    </div>
    <?php if ($dash['recent_transactions'] === []): ?>
        <?= view('partials/_empty_state', [
            'variant'     => 'transaction',
            'title'       => 'Belum ada transaksi tercatat',
            'description' => 'Catat transaksi pertama untuk melihat pergerakan stok terbaru di sini.',
        ]) ?>
    <?php else: ?>
        <div class="stoq-feed-list">
            <?php foreach ($dash['recent_transactions'] as $tx): ?>
                <?php
                $typeMeta = match ($tx['type']) {
                    'in'         => ['label' => 'Masuk',   'chip' => 'stoq-icon-chip--success', 'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m0 0l6.75-6.75M12 19.5l-6.75-6.75" />'],
                    'out'        => ['label' => 'Keluar',  'chip' => 'stoq-icon-chip--danger',  'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 19.5v-15m0 0l-6.75 6.75M12 4.5l6.75 6.75" />'],
                    'adjustment' => ['label' => 'Opname',  'chip' => 'stoq-icon-chip--warning', 'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M10.5 6h9.75M3.75 18h9.75" />'],
                    'reversal'   => ['label' => 'Reversal','chip' => 'stoq-icon-chip--violet',  'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M9 15L3 9m0 0l6-6M3 9h12a6 6 0 010 12h-3" />'],
                    default      => ['label' => strtoupper((string) $tx['type']), 'chip' => 'stoq-icon-chip--slate', 'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M3.75 12h16.5" />'],
                };
                ?>
                <div class="stoq-mini-row">
                    <div class="stoq-mini-row-left">
                        <span class="stoq-icon-chip <?= $typeMeta['chip'] ?>" style="width:36px;height:36px;border-radius:10px;" aria-hidden="true">
                            <svg width="17" height="17" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                <?= $typeMeta['icon'] ?>
                            </svg>
                        </span>
                        <div style="min-width:0;">
                            <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                                <?php if ($canViewTransactions): ?>
                                    <a href="/transactions/<?= esc($tx['uuid']) ?>" class="mono" style="font-weight:700;font-size:14px;" data-detail-drawer data-drawer-title="Detail Transaksi"><?= esc($tx['transaction_no']) ?></a>
                                <?php else: ?>
                                    <span class="mono" style="font-weight:700;font-size:14px;"><?= esc($tx['transaction_no']) ?></span>
                                <?php endif; ?>
                                <span class="stoq-pill"><?= esc($typeMeta['label']) ?></span>
                            </div>
                            <div style="font-size:12px;color:var(--color-ink-muted);"><?= esc($tx['warehouse_name']) ?> · <?= esc($tx['transaction_date']) ?> · <?= esc($tx['creator_name']) ?></div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
<?= $this->endSection() ?>
