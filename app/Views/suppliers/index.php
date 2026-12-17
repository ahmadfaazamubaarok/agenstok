<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<div class="page-header">
    <div>
        <h1 class="page-title">Supplier</h1>
        <div style="color:var(--color-ink-muted);font-size:14px;margin-top:4px;">Kontak pemasok, produk yang dipasok, dan percakapan WhatsApp agen.</div>
    </div>
    <div style="display:flex;gap:var(--space-sm);flex-wrap:wrap;">
        <?= ask_agent_button('Dari data supplier dan pesanan pembelian, supplier mana yang paling sering dipakai dan pesanan mana yang belum dikonfirmasi supplier?', 'Tanya Agen') ?>
        <button type="button" class="btn btn-primary" data-modal-open="modalCreateSupplier">+ Tambah Supplier</button>
    </div>
</div>

<form method="get" action="/suppliers" class="stoq-sup-filter" data-live-filter>
    <input type="search" name="q" class="form-input" placeholder="Cari nama, kontak, atau nomor" value="<?= esc($search) ?>" aria-label="Cari supplier">
    <select name="archive" class="form-input" aria-label="Filter status">
        <option value="active" <?= $archive === 'active' ? 'selected' : '' ?>>Aktif</option>
        <option value="archived" <?= $archive === 'archived' ? 'selected' : '' ?>>Diarsipkan</option>
        <option value="all" <?= $archive === 'all' ? 'selected' : '' ?>>Semua</option>
    </select>
</form>

<div data-live-results="suppliers">
<?php if ($suppliers === []): ?>
    <?= view('partials/_empty_state', [
        'variant'     => 'default',
        'title'       => $search !== '' ? 'Supplier tidak ditemukan' : 'Belum ada supplier',
        'description' => 'Simpan nomor WhatsApp supplier agar agen bisa mengirim pesanan dan membaca balasannya.',
        'ctaLabel'    => '+ Tambah Supplier',
        'ctaModal'    => 'modalCreateSupplier',
    ]) ?>
<?php else: ?>
    <div class="stoq-card-grid">
        <?php foreach ($suppliers as $s): ?>
            <a class="stoq-entity-card stoq-sup-card <?= $s['archived_at'] !== null ? 'is-archived' : '' ?>" href="/suppliers/<?= esc($s['uuid']) ?>">
                <div class="stoq-card-top">
                    <div style="min-width:0;">
                        <h2 class="stoq-card-title"><?= esc($s['name']) ?></h2>
                        <div style="font-size:13px;color:var(--color-ink-muted);"><?= esc((string) ($s['contact_name'] ?? '—')) ?></div>
                    </div>
                    <?php if ((int) $s['unread_count'] > 0): ?>
                        <span class="badge stoq-sup-unread" title="Balasan belum dibaca"><?= (int) $s['unread_count'] ?> balasan baru</span>
                    <?php elseif ($s['archived_at'] !== null): ?>
                        <span class="badge badge-inactive">Diarsipkan</span>
                    <?php endif; ?>
                </div>
                <div class="stoq-sup-phone">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2a10 10 0 00-8.6 15.1L2 22l5-1.3A10 10 0 1012 2zm0 18.2a8.2 8.2 0 01-4.2-1.2l-.3-.2-3 .8.8-2.9-.2-.3A8.2 8.2 0 1112 20.2zm4.5-6.1c-.2-.1-1.5-.7-1.7-.8-.2-.1-.4-.1-.6.1l-.8 1c-.1.2-.3.2-.5.1a6.7 6.7 0 01-3.3-2.9c-.2-.4.2-.4.7-1.3.1-.2 0-.3 0-.5l-.8-1.8c-.2-.5-.4-.4-.6-.4h-.5a1 1 0 00-.7.3 3 3 0 00-.9 2.2 5.2 5.2 0 001.1 2.8 11.9 11.9 0 004.6 4c1.7.7 2.4.8 3.2.7a2.8 2.8 0 001.8-1.3 2.3 2.3 0 00.2-1.3c-.1-.1-.3-.2-.5-.3z"/></svg>
                    <?= esc(\App\Libraries\SupplierService::formatPhone($s['phone'])) ?>
                </div>
                <div class="stoq-sup-stats">
                    <span><?= (int) $s['product_count'] ?> produk</span>
                    <span><?= (int) $s['open_po_count'] ?> PO terbuka</span>
                    <span>Kirim ±<?= (int) $s['lead_time_days'] ?> hari</span>
                </div>
            </a>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
</div>

<div class="stoq-modal-backdrop" id="modalCreateSupplier" role="dialog" aria-modal="true" aria-labelledby="modalCreateSupplierTitle">
    <div class="stoq-modal">
        <div class="stoq-modal-handle" aria-hidden="true"></div>
        <div class="stoq-modal-header">
            <h2 class="stoq-modal-title" id="modalCreateSupplierTitle">Tambah Supplier</h2>
            <button type="button" class="stoq-modal-close" data-modal-close aria-label="Tutup">&times;</button>
        </div>
        <div class="stoq-modal-body">
            <form method="post" action="/suppliers">
                <?= csrf_field() ?>
                <?= view('suppliers/_form', ['supplier' => null, 'products' => $products, 'errors' => $errors, 'prefix' => 'new']) ?>
                <div class="stoq-modal-footer">
                    <button type="button" class="btn btn-outline" data-modal-close><?= esc(lang('App.cancel')) ?></button>
                    <button type="submit" class="btn btn-primary"><?= esc(lang('App.save')) ?></button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php if ($errors !== []): ?>
<script>document.addEventListener('DOMContentLoaded', function () { if (window.stoqModal) window.stoqModal.open('modalCreateSupplier'); });</script>
<?php endif; ?>
<?= $this->endSection() ?>
