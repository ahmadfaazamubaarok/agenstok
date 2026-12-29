import * as THREE from 'three';
import { OrbitControls } from '/assets/vendor/three/OrbitControls.js';
import { RoomEnvironment } from 'three/addons/environments/RoomEnvironment.js';
import { createKit, wibHour, easeInOut, mergeStatic, throttleShadows, lowerResolution } from './office/util.js';
import { createNav } from './office/nav.js';
import { buildRoom, ROOM, MEET, BOARD_SPOT } from './office/room.js';
import { buildWarehouse } from './office/warehouse.js';
import { buildStaff } from './office/staff.js';
import { setupFullscreen, detectTier, gpuName, loadQualityPref, saveQualityPref, TIER_LABEL } from './office/ui.js';

/**
 * Markas Agen AI 3D: kantor + gudang tempat tim agen terlihat bekerja.
 * Bereaksi terhadap chat, persetujuan draft, rapat agen, dan rencana kerja bertahap.
 */
(async function () {
    const office = document.getElementById('stoqAgentOffice');
    const wrap = document.getElementById('stoqOffice3dWrap');
    const canvas = document.getElementById('stoqOfficeCanvas');
    const labelsLayer = document.getElementById('stoqOfficeLabels');
    const fallbackEl = document.getElementById('stoqOfficeWebglFallback');
    const loadingEl = document.getElementById('stoqOfficeLoading');

    const statusTitle = document.getElementById('stoqOfficeStatusTitle');
    const statusSub = document.getElementById('stoqOfficeStatusSub');
    const cameraBtn = document.getElementById('stoqOfficeCameraBtn');
    const patrolBtn = document.getElementById('stoqOfficePatrolBtn');
    const meetingBtn = document.getElementById('stoqOfficeMeetingBtn');
    const qualityBtn = document.getElementById('stoqOfficeQualityBtn');
    const runForm = document.getElementById('stoqOfficeRunForm');
    const runBtn = document.getElementById('stoqOfficeRunBtn');
    const sidePanel = document.getElementById('stoqAiWorkspaceChat');

    if (!office || !wrap || !canvas) return;

    const reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    // Diisi setelah staf dibuat: staf yang sedang santai kembali ke mejanya saat ada tugas.
    const officeHooks = { onBusy() {} };

    function setOfficeStatus(mode, title, sub) {
        if (mode) officeHooks.onBusy();
        office.classList.remove('is-meeting', 'is-busy');
        if (mode) office.classList.add(mode);
        if (statusTitle && title) statusTitle.textContent = title;
        if (statusSub && sub) statusSub.textContent = sub;
    }

    // ------------------------------------------------------------------
    // Data asli dari server
    // ------------------------------------------------------------------
    let warehouses = [];
    try {
        warehouses = JSON.parse(office.getAttribute('data-warehouses') || '[]');
    } catch {
        warehouses = [];
    }
    if (!Array.isArray(warehouses) || warehouses.length === 0) {
        warehouses = [{ id: 0, code: 'GDG-01', name: 'Gudang Utama', total: 0, out: 0, low: 0 }];
    }
    const readInt = (el, name) => parseInt(el.getAttribute(name) || '0', 10) || 0;
    const data = {
        warehouses: warehouses.slice(0, 4),
        warehouseTotal: warehouses.length,
        pending: {
            restock: readInt(office, 'data-pending-restock'),
            anomaly: readInt(office, 'data-pending-anomaly'),
            dead: readInt(office, 'data-pending-dead')
        },
        openPo: readInt(office, 'data-po-open')
    };

    // ------------------------------------------------------------------
    // Kualitas grafis
    // ------------------------------------------------------------------
    let qualityPref = loadQualityPref();
    const quality = { tier: qualityPref === 'auto' ? detectTier() : qualityPref };
    const TIERS = {
        low: { dpr: 1, shadows: false, mapSize: 1024 },
        medium: { dpr: Math.min(window.devicePixelRatio || 1, 1.5), shadows: true, mapSize: 1024 },
        high: { dpr: Math.min(window.devicePixelRatio || 1, 2), shadows: true, mapSize: 2048 }
    };

    let renderer;
    try {
        renderer = new THREE.WebGLRenderer({ canvas, antialias: quality.tier !== 'low', alpha: false, powerPreference: 'high-performance' });
    } catch {
        if (fallbackEl) fallbackEl.hidden = false;
        if (loadingEl) loadingEl.hidden = true;
        return;
    }
    const gpu = gpuName(renderer);
    if (qualityPref === 'auto') quality.tier = detectTier(gpu);
    renderer.outputColorSpace = THREE.SRGBColorSpace;
    renderer.toneMapping = THREE.ACESFilmicToneMapping;
    renderer.toneMappingExposure = 1.0;
    renderer.shadowMap.type = THREE.PCFShadowMap;

    const scene = new THREE.Scene();
    const pmrem = new THREE.PMREMGenerator(renderer);
    scene.environment = pmrem.fromScene(new RoomEnvironment(), 0.04).texture;
    scene.environmentIntensity = 0.45;

    const camera = new THREE.PerspectiveCamera(38, 1.6, 0.1, 200);
    const BASE_CAM_OFFSET = new THREE.Vector3(1.6, 14.2, 16.8);
    const DEFAULT_TARGET = new THREE.Vector3(0.2, 0.2, 0.2);

    function defaultCamPos() {
        const w = canvas.clientWidth || 1280;
        const h = canvas.clientHeight || 720;
        const fullBehindUi = !office.closest('.stoq-agent-3d-workspace.is-fullscreen') && window.innerWidth > 1080;
        // Pertahankan skala zoom objek seperti saat area 3D diapit sidebar (kiri) & panel chat (kanan).
        const effectiveW = fullBehindUi ? Math.max(520, w - 640) : w;
        const aspect = effectiveW / Math.max(1, h);
        const factor = Math.min(3.8, Math.max(1.22, 1.75 / aspect));
        return DEFAULT_TARGET.clone().add(BASE_CAM_OFFSET.clone().multiplyScalar(factor));
    }

    const controls = new OrbitControls(camera, canvas);
    controls.target.copy(DEFAULT_TARGET);
    controls.enableDamping = true;
    controls.dampingFactor = 0.08;
    controls.maxPolarAngle = Math.PI / 2.15;
    controls.minDistance = 4;
    controls.maxDistance = 90;
    camera.position.copy(defaultCamPos());
    controls.update();

    let camTween = null;
    let lastUserMove = -Infinity;
    let autoFocused = false;
    controls.addEventListener('start', () => {
        camTween = null;
        lastUserMove = performance.now();
    });

    function tweenCamera(pos, target, ms) {
        if (reduceMotion || ms <= 0) {
            camera.position.copy(pos);
            controls.target.copy(target);
            controls.update();
            return;
        }
        camTween = { fromPos: camera.position.clone(), toPos: pos.clone(), fromTarget: controls.target.clone(), toTarget: target.clone(), start: performance.now(), duration: ms || 1100 };
    }

    function resetCamera(ms) {
        autoFocused = false;
        tweenCamera(defaultCamPos(), DEFAULT_TARGET, ms === undefined ? 1100 : ms);
    }

    function focusOn(x, z, force) {
        if (!force && performance.now() - lastUserMove < 8000) return;
        autoFocused = true;
        const target = new THREE.Vector3(x, 0.8, z);
        tweenCamera(target.clone().add(new THREE.Vector3(2.4, 6.8, 8.2)), target, 1200);
    }

    if (cameraBtn) cameraBtn.addEventListener('click', () => { lastUserMove = -Infinity; resetCamera(900); });

    // ------------------------------------------------------------------
    // Bangun dunia
    // ------------------------------------------------------------------
    const kit = createKit(scene, { quality });
    const nav = createNav({ minX: ROOM.minX + 0.15, maxX: ROOM.maxX - 0.15, minZ: ROOM.minZ + 0.15, maxZ: ROOM.maxZ + 2 }, 0.25);
    const ctx = { scene, renderer, kit, nav, data, labelsLayer, reduceMotion, quality };
    const room = buildRoom(ctx);
    const wh = buildWarehouse(ctx);
    const racks = wh.racks;
    const merge = mergeStatic(scene);

    function handleResize() {
        const w = wrap.clientWidth;
        const h = Math.max(1, wrap.clientHeight);
        camera.aspect = w / h;
        camera.updateProjectionMatrix();
        renderer.setSize(w, h, false);
    }

    function applyQuality() {
        const q = TIERS[quality.tier];
        renderer.setPixelRatio(q.dpr);
        renderer.shadowMap.enabled = q.shadows;
        room.sun.castShadow = q.shadows;
        if (room.sun.shadow.mapSize.x !== q.mapSize) {
            room.sun.shadow.mapSize.set(q.mapSize, q.mapSize);
            if (room.sun.shadow.map) {
                room.sun.shadow.map.dispose();
                room.sun.shadow.map = null;
            }
        }
        scene.traverse((o) => {
            if (o.material) (Array.isArray(o.material) ? o.material : [o.material]).forEach((m) => { m.needsUpdate = true; });
        });
        room.setTimeOfDay(sceneHour());
        if (qualityBtn) qualityBtn.textContent = 'Grafis: ' + TIER_LABEL[qualityPref] + (qualityPref === 'auto' ? ' (' + TIER_LABEL[quality.tier] + ')' : '');
        handleResize();
    }

    function sceneHour() {
        return document.documentElement.getAttribute('data-theme') === 'dark' ? 22 : 12.5;
    }

    window.addEventListener('resize', handleResize);
    if (window.ResizeObserver) new ResizeObserver(handleResize).observe(wrap);
    handleResize();
    applyQuality();

    // Sinkronkan siang/malam + lampu kantor 3D secara langsung saat mode gelap/terang berubah.
    if (window.MutationObserver) {
        new MutationObserver(() => room.setTimeOfDay(sceneHour()))
            .observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });
    }

    const homes = Object.assign({}, room.homes, { logistics: { x: 4.1, z: 5.92, rot: Math.PI } });
    const team = await buildStaff(ctx, homes);
    const staff = team.staff;
    // Setiap perintah tugas menghentikan kegiatan santai lebih dulu.
    const moveStaff = (role, ...rest) => {
        interruptErrand(role);
        return team.moveStaff(role, ...rest);
    };
    if (loadingEl) loadingEl.hidden = true;

    // Intro: kamera terbang masuk dari luar gedung
    if (!reduceMotion) {
        camera.position.set(-26, 20, 32);
        controls.target.set(-2, 0, 2);
        controls.update();
        tweenCamera(defaultCamPos(), DEFAULT_TARGET, 2600);
        setTimeout(() => team.emote('manager', 'Wave'), 1800);
    }

    // ------------------------------------------------------------------
    // Layar penuh & chat pop-up
    // ------------------------------------------------------------------
    const tour = { active: false, index: 0 };
    const fs = setupFullscreen({
        onChange: () => {
            handleResize();
            if (!autoFocused && !camTween) resetCamera(0);
        },
        isBusy: () => tour.active
    });

    const fps = { frames: 0, since: performance.now(), settledAt: performance.now() + 5000 };
    if (qualityBtn) {
        qualityBtn.addEventListener('click', () => {
            const order = ['auto', 'high', 'medium', 'low'];
            qualityPref = order[(order.indexOf(qualityPref) + 1) % order.length];
            saveQualityPref(qualityPref);
            quality.tier = qualityPref === 'auto' ? detectTier(gpu) : qualityPref;
            fps.settledAt = performance.now() + 5000;
            applyQuality();
        });
    }

    // ------------------------------------------------------------------
    // Pembantu peristiwa
    // ------------------------------------------------------------------
    let meetingBusy = false;
    let resetTimer = null;

    function resetAll() {
        if (meetingBusy) return;
        Object.keys(staff).forEach((role) => { team.sendHome(role); });
        setOfficeStatus('', 'Kantor Agen 3D Siaga', 'Seret untuk putar kamera, scroll untuk zoom · klik staf untuk melihat tugasnya');
        if (autoFocused) resetCamera();
    }

    // ------------------------------------------------------------------
    // Kegiatan santai: saat kantor sepi, sesekali satu staf ambil kopi, cetakan, atau arsip,
    // lalu kembali ke mejanya. Begitu ada tugas, staf itu langsung kembali ke komputer.
    // ------------------------------------------------------------------
    const ALL_ROLES = ['manager', 'restock', 'audit', 'logistics'];
    const ERRANDS = [
        { x: -0.8, z: 5.6, face: [-0.8, 6.35], say: 'Ambil kopi ☕', roles: ALL_ROLES },
        { x: -3.5, z: 2.7, face: [-3.5, 3.3], say: 'Ambil cetakan', roles: ['manager', 'restock', 'audit'] },
        { x: -10.0, z: -4.6, face: [-10.75, -4.6], say: 'Cari arsip', roles: ['manager', 'audit', 'restock'] }
    ];
    let errand = null;
    let nextErrandAt = performance.now() + 15000 + Math.random() * 10000;

    function interruptErrand(exceptRole) {
        if (!errand) return;
        const role = errand.role;
        errand = null;
        nextErrandAt = performance.now() + 30000 + Math.random() * 20000;
        if (role !== exceptRole) team.sendHome(role);
    }
    officeHooks.onBusy = () => interruptErrand(null);

    function officeIsQuiet() {
        if (meetingBusy || tour.active || office.classList.contains('is-busy') || office.classList.contains('is-meeting')) return false;
        return Object.values(staff).every((s) => !s.path.length && s.seated && s.goingHome !== false);
    }

    function tickErrands(now) {
        if (reduceMotion) return;
        if (errand) {
            const s = staff[errand.role];
            if (errand.phase === 'go' && !s.path.length) {
                errand.phase = 'stay';
                errand.until = now + 5000 + Math.random() * 3000;
            } else if (errand.phase === 'stay' && now > errand.until) {
                errand.phase = 'back';
                team.sendHome(errand.role);
            } else if (errand.phase === 'back' && s.atDesk) {
                errand = null;
                nextErrandAt = now + 25000 + Math.random() * 20000;
            }
            return;
        }
        if (now < nextErrandAt) return;
        if (!officeIsQuiet()) {
            nextErrandAt = now + 5000;
            return;
        }
        const spot = ERRANDS[Math.floor(Math.random() * ERRANDS.length)];
        const role = spot.roles[Math.floor(Math.random() * spot.roles.length)];
        errand = { role, phase: 'go' };
        team.moveStaff(role, spot.x, spot.z, spot.say, false, spot.face);
    }

    function scheduleReset(ms) {
        if (resetTimer) clearTimeout(resetTimer);
        resetTimer = setTimeout(resetAll, ms || 4200);
    }

    function getRack(warehouseId) {
        return racks.find((r) => String(r.id) === String(warehouseId)) || racks[0];
    }

    function findRackInText(text) {
        const t = String(text || '').toLowerCase();
        return racks.find((r) => {
            const words = r.name.toLowerCase().split(/\s+/).filter((w) => w.length > 3 && w !== 'gudang');
            return (r.code && t.includes(r.code.toLowerCase())) || words.some((w) => t.includes(w));
        }) || null;
    }

    function flashRack(rack, ms) {
        if (rack) rack.flashUntil = performance.now() + (ms || 2200);
    }

    // Konfeti saat rencana selesai
    const confetti = [];
    function burstConfetti(x, z) {
        if (reduceMotion) return;
        const n = 160;
        const geo = new THREE.BufferGeometry();
        const pos = new Float32Array(n * 3);
        const col = new Float32Array(n * 3);
        const vel = [];
        const palette = [0xc2ef4e, 0x6a5fc1, 0xfa7faa, 0x38bdf8, 0xfacc15].map((c) => new THREE.Color(c));
        for (let i = 0; i < n; i++) {
            pos.set([x, 1.2, z], i * 3);
            const c = palette[i % palette.length];
            col.set([c.r, c.g, c.b], i * 3);
            const a = Math.random() * Math.PI * 2;
            const sp = 1.5 + Math.random() * 2.5;
            vel.push([Math.cos(a) * sp * 0.6, 4 + Math.random() * 3, Math.sin(a) * sp * 0.6]);
        }
        geo.setAttribute('position', new THREE.BufferAttribute(pos, 3));
        geo.setAttribute('color', new THREE.BufferAttribute(col, 3));
        const pts = new THREE.Points(geo, new THREE.PointsMaterial({ size: 0.12, vertexColors: true, transparent: true, depthWrite: false }));
        scene.add(pts);
        confetti.push({ pts, vel, life: 2.8 });
    }

    function updateConfetti(dt) {
        for (let i = confetti.length - 1; i >= 0; i--) {
            const c = confetti[i];
            c.life -= dt;
            const arr = c.pts.geometry.attributes.position.array;
            c.vel.forEach((v, k) => {
                v[1] -= 9 * dt;
                arr[k * 3] += v[0] * dt;
                arr[k * 3 + 1] = Math.max(0.03, arr[k * 3 + 1] + v[1] * dt);
                arr[k * 3 + 2] += v[2] * dt;
                if (arr[k * 3 + 1] <= 0.03) { v[0] *= 0.8; v[2] *= 0.8; v[1] = 0; }
            });
            c.pts.geometry.attributes.position.needsUpdate = true;
            c.pts.material.opacity = Math.min(1, c.life);
            if (c.life <= 0) {
                scene.remove(c.pts);
                c.pts.geometry.dispose();
                confetti.splice(i, 1);
            }
        }
    }

    // ------------------------------------------------------------------
    // Patroli & rapat
    // ------------------------------------------------------------------
    function runPatrol() {
        if (meetingBusy) return;
        const r1 = racks[0];
        const r2 = racks[1] || r1;
        setOfficeStatus('is-busy', 'Patroli Gudang', 'Staf Stok & Staf Audit memeriksa rak gudang...');
        moveStaff('restock', r1.staffX - 0.5, r1.staffZ, 'Hitung stok rak', true, [r1.rx, r1.rz]);
        moveStaff('audit', r2.staffX + 0.5, r2.staffZ, 'Cek mutasi keluar', true, [r2.rx, r2.rz]);
        flashRack(r1, 6000);
        flashRack(r2, 6000);
        focusOn((r1.rx + r2.rx) / 2, r1.rz + 1.2);
        scheduleReset(10000);
    }

    /** Kumpulkan staf di meja rapat: duduk di kursi rapat (seated) atau berdiri di sekeliling meja. */
    function gatherAtTable(lines, talking, seated) {
        Object.keys(staff).forEach((role, i) => {
            const k = [2, 3, 1, 0][i % 4];
            const seat = seated ? room.meetingChairs[k] : room.meetingSeats[k];
            moveStaff(role, seat[0], seat[1], lines[role], talking, [MEET.x, MEET.z], seated ? { sit: true } : undefined);
        });
    }

    const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

    /** Tunggu sampai semua staf tiba dan duduk di kursi rapat (batas aman 20 detik). */
    async function waitUntilSeated() {
        const deadline = performance.now() + 20000;
        let stillSince = 0;
        while (performance.now() < deadline) {
            const all = Object.values(staff);
            if (all.every((s) => !s.path.length && s.seated)) return;
            // Cadangan: bila ada yang berhenti tanpa duduk (jalur buntu), jangan gantung rapat.
            if (all.every((s) => !s.path.length)) {
                if (!stillSince) stillSince = performance.now();
                if (performance.now() - stillSince > 900) return;
            } else {
                stillSince = 0;
            }
            await sleep(120);
        }
    }

    /**
     * Adegan rapat berjalan mengikuti animasi, bukan kecepatan server:
     * berkumpul sampai semua duduk, lalu tiap staf melapor bergantian.
     * Permintaan ke server berjalan paralel; rapat baru dinyatakan selesai
     * setelah adegan ini dan respons server sama-sama beres.
     */
    async function meetingScene() {
        gatherAtTable({ manager: 'Pimpin rapat', restock: 'Lapor stok kritis', audit: 'Lapor anomali', logistics: 'Siap buat PO' }, true, true);
        focusOn(MEET.x, MEET.z, true);
        await waitUntilSeated();
        setOfficeStatus('is-meeting', 'Rapat Tim Agen Berlangsung', 'Semua staf sudah berkumpul, membahas kondisi gudang...');
        const reports = [
            ['restock', 'Stok kritis sudah saya hitung'],
            ['audit', 'Anomali transaksi saya periksa'],
            ['logistics', 'PO siap saya buat'],
            ['manager', 'Usulan kita siapkan untuk ditinjau']
        ];
        for (const [role, line] of reports) {
            team.say(role, line);
            await sleep(reduceMotion ? 450 : 1150);
        }
    }

    async function triggerMeeting() {
        if (meetingBusy) return;
        meetingBusy = true;
        if (resetTimer) clearTimeout(resetTimer);
        if (meetingBtn) meetingBtn.disabled = true;
        if (runBtn) runBtn.disabled = true;

        setOfficeStatus('is-meeting', 'Rapat Tim Agen Berlangsung', 'Seluruh staf menuju meja rapat...');

        try {
            const csrf = document.getElementById('stoqAiCsrfInput') || (runForm ? runForm.querySelector('input[name^="csrf"]') : null);
            const headers = { 'X-Requested-With': 'XMLHttpRequest' };
            if (csrf && csrf.value) headers['X-CSRF-TOKEN'] = csrf.value;
            const request = fetch('/agent/run', { method: 'POST', headers })
                .then(async (res) => ({ res, body: await res.json().catch(() => ({})) }));
            const [{ res, body }] = await Promise.all([request, meetingScene()]);
            if (body.csrf_hash && csrf) csrf.value = body.csrf_hash;

            if (res.ok && body.ok) {
                setOfficeStatus('', 'Rapat Agen Selesai', body.summary || 'Usulan terbaru siap ditinjau.');
                Object.keys(staff).forEach((role) => team.emote(role, 'ThumbsUp'));
                if (window.stoqToast && typeof window.stoqToast.show === 'function') {
                    window.stoqToast.show('Rapat agen selesai. ' + (body.summary || ''), 'success', 5000);
                }
                refreshPanelsWithoutReload();
                meetingBusy = false;
                scheduleReset(3000);
            } else {
                setOfficeStatus('', 'Rapat Gagal', body.error || 'Gagal menjalankan rapat agen.');
                meetingBusy = false;
                scheduleReset(2500);
            }
        } catch {
            setOfficeStatus('', 'Koneksi Gagal', 'Tidak dapat menghubungi server.');
            meetingBusy = false;
            scheduleReset(2500);
        } finally {
            if (meetingBtn) meetingBtn.disabled = false;
            if (runBtn) runBtn.disabled = false;
        }
    }

    async function refreshPanelsWithoutReload() {
        try {
            const pageRes = await fetch('/agent/inbox', { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            if (!pageRes.ok) return;
            const doc = new DOMParser().parseFromString(await pageRes.text(), 'text/html');
            ['inbox', 'activity'].forEach((name) => {
                const fresh = doc.querySelector('.stoq-agent-tab-panel[data-agent-panel="' + name + '"]');
                const cur = document.querySelector('.stoq-agent-tab-panel[data-agent-panel="' + name + '"]');
                if (fresh && cur) cur.innerHTML = fresh.innerHTML;
            });
            const fo = doc.getElementById('stoqAgentOffice');
            if (fo) {
                data.pending.restock = readInt(fo, 'data-pending-restock');
                data.pending.anomaly = readInt(fo, 'data-pending-anomaly');
                data.pending.dead = readInt(fo, 'data-pending-dead');
                data.openPo = readInt(fo, 'data-po-open');
                if (!planState) room.drawBoard(null);
                room.drawTv();
            }
        } catch {
            // Abaikan bila gagal menyegarkan panel latar belakang
        }
    }

    if (patrolBtn) patrolBtn.addEventListener('click', runPatrol);
    if (meetingBtn) meetingBtn.addEventListener('click', triggerMeeting);
    if (runForm) runForm.addEventListener('submit', (e) => { e.preventDefault(); triggerMeeting(); });

    // ------------------------------------------------------------------
    // Rencana kerja bertahap
    // ------------------------------------------------------------------
    let planState = null;
    let planActor = null;

    function setPlan(plan) {
        if (!plan || !Array.isArray(plan.steps)) return;
        planState = { goal: plan.goal, steps: plan.steps.map((s) => ({ title: s.title, status: s.status })) };
        room.drawBoard(planState);
    }

    function clearPlan(delay) {
        setTimeout(() => { planState = null; room.drawBoard(null); }, delay || 0);
    }

    function actorForStep(title) {
        const t = String(title || '').toLowerCase();
        if (/(pesan|order|po\b|draft|transfer|kirim|terima|angkut)/.test(t)) return 'logistics';
        if (/(transaksi|audit|anomali|janggal|riwayat|kartu stok|mutasi|selisih)/.test(t)) return 'audit';
        if (/(stok|restock|kebutuhan|hitung|rak|gudang|produk|bandingkan|cek)/.test(t)) return 'restock';
        return 'manager';
    }

    function startPlanStep(d) {
        if (d.plan) setPlan(d.plan);
        if (planState && planState.steps[d.index]) {
            planState.steps[d.index].status = 'running';
            room.drawBoard(planState);
        }
        const role = actorForStep(d.title);
        planActor = role === 'manager' ? 'audit' : role;
        const rack = findRackInText(d.title) || (role === 'manager' ? null : racks[d.index % racks.length]);
        setOfficeStatus('is-busy', 'Langkah ' + (d.index + 1) + '/' + (d.total || '?') + ': ' + d.title, 'Tim agen mengerjakan rencana · hasilnya muncul di kartu rencana');

        moveStaff('manager', BOARD_SPOT[0], BOARD_SPOT[1], 'Pantau rencana', true, [BOARD_SPOT[0], -7]);
        if (role === 'manager' || !rack) {
            moveStaff(planActor, BOARD_SPOT[0] + 1.2, BOARD_SPOT[1] + 0.6, 'Siapkan data', true, [BOARD_SPOT[0], -7]);
            focusOn(BOARD_SPOT[0], BOARD_SPOT[1]);
            return;
        }
        moveStaff(role, rack.staffX, rack.staffZ, role === 'audit' ? 'Periksa mutasi' : (role === 'logistics' ? 'Siapkan pesanan' : 'Hitung stok rak'), true, [rack.rx, rack.rz]);
        flashRack(rack, 8000);
        focusOn(rack.rx, rack.rz + 0.8);
    }

    function finishPlanStep(d) {
        if (d.plan) setPlan(d.plan);
        const waiting = Array.isArray(d.pending_actions) && d.pending_actions.length > 0;
        if (planActor && staff[planActor]) {
            if (staff[planActor].bubbleEl) staff[planActor].bubbleEl.textContent = waiting ? 'Draft siap ✓' : 'Selesai ✓';
            team.emote(planActor, waiting ? 'Yes' : 'ThumbsUp');
        }
        if (waiting) {
            setOfficeStatus('is-busy', 'Menunggu Persetujuan Anda', 'Setujui atau batalkan draft di kartu rencana agar tim bisa lanjut');
            const mh = homes.manager;
            moveStaff('logistics', mh.x + 1.2, mh.z + 0.5, 'Tunggu persetujuan', true, [mh.x, mh.z]);
            moveStaff('manager', mh.x, mh.z, 'Mohon dicek', true);
            fs.notify(true);
        } else {
            fs.notify(false);
        }
    }

    function celebratePlan(d) {
        if (d.plan) setPlan(d.plan);
        gatherAtTable({ manager: 'Rencana selesai!', restock: 'Beres ✓', audit: 'Beres ✓', logistics: 'Beres ✓' }, true);
        setOfficeStatus('', 'Rencana Selesai', (d.plan && d.plan.goal) || 'Semua langkah sudah dikerjakan.');
        focusOn(MEET.x, MEET.z, true);
        setTimeout(() => {
            burstConfetti(MEET.x, MEET.z);
            Object.keys(staff).forEach((role, i) => team.emote(role, i % 2 ? 'Jump' : 'Dance', i % 2 ? 0 : 2.6));
        }, 2600);
        scheduleReset(7500);
        clearPlan(11000);
    }

    // ------------------------------------------------------------------
    // Tur
    // ------------------------------------------------------------------
    const tourEl = document.getElementById('stoqOfficeTour');
    const tourBtn = document.getElementById('stoqOfficeTourBtn');
    const tourStepEl = document.getElementById('stoqOfficeTourStep');
    const tourTitleEl = document.getElementById('stoqOfficeTourTitle');
    const tourTextEl = document.getElementById('stoqOfficeTourText');
    const tourDotsEl = document.getElementById('stoqOfficeTourDots');
    const tourPrev = document.getElementById('stoqOfficeTourPrev');
    const tourNext = document.getElementById('stoqOfficeTourNext');
    const tourClose = document.getElementById('stoqOfficeTourClose');
    const TOUR_KEY = 'agenstok_office_tour_seen';
    const alertRack = racks.find((r) => r.alert) || racks[0];

    function tourFocus(x, z) {
        autoFocused = true;
        const target = new THREE.Vector3(x, 0.8, z);
        tweenCamera(target.clone().add(new THREE.Vector3(2.0, 5.6, 6.6)), target, 1000);
    }

    function tourSay(role, text, anim) {
        const s = staff[role];
        if (!s) return;
        s.talking = true;
        if (s.bubbleEl) s.bubbleEl.textContent = text;
        if (anim) team.emote(role, anim);
    }

    function tourQuiet() {
        Object.values(staff).forEach((s) => {
            if (!s.path.length) {
                s.talking = false;
                if (s.bubbleEl) s.bubbleEl.textContent = s.task;
            }
        });
        if (sidePanel) sidePanel.classList.remove('is-tour-highlight');
    }

    const TOUR = [
        { title: 'Selamat datang di Markas Agen AI', text: 'Setiap staf di sini mewakili peran agen AI Anda. Mereka bergerak sesuai pekerjaan yang benar-benar sedang dijalankan sistem. Siang dan malam di kantor juga mengikuti jam WIB.', go: () => resetCamera(900) },
        { title: 'Manajer', text: 'Manajer menerima perintah dari chat dan membagi tugas. Untuk permintaan besar, manajer menyusun rencana kerja bertahap untuk Anda setujui dulu. Klik staf mana pun untuk melihat tugasnya.', go: () => { tourFocus(homes.manager.x, homes.manager.z - 0.3); tourSay('manager', 'Halo, saya Manajer!', 'Wave'); } },
        { title: 'Papan rapat', text: 'Papan menampilkan jumlah usulan yang menunggu keputusan Anda. Saat rencana berjalan, papan berubah menjadi daftar langkah dengan tanda selesai.', go: () => tourFocus(BOARD_SPOT[0], BOARD_SPOT[1] + 0.4) },
        { title: 'TV pantauan stok', text: 'TV di ruang santai menampilkan angka asli: produk habis, menipis, pesanan pembelian terbuka, dan usulan agen.', go: () => tourFocus(-9.6, -0.5) },
        { title: 'Meja rapat', text: 'Tekan Rapat Agen: semua staf berkumpul di sini, memeriksa semua gudang, lalu menaruh usulan (restock, transaksi janggal, stok tidak bergerak) di tab Persetujuan.', go: () => tourFocus(MEET.x, MEET.z) },
        { title: 'Staf Stok & Staf Audit', text: 'Staf Stok menghitung kebutuhan restock dari pemakaian 30 hari. Staf Audit memeriksa transaksi yang janggal dan stok yang tidak bergerak.', go: () => { tourFocus(-7.1, 3.9); tourSay('restock', 'Hitung restock', 'Wave'); tourSay('audit', 'Cek anomali', 'Wave'); } },
        { title: 'Rak gudang (data asli)', text: 'Isi rak mengikuti kondisi stok tiap gudang. Lampu merah berarti ada produk habis, kuning menipis, hijau aman. Rak yang sedang diperiksa agen akan menyala.', go: () => { tourFocus(alertRack.rx, alertRack.rz + 0.6); racks.forEach((r) => flashRack(r, 4000)); } },
        { title: 'Logistik, forklift & truk', text: 'Saat transaksi stok disetujui, forklift mengantar box ke rak (atau mengeluarkannya). Saat pesanan pembelian dibuat, truk supplier datang ke area bongkar muat.', go: () => { tourFocus(7.6, 5.0); tourSay('logistics', 'Siap angkut!', 'Wave'); } },
        { title: 'Chat Tim Agen', text: 'Beri perintah lewat chat. Di layar penuh, buka dengan tombol Chat di kanan atas. Coba: "Siapkan stok Gudang Cabang untuk 2 minggu". Setiap perubahan data selalu menunggu persetujuan Anda.', go: () => { resetCamera(900); if (fs.isFullscreen()) fs.setChat(true, false); if (sidePanel) sidePanel.classList.add('is-tour-highlight'); } }
    ];

    function showTourStep(i) {
        tour.index = Math.max(0, Math.min(TOUR.length - 1, i));
        const step = TOUR[tour.index];
        tourQuiet();
        if (tourStepEl) tourStepEl.textContent = 'Tur ' + (tour.index + 1) + ' dari ' + TOUR.length;
        if (tourTitleEl) tourTitleEl.textContent = step.title;
        if (tourTextEl) tourTextEl.textContent = step.text;
        if (tourDotsEl) {
            tourDotsEl.innerHTML = '';
            TOUR.forEach((_, di) => {
                const dot = document.createElement('span');
                if (di === tour.index) dot.className = 'is-active';
                tourDotsEl.appendChild(dot);
            });
        }
        if (tourPrev) tourPrev.disabled = tour.index === 0;
        if (tourNext) tourNext.textContent = tour.index === TOUR.length - 1 ? 'Selesai' : 'Lanjut';
        step.go();
    }

    function startTour() {
        if (!tourEl) return;
        if (resetTimer) clearTimeout(resetTimer);
        closeStaffCard();
        tour.active = true;
        tourEl.hidden = false;
        office.classList.add('is-touring');
        lastUserMove = -Infinity;
        try { localStorage.setItem(TOUR_KEY, '1'); } catch { /* abaikan */ }
        if (tourBtn) tourBtn.classList.remove('is-new');
        showTourStep(0);
        if (tourNext) tourNext.focus();
    }

    function endTour() {
        if (!tour.active) return;
        tour.active = false;
        if (tourEl) tourEl.hidden = true;
        office.classList.remove('is-touring');
        tourQuiet();
        resetCamera(900);
        if (tourBtn) tourBtn.focus();
    }

    if (tourBtn && tourEl) {
        tourBtn.addEventListener('click', () => (tour.active ? endTour() : startTour()));
        try { if (!localStorage.getItem(TOUR_KEY)) tourBtn.classList.add('is-new'); } catch { /* abaikan */ }
    }
    if (tourPrev) tourPrev.addEventListener('click', () => showTourStep(tour.index - 1));
    if (tourNext) tourNext.addEventListener('click', () => (tour.index >= TOUR.length - 1 ? endTour() : showTourStep(tour.index + 1)));
    if (tourClose) tourClose.addEventListener('click', endTour);
    document.addEventListener('keydown', (e) => {
        if (!tour.active) return;
        if (e.key === 'Escape') { e.stopPropagation(); endTour(); }
        else if (e.key === 'ArrowRight') { if (tour.index >= TOUR.length - 1) endTour(); else showTourStep(tour.index + 1); }
        else if (e.key === 'ArrowLeft') { showTourStep(tour.index - 1); }
    });

    // ------------------------------------------------------------------
    // Klik staf → kartu info
    // ------------------------------------------------------------------
    const card = document.getElementById('stoqOfficeStaffCard');
    const cardName = document.getElementById('stoqOfficeStaffName');
    const cardTask = document.getElementById('stoqOfficeStaffTask');
    const cardDesc = document.getElementById('stoqOfficeStaffDesc');
    const cardList = document.getElementById('stoqOfficeStaffList');
    const cardDot = document.getElementById('stoqOfficeStaffDot');
    const cardClose = document.getElementById('stoqOfficeStaffClose');
    let cardRole = null;

    function closeStaffCard() {
        if (card) card.hidden = true;
        cardRole = null;
    }

    function cardMsg(text) {
        cardList.innerHTML = '';
        const li = document.createElement('li');
        li.className = 'is-muted';
        li.textContent = text;
        cardList.appendChild(li);
    }

    async function openStaffCard(s) {
        if (!card) return;
        cardRole = s.role;
        card.hidden = false;
        cardName.textContent = s.info.name;
        cardTask.textContent = 'Sekarang: ' + s.task;
        cardDesc.textContent = s.info.desc;
        cardDot.style.background = '#' + new THREE.Color(s.info.color).getHexString();
        cardMsg('Memuat…');
        team.emote(s.role, 'Wave');
        try {
            const res = await fetch('/api/ai/office-state', { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            const body = await res.json();
            if (cardRole !== s.role) return;
            const events = Array.isArray(body.recent_events) ? body.recent_events.slice(0, 4) : [];
            if (!events.length) {
                cardMsg('Belum ada aktivitas.');
                return;
            }
            cardList.innerHTML = '';
            events.forEach((ev) => {
                const li = document.createElement('li');
                const b = document.createElement('b');
                b.textContent = ev.type_label || ev.event_type || '';
                li.append(b, document.createTextNode(' ' + (ev.title || '')));
                cardList.appendChild(li);
            });
        } catch {
            cardMsg('Aktivitas tidak dapat dimuat.');
        }
    }
    if (cardClose) cardClose.addEventListener('click', closeStaffCard);

    const raycaster = new THREE.Raycaster();
    const pointer = new THREE.Vector2();
    let downAt = null;
    function setPointer(e) {
        const rect = canvas.getBoundingClientRect();
        pointer.set(((e.clientX - rect.left) / rect.width) * 2 - 1, -((e.clientY - rect.top) / rect.height) * 2 + 1);
        raycaster.setFromCamera(pointer, camera);
    }
    canvas.addEventListener('pointerdown', (e) => { downAt = { x: e.clientX, y: e.clientY }; });
    canvas.addEventListener('pointerup', (e) => {
        if (!downAt || Math.hypot(e.clientX - downAt.x, e.clientY - downAt.y) > 6) return;
        setPointer(e);
        const s = team.pick(raycaster);
        if (s) openStaffCard(s);
        else closeStaffCard();
    });
    let hoverAt = 0;
    canvas.addEventListener('pointermove', (e) => {
        if (e.buttons || performance.now() - hoverAt < 80) return;
        hoverAt = performance.now();
        setPointer(e);
        canvas.style.cursor = team.pick(raycaster) ? 'pointer' : '';
    });

    // ------------------------------------------------------------------
    // Reaksi terhadap chat, persetujuan, dan rencana
    // ------------------------------------------------------------------
    window.addEventListener('agenstok:ai-event', (e) => {
        const d = e.detail || {};
        if (meetingBusy) return;
        if (tour.active) endTour();
        const mh = homes.manager;

        if (d.type === 'chat:thinking') {
            if (resetTimer) clearTimeout(resetTimer);
            setOfficeStatus('is-busy', 'Manajer Memproses Perintah', 'Menganalisis permintaan dan menugaskan staf...');
            moveStaff('manager', mh.x, mh.z, 'Terima perintah...', true);
            return;
        }
        if (d.type === 'plan:proposed') {
            if (resetTimer) clearTimeout(resetTimer);
            setPlan(d.plan);
            setOfficeStatus('is-busy', 'Rencana Kerja Disusun', 'Periksa rencana di chat, coret langkah yang tidak perlu, lalu jalankan');
            moveStaff('manager', BOARD_SPOT[0], BOARD_SPOT[1], 'Ini rencananya', true, [BOARD_SPOT[0], -7]);
            focusOn(BOARD_SPOT[0], BOARD_SPOT[1]);
            fs.notify(true);
            return;
        }
        if (d.type === 'plan:approved') {
            if (resetTimer) clearTimeout(resetTimer);
            setPlan(d.plan);
            setOfficeStatus('is-busy', 'Rencana Disetujui', 'Tim mulai bekerja langkah demi langkah');
            team.emote('manager', 'Yes');
            return;
        }
        if (d.type === 'plan:step-start') {
            if (resetTimer) clearTimeout(resetTimer);
            startPlanStep(d);
            return;
        }
        if (d.type === 'plan:step-done') {
            finishPlanStep(d);
            if (d.status === 'failed') {
                setOfficeStatus('', 'Langkah Terhenti', 'Ada kendala. Tekan "Coba lagi" di kartu rencana.');
                scheduleReset(5000);
            }
            return;
        }
        if (d.type === 'plan:done') {
            celebratePlan(d);
            return;
        }
        if (d.type === 'plan:cancelled') {
            clearPlan(0);
            team.emote('manager', 'No');
            resetAll();
            return;
        }

        if (d.type === 'chat:reply') {
            if (!d.ok) {
                team.sendHome('manager', 'Coba lagi ya');
                scheduleReset(3500);
                return;
            }
            const steps = Array.isArray(d.steps) ? d.steps : [];
            const tools = steps.map((s) => String(s.tool || ''));
            const argsText = steps.map((s) => (s.args || []).join(' ')).join(' ');
            const r = findRackInText(argsText) || racks[0];
            const hasDraft = Array.isArray(d.pending_actions) && d.pending_actions.length > 0;
            fs.notify(hasDraft);
            if (tools.includes('propose_plan')) return;

            if (tools.some((t) => t.includes('prepare_stock_transaction'))) {
                setOfficeStatus('is-busy', 'Draft Transaksi Siap', 'Staf Logistik menunggu konfirmasi Anda di chat');
                moveStaff('logistics', r.staffX, r.staffZ, 'Tunggu konfirmasi', true, [r.rx, r.rz]);
                moveStaff('manager', mh.x, mh.z, 'Silakan konfirmasi', false);
                focusOn(r.rx, r.rz + 1);
            } else if (tools.some((t) => t.includes('restock'))) {
                setOfficeStatus('is-busy', 'Staf Stok Memeriksa Rak', 'Data stok dan rekomendasi restock diperiksa');
                moveStaff('restock', r.staffX, r.staffZ, 'Cek rak gudang', true, [r.rx, r.rz]);
                flashRack(r, 5000);
                moveStaff('manager', mh.x, mh.z, 'Laporan siap', false);
                focusOn(r.rx, r.rz + 1);
            } else if (tools.some((t) => t.includes('transaction') || t.includes('stock_card') || t.includes('movement'))) {
                setOfficeStatus('is-busy', 'Staf Audit Memeriksa Catatan', 'Riwayat transaksi sedang ditinjau');
                moveStaff('audit', BOARD_SPOT[0] + 1.0, BOARD_SPOT[1] + 0.4, 'Audit transaksi', true, [BOARD_SPOT[0], -7]);
                moveStaff('manager', mh.x, mh.z, 'Data ditemukan', false);
            } else if (tools.some((t) => t.includes('stock') || t.includes('warehouse') || t.includes('product'))) {
                setOfficeStatus('is-busy', 'Staf Stok Mengecek Gudang', 'Data stok terbaru sedang dibaca');
                moveStaff('restock', r.staffX, r.staffZ, 'Cek stok', true, [r.rx, r.rz]);
                flashRack(r, 4000);
                moveStaff('manager', mh.x, mh.z, 'Jawaban siap', false);
            } else {
                moveStaff('manager', mh.x, mh.z, 'Selesai menjawab', false);
                team.emote('manager', 'Yes');
            }
            scheduleReset(9000);
            return;
        }

        if (d.type === 'confirm:success') {
            if (resetTimer) clearTimeout(resetTimer);
            const meta = d.action_meta || {};
            const r = getRack(meta.warehouse_id || null);

            if (d.action_type === 'stock_transaction') {
                const isOut = meta.tx_type === 'out';
                setOfficeStatus('is-busy', isOut ? 'Barang Keluar Gudang' : 'Barang Masuk Gudang', d.message || 'Forklift memindahkan box produk...');
                moveStaff('logistics', r.staffX + 1.3, r.staffZ + 0.5, isOut ? 'Keluarkan box!' : 'Masukkan box!', true, [r.rx, r.rz]);
                wh.deliver(isOut ? 'out' : 'in', r, (x, z) => focusOn(x, z));
                scheduleReset(11000);
            } else if (d.action_type === 'restock_plan') {
                setOfficeStatus('is-busy', 'Pesanan Pembelian Dibuat', 'Truk supplier dijadwalkan; stok bertambah saat barang diterima');
                moveStaff('logistics', 8.4, 5.0, 'PO diterbitkan!', true, [8.9, 8]);
                moveStaff('restock', r.staffX, r.staffZ, 'Restock tercatat', true, [r.rx, r.rz]);
                flashRack(r, 4000);
                wh.callTruck();
                focusOn(8.6, 6.5, true);
                data.openPo += 1;
                room.drawTv();
                scheduleReset(9000);
            } else if (d.action_type === 'supplier_message') {
                setOfficeStatus('is-busy', 'Pesan ke Supplier', d.message || 'Logistik menghubungi supplier lewat WhatsApp.');
                moveStaff('logistics', homes.logistics.x, homes.logistics.z, 'WA ke supplier ✓', true);
                team.emote('logistics', 'Wave');
                focusOn(homes.logistics.x, homes.logistics.z - 0.5);
                scheduleReset(5000);
            } else if (d.action_type === 'create_warehouse' && meta.warehouse) {
                const gw = meta.warehouse;
                if (data.warehouses.length < 4) data.warehouses.push({ id: gw.id, code: gw.code, name: gw.name, total: 0, out: 0, low: 0 });
                room.drawTv();
                const nr = wh.addWarehouse(gw);
                if (nr) {
                    setOfficeStatus('is-busy', 'Membangun Gudang Baru', (gw.code ? gw.code + ' · ' : '') + (gw.name || 'Gudang baru') + ' — rak dipasang di lahan kosong');
                    moveStaff('logistics', nr.staffX + 1.3, nr.staffZ + 0.2, 'Pasang rak baru!', true, [nr.rx, nr.rz]);
                    focusOn(nr.rx, nr.rz, true);
                    setTimeout(() => {
                        flashRack(nr, 3000);
                        team.emote('logistics', 'Yes');
                        team.moveStaff('logistics', nr.staffX + 1.3, nr.staffZ + 0.2, 'Gudang siap ✓', true, [nr.rx, nr.rz]);
                    }, reduceMotion ? 300 : 3600);
                    scheduleReset(reduceMotion ? 4000 : 8500);
                } else {
                    setOfficeStatus('is-busy', 'Gudang Baru Tercatat', 'Lahan rak sudah penuh, gudang ini masuk papan "+gudang lain" di dinding');
                    moveStaff('logistics', 2.8, 0.9, 'Catat gudang baru', true, [2.2, -0.4]);
                    focusOn(2.8, 0.2, true);
                    scheduleReset(6000);
                }
            } else {
                setOfficeStatus('is-busy', 'Perubahan Disimpan', d.message || 'Tim agen telah memperbarui data.');
                moveStaff('manager', mh.x, mh.z, 'Tersimpan!', true);
                team.emote('manager', 'Yes');
                scheduleReset(3600);
            }
        }
    });

    // ------------------------------------------------------------------
    // Loop animasi
    // ------------------------------------------------------------------
    let visible = true;
    if (window.IntersectionObserver) {
        new IntersectionObserver((entries) => { visible = entries.some((en) => en.isIntersecting); }).observe(wrap);
    }

    const projVec = new THREE.Vector3();
    function project(worldVec, el) {
        if (!el) return;
        projVec.copy(worldVec).project(camera);
        if (projVec.z > 1 || Math.abs(projVec.x) > 1.2 || Math.abs(projVec.y) > 1.2) {
            el.style.display = 'none';
            return;
        }
        el.style.display = '';
        el.style.left = ((projVec.x * 0.5 + 0.5) * wrap.clientWidth).toFixed(1) + 'px';
        el.style.top = ((-projVec.y * 0.5 + 0.5) * wrap.clientHeight).toFixed(1) + 'px';
    }

    // Pemantau FPS: turunkan resolusi dulu, lalu kualitas, bila perangkat kewalahan (hanya mode Otomatis).
    function watchFps(now) {
        fps.frames++;
        if (now - fps.since < 3000) return;
        const rate = (fps.frames * 1000) / (now - fps.since);
        fps.frames = 0;
        fps.since = now;
        office.setAttribute('data-fps', String(Math.round(rate)));
        if (qualityPref !== 'auto' || now < fps.settledAt || rate >= 40) return;
        if (lowerResolution(renderer, TIERS[quality.tier].dpr) || rate >= 28) return;
        if (quality.tier === 'high') quality.tier = 'medium';
        else if (quality.tier === 'medium') quality.tier = 'low';
        else return;
        fps.settledAt = now + 5000;
        applyQuality();
    }

    let last = performance.now();
    function animate(now) {
        requestAnimationFrame(animate);
        const dt = Math.min(0.05, (now - last) / 1000);
        // Jeda saat tab tersembunyi bukan tanda perangkat lambat.
        if (!visible || document.hidden || now - last > 1000) {
            fps.frames = 0;
            fps.since = now;
        }
        last = now;
        if (!visible || document.hidden) return;
        const t = now * 0.001;

        if (camTween) {
            const p = Math.min(1, (now - camTween.start) / camTween.duration);
            const e = easeInOut(p);
            camera.position.lerpVectors(camTween.fromPos, camTween.toPos, e);
            controls.target.lerpVectors(camTween.fromTarget, camTween.toTarget, e);
            if (p >= 1) camTween = null;
        }

        team.tick(t, dt, project);
        tickErrands(now);
        Object.entries(room.deskScreens).forEach(([role, sc]) => sc.update(t, !!(staff[role] && staff[role].atDesk)));
        if (wh.logisticsScreen) wh.logisticsScreen.update(t, !!(staff.logistics && staff.logistics.atDesk));
        wh.tick(t, now, dt);
        room.tick(t, now);
        updateConfetti(dt);
        racks.forEach((r) => {
            if (!r.tagEl) return;
            r.tagEl.classList.toggle('is-active', now < r.flashUntil);
            project(r.anchor, r.tagEl);
        });

        controls.update();
        controls.target.x = Math.max(-12, Math.min(12, controls.target.x));
        controls.target.z = Math.max(-7.5, Math.min(10, controls.target.z));
        controls.target.y = Math.max(0, Math.min(3, controls.target.y));
        throttleShadows(renderer);
        renderer.render(scene, camera);
        watchFps(now);
    }
    requestAnimationFrame(animate);

    // Untuk pengecekan & demo dari konsol
    window.stoqOffice = { merge, staff, racks, team, wh, quality, camera, controls, tweenCamera, renderer, scene, applyQuality, room, triggerErrand: () => { nextErrandAt = 0; }, emit: (detail) => window.dispatchEvent(new CustomEvent('agenstok:ai-event', { detail })) };
})();
