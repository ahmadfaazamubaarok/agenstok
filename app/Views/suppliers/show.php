<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<?php $isArchived = $supplier['archived_at'] !== null; ?>
<div class="page-header">
    <div>
        <h1 class="page-title"><?= esc($supplier['name']) ?></h1>
        <div style="color:var(--color-ink-muted);font-size:14px;margin-top:4px;">
            <?= esc((string) ($supplier['contact_name'] ?? '')) ?><?= ! empty($supplier['contact_name']) ? ' · ' : '' ?><?= esc(\App\Libraries\SupplierService::formatPhone($supplier['phone'])) ?>
        </div>
    </div>
    <div style="display:flex;gap:var(--space-sm);flex-wrap:wrap;">
        <?= ask_agent_button('Ringkas hubungan dengan supplier ' . $supplier['name'] . ': pesanan terbuka, balasan WhatsApp terakhir, dan apa yang perlu ditindaklanjuti.') ?>
        <a href="/suppliers/<?= esc($supplier['uuid']) ?>/edit" class="btn btn-outline"><?= esc(lang('App.edit')) ?></a>
        <form method="post" action="/suppliers/<?= esc($supplier['uuid']) ?>/<?= $isArchived ? 'restore' : 'archive' ?>" <?= $isArchived ? '' : 'data-confirm="Arsipkan supplier ini? Riwayat pesan tetap tersimpan."' ?>>
            <?= csrf_field() ?>
            <button type="submit" class="btn <?= $isArchived ? 'btn-primary' : 'btn-danger' ?>"><?= $isArchived ? 'Aktifkan Kembali' : 'Arsipkan' ?></button>
        </form>
        <a href="/suppliers" class="btn btn-outline"><?= esc(lang('App.back')) ?></a>
    </div>
</div>

<div class="detail-grid">
    <div class="card">
        <h2 style="margin:0 0 var(--space-md);font-size:18px;">Informasi Supplier</h2>
        <div class="dl-row"><span class="dl-label">Status</span><span class="dl-value"><?= $isArchived ? '<span class="badge badge-inactive">○ Diarsipkan</span>' : '<span class="badge badge-active">● Aktif</span>' ?></span></div>
        <div class="dl-row"><span class="dl-label">WhatsApp</span><span class="dl-value mono"><?= esc(\App\Libraries\SupplierService::formatPhone($supplier['phone'])) ?></span></div>
        <div class="dl-row"><span class="dl-label">Email</span><span class="dl-value"><?= esc((string) ($supplier['email'] ?? '—')) ?></span></div>
        <div class="dl-row"><span class="dl-label">Lama pengiriman</span><span class="dl-value">± <?= (int) $supplier['lead_time_days'] ?> hari</span></div>
        <div class="dl-row"><span class="dl-label">Alamat</span><span class="dl-value"><?= esc((string) ($supplier['address'] ?? '—')) ?></span></div>
        <?php if (! empty($supplier['notes'])): ?>
            <div class="dl-row"><span class="dl-label">Catatan</span><span class="dl-value" style="white-space:pre-line;"><?= esc($supplier['notes']) ?></span></div>
        <?php endif; ?>

        <h3 style="margin:var(--space-lg) 0 var(--space-sm);font-size:15px;">Produk yang dipasok (<?= count($products) ?>)</h3>
        <?php if ($products === []): ?>
            <p style="margin:0;color:var(--color-ink-muted);font-size:14px;">Belum ada. Atur di <a href="/suppliers/<?= esc($supplier['uuid']) ?>/edit">Ubah Supplier</a>.</p>
        <?php else: ?>
            <ul class="stoq-sup-list">
                <?php foreach ($products as $p): ?>
                    <li><a href="/products/<?= esc($p['uuid']) ?>"><?= esc($p['name']) ?></a> <span class="mono">(<?= esc($p['sku']) ?>)</span></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>

        <h3 style="margin:var(--space-lg) 0 var(--space-sm);font-size:15px;">Pesanan terakhir</h3>
        <?php if ($orders === []): ?>
            <p style="margin:0;color:var(--color-ink-muted);font-size:14px;">Belum ada pesanan ke supplier ini.</p>
        <?php else: ?>
            <ul class="stoq-sup-list">
                <?php foreach ($orders as $o): ?>
                    <li><a class="mono" href="/purchase-orders/<?= esc($o['uuid']) ?>"><?= esc($o['po_no']) ?></a> · <?= esc($o['warehouse_name']) ?> · <?= esc(\App\Libraries\PurchaseOrderService::STATUS_LABELS[$o['status']] ?? $o['status']) ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>

    <div class="card">
        <h2 style="margin:0 0 var(--space-md);font-size:18px;">WhatsApp dengan supplier</h2>
        <?= view('suppliers/_wa_thread', [
            'thread'    => $thread,
            'waStatus'  => $waStatus,
            'action'    => '/suppliers/' . $supplier['uuid'] . '/whatsapp',
            'draft'     => '',
            'supplier'  => $supplier,
            'emptyNote' => 'Belum ada percakapan. Pesan pesanan bisa dikirim dari halaman pesanan, atau tulis pesan di bawah.',
        ]) ?>
    </div>
</div>
<?= $this->endSection() ?>
