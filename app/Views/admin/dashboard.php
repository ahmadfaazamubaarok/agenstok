<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<div class="stoq-dash-hero">
    <div class="stoq-dash-hero-body">
        <span class="stoq-brand-chip">Platform Control</span>
        <h1 class="stoq-dash-hero-title">Dashboard Platform</h1>
        <p class="stoq-dash-hero-sub">
            <?= esc((string) $stats['active_tenants']) ?> owner aktif ·
            <?= esc((string) $stats['total_warehouses']) ?> gudang ·
            <?= esc((string) $stats['total_products']) ?> produk terdaftar
        </p>
        <div class="stoq-dash-hero-actions">
            <a href="/admin/tenants?open=create" class="btn stoq-btn-lime">+ Buat Owner</a>
            <a href="/admin/tenants" class="btn btn-outline" style="background:rgba(255,255,255,0.1);color:#fff;border-color:rgba(255,255,255,0.22);">Kelola Owner</a>
            <a href="/admin/articles" class="btn btn-outline" style="background:rgba(255,255,255,0.1);color:#fff;border-color:rgba(255,255,255,0.22);">Artikel &amp; Docs</a>
        </div>
    </div>
    <div class="stoq-dash-hero-art" aria-hidden="true">
        <svg width="160" height="112" viewBox="0 0 160 112" fill="none">
            <circle cx="114" cy="56" r="44" fill="#6A5FC1" fill-opacity="0.38"/>
            <circle cx="30" cy="24" r="6" fill="#FA7FAA"/>
            <circle cx="144" cy="20" r="5" fill="#C2EF4E"/>
            <rect x="26" y="30" width="90" height="64" rx="14" fill="#FFFFFF" stroke="#150F23" stroke-width="2"/>
            <rect x="38" y="44" width="30" height="18" rx="6" fill="#6A5FC1"/>
            <rect x="74" y="44" width="30" height="18" rx="6" fill="#FA7FAA"/>
            <rect x="38" y="68" width="66" height="14" rx="6" fill="#C2EF4E"/>
            <circle cx="122" cy="76" r="18" fill="#C2EF4E" stroke="#150F23" stroke-width="2"/>
            <path d="M115 76L120 81L130 71" stroke="#150F23" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>
        </svg>
    </div>
</div>

<div class="kpi-grid" style="padding-top:12px;">
    <a href="/admin/tenants" class="stoq-inv-folder stoq-dash-folder">
        <div class="stoq-kpi-top">
            <span class="stoq-inv-folder-code">Total Owner</span>
            <svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 21h16.5M4.5 3h15M5.25 3v18m13.5-18v18M9 6.75h1.5m-1.5 3h1.5m-1.5 3h1.5m3-6H15m-1.5 3H15m-1.5 3H15M9 21v-3.375c0-.621.504-1.125 1.125-1.125h3.75c.621 0 1.125.504 1.125 1.125V21" />
            </svg>
        </div>
        <div>
            <div class="kpi-value"><?= esc((string) $stats['total_tenants']) ?></div>
            <div class="kpi-meta">
                Aktif: <?= esc((string) $stats['active_tenants']) ?> ·
                Ditangguhkan: <?= esc((string) $stats['suspended_tenants']) ?>
            </div>
        </div>
    </a>

    <a href="/admin/tenants" class="stoq-inv-folder stoq-dash-folder stoq-inv-folder--sky">
        <div class="stoq-kpi-top">
            <span class="stoq-inv-folder-code">Total User</span>
            <svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 002.625.372 9.337 9.337 0 004.121-.952 4.125 4.125 0 00-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 018.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0111.964-3.07M12 6.375a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0z" />
            </svg>
        </div>
        <div>
            <div class="kpi-value"><?= esc((string) $stats['total_users']) ?></div>
            <div class="kpi-meta">Owner &amp; Admin Gudang</div>
        </div>
    </a>

    <a href="/admin/tenants" class="stoq-inv-folder stoq-dash-folder stoq-inv-folder--slate">
        <div class="stoq-kpi-top">
            <span class="stoq-inv-folder-code">Total Gudang</span>
            <svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 21h19.5m-18-18v18m10.5-18v18m6-13.5V21" />
            </svg>
        </div>
        <div>
            <div class="kpi-value"><?= esc((string) $stats['total_warehouses']) ?></div>
            <div class="kpi-meta">Agregat seluruh owner</div>
        </div>
    </a>

    <a href="/admin/tenants" class="stoq-inv-folder stoq-dash-folder stoq-inv-folder--violet">
        <div class="stoq-kpi-top">
            <span class="stoq-inv-folder-code">Total Produk</span>
            <svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M20.25 7.5l-.625 10.632a2.25 2.25 0 01-2.247 2.118H6.622a2.25 2.25 0 01-2.247-2.118L3.75 7.5" />
            </svg>
        </div>
        <div>
            <div class="kpi-value"><?= esc((string) $stats['total_products']) ?></div>
            <div class="kpi-meta">Agregat katalog aktif</div>
        </div>
    </a>
</div>

<div class="card">
    <p style="margin:0 0 var(--space-md);font-weight:600;">Ringkasan Akses Platform</p>
    <p style="margin:0 0 var(--space-lg);color:var(--color-ink-muted);font-size:14px;">
        Super Admin mengelola owner, paket, batas penggunaan, dan status akun tanpa mengakses data inventori owner.
    </p>
    <a href="/admin/tenants" class="btn btn-outline">Kelola Daftar Owner</a>
</div>
<?= $this->endSection() ?>
