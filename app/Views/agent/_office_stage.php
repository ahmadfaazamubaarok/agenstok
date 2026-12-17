<?php
/**
 * Panggung Kantor Virtual 3D Agen AI (Three.js full-page).
 *
 * @var list<array<string, mixed>> $warehouses
 * @var list<array<string, mixed>> $pending
 * @var array<string, mixed>|null  $lastRun
 */
$whList = array_slice($warehouses ?? [], 0, 4);
if ($whList === []) {
    $whList = [['id' => 0, 'code' => 'GDG-01', 'name' => 'Gudang Utama']];
}
$pendingCounts = ['restock' => 0, 'anomaly' => 0, 'dead_stock' => 0];
foreach ($pending ?? [] as $p) {
    $k = (string) ($p['kind'] ?? '');
    if (isset($pendingCounts[$k])) {
        $pendingCounts[$k]++;
    }
}
?>
<section class="card stoq-office-card stoq-office-card--full" id="stoqAgentOffice"
    data-warehouses="<?= esc(json_encode(array_values($whList), JSON_UNESCAPED_UNICODE)) ?>"
    data-pending-restock="<?= (int) $pendingCounts['restock'] ?>"
    data-pending-anomaly="<?= (int) $pendingCounts['anomaly'] ?>"
    data-pending-dead="<?= (int) $pendingCounts['dead_stock'] ?>"
    data-po-open="<?= (int) ($openPo ?? 0) ?>">
    <div class="stoq-office-topbar">
        <div class="stoq-office-status-wrap">
            <span class="stoq-office-pulse" id="stoqOfficePulse" aria-hidden="true"></span>
            <div>
                <div class="stoq-office-status-title" id="stoqOfficeStatusTitle">Kantor Agen 3D Siaga</div>
                <div class="stoq-office-status-sub" id="stoqOfficeStatusSub">
                    <?php if ($lastRun !== null): ?>
                        Rapat terakhir: <?= esc(format_wib($lastRun['finished_at'] ?? $lastRun['started_at'])) ?> · Seret untuk putar kamera, scroll untuk zoom
                    <?php else: ?>
                        Seret untuk putar kamera, scroll untuk zoom · Semua staf siap bertugas
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <div class="stoq-office-controls">
            <button type="button" class="btn btn-outline btn-sm stoq-office-tour-btn" id="stoqOfficeTourBtn" title="Kenali setiap bagian kantor agen">Tur</button>
            <button type="button" class="btn btn-outline btn-sm" id="stoqOfficeFullscreenBtn" aria-pressed="false" title="Tampilkan kantor 3D dan chat dalam layar penuh">Layar Penuh</button>
            <button type="button" class="btn btn-outline btn-sm" id="stoqOfficeCameraBtn" title="Kembalikan sudut kamera awal">Reset Kamera</button>
            <button type="button" class="btn btn-outline btn-sm" id="stoqOfficeQualityBtn" title="Ganti kualitas grafis">Grafis: Otomatis</button>
            <button type="button" class="btn btn-outline btn-sm" id="stoqOfficePatrolBtn" title="Simulasikan patroli staf ke gudang">Patroli</button>
            <button type="button" class="btn btn-primary btn-sm" id="stoqOfficeMeetingBtn">Rapat Agen</button>
            <button type="button" class="btn btn-sm stoq-office-chat-btn" id="stoqOfficeChatBtn" aria-controls="stoqAiWorkspaceChat" aria-expanded="false" title="Buka chat tim agen">
                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.9" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M8.625 9.75a.375.375 0 11-.75 0 .375.375 0 01.75 0zm4.125 0a.375.375 0 11-.75 0 .375.375 0 01.75 0zm4.125 0a.375.375 0 11-.75 0 .375.375 0 01.75 0zM2.25 12.76c0 1.6 1.123 2.994 2.707 3.227 1.087.16 2.185.283 3.293.369V21l4.184-4.183a1.14 1.14 0 01.778-.332 48.294 48.294 0 005.83-.498c1.585-.233 2.708-1.626 2.708-3.228V6.741c0-1.602-1.123-2.995-2.707-3.228A48.394 48.394 0 0012 3c-2.392 0-4.744.175-7.043.513C3.373 3.746 2.25 5.14 2.25 6.741v6.018z"/></svg>
                <span>Chat</span>
                <span class="stoq-office-chat-badge" id="stoqOfficeChatBadge" hidden></span>
            </button>
        </div>
    </div>

    <div class="stoq-office-3d-wrap" id="stoqOffice3dWrap">
        <canvas id="stoqOfficeCanvas" class="stoq-office-canvas" aria-label="Visualisasi 3D kantor agen AI dan gudang"></canvas>
        <div class="stoq-office-labels" id="stoqOfficeLabels" aria-hidden="true"></div>
        <div class="stoq-office-loading" id="stoqOfficeLoading" role="status">
            <span class="stoq-office-loading-spinner" aria-hidden="true"></span>
            <span>Menyiapkan markas agen…</span>
        </div>
        <div class="stoq-office-staffcard" id="stoqOfficeStaffCard" role="dialog" aria-modal="false" aria-labelledby="stoqOfficeStaffName" hidden>
            <button type="button" class="stoq-office-staffcard-close" id="stoqOfficeStaffClose" aria-label="Tutup info staf">&times;</button>
            <div class="stoq-office-staffcard-head">
                <span class="stoq-office-staffcard-dot" id="stoqOfficeStaffDot" aria-hidden="true"></span>
                <div>
                    <div class="stoq-office-staffcard-name" id="stoqOfficeStaffName"></div>
                    <div class="stoq-office-staffcard-task" id="stoqOfficeStaffTask"></div>
                </div>
            </div>
            <p class="stoq-office-staffcard-desc" id="stoqOfficeStaffDesc"></p>
            <div class="stoq-office-staffcard-sub">Aktivitas agen terbaru</div>
            <ul class="stoq-office-staffcard-list" id="stoqOfficeStaffList"></ul>
        </div>
        <div class="stoq-office-tour" id="stoqOfficeTour" role="dialog" aria-modal="false" aria-labelledby="stoqOfficeTourTitle" hidden>
            <div class="stoq-office-tour-step" id="stoqOfficeTourStep"></div>
            <div class="stoq-office-tour-title" id="stoqOfficeTourTitle"></div>
            <p class="stoq-office-tour-text" id="stoqOfficeTourText"></p>
            <div class="stoq-office-tour-dots" id="stoqOfficeTourDots" aria-hidden="true"></div>
            <div class="stoq-office-tour-btns">
                <button type="button" class="btn btn-outline btn-sm" id="stoqOfficeTourClose">Tutup</button>
                <span style="flex:1"></span>
                <button type="button" class="btn btn-outline btn-sm" id="stoqOfficeTourPrev">Kembali</button>
                <button type="button" class="btn btn-primary btn-sm" id="stoqOfficeTourNext">Lanjut</button>
            </div>
        </div>
        <div class="stoq-office-fallback" id="stoqOfficeWebglFallback" hidden>
            Browser/perangkat ini belum mendukung WebGL untuk tampilan 3D. Anda tetap dapat menjalankan Rapat Agen dan Chat Tim Agen.
        </div>
    </div>

    <div class="stoq-office-roster">
        <div class="stoq-office-role"><span class="stoq-office-dot" style="background:#6a5fc1;"></span><strong>Manajer</strong> · Chat &amp; Rapat</div>
        <div class="stoq-office-role"><span class="stoq-office-dot" style="background:#65a30d;"></span><strong>Staf Stok</strong> · Restock (<?= (int) $pendingCounts['restock'] ?>)</div>
        <div class="stoq-office-role"><span class="stoq-office-dot" style="background:#db2777;"></span><strong>Staf Audit</strong> · Anomali/Diam (<?= (int) ($pendingCounts['anomaly'] + $pendingCounts['dead_stock']) ?>)</div>
        <div class="stoq-office-role"><span class="stoq-office-dot" style="background:#0284c7;"></span><strong>Logistik</strong> · Box &amp; PO</div>
    </div>
</section>
