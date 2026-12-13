<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<?php
$val   = static fn (string $key) => old($key, $settings[$key]);
$isOn  = static fn (string $key): bool => old('_submitted') !== null ? (bool) old($key) : (bool) $settings[$key];
$mode  = (string) $val('restock_mode');
$limit = (int) $val('auto_restock_limit');
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Otonomi Agen</h1>
        <div style="color:var(--color-ink-muted);font-size:14px;margin-top:4px;">
            Tentukan kapan agen boleh bertindak sendiri, kapan harus bertanya, dan apa yang tidak boleh ia lakukan.
        </div>
    </div>
</div>

<?= view('agent/_tabs', ['active' => 'settings']) ?>

<form method="post" action="/agent/settings" class="stoq-agent-settings">
    <?= csrf_field() ?>
    <input type="hidden" name="_submitted" value="1">

    <section class="card">
        <h2 class="stoq-agent-settings-title">Restock</h2>
        <p class="stoq-agent-settings-desc">
            Setiap rapat, agen menghitung produk yang perlu dibeli. Apa yang boleh ia lakukan dengan usulan itu?
            Apa pun pilihannya, agen <strong>tidak pernah menambah stok sendiri</strong>: stok baru bertambah saat barang diterima di gudang.
        </p>
        <fieldset class="stoq-agent-options">
            <legend class="sr-only">Mode restock</legend>
            <?php foreach (\App\Libraries\AgentSettingsService::RESTOCK_MODES as $key => $label): ?>
                <label class="stoq-agent-option">
                    <input type="radio" name="restock_mode" value="<?= esc($key) ?>" <?= $mode === $key ? 'checked' : '' ?>>
                    <span>
                        <span class="stoq-agent-option-label"><?= esc($label) ?></span>
                        <span class="stoq-agent-option-desc">
                            <?= match ($key) {
                                'ask'   => 'Semua usulan masuk Inbox Agen dan menunggu keputusan Anda.',
                                'auto'  => 'Usulan yang total biayanya di bawah batas langsung dijadikan pesanan dan dicatat di Aktivitas. Di atas batas tetap masuk Inbox.',
                                default => 'Agen berhenti mengusulkan restock. Usulan yang masih menunggu akan ditutup pada rapat berikutnya.',
                            } ?>
                        </span>
                    </span>
                </label>
            <?php endforeach; ?>
        </fieldset>
        <div class="form-group" style="margin-top:var(--space-md);max-width:320px;">
            <label class="form-label" for="auto_restock_limit">Batas biaya pesanan otomatis (Rp)</label>
            <input type="number" id="auto_restock_limit" name="auto_restock_limit" class="form-input" min="1000" max="<?= \App\Libraries\AgentSettingsService::AUTO_LIMIT_MAX ?>" step="1000" value="<?= esc((string) $limit) ?>">
            <div class="stoq-agent-option-desc">Berlaku per gudang per rapat. Hanya dipakai pada mode "Buat pesanan otomatis".</div>
        </div>
    </section>

    <section class="card">
        <h2 class="stoq-agent-settings-title">Pemantauan</h2>
        <p class="stoq-agent-settings-desc">Temuan ini hanya berupa pemberitahuan. Agen tidak pernah mengubah data karenanya.</p>
        <label class="stoq-agent-switch">
            <input type="checkbox" name="detect_anomaly" value="1" <?= $isOn('detect_anomaly') ? 'checked' : '' ?>>
            <span>Laporkan transaksi keluar yang janggal (jauh di atas kebiasaan atau di luar jam kerja)</span>
        </label>
        <label class="stoq-agent-switch">
            <input type="checkbox" name="detect_dead_stock" value="1" <?= $isOn('detect_dead_stock') ? 'checked' : '' ?>>
            <span>Laporkan stok yang tidak bergerak 30 hari</span>
        </label>
    </section>

    <section class="card">
        <h2 class="stoq-agent-settings-title">Aksi lewat Asisten AI</h2>
        <p class="stoq-agent-settings-desc">
            Aksi yang dicentang boleh disiapkan agen sebagai draft (tetap menunggu tombol konfirmasi Anda).
            Aksi yang tidak dicentang tidak diberikan ke agen sama sekali dan hanya bisa dilakukan lewat menu aplikasi.
        </p>
        <?php foreach (\App\Libraries\AgentSettingsService::CHAT_PERMISSIONS as $key => $label): ?>
            <label class="stoq-agent-switch">
                <input type="checkbox" name="<?= esc($key) ?>" value="1" <?= $isOn($key) ? 'checked' : '' ?>>
                <span><?= esc($label) ?></span>
            </label>
        <?php endforeach; ?>
    </section>

    <div class="stoq-agent-actions">
        <button type="submit" class="btn btn-primary">Simpan pengaturan</button>
        <?php if (! empty($settings['updated_at'])): ?>
            <span class="stoq-agent-hint">Terakhir diubah <?= esc(format_wib($settings['updated_at'])) ?></span>
        <?php endif; ?>
    </div>
</form>
<?= $this->endSection() ?>
