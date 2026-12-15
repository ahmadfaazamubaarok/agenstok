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
    data-pending-dead="<?= (int) $pendingCounts['dead_stock'] ?>">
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
            <button type="button" class="btn btn-outline btn-sm" id="stoqOfficePatrolBtn" title="Simulasikan patroli staf ke gudang">Patroli</button>
            <button type="button" class="btn btn-primary btn-sm" id="stoqOfficeMeetingBtn">Rapat Agen</button>
        </div>
    </div>

    <div class="stoq-office-3d-wrap" id="stoqOffice3dWrap">
        <canvas id="stoqOfficeCanvas" class="stoq-office-canvas" aria-label="Visualisasi 3D kantor agen AI dan gudang"></canvas>
        <div class="stoq-office-labels" id="stoqOfficeLabels" aria-hidden="true"></div>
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
