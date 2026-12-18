import * as THREE from 'three';
import { ROOM } from './room.js';
import { createScreen } from './screens.js';
import { angleDiff, angleLerp, easeOutBounce } from './util.js';

/**
 * Gudang: rak berisi box sesuai stok asli (InstancedMesh), lampu status, forklift yang bisa
 * maju-mundur mengikuti rute, truk pengantar, palet, rambu keselamatan, meja logistik.
 */
const RACK_POS = [[4.7, -4.3], [8.5, -4.3], [4.7, -0.4], [8.5, -0.4]];
const SLOTS = [];
[0.13, 0.96, 1.79].forEach((sy) => {
    [-0.99, -0.33, 0.33, 0.99].forEach((sx) => SLOTS.push([sx, sy + 0.235]));
});

export const LOAD_POINT = { x: 8.6, z: 5.0 };
export const FK_HOME = { x: 9.7, z: 4.1 };

export function buildWarehouse(ctx) {
    const { scene, kit, nav, data, labelsLayer, reduceMotion } = ctx;
    const { mat, box, cyl, rbox, canvasTexture, contactShadow, rand, addMesh } = kit;

    const yellow = mat(0xfacc15, { roughness: 0.55 });
    const line = (x, z, w, d) => box(w, 0.012, d, yellow, x, 0.008, z, scene, false);
    line(6.6, -6.3, 8.4, 0.08);
    line(6.6, 2.4, 8.4, 0.08);
    line(2.6, -1.95, 0.08, 8.7);
    line(10.6, -1.95, 0.08, 8.7);
    // Panah arah jalan forklift
    for (let i = 0; i < 3; i++) {
        const arrow = new THREE.Mesh(new THREE.ConeGeometry(0.18, 0.4, 3), mat(0xf8fafc, { roughness: 0.6 }));
        arrow.rotation.set(-Math.PI / 2, 0, Math.PI);
        arrow.position.set(6.6, 0.012, 3.2 + i * 1.0);
        arrow.scale.y = 0.05;
        scene.add(arrow);
    }

    const hatch = canvasTexture(256, 256, (g, w, h) => {
        g.fillStyle = '#1f1633';
        g.fillRect(0, 0, w, h);
        g.strokeStyle = '#facc15';
        g.lineWidth = 24;
        for (let i = -h; i < w + h; i += 58) {
            g.beginPath(); g.moveTo(i, 0); g.lineTo(i + h, h); g.stroke();
        }
    }, 2, 1);
    const dock = new THREE.Mesh(new THREE.PlaneGeometry(3.2, 1.6), new THREE.MeshStandardMaterial({ map: hatch.tex, roughness: 0.8, transparent: true, opacity: 0.9 }));
    dock.rotation.x = -Math.PI / 2;
    dock.position.set(8.9, 0.01, 6.1);
    scene.add(dock);

    const CARD = mat(0xc99a5b, { roughness: 0.88 });
    const CARD2 = mat(0xb9874a, { roughness: 0.88 });
    const TAPE = mat(0xe8d3a8, { roughness: 0.5 });
    function cardboardBox(parent, x, y, z, s) {
        const g = new THREE.Group();
        const k = s || 1;
        rbox(0.56 * k, 0.42 * k, 0.56 * k, 0.025 * k, rand() > 0.5 ? CARD : CARD2, 0, 0, 0, g);
        box(0.57 * k, 0.012, 0.1 * k, TAPE, 0, 0.212 * k, 0, g, false);
        box(0.2 * k, 0.12 * k, 0.005, mat(0xffffff), 0.12 * k, 0.02, 0.283 * k, g, false);
        g.position.set(x, y, z);
        parent.add(g);
        return g;
    }

    function pallet(x, z, boxes) {
        const g = new THREE.Group();
        const pw = mat(0xa47b4f, { roughness: 0.92 });
        [-0.42, 0, 0.42].forEach((px) => box(0.14, 0.1, 1.0, pw, px, 0.05, 0, g));
        [-0.4, 0, 0.4].forEach((pz) => box(1.0, 0.035, 0.16, pw, 0, 0.12, pz, g));
        for (let i = 0; i < (boxes || 0); i++) {
            cardboardBox(g, i % 2 ? 0.24 : -0.24, 0.33 + Math.floor(i / 4) * 0.43, i % 4 < 2 ? -0.2 : 0.22, 0.85);
        }
        if (boxes >= 4) {
            const wrapMat = new THREE.MeshPhysicalMaterial({ color: 0xffffff, transparent: true, opacity: 0.18, roughness: 0.1, clearcoat: 1 });
            box(1.0, 0.45 * Math.ceil(boxes / 4), 0.98, wrapMat, 0, 0.14 + 0.225 * Math.ceil(boxes / 4), 0, g, false);
        }
        g.position.set(x, 0, z);
        g.rotation.y = (rand() - 0.5) * 0.2;
        scene.add(g);
        contactShadow(x, z, 1.4, 1.4, 0.45);
        nav.blockRect(x, z, 1.0, 1.0, 0.15);
        return g;
    }
    pallet(7.6, 6.2, 8);
    pallet(10.1, 6.2, 3);
    pallet(4.0, -6.3, 4);
    pallet(9.9, -6.3, 2);

    // Pintu gulung
    const shutter = canvasTexture(256, 256, (g, w, h) => {
        g.fillStyle = '#94a3b8';
        g.fillRect(0, 0, w, h);
        for (let y = 0; y < h; y += 16) {
            const grad = g.createLinearGradient(0, y, 0, y + 14);
            grad.addColorStop(0, '#b6c2d1');
            grad.addColorStop(1, '#7e8da1');
            g.fillStyle = grad;
            g.fillRect(0, y, w, 14);
        }
    });
    box(2.8, 2.2, 0.06, new THREE.MeshStandardMaterial({ map: shutter.tex, roughness: 0.45, metalness: 0.5 }), 6.6, 1.1, ROOM.minZ + 0.03, scene, false);
    box(3.0, 0.22, 0.22, yellow, 6.6, 2.3, ROOM.minZ + 0.06, scene, false);

    // Rambu keselamatan
    function sign(x, z, rotY, text, bg, fg, parent) {
        const t = canvasTexture(256, 160, (g, w, h) => {
            g.fillStyle = bg;
            g.beginPath();
            g.roundRect(4, 4, w - 8, h - 8, 18);
            g.fill();
            g.fillStyle = fg;
            g.font = 'bold 34px Rubik, sans-serif';
            g.textAlign = 'center';
            text.split('\n').forEach((ln, i, arr) => g.fillText(ln, w / 2, h / 2 + 12 - (arr.length - 1) * 20 + i * 40));
        });
        const m = new THREE.Mesh(new THREE.PlaneGeometry(0.8, 0.5), new THREE.MeshStandardMaterial({ map: t.tex, roughness: 0.5, transparent: true }));
        m.position.set(x, 1.9, z);
        m.rotation.y = rotY;
        (parent || scene).add(m);
        return m;
    }
    sign(3.9, ROOM.minZ + 0.06, 0, 'AREA\nFORKLIFT', '#facc15', '#1f1633');
    sign(9.6, ROOM.minZ + 0.06, 0, 'WAJIB\nHELM', '#0284c7', '#ffffff');
    sign(ROOM.splitX + 0.05, -4.2, Math.PI / 2, 'JALUR\nPEJALAN', '#16a34a', '#ffffff');

    // APAR
    const ext = new THREE.Group();
    cyl(0.09, 0.09, 0.48, 16, mat(0xdc2626, { roughness: 0.35, metalness: 0.2 }), 0, 0.3, 0, ext);
    addMesh(new THREE.SphereGeometry(0.09, 16, 8, 0, Math.PI * 2, 0, Math.PI / 2), mat(0xdc2626, { roughness: 0.35 }), 0, 0.54, 0, ext);
    box(0.06, 0.08, 0.16, mat(0x111827), 0, 0.62, 0.04, ext);
    ext.position.set(ROOM.splitX + 0.25, 0, -6.7);
    scene.add(ext);

    // Hand pallet
    const jack = new THREE.Group();
    const jackMat = mat(0xef4444, { roughness: 0.4, metalness: 0.3 });
    box(0.12, 0.06, 1.1, jackMat, -0.2, 0.06, 0, jack);
    box(0.12, 0.06, 1.1, jackMat, 0.2, 0.06, 0, jack);
    box(0.5, 0.25, 0.14, jackMat, 0, 0.16, -0.6, jack);
    const handle = box(0.04, 0.9, 0.04, mat(0x111827), 0, 0.6, -0.72, jack);
    handle.rotation.x = -0.35;
    jack.position.set(10.3, 0, 1.6);
    jack.rotation.y = -0.4;
    scene.add(jack);
    nav.blockRect(10.3, 1.6, 0.6, 1.2, 0.1);

    // Meja logistik
    const ldesk = new THREE.Group();
    rbox(1.6, 0.06, 0.9, 0.05, mat(0xf3ede4, { roughness: 0.45 }), 0, 0.76, 0, ldesk);
    [-0.72, 0.72].forEach((sx) => box(0.05, 0.74, 0.8, mat(0x1f1633, { metalness: 0.4 }), sx, 0.37, 0, ldesk));
    const logisticsScreen = createScreen('list', 4);
    const lscreen = logisticsScreen.material;
    rbox(0.8, 0.48, 0.04, 0.02, mat(0x111827), 0, 1.14, -0.23, ldesk);
    box(0.74, 0.42, 0.005, lscreen, 0, 1.14, -0.207, ldesk, false);
    box(0.05, 0.25, 0.05, mat(0x111827), 0, 0.9, -0.25, ldesk);
    rbox(0.32, 0.18, 0.24, 0.02, mat(0x374151), 0.5, 0.88, 0.05, ldesk); // printer label
    rbox(0.48, 0.02, 0.16, 0.02, mat(0xe5e7eb), -0.05, 0.8, 0.28, ldesk);
    ldesk.position.set(4.1, 0, 5.2);
    scene.add(ldesk);
    contactShadow(4.1, 5.2, 2.0, 1.4, 0.45);
    nav.blockRect(4.1, 5.2, 1.6, 0.9, 0.2);
    const lchair = new THREE.Group();
    const fab = mat(0x075985, { roughness: 0.9 });
    rbox(0.52, 0.1, 0.5, 0.06, fab, 0, 0.48, 0, lchair);
    rbox(0.5, 0.44, 0.08, 0.05, fab, 0, 0.76, -0.24, lchair);
    cyl(0.03, 0.03, 0.4, 10, mat(0x9ca3af, { metalness: 0.8, roughness: 0.25 }), 0, 0.26, 0, lchair);
    cyl(0.28, 0.28, 0.03, 5, mat(0x334155), 0, 0.05, 0, lchair);
    lchair.position.set(4.1, 0, 5.92);
    lchair.rotation.y = Math.PI;
    scene.add(lchair);

    // ------------------------------------------------------------------
    // Rak: isi mengikuti kondisi stok asli
    // ------------------------------------------------------------------
    const boxGeo = kit.roundedGeo(0.56, 0.42, 0.56, 0.025);
    const tapeGeo = new THREE.BoxGeometry(0.57, 0.012, 0.1);
    const tmp = new THREE.Object3D();
    const racks = [];

    /**
     * Bangun satu rak gudang di slot idx. opts.fresh = gudang baru (rak kosong);
     * opts.animate = tampilkan adegan pembangunan (tiang tumbuh, papan rak turun satu per satu).
     */
    function buildRack(wh, idx, opts) {
        const o = opts || {};
        const [rx, rz] = RACK_POS[idx];
        const g = new THREE.Group();
        const frame = new THREE.Group();
        const extras = new THREE.Group();
        const levels = [];
        g.add(frame, extras);
        const post = mat(0x1d4ed8, { roughness: 0.45, metalness: 0.45 });
        const beam = mat(0xf97316, { roughness: 0.45, metalness: 0.35 });
        [[-1.4, -0.42], [1.4, -0.42], [-1.4, 0.42], [1.4, 0.42]].forEach(([px, pz]) => {
            box(0.09, 2.6, 0.09, post, px, 1.3, pz, frame);
            box(0.18, 0.03, 0.18, post, px, 0.015, pz, frame);
        });
        [0.1, 0.93, 1.76].forEach((sy) => {
            const lv = new THREE.Group();
            box(2.9, 0.08, 0.06, beam, 0, sy, 0.42, lv);
            box(2.9, 0.08, 0.06, beam, 0, sy, -0.42, lv);
            box(2.8, 0.025, 0.84, mat(0xd1d5db, { metalness: 0.55, roughness: 0.35 }), 0, sy + 0.04, 0, lv);
            g.add(lv);
            levels.push(lv);
        });
        const top = new THREE.Group();
        box(2.9, 0.08, 0.06, beam, 0, 2.58, 0.42, top);
        box(2.9, 0.08, 0.06, beam, 0, 2.58, -0.42, top);
        g.add(top);
        levels.push(top);
        [-1.4, 1.4].forEach((px) => {
            for (let k = 0; k < 2; k++) {
                const brace = box(0.025, 1.15, 0.025, post, px, 0.7 + k * 1.1, 0, frame, false);
                brace.rotation.x = k % 2 ? -0.62 : 0.62;
            }
        });

        // Papan nama rak 3D
        const plate = canvasTexture(512, 96, (gg, w, h) => {
            gg.fillStyle = '#1f1633';
            gg.beginPath();
            gg.roundRect(2, 2, w - 4, h - 4, 16);
            gg.fill();
            gg.fillStyle = '#c2ef4e';
            gg.font = 'bold 40px "Space Grotesk", Rubik, sans-serif';
            const code = String(wh.code || 'GDG');
            gg.fillText(code, 22, 62);
            const nx = 22 + gg.measureText(code).width + 18;
            gg.fillStyle = '#ffffff';
            gg.font = '32px Rubik, sans-serif';
            let nm = String(wh.name || 'Gudang');
            while (nm.length > 3 && gg.measureText(nm).width > w - nx - 18) nm = nm.slice(0, -2) + '…';
            gg.fillText(nm, nx, 62);
        });
        const plateMesh = new THREE.Mesh(new THREE.PlaneGeometry(1.7, 0.32), new THREE.MeshStandardMaterial({ map: plate.tex, roughness: 0.5, emissive: 0xffffff, emissiveMap: plate.tex, emissiveIntensity: 0.25 }));
        plateMesh.position.set(-0.4, 2.42, 0.47);
        extras.add(plateMesh);

        const total = Math.max(0, parseInt(wh.total || 0, 10));
        const outN = Math.max(0, parseInt(wh.out || 0, 10));
        const lowN = Math.max(0, parseInt(wh.low || 0, 10));
        const health = total > 0 ? Math.max(0, (total - outN - lowN * 0.5) / total) : 0.6;

        const boxesMesh = new THREE.InstancedMesh(boxGeo, CARD, SLOTS.length);
        const tapesMesh = new THREE.InstancedMesh(tapeGeo, TAPE, SLOTS.length);
        boxesMesh.castShadow = true;
        boxesMesh.receiveShadow = true;
        g.add(boxesMesh, tapesMesh);
        const jitter = SLOTS.map(() => [(rand() - 0.5) * 0.06, (rand() - 0.5) * 0.18]);

        const beaconColor = outN > 0 ? 0xef4444 : (lowN > 0 ? 0xf59e0b : 0x22c55e);
        const beaconMat = new THREE.MeshStandardMaterial({ color: beaconColor, emissive: beaconColor, emissiveIntensity: 0.9, transparent: true, opacity: 0.95 });
        cyl(0.09, 0.11, 0.08, 16, mat(0x1f1633), 1.25, 2.66, 0, extras);
        addMesh(new THREE.SphereGeometry(0.11, 16, 10, 0, Math.PI * 2, 0, Math.PI / 2), beaconMat, 1.25, 2.7, 0, extras, false);
        let beaconLight = null;
        if (outN > 0 && ctx.quality.tier !== 'low') {
            beaconLight = new THREE.PointLight(0xef4444, 0, 3.2, 2);
            beaconLight.position.set(1.25, 2.85, 0);
            g.add(beaconLight);
        }

        const highlight = new THREE.Mesh(
            new THREE.PlaneGeometry(3.4, 1.9),
            new THREE.MeshBasicMaterial({ color: 0xc2ef4e, transparent: true, opacity: 0, depthWrite: false })
        );
        highlight.rotation.x = -Math.PI / 2;
        highlight.position.set(0, 0.022, 0.35);
        g.add(highlight);

        g.position.set(rx, 0, rz);
        scene.add(g);
        const shadow = contactShadow(rx, rz, 3.4, 1.4, 0.5);
        nav.blockRect(rx, rz, 2.9, 0.9, 0.2);

        let tagEl = null;
        if (labelsLayer) {
            tagEl = document.createElement('div');
            tagEl.className = 'stoq-office-rack-tag' + (outN > 0 ? ' is-alert' : (lowN > 0 ? ' is-warn' : ''));
            const codeEl = document.createElement('b');
            codeEl.textContent = wh.code || 'GDG';
            const nameEl = document.createElement('span');
            nameEl.className = 'stoq-office-rack-tag-name';
            nameEl.textContent = ' · ' + (wh.name || 'Gudang');
            const st = outN > 0 ? outN + ' habis' : (lowN > 0 ? lowN + ' menipis' : 'aman');
            tagEl.append(codeEl, nameEl, document.createTextNode(' · ' + st));
            tagEl.title = (wh.name || 'Gudang') + ': ' + st;
            labelsLayer.appendChild(tagEl);
        }

        const rack = {
            id: wh.id,
            name: String(wh.name || ''),
            code: String(wh.code || ''),
            rx, rz, group: g,
            staffX: rx, staffZ: rz + 1.4,
            frontX: rx, frontZ: rz + 1.7,
            count: 0,
            boxesMesh, tapesMesh, jitter,
            highlight, beaconMat, beaconLight,
            alert: outN > 0,
            tagEl,
            flashUntil: 0,
            anchor: new THREE.Vector3(rx, 3.05, rz),
            slot: idx, shadow,
            build: null
        };
        setRackCount(rack, o.fresh ? 0 : Math.round(health * SLOTS.length));
        if (o.animate) {
            rack.build = { start: performance.now(), frame, levels, extras, landed: levels.map(() => false) };
            frame.scale.y = 0.001;
            levels.forEach((lv) => { lv.visible = false; });
            extras.scale.setScalar(0.001);
            if (tagEl) tagEl.hidden = true;
        }
        racks.push(rack);
        return rack;
    }

    const totalWarehouses = Math.max(data.warehouseTotal || 0, data.warehouses.length);
    data.warehouses.slice(0, RACK_POS.length).forEach((wh, idx) => buildRack(wh, idx));

    // ------------------------------------------------------------------
    // Lahan rak kosong: slot yang belum terpakai diberi garis kuning-hitam dan papan kecil,
    // supaya rak gudang baru punya tempat yang memang sudah disiapkan.
    // ------------------------------------------------------------------
    const stripe = canvasTexture(64, 16, (gg, w, h) => {
        gg.fillStyle = '#facc15';
        gg.fillRect(0, 0, w, h);
        gg.fillStyle = '#1f1633';
        for (let x = -h; x < w + h; x += 16) {
            gg.beginPath();
            gg.moveTo(x, h);
            gg.lineTo(x + 8, h);
            gg.lineTo(x + 8 + h, 0);
            gg.lineTo(x + h, 0);
            gg.fill();
        }
    });
    stripe.tex.wrapS = THREE.RepeatWrapping;
    const lots = [];
    function buildLot(idx) {
        const [rx, rz] = RACK_POS[idx];
        const g = new THREE.Group();
        g.userData.dynamic = true; // jangan digabung mergeStatic: akan dihapus saat rak dibangun
        const edge = (w, d, x, z) => {
            const tex = stripe.tex.clone();
            tex.repeat.set(Math.max(w, d) / 0.5, 1);
            tex.needsUpdate = true;
            const m = new THREE.Mesh(new THREE.PlaneGeometry(w, d), new THREE.MeshStandardMaterial({ map: tex, roughness: 0.7 }));
            m.rotation.x = -Math.PI / 2;
            if (d > w) m.rotation.z = Math.PI / 2;
            m.geometry = d > w ? new THREE.PlaneGeometry(d, w) : m.geometry;
            m.position.set(x, 0.013, z);
            g.add(m);
        };
        edge(3.1, 0.1, 0, -0.55);
        edge(3.1, 0.1, 0, 0.55);
        edge(0.1, 1.2, -1.55, 0);
        edge(0.1, 1.2, 1.55, 0);
        // Papan berdiri kecil di tengah lahan
        cyl(0.025, 0.025, 1.3, 8, mat(0x6b7280, { metalness: 0.6 }), 0, 0.65, 0, g);
        cyl(0.18, 0.2, 0.04, 16, mat(0x374151), 0, 0.02, 0, g);
        const board = sign(0, 0, 0, 'LAHAN RAK\nTERSEDIA', '#facc15', '#1f1633', g);
        board.position.set(0, 1.35, 0.03);
        board.scale.setScalar(0.85);
        g.position.set(rx, 0, rz);
        scene.add(g);
        lots[idx] = g;
    }
    for (let i = racks.length; i < RACK_POS.length; i++) buildLot(i);

    function removeLot(idx) {
        const g = lots[idx];
        if (!g) return;
        scene.remove(g);
        g.traverse((o) => {
            if (o.geometry) o.geometry.dispose();
            if (o.material) {
                if (o.material.map) o.material.map.dispose();
                o.material.dispose();
            }
        });
        lots[idx] = null;
    }

    // ------------------------------------------------------------------
    // Papan "+N gudang lain" di dinding: gudang ke-5 dst. tidak punya rak di kantor 3D.
    // ------------------------------------------------------------------
    let overflowSign = null;
    function updateOverflow(total) {
        const extra = total - RACK_POS.length;
        if (overflowSign) {
            scene.remove(overflowSign);
            overflowSign.material.map.dispose();
            overflowSign.material.dispose();
            overflowSign.geometry.dispose();
            overflowSign = null;
        }
        if (extra <= 0) return;
        overflowSign = sign(ROOM.splitX + 0.07, -0.4, Math.PI / 2, '+' + extra + ' GUDANG\nLAIN', '#1f1633', '#c2ef4e');
        overflowSign.scale.setScalar(1.2);
        overflowSign.position.y = 1.15; // tertempel di sekat kaca (tinggi ±1,65 m)
    }
    let warehouseCount = totalWarehouses;
    updateOverflow(warehouseCount);

    // Debu kecil saat bagian rak mendarat
    const puffs = [];
    const puffMat = new THREE.MeshBasicMaterial({ color: 0xd6d3d1, transparent: true, opacity: 0.6, depthWrite: false });
    const puffGeo = new THREE.SphereGeometry(0.12, 8, 6);
    function puff(x, y, z, n) {
        for (let i = 0; i < (n || 5); i++) {
            const m = new THREE.Mesh(puffGeo, puffMat.clone());
            const a = (i / (n || 5)) * Math.PI * 2 + rand();
            m.position.set(x + Math.cos(a) * 0.3, y + 0.05, z + Math.sin(a) * 0.2);
            m.userData.v = [Math.cos(a) * 0.6, 0.35 + rand() * 0.3, Math.sin(a) * 0.4];
            m.userData.start = performance.now();
            scene.add(m);
            puffs.push(m);
        }
    }

    /**
     * Gudang baru dibuat (dari chat agen): bangun raknya di lahan kosong berikutnya dengan animasi.
     * Mengembalikan rak baru, atau null bila slot penuh (hanya papan "+N gudang lain" yang bertambah).
     */
    function addWarehouse(wh) {
        if (racks.some((r) => String(r.id) === String(wh.id))) return null;
        // Rak contoh (gudang belum ada sama sekali) diganti oleh gudang asli pertama.
        const placeholder = racks.find((r) => String(r.id) === '0');
        if (placeholder) {
            scene.remove(placeholder.group);
            if (placeholder.shadow) scene.remove(placeholder.shadow);
            if (placeholder.tagEl) placeholder.tagEl.remove();
            racks.splice(racks.indexOf(placeholder), 1);
            warehouseCount = 0;
            buildLot(placeholder.slot);
        }
        warehouseCount += 1;
        const used = racks.map((r) => r.slot);
        const idx = RACK_POS.findIndex((_, i) => !used.includes(i));
        if (idx < 0) {
            updateOverflow(warehouseCount);
            return null;
        }
        removeLot(idx);
        const rack = buildRack(wh, idx, { fresh: true, animate: !reduceMotion });
        const [rx, rz] = RACK_POS[idx];
        if (!reduceMotion) puff(rx, 0, rz, 8);
        return rack;
    }

    function updateBuild(r, now) {
        const b = r.build;
        const e = (now - b.start) / 1000;
        b.frame.scale.y = Math.max(0.001, easeOutBounce(Math.min(1, e / 1.0)));
        b.levels.forEach((lv, k) => {
            const at = 1.0 + k * 0.45;
            const p = Math.min(1, Math.max(0, (e - at) / 0.5));
            lv.visible = e >= at;
            lv.position.y = (1 - easeOutBounce(p)) * 1.4;
            if (p >= 1 && !b.landed[k]) {
                b.landed[k] = true;
                puff(r.rx + (k % 2 ? 1.1 : -1.1), k < 3 ? [0.1, 0.93, 1.76][k] : 2.58, r.rz, 3);
            }
        });
        const pe = Math.min(1, Math.max(0, (e - 3.0) / 0.45));
        b.extras.scale.setScalar(Math.max(0.001, pe < 1 ? pe * (1 + Math.sin(pe * Math.PI) * 0.25) : 1));
        if (e >= 3.0 && r.tagEl) r.tagEl.hidden = false;
        if (e >= 3.6) {
            b.frame.scale.y = 1;
            b.levels.forEach((lv) => { lv.visible = true; lv.position.y = 0; });
            b.extras.scale.setScalar(1);
            r.build = null;
        }
    }

    function slotMatrix(rack, i) {
        const [sx, sy] = SLOTS[i];
        const [rj, rr] = rack.jitter[i];
        tmp.position.set(sx + rj, sy, 0);
        tmp.rotation.set(0, rr, 0);
        tmp.updateMatrix();
        return tmp.matrix.clone();
    }

    function setRackCount(rack, n) {
        rack.count = Math.max(0, Math.min(SLOTS.length, n));
        for (let i = 0; i < rack.count; i++) {
            const m = slotMatrix(rack, i);
            rack.boxesMesh.setMatrixAt(i, m);
            tmp.position.y += 0.212;
            tmp.updateMatrix();
            rack.tapesMesh.setMatrixAt(i, tmp.matrix);
        }
        rack.boxesMesh.count = rack.count;
        rack.tapesMesh.count = rack.count;
        rack.boxesMesh.instanceMatrix.needsUpdate = true;
        rack.tapesMesh.instanceMatrix.needsUpdate = true;
    }

    function slotWorld(rack, i) {
        const [sx, sy] = SLOTS[Math.min(SLOTS.length - 1, i)];
        return new THREE.Vector3(rack.rx + sx, sy, rack.rz);
    }

    // ------------------------------------------------------------------
    // Forklift
    // ------------------------------------------------------------------
    const forklift = new THREE.Group();
    const fkBody = mat(0xfacc15, { roughness: 0.35, metalness: 0.25 });
    const fkDark = mat(0x1f2937, { roughness: 0.55, metalness: 0.3 });
    rbox(0.92, 0.44, 1.22, 0.08, fkBody, 0, 0.44, -0.1, forklift);
    rbox(0.88, 0.38, 0.36, 0.08, fkDark, 0, 0.52, -0.66, forklift);
    rbox(0.42, 0.1, 0.42, 0.05, mat(0x111827, { roughness: 0.9 }), 0, 0.72, -0.15, forklift);
    rbox(0.42, 0.42, 0.08, 0.05, mat(0x111827, { roughness: 0.9 }), 0, 0.95, -0.36, forklift);
    [[-0.4, 0.35], [0.4, 0.35], [-0.4, -0.55], [0.4, -0.55]].forEach(([px, pz]) => box(0.05, 1.12, 0.05, fkDark, px, 1.17, pz, forklift));
    rbox(0.92, 0.05, 1.02, 0.03, fkDark, 0, 1.74, -0.1, forklift);
    const steering = cyl(0.12, 0.12, 0.02, 20, mat(0x111827), 0, 1.05, 0.18, forklift);
    steering.rotation.x = 1.1;
    const wheelMat = mat(0x111827, { roughness: 0.95 });
    const hubMat = mat(0x9ca3af, { metalness: 0.8, roughness: 0.3 });
    const wheels = [];
    [[-0.47, 0.25, 0.23], [0.47, 0.25, 0.23], [-0.47, -0.45, 0.19], [0.47, -0.45, 0.19]].forEach(([px, pz, r]) => {
        const w = new THREE.Group();
        const tire = cyl(r, r, 0.17, 20, wheelMat, 0, 0, 0, w);
        tire.rotation.z = Math.PI / 2;
        const hub = cyl(r * 0.5, r * 0.5, 0.18, 12, hubMat, 0, 0, 0, w);
        hub.rotation.z = Math.PI / 2;
        w.position.set(px, r, pz);
        forklift.add(w);
        wheels.push(w);
    });
    box(0.06, 1.65, 0.06, fkDark, -0.3, 0.87, 0.56, forklift);
    box(0.06, 1.65, 0.06, fkDark, 0.3, 0.87, 0.56, forklift);
    box(0.66, 0.04, 0.04, fkDark, 0, 1.68, 0.56, forklift);
    const carriage = new THREE.Group();
    box(0.7, 0.32, 0.05, fkDark, 0, 0.2, 0, carriage);
    box(0.09, 0.03, 0.82, mat(0xa3a3a3, { metalness: 0.8, roughness: 0.3 }), -0.2, 0.05, 0.41, carriage);
    box(0.09, 0.03, 0.82, mat(0xa3a3a3, { metalness: 0.8, roughness: 0.3 }), 0.2, 0.05, 0.41, carriage);
    const carriedBox = cardboardBox(carriage, 0, 0.28, 0.45, 1);
    carriedBox.visible = false;
    carriage.position.set(0, 0.05, 0.62);
    forklift.add(carriage);
    const fkLight = new THREE.MeshStandardMaterial({ color: 0xf97316, emissive: 0xf97316, emissiveIntensity: 0.2 });
    addMesh(new THREE.SphereGeometry(0.07, 12, 8), fkLight, 0, 1.82, -0.4, forklift, false);
    const headlight = new THREE.MeshStandardMaterial({ color: 0xfffbeb, emissive: 0xfff3c4, emissiveIntensity: 0.4 });
    box(0.12, 0.08, 0.02, headlight, -0.3, 0.6, 0.5, forklift, false);
    box(0.12, 0.08, 0.02, headlight, 0.3, 0.6, 0.5, forklift, false);
    const fkShadow = contactShadow(0, 0, 1.6, 2.0, 0.55, forklift);
    fkShadow.position.set(0, 0.02, 0);
    forklift.position.set(FK_HOME.x, 0, FK_HOME.z);
    forklift.rotation.y = Math.PI;
    forklift.userData.dynamic = true;
    scene.add(forklift);

    const fk = { queue: [], busy: false, lift: 0.05, liftTarget: 0.05 };
    const FK_SPEED = 2.4;

    function forkliftGo(points) {
        fk.queue.push(...points);
        fk.busy = true;
    }

    const flyers = [];
    function flyBox(from, to, onDone) {
        const g = new THREE.Group();
        cardboardBox(g, 0, 0, 0, 1);
        g.position.copy(from);
        scene.add(g);
        flyers.push({ g, from: from.clone(), to: to.clone(), start: performance.now(), duration: reduceMotion ? 10 : 700, onDone });
    }

    /** Animasi barang masuk/keluar rak dengan forklift. */
    function deliver(direction, rack, onFocus) {
        if (!rack) return;
        if (onFocus) onFocus(rack.rx, rack.rz + 1);
        const front = { x: rack.frontX, z: rack.frontZ };
        const back = { x: rack.frontX, z: rack.frontZ + 1.3, reverse: true };
        const topSlot = Math.max(0, rack.count - 1);
        const liftTo = direction === 'out' ? Math.max(0.05, SLOTS[topSlot][1] - 0.25) : Math.max(0.05, SLOTS[Math.min(SLOTS.length - 1, rack.count)][1] - 0.25);

        if (direction === 'out') {
            forkliftGo([
                { x: rack.frontX, z: rack.frontZ + 1.5 },
                front,
                { lift: liftTo },
                { call: () => { setRackCount(rack, rack.count - 1); carriedBox.visible = true; rack.flashUntil = performance.now() + 2000; } },
                { lift: 0.05 },
                back,
                LOAD_POINT,
                { call: () => { carriedBox.visible = false; } },
                { x: FK_HOME.x, z: FK_HOME.z, rot: Math.PI }
            ]);
        } else {
            forkliftGo([
                LOAD_POINT,
                { call: () => { carriedBox.visible = true; } },
                { x: rack.frontX, z: rack.frontZ + 1.5 },
                front,
                { lift: liftTo },
                {
                    call: () => {
                        carriedBox.visible = false;
                        const start = new THREE.Vector3();
                        carriedBox.getWorldPosition(start);
                        const end = slotWorld(rack, rack.count);
                        flyBox(start, end, () => { setRackCount(rack, rack.count + 1); rack.flashUntil = performance.now() + 2000; });
                    }
                },
                { lift: 0.05 },
                back,
                { x: FK_HOME.x, z: FK_HOME.z, rot: Math.PI }
            ]);
        }
    }

    function updateForklift(t, dt) {
        fk.lift += (fk.liftTarget - fk.lift) * Math.min(1, dt * 3.5);
        carriage.position.y = fk.lift;
        fkLight.emissiveIntensity = fk.busy ? 0.6 + Math.sin(t * 10) * 0.45 : 0.15;
        headlight.emissiveIntensity = fk.busy ? 1.2 : 0.4;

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
            if (Math.abs(fk.lift - cur.lift) < 0.03 || reduceMotion) fk.queue.shift();
            return;
        }
        const dx = cur.x - forklift.position.x;
        const dz = cur.z - forklift.position.z;
        const dist = Math.hypot(dx, dz);
        if (dist < 0.05) {
            if (cur.rot !== undefined) forklift.rotation.y = angleLerp(forklift.rotation.y, cur.rot, Math.min(1, dt * 4));
            if (cur.rot === undefined || Math.abs(angleDiff(forklift.rotation.y, cur.rot)) < 0.04 || reduceMotion) fk.queue.shift();
            return;
        }
        let heading = Math.atan2(dx, dz);
        if (cur.reverse) heading += Math.PI;
        const turn = angleDiff(forklift.rotation.y, heading);
        forklift.rotation.y = angleLerp(forklift.rotation.y, heading, Math.min(1, dt * 4.5));
        // Pelan saat masih berbelok tajam
        const speed = FK_SPEED * (Math.abs(turn) > 0.6 ? 0.35 : 1) * (reduceMotion ? 4 : 1);
        const step = Math.min(dist, speed * dt);
        forklift.position.x += (dx / dist) * step;
        forklift.position.z += (dz / dist) * step;
        wheels.forEach((w) => { w.rotation.x += (cur.reverse ? -1 : 1) * step / 0.22; });
    }

    // ------------------------------------------------------------------
    // Truk pengantar (datang saat pesanan pembelian dibuat)
    // ------------------------------------------------------------------
    const truck = new THREE.Group();
    const truckBody = mat(0xf8fafc, { roughness: 0.4, metalness: 0.1 });
    rbox(2.2, 2.0, 4.2, 0.08, truckBody, 0, 1.45, -0.6, truck);
    const brand = canvasTexture(512, 256, (g, w, h) => {
        g.fillStyle = '#f8fafc';
        g.fillRect(0, 0, w, h);
        g.fillStyle = '#6a5fc1';
        g.fillRect(0, h - 50, w, 50);
        g.fillStyle = '#1f1633';
        g.font = 'bold 70px "Space Grotesk", Rubik, sans-serif';
        g.fillText('Agenstok', 40, 120);
        g.font = '32px Rubik, sans-serif';
        g.fillStyle = '#5a546b';
        g.fillText('Pengiriman Supplier', 44, 170);
    });
    const side = new THREE.Mesh(new THREE.PlaneGeometry(4.0, 1.8), new THREE.MeshStandardMaterial({ map: brand.tex, roughness: 0.5 }));
    side.position.set(1.105, 1.45, -0.6);
    side.rotation.y = Math.PI / 2;
    truck.add(side);
    const side2 = side.clone();
    side2.position.x = -1.105;
    side2.rotation.y = -Math.PI / 2;
    truck.add(side2);
    rbox(2.1, 1.5, 1.4, 0.15, mat(0x6a5fc1, { roughness: 0.35, metalness: 0.2 }), 0, 1.15, 2.2, truck);
    box(1.9, 0.6, 0.05, new THREE.MeshPhysicalMaterial({ color: 0x9fd3ff, roughness: 0.05, metalness: 0.3, clearcoat: 1 }), 0, 1.5, 2.92, truck, false);
    box(2.2, 0.35, 5.8, mat(0x1f2937, { metalness: 0.4 }), 0, 0.42, 0.1, truck);
    const truckWheels = [];
    [[-1.05, 2.1], [1.05, 2.1], [-1.05, -1.3], [1.05, -1.3], [-1.05, -2.2], [1.05, -2.2]].forEach(([px, pz]) => {
        const w = new THREE.Group();
        const tire = cyl(0.42, 0.42, 0.32, 20, wheelMat, 0, 0, 0, w);
        tire.rotation.z = Math.PI / 2;
        const hub = cyl(0.2, 0.2, 0.34, 12, hubMat, 0, 0, 0, w);
        hub.rotation.z = Math.PI / 2;
        w.position.set(px, 0.42, pz);
        truck.add(w);
        truckWheels.push(w);
    });
    const tailMat = new THREE.MeshStandardMaterial({ color: 0xef4444, emissive: 0xef4444, emissiveIntensity: 0.3 });
    box(0.25, 0.12, 0.04, tailMat, -0.8, 0.6, -2.72, truck, false);
    box(0.25, 0.12, 0.04, tailMat, 0.8, 0.6, -2.72, truck, false);
    const truckShadow = contactShadow(0, 0, 3.0, 6.5, 0.55, truck);
    truckShadow.position.y = 0.02;
    const TRUCK_PARK = { x: 8.9, z: 9.9 };
    const TRUCK_AWAY = { x: 8.9, z: 30 };
    truck.position.set(TRUCK_AWAY.x, -0.3, TRUCK_AWAY.z);
    truck.visible = false;
    truck.userData.dynamic = true;
    scene.add(truck);
    const tr = { phase: 'away', timer: 0 };

    function callTruck() {
        if (tr.phase !== 'away') {
            tr.timer = 6;
            return;
        }
        truck.visible = true;
        truck.position.set(TRUCK_AWAY.x, -0.3, TRUCK_AWAY.z);
        truck.rotation.y = 0; // kabin menghadap +z, mundur ke arah gudang
        tr.phase = 'arriving';
        tr.timer = 6;
    }

    function updateTruck(t, dt) {
        if (tr.phase === 'away') return;
        tailMat.emissiveIntensity = tr.phase === 'arriving' ? 0.6 + Math.abs(Math.sin(t * 6)) * 0.8 : 0.3;
        if (tr.phase === 'arriving' || tr.phase === 'leaving') {
            const target = tr.phase === 'arriving' ? TRUCK_PARK : TRUCK_AWAY;
            const dz = target.z - truck.position.z;
            const v = Math.max(0.8, Math.min(6, Math.abs(dz) * 0.9)) * (reduceMotion ? 5 : 1);
            const step = Math.sign(dz) * Math.min(Math.abs(dz), v * dt);
            truck.position.z += step;
            // Naik ke pelataran beton (permukaan -0,02) dari jalan (-0,3)
            const k = Math.min(1, Math.max(0, (13.4 - truck.position.z) / 1.0));
            truck.position.y = -0.3 + k * 0.28;
            truckWheels.forEach((w) => { w.rotation.x += step / 0.42; });
            if (Math.abs(dz) < 0.03) {
                if (tr.phase === 'arriving') {
                    tr.phase = 'parked';
                } else {
                    tr.phase = 'away';
                    truck.visible = false;
                }
            }
        } else if (tr.phase === 'parked') {
            tr.timer -= dt;
            if (tr.timer <= 0) tr.phase = 'leaving';
        }
    }

    function tick(t, now, dt) {
        updateForklift(t, dt);
        updateTruck(t, dt);
        for (let i = puffs.length - 1; i >= 0; i--) {
            const m = puffs[i];
            const age = (now - m.userData.start) / 1000;
            const [vx, vy, vz] = m.userData.v;
            m.position.x += vx * dt;
            m.position.y += vy * dt;
            m.position.z += vz * dt;
            m.scale.setScalar(1 + age * 2.2);
            m.material.opacity = Math.max(0, 0.6 * (1 - age / 1.1));
            if (age > 1.1) {
                scene.remove(m);
                m.material.dispose();
                puffs.splice(i, 1);
            }
        }
        racks.forEach((r) => {
            if (r.build) updateBuild(r, now);
            const active = now < r.flashUntil;
            r.highlight.material.opacity = active ? 0.3 + Math.sin(t * 8) * 0.14 : 0;
            const pulse = r.alert ? 0.5 + Math.abs(Math.sin(t * 3)) * 1.1 : 0.85;
            r.beaconMat.emissiveIntensity = pulse;
            if (r.beaconLight) r.beaconLight.intensity = r.alert ? Math.abs(Math.sin(t * 3)) * 2.2 : 0;
        });
        for (let i = flyers.length - 1; i >= 0; i--) {
            const f = flyers[i];
            const p = Math.min(1, (now - f.start) / f.duration);
            f.g.position.x = f.from.x + (f.to.x - f.from.x) * p;
            f.g.position.z = f.from.z + (f.to.z - f.from.z) * p;
            const fall = easeOutBounce(p);
            f.g.position.y = f.from.y + (f.to.y - f.from.y) * fall + Math.sin(p * Math.PI) * 0.35 * (1 - p);
            if (p >= 1) {
                scene.remove(f.g);
                flyers.splice(i, 1);
                if (f.onDone) f.onDone();
            }
        }
    }

    return { racks, deliver, callTruck, tick, forklift, logisticsScreen, addWarehouse };
}
