<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<?php
$activeTab = $activeTab ?? 'inbox';
$val       = static fn (string $key) => old($key, $settings[$key]);
$isOn      = static fn (string $key): bool => old('_submitted') !== null ? (bool) old($key) : (bool) $settings[$key];
$mode      = (string) $val('restock_mode');
$limit     = (int) $val('auto_restock_limit');
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Agen AI</h1>
        <div style="color:var(--color-ink-muted);font-size:14px;margin-top:4px;">
            Pusat kendali tim agen gudang: pantau aktivitas staf, berkomunikasi lewat chat, dan putuskan usulan di satu halaman.
        </div>
    </div>
    <form method="post" action="/agent/run" id="stoqOfficeRunForm">
        <?= csrf_field() ?>
        <input type="hidden" name="return_to" value="/agent/inbox">
        <button type="submit" class="btn btn-primary" id="stoqOfficeRunBtn">Jalankan rapat agen</button>
    </form>
</div>

<div class="stoq-agent-3d-workspace" id="stoqAgentWorkspace">
    <div class="stoq-agent-stage-full">
        <?= view('agent/_office_stage', ['warehouses' => $warehouses, 'pending' => $pending, 'lastRun' => $lastRun, 'openPo' => $openPo ?? 0]) ?>
    </div>
    <?= view('agent/_chat_panel', ['hasGeminiKey' => $hasGeminiKey, 'aiAvailable' => $aiAvailable ?? $hasGeminiKey]) ?>
</div>

<?php
// Setiap modul kantor 3D diberi versi (waktu ubah file) agar browser tidak memakai salinan lama dari cache.
$officeImports = [
    'three'        => '/assets/vendor/three/three.module.min.js',
    'three/addons/' => '/assets/vendor/three/addons/',
];
foreach (glob(FCPATH . 'assets/js/office/*.js') ?: [] as $file) {
    $url                 = '/assets/js/office/' . basename($file);
    $officeImports[$url] = $url . '?v=' . filemtime($file);
}
?>
<script type="importmap"><?= json_encode(['imports' => $officeImports], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) ?></script>
<script type="module" src="/assets/js/agent-office-3d.js?v=<?= @filemtime(FCPATH . 'assets/js/agent-office-3d.js') ?: '1' ?>"></script>

<?= view('agent/_tabs', ['active' => $activeTab]) ?>

<!-- PANEL 1: PERSETUJUAN (INBOX) -->
<section class="stoq-agent-tab-panel" data-agent-panel="inbox" <?= $activeTab !== 'inbox' ? 'hidden' : '' ?>>
    <?php if ($lastRun !== null): ?>
        <div class="stoq-agent-run card" id="stoqLastRunBanner">
            <div class="stoq-agent-run-label">Rapat agen terakhir · <?= esc(format_wib($lastRun['finished_at'] ?? $lastRun['started_at'])) ?> · <?= esc($lastRun['triggered_by'] === 'cron' ? 'terjadwal' : 'dijalankan manual') ?></div>
            <div><?= esc((string) $lastRun['summary']) ?></div>
        </div>
    <?php else: ?>
        <div class="stoq-agent-run card" id="stoqLastRunBanner" hidden>
            <div class="stoq-agent-run-label"></div>
            <div></div>
        </div>
    <?php endif; ?>

    <h2 class="stoq-agent-section">Menunggu keputusan (<?= esc((string) count($pending)) ?>)</h2>
    <?php if ($pending === []): ?>
        <div class="stoq-agent-empty">Tidak ada usulan yang menunggu. Agen akan menaruh usulan baru di sini setelah rapat berikutnya.</div>
    <?php else: ?>
        <div class="stoq-agent-list">
            <?php foreach ($pending as $p): ?>
                <?= view('agent/_proposal_card', ['p' => $p, 'returnTo' => '/agent/inbox']) ?>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if ($decided !== []): ?>
        <h2 class="stoq-agent-section">Riwayat keputusan</h2>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Usulan</th>
                        <th>Keputusan</th>
                        <th>Hasil</th>
                        <th>Waktu</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($decided as $d): ?>
                        <tr>
                            <td><?= esc($d['title']) ?></td>
                            <td>
                                <span class="badge <?= $d['status'] === 'approved' ? 'badge-active' : ($d['status'] === 'rejected' ? 'badge-suspended' : 'badge-inactive') ?>"><?= esc($d['status_label']) ?></span>
                                <?php if (! empty($d['decider_name'])): ?>
                                    <div style="font-size:12px;color:var(--color-ink-muted);">oleh <?= esc($d['decider_name']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?= esc((string) ($d['decision_note'] ?? '')) ?>
                                <?php if (! empty($d['result_ref'])): ?>
                                    <div class="mono" style="font-size:12px;"><?= esc($d['result_ref']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td><?= esc(format_wib($d['decided_at'] ?? $d['updated_at'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<!-- PANEL 2: AKTIVITAS & DAMPAK -->
<section class="stoq-agent-tab-panel" data-agent-panel="activity" <?= $activeTab !== 'activity' ? 'hidden' : '' ?>>
    <h2 class="stoq-agent-section" style="margin-top:0;">Dampak agen 30 hari terakhir</h2>
    <?= view('agent/_impact', ['impact' => $impact]) ?>
    <p class="stoq-agent-assumption"><?= esc((string) $impact['assumption']) ?></p>

    <div class="stoq-agent-filter" role="group" aria-label="Saring aktivitas">
        <?php foreach (\App\Libraries\AgentActivityService::FILTERS as $key => $label): ?>
            <a href="/agent/activity?filter=<?= esc($key) ?>" class="stoq-agent-chip<?= $filter === $key ? ' is-active' : '' ?>" <?= $filter === $key ? 'aria-current="true"' : '' ?>><?= esc($label) ?></a>
        <?php endforeach; ?>
    </div>

    <?php if ($events === []): ?>
        <div class="stoq-agent-empty">Belum ada aktivitas. Jalankan rapat agen atau gunakan chat di atas untuk mulai mengisi catatan ini.</div>
    <?php else: ?>
        <ol class="stoq-agent-timeline">
            <?php foreach ($events as $e): ?>
                <?php
                $isAuto = $e['event_type'] === 'proposal.auto_approved';
                $who    = $e['actor'] === 'agent' ? 'Agen' : (string) ($e['user_name'] ?? 'Pengguna');
                ?>
                <li class="stoq-agent-event is-<?= esc($e['actor']) ?><?= $isAuto ? ' is-auto' : '' ?>">
                    <span class="stoq-agent-event-dot" aria-hidden="true"></span>
                    <div class="stoq-agent-event-body">
                        <div class="stoq-agent-event-meta">
                            <span class="stoq-agent-event-type"><?= esc($e['type_label']) ?></span>
                            <span><?= esc($who) ?> · <?= esc(format_wib($e['created_at'])) ?></span>
                        </div>
                        <div class="stoq-agent-event-title">
                            <?php if (! empty($e['link'])): ?>
                                <a href="<?= esc($e['link']) ?>"><?= esc($e['title']) ?></a>
                            <?php else: ?>
                                <?= esc($e['title']) ?>
                            <?php endif; ?>
                        </div>
                        <?php if (! empty($e['detail'])): ?>
                            <div class="stoq-agent-event-detail"><?= esc($e['detail']) ?></div>
                        <?php endif; ?>
                    </div>
                </li>
            <?php endforeach; ?>
        </ol>

        <?php $pages = (int) ceil($total / $perPage); ?>
        <?php if ($pages > 1): ?>
            <nav class="stoq-po-tabs" aria-label="Halaman aktivitas" style="margin-top:var(--space-lg);">
                <?php if ($page > 1): ?>
                    <a class="btn btn-outline" href="/agent/activity?filter=<?= esc($filter) ?>&page=<?= $page - 1 ?>">Sebelumnya</a>
                <?php endif; ?>
                <span style="align-self:center;font-size:14px;color:var(--color-ink-muted);">Halaman <?= $page ?> dari <?= $pages ?></span>
                <?php if ($page < $pages): ?>
                    <a class="btn btn-outline" href="/agent/activity?filter=<?= esc($filter) ?>&page=<?= $page + 1 ?>">Berikutnya</a>
                <?php endif; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</section>

<!-- PANEL 3: OTONOMI -->
<section class="stoq-agent-tab-panel" data-agent-panel="settings" <?= $activeTab !== 'settings' ? 'hidden' : '' ?>>
    <?php if (session()->get('impersonator_id') === null): ?>
        <?php
        $geminiSource = $geminiKeySource ?? ($hasGeminiKey ? 'own' : 'none');
        $geminiStatusLabel = match ($geminiSource) {
            'own'      => lang('Gemini.active'),
            'platform' => lang('Gemini.activePlatform'),
            default    => lang('Gemini.inactive'),
        };
        $hasPlat = ! empty($hasPlatformKey);
        ?>
        <section class="card" id="gemini">
            <h2 class="stoq-agent-settings-title"><?= lang('Gemini.title') ?> · <?= $geminiStatusLabel ?></h2>
            <p class="stoq-agent-settings-desc">
                <?= lang('Gemini.description') ?>
            </p>
            <div class="stoq-agent-options" style="margin-bottom:var(--space-md);">
                <form method="post" action="/agent/settings/gemini" class="stoq-agent-option" style="justify-content:space-between;align-items:center;gap:12px;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="use_platform">
                    <span>
                        <span class="stoq-agent-option-label"><?= lang('Gemini.modePlatform') ?></span>
                        <span class="stoq-agent-option-desc"><?= lang($hasPlat ? 'Gemini.modePlatformDesc' : 'Gemini.modePlatformUnavailable') ?></span>
                    </span>
                    <?php if ($geminiSource === 'platform'): ?>
                        <span class="badge badge-active">Aktif</span>
                    <?php elseif ($hasPlat): ?>
                        <button type="submit" class="btn btn-outline btn-sm"><?= lang('Gemini.usePlatform') ?></button>
                    <?php else: ?>
                        <span class="badge badge-inactive">Belum tersedia</span>
                    <?php endif; ?>
                </form>
                <form method="post" action="/agent/settings/gemini" class="stoq-agent-option" style="justify-content:space-between;align-items:center;gap:12px;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="use_own">
                    <span>
                        <span class="stoq-agent-option-label"><?= lang('Gemini.modeOwn') ?></span>
                        <span class="stoq-agent-option-desc"><?= lang('Gemini.modeOwnDesc') ?></span>
                    </span>
                    <?php if ($geminiSource === 'own'): ?>
                        <span class="badge badge-active">Aktif</span>
                    <?php elseif ($hasGeminiKey): ?>
                        <button type="submit" class="btn btn-outline btn-sm">Gunakan kunci tersimpan</button>
                    <?php else: ?>
                        <span class="badge badge-inactive">Belum diisi</span>
                    <?php endif; ?>
                </form>
            </div>
            <div class="gemini-links">
                <a class="btn btn-outline" href="https://aistudio.google.com/apikey" target="_blank" rel="noopener noreferrer"><?= lang('Gemini.create') ?></a>
                <a class="btn btn-outline" href="/docs" target="_blank" rel="noopener"><?= lang('Gemini.docs') ?></a>
            </div>
            <form method="post" action="/agent/settings/gemini" class="form-group stoq-agent-settings">
                <?= csrf_field() ?>
                <label for="gemini_key" class="form-label"><?= lang('Gemini.title') ?></label>
                <input type="password" class="form-input" id="gemini_key" name="gemini_key" autocomplete="new-password" maxlength="256" required>
                <button type="submit" class="btn btn-primary"><?= lang($hasGeminiKey ? 'Gemini.replace' : 'Gemini.save') ?></button>
            </form>
            <?php if ($hasGeminiKey): ?>
                <form method="post" action="/agent/settings/gemini">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="remove">
                    <button type="submit" class="btn btn-outline"><?= lang('Gemini.remove') ?></button>
                </form>
            <?php endif; ?>
        </section>
    <?php endif; ?>
    <?= view('agent/_whatsapp_connect') ?>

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
</section>
<?= $this->endSection() ?>
