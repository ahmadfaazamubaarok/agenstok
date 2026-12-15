import * as THREE from 'three';
import { OrbitControls } from '/assets/vendor/three/OrbitControls.js';

/**
 * Markas Agen AI 3D.
 * Kantor (manajer, staf stok, staf audit, ruang rapat) dan gudang (rak sesuai stok asli,
 * forklift logistik). Bereaksi terhadap chat, persetujuan draft, rapat agen, dan rencana kerja bertahap.
 * Semua model dibuat dari bentuk dasar Three.js (tanpa unduhan model).
 */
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

    // Kontrol panel chat samping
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

    const reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const lowPower = window.innerWidth < 768 || (navigator.hardwareConcurrency || 8) <= 4;

    function setOfficeStatus(mode, title, sub) {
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
    warehouses = warehouses.slice(0, 4);

    const pendingCounts = {
        restock: parseInt(office.getAttribute('data-pending-restock') || '0', 10) || 0,
        anomaly: parseInt(office.getAttribute('data-pending-anomaly') || '0', 10) || 0,
        dead: parseInt(office.getAttribute('data-pending-dead') || '0', 10) || 0
    };

    // ------------------------------------------------------------------
    // Renderer, kamera, cahaya
    // ------------------------------------------------------------------
    let renderer;
    try {
        renderer = new THREE.WebGLRenderer({ canvas, antialias: !lowPower, alpha: true });
    } catch {
        if (fallbackEl) fallbackEl.hidden = false;
        return;
    }

    renderer.setPixelRatio(lowPower ? 1 : Math.min(window.devicePixelRatio || 1, 2));
    renderer.setSize(wrap.clientWidth, wrap.clientHeight, false);
    renderer.shadowMap.enabled = !lowPower;
    renderer.shadowMap.type = THREE.PCFSoftShadowMap;

    const scene = new THREE.Scene();

    const camera = new THREE.PerspectiveCamera(40, wrap.clientWidth / Math.max(1, wrap.clientHeight), 0.1, 120);
    const BASE_CAM_OFFSET = new THREE.Vector3(1.4, 14.5, 16.5);
    const DEFAULT_TARGET = new THREE.Vector3(0.2, 0.3, -0.3);

    function defaultCamPos() {
        // Layar sempit: mundurkan kamera agar seluruh ruangan tetap terlihat.
        const aspect = camera.aspect || 1.6;
        const factor = Math.min(2.6, Math.max(1, 1.75 / aspect));
        return DEFAULT_TARGET.clone().add(BASE_CAM_OFFSET.clone().multiplyScalar(factor));
    }

    camera.position.copy(defaultCamPos());

    const controls = new OrbitControls(camera, canvas);
    controls.target.copy(DEFAULT_TARGET);
    controls.enableDamping = true;
    controls.dampingFactor = 0.08;
    controls.maxPolarAngle = Math.PI / 2.2;
    controls.minDistance = 6;
    controls.maxDistance = 60;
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
        camTween = {
            fromPos: camera.position.clone(),
            toPos: pos.clone(),
            fromTarget: controls.target.clone(),
            toTarget: target.clone(),
            start: performance.now(),
            duration: ms || 1100
        };
    }

    function resetCamera(ms) {
        autoFocused = false;
        tweenCamera(defaultCamPos(), DEFAULT_TARGET, ms === undefined ? 1100 : ms);
    }

    // Fokus otomatis hanya jika pengguna tidak sedang memutar kamera sendiri.
    function focusOn(x, z) {
        if (performance.now() - lastUserMove < 8000) return;
        autoFocused = true;
        const target = new THREE.Vector3(x, 0.8, z);
        tweenCamera(target.clone().add(new THREE.Vector3(2.6, 7.5, 8.8)), target, 1200);
    }

    if (cameraBtn) {
        cameraBtn.addEventListener('click', () => {
            lastUserMove = -Infinity;
            resetCamera(900);
        });
    }

    scene.add(new THREE.HemisphereLight(0xf8fafc, 0x6b5b8c, 1.15));
    scene.add(new THREE.AmbientLight(0xffffff, 0.35));
    const sun = new THREE.DirectionalLight(0xfff4e0, 1.6);
    sun.position.set(-6, 18, 10);
    sun.castShadow = !lowPower;
    sun.shadow.mapSize.set(2048, 2048);
    sun.shadow.camera.left = -14;
    sun.shadow.camera.right = 14;
    sun.shadow.camera.top = 10;
    sun.shadow.camera.bottom = -10;
    sun.shadow.camera.near = 1;
    sun.shadow.camera.far = 50;
    sun.shadow.bias = -0.0006;
    sun.shadow.normalBias = 0.02;
    scene.add(sun);

    // ------------------------------------------------------------------
    // Pembantu geometri & material
    // ------------------------------------------------------------------
    const matCache = new Map();
    function mat(color, opts) {
        const key = color + JSON.stringify(opts || {});
        if (!matCache.has(key)) {
            matCache.set(key, new THREE.MeshStandardMaterial(Object.assign({ color, roughness: 0.75, metalness: 0.02 }, opts || {})));
        }
        return matCache.get(key);
    }

    function addMesh(geo, material, x, y, z, parent, shadow) {
        const m = new THREE.Mesh(geo, material);
        m.position.set(x, y, z);
        if (shadow !== false) {
            m.castShadow = true;
            m.receiveShadow = true;
        }
        (parent || scene).add(m);
        return m;
    }

    function box(w, h, d, material, x, y, z, parent, shadow) {
        return addMesh(new THREE.BoxGeometry(w, h, d), material, x, y, z, parent, shadow);
    }

    function cyl(rt, rb, h, seg, material, x, y, z, parent, shadow) {
        return addMesh(new THREE.CylinderGeometry(rt, rb, h, seg || 16), material, x, y, z, parent, shadow);
    }

    function canvasTexture(w, h, draw, repeatX, repeatY) {
        const c = document.createElement('canvas');
        c.width = w;
        c.height = h;
        draw(c.getContext('2d'), w, h);
        const tex = new THREE.CanvasTexture(c);
        tex.colorSpace = THREE.SRGBColorSpace;
        tex.anisotropy = 4;
        if (repeatX || repeatY) {
            tex.wrapS = THREE.RepeatWrapping;
            tex.wrapT = THREE.RepeatWrapping;
            tex.repeat.set(repeatX || 1, repeatY || 1);
        }
        return { tex, canvas: c };
    }

    // Angka acak yang stabil agar tampilan tidak berubah tiap dimuat.
    let seed = 7;
    function rand() {
        seed = (seed * 16807) % 2147483647;
        return (seed - 1) / 2147483646;
    }

    // ------------------------------------------------------------------
    // Lantai & dinding
    // ------------------------------------------------------------------
    const ROOM = { minX: -11, maxX: 11, minZ: -7, maxZ: 7, splitX: 2.2 };

    box(22.4, 0.3, 14.4, mat(0x2a2140), 0, -0.16, 0, scene, false).receiveShadow = true;

    const wood = canvasTexture(512, 512, (g, w, h) => {
        const tones = ['#d9b98c', '#d2b083', '#e0c49a', '#cfa877', '#dcbd90'];
        const plankH = h / 8;
        for (let row = 0; row < 8; row++) {
            let x = -((row * 97) % 180);
            while (x < w) {
                const len = 150 + rand() * 140;
                g.fillStyle = tones[Math.floor(rand() * tones.length)];
                g.fillRect(x, row * plankH, len, plankH);
                g.strokeStyle = 'rgba(90,60,30,0.25)';
                g.lineWidth = 2;
                g.strokeRect(x + 1, row * plankH + 1, len - 2, plankH - 2);
                for (let k = 0; k < 4; k++) {
                    g.strokeStyle = 'rgba(120,80,40,0.10)';
                    g.beginPath();
                    const yy = row * plankH + 6 + rand() * (plankH - 12);
                    g.moveTo(x + 6, yy);
                    g.lineTo(x + len - 6, yy + (rand() - 0.5) * 4);
                    g.stroke();
                }
                x += len;
            }
        }
    }, 3, 2);
    const officeFloor = new THREE.Mesh(new THREE.PlaneGeometry(ROOM.splitX - ROOM.minX, 14), new THREE.MeshStandardMaterial({ map: wood.tex, roughness: 0.65 }));
    officeFloor.rotation.x = -Math.PI / 2;
    officeFloor.position.set((ROOM.minX + ROOM.splitX) / 2, 0.001, 0);
    officeFloor.receiveShadow = true;
    scene.add(officeFloor);

    const concrete = canvasTexture(512, 512, (g, w, h) => {
        g.fillStyle = '#c9ced6';
        g.fillRect(0, 0, w, h);
        for (let i = 0; i < 2600; i++) {
            const v = 170 + Math.floor(rand() * 50);
            g.fillStyle = 'rgba(' + v + ',' + v + ',' + (v + 6) + ',0.35)';
            g.fillRect(rand() * w, rand() * h, 2, 2);
        }
        g.strokeStyle = 'rgba(100,110,125,0.35)';
        g.lineWidth = 2;
        for (let i = 0; i <= 4; i++) {
            g.beginPath(); g.moveTo(i * w / 4, 0); g.lineTo(i * w / 4, h); g.stroke();
            g.beginPath(); g.moveTo(0, i * h / 4); g.lineTo(w, i * h / 4); g.stroke();
        }
    }, 2, 3);
    const whFloor = new THREE.Mesh(new THREE.PlaneGeometry(ROOM.maxX - ROOM.splitX, 14), new THREE.MeshStandardMaterial({ map: concrete.tex, roughness: 0.9 }));
    whFloor.rotation.x = -Math.PI / 2;
    whFloor.position.set((ROOM.maxX + ROOM.splitX) / 2, 0.002, 0);
    whFloor.receiveShadow = true;
    scene.add(whFloor);

    // Dinding belakang (kantor & gudang) dan dinding kiri.
    const wallH = 2.6;
    box(ROOM.splitX - ROOM.minX, wallH, 0.2, mat(0xf3effb), (ROOM.minX + ROOM.splitX) / 2, wallH / 2, ROOM.minZ - 0.1);
    box(ROOM.maxX - ROOM.splitX, wallH, 0.2, mat(0xdde3ea), (ROOM.maxX + ROOM.splitX) / 2, wallH / 2, ROOM.minZ - 0.1);
    box(0.2, wallH, 14.4, mat(0xebe6f6), ROOM.minX - 0.1, wallH / 2, 0);
    // List dinding & garis atas
    box(ROOM.splitX - ROOM.minX, 0.14, 0.04, mat(0x6a5fc1), (ROOM.minX + ROOM.splitX) / 2, 0.07, ROOM.minZ + 0.02, scene, false);
    box(0.04, 0.14, 14, mat(0x6a5fc1), ROOM.minX + 0.02, 0.07, 0, scene, false);
    box(22.2, 0.08, 0.26, mat(0x1f1633), 0, wallH, ROOM.minZ - 0.1, scene, false);
    box(0.26, 0.08, 14.4, mat(0x1f1633), ROOM.minX - 0.1, wallH, 0, scene, false);

    // Jendela kantor
    const glassMat = new THREE.MeshStandardMaterial({ color: 0xbfe3ff, emissive: 0x9fd3ff, emissiveIntensity: 0.55, roughness: 0.15, metalness: 0.1 });
    [-9.4, -6.2, -0.6].forEach((wx) => {
        box(1.7, 1.2, 0.06, mat(0x1f1633), wx, 1.5, ROOM.minZ + 0.02, scene, false);
        box(1.55, 1.05, 0.04, glassMat, wx, 1.5, ROOM.minZ + 0.05, scene, false);
        box(0.05, 1.05, 0.05, mat(0x1f1633), wx, 1.5, ROOM.minZ + 0.07, scene, false);
        box(1.8, 0.06, 0.18, mat(0xffffff), wx, 0.88, ROOM.minZ + 0.1, scene, false);
    });

    // Pintu kantor di dinding kiri
    box(0.06, 2.0, 1.1, mat(0x7c5a3a), ROOM.minX + 0.03, 1.0, 1.4);
    cyl(0.04, 0.04, 0.08, 8, mat(0xe5e7eb, { metalness: 0.6, roughness: 0.3 }), ROOM.minX + 0.09, 1.0, 1.8).rotation.z = Math.PI / 2;

    // Partisi kaca antara kantor dan gudang (dengan celah pintu)
    const partitionGlass = new THREE.MeshStandardMaterial({ color: 0xc7d2fe, transparent: true, opacity: 0.28, roughness: 0.1, metalness: 0.1 });
    [[-7, -1.4], [1.4, 7]].forEach(([z0, z1]) => {
        const len = z1 - z0;
        const cz = (z0 + z1) / 2;
        box(0.08, 1.15, len, partitionGlass, ROOM.splitX, 0.58, cz, scene, false);
        box(0.12, 0.08, len, mat(0x1f1633), ROOM.splitX, 1.18, cz, scene, false);
        box(0.12, 0.08, len, mat(0x1f1633), ROOM.splitX, 0.04, cz, scene, false);
    });

    // Jam dinding
    const clock = new THREE.Group();
    cyl(0.36, 0.36, 0.05, 32, mat(0xffffff), 0, 0, 0, clock, false).rotation.x = Math.PI / 2;
    const rim = new THREE.Mesh(new THREE.TorusGeometry(0.36, 0.03, 8, 32), mat(0x1f1633));
    clock.add(rim);
    const hourHand = box(0.035, 0.18, 0.02, mat(0x1f1633), 0, 0.08, 0.04, clock, false);
    const minuteHand = box(0.025, 0.27, 0.02, mat(0x6a5fc1), 0, 0.12, 0.05, clock, false);
    hourHand.geometry.translate(0, 0.09, 0); hourHand.position.y = 0;
    minuteHand.geometry.translate(0, 0.13, 0); minuteHand.position.y = 0;
    clock.position.set(1.3, 1.95, ROOM.minZ + 0.06);
    scene.add(clock);

    // ------------------------------------------------------------------
    // Perabot kantor
    // ------------------------------------------------------------------
    function addPlant(x, z, scale) {
        const g = new THREE.Group();
        cyl(0.22, 0.17, 0.42, 14, mat(0xf8fafc), 0, 0.21, 0, g);
        cyl(0.2, 0.2, 0.04, 14, mat(0x5b4636), 0, 0.41, 0, g, false);
        const leaf = mat(0x4d9b4a, { roughness: 0.85 });
        const leaf2 = mat(0x65b35a, { roughness: 0.85 });
        [[0, 0.78, 0, 0.3], [0.16, 0.66, 0.08, 0.22], [-0.15, 0.68, -0.06, 0.24], [0.04, 0.98, -0.05, 0.2]].forEach(([lx, ly, lz, r], i) => {
            addMesh(new THREE.IcosahedronGeometry(r, 0), i % 2 ? leaf2 : leaf, lx, ly, lz, g);
        });
        g.position.set(x, 0, z);
        g.scale.setScalar(scale || 1);
        scene.add(g);
    }

    function addChair(x, z, rotY, color) {
        const g = new THREE.Group();
        const seatMat = mat(color || 0x2d2545);
        box(0.5, 0.08, 0.5, seatMat, 0, 0.48, 0, g);
        box(0.5, 0.55, 0.07, seatMat, 0, 0.8, -0.24, g);
        cyl(0.03, 0.03, 0.4, 8, mat(0x94a3b8, { metalness: 0.6, roughness: 0.3 }), 0, 0.26, 0, g);
        for (let i = 0; i < 5; i++) {
            const a = (i / 5) * Math.PI * 2;
            const leg = box(0.28, 0.03, 0.04, mat(0x334155), Math.cos(a) * 0.13, 0.05, Math.sin(a) * 0.13, g);
            leg.rotation.y = -a;
        }
        g.position.set(x, 0, z);
        g.rotation.y = rotY || 0;
        scene.add(g);
        return g;
    }

    const screens = [];
    function addDesk(x, z, opts) {
        const o = Object.assign({ w: 1.9, d: 0.9, rotY: 0, screen: 0x6a5fc1, laptop: false }, opts || {});
        const g = new THREE.Group();
        box(o.w, 0.07, o.d, mat(0xf5f1ea, { roughness: 0.5 }), 0, 0.76, 0, g);
        const legMat = mat(0x1f1633);
        [[-1, -1], [1, -1], [-1, 1], [1, 1]].forEach(([sx, sz]) => {
            box(0.06, 0.74, 0.06, legMat, sx * (o.w / 2 - 0.08), 0.37, sz * (o.d / 2 - 0.08), g);
        });
        box(o.w - 0.2, 0.32, 0.03, mat(0xe7e2f3), 0, 0.55, -o.d / 2 + 0.06, g);

        const screenMat = new THREE.MeshStandardMaterial({ color: 0x0f172a, emissive: o.screen, emissiveIntensity: 0.55, roughness: 0.3 });
        screens.push(screenMat);
        if (o.laptop) {
            box(0.55, 0.03, 0.38, mat(0xcbd5e1, { metalness: 0.5, roughness: 0.35 }), 0, 0.81, 0.05, g);
            const lid = new THREE.Group();
            box(0.55, 0.36, 0.025, mat(0xcbd5e1, { metalness: 0.5, roughness: 0.35 }), 0, 0.18, 0, lid);
            box(0.5, 0.31, 0.01, screenMat, 0, 0.18, 0.016, lid, false);
            lid.position.set(0, 0.82, -0.14);
            lid.rotation.x = -0.22;
            g.add(lid);
        } else {
            box(0.78, 0.46, 0.05, mat(0x111827), 0, 1.13, -o.d / 2 + 0.22, g);
            box(0.72, 0.4, 0.01, screenMat, 0, 1.13, -o.d / 2 + 0.25, g, false);
            box(0.06, 0.24, 0.06, mat(0x111827), 0, 0.9, -o.d / 2 + 0.2, g);
            box(0.3, 0.02, 0.2, mat(0x111827), 0, 0.8, -o.d / 2 + 0.2, g);
            box(0.55, 0.025, 0.18, mat(0xe5e7eb), 0, 0.805, 0.08, g);
            box(0.08, 0.025, 0.12, mat(0xe5e7eb), 0.42, 0.805, 0.1, g);
        }
        // Mug & kertas
        cyl(0.05, 0.045, 0.11, 12, mat(o.screen), o.w / 2 - 0.25, 0.85, 0.15, g);
        box(0.3, 0.01, 0.22, mat(0xffffff), -o.w / 2 + 0.3, 0.8, 0.1, g, false).rotation.y = 0.2;

        g.position.set(x, 0, z);
        g.rotation.y = o.rotY;
        scene.add(g);
        return g;
    }

    function addBookshelf(x, z, rotY) {
        const g = new THREE.Group();
        const frame = mat(0x6b4f3a);
        box(1.7, 0.05, 0.42, frame, 0, 0.02, 0, g);
        box(1.7, 0.05, 0.42, frame, 0, 1.95, 0, g);
        box(0.05, 1.95, 0.42, frame, -0.83, 0.98, 0, g);
        box(0.05, 1.95, 0.42, frame, 0.83, 0.98, 0, g);
        box(1.7, 1.95, 0.03, mat(0x5a4130), 0, 0.98, -0.2, g, false);
        const bookColors = [0x6a5fc1, 0xfa7faa, 0xc2ef4e, 0x0284c7, 0xf59e0b, 0x1f1633, 0x14b8a6];
        [0.5, 0.98, 1.46].forEach((sy, li) => {
            box(1.6, 0.04, 0.4, frame, 0, sy - 0.04, 0, g);
            let bx = -0.74;
            while (bx < 0.7) {
                const bw = 0.06 + rand() * 0.06;
                const bh = 0.26 + rand() * 0.12;
                if (rand() > 0.12) {
                    const b = box(bw, bh, 0.28, mat(bookColors[Math.floor(rand() * bookColors.length)]), bx + bw / 2, sy - 0.02 + bh / 2, 0.02, g);
                    if (rand() > 0.85) b.rotation.z = 0.18;
                }
                bx += bw + 0.01;
            }
            if (li === 1) cyl(0.1, 0.12, 0.18, 10, mat(0x4d9b4a), 0.55, sy + 0.08, 0.02, g);
        });
        g.position.set(x, 0, z);
        g.rotation.y = rotY || 0;
        scene.add(g);
    }

    // Area manajer
    box(4.2, 0.02, 3.0, mat(0xe9e4ff, { roughness: 0.95 }), -8.0, 0.012, -4.9, scene, false).receiveShadow = true;
    addDesk(-8.0, -5.3, { w: 2.2, d: 1.0, screen: 0x6a5fc1, laptop: true });
    addChair(-8.0, -4.45, Math.PI, 0x422082);
    addBookshelf(ROOM.minX + 0.25, -4.6, Math.PI / 2);
    addPlant(-10.3, -6.4, 1.15);
    // Lampu meja manajer
    const lampG = new THREE.Group();
    cyl(0.1, 0.12, 0.03, 12, mat(0x1f1633), 0, 0.81, 0, lampG);
    box(0.03, 0.4, 0.03, mat(0x1f1633), 0, 1.0, 0, lampG);
    cyl(0.06, 0.14, 0.14, 12, new THREE.MeshStandardMaterial({ color: 0xc2ef4e, emissive: 0xc2ef4e, emissiveIntensity: 0.4 }), 0, 1.2, 0.05, lampG);
    lampG.position.set(-8.85, 0, -5.45);
    scene.add(lampG);

    // Papan rapat (whiteboard) dengan isi asli: usulan menunggu & rencana kerja yang berjalan.
    const board = canvasTexture(768, 448, () => {});
    const boardMesh = new THREE.Mesh(new THREE.PlaneGeometry(2.7, 1.575), new THREE.MeshStandardMaterial({ map: board.tex, roughness: 0.5, emissive: 0xffffff, emissiveIntensity: 0.12, emissiveMap: board.tex }));
    boardMesh.position.set(-3.4, 1.42, ROOM.minZ + 0.06);
    scene.add(boardMesh);
    box(2.84, 1.7, 0.05, mat(0x9ca3af, { metalness: 0.4, roughness: 0.4 }), -3.4, 1.42, ROOM.minZ + 0.02, scene, false);
    box(2.6, 0.05, 0.12, mat(0x9ca3af), -3.4, 0.6, ROOM.minZ + 0.08, scene, false);
    [0xdb2777, 0x0284c7, 0x16a34a].forEach((c, i) => box(0.12, 0.03, 0.03, mat(c), -4.3 + i * 0.18, 0.64, ROOM.minZ + 0.1, scene, false));

    let planState = null;

    function wrapText(g, text, maxWidth) {
        const words = String(text || '').split(/\s+/);
        const lines = [];
        let line = '';
        words.forEach((wd) => {
            const test = line ? line + ' ' + wd : wd;
            if (g.measureText(test).width > maxWidth && line) {
                lines.push(line);
                line = wd;
            } else {
                line = test;
            }
        });
        if (line) lines.push(line);
        return lines;
    }

    function drawBoard() {
        const g = board.canvas.getContext('2d');
        const w = board.canvas.width;
        const h = board.canvas.height;
        g.fillStyle = '#fbfbfd';
        g.fillRect(0, 0, w, h);
        g.fillStyle = '#1f1633';
        g.fillRect(0, 0, w, 64);
        g.fillStyle = '#c2ef4e';
        g.font = 'bold 30px "Space Grotesk", Rubik, sans-serif';
        g.fillText(planState ? 'RENCANA KERJA AGEN' : 'PAPAN RAPAT AGEN', 24, 43);
        g.fillStyle = '#ffffff';
        g.font = '22px Rubik, sans-serif';
        const now = new Date();
        const stamp = now.toLocaleDateString('id-ID', { day: 'numeric', month: 'short' });
        g.textAlign = 'right';
        g.fillText(stamp, w - 24, 42);
        g.textAlign = 'left';

        if (planState && Array.isArray(planState.steps)) {
            g.fillStyle = '#422082';
            g.font = 'bold 26px Rubik, sans-serif';
            const goalLines = wrapText(g, planState.goal, w - 48).slice(0, 2);
            goalLines.forEach((ln, i) => g.fillText(ln, 24, 104 + i * 30));
            let y = 104 + goalLines.length * 30 + 18;
            g.font = '24px Rubik, sans-serif';
            planState.steps.slice(0, 6).forEach((st, i) => {
                const icon = { done: '✔', running: '▶', awaiting_approval: '⏸', skipped: '–', error: '✖' }[st.status] || '○';
                const color = { done: '#16a34a', running: '#6a5fc1', awaiting_approval: '#d97706', skipped: '#94a3b8', error: '#dc2626' }[st.status] || '#475569';
                g.fillStyle = color;
                g.font = 'bold 24px Rubik, sans-serif';
                g.fillText(icon, 28, y);
                g.fillStyle = st.status === 'skipped' ? '#94a3b8' : '#1f1633';
                g.font = (st.status === 'running' ? 'bold ' : '') + '23px Rubik, sans-serif';
                const title = (i + 1) + '. ' + st.title;
                g.fillText(title.length > 46 ? title.slice(0, 45) + '…' : title, 64, y);
                y += 38;
            });
        } else {
            const rows = [
                ['Usulan restock', pendingCounts.restock, '#65a30d'],
                ['Anomali stok', pendingCounts.anomaly, '#db2777'],
                ['Stok tidak bergerak', pendingCounts.dead, '#0284c7']
            ];
            rows.forEach(([label, val, color], i) => {
                const y = 120 + i * 78;
                g.fillStyle = color;
                g.beginPath();
                g.arc(46, y - 10, 14, 0, Math.PI * 2);
                g.fill();
                g.fillStyle = '#1f1633';
                g.font = '28px Rubik, sans-serif';
                g.fillText(label, 76, y);
                g.font = 'bold 40px "Space Grotesk", Rubik, sans-serif';
                g.textAlign = 'right';
                g.fillText(String(val), w - 40, y + 2);
                g.textAlign = 'left';
                g.strokeStyle = 'rgba(31,22,51,0.08)';
                g.beginPath(); g.moveTo(24, y + 26); g.lineTo(w - 24, y + 26); g.stroke();
            });
            g.fillStyle = '#5a546b';
            g.font = 'italic 22px Rubik, sans-serif';
            const total = pendingCounts.restock + pendingCounts.anomaly + pendingCounts.dead;
            g.fillText(total > 0 ? total + ' usulan menunggu keputusan Anda' : 'Semua usulan sudah diputuskan', 24, h - 28);
        }
        board.tex.needsUpdate = true;
    }
    drawBoard();

    // Area rapat
    const MEET = { x: -3.4, z: 0.4 };
    const rug = new THREE.Mesh(new THREE.CircleGeometry(2.4, 48), mat(0xe7f8c4, { roughness: 0.95 }));
    rug.rotation.x = -Math.PI / 2;
    rug.position.set(MEET.x, 0.014, MEET.z);
    rug.receiveShadow = true;
    scene.add(rug);
    const rugEdge = new THREE.Mesh(new THREE.RingGeometry(2.3, 2.4, 48), mat(0x9bc93a));
    rugEdge.rotation.x = -Math.PI / 2;
    rugEdge.position.set(MEET.x, 0.016, MEET.z);
    scene.add(rugEdge);
    cyl(1.2, 1.2, 0.08, 40, mat(0xfafafa, { roughness: 0.35 }), MEET.x, 0.78, MEET.z);
    cyl(1.22, 1.22, 0.04, 40, mat(0xc2ef4e), MEET.x, 0.73, MEET.z);
    cyl(0.12, 0.12, 0.72, 12, mat(0x1f1633), MEET.x, 0.38, MEET.z);
    cyl(0.5, 0.55, 0.04, 20, mat(0x1f1633), MEET.x, 0.02, MEET.z);
    // Laptop & dokumen di meja rapat
    box(0.4, 0.02, 0.3, mat(0xcbd5e1, { metalness: 0.5 }), MEET.x + 0.3, 0.83, MEET.z - 0.2).rotation.y = 0.5;
    box(0.32, 0.01, 0.24, mat(0xffffff), MEET.x - 0.4, 0.83, MEET.z + 0.25, scene, false).rotation.y = -0.3;
    const MEETING_SEATS = [];
    for (let i = 0; i < 4; i++) {
        const a = i * Math.PI / 2 + Math.PI / 4;
        const cx = MEET.x + Math.sin(a) * 1.75;
        const cz = MEET.z + Math.cos(a) * 1.75;
        addChair(cx, cz, a + Math.PI, 0x6a5fc1);
        MEETING_SEATS.push([MEET.x + Math.sin(a) * 2.05, MEET.z + Math.cos(a) * 2.05]);
    }

    // Meja staf kantor
    addDesk(-8.6, 3.4, { screen: 0x65a30d });
    addChair(-8.6, 4.3, Math.PI, 0x3f6212);
    addDesk(-5.6, 3.4, { screen: 0xdb2777 });
    addChair(-5.6, 4.3, Math.PI, 0x9d174d);
    box(3.8, 0.02, 2.3, mat(0xe0f2fe, { roughness: 0.95 }), -7.1, 0.012, 4.1, scene, false).receiveShadow = true;

    // Pojok kopi
    const coffee = new THREE.Group();
    box(1.6, 0.9, 0.6, mat(0x1f1633), 0, 0.45, 0, coffee);
    box(1.66, 0.05, 0.66, mat(0xf5f1ea), 0, 0.92, 0, coffee);
    box(0.4, 0.5, 0.35, mat(0x111827, { metalness: 0.4, roughness: 0.4 }), -0.4, 1.2, -0.05, coffee);
    box(0.3, 0.06, 0.05, new THREE.MeshStandardMaterial({ color: 0x111827, emissive: 0xc2ef4e, emissiveIntensity: 0.8 }), -0.4, 1.32, 0.13, coffee, false);
    [0.15, 0.32, 0.49].forEach((mx, i) => cyl(0.05, 0.045, 0.1, 10, mat([0xfa7faa, 0xffffff, 0x6a5fc1][i]), mx, 1.0, 0.1, coffee));
    cyl(0.16, 0.16, 0.42, 14, new THREE.MeshStandardMaterial({ color: 0x93c5fd, transparent: true, opacity: 0.7, roughness: 0.1 }), 0.55, 1.16, -0.08, coffee);
    coffee.position.set(-0.8, 0, 6.35);
    scene.add(coffee);
    addPlant(0.9, 6.4, 1);
    addPlant(1.5, -6.4, 1.25);
    addPlant(-10.4, 6.3, 1.1);

    // Lampu berdiri
    function addFloorLamp(x, z) {
        const g = new THREE.Group();
        cyl(0.22, 0.25, 0.04, 16, mat(0x1f1633), 0, 0.02, 0, g);
        cyl(0.025, 0.025, 1.7, 8, mat(0x1f1633), 0, 0.87, 0, g);
        cyl(0.18, 0.3, 0.32, 16, new THREE.MeshStandardMaterial({ color: 0xfff7d6, emissive: 0xffe8a3, emissiveIntensity: 0.7, roughness: 0.6 }), 0, 1.8, 0, g, false);
        g.position.set(x, 0, z);
        scene.add(g);
    }
    addFloorLamp(-10.4, -1.8);
    addFloorLamp(1.5, 2.2);

    // ------------------------------------------------------------------
    // Gudang: rak sesuai kondisi stok asli, area bongkar muat, forklift
    // ------------------------------------------------------------------
    const yellow = mat(0xfacc15, { roughness: 0.6 });
    function floorLine(x, z, w, d) {
        box(w, 0.012, d, yellow, x, 0.008, z, scene, false);
    }
    floorLine(6.6, -6.3, 8.4, 0.08);
    floorLine(6.6, 2.4, 8.4, 0.08);
    floorLine(2.6, -1.95, 0.08, 8.7);
    floorLine(10.6, -1.95, 0.08, 8.7);

    // Area bongkar muat bergaris
    const hatch = canvasTexture(256, 256, (g, w, h) => {
        g.fillStyle = '#1f1633';
        g.fillRect(0, 0, w, h);
        g.strokeStyle = '#facc15';
        g.lineWidth = 22;
        for (let i = -h; i < w + h; i += 56) {
            g.beginPath(); g.moveTo(i, 0); g.lineTo(i + h, h); g.stroke();
        }
    }, 2, 1);
    const dock = new THREE.Mesh(new THREE.PlaneGeometry(3.2, 1.6), new THREE.MeshStandardMaterial({ map: hatch.tex, roughness: 0.8, transparent: true, opacity: 0.85 }));
    dock.rotation.x = -Math.PI / 2;
    dock.position.set(8.9, 0.01, 6.0);
    scene.add(dock);

    const CARD = mat(0xc99a5b, { roughness: 0.85 });
    const CARD2 = mat(0xb9874a, { roughness: 0.85 });
    const TAPE = mat(0xe8d3a8, { roughness: 0.6 });
    function cardboardBox(parent, x, y, z, s) {
        const g = new THREE.Group();
        const k = s || 1;
        box(0.56 * k, 0.42 * k, 0.56 * k, rand() > 0.5 ? CARD : CARD2, 0, 0, 0, g);
        box(0.57 * k, 0.012, 0.1 * k, TAPE, 0, 0.212 * k, 0, g, false);
        box(0.2 * k, 0.12 * k, 0.005, mat(0xffffff), 0.12 * k, 0.02, 0.283 * k, g, false);
        g.position.set(x, y, z);
        parent.add(g);
        return g;
    }

    function addPallet(x, z, boxes) {
        const g = new THREE.Group();
        const pw = mat(0xa47b4f, { roughness: 0.9 });
        [-0.42, 0, 0.42].forEach((px) => box(0.14, 0.1, 1.0, pw, px, 0.05, 0, g));
        [-0.4, 0, 0.4].forEach((pz) => box(1.0, 0.04, 0.16, pw, 0, 0.12, pz, g));
        for (let i = 0; i < (boxes || 0); i++) {
            cardboardBox(g, i % 2 ? 0.24 : -0.24, 0.35 + Math.floor(i / 2) * 0.43, i % 4 < 2 ? -0.2 : 0.22, 0.85);
        }
        g.position.set(x, 0, z);
        scene.add(g);
        return g;
    }
    addPallet(7.8, 6.0, 4);
    addPallet(9.9, 6.1, 2);
    addPallet(4.0, -6.3, 3);

    // Pintu gulung gudang
    const shutter = canvasTexture(256, 256, (g, w, h) => {
        g.fillStyle = '#94a3b8';
        g.fillRect(0, 0, w, h);
        for (let y = 0; y < h; y += 16) {
            g.fillStyle = y % 32 ? '#a3b1c2' : '#8695a8';
            g.fillRect(0, y, w, 10);
        }
    });
    box(2.8, 2.2, 0.06, new THREE.MeshStandardMaterial({ map: shutter.tex, roughness: 0.6, metalness: 0.3 }), 8.9, 1.1, ROOM.minZ + 0.03, scene, false);
    box(3.0, 0.2, 0.2, yellow, 8.9, 2.3, ROOM.minZ + 0.05, scene, false);

    // Meja logistik di gudang
    addDesk(4.1, 5.2, { screen: 0x0284c7, w: 1.6 });
    addChair(4.1, 6.05, Math.PI, 0x075985);

    const SLOTS = [];
    [0.13, 0.96, 1.79].forEach((sy) => {
        [-0.99, -0.33, 0.33, 0.99].forEach((sx) => SLOTS.push([sx, sy + 0.25]));
    });

    const RACK_POS = [[4.7, -4.3], [8.5, -4.3], [4.7, -0.4], [8.5, -0.4]];
    const rackMap = new Map();
    const rackTags = [];

    warehouses.forEach((wh, idx) => {
        const [rx, rz] = RACK_POS[idx];
        const g = new THREE.Group();
        const post = mat(0x1d4ed8, { roughness: 0.5, metalness: 0.3 });
        const beam = mat(0xf97316, { roughness: 0.5, metalness: 0.3 });
        [[-1.4, -0.42], [1.4, -0.42], [-1.4, 0.42], [1.4, 0.42]].forEach(([px, pz]) => box(0.09, 2.6, 0.09, post, px, 1.3, pz, g));
        [0.1, 0.93, 1.76].forEach((sy) => {
            box(2.9, 0.07, 0.07, beam, 0, sy, 0.42, g);
            box(2.9, 0.07, 0.07, beam, 0, sy, -0.42, g);
            box(2.8, 0.03, 0.84, mat(0xcbd5e1, { metalness: 0.2 }), 0, sy + 0.03, 0, g);
        });
        box(2.9, 0.07, 0.07, beam, 0, 2.58, 0.42, g);
        box(2.9, 0.07, 0.07, beam, 0, 2.58, -0.42, g);
        // Silang penguat samping
        [-1.4, 1.4].forEach((px) => {
            const brace = box(0.03, 1.2, 0.03, post, px, 1.3, 0, g, false);
            brace.rotation.x = 0.6;
        });

        // Isi rak mengikuti kondisi stok asli: makin banyak produk habis/menipis, makin kosong.
        const total = Math.max(0, parseInt(wh.total || 0, 10));
        const outN = Math.max(0, parseInt(wh.out || 0, 10));
        const lowN = Math.max(0, parseInt(wh.low || 0, 10));
        const health = total > 0 ? Math.max(0, (total - outN - lowN * 0.5) / total) : 0.6;
        const boxCount = Math.round(health * SLOTS.length);
        const boxes = [];
        // Isi dari rak bawah ke atas.
        SLOTS.map((_, i) => i).slice(0, boxCount).forEach((si) => {
            const [sx, sy] = SLOTS[si];
            boxes.push({ slot: si, mesh: cardboardBox(g, sx, sy, 0) });
        });

        // Lampu status di atas rak
        const beaconColor = outN > 0 ? 0xef4444 : (lowN > 0 ? 0xf59e0b : 0x22c55e);
        const beaconMat = new THREE.MeshStandardMaterial({ color: beaconColor, emissive: beaconColor, emissiveIntensity: 0.9 });
        cyl(0.09, 0.11, 0.08, 12, mat(0x1f1633), 1.25, 2.66, 0, g);
        const beacon = addMesh(new THREE.SphereGeometry(0.11, 14, 10, 0, Math.PI * 2, 0, Math.PI / 2), beaconMat, 1.25, 2.7, 0, g, false);

        // Sorotan lantai saat rak diperiksa
        const highlight = new THREE.Mesh(
            new THREE.PlaneGeometry(3.4, 1.8),
            new THREE.MeshBasicMaterial({ color: 0xc2ef4e, transparent: true, opacity: 0, depthWrite: false })
        );
        highlight.rotation.x = -Math.PI / 2;
        highlight.position.set(0, 0.02, 0.35);
        g.add(highlight);

        g.position.set(rx, 0, rz);
        scene.add(g);

        let tagEl = null;
        if (labelsLayer) {
            tagEl = document.createElement('div');
            tagEl.className = 'stoq-office-rack-tag' + (outN > 0 ? ' is-alert' : (lowN > 0 ? ' is-warn' : ''));
            const health = outN > 0 ? outN + ' habis' : (lowN > 0 ? lowN + ' menipis' : 'aman');
            const codeEl = document.createElement('b');
            codeEl.textContent = wh.code || 'GDG';
            const nameEl = document.createElement('span');
            nameEl.className = 'stoq-office-rack-tag-name';
            nameEl.textContent = ' · ' + (wh.name || 'Gudang');
            tagEl.append(codeEl, nameEl, document.createTextNode(' · ' + health));
            tagEl.title = (wh.name || 'Gudang') + ': ' + health;
            labelsLayer.appendChild(tagEl);
        }

        const info = {
            id: wh.id,
            name: String(wh.name || ''),
            code: String(wh.code || ''),
            rx,
            rz,
            group: g,
            staffX: rx,
            staffZ: rz + 1.35,
            frontX: rx,
            frontZ: rz + 1.55,
            boxes,
            highlight,
            beacon,
            beaconMat,
            alert: outN > 0,
            tagEl,
            flashUntil: 0,
            anchor: new THREE.Vector3(rx, 3.05, rz)
        };
        rackMap.set(String(wh.id), info);
        rackTags.push(info);
    });

    function rackAddBox(rack) {
        const used = new Set(rack.boxes.map((b) => b.slot));
        const free = SLOTS.findIndex((_, i) => !used.has(i));
        if (free < 0) return null;
        const [sx, sy] = SLOTS[free];
        const mesh = cardboardBox(rack.group, sx, sy, 0);
        rack.boxes.push({ slot: free, mesh });
        return mesh;
    }

    function rackRemoveBox(rack) {
        const b = rack.boxes.pop();
        if (b) rack.group.remove(b.mesh);
    }

    // Forklift
    const forklift = new THREE.Group();
    const fkBody = mat(0xfacc15, { roughness: 0.45, metalness: 0.2 });
    const fkDark = mat(0x1f2937, { roughness: 0.6 });
    box(0.9, 0.42, 1.2, fkBody, 0, 0.42, -0.1, forklift);
    box(0.86, 0.36, 0.34, fkDark, 0, 0.5, -0.66, forklift);
    box(0.4, 0.08, 0.4, fkDark, 0, 0.7, -0.15, forklift);
    box(0.4, 0.4, 0.07, fkDark, 0, 0.92, -0.34, forklift);
    [[-0.4, 0.35], [0.4, 0.35], [-0.4, -0.55], [0.4, -0.55]].forEach(([px, pz]) => box(0.05, 1.1, 0.05, fkDark, px, 1.15, pz, forklift));
    box(0.9, 0.05, 1.0, fkDark, 0, 1.72, -0.1, forklift);
    const wheelMat = mat(0x111827, { roughness: 0.9 });
    [[-0.46, 0.25, 0.22], [0.46, 0.25, 0.22], [-0.46, -0.45, 0.18], [0.46, -0.45, 0.18]].forEach(([px, pz, r]) => {
        cyl(r, r, 0.16, 14, wheelMat, px, r, pz, forklift).rotation.z = Math.PI / 2;
    });
    box(0.06, 1.6, 0.06, fkDark, -0.3, 0.85, 0.55, forklift);
    box(0.06, 1.6, 0.06, fkDark, 0.3, 0.85, 0.55, forklift);
    const carriage = new THREE.Group();
    box(0.7, 0.3, 0.05, fkDark, 0, 0.2, 0, carriage);
    box(0.09, 0.03, 0.8, mat(0x9ca3af, { metalness: 0.6, roughness: 0.3 }), -0.2, 0.05, 0.4, carriage);
    box(0.09, 0.03, 0.8, mat(0x9ca3af, { metalness: 0.6, roughness: 0.3 }), 0.2, 0.05, 0.4, carriage);
    const carriedBox = cardboardBox(carriage, 0, 0.28, 0.45, 1);
    carriedBox.visible = false;
    carriage.position.set(0, 0.05, 0.6);
    forklift.add(carriage);
    const fkLight = new THREE.MeshStandardMaterial({ color: 0xf97316, emissive: 0xf97316, emissiveIntensity: 0.2 });
    addMesh(new THREE.SphereGeometry(0.07, 10, 8), fkLight, 0, 1.8, -0.4, forklift, false);
    const FK_HOME = { x: 9.7, z: 4.1 };
    forklift.position.set(FK_HOME.x, 0, FK_HOME.z);
    forklift.rotation.y = Math.PI;
    scene.add(forklift);

    const fk = { queue: [], busy: false, lift: 0.05, liftTarget: 0.05 };

    function forkliftGo(points) {
        fk.queue.push(...points);
        fk.busy = true;
    }

    // Kotak yang "terbang" dari garpu forklift ke rak (atau sebaliknya).
    const flyers = [];
    function flyBox(from, to, onDone) {
        const g = new THREE.Group();
        cardboardBox(g, 0, 0, 0, 1);
        g.position.copy(from);
        scene.add(g);
        flyers.push({ g, from: from.clone(), to: to.clone(), start: performance.now(), duration: reduceMotion ? 10 : 650, onDone });
    }

    // ------------------------------------------------------------------
    // Karakter staf
    // ------------------------------------------------------------------
    function createStaff(role, name, shirt, hair, skin, homeX, homeZ, homeRot, seatedAtHome, defaultBubble) {
        const group = new THREE.Group();
        const body = new THREE.Group();
        group.add(body);

        const shirtMat = mat(shirt, { roughness: 0.6 });
        const pantsMat = mat(0x2d2545, { roughness: 0.7 });
        const skinMat = mat(skin, { roughness: 0.6 });
        const hairMat = mat(hair, { roughness: 0.8 });
        const shoeMat = mat(0x111827);

        function limb(radius, length, material) {
            const pivot = new THREE.Group();
            const m = addMesh(new THREE.CapsuleGeometry(radius, length, 4, 10), material, 0, -length / 2 - radius * 0.4, 0, pivot);
            return { pivot, mesh: m };
        }

        const legL = limb(0.09, 0.42, pantsMat);
        const legR = limb(0.09, 0.42, pantsMat);
        legL.pivot.position.set(-0.12, 0.78, 0);
        legR.pivot.position.set(0.12, 0.78, 0);
        box(0.14, 0.08, 0.24, shoeMat, 0, -0.68, 0.05, legL.pivot);
        box(0.14, 0.08, 0.24, shoeMat, 0, -0.68, 0.05, legR.pivot);
        body.add(legL.pivot, legR.pivot);

        addMesh(new THREE.CapsuleGeometry(0.22, 0.4, 4, 14), shirtMat, 0, 1.1, 0, body);
        box(0.42, 0.12, 0.26, pantsMat, 0, 0.8, 0, body);
        // Kartu identitas berwarna peran
        box(0.1, 0.13, 0.01, mat(0xffffff), 0.1, 1.17, 0.22, body, false);
        box(0.1, 0.03, 0.012, mat(shirt), 0.1, 1.21, 0.222, body, false);

        const armL = limb(0.065, 0.36, shirtMat);
        const armR = limb(0.065, 0.36, shirtMat);
        armL.pivot.position.set(-0.3, 1.32, 0);
        armR.pivot.position.set(0.3, 1.32, 0);
        addMesh(new THREE.SphereGeometry(0.07, 10, 8), skinMat, 0, -0.62, 0, armL.pivot);
        addMesh(new THREE.SphereGeometry(0.07, 10, 8), skinMat, 0, -0.62, 0, armR.pivot);
        body.add(armL.pivot, armR.pivot);

        const head = new THREE.Group();
        head.position.set(0, 1.62, 0);
        addMesh(new THREE.SphereGeometry(0.21, 18, 14), skinMat, 0, 0, 0, head);
        addMesh(new THREE.SphereGeometry(0.225, 18, 10, 0, Math.PI * 2, 0, Math.PI * 0.55), hairMat, 0, 0.02, -0.015, head);
        const eyeMat = mat(0x111827);
        addMesh(new THREE.SphereGeometry(0.025, 8, 6), eyeMat, -0.07, 0.02, 0.19, head, false);
        addMesh(new THREE.SphereGeometry(0.025, 8, 6), eyeMat, 0.07, 0.02, 0.19, head, false);
        box(0.08, 0.015, 0.01, mat(0xb45309), 0, -0.08, 0.2, head, false);
        body.add(head);

        const ring = new THREE.Mesh(
            new THREE.RingGeometry(0.42, 0.52, 28),
            new THREE.MeshBasicMaterial({ color: shirt, side: THREE.DoubleSide, transparent: true, opacity: 0.7, depthWrite: false })
        );
        ring.rotation.x = -Math.PI / 2;
        ring.position.y = 0.025;
        group.add(ring);

        group.position.set(homeX, 0, homeZ);
        group.rotation.y = homeRot;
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
            role, group, body, head, legL, legR, armL, armR, ring,
            homeX, homeZ, homeRot, seatedAtHome,
            targetX: homeX, targetZ: homeZ, faceRot: homeRot,
            defaultBubble, talking: false, gesture: false,
            labelEl, bubbleEl,
            phase: Math.random() * Math.PI * 2,
            walk: 0,
            sit: seatedAtHome ? 1 : 0
        };
    }

    const staff = {
        manager: createStaff('manager', 'Manajer', 0x6a5fc1, 0x2b1d14, 0xf1c9a5, -8.0, -4.45, Math.PI, true, 'Siaga di chat'),
        restock: createStaff('restock', 'Staf Stok', 0x65a30d, 0x111827, 0xe0ac85, -8.6, 4.3, Math.PI, true, 'Pantau stok'),
        audit: createStaff('audit', 'Staf Audit', 0xdb2777, 0x6b3e26, 0xf5d0b5, -5.6, 4.3, Math.PI, true, 'Cek anomali'),
        logistics: createStaff('logistics', 'Logistik', 0x0284c7, 0x3b2a1e, 0xc98d64, 4.1, 6.05, Math.PI, true, 'Siap angkut')
    };

    const MEETING_POS = {
        manager: [MEETING_SEATS[2][0], MEETING_SEATS[2][1], 'Pimpin rapat'],
        restock: [MEETING_SEATS[3][0], MEETING_SEATS[3][1], 'Lapor stok kritis'],
        audit: [MEETING_SEATS[1][0], MEETING_SEATS[1][1], 'Lapor anomali'],
        logistics: [MEETING_SEATS[0][0], MEETING_SEATS[0][1], 'Siap buat PO']
    };
    const BOARD_SPOT = [-3.4, -5.7];

    let meetingBusy = false;
    let resetTimer = null;

    /**
     * Gerakkan staf ke titik tujuan. `face` = [x, z] yang dihadap setelah tiba (opsional).
     */
    function moveStaff(role, x, z, bubble, talking, face) {
        const s = staff[role];
        if (!s) return;
        s.targetX = x;
        s.targetZ = z;
        s.talking = !!talking;
        s.gesture = !!talking;
        const atHome = Math.abs(x - s.homeX) < 0.05 && Math.abs(z - s.homeZ) < 0.05;
        if (face) {
            s.faceRot = Math.atan2(face[0] - x, face[1] - z);
        } else if (atHome) {
            s.faceRot = s.homeRot;
        } else {
            s.faceRot = null;
        }
        if (s.bubbleEl && bubble) s.bubbleEl.textContent = bubble;
    }

    function sendHome(role, bubble) {
        const s = staff[role];
        if (!s) return;
        moveStaff(role, s.homeX, s.homeZ, bubble || s.defaultBubble, false);
    }

    function resetAll() {
        if (meetingBusy) return;
        Object.keys(staff).forEach((role) => sendHome(role));
        setOfficeStatus('', 'Kantor Agen 3D Siaga', 'Seret untuk putar kamera, scroll untuk zoom · Semua staf siap bertugas');
        if (autoFocused) resetCamera();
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

    function findRackInText(text) {
        const t = String(text || '').toLowerCase();
        return rackTags.find((r) => {
            const words = r.name.toLowerCase().split(/\s+/).filter((w) => w.length > 3 && w !== 'gudang');
            return (r.code && t.includes(r.code.toLowerCase())) || words.some((w) => t.includes(w));
        }) || null;
    }

    function flashRack(rack, ms) {
        if (!rack) return;
        rack.flashUntil = performance.now() + (ms || 2200);
    }

    function animateBox(direction, warehouseId) {
        const rack = getRack(warehouseId);
        if (!rack) return;
        const load = { x: 8.6, z: 5.0 };
        const front = { x: rack.frontX, z: rack.frontZ };
        focusOn(rack.rx, rack.rz + 1);

        if (direction === 'out') {
            forkliftGo([
                front,
                { lift: 1.0 },
                { call: () => { rackRemoveBox(rack); carriedBox.visible = true; flashRack(rack); } },
                { lift: 0.05 },
                load,
                { call: () => { carriedBox.visible = false; } },
                { x: FK_HOME.x, z: FK_HOME.z, rot: Math.PI }
            ]);
        } else {
            forkliftGo([
                load,
                { call: () => { carriedBox.visible = true; } },
                front,
                { lift: 1.0 },
                {
                    call: () => {
                        carriedBox.visible = false;
                        const start = new THREE.Vector3();
                        carriedBox.getWorldPosition(start);
                        const placed = rackAddBox(rack);
                        if (placed) {
                            placed.visible = false;
                            const end = new THREE.Vector3();
                            placed.getWorldPosition(end);
                            flyBox(start, end, () => { placed.visible = true; flashRack(rack); });
                        }
                    }
                },
                { lift: 0.05 },
                { x: FK_HOME.x, z: FK_HOME.z, rot: Math.PI }
            ]);
        }
    }

    function runPatrol() {
        if (meetingBusy) return;
        const r1 = rackTags[0];
        const r2 = rackTags[1] || r1;
        setOfficeStatus('is-busy', 'Patroli Gudang 3D', 'Staf Stok & Staf Audit memeriksa rak gudang...');
        moveStaff('restock', r1.staffX - 0.5, r1.staffZ, 'Hitung stok rak', true, [r1.rx, r1.rz]);
        moveStaff('audit', r2.staffX + 0.5, r2.staffZ, 'Cek mutasi keluar', true, [r2.rx, r2.rz]);
        flashRack(r1, 3500);
        flashRack(r2, 3500);
        scheduleReset(5200);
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
            moveStaff(role, mx, mz, msg, true, [MEET.x, MEET.z]);
        });
        focusOn(MEET.x, MEET.z);

        try {
            const csrf = document.getElementById('stoqAiCsrfInput') || (runForm ? runForm.querySelector('input[name^="csrf"]') : null);
            const headers = { 'X-Requested-With': 'XMLHttpRequest' };
            if (csrf && csrf.value) headers['X-CSRF-TOKEN'] = csrf.value;

            const res = await fetch('/agent/run', { method: 'POST', headers });
            const data = await res.json().catch(() => ({}));
            if (data.csrf_hash && csrf) csrf.value = data.csrf_hash;

            if (res.ok && data.ok) {
                moveStaff('manager', MEETING_POS.manager[0], MEETING_POS.manager[1], 'Rapat selesai!', false, [MEET.x, MEET.z]);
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
            const freshOffice = doc.getElementById('stoqAgentOffice');
            if (freshOffice) {
                pendingCounts.restock = parseInt(freshOffice.getAttribute('data-pending-restock') || '0', 10) || 0;
                pendingCounts.anomaly = parseInt(freshOffice.getAttribute('data-pending-anomaly') || '0', 10) || 0;
                pendingCounts.dead = parseInt(freshOffice.getAttribute('data-pending-dead') || '0', 10) || 0;
                if (!planState) drawBoard();
            }
        } catch {
            // Abaikan jika gagal menyegarkan panel latar belakang
        }
    }

    // ------------------------------------------------------------------
    // Layar penuh: kantor 3D dan chat tampil berdampingan
    // ------------------------------------------------------------------
    const workspace = document.getElementById('stoqAgentWorkspace');
    const fullscreenBtn = document.getElementById('stoqOfficeFullscreenBtn');

    let toastHome = null;

    function isFullscreen() {
        return !!(workspace && workspace.classList.contains('is-fullscreen'));
    }

    function applyFullscreenState(on) {
        if (!workspace) return;
        workspace.classList.toggle('is-fullscreen', on);
        document.documentElement.classList.toggle('stoq-office-fs-lock', on);
        // Notifikasi harus berada di dalam elemen layar penuh agar tetap terlihat.
        const toasts = document.getElementById('stoqToastContainer');
        if (toasts) {
            if (on && toasts.parentElement !== workspace) {
                toastHome = toastHome || { parent: toasts.parentElement, next: toasts.nextSibling };
                workspace.appendChild(toasts);
            } else if (!on && toastHome) {
                toastHome.parent.insertBefore(toasts, toastHome.next);
                toastHome = null;
            }
        }
        if (fullscreenBtn) {
            fullscreenBtn.textContent = on ? 'Keluar Layar Penuh' : 'Layar Penuh';
            fullscreenBtn.setAttribute('aria-pressed', on ? 'true' : 'false');
        }
        // Tunggu tata letak berubah, lalu sesuaikan kamera dengan ukuran baru.
        requestAnimationFrame(() => {
            handleResize();
            if (!autoFocused && !camTween) resetCamera(0);
        });
    }

    async function toggleFullscreen() {
        if (!workspace) return;
        const native = document.fullscreenElement === workspace;
        if (isFullscreen()) {
            if (native && document.exitFullscreen) {
                await document.exitFullscreen().catch(() => {});
            }
            applyFullscreenState(false);
            return;
        }
        applyFullscreenState(true);
        if (workspace.requestFullscreen) {
            // Bila browser menolak (mis. di iOS), tetap pakai mode layar penuh berbasis CSS.
            await workspace.requestFullscreen({ navigationUI: 'hide' }).catch(() => {});
        }
    }

    if (fullscreenBtn) {
        if (!workspace) {
            fullscreenBtn.hidden = true;
        } else {
            fullscreenBtn.addEventListener('click', toggleFullscreen);
        }
    }
    document.addEventListener('fullscreenchange', () => {
        // Keluar lewat tombol Esc bawaan browser.
        if (!document.fullscreenElement && isFullscreen()) applyFullscreenState(false);
    });
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && isFullscreen() && !document.fullscreenElement && !tour.active) applyFullscreenState(false);
    });

    // ------------------------------------------------------------------
    // Tur: kenali setiap bagian kantor agen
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

    const alertRack = rackTags.find((r) => r.alert) || rackTags[0];
    const TOUR = [
        {
            title: 'Selamat datang di Markas Agen AI',
            text: 'Setiap staf di kantor ini mewakili peran agen AI Anda. Mereka bergerak sesuai pekerjaan yang benar-benar sedang dijalankan sistem: menjawab chat, menjalankan rencana, atau rapat pagi.',
            go: () => resetCamera(900)
        },
        {
            title: 'Manajer',
            text: 'Manajer menerima perintah dari chat dan membagi tugas ke staf. Saat permintaan Anda besar, manajer menyusun rencana kerja bertahap untuk Anda setujui dulu.',
            go: () => { tourFocus(-8.0, -4.6); tourSay('manager', 'Halo, saya Manajer!'); }
        },
        {
            title: 'Papan rapat',
            text: 'Papan ini menampilkan jumlah usulan yang menunggu keputusan Anda. Saat rencana berjalan, papan berubah menjadi daftar langkah dengan tanda selesai.',
            go: () => tourFocus(BOARD_SPOT[0], BOARD_SPOT[1] + 0.4)
        },
        {
            title: 'Meja rapat',
            text: 'Tekan Rapat Agen: semua staf berkumpul di sini, memeriksa semua gudang, lalu menaruh usulan (restock, transaksi janggal, stok tidak bergerak) di tab Persetujuan.',
            go: () => tourFocus(MEET.x, MEET.z)
        },
        {
            title: 'Staf Stok & Staf Audit',
            text: 'Staf Stok menghitung kebutuhan restock dari pemakaian 30 hari. Staf Audit memeriksa transaksi yang janggal dan stok yang tidak bergerak.',
            go: () => { tourFocus(-7.1, 3.9); tourSay('restock', 'Hitung restock'); tourSay('audit', 'Cek anomali'); }
        },
        {
            title: 'Rak gudang (data asli)',
            text: 'Isi rak mengikuti kondisi stok tiap gudang. Lampu merah berarti ada produk habis, kuning menipis, hijau aman. Rak yang sedang diperiksa agen akan menyala.',
            go: () => { tourFocus(alertRack.rx, alertRack.rz + 0.6); rackTags.forEach((r) => flashRack(r, 4000)); }
        },
        {
            title: 'Logistik & forklift',
            text: 'Saat Anda menyetujui transaksi stok, forklift mengantar box ke rak (atau mengeluarkannya). Logistik mencatat pesanan pembelian; stok baru bertambah ketika barang diterima.',
            go: () => { tourFocus(7.4, 4.6); tourSay('logistics', 'Siap angkut!'); }
        },
        {
            title: 'Chat Tim Agen',
            text: 'Beri perintah di panel chat. Coba: "Siapkan stok Gudang Cabang untuk 2 minggu". Setiap perubahan data selalu menunggu persetujuan Anda.',
            go: () => { resetCamera(900); if (sidePanel) sidePanel.classList.add('is-tour-highlight'); }
        }
    ];

    const tour = { active: false, index: 0 };

    function tourFocus(x, z) {
        autoFocused = true;
        const target = new THREE.Vector3(x, 0.8, z);
        tweenCamera(target.clone().add(new THREE.Vector3(2.2, 6.4, 7.4)), target, 1000);
    }

    function tourSay(role, text) {
        const s = staff[role];
        if (!s) return;
        s.talking = true;
        s.gesture = s.sit < 0.5;
        if (s.bubbleEl) s.bubbleEl.textContent = text;
    }

    function tourQuiet() {
        Object.values(staff).forEach((s) => {
            if (Math.abs(s.targetX - s.homeX) < 0.05 && Math.abs(s.targetZ - s.homeZ) < 0.05) {
                s.talking = false;
                s.gesture = false;
                if (s.bubbleEl) s.bubbleEl.textContent = s.defaultBubble;
            }
        });
        if (sidePanel) sidePanel.classList.remove('is-tour-highlight');
    }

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
        try {
            if (!localStorage.getItem(TOUR_KEY)) tourBtn.classList.add('is-new');
        } catch { /* abaikan */ }
    }
    if (tourPrev) tourPrev.addEventListener('click', () => showTourStep(tour.index - 1));
    if (tourNext) tourNext.addEventListener('click', () => (tour.index >= TOUR.length - 1 ? endTour() : showTourStep(tour.index + 1)));
    if (tourClose) tourClose.addEventListener('click', endTour);
    document.addEventListener('keydown', (e) => {
        if (!tour.active) return;
        if (e.key === 'Escape') {
            e.stopPropagation();
            endTour();
        } else if (e.key === 'ArrowRight') {
            tour.index >= TOUR.length - 1 ? endTour() : showTourStep(tour.index + 1);
        } else if (e.key === 'ArrowLeft') {
            showTourStep(tour.index - 1);
        }
    });

    if (patrolBtn) patrolBtn.addEventListener('click', runPatrol);
    if (meetingBtn) meetingBtn.addEventListener('click', triggerMeeting);
    if (runForm) {
        runForm.addEventListener('submit', (e) => {
            e.preventDefault();
            triggerMeeting();
        });
    }

    // ------------------------------------------------------------------
    // Rencana kerja bertahap: staf bergerak sesuai langkah yang sedang dikerjakan
    // ------------------------------------------------------------------
    function setPlan(plan) {
        if (!plan || !Array.isArray(plan.steps)) return;
        planState = {
            goal: plan.goal,
            steps: plan.steps.map((s) => ({ title: s.title, status: s.status }))
        };
        drawBoard();
    }

    function clearPlan(delay) {
        setTimeout(() => {
            planState = null;
            drawBoard();
        }, delay || 0);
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
            drawBoard();
        }
        const role = actorForStep(d.title);
        const rack = findRackInText(d.title) || (role === 'manager' ? null : rackTags[d.index % rackTags.length]);
        const label = 'Langkah ' + (d.index + 1) + '/' + (d.total || '?') + ': ' + d.title;
        setOfficeStatus('is-busy', label, 'Tim agen mengerjakan rencana · hasilnya muncul di kartu rencana');

        moveStaff('manager', BOARD_SPOT[0], BOARD_SPOT[1], 'Pantau rencana', true, [BOARD_SPOT[0], -7]);
        if (role === 'manager' || !rack) {
            moveStaff(role === 'manager' ? 'audit' : role, BOARD_SPOT[0] + 1.1, BOARD_SPOT[1] + 0.5, 'Siapkan data', true, [BOARD_SPOT[0], -7]);
            focusOn(BOARD_SPOT[0], BOARD_SPOT[1]);
            return;
        }
        moveStaff(role, rack.staffX, rack.staffZ, role === 'audit' ? 'Periksa mutasi' : (role === 'logistics' ? 'Siapkan pesanan' : 'Hitung stok rak'), true, [rack.rx, rack.rz]);
        flashRack(rack, 6000);
        focusOn(rack.rx, rack.rz + 0.8);
    }

    function finishPlanStep(d) {
        if (d.plan) setPlan(d.plan);
        const waiting = Array.isArray(d.pending_actions) && d.pending_actions.length > 0;
        Object.values(staff).forEach((s) => {
            if (s.bubbleEl && s.talking && s.role !== 'manager') s.bubbleEl.textContent = waiting ? 'Draft siap ✓' : 'Selesai ✓';
        });
        if (waiting) {
            setOfficeStatus('is-busy', 'Menunggu Persetujuan Anda', 'Setujui atau batalkan draft di kartu rencana agar tim bisa lanjut');
            moveStaff('logistics', staff.manager.homeX + 1.1, staff.manager.homeZ + 0.4, 'Tunggu persetujuan', true, [staff.manager.homeX, staff.manager.homeZ]);
            moveStaff('manager', staff.manager.homeX, staff.manager.homeZ, 'Mohon dicek', true);
        }
    }

    function celebratePlan(d) {
        if (d.plan) setPlan(d.plan);
        Object.keys(MEETING_POS).forEach((role) => {
            const [mx, mz] = MEETING_POS[role];
            moveStaff(role, mx, mz, role === 'manager' ? 'Rencana selesai!' : 'Beres ✓', true, [MEET.x, MEET.z]);
        });
        setOfficeStatus('', 'Rencana Selesai', (d.plan && d.plan.goal) || 'Semua langkah sudah dikerjakan.');
        focusOn(MEET.x, MEET.z);
        scheduleReset(5000);
        clearPlan(9000);
    }

    // ------------------------------------------------------------------
    // Reaksi terhadap chat, persetujuan, dan rencana
    // ------------------------------------------------------------------
    window.addEventListener('agenstok:ai-event', (e) => {
        const d = e.detail || {};
        if (meetingBusy) return;
        if (tour.active) endTour();

        if (d.type === 'chat:thinking') {
            if (resetTimer) clearTimeout(resetTimer);
            setOfficeStatus('is-busy', 'Manajer Memproses Perintah', 'Menganalisis permintaan dan menugaskan staf...');
            moveStaff('manager', staff.manager.homeX, staff.manager.homeZ, 'Terima perintah...', true);
            return;
        }

        if (d.type === 'plan:proposed') {
            if (resetTimer) clearTimeout(resetTimer);
            setPlan(d.plan);
            setOfficeStatus('is-busy', 'Rencana Kerja Disusun', 'Periksa rencana di panel chat, coret langkah yang tidak perlu, lalu jalankan');
            moveStaff('manager', BOARD_SPOT[0], BOARD_SPOT[1], 'Ini rencananya', true, [BOARD_SPOT[0], -7]);
            focusOn(BOARD_SPOT[0], BOARD_SPOT[1]);
            return;
        }
        if (d.type === 'plan:approved') {
            if (resetTimer) clearTimeout(resetTimer);
            setPlan(d.plan);
            setOfficeStatus('is-busy', 'Rencana Disetujui', 'Tim mulai bekerja langkah demi langkah');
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
            resetAll();
            return;
        }

        if (d.type === 'chat:reply') {
            if (Array.isArray(d.pending_actions) === false && !d.ok) {
                sendHome('manager', 'Coba lagi ya');
                scheduleReset(3000);
                return;
            }
            const tools = (Array.isArray(d.steps) ? d.steps : []).map((s) => String(s.tool || ''));
            const argsText = (Array.isArray(d.steps) ? d.steps : []).map((s) => (s.args || []).join(' ')).join(' ');
            const r = findRackInText(argsText) || rackTags[0];

            if (tools.includes('propose_plan')) {
                return; // ditangani plan:proposed
            }
            if (tools.some((t) => t.includes('prepare_stock_transaction'))) {
                setOfficeStatus('is-busy', 'Draft Transaksi Siap', 'Staf Logistik menunggu konfirmasi Anda di panel chat');
                moveStaff('logistics', r.staffX, r.staffZ, 'Tunggu konfirmasi', true, [r.rx, r.rz]);
                moveStaff('manager', staff.manager.homeX, staff.manager.homeZ, 'Silakan konfirmasi', false);
                focusOn(r.rx, r.rz + 1);
            } else if (tools.some((t) => t.includes('restock'))) {
                setOfficeStatus('is-busy', 'Staf Stok Memeriksa Rak', 'Data stok dan rekomendasi restock diperiksa');
                moveStaff('restock', r.staffX, r.staffZ, 'Cek rak gudang', true, [r.rx, r.rz]);
                flashRack(r, 3500);
                moveStaff('manager', staff.manager.homeX, staff.manager.homeZ, 'Laporan siap', false);
                focusOn(r.rx, r.rz + 1);
            } else if (tools.some((t) => t.includes('transaction') || t.includes('stock_card') || t.includes('movement'))) {
                setOfficeStatus('is-busy', 'Staf Audit Memeriksa Catatan', 'Riwayat transaksi sedang ditinjau');
                moveStaff('audit', BOARD_SPOT[0] + 0.9, BOARD_SPOT[1] + 0.3, 'Audit transaksi', true, [BOARD_SPOT[0], -7]);
                moveStaff('manager', staff.manager.homeX, staff.manager.homeZ, 'Data ditemukan', false);
            } else if (tools.some((t) => t.includes('stock') || t.includes('low_stock') || t.includes('warehouse'))) {
                setOfficeStatus('is-busy', 'Staf Stok Mengecek Gudang', 'Data stok terbaru sedang dibaca');
                moveStaff('restock', r.staffX, r.staffZ, 'Cek stok', true, [r.rx, r.rz]);
                flashRack(r);
                moveStaff('manager', staff.manager.homeX, staff.manager.homeZ, 'Jawaban siap', false);
            } else {
                moveStaff('manager', staff.manager.homeX, staff.manager.homeZ, 'Selesai menjawab', false);
            }
            scheduleReset(5000);
            return;
        }

        if (d.type === 'confirm:success') {
            if (resetTimer) clearTimeout(resetTimer);
            const meta = d.action_meta || {};
            const wid = meta.warehouse_id || null;
            const r = getRack(wid);

            if (d.action_type === 'stock_transaction') {
                const isOut = meta.tx_type === 'out';
                setOfficeStatus('is-busy', isOut ? 'Barang Keluar Gudang' : 'Barang Masuk Gudang', d.message || 'Forklift memindahkan box produk...');
                moveStaff('logistics', r.staffX + 1.2, r.staffZ + 0.4, isOut ? 'Keluarkan box!' : 'Masukkan box!', true, [r.rx, r.rz]);
                animateBox(isOut ? 'out' : 'in', wid);
                scheduleReset(7000);
            } else if (d.action_type === 'restock_plan') {
                setOfficeStatus('is-busy', 'Pesanan Pembelian Dibuat', 'Staf Logistik mencatat PO, stok bertambah saat barang diterima');
                moveStaff('logistics', 8.6, 5.0, 'PO diterbitkan!', true, [8.9, 6.0]);
                moveStaff('restock', r.staffX, r.staffZ, 'Restock tercatat', true, [r.rx, r.rz]);
                flashRack(r, 3000);
                focusOn(7.2, 2.5);
                scheduleReset(5200);
            } else {
                setOfficeStatus('is-busy', 'Perubahan Disimpan', d.message || 'Tim agen telah memperbarui data.');
                moveStaff('manager', staff.manager.homeX, staff.manager.homeZ, 'Tersimpan!', true);
                scheduleReset(3400);
            }
        }
    });

    // ------------------------------------------------------------------
    // Ukuran, label, dan loop animasi
    // ------------------------------------------------------------------
    function handleResize() {
        const w = wrap.clientWidth;
        const h = Math.max(1, wrap.clientHeight);
        camera.aspect = w / h;
        camera.updateProjectionMatrix();
        renderer.setSize(w, h, false);
    }
    window.addEventListener('resize', handleResize);
    if (window.ResizeObserver) new ResizeObserver(handleResize).observe(wrap);
    handleResize();
    camera.position.copy(defaultCamPos());
    controls.update();

    let visible = true;
    if (window.IntersectionObserver) {
        new IntersectionObserver((entries) => {
            visible = entries.some((en) => en.isIntersecting);
        }).observe(wrap);
    }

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

    function angleDiff(a, b) {
        let diff = ((b - a + Math.PI) % (Math.PI * 2)) - Math.PI;
        if (diff < -Math.PI) diff += Math.PI * 2;
        return diff;
    }

    function angleLerp(a, b, k) {
        return a + angleDiff(a, b) * k;
    }

    const WALK_SPEED = 3.4;
    const FK_SPEED = 2.6;
    const labelPos = new THREE.Vector3();
    let last = performance.now();

    function updateStaff(s, t, dt) {
        const dx = s.targetX - s.group.position.x;
        const dz = s.targetZ - s.group.position.z;
        const dist = Math.hypot(dx, dz);
        const moving = dist > 0.04;
        const atHome = Math.abs(s.targetX - s.homeX) < 0.05 && Math.abs(s.targetZ - s.homeZ) < 0.05;
        const wantSit = !moving && atHome && s.seatedAtHome;

        if (moving) {
            const step = Math.min(dist, WALK_SPEED * dt * (reduceMotion ? 3 : 1));
            s.group.position.x += (dx / dist) * step;
            s.group.position.z += (dz / dist) * step;
            s.group.rotation.y = angleLerp(s.group.rotation.y, Math.atan2(dx, dz), Math.min(1, dt * 10));
            s.walk += dt * 9;
        } else if (s.faceRot !== null && s.faceRot !== undefined) {
            s.group.rotation.y = angleLerp(s.group.rotation.y, s.faceRot, Math.min(1, dt * 6));
        }

        // Duduk (0) ↔ berdiri (1) secara halus.
        s.sit += ((wantSit ? 1 : 0) - s.sit) * Math.min(1, dt * 6);
        const sit = s.sit;

        const swing = moving ? Math.sin(s.walk) * 0.65 : 0;
        s.legL.pivot.rotation.x = swing * (1 - sit) - sit * 1.45;
        s.legR.pivot.rotation.x = -swing * (1 - sit) - sit * 1.45;
        s.body.position.y = (moving ? Math.abs(Math.sin(s.walk)) * 0.06 : 0) - sit * 0.3;
        s.body.position.z = sit * 0.12;

        if (sit > 0.5) {
            // Mengetik di meja
            const typing = Math.sin(t * 14 + s.phase) * 0.08;
            s.armL.pivot.rotation.x = -1.15 + typing;
            s.armR.pivot.rotation.x = -1.15 - typing;
            s.head.rotation.x = 0.12 + Math.sin(t * 1.3 + s.phase) * 0.04;
        } else if (s.gesture && !moving) {
            // Bicara sambil menunjuk
            s.armR.pivot.rotation.x = -1.9 + Math.sin(t * 4 + s.phase) * 0.2;
            s.armR.pivot.rotation.z = 0.15;
            s.armL.pivot.rotation.x = Math.sin(t * 3 + s.phase) * 0.1;
            s.head.rotation.x = Math.sin(t * 6 + s.phase) * 0.08;
        } else {
            s.armL.pivot.rotation.x = -swing * 0.8 + (moving ? 0 : Math.sin(t * 1.6 + s.phase) * 0.04);
            s.armR.pivot.rotation.x = swing * 0.8;
            s.armR.pivot.rotation.z = 0;
            s.head.rotation.x = 0;
        }
        s.ring.material.opacity = s.talking ? 0.55 + Math.sin(t * 6) * 0.3 : 0.5;

        labelPos.set(s.group.position.x, 2.12 - sit * 0.3, s.group.position.z);
        projectToOverlay(labelPos, s.labelEl);
        if (s.labelEl) s.labelEl.classList.toggle('is-talking', s.talking);
    }

    function updateForklift(t, dt) {
        fk.lift += (fk.liftTarget - fk.lift) * Math.min(1, dt * 4);
        carriage.position.y = fk.lift;
        fkLight.emissiveIntensity = fk.busy ? 0.6 + Math.sin(t * 10) * 0.4 : 0.15;

        const cur = fk.queue[0];
        if (!cur) {
            fk.busy = false;
            return;
        }
        if (cur.call) {
            fk.queue.shift();
            cur.call();
            return;
        }
        if (cur.lift !== undefined) {
            fk.liftTarget = cur.lift;
            if (Math.abs(fk.lift - cur.lift) < 0.04 || reduceMotion) fk.queue.shift();
            return;
        }
        const dx = cur.x - forklift.position.x;
        const dz = cur.z - forklift.position.z;
        const dist = Math.hypot(dx, dz);
        if (dist < 0.05) {
            if (cur.rot !== undefined) forklift.rotation.y = angleLerp(forklift.rotation.y, cur.rot, Math.min(1, dt * 5));
            if (cur.rot === undefined || Math.abs(angleDiff(forklift.rotation.y, cur.rot)) < 0.05 || reduceMotion) fk.queue.shift();
            return;
        }
        const heading = Math.atan2(dx, dz);
        forklift.rotation.y = angleLerp(forklift.rotation.y, heading, Math.min(1, dt * 6));
        const step = Math.min(dist, FK_SPEED * dt * (reduceMotion ? 4 : 1));
        forklift.position.x += (dx / dist) * step;
        forklift.position.z += (dz / dist) * step;
    }

    function animate(now) {
        requestAnimationFrame(animate);
        const dt = Math.min(0.05, (now - last) / 1000);
        last = now;
        if (!visible || document.hidden) return;
        const t = now * 0.001;

        if (camTween) {
            const p = Math.min(1, (now - camTween.start) / camTween.duration);
            const e = p < 0.5 ? 2 * p * p : 1 - Math.pow(-2 * p + 2, 2) / 2;
            camera.position.lerpVectors(camTween.fromPos, camTween.toPos, e);
            controls.target.lerpVectors(camTween.fromTarget, camTween.toTarget, e);
            if (p >= 1) camTween = null;
        }

        Object.values(staff).forEach((s) => updateStaff(s, t, dt));
        updateForklift(t, dt);

        rackTags.forEach((r) => {
            const active = now < r.flashUntil;
            r.highlight.material.opacity = active ? 0.32 + Math.sin(t * 8) * 0.14 : 0;
            r.beaconMat.emissiveIntensity = r.alert ? 0.5 + Math.abs(Math.sin(t * 3)) * 0.9 : 0.8;
            if (r.tagEl) {
                r.tagEl.classList.toggle('is-active', active);
                projectToOverlay(r.anchor, r.tagEl);
            }
        });

        for (let i = flyers.length - 1; i >= 0; i--) {
            const f = flyers[i];
            const p = Math.min(1, (now - f.start) / f.duration);
            f.g.position.lerpVectors(f.from, f.to, p);
            f.g.position.y += Math.sin(p * Math.PI) * 0.5;
            if (p >= 1) {
                scene.remove(f.g);
                flyers.splice(i, 1);
                if (f.onDone) f.onDone();
            }
        }

        // Jam dinding mengikuti waktu asli
        const d = new Date();
        minuteHand.rotation.z = -((d.getMinutes() + d.getSeconds() / 60) / 60) * Math.PI * 2;
        hourHand.rotation.z = -(((d.getHours() % 12) + d.getMinutes() / 60) / 12) * Math.PI * 2;

        screens.forEach((m, i) => { m.emissiveIntensity = 0.5 + Math.sin(t * 1.5 + i) * 0.06; });

        controls.update();
        controls.target.x = Math.max(-10, Math.min(10, controls.target.x));
        controls.target.z = Math.max(-6.5, Math.min(6.5, controls.target.z));
        controls.target.y = Math.max(0, Math.min(3, controls.target.y));
        renderer.render(scene, camera);
    }

    requestAnimationFrame(animate);
})();
