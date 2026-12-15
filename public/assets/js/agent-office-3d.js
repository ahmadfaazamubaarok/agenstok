import * as THREE from 'three';
import { OrbitControls } from '/assets/vendor/three/OrbitControls.js';

(function () {
    const office = document.getElementById('stoqAgentOffice');
    const wrap = document.getElementById('stoqOffice3dWrap');
    const canvas = document.getElementById('stoqOfficeCanvas');
    const labelsLayer = document.getElementById('stoqOfficeLabels');
    const fallbackEl = document.getElementById('stoqOfficeWebglFallback');

    const statusTitle = document.getElementById('stoqOfficeStatusTitle');
    const statusSub = document.getElementById('stoqOfficeStatusSub');
    const cameraBtn = document.getElementById('stoqOfficeCameraBtn');
    const patrolBtn = document.getElementById('stoqOfficePatrolBtn');
    const meetingBtn = document.getElementById('stoqOfficeMeetingBtn');
    const runForm = document.getElementById('stoqOfficeRunForm');
    const runBtn = document.getElementById('stoqOfficeRunBtn');

    // Side Chat Panel controls
    const sidePanel = document.getElementById('stoqAiWorkspaceChat');
    const chatToggleBtn = document.getElementById('stoqChatPanelToggleBtn');
    const chatFabBtn = document.getElementById('stoqChatFabBtn');
    const chatCloseBtn = document.getElementById('stoqChatPanelCloseBtn');
    const sidebarAiBtn = document.getElementById('stoqAiOpenBtn');
    const chatInput = document.getElementById('stoqAiInput');

    function setChatOpen(open) {
        if (!sidePanel) return;
        sidePanel.classList.toggle('is-open', open);
        sidePanel.setAttribute('aria-hidden', open ? 'false' : 'true');
        if (chatToggleBtn) chatToggleBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (chatFabBtn) {
            chatFabBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
            chatFabBtn.classList.toggle('is-hidden', open);
        }
        if (open && chatInput) {
            setTimeout(() => chatInput.focus(), 180);
        }
    }

    if (chatToggleBtn) chatToggleBtn.addEventListener('click', () => setChatOpen(!sidePanel.classList.contains('is-open')));
    if (chatFabBtn) chatFabBtn.addEventListener('click', () => setChatOpen(true));
    if (chatCloseBtn) chatCloseBtn.addEventListener('click', () => setChatOpen(false));
    if (sidebarAiBtn) {
        sidebarAiBtn.addEventListener('click', (e) => {
            e.preventDefault();
            setChatOpen(true);
        });
    }
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && sidePanel && sidePanel.classList.contains('is-open')) {
            setChatOpen(false);
        }
    });

    if (!office || !wrap || !canvas) return;

    function setOfficeStatus(mode, title, sub) {
        office.classList.remove('is-meeting', 'is-busy');
        if (mode) office.classList.add(mode);
        if (statusTitle && title) statusTitle.textContent = title;
        if (statusSub && sub) statusSub.textContent = sub;
    }

    // Parse real warehouses from data attribute
    let warehouses = [];
    try {
        warehouses = JSON.parse(office.getAttribute('data-warehouses') || '[]');
    } catch {
        warehouses = [];
    }
    if (!Array.isArray(warehouses) || warehouses.length === 0) {
        warehouses = [{ id: 0, code: 'GDG-01', name: 'Gudang Utama' }];
    }
    warehouses = warehouses.slice(0, 4);

    // Initialize Three.js Renderer
    let renderer;
    try {
        renderer = new THREE.WebGLRenderer({ canvas, antialias: true, alpha: true });
    } catch {
        if (fallbackEl) fallbackEl.hidden = false;
        return;
    }

    renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
    renderer.setSize(wrap.clientWidth, wrap.clientHeight, false);

    const scene = new THREE.Scene();

    const camera = new THREE.PerspectiveCamera(42, wrap.clientWidth / Math.max(1, wrap.clientHeight), 0.1, 100);
    const DEFAULT_CAM_POS = new THREE.Vector3(0, 13.5, 16.5);
    const DEFAULT_TARGET = new THREE.Vector3(0, 0.5, 0);
    camera.position.copy(DEFAULT_CAM_POS);

    const controls = new OrbitControls(camera, canvas);
    controls.target.copy(DEFAULT_TARGET);
    controls.enableDamping = true;
    controls.dampingFactor = 0.08;
    controls.maxPolarAngle = Math.PI / 2.15;
    controls.minDistance = 8;
    controls.maxDistance = 28;
    controls.update();

    if (cameraBtn) {
        cameraBtn.addEventListener('click', () => {
            camera.position.copy(DEFAULT_CAM_POS);
            controls.target.copy(DEFAULT_TARGET);
            controls.update();
        });
    }

    // Lighting (lightweight)
    scene.add(new THREE.AmbientLight(0xffffff, 0.72));
    const hemi = new THREE.HemisphereLight(0xf8fafc, 0x334155, 0.45);
    scene.add(hemi);
    const dirLight = new THREE.DirectionalLight(0xffffff, 0.95);
    dirLight.position.set(8, 16, 10);
    scene.add(dirLight);

    // Floor & Grid
    const floorMat = new THREE.MeshStandardMaterial({ color: 0xe2e8f0, roughness: 0.9 });
    const floor = new THREE.Mesh(new THREE.BoxGeometry(22, 0.3, 14), floorMat);
    floor.position.set(0, -0.15, 0);
    scene.add(floor);

    const grid = new THREE.GridHelper(22, 22, 0x94a3b8, 0xcbd5e1);
    grid.position.y = 0.01;
    grid.material.opacity = 0.35;
    grid.material.transparent = true;
    scene.add(grid);

    function addZonePad(x, z, w, d, color) {
        const pad = new THREE.Mesh(
            new THREE.BoxGeometry(w, 0.06, d),
            new THREE.MeshStandardMaterial({ color, roughness: 0.85 })
        );
        pad.position.set(x, 0.03, z);
        scene.add(pad);
    }

    function addDesk(x, z, accentColor) {
        const group = new THREE.Group();
        const top = new THREE.Mesh(
            new THREE.BoxGeometry(2.2, 0.12, 1.1),
            new THREE.MeshStandardMaterial({ color: 0xf8fafc, roughness: 0.6 })
        );
        top.position.y = 0.8;
        group.add(top);

        const legMat = new THREE.MeshStandardMaterial({ color: 0x334155, roughness: 0.7 });
        [[-0.95, -0.45], [0.95, -0.45], [-0.95, 0.45], [0.95, 0.45]].forEach(([lx, lz]) => {
            const leg = new THREE.Mesh(new THREE.BoxGeometry(0.1, 0.8, 0.1), legMat);
            leg.position.set(lx, 0.4, lz);
            group.add(leg);
        });

        const monitor = new THREE.Mesh(
            new THREE.BoxGeometry(0.9, 0.55, 0.08),
            new THREE.MeshStandardMaterial({ color: 0x1e293b, emissive: accentColor, emissiveIntensity: 0.28 })
        );
        monitor.position.set(0, 1.15, -0.2);
        group.add(monitor);

        group.position.set(x, 0, z);
        scene.add(group);
    }

    // Zone 1: Manager Desk (left back)
    addZonePad(-6.8, -3.8, 5.2, 4.4, 0xede9fe);
    addDesk(-6.8, -4.4, 0x6a5fc1);

    // Zone 2: Meeting Table (center)
    addZonePad(-0.8, 0, 5.6, 5.6, 0xecfccb);
    const meetingTable = new THREE.Mesh(
        new THREE.CylinderGeometry(1.55, 1.55, 0.14, 24),
        new THREE.MeshStandardMaterial({ color: 0xc2ef4e, roughness: 0.45 })
    );
    meetingTable.position.set(-0.8, 0.82, 0);
    scene.add(meetingTable);
    const tableBase = new THREE.Mesh(
        new THREE.CylinderGeometry(0.35, 0.55, 0.8, 16),
        new THREE.MeshStandardMaterial({ color: 0x1e293b, roughness: 0.6 })
    );
    tableBase.position.set(-0.8, 0.4, 0);
    scene.add(tableBase);

    // Zone 3: Staff Desks (left front)
    addZonePad(-6.8, 3.6, 5.6, 4.8, 0xe0f2fe);
    addDesk(-8.0, 2.7, 0x65a30d);
    addDesk(-5.3, 2.7, 0xdb2777);
    addDesk(-6.6, 4.9, 0x0284c7);

    // Zone 4: Real Warehouse Racks (right)
    addZonePad(6.4, 0, 6.2, 12.6, 0xf1f5f9);
    const rackMap = new Map();
    const rackTags = [];

    warehouses.forEach((wh, idx) => {
        const rz = -4.2 + idx * 2.8;
        const rx = 6.8;
        const rackGroup = new THREE.Group();

        const frameMat = new THREE.MeshStandardMaterial({ color: 0x334155, roughness: 0.7 });
        const shelfMat = new THREE.MeshStandardMaterial({ color: 0x94a3b8, roughness: 0.6 });

        [[-1.3, -0.55], [1.3, -0.55], [-1.3, 0.55], [1.3, 0.55]].forEach(([px, pz]) => {
            const post = new THREE.Mesh(new THREE.BoxGeometry(0.1, 2.4, 0.1), frameMat);
            post.position.set(px, 1.2, pz);
            rackGroup.add(post);
        });

        [0.65, 1.55].forEach((sy) => {
            const shelf = new THREE.Mesh(new THREE.BoxGeometry(2.8, 0.08, 1.2), shelfMat);
            shelf.position.y = sy;
            rackGroup.add(shelf);
        });

        // Stacked 3D stock crates
        const crateColors = [0xc2ef4e, 0xd97706, 0x6a5fc1, 0x0284c7];
        [
            [-0.75, 0.94, 0], [0, 0.94, 0], [0.75, 0.94, 0],
            [-0.45, 1.84, 0], [0.45, 1.84, 0]
        ].forEach(([cx, cy, cz], bi) => {
            const crate = new THREE.Mesh(
                new THREE.BoxGeometry(0.54, 0.5, 0.54),
                new THREE.MeshStandardMaterial({ color: crateColors[(idx + bi) % crateColors.length], roughness: 0.55 })
            );
            crate.position.set(cx, cy, cz);
            rackGroup.add(crate);
        });

        // Highlight ring
        const highlight = new THREE.Mesh(
            new THREE.BoxGeometry(3.1, 0.08, 1.5),
            new THREE.MeshBasicMaterial({ color: 0xc2ef4e, transparent: true, opacity: 0 })
        );
        highlight.position.y = 0.05;
        rackGroup.add(highlight);

        rackGroup.position.set(rx, 0, rz);
        scene.add(rackGroup);

        // Projected HTML label for warehouse
        let tagEl = null;
        if (labelsLayer) {
            tagEl = document.createElement('div');
            tagEl.className = 'stoq-office-rack-tag';
            tagEl.textContent = (wh.code || 'GDG') + ' · ' + (wh.name || 'Gudang');
            labelsLayer.appendChild(tagEl);
        }

        const info = {
            id: wh.id,
            rx,
            rz,
            staffX: rx - 2.3,
            staffZ: rz,
            highlight,
            tagEl,
            flashUntil: 0,
            anchor: new THREE.Vector3(rx, 2.75, rz)
        };
        rackMap.set(String(wh.id), info);
        rackTags.push(info);
    });

    // Moving 3D Product Box
    const movingBox = new THREE.Mesh(
        new THREE.BoxGeometry(0.72, 0.72, 0.72),
        new THREE.MeshStandardMaterial({ color: 0xc2ef4e, emissive: 0x65a30d, emissiveIntensity: 0.25, roughness: 0.4 })
    );
    movingBox.visible = false;
    scene.add(movingBox);

    let boxAnim = null;

    // 4 Low-Poly 3D Staff Characters
    function createStaff(role, name, color, homeX, homeZ, defaultBubble) {
        const group = new THREE.Group();
        const bodyMat = new THREE.MeshStandardMaterial({ color, roughness: 0.5 });
        const skinMat = new THREE.MeshStandardMaterial({ color: 0xfde68a, roughness: 0.6 });

        const torso = new THREE.Mesh(new THREE.CylinderGeometry(0.32, 0.42, 0.95, 16), bodyMat);
        torso.position.y = 0.62;
        group.add(torso);

        const head = new THREE.Mesh(new THREE.SphereGeometry(0.3, 16, 16), skinMat);
        head.position.y = 1.38;
        group.add(head);

        const cap = new THREE.Mesh(new THREE.CylinderGeometry(0.28, 0.31, 0.16, 16), bodyMat);
        cap.position.y = 1.58;
        group.add(cap);

        const ring = new THREE.Mesh(
            new THREE.RingGeometry(0.45, 0.56, 24),
            new THREE.MeshBasicMaterial({ color, side: THREE.DoubleSide, transparent: true, opacity: 0.65 })
        );
        ring.rotation.x = -Math.PI / 2;
        ring.position.y = 0.05;
        group.add(ring);

        group.position.set(homeX, 0, homeZ);
        scene.add(group);

        let labelEl = null;
        let bubbleEl = null;
        if (labelsLayer) {
            labelEl = document.createElement('div');
            labelEl.className = 'stoq-office-label-tag';
            bubbleEl = document.createElement('span');
            bubbleEl.className = 'stoq-office-label-bubble';
            bubbleEl.textContent = defaultBubble;
            const nameEl = document.createElement('span');
            nameEl.className = 'stoq-office-label-name';
            nameEl.textContent = name;
            labelEl.appendChild(bubbleEl);
            labelEl.appendChild(nameEl);
            labelsLayer.appendChild(labelEl);
        }

        return {
            role,
            group,
            homeX,
            homeZ,
            targetX: homeX,
            targetZ: homeZ,
            defaultBubble,
            talking: false,
            labelEl,
            bubbleEl,
            phase: Math.random() * Math.PI * 2
        };
    }

    const staff = {
        manager: createStaff('manager', 'Manajer', 0x6a5fc1, -6.8, -3.2, 'Siaga di chat'),
        restock: createStaff('restock', 'Staf Stok', 0x65a30d, -8.0, 3.8, 'Pantau stok'),
        audit: createStaff('audit', 'Staf Audit', 0xdb2777, -5.3, 3.8, 'Cek anomali'),
        logistics: createStaff('logistics', 'Logistik', 0x0284c7, -6.6, 6.0, 'Siap angkut')
    };

    const MEETING_POS = {
        manager: [-0.8, -2.2, 'Pimpin rapat'],
        restock: [-3.0, 0.0, 'Lapor stok kritis'],
        audit: [1.4, 0.0, 'Lapor anomali'],
        logistics: [-0.8, 2.2, 'Siap buat PO']
    };

    let meetingBusy = false;
    let resetTimer = null;

    function moveStaff(role, x, z, bubble, talking) {
        const s = staff[role];
        if (!s) return;
        s.targetX = x;
        s.targetZ = z;
        s.talking = !!talking;
        if (s.bubbleEl && bubble) s.bubbleEl.textContent = bubble;
    }

    function resetAll() {
        if (meetingBusy) return;
        Object.values(staff).forEach((s) => {
            s.targetX = s.homeX;
            s.targetZ = s.homeZ;
            s.talking = false;
            if (s.bubbleEl) s.bubbleEl.textContent = s.defaultBubble;
        });
        setOfficeStatus('', 'Kantor Agen 3D Siaga', 'Seret untuk putar kamera, scroll untuk zoom · Semua staf siap bertugas');
    }

    function scheduleReset(ms) {
        if (resetTimer) clearTimeout(resetTimer);
        resetTimer = setTimeout(resetAll, ms || 4200);
    }

    function getRack(warehouseId) {
        if (warehouseId && rackMap.has(String(warehouseId))) {
            return rackMap.get(String(warehouseId));
        }
        return rackTags[0];
    }

    function flashRack(rack) {
        if (!rack) return;
        rack.flashUntil = performance.now() + 2000;
    }

    function animateBox(direction, warehouseId) {
        const rack = getRack(warehouseId);
        if (!rack) return;
        const start = direction === 'out'
            ? new THREE.Vector3(rack.rx - 1.2, 1.3, rack.rz)
            : new THREE.Vector3(-4.8, 1.2, 5.2);
        const end = direction === 'out'
            ? new THREE.Vector3(-4.8, 1.2, 5.2)
            : new THREE.Vector3(rack.rx - 1.2, 1.3, rack.rz);

        movingBox.visible = true;
        boxAnim = {
            start,
            end,
            rack,
            startTime: performance.now(),
            duration: 1200
        };
    }

    function runPatrol() {
        if (meetingBusy) return;
        const r1 = rackTags[0];
        const r2 = rackTags[1] || r1;
        setOfficeStatus('is-busy', 'Patroli Gudang 3D', 'Staf Stok & Staf Audit memeriksa rak gudang...');
        moveStaff('restock', r1.staffX, r1.staffZ, 'Hitung stok rak', true);
        moveStaff('audit', r2.staffX, r2.staffZ, 'Cek mutasi keluar', true);
        flashRack(r1);
        scheduleReset(4000);
    }

    async function triggerMeeting() {
        if (meetingBusy) return;
        meetingBusy = true;
        if (resetTimer) clearTimeout(resetTimer);
        if (meetingBtn) meetingBtn.disabled = true;
        if (runBtn) runBtn.disabled = true;

        setOfficeStatus('is-meeting', 'Rapat Tim Agen Berlangsung', 'Seluruh staf berkumpul di meja rapat membahas kondisi gudang...');
        Object.keys(MEETING_POS).forEach((role) => {
            const [mx, mz, msg] = MEETING_POS[role];
            moveStaff(role, mx, mz, msg, true);
        });

        try {
            const csrf = document.getElementById('stoqAiCsrfInput') || (runForm ? runForm.querySelector('input[name^="csrf"]') : null);
            const headers = { 'X-Requested-With': 'XMLHttpRequest' };
            if (csrf && csrf.value) headers['X-CSRF-TOKEN'] = csrf.value;

            const res = await fetch('/agent/run', { method: 'POST', headers });
            const data = await res.json().catch(() => ({}));
            if (data.csrf_hash && csrf) csrf.value = data.csrf_hash;

            if (res.ok && data.ok) {
                moveStaff('manager', MEETING_POS.manager[0], MEETING_POS.manager[1], 'Rapat selesai!', false);
                setOfficeStatus('', 'Rapat Agen Selesai', data.summary || 'Usulan terbaru siap ditinjau.');
                if (window.stoqToast && typeof window.stoqToast.show === 'function') {
                    window.stoqToast.show('Rapat agen selesai. ' + (data.summary || ''), 'success', 5000);
                }
                refreshPanelsWithoutReload();
                meetingBusy = false;
                scheduleReset(3400);
            } else {
                setOfficeStatus('', 'Rapat Gagal', data.error || 'Gagal menjalankan rapat agen.');
                meetingBusy = false;
                scheduleReset(2000);
            }
        } catch {
            setOfficeStatus('', 'Koneksi Gagal', 'Tidak dapat menghubungi server.');
            meetingBusy = false;
            scheduleReset(2000);
        } finally {
            if (meetingBtn) meetingBtn.disabled = false;
            if (runBtn) runBtn.disabled = false;
        }
    }

    async function refreshPanelsWithoutReload() {
        try {
            const pageRes = await fetch('/agent/inbox', { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            if (!pageRes.ok) return;
            const html = await pageRes.text();
            const doc = new DOMParser().parseFromString(html, 'text/html');
            ['inbox', 'activity'].forEach((name) => {
                const fresh = doc.querySelector('.stoq-agent-tab-panel[data-agent-panel="' + name + '"]');
                const cur = document.querySelector('.stoq-agent-tab-panel[data-agent-panel="' + name + '"]');
                if (fresh && cur) cur.innerHTML = fresh.innerHTML;
            });
        } catch {
            // Abaikan jika gagal menyegarkan panel latar belakang
        }
    }

    if (patrolBtn) patrolBtn.addEventListener('click', runPatrol);
    if (meetingBtn) meetingBtn.addEventListener('click', triggerMeeting);
    if (runForm) {
        runForm.addEventListener('submit', (e) => {
            e.preventDefault();
            triggerMeeting();
        });
    }

    // Listen to real AI chat & confirmation events
    window.addEventListener('agenstok:ai-event', (e) => {
        const d = e.detail || {};
        if (meetingBusy) return;

        if (d.type === 'chat:thinking') {
            if (resetTimer) clearTimeout(resetTimer);
            setOfficeStatus('is-busy', 'Manajer Memproses Perintah', 'Menganalisis permintaan dan menugaskan staf...');
            moveStaff('manager', -4.8, -2.5, 'Terima perintah...', true);
            return;
        }

        if (d.type === 'chat:reply') {
            const tools = (Array.isArray(d.steps) ? d.steps : []).map((s) => String(s.tool || ''));
            const r = rackTags[0];

            if (tools.some((t) => t.includes('prepare_stock_transaction'))) {
                setOfficeStatus('is-busy', 'Draft Transaksi Siap', 'Staf Logistik menunggu konfirmasi Anda di panel chat');
                moveStaff('logistics', r.staffX, r.staffZ, 'Tunggu konfirmasi', true);
                moveStaff('manager', staff.manager.homeX, staff.manager.homeZ, 'Silakan konfirmasi', false);
            } else if (tools.some((t) => t.includes('restock') || t.includes('stock_summary'))) {
                setOfficeStatus('is-busy', 'Staf Stok Memeriksa Rak', 'Data stok dan rekomendasi restock diperiksa');
                moveStaff('restock', r.staffX, r.staffZ, 'Cek rak gudang', true);
                flashRack(r);
                moveStaff('manager', staff.manager.homeX, staff.manager.homeZ, 'Laporan siap', false);
            } else if (tools.some((t) => t.includes('transaction') || t.includes('stock_card'))) {
                setOfficeStatus('is-busy', 'Staf Audit Memeriksa Ledger', 'Riwayat transaksi sedang ditinjau');
                moveStaff('audit', -2.8, 2.2, 'Audit transaksi', true);
                moveStaff('manager', staff.manager.homeX, staff.manager.homeZ, 'Data ditemukan', false);
            } else {
                moveStaff('manager', staff.manager.homeX, staff.manager.homeZ, 'Selesai menjawab', false);
            }
            scheduleReset(4500);
            return;
        }

        if (d.type === 'confirm:success') {
            if (resetTimer) clearTimeout(resetTimer);
            const meta = d.action_meta || {};
            const wid = meta.warehouse_id || null;
            const r = getRack(wid);

            if (d.action_type === 'stock_transaction') {
                const isOut = meta.tx_type === 'out';
                setOfficeStatus('is-busy', isOut ? 'Barang Keluar Gudang' : 'Barang Masuk Gudang', d.message || 'Staf Logistik memindahkan box produk...');
                moveStaff('logistics', r.staffX, r.staffZ, isOut ? 'Keluarkan box!' : 'Masukkan box!', true);
                animateBox(isOut ? 'out' : 'in', wid);
                scheduleReset(4500);
            } else if (d.action_type === 'restock_plan') {
                setOfficeStatus('is-busy', 'Pesanan Pembelian Dibuat', 'Staf Logistik & Staf Stok menyiapkan PO');
                moveStaff('logistics', -3.2, 3.2, 'PO diterbitkan!', true);
                moveStaff('restock', -4.8, 3.2, 'Restock tercatat', false);
                scheduleReset(4200);
            } else {
                setOfficeStatus('is-busy', 'Perubahan Disimpan', d.message || 'Tim agen telah memperbarui data.');
                moveStaff('manager', staff.manager.homeX, staff.manager.homeZ, 'Tersimpan!', false);
                scheduleReset(3400);
            }
        }
    });

    // Resize observer
    function handleResize() {
        const w = wrap.clientWidth;
        const h = Math.max(1, wrap.clientHeight);
        camera.aspect = w / h;
        camera.updateProjectionMatrix();
        renderer.setSize(w, h, false);
    }
    window.addEventListener('resize', handleResize);

    const projVec = new THREE.Vector3();
    function projectToOverlay(worldVec, el) {
        if (!el) return;
        projVec.copy(worldVec).project(camera);
        if (projVec.z > 1) {
            el.style.display = 'none';
            return;
        }
        el.style.display = '';
        const x = (projVec.x * 0.5 + 0.5) * wrap.clientWidth;
        const y = (-projVec.y * 0.5 + 0.5) * wrap.clientHeight;
        el.style.left = x.toFixed(1) + 'px';
        el.style.top = y.toFixed(1) + 'px';
    }

    // Animation loop
    function animate(now) {
        requestAnimationFrame(animate);
        const t = now * 0.001;

        Object.values(staff).forEach((s) => {
            const dx = s.targetX - s.group.position.x;
            const dz = s.targetZ - s.group.position.z;
            const dist = Math.hypot(dx, dz);

            if (dist > 0.03) {
                s.group.position.x += dx * 0.08;
                s.group.position.z += dz * 0.08;
                s.group.position.y = Math.abs(Math.sin(t * 10 + s.phase)) * 0.14;
                s.group.rotation.y = Math.atan2(dx, dz);
            } else {
                s.group.position.y = s.talking
                    ? Math.abs(Math.sin(t * 8 + s.phase)) * 0.1
                    : Math.sin(t * 2.2 + s.phase) * 0.03;
            }

            projectToOverlay(new THREE.Vector3(s.group.position.x, s.group.position.y + 1.95, s.group.position.z), s.labelEl);
        });

        rackTags.forEach((r) => {
            const active = now < r.flashUntil;
            r.highlight.material.opacity = active ? 0.35 + Math.sin(t * 10) * 0.15 : 0;
            if (r.tagEl) {
                r.tagEl.classList.toggle('is-active', active);
                projectToOverlay(r.anchor, r.tagEl);
            }
        });

        if (boxAnim) {
            const p = Math.min(1, (now - boxAnim.startTime) / boxAnim.duration);
            movingBox.position.lerpVectors(boxAnim.start, boxAnim.end, p);
            movingBox.position.y += Math.sin(p * Math.PI) * 1.4;
            movingBox.rotation.y = p * Math.PI;
            if (p >= 1) {
                flashRack(boxAnim.rack);
                boxAnim = null;
                setTimeout(() => { movingBox.visible = false; }, 650);
            }
        }

        controls.update();
        renderer.render(scene, camera);
    }

    requestAnimationFrame(animate);
})();
