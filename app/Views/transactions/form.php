<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<div class="page-header">
    <h1 class="page-title"><?= esc($title) ?></h1>
    <a href="/transactions" class="btn btn-outline"><?= esc(lang('App.back')) ?></a>
</div>

<?php if ($warehouses === []): ?>
    <div class="card">
        <p style="margin:0;color:var(--color-ink-muted);">Tidak ada gudang aktif yang dapat Anda akses untuk transaksi ini.</p>
    </div>
<?php else: ?>
<form method="post" action="/transactions/<?= esc($type) ?>/new" id="stock-tx-form">
    <?= csrf_field() ?>
    <input type="hidden" name="form_submission_token" value="<?= esc($formToken) ?>">

    <div class="card" style="margin-bottom:var(--space-lg);">
        <div class="stoq-grid-2-inline">
            <div class="form-group">
                <label class="form-label" for="warehouse_id">Gudang</label>
                <select class="form-input" id="warehouse_id" name="warehouse_id" required>
                    <?php foreach ($warehouses as $w): ?>
                        <option value="<?= (int) $w['id'] ?>" <?= (string) old('warehouse_id') === (string) $w['id'] ? 'selected' : '' ?>>
                            <?= esc($w['name'] . ' (' . $w['code'] . ')') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label class="form-label" for="transaction_date">Tanggal Transaksi</label>
                <input class="form-input" type="date" id="transaction_date" name="transaction_date" max="<?= esc($todayWib) ?>" value="<?= esc((string) old('transaction_date', $todayWib)) ?>" required>
            </div>
        </div>

        <div class="form-grid-2">
            <?php if ($type === \App\Enums\TransactionType::ADJUSTMENT): ?>
                <div class="form-group">
                    <label class="form-label" for="reason">Alasan Penyesuaian</label>
                    <select class="form-input" id="reason" name="reason" required>
                        <?php foreach ($reasons as $key => $label): ?>
                            <option value="<?= esc($key) ?>" <?= old('reason', 'stock_opname') === $key ? 'selected' : '' ?>>
                                <?= esc($label) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php else: ?>
                <div class="form-group">
                    <label class="form-label" for="notes">Catatan (opsional)</label>
                    <input class="form-input" type="text" id="notes" name="notes" value="<?= esc((string) old('notes')) ?>">
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="card" style="margin-bottom:var(--space-lg);">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:var(--space-sm);flex-wrap:wrap;margin-bottom:var(--space-md);">
            <h2 style="margin:0;font-size:18px;">Daftar Produk</h2>
        </div>

        <div id="items-list" class="stoq-tx-items-list"></div>

        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:var(--space-md);">
            <button type="button" id="add-row-btn" class="btn btn-outline">+ Tambah Baris</button>
            <div style="font-size:14px;color:var(--color-ink-muted);">
                Total baris: <strong id="summary-rows">0</strong> · Total qty: <strong id="summary-qty">0</strong>
            </div>
        </div>
    </div>

    <button type="submit" id="submit-tx-btn" class="btn btn-primary">
        Simpan Transaksi
    </button>
</form>

<script>
(function () {
    const warehouseSelect = document.getElementById('warehouse_id');
    const itemsList = document.getElementById('items-list');
    const addBtn = document.getElementById('add-row-btn');
    const summaryRows = document.getElementById('summary-rows');
    const summaryQty = document.getElementById('summary-qty');
    const form = document.getElementById('stock-tx-form');
    const submitBtn = document.getElementById('submit-tx-btn');

    let products = [];
    let rowIndex = 0;
    const isStockIn = <?= $type === \App\Enums\TransactionType::IN ? 'true' : 'false' ?>;
    const isStockOut = <?= $type === \App\Enums\TransactionType::OUT ? 'true' : 'false' ?>;
    const qtyLabel = <?= json_encode($type === \App\Enums\TransactionType::ADJUSTMENT ? 'Hasil Hitung Fisik' : 'Kuantitas') ?>;

    async function loadProducts() {
        const wid = warehouseSelect.value;
        const res = await fetch('/api/warehouse-products?warehouse_id=' + encodeURIComponent(wid));
        const data = await res.json();
        products = data.products || [];
        refreshAllPickers();
    }

    function escapeHtml(str) {
        return String(str).replace(/[&<>"']/g, function (m) {
            return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m];
        });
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
        const idx = rowIndex++;
        const card = document.createElement('div');
        card.className = 'stoq-tx-item-card';
        let col4Label = 'Catatan Baris';
        let col4Input = '<input type="text" name="items[' + idx + '][line_notes]" class="form-input" placeholder="Opsional">';
        if (isStockIn) {
            col4Label = 'Harga Kulak';
            col4Input = '<input type="text" class="form-input item-purchase-price" value="—" readonly tabindex="-1" style="text-align:right;background:#f8fafc;cursor:not-allowed;">';
        } else if (isStockOut) {
            col4Label = 'Harga Jual (Rp)';
            col4Input = '<input type="number" step="0.01" min="0" name="items[' + idx + '][unit_price]" class="form-input item-selling-price" placeholder="0" style="text-align:right;" required>';
        }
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
        const cards = itemsList.querySelectorAll('.stoq-tx-item-card');
        let totalQty = 0;
        cards.forEach(function (card) {
            const val = parseFloat(card.querySelector('.item-qty').value || '0');
            if (!isNaN(val)) totalQty += val;
        });
        summaryRows.textContent = String(cards.length);
        summaryQty.textContent = totalQty.toLocaleString('id-ID', { maximumFractionDigits: 3 });
    }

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

    document.addEventListener('click', function (e) {
        if (!e.target.closest('.stoq-prod-picker')) {
            itemsList.querySelectorAll('.stoq-prod-picker.is-open').forEach(function (el) {
                el.classList.remove('is-open');
            });
        }
    });

    addBtn.addEventListener('click', addRow);
    warehouseSelect.addEventListener('change', loadProducts);

    form.addEventListener('submit', function () {
        submitBtn.disabled = true;
        submitBtn.textContent = 'Menyimpan...';
    });

    addRow();
    loadProducts();
})();
</script>
<?php endif; ?>
<?= $this->endSection() ?>
