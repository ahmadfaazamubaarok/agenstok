<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<?php
$txPermSvc        = new \App\Libraries\PermissionService();
$txUid            = (int) session()->get('auth_user_id');
$canStockInHdr    = $txPermSvc->hasPermission($txUid, \App\Enums\PermissionKey::STOCK_IN);
$canStockOutHdr   = $txPermSvc->hasPermission($txUid, \App\Enums\PermissionKey::STOCK_OUT);
$canStockAdjHdr   = $txPermSvc->hasPermission($txUid, \App\Enums\PermissionKey::STOCK_ADJUST);
?>
<div class="page-header">
    <h1 class="page-title"><?= esc(lang('Transactions.title')) ?></h1>
    <?php if ($canStockInHdr || $canStockOutHdr || $canStockAdjHdr): ?>
        <div class="stoq-desktop-actions">
            <?php if ($canStockInHdr): ?>
                <button type="button" class="btn btn-primary" data-tx-modal="in">+ Stok Masuk</button>
            <?php endif; ?>
            <?php if ($canStockOutHdr): ?>
                <button type="button" class="btn btn-outline" data-tx-modal="out">+ Stok Keluar</button>
            <?php endif; ?>
            <?php if ($canStockAdjHdr): ?>
                <button type="button" class="btn btn-outline" data-tx-modal="adjustment">Stok Opname</button>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>

<?php $activeFilterCount = count(array_filter($filters, static fn ($v): bool => $v !== '' && $v !== null)); ?>
<div class="stoq-filter-trigger-bar">
    <button type="button" class="btn btn-outline" data-modal-open="modalFilterTransactions">
        <svg width="16" height="16" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 3c2.755 0 5.455.232 8.083.678.533.09.917.556.917 1.096v1.044a2.25 2.25 0 01-.659 1.591l-5.432 5.432a2.25 2.25 0 00-.659 1.591v2.927a2.25 2.25 0 01-1.244 2.013L9.75 21v-6.568a2.25 2.25 0 00-.659-1.591L3.659 7.409A2.25 2.25 0 013 5.818V4.774c0-.54.384-1.006.917-1.096A48.32 48.32 0 0112 3z" />
        </svg>
        <?= esc(lang('App.filter')) ?>
        <?php if ($activeFilterCount > 0): ?>
            <span class="stoq-filter-badge"><?= $activeFilterCount ?></span>
        <?php endif; ?>
    </button>
    <?php if ($activeFilterCount > 0): ?>
        <a href="/transactions" class="btn btn-outline"><?= esc(lang('App.reset')) ?></a>
    <?php endif; ?>
</div>

<div class="stoq-modal-backdrop" id="modalFilterTransactions" role="dialog" aria-modal="true" aria-labelledby="modalFilterTransactionsTitle">
    <div class="stoq-modal">
        <div class="stoq-modal-handle" aria-hidden="true"></div>
        <div class="stoq-modal-header">
            <h2 class="stoq-modal-title" id="modalFilterTransactionsTitle">Filter Transaksi</h2>
            <button type="button" class="stoq-modal-close" data-modal-close aria-label="Tutup">&times;</button>
        </div>
        <form method="get" action="/transactions">
            <div class="stoq-modal-body">
                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label" for="filter_tx_from">Dari Tanggal</label>
                        <input type="date" id="filter_tx_from" name="date_from" value="<?= esc($filters['date_from']) ?>" class="form-input">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="filter_tx_to">Sampai Tanggal</label>
                        <input type="date" id="filter_tx_to" name="date_to" value="<?= esc($filters['date_to']) ?>" class="form-input">
                    </div>
                </div>
                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label" for="filter_tx_type">Tipe Transaksi</label>
                        <select id="filter_tx_type" name="type" class="form-input">
                            <option value="">Semua Tipe</option>
                            <option value="in" <?= $filters['type'] === 'in' ? 'selected' : '' ?>>Stok Masuk</option>
                            <option value="out" <?= $filters['type'] === 'out' ? 'selected' : '' ?>>Stok Keluar</option>
                            <option value="adjustment" <?= $filters['type'] === 'adjustment' ? 'selected' : '' ?>>Penyesuaian</option>
                            <option value="reversal" <?= $filters['type'] === 'reversal' ? 'selected' : '' ?>>Reversal</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="filter_tx_wh">Gudang</label>
                        <select id="filter_tx_wh" name="warehouse_id" class="form-input">
                            <option value="">Semua Gudang</option>
                            <?php foreach ($warehouses as $w): ?>
                                <option value="<?= (int) $w['id'] ?>" <?= (string) $filters['warehouse_id'] === (string) $w['id'] ? 'selected' : '' ?>>
                                    <?= esc($w['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label" for="filter_tx_prod">Produk</label>
                    <select id="filter_tx_prod" name="product_id" class="form-input">
                        <option value="">Semua Produk</option>
                        <?php foreach ($products as $p): ?>
                            <option value="<?= (int) $p['id'] ?>" <?= (string) $filters['product_id'] === (string) $p['id'] ? 'selected' : '' ?>>
                                <?= esc($p['sku'] . ' — ' . $p['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label" for="filter_tx_user">Pembuat</label>
                    <select id="filter_tx_user" name="created_by" class="form-input">
                        <option value="">Semua Pembuat</option>
                        <?php foreach ($users as $u): ?>
                            <option value="<?= (int) $u['id'] ?>" <?= (string) $filters['created_by'] === (string) $u['id'] ? 'selected' : '' ?>>
                                <?= esc($u['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="stoq-modal-footer">
                <a href="/transactions" class="btn btn-outline"><?= esc(lang('App.reset')) ?></a>
                <button type="submit" class="btn btn-primary"><?= esc(lang('App.filter')) ?></button>
            </div>
        </form>
    </div>
</div>

<?php if ($transactions === []): ?>
    <?= view('partials/_empty_state', [
        'variant'     => 'transaction',
        'title'       => lang('Transactions.emptyList'),
        'description' => 'Gunakan tombol + di kanan bawah untuk mencatat Stok Masuk, Stok Keluar, atau Stok Opname.',
    ]) ?>
<?php else: ?>
    <div class="stoq-feed-list">
        <?php foreach ($transactions as $tx): ?>
            <?php
            $typeMeta = match ($tx['type']) {
                'in'         => ['label' => 'Stok Masuk',  'chip' => 'stoq-icon-chip--success', 'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m0 0l6.75-6.75M12 19.5l-6.75-6.75" />'],
                'out'        => ['label' => 'Stok Keluar', 'chip' => 'stoq-icon-chip--danger',  'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 19.5v-15m0 0l-6.75 6.75M12 4.5l6.75 6.75" />'],
                'adjustment' => ['label' => 'Penyesuaian', 'chip' => 'stoq-icon-chip--warning', 'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M10.5 6h9.75M10.5 6a1.5 1.5 0 11-3 0m3 0a1.5 1.5 0 10-3 0M3.75 6H7.5m3 12h9.75m-9.75 0a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m-3.75 0H7.5m9-6h3.75m-3.75 0a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m-9.75 0h9.75" />'],
                'reversal'   => ['label' => 'Reversal',    'chip' => 'stoq-icon-chip--violet',  'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M9 15L3 9m0 0l6-6M3 9h12a6 6 0 010 12h-3" />'],
                default      => ['label' => $tx['type'],   'chip' => 'stoq-icon-chip--slate',   'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M3.75 12h16.5" />'],
            };
            ?>
            <article class="stoq-feed-card">
                <div class="stoq-feed-main">
                    <span class="stoq-icon-chip <?= $typeMeta['chip'] ?>" aria-hidden="true">
                        <svg width="20" height="20" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                            <?= $typeMeta['icon'] ?>
                        </svg>
                    </span>
                    <div class="stoq-feed-info">
                        <div class="stoq-feed-title">
                            <span class="mono"><?= esc($tx['transaction_no']) ?></span>
                            <span class="stoq-pill"><?= esc($typeMeta['label']) ?></span>
                        </div>
                        <div class="stoq-feed-meta">
                            <span>Gudang: <strong><?= esc($tx['warehouse_name']) ?></strong></span>
                            <span>Tanggal: <?= esc($tx['transaction_date']) ?></span>
                            <span>Oleh: <?= esc($tx['creator_name']) ?></span>
                        </div>
                    </div>
                </div>
                <div class="stoq-feed-actions">
                    <?php if ($tx['status'] === 'posted'): ?>
                        <span class="badge badge-active">● Posted</span>
                    <?php else: ?>
                        <span class="badge badge-suspended">↺ Reversed</span>
                    <?php endif; ?>
                    <a href="/transactions/<?= esc($tx['uuid']) ?>" class="btn btn-outline" style="min-height:34px;padding:4px 12px;" data-detail-drawer data-drawer-title="Detail Transaksi">
                        <?= esc(lang('App.detail')) ?>
                    </a>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?= view('partials/_pagination', [
    'baseUrl'     => '/transactions',
    'queryParams' => $filters,
    'total'       => $total,
    'page'        => $page,
    'perPage'     => $perPage,
]) ?>
<?php
$permSvc        = new \App\Libraries\PermissionService();
$uid            = (int) session()->get('auth_user_id');
$canStockIn     = $permSvc->hasPermission($uid, \App\Enums\PermissionKey::STOCK_IN);
$canStockOut    = $permSvc->hasPermission($uid, \App\Enums\PermissionKey::STOCK_OUT);
$canStockAdjust = $permSvc->hasPermission($uid, \App\Enums\PermissionKey::STOCK_ADJUST);
?>
<?php if ($canStockIn || $canStockOut || $canStockAdjust): ?>
    <div class="stoq-fab-backdrop" id="txFabBackdrop"></div>
    <div class="stoq-fab-wrap" id="txFabWrap">
        <div class="stoq-fab-menu" id="txFabMenu" role="menu" aria-hidden="true">
            <?php if ($canStockIn): ?>
                <button type="button" class="stoq-fab-item" data-tx-modal="in" role="menuitem">
                    <span class="stoq-fab-label">Stok Masuk</span>
                    <span class="stoq-fab-mini stoq-fab-mini--in" aria-hidden="true">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m0 0l6.75-6.75M12 19.5l-6.75-6.75" />
                        </svg>
                    </span>
                </button>
            <?php endif; ?>
            <?php if ($canStockOut): ?>
                <button type="button" class="stoq-fab-item" data-tx-modal="out" role="menuitem">
                    <span class="stoq-fab-label">Stok Keluar</span>
                    <span class="stoq-fab-mini stoq-fab-mini--out" aria-hidden="true">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 19.5v-15m0 0l-6.75 6.75M12 4.5l6.75 6.75" />
                        </svg>
                    </span>
                </button>
            <?php endif; ?>
            <?php if ($canStockAdjust): ?>
                <button type="button" class="stoq-fab-item" data-tx-modal="adjustment" role="menuitem">
                    <span class="stoq-fab-label">Stok Opname</span>
                    <span class="stoq-fab-mini stoq-fab-mini--adj" aria-hidden="true">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 6h9.75M10.5 6a1.5 1.5 0 11-3 0m3 0a1.5 1.5 0 10-3 0M3.75 6H7.5m3 12h9.75m-9.75 0a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m-3.75 0H7.5m9-6h3.75m-3.75 0a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m-9.75 0h9.75" />
                        </svg>
                    </span>
                </button>
            <?php endif; ?>
        </div>
        <button type="button" class="stoq-fab-main" id="txFabMain" aria-label="Buat transaksi stok" aria-expanded="false" aria-controls="txFabMenu">
            <svg class="stoq-fab-plus" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
            </svg>
        </button>
    </div>
<?php endif; ?>
<?php if ($formToken !== ''): ?>
<div class="stoq-modal-backdrop" id="modalStockTx" role="dialog" aria-modal="true" aria-labelledby="modalStockTxTitle">
    <div class="stoq-modal stoq-modal-xl">
        <div class="stoq-modal-handle"></div>
        <div class="stoq-modal-header">
            <h2 class="stoq-modal-title" id="modalStockTxTitle">Catat Transaksi Stok</h2>
            <button type="button" class="stoq-modal-close" data-modal-close aria-label="Tutup">&times;</button>
        </div>
        <?php if ($warehouses === []): ?>
            <div class="stoq-modal-body">
                <p style="margin:0;color:var(--color-ink-muted);">Tidak ada gudang aktif yang dapat Anda akses untuk transaksi ini.</p>
            </div>
            <div class="stoq-modal-footer">
                <button type="button" class="btn btn-outline" data-modal-close>Tutup</button>
            </div>
        <?php else: ?>
            <form method="post" action="/transactions/in/new" id="stock-tx-form">
                <?= csrf_field() ?>
                <input type="hidden" name="form_submission_token" value="<?= esc($formToken) ?>">

                <div class="stoq-modal-body">
                    <div class="stoq-grid-2-inline">
                        <div class="form-group">
                            <label class="form-label" for="tx_warehouse_id">Gudang</label>
                            <select class="form-input" id="tx_warehouse_id" name="warehouse_id" required>
                                <?php foreach ($warehouses as $w): ?>
                                    <option value="<?= (int) $w['id'] ?>" <?= (string) old('warehouse_id') === (string) $w['id'] ? 'selected' : '' ?>>
                                        <?= esc($w['name'] . ' (' . $w['code'] . ')') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group">
                            <label class="form-label" for="tx_transaction_date">Tanggal Transaksi</label>
                            <input class="form-input" type="date" id="tx_transaction_date" name="transaction_date" max="<?= esc($todayWib) ?>" value="<?= esc((string) old('transaction_date', $todayWib)) ?>" required>
                        </div>
                    </div>

                    <div class="form-grid-2">
                        <div class="form-group" id="tx-reason-group" style="display:none;">
                            <label class="form-label" for="tx_reason">Alasan Penyesuaian</label>
                            <select class="form-input" id="tx_reason" name="reason" disabled required>
                                <?php foreach ($reasons as $key => $label): ?>
                                    <option value="<?= esc($key) ?>" <?= old('reason', 'stock_opname') === $key ? 'selected' : '' ?>>
                                        <?= esc($label) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group" id="tx-ref-group">
                            <label class="form-label" for="tx_reference_no">No. Referensi (opsional)</label>
                            <input class="form-input mono" type="text" id="tx_reference_no" name="reference_no" value="<?= esc((string) old('reference_no')) ?>" placeholder="mis. SJ-2026-001">
                        </div>

                        <div class="form-group" id="tx-notes-group">
                            <label class="form-label" for="tx_notes">Catatan (opsional)</label>
                            <input class="form-input" type="text" id="tx_notes" name="notes" value="<?= esc((string) old('notes')) ?>">
                        </div>
                    </div>

                    <div style="display:flex;justify-content:space-between;align-items:center;gap:var(--space-sm);flex-wrap:wrap;margin:var(--space-md) 0 var(--space-sm);">
                        <h3 style="margin:0;font-size:16px;">Daftar Produk</h3>
                    </div>

                    <div id="tx-items-list" class="stoq-tx-items-list"></div>

                    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:var(--space-md);">
                        <button type="button" id="tx-add-row-btn" class="btn btn-outline">+ Tambah Baris</button>
                        <div style="font-size:14px;color:var(--color-ink-muted);">
                            Total baris: <strong id="tx-summary-rows">0</strong> · Total qty: <strong id="tx-summary-qty">0</strong>
                        </div>
                    </div>
                </div>

                <div class="stoq-modal-footer">
                    <button type="button" class="btn btn-outline" data-modal-close>Batal</button>
                    <button type="submit" id="tx-submit-btn" class="btn btn-primary">Simpan Transaksi</button>
                </div>
            </form>
        <?php endif; ?>
    </div>
</div>

<script>
(function () {
    const modalEl = document.getElementById('modalStockTx');
    const titleEl = document.getElementById('modalStockTxTitle');
    const form = document.getElementById('stock-tx-form');
    const warehouseSelect = document.getElementById('tx_warehouse_id');
    const reasonGroup = document.getElementById('tx-reason-group');
    const reasonSelect = document.getElementById('tx_reason');
    const refGroup = document.getElementById('tx-ref-group');
    const refInput = document.getElementById('tx_reference_no');
    const notesGroup = document.getElementById('tx-notes-group');
    const notesInput = document.getElementById('tx_notes');
    const itemsList = document.getElementById('tx-items-list');
    const addBtn = document.getElementById('tx-add-row-btn');
    const summaryRows = document.getElementById('tx-summary-rows');
    const summaryQty = document.getElementById('tx-summary-qty');
    const submitBtn = document.getElementById('tx-submit-btn');

    let products = [];
    let rowIndex = 0;
    let currentType = 'in';

    const typeMeta = {
        in: {
            title: <?= json_encode(lang('Transactions.inTitle')) ?>,
            action: '/transactions/in/new',
            qtyLabel: 'Kuantitas'
        },
        out: {
            title: <?= json_encode(lang('Transactions.outTitle')) ?>,
            action: '/transactions/out/new',
            qtyLabel: 'Kuantitas'
        },
        adjustment: {
            title: <?= json_encode(lang('Transactions.adjustmentTitle')) ?>,
            action: '/transactions/adjustment/new',
            qtyLabel: 'Hasil Hitung Fisik'
        }
    };

    function escapeHtml(str) {
        return String(str).replace(/[&<>"']/g, function (m) {
            return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m];
        });
    }

    async function loadProducts() {
        if (!warehouseSelect) return;
        const wid = warehouseSelect.value;
        const res = await fetch('/api/warehouse-products?warehouse_id=' + encodeURIComponent(wid));
        const data = await res.json();
        products = data.products || [];
        refreshAllPickers();
    }

    function findProductById(pid) {
        return products.find(function (p) { return String(p.id) === String(pid); }) || null;
    }

    function renderPickerMenu(card, query) {
        const menu = card.querySelector('.stoq-prod-picker-menu');
        const hidden = card.querySelector('.item-product');
        const q = (query || '').trim().toLowerCase();
        const filtered = products.filter(function (p) {
            if (!q) return true;
            return (p.name && p.name.toLowerCase().includes(q))
                || (p.sku && p.sku.toLowerCase().includes(q))
                || (p.barcode && p.barcode.toLowerCase().includes(q));
        });

        if (filtered.length === 0) {
            menu.innerHTML = '<div class="stoq-prod-picker-empty">Produk tidak ditemukan.</div>';
            return;
        }

        let html = '';
        for (const p of filtered) {
            const selClass = String(p.id) === String(hidden.value) ? ' is-selected' : '';
            const allowDec = String(p.allow_decimal) === '1';
            const stockText = parseFloat(p.current_stock || '0').toLocaleString('id-ID', {
                minimumFractionDigits: allowDec ? 3 : 0,
                maximumFractionDigits: allowDec ? 3 : 0
            }) + ' ' + (p.unit_name || '');
            html += '<button type="button" class="stoq-prod-picker-option' + selClass + '" data-pid="' + p.id + '">'
                + '<span><strong>' + escapeHtml(p.sku) + '</strong> — ' + escapeHtml(p.name) + (p.barcode ? ' <small style="color:#64748b;">[' + escapeHtml(p.barcode) + ']</small>' : '') + '</span>'
                + '<span style="font-size:12px;color:#64748b;white-space:nowrap;">Stok: ' + escapeHtml(stockText) + '</span>'
                + '</button>';
        }
        menu.innerHTML = html;
    }

    function selectProductForCard(card, p) {
        const hidden = card.querySelector('.item-product');
        const search = card.querySelector('.item-product-search');
        const picker = card.querySelector('.stoq-prod-picker');
        hidden.value = p ? String(p.id) : '';
        if (search) {
            search.value = p ? (p.sku + ' — ' + p.name) : '';
            search.setCustomValidity(p ? '' : 'Pilih produk dari daftar.');
        }
        if (picker) picker.classList.remove('is-open');
        updateCardStockAndPrice(card, p);
        updateSummary();
    }

    function addRow() {
        if (!itemsList) return;
        const idx = rowIndex++;
        const qtyLabel = (typeMeta[currentType] || typeMeta.in).qtyLabel;
        let col4Label = 'Catatan Baris';
        let col4Input = '<input type="text" name="items[' + idx + '][line_notes]" class="form-input" placeholder="Opsional">';
        if (currentType === 'in') {
            col4Label = 'Harga Kulak';
            col4Input = '<input type="text" class="form-input item-purchase-price" value="—" readonly tabindex="-1" style="text-align:right;background:#f8fafc;cursor:not-allowed;">';
        } else if (currentType === 'out') {
            col4Label = 'Harga Jual (Rp)';
            col4Input = '<input type="number" step="0.01" min="0" name="items[' + idx + '][unit_price]" class="form-input item-selling-price" placeholder="0" style="text-align:right;" required>';
        }

        const card = document.createElement('div');
        card.className = 'stoq-tx-item-card';
        card.innerHTML =
            '<div class="stoq-tx-item-head">' +
                '<div class="stoq-prod-picker">' +
                    '<input type="hidden" name="items[' + idx + '][product_id]" class="item-product" value="">' +
                    '<input type="search" class="form-input item-product-search" placeholder="Cari & pilih produk (nama / SKU / barcode)..." autocomplete="off" required>' +
                    '<div class="stoq-prod-picker-menu"></div>' +
                    '<div class="stoq-tx-stock-hint item-stock">Stok saat ini: —</div>' +
                '</div>' +
                '<button type="button" class="btn btn-danger remove-row-btn" style="min-height:40px;padding:4px 12px;flex-shrink:0;" aria-label="Hapus baris">×</button>' +
            '</div>' +
            '<div class="stoq-tx-item-fields">' +
                '<div>' +
                    '<label class="stoq-tx-field-label">' + escapeHtml(qtyLabel) + '</label>' +
                    '<input type="number" step="any" min="0" name="items[' + idx + '][quantity]" class="form-input item-qty" style="text-align:right;" placeholder="0" required>' +
                '</div>' +
                '<div>' +
                    '<label class="stoq-tx-field-label">' + escapeHtml(col4Label) + '</label>' +
                    col4Input +
                '</div>' +
            '</div>';
        card.querySelector('.item-product-search').setCustomValidity('Pilih produk dari daftar.');
        itemsList.appendChild(card);
        updateSummary();
    }

    function refreshAllPickers() {
        if (!itemsList) return;
        itemsList.querySelectorAll('.stoq-tx-item-card').forEach(function (card) {
            const hidden = card.querySelector('.item-product');
            const p = hidden.value ? findProductById(hidden.value) : null;
            updateCardStockAndPrice(card, p);
            if (card.querySelector('.stoq-prod-picker').classList.contains('is-open')) {
                renderPickerMenu(card, card.querySelector('.item-product-search').value);
            }
        });
    }

    function updateCardStockAndPrice(card, p) {
        const stockHint = card.querySelector('.item-stock');
        const qtyInput = card.querySelector('.item-qty');
        const priceInput = card.querySelector('.item-purchase-price');
        const sellInput = card.querySelector('.item-selling-price');
        if (!p) {
            stockHint.textContent = 'Stok saat ini: —';
            if (priceInput) priceInput.value = '—';
            if (sellInput) sellInput.value = '';
            return;
        }
        const allowDec = String(p.allow_decimal) === '1';
        const stockNum = parseFloat(p.current_stock || '0');
        const unit = p.unit_name || '';
        stockHint.textContent = 'Stok saat ini: ' + stockNum.toLocaleString('id-ID', {
            minimumFractionDigits: allowDec ? 3 : 0,
            maximumFractionDigits: allowDec ? 3 : 0
        }) + ' ' + unit;
        qtyInput.step = allowDec ? '0.001' : '1';
        if (priceInput) {
            const price = parseFloat(p.purchase_price || '0');
            priceInput.value = 'Rp ' + price.toLocaleString('id-ID', { maximumFractionDigits: 2 });
        }
        if (sellInput) {
            const sell = parseFloat(p.selling_price || '0');
            sellInput.value = isNaN(sell) ? '0' : String(sell);
        }
    }

    function updateSummary() {
        if (!itemsList) return;
        const cards = itemsList.querySelectorAll('.stoq-tx-item-card');
        let totalQty = 0;
        cards.forEach(function (card) {
            const val = parseFloat(card.querySelector('.item-qty').value || '0');
            if (!isNaN(val)) totalQty += val;
        });
        if (summaryRows) summaryRows.textContent = String(cards.length);
        if (summaryQty) summaryQty.textContent = totalQty.toLocaleString('id-ID', { maximumFractionDigits: 3 });
    }

    window.openStockTxModal = function (type) {
        const meta = typeMeta[type] || typeMeta.in;
        const nextType = typeMeta[type] ? type : 'in';
        const typeChanged = currentType !== nextType;
        currentType = nextType;
        if (titleEl) titleEl.textContent = meta.title;
        if (form) {
            form.action = meta.action;
            const isAdj = currentType === 'adjustment';
            const showRef = false;
            if (reasonGroup) reasonGroup.style.display = isAdj ? '' : 'none';
            if (reasonSelect) reasonSelect.disabled = !isAdj;
            if (refGroup) refGroup.style.display = showRef ? '' : 'none';
            if (refInput) {
                refInput.disabled = !showRef;
                if (!showRef) refInput.value = '';
            }
            if (notesGroup) notesGroup.style.display = isAdj ? 'none' : '';
            if (notesInput) {
                notesInput.disabled = isAdj;
                if (isAdj) notesInput.value = '';
            }
            if (itemsList && (typeChanged || itemsList.querySelectorAll('.stoq-tx-item-card').length === 0)) {
                itemsList.innerHTML = '';
                addRow();
            }
            loadProducts();
        }
        if (window.stoqModal && modalEl) {
            window.stoqModal.open('modalStockTx');
        }
    };

    if (itemsList) {
        itemsList.addEventListener('focusin', function (e) {
            if (e.target.classList.contains('item-product-search')) {
                const card = e.target.closest('.stoq-tx-item-card');
                itemsList.querySelectorAll('.stoq-prod-picker.is-open').forEach(function (el) {
                    if (!card.contains(el)) el.classList.remove('is-open');
                });
                card.querySelector('.stoq-prod-picker').classList.add('is-open');
                renderPickerMenu(card, e.target.value);
            }
        });

        itemsList.addEventListener('input', function (e) {
            if (e.target.classList.contains('item-product-search')) {
                const card = e.target.closest('.stoq-tx-item-card');
                card.querySelector('.item-product').value = '';
                e.target.setCustomValidity('Pilih produk dari daftar.');
                updateCardStockAndPrice(card, null);
                card.querySelector('.stoq-prod-picker').classList.add('is-open');
                renderPickerMenu(card, e.target.value);
            } else if (e.target.classList.contains('item-qty')) {
                updateSummary();
            }
        });

        itemsList.addEventListener('click', function (e) {
            const optBtn = e.target.closest('.stoq-prod-picker-option');
            if (optBtn) {
                const card = optBtn.closest('.stoq-tx-item-card');
                const p = findProductById(optBtn.getAttribute('data-pid'));
                selectProductForCard(card, p);
                return;
            }
            if (e.target.classList.contains('remove-row-btn')) {
                if (itemsList.querySelectorAll('.stoq-tx-item-card').length > 1) {
                    e.target.closest('.stoq-tx-item-card').remove();
                    updateSummary();
                }
            }
        });
    }

    document.addEventListener('click', function (e) {
        if (itemsList && !e.target.closest('.stoq-prod-picker')) {
            itemsList.querySelectorAll('.stoq-prod-picker.is-open').forEach(function (el) {
                el.classList.remove('is-open');
            });
        }
    });

    if (addBtn) addBtn.addEventListener('click', addRow);
    if (warehouseSelect) warehouseSelect.addEventListener('change', loadProducts);

    if (form) {
        form.addEventListener('submit', function () {
            sessionStorage.setItem('stoq_pending_tx_type', currentType);
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.textContent = 'Menyimpan...';
            }
        });
    }

    const pendingTxType = sessionStorage.getItem('stoq_pending_tx_type');
    if (pendingTxType) {
        sessionStorage.removeItem('stoq_pending_tx_type');
        if (document.querySelector('.field-error, .alert-error')) {
            window.openStockTxModal(pendingTxType);
            return;
        }
    }

    const params = new URLSearchParams(window.location.search);
    const openTx = params.get('open_tx');
    if (openTx && typeMeta[openTx]) {
        window.openStockTxModal(openTx);
        params.delete('open_tx');
        const cleanUrl = window.location.pathname + (params.toString() ? '?' + params.toString() : '');
        window.history.replaceState({}, '', cleanUrl);
    }

    // FAB speed-dial transaksi
    const fabWrap = document.getElementById('txFabWrap');
    const fabMain = document.getElementById('txFabMain');
    const fabMenu = document.getElementById('txFabMenu');
    const fabBackdrop = document.getElementById('txFabBackdrop');

    function setFabOpen(open) {
        if (!fabWrap || !fabMain || !fabMenu) return;
        fabWrap.classList.toggle('is-open', open);
        if (fabBackdrop) fabBackdrop.classList.toggle('is-open', open);
        fabMain.setAttribute('aria-expanded', open ? 'true' : 'false');
        fabMenu.setAttribute('aria-hidden', open ? 'false' : 'true');
    }

    if (fabMain) {
        fabMain.addEventListener('click', function () {
            setFabOpen(!fabWrap.classList.contains('is-open'));
        });
    }
    if (fabBackdrop) {
        fabBackdrop.addEventListener('click', function () {
            setFabOpen(false);
        });
    }
    if (fabMenu) {
        fabMenu.addEventListener('click', function (e) {
            if (e.target.closest('[data-tx-modal]')) {
                setFabOpen(false);
            }
        });
    }
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && fabWrap && fabWrap.classList.contains('is-open')) {
            setFabOpen(false);
        }
    });
})();
</script>
<?php endif; ?>
<?= $this->endSection() ?>
