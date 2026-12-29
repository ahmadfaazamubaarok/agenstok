import * as THREE from 'three';
import { createScreen } from './screens.js';

/**
 * Gedung kantor + halaman luar: lantai, dinding, jendela, perabot kantor, papan rapat, TV angka,
 * dan pencahayaan siang/malam mengikuti jam WIB.
 */
export const ROOM = { minX: -11, maxX: 11, minZ: -7, maxZ: 7, splitX: 2.2, wallH: 2.6 };
export const MEET = { x: -3.4, z: 0.4 };
export const BOARD_SPOT = [-3.4, -5.7];

export function buildRoom(ctx) {
    const { scene, kit, nav, data } = ctx;
    const { mat, box, cyl, rbox, canvasTexture, contactShadow, rand, addMesh } = kit;
    const lampMats = [];
    const screens = [];
    const deskScreens = {};

    // ------------------------------------------------------------------
    // Langit, halaman, pepohonan
    // ------------------------------------------------------------------
    const sky = canvasTexture(16, 256, () => {});
    scene.background = sky.tex;

    const grass = canvasTexture(256, 256, (g, w, h) => {
        g.fillStyle = '#7fae5b';
        g.fillRect(0, 0, w, h);
        for (let i = 0; i < 2200; i++) {
            const v = rand();
            g.fillStyle = v > 0.5 ? 'rgba(98,150,70,0.5)' : 'rgba(150,190,100,0.45)';
            g.fillRect(rand() * w, rand() * h, 2, 3);
        }
    }, 18, 18);
    const ground = new THREE.Mesh(new THREE.PlaneGeometry(90, 90), new THREE.MeshStandardMaterial({ map: grass.tex, roughness: 1 }));
    ground.rotation.x = -Math.PI / 2;
    ground.position.y = -0.32;
    ground.receiveShadow = true;
    scene.add(ground);

    // Pelataran beton & jalan masuk truk di depan gudang
    box(24, 0.3, 20, mat(0xb8bcc4, { roughness: 0.95 }), 0, -0.17, 2.9, scene, false).receiveShadow = true;
    const road = new THREE.Mesh(new THREE.PlaneGeometry(4.2, 30), mat(0x3f4451, { roughness: 0.95 }));
    road.rotation.x = -Math.PI / 2;
    road.position.set(8.9, -0.3, 24);
    road.receiveShadow = true;
    scene.add(road);
    for (let i = 0; i < 6; i++) {
        box(0.12, 0.01, 1.2, mat(0xf8fafc), 8.9, -0.29, 12 + i * 3, scene, false);
    }

    function tree(x, z, s) {
        const g = new THREE.Group();
        cyl(0.12, 0.18, 1.3, 8, mat(0x7c5a3a, { roughness: 0.9 }), 0, 0.65, 0, g);
        const leaf = [mat(0x4f8f3f, { roughness: 0.9, flatShading: true }), mat(0x5fa64a, { roughness: 0.9, flatShading: true })];
        [[0, 1.75, 0, 0.85], [0.35, 1.45, 0.2, 0.6], [-0.3, 1.5, -0.2, 0.62], [0.05, 2.25, 0.05, 0.55]].forEach(([lx, ly, lz, r], i) => {
            addMesh(new THREE.IcosahedronGeometry(r, 1), leaf[i % 2], lx, ly, lz, g);
        });
        g.position.set(x, -0.32, z);
        g.scale.setScalar(s);
        g.rotation.y = rand() * Math.PI;
        scene.add(g);
    }
    [[-14, -9, 1.2], [-15, -2, 1.0], [-14.5, 5, 1.3], [-6, -10.5, 1.1], [1, -10.2, 0.9], [7, -10.6, 1.25], [14, -8, 1.1], [14.5, -1, 1.0], [14, 6, 1.2], [-9, 11.5, 1.0], [-2, 12, 1.15], [4, 11.6, 0.9], [-13, 10, 1.1]].forEach(([x, z, s]) => tree(x, z, s));
    for (let i = 0; i < 14; i++) {
        const bx = -12 + i * 1.6;
        if (bx > 6.2 && bx < 11.6) continue;
        addMesh(new THREE.IcosahedronGeometry(0.35, 1), mat(0x5c9a45, { flatShading: true, roughness: 0.9 }), bx, -0.1, 10.4, scene);
    }

    // ------------------------------------------------------------------
    // Lantai & dinding gedung
    // ------------------------------------------------------------------
    box(22.4, 0.32, 14.4, mat(0x2a2140), 0, -0.16, 0, scene, false).receiveShadow = true;

    const wood = canvasTexture(1024, 1024, (g, w, h) => {
        const tones = ['#cfa877', '#d6b385', '#c89f6d', '#dcbd90', '#d2ad7e'];
        const plankH = h / 10;
        for (let row = 0; row < 10; row++) {
            let x = -((row * 137) % 260);
            while (x < w) {
                const len = 220 + rand() * 200;
                g.fillStyle = tones[Math.floor(rand() * tones.length)];
                g.fillRect(x, row * plankH, len, plankH);
                for (let k = 0; k < 9; k++) {
                    g.strokeStyle = 'rgba(110,70,35,' + (0.05 + rand() * 0.08) + ')';
                    g.lineWidth = 1 + rand() * 2;
                    g.beginPath();
                    const yy = row * plankH + 5 + rand() * (plankH - 10);
                    g.moveTo(x + 4, yy);
                    g.bezierCurveTo(x + len * 0.3, yy + (rand() - 0.5) * 6, x + len * 0.7, yy + (rand() - 0.5) * 6, x + len - 4, yy + (rand() - 0.5) * 4);
                    g.stroke();
                }
                g.strokeStyle = 'rgba(70,45,20,0.35)';
                g.lineWidth = 2;
                g.strokeRect(x + 1, row * plankH + 1, len - 2, plankH - 2);
                x += len;
            }
        }
    }, 3, 2.2);
    const officeFloor = new THREE.Mesh(
        new THREE.PlaneGeometry(ROOM.splitX - ROOM.minX, 14),
        new THREE.MeshStandardMaterial({ map: wood.tex, roughness: 0.42, metalness: 0.02 })
    );
    officeFloor.rotation.x = -Math.PI / 2;
    officeFloor.position.set((ROOM.minX + ROOM.splitX) / 2, 0.001, 0);
    officeFloor.receiveShadow = true;
    scene.add(officeFloor);

    const concrete = canvasTexture(1024, 1024, (g, w, h) => {
        g.fillStyle = '#c3c8d0';
        g.fillRect(0, 0, w, h);
        for (let i = 0; i < 9000; i++) {
            const v = 160 + Math.floor(rand() * 60);
            g.fillStyle = 'rgba(' + v + ',' + v + ',' + (v + 6) + ',0.3)';
            g.fillRect(rand() * w, rand() * h, 2, 2);
        }
        for (let i = 0; i < 18; i++) {
            const grad = g.createRadialGradient(rand() * w, rand() * h, 2, rand() * w, rand() * h, 90 + rand() * 120);
            grad.addColorStop(0, 'rgba(120,125,135,0.10)');
            grad.addColorStop(1, 'rgba(120,125,135,0)');
            g.fillStyle = grad;
            g.fillRect(0, 0, w, h);
        }
        g.strokeStyle = 'rgba(95,105,120,0.35)';
        g.lineWidth = 3;
        for (let i = 0; i <= 4; i++) {
            g.beginPath(); g.moveTo(i * w / 4, 0); g.lineTo(i * w / 4, h); g.stroke();
            g.beginPath(); g.moveTo(0, i * h / 4); g.lineTo(w, i * h / 4); g.stroke();
        }
    }, 2, 3);
    const whFloor = new THREE.Mesh(
        new THREE.PlaneGeometry(ROOM.maxX - ROOM.splitX, 14),
        new THREE.MeshStandardMaterial({ map: concrete.tex, roughness: 0.82, metalness: 0.05 })
    );
    whFloor.rotation.x = -Math.PI / 2;
    whFloor.position.set((ROOM.maxX + ROOM.splitX) / 2, 0.002, 0);
    whFloor.receiveShadow = true;
    scene.add(whFloor);

    const H = ROOM.wallH;
    const paint = canvasTexture(256, 256, (g, w, h) => {
        g.fillStyle = '#f4f0fa';
        g.fillRect(0, 0, w, h);
        for (let i = 0; i < 1500; i++) {
            g.fillStyle = 'rgba(120,100,160,0.035)';
            g.fillRect(rand() * w, rand() * h, 3, 3);
        }
    }, 6, 1);
    const wallMat = new THREE.MeshStandardMaterial({ map: paint.tex, roughness: 0.9 });
    box(ROOM.splitX - ROOM.minX, H, 0.2, wallMat, (ROOM.minX + ROOM.splitX) / 2, H / 2, ROOM.minZ - 0.1);
    box(ROOM.maxX - ROOM.splitX, H, 0.2, mat(0xd6dde6, { roughness: 0.85 }), (ROOM.maxX + ROOM.splitX) / 2, H / 2, ROOM.minZ - 0.1);
    box(0.2, H, 14.4, wallMat, ROOM.minX - 0.1, H / 2, 0);
    box(ROOM.splitX - ROOM.minX, 0.16, 0.04, mat(0x6a5fc1), (ROOM.minX + ROOM.splitX) / 2, 0.08, ROOM.minZ + 0.02, scene, false);
    box(0.04, 0.16, 14, mat(0x6a5fc1), ROOM.minX + 0.02, 0.08, 0, scene, false);
    box(22.2, 0.1, 0.28, mat(0x1f1633), 0, H, ROOM.minZ - 0.1, scene, false);
    box(0.28, 0.1, 14.4, mat(0x1f1633), ROOM.minX - 0.1, H, 0, scene, false);
    // Pilar sudut depan
    box(0.3, H, 0.3, mat(0x1f1633), ROOM.minX - 0.05, H / 2, ROOM.maxZ - 0.05);
    box(0.3, H, 0.3, mat(0x1f1633), ROOM.maxX - 0.05, H / 2, ROOM.minZ - 0.05);

    // Jendela kantor (kaca memancarkan warna langit)
    const glassMat = new THREE.MeshStandardMaterial({ color: 0xbfe3ff, emissive: 0x9fd3ff, emissiveIntensity: 0.6, roughness: 0.05, metalness: 0.2 });
    [-9.4, -6.2, -0.6].forEach((wx) => {
        rbox(1.75, 1.25, 0.08, 0.04, mat(0x1f1633), wx, 1.5, ROOM.minZ + 0.03, scene, false);
        box(1.58, 1.08, 0.04, glassMat, wx, 1.5, ROOM.minZ + 0.07, scene, false);
        box(0.05, 1.08, 0.05, mat(0x1f1633), wx, 1.5, ROOM.minZ + 0.09, scene, false);
        box(1.58, 0.05, 0.05, mat(0x1f1633), wx, 1.62, ROOM.minZ + 0.09, scene, false);
        rbox(1.9, 0.06, 0.2, 0.02, mat(0xffffff), wx, 0.87, ROOM.minZ + 0.11, scene, false);
        // Tirai gulung tipis
        box(1.7, 0.12, 0.08, mat(0xe8e2f5), wx, 2.18, ROOM.minZ + 0.1, scene, false);
    });

    // Pintu kantor
    rbox(0.08, 2.05, 1.12, 0.03, mat(0x8a6342, { roughness: 0.55 }), ROOM.minX + 0.04, 1.03, 1.4);
    box(0.04, 1.8, 0.08, mat(0x6b4c32), ROOM.minX + 0.09, 1.0, 0.86, scene, false);
    cyl(0.035, 0.035, 0.16, 10, mat(0xd1d5db, { metalness: 0.8, roughness: 0.25 }), ROOM.minX + 0.12, 1.0, 1.8).rotation.z = Math.PI / 2;

    // Partisi kaca kantor–gudang dengan bingkai
    const partitionGlass = new THREE.MeshPhysicalMaterial({ color: 0xd7e3ff, transparent: true, opacity: 0.22, roughness: 0.05, metalness: 0, transmission: 0, clearcoat: 1 });
    [[-7, -1.4], [1.4, 7]].forEach(([z0, z1]) => {
        const len = z1 - z0;
        const czz = (z0 + z1) / 2;
        box(0.06, 1.6, len, partitionGlass, ROOM.splitX, 0.85, czz, scene, false);
        box(0.12, 0.07, len, mat(0x1f1633, { metalness: 0.4, roughness: 0.4 }), ROOM.splitX, 1.66, czz, scene, false);
        box(0.12, 0.07, len, mat(0x1f1633, { metalness: 0.4, roughness: 0.4 }), ROOM.splitX, 0.04, czz, scene, false);
        for (let p = z0; p <= z1 + 0.01; p += len / Math.max(1, Math.round(len / 1.4))) {
            box(0.08, 1.66, 0.06, mat(0x1f1633, { metalness: 0.4, roughness: 0.4 }), ROOM.splitX, 0.83, p, scene, false);
        }
        nav.blockRect(ROOM.splitX, czz, 0.1, len, 0.18);
    });
    // Tulisan pintu tengah
    const doorSign = canvasTexture(256, 64, (g, w, h) => {
        g.fillStyle = '#1f1633';
        g.fillRect(0, 0, w, h);
        g.fillStyle = '#c2ef4e';
        g.font = 'bold 34px Rubik, sans-serif';
        g.textAlign = 'center';
        g.fillText('GUDANG →', w / 2, 44);
    });
    const ds = new THREE.Mesh(new THREE.PlaneGeometry(0.9, 0.22), new THREE.MeshBasicMaterial({ map: doorSign.tex }));
    ds.position.set(ROOM.splitX - 0.04, 1.86, 0);
    ds.rotation.y = -Math.PI / 2;
    scene.add(ds);

    // Batas luar untuk peta jalan
    nav.blockRect(0, ROOM.minZ - 0.1, 22.4, 0.3, 0.2);
    nav.blockRect(ROOM.minX - 0.1, 0, 0.3, 14.4, 0.2);

    // Jam dinding
    const clock = new THREE.Group();
    cyl(0.3, 0.3, 0.05, 40, mat(0xffffff), 0, 0, 0, clock, false).rotation.x = Math.PI / 2;
    clock.add(new THREE.Mesh(new THREE.TorusGeometry(0.3, 0.03, 10, 40), mat(0x1f1633, { metalness: 0.5, roughness: 0.3 })));
    for (let i = 0; i < 12; i++) {
        const a = (i / 12) * Math.PI * 2;
        box(0.012, i % 3 ? 0.03 : 0.06, 0.01, mat(0x1f1633), Math.sin(a) * 0.24, Math.cos(a) * 0.24, 0.03, clock, false).rotation.z = -a;
    }
    const hourHand = box(0.03, 0.15, 0.015, mat(0x1f1633), 0, 0, 0.04, clock, false);
    const minuteHand = box(0.02, 0.23, 0.015, mat(0x6a5fc1), 0, 0, 0.05, clock, false);
    const secondHand = box(0.008, 0.25, 0.01, mat(0xef4444), 0, 0, 0.06, clock, false);
    hourHand.geometry.translate(0, 0.075, 0);
    minuteHand.geometry.translate(0, 0.11, 0);
    secondHand.geometry.translate(0, 0.1, 0);
    clock.position.set(-7.8, 2.05, ROOM.minZ + 0.07);
    clock.userData.dynamic = true;
    scene.add(clock);

    // Logo Agenstok di dinding belakang
    const logo = canvasTexture(512, 160, (g, w, h) => {
        g.clearRect(0, 0, w, h);
        g.fillStyle = '#1f1633';
        g.beginPath();
        g.roundRect(4, 4, w - 8, h - 8, 26);
        g.fill();
        g.fillStyle = '#c2ef4e';
        g.beginPath();
        g.roundRect(26, 34, 92, 92, 20);
        g.fill();
        g.fillStyle = '#1f1633';
        g.font = 'bold 64px "Space Grotesk", Rubik, sans-serif';
        g.fillText('A', 50, 104);
        g.fillStyle = '#ffffff';
        g.font = 'bold 66px "Space Grotesk", Rubik, sans-serif';
        g.fillText('Agenstok', 140, 104);
    });
    const logoMesh = new THREE.Mesh(new THREE.PlaneGeometry(1.6, 0.5), new THREE.MeshStandardMaterial({ map: logo.tex, transparent: true, roughness: 0.4, emissive: 0xffffff, emissiveMap: logo.tex, emissiveIntensity: 0.35 }));
    logoMesh.position.set(1.2, 1.75, ROOM.minZ + 0.07);
    scene.add(logoMesh);

    // AC dinding
    const ac = new THREE.Group();
    rbox(1.0, 0.3, 0.24, 0.06, mat(0xf8fafc, { roughness: 0.35 }), 0, 0, 0, ac);
    box(0.85, 0.02, 0.02, mat(0x94a3b8), 0, -0.1, 0.12, ac, false);
    const acLed = box(0.03, 0.03, 0.01, new THREE.MeshStandardMaterial({ color: 0x22c55e, emissive: 0x22c55e, emissiveIntensity: 1 }), 0.4, 0.05, 0.125, ac, false);
    ac.position.set(-3.4, 2.38, ROOM.minZ + 0.13);
    scene.add(ac);

    // Poster di dinding kiri
    function poster(z, title, color) {
        const t = canvasTexture(256, 340, (g, w, h) => {
            g.fillStyle = color;
            g.fillRect(0, 0, w, h);
            g.fillStyle = 'rgba(255,255,255,0.18)';
            g.beginPath(); g.arc(w * 0.7, h * 0.35, 90, 0, Math.PI * 2); g.fill();
            g.fillStyle = '#ffffff';
            g.font = 'bold 30px "Space Grotesk", Rubik, sans-serif';
            title.split('\n').forEach((ln, i) => g.fillText(ln, 22, h - 80 + i * 36));
        });
        const frame = rbox(0.06, 1.02, 0.78, 0.02, mat(0x1f1633), ROOM.minX + 0.03, 1.55, z, scene, false);
        frame.castShadow = false;
        const p = new THREE.Mesh(new THREE.PlaneGeometry(0.7, 0.94), new THREE.MeshStandardMaterial({ map: t.tex, roughness: 0.6 }));
        p.position.set(ROOM.minX + 0.07, 1.55, z);
        p.rotation.y = Math.PI / 2;
        scene.add(p);
    }
    poster(4.9, 'Stok tepat,\nbisnis hebat', '#6a5fc1');
    poster(-2.6, 'Manusia +\nAgen AI', '#db2777');

    // ------------------------------------------------------------------
    // Perabot kantor
    // ------------------------------------------------------------------
    function plant(x, z, s, block) {
        const g = new THREE.Group();
        cyl(0.22, 0.16, 0.44, 20, mat(0xf8fafc, { roughness: 0.3 }), 0, 0.22, 0, g);
        cyl(0.2, 0.2, 0.03, 20, mat(0x4a3729, { roughness: 1 }), 0, 0.43, 0, g, false);
        const leafA = mat(0x3f8a43, { roughness: 0.7, flatShading: true });
        const leafB = mat(0x5aa850, { roughness: 0.7, flatShading: true });
        for (let i = 0; i < 9; i++) {
            const a = (i / 9) * Math.PI * 2 + rand();
            const leaf = new THREE.Mesh(new THREE.SphereGeometry(0.16, 8, 6), i % 2 ? leafA : leafB);
            leaf.scale.set(0.55, 0.18, 1.5);
            leaf.position.set(Math.cos(a) * 0.17, 0.62 + rand() * 0.35, Math.sin(a) * 0.17);
            leaf.rotation.set(-0.6 + rand() * 0.3, -a + Math.PI / 2, 0.4);
            leaf.castShadow = true;
            g.add(leaf);
        }
        addMesh(new THREE.IcosahedronGeometry(0.2, 1), leafB, 0, 0.92, 0, g);
        g.position.set(x, 0, z);
        g.scale.setScalar(s || 1);
        scene.add(g);
        contactShadow(x, z, 0.8 * (s || 1), 0.8 * (s || 1), 0.5);
        if (block !== false) nav.blockCircle(x, z, 0.25 * (s || 1));
    }

    function chair(x, z, rotY, color, block) {
        const g = new THREE.Group();
        const fabric = mat(color || 0x2d2545, { roughness: 0.92 });
        rbox(0.52, 0.1, 0.5, 0.06, fabric, 0, 0.48, 0, g);
        rbox(0.5, 0.44, 0.08, 0.05, fabric, 0, 0.76, -0.24, g); // sandaran rendah: kepala staf tidak menabrak
        cyl(0.03, 0.03, 0.4, 10, mat(0x9ca3af, { metalness: 0.8, roughness: 0.25 }), 0, 0.26, 0, g);
        for (let i = 0; i < 5; i++) {
            const a = (i / 5) * Math.PI * 2;
            const leg = box(0.28, 0.03, 0.045, mat(0x334155, { metalness: 0.4, roughness: 0.4 }), Math.cos(a) * 0.13, 0.05, Math.sin(a) * 0.13, g);
            leg.rotation.y = -a;
            addMesh(new THREE.SphereGeometry(0.03, 8, 6), mat(0x111827), Math.cos(a) * 0.26, 0.03, Math.sin(a) * 0.26, g, false);
        }
        box(0.06, 0.04, 0.3, fabric, 0.28, 0.68, -0.02, g);
        box(0.06, 0.04, 0.3, fabric, -0.28, 0.68, -0.02, g);
        g.position.set(x, 0, z);
        g.rotation.y = rotY || 0;
        scene.add(g);
        if (block) nav.blockRect(x, z, 0.5, 0.5, 0.05);
        return g;
    }

    function desk(x, z, opts) {
        const o = Object.assign({ w: 1.9, d: 0.9, screen: 0x6a5fc1, laptop: false }, opts || {});
        const g = new THREE.Group();
        rbox(o.w, 0.06, o.d, 0.05, mat(0xf3ede4, { roughness: 0.45 }), 0, 0.76, 0, g);
        box(o.w - 0.04, 0.02, o.d - 0.04, mat(0xb58a5c, { roughness: 0.6 }), 0, 0.72, 0, g, false);
        const legMat = mat(0x1f1633, { metalness: 0.5, roughness: 0.35 });
        [-1, 1].forEach((sx) => {
            box(0.05, 0.72, 0.05, legMat, sx * (o.w / 2 - 0.08), 0.36, -o.d / 2 + 0.08, g);
            box(0.05, 0.72, 0.05, legMat, sx * (o.w / 2 - 0.08), 0.36, o.d / 2 - 0.08, g);
            box(0.05, 0.05, o.d - 0.16, legMat, sx * (o.w / 2 - 0.08), 0.05, 0, g);
        });
        box(o.w - 0.2, 0.34, 0.025, mat(0xe7e2f3), 0, 0.54, -o.d / 2 + 0.06, g);
        // Laci samping
        rbox(0.42, 0.55, o.d - 0.12, 0.03, mat(0xe7e2f3, { roughness: 0.5 }), o.w / 2 - 0.3, 0.42, 0, g);
        [0.55, 0.35].forEach((dy) => box(0.18, 0.02, 0.02, mat(0x9ca3af, { metalness: 0.7 }), o.w / 2 - 0.3, dy, o.d / 2 - 0.05, g, false));

        let screenMat;
        if (o.role) {
            // Layar hidup: isinya mengikuti pekerjaan staf pemilik meja.
            const live = createScreen(o.kind, Object.keys(deskScreens).length + 1);
            deskScreens[o.role] = live;
            screenMat = live.material;
        } else {
            screenMat = new THREE.MeshStandardMaterial({ color: 0x0b1020, emissive: o.screen, emissiveIntensity: 0.65, roughness: 0.2 });
        }
        screens.push(screenMat);
        if (o.laptop) {
            rbox(0.56, 0.025, 0.38, 0.02, mat(0xcbd5e1, { metalness: 0.7, roughness: 0.3 }), 0, 0.805, 0.24, g);
            const lid = new THREE.Group();
            rbox(0.56, 0.37, 0.02, 0.02, mat(0xcbd5e1, { metalness: 0.7, roughness: 0.3 }), 0, 0.18, 0, lid);
            box(0.51, 0.31, 0.005, screenMat, 0, 0.18, 0.012, lid, false);
            lid.position.set(0, 0.82, 0.05);
            lid.rotation.x = -0.22;
            g.add(lid);
        } else {
            rbox(0.8, 0.48, 0.04, 0.02, mat(0x111827, { metalness: 0.3, roughness: 0.4 }), 0, 1.14, -o.d / 2 + 0.22, g);
            box(0.74, 0.42, 0.005, screenMat, 0, 1.14, -o.d / 2 + 0.243, g, false);
            box(0.05, 0.25, 0.05, mat(0x111827), 0, 0.9, -o.d / 2 + 0.2, g);
            rbox(0.28, 0.02, 0.18, 0.04, mat(0x111827), 0, 0.8, -o.d / 2 + 0.2, g);
            rbox(0.48, 0.02, 0.16, 0.02, mat(0xe5e7eb, { roughness: 0.4 }), -0.05, 0.8, 0.28, g);
            rbox(0.07, 0.025, 0.11, 0.03, mat(0xe5e7eb), 0.3, 0.8, 0.28, g);
        }
        cyl(0.045, 0.04, 0.1, 16, mat(o.screen, { roughness: 0.3 }), -o.w / 2 + 0.25, 0.84, 0.18, g);
        box(0.3, 0.008, 0.22, mat(0xffffff), -o.w / 2 + 0.55, 0.795, 0.12, g, false).rotation.y = 0.2;
        box(0.28, 0.008, 0.2, mat(0xfef3c7), -o.w / 2 + 0.58, 0.802, 0.1, g, false).rotation.y = -0.15;

        g.position.set(x, 0, z);
        scene.add(g);
        contactShadow(x, z, o.w + 0.4, o.d + 0.5, 0.45);
        nav.blockRect(x, z, o.w, o.d, 0.2);
        return g;
    }

    function bookshelf(x, z, rotY) {
        const g = new THREE.Group();
        const frame = mat(0x6b4f3a, { roughness: 0.55 });
        box(1.7, 0.05, 0.42, frame, 0, 0.02, 0, g);
        box(1.7, 0.05, 0.42, frame, 0, 1.95, 0, g);
        box(0.05, 1.95, 0.42, frame, -0.83, 0.98, 0, g);
        box(0.05, 1.95, 0.42, frame, 0.83, 0.98, 0, g);
        box(1.7, 1.95, 0.03, mat(0x5a4130), 0, 0.98, -0.2, g, false);
        const bookColors = [0x6a5fc1, 0xfa7faa, 0xc2ef4e, 0x0284c7, 0xf59e0b, 0x1f1633, 0x14b8a6, 0xef4444];
        [0.5, 0.98, 1.46].forEach((sy, li) => {
            box(1.6, 0.035, 0.4, frame, 0, sy - 0.04, 0, g);
            let bx = -0.74;
            while (bx < 0.7) {
                const bw = 0.05 + rand() * 0.06;
                const bh = 0.24 + rand() * 0.14;
                if (rand() > 0.12) {
                    const b = rbox(bw, bh, 0.28, 0.008, mat(bookColors[Math.floor(rand() * bookColors.length)], { roughness: 0.6 }), bx + bw / 2, sy - 0.02 + bh / 2, 0.02, g);
                    if (rand() > 0.85) b.rotation.z = 0.18;
                }
                bx += bw + 0.008;
            }
            if (li === 1) cyl(0.1, 0.12, 0.18, 14, mat(0x4d9b4a), 0.55, sy + 0.08, 0.02, g);
            if (li === 2) addMesh(new THREE.TorusKnotGeometry(0.07, 0.025, 48, 8), mat(0xc2ef4e, { metalness: 0.6, roughness: 0.2 }), -0.5, sy + 0.12, 0.02, g);
        });
        g.position.set(x, 0, z);
        g.rotation.y = rotY || 0;
        scene.add(g);
        nav.blockRect(x, z, 0.45, 1.75, 0.15);
    }

    function floorLamp(x, z) {
        const g = new THREE.Group();
        cyl(0.2, 0.24, 0.04, 20, mat(0x1f1633, { metalness: 0.5, roughness: 0.3 }), 0, 0.02, 0, g);
        cyl(0.022, 0.022, 1.7, 10, mat(0x1f1633, { metalness: 0.5, roughness: 0.3 }), 0, 0.87, 0, g);
        const shade = new THREE.MeshStandardMaterial({ color: 0xfff7d6, emissive: 0xffe2a0, emissiveIntensity: 0.4, roughness: 0.7, side: THREE.DoubleSide });
        lampMats.push(shade);
        cyl(0.18, 0.3, 0.34, 24, shade, 0, 1.8, 0, g, false);
        g.position.set(x, 0, z);
        scene.add(g);
        contactShadow(x, z, 0.7, 0.7, 0.4);
        nav.blockCircle(x, z, 0.22);
    }

    // Area manajer
    const rugMgr = rbox(4.2, 0.02, 3.0, 0.3, mat(0xe3dcfb, { roughness: 1 }), -8.0, 0.012, -4.9, scene, false);
    rugMgr.receiveShadow = true;
    desk(-8.0, -5.3, { w: 2.2, d: 1.0, screen: 0x6a5fc1, laptop: true, role: 'manager', kind: 'chat' });
    chair(-8.0, -4.62, Math.PI, 0x422082);
    bookshelf(ROOM.minX + 0.25, -4.6, Math.PI / 2);
    plant(-10.3, -6.4, 1.15);
    const deskLamp = new THREE.Group();
    cyl(0.09, 0.11, 0.025, 16, mat(0x1f1633), 0, 0.8, 0, deskLamp);
    const arm = box(0.025, 0.42, 0.025, mat(0x1f1633), 0, 1.0, 0, deskLamp);
    arm.rotation.x = 0.2;
    const deskShadeMat = new THREE.MeshStandardMaterial({ color: 0xc2ef4e, emissive: 0xfff3b0, emissiveIntensity: 0.3 });
    lampMats.push(deskShadeMat);
    cyl(0.05, 0.13, 0.13, 16, deskShadeMat, 0, 1.2, 0.08, deskLamp, false);
    deskLamp.position.set(-8.85, 0, -5.45);
    scene.add(deskLamp);

    // Papan rapat (whiteboard)
    const board = canvasTexture(1024, 600, () => {});
    const boardMesh = new THREE.Mesh(
        new THREE.PlaneGeometry(2.7, 1.58),
        new THREE.MeshStandardMaterial({ map: board.tex, roughness: 0.3, emissive: 0xffffff, emissiveMap: board.tex, emissiveIntensity: 0.15 })
    );
    boardMesh.position.set(-3.4, 1.42, ROOM.minZ + 0.07);
    scene.add(boardMesh);
    rbox(2.86, 1.72, 0.05, 0.03, mat(0xb8bcc4, { metalness: 0.7, roughness: 0.3 }), -3.4, 1.42, ROOM.minZ + 0.03, scene, false);
    rbox(2.6, 0.04, 0.12, 0.02, mat(0xb8bcc4, { metalness: 0.7, roughness: 0.3 }), -3.4, 0.6, ROOM.minZ + 0.09, scene, false);
    [0xdb2777, 0x0284c7, 0x16a34a].forEach((c, i) => cyl(0.015, 0.015, 0.13, 8, mat(c), -4.3 + i * 0.16, 0.64, ROOM.minZ + 0.1, scene, false).rotation.z = Math.PI / 2);

    // Area rapat
    const rug = new THREE.Mesh(new THREE.CircleGeometry(2.4, 64), mat(0xe2f5bd, { roughness: 1 }));
    rug.rotation.x = -Math.PI / 2;
    rug.position.set(MEET.x, 0.014, MEET.z);
    rug.receiveShadow = true;
    scene.add(rug);
    const rugEdge = new THREE.Mesh(new THREE.RingGeometry(2.28, 2.4, 64), mat(0x9bc93a));
    rugEdge.rotation.x = -Math.PI / 2;
    rugEdge.position.set(MEET.x, 0.016, MEET.z);
    scene.add(rugEdge);
    cyl(1.2, 1.2, 0.07, 64, mat(0xfafafa, { roughness: 0.18, metalness: 0.05 }), MEET.x, 0.78, MEET.z);
    cyl(1.21, 1.21, 0.035, 64, mat(0xc2ef4e, { roughness: 0.4 }), MEET.x, 0.735, MEET.z);
    cyl(0.1, 0.14, 0.72, 16, mat(0x1f1633, { metalness: 0.6, roughness: 0.3 }), MEET.x, 0.38, MEET.z);
    cyl(0.5, 0.55, 0.04, 32, mat(0x1f1633, { metalness: 0.6, roughness: 0.3 }), MEET.x, 0.02, MEET.z);
    rbox(0.42, 0.02, 0.3, 0.02, mat(0xcbd5e1, { metalness: 0.7, roughness: 0.3 }), MEET.x + 0.3, 0.825, MEET.z - 0.2).rotation.y = 0.5;
    box(0.32, 0.008, 0.24, mat(0xffffff), MEET.x - 0.4, 0.82, MEET.z + 0.25, scene, false).rotation.y = -0.3;
    cyl(0.08, 0.06, 0.16, 16, new THREE.MeshPhysicalMaterial({ color: 0xc7e9ff, transparent: true, opacity: 0.5, roughness: 0.05 }), MEET.x - 0.1, 0.9, MEET.z + 0.5);
    contactShadow(MEET.x, MEET.z, 3.6, 3.6, 0.35);
    nav.blockCircle(MEET.x, MEET.z, 1.25, 0.3);

    const meetingSeats = [];
    const meetingChairs = [];
    for (let i = 0; i < 4; i++) {
        const a = i * Math.PI / 2 + Math.PI / 4;
        chair(MEET.x + Math.sin(a) * 1.72, MEET.z + Math.cos(a) * 1.72, a + Math.PI, 0x6a5fc1);
        meetingSeats.push([MEET.x + Math.sin(a) * 2.15, MEET.z + Math.cos(a) * 2.15]);
        meetingChairs.push([MEET.x + Math.sin(a) * 1.72, MEET.z + Math.cos(a) * 1.72]);
    }

    // Meja staf kantor
    rbox(3.8, 0.02, 2.3, 0.25, mat(0xd8ecfb, { roughness: 1 }), -7.1, 0.012, 4.1, scene, false).receiveShadow = true;
    desk(-8.6, 3.4, { screen: 0x65a30d, role: 'restock', kind: 'chart' });
    chair(-8.6, 4.17, Math.PI, 0x3f6212);
    desk(-5.6, 3.4, { screen: 0xdb2777, role: 'audit', kind: 'table' });
    chair(-5.6, 4.17, Math.PI, 0x9d174d);

    // Printer & lemari arsip
    const printer = new THREE.Group();
    rbox(0.8, 0.7, 0.55, 0.04, mat(0xe5e7eb, { roughness: 0.4 }), 0, 0.35, 0, printer);
    rbox(0.72, 0.22, 0.5, 0.04, mat(0xf8fafc, { roughness: 0.35 }), 0, 0.82, 0, printer);
    box(0.5, 0.01, 0.3, mat(0xffffff), 0, 0.94, 0.05, printer, false);
    const printerLed = box(0.04, 0.02, 0.01, new THREE.MeshStandardMaterial({ color: 0x22c55e, emissive: 0x22c55e, emissiveIntensity: 1.2 }), 0.25, 0.85, 0.255, printer, false);
    printer.position.set(-3.5, 0, 3.3);
    scene.add(printer);
    contactShadow(-3.5, 3.3, 1.1, 0.9, 0.4);
    nav.blockRect(-3.5, 3.3, 0.8, 0.55, 0.15);

    // Ruang santai: sofa menghadap TV di dinding kiri
    const lounge = new THREE.Group();
    const sofaMat = mat(0x3b2f63, { roughness: 0.95 });
    const cushion = mat(0x4b3d7a, { roughness: 0.95 });
    rbox(0.9, 0.42, 2.2, 0.12, sofaMat, 0, 0.25, 0, lounge);
    rbox(0.26, 0.72, 2.2, 0.1, sofaMat, 0.36, 0.5, 0, lounge);
    rbox(0.86, 0.6, 0.2, 0.09, sofaMat, 0, 0.42, -1.0, lounge);
    rbox(0.86, 0.6, 0.2, 0.09, sofaMat, 0, 0.42, 1.0, lounge);
    rbox(0.62, 0.14, 0.88, 0.06, cushion, -0.06, 0.52, -0.46, lounge);
    rbox(0.62, 0.14, 0.88, 0.06, cushion, -0.06, 0.52, 0.46, lounge);
    rbox(0.18, 0.34, 0.34, 0.08, mat(0xc2ef4e, { roughness: 0.9 }), 0.2, 0.75, -0.7, lounge).rotation.z = 0.2;
    lounge.position.set(-7.4, 0, -0.5);
    scene.add(lounge);
    contactShadow(-7.4, -0.5, 1.4, 2.8, 0.45);
    nav.blockRect(-7.4, -0.5, 0.9, 2.2, 0.15);
    rbox(0.7, 0.04, 1.1, 0.05, new THREE.MeshPhysicalMaterial({ color: 0xffffff, roughness: 0.05, transparent: true, opacity: 0.55, clearcoat: 1 }), -8.9, 0.42, -0.5);
    box(0.05, 0.4, 0.05, mat(0x1f1633), -8.9, 0.2, -0.5);
    rbox(0.5, 0.02, 0.8, 0.02, mat(0x1f1633), -8.9, 0.02, -0.5);
    nav.blockRect(-8.9, -0.5, 0.7, 1.1, 0.12);
    const rugL = rbox(2.6, 0.02, 3.0, 0.25, mat(0xf1e7d8, { roughness: 1 }), -8.6, 0.012, -0.5, scene, false);
    rugL.receiveShadow = true;

    // TV dinding berisi angka asli
    const tv = canvasTexture(768, 432, () => {});
    rbox(0.08, 1.0, 1.72, 0.03, mat(0x0b0b10, { metalness: 0.4, roughness: 0.3 }), ROOM.minX + 0.05, 1.45, -0.5, scene, false);
    const tvScreen = new THREE.Mesh(
        new THREE.PlaneGeometry(1.62, 0.91),
        new THREE.MeshStandardMaterial({ map: tv.tex, emissive: 0xffffff, emissiveMap: tv.tex, emissiveIntensity: 0.85, roughness: 0.2 })
    );
    tvScreen.position.set(ROOM.minX + 0.1, 1.45, -0.5);
    tvScreen.rotation.y = Math.PI / 2;
    scene.add(tvScreen);
    rbox(0.3, 0.12, 1.4, 0.03, mat(0x2b2140), ROOM.minX + 0.2, 0.3, -0.5);
    nav.blockRect(ROOM.minX + 0.2, -0.5, 0.3, 1.4, 0.12);

    function drawTv() {
        const totalOut = data.warehouses.reduce((a, w) => a + (parseInt(w.out || 0, 10) || 0), 0);
        const totalLow = data.warehouses.reduce((a, w) => a + (parseInt(w.low || 0, 10) || 0), 0);
        tv.redraw((g, w, h) => {
            const grad = g.createLinearGradient(0, 0, w, h);
            grad.addColorStop(0, '#1f1633');
            grad.addColorStop(1, '#2d1f5e');
            g.fillStyle = grad;
            g.fillRect(0, 0, w, h);
            g.fillStyle = '#c2ef4e';
            g.font = 'bold 30px "Space Grotesk", Rubik, sans-serif';
            g.fillText('PANTAUAN STOK', 32, 52);
            g.fillStyle = 'rgba(255,255,255,0.6)';
            g.font = '22px Rubik, sans-serif';
            g.textAlign = 'right';
            g.fillText(data.warehouses.length + ' gudang', w - 32, 50);
            g.textAlign = 'left';
            const tiles = [
                ['Produk habis', totalOut, '#ef4444'],
                ['Menipis', totalLow, '#f59e0b'],
                ['PO terbuka', data.openPo, '#38bdf8'],
                ['Usulan agen', data.pending.restock + data.pending.anomaly + data.pending.dead, '#c2ef4e']
            ];
            tiles.forEach(([label, val, color], i) => {
                const x = 32 + (i % 2) * 360;
                const y = 86 + Math.floor(i / 2) * 160;
                g.fillStyle = 'rgba(255,255,255,0.07)';
                g.beginPath();
                g.roundRect(x, y, 336, 140, 18);
                g.fill();
                g.fillStyle = color;
                g.fillRect(x, y + 20, 6, 100);
                g.fillStyle = '#ffffff';
                g.font = 'bold 72px "Space Grotesk", Rubik, sans-serif';
                g.fillText(String(val), x + 30, y + 92);
                g.fillStyle = 'rgba(255,255,255,0.75)';
                g.font = '24px Rubik, sans-serif';
                g.fillText(label, x + 30, y + 126);
            });
        });
    }
    drawTv();

    // Pojok kopi
    const coffee = new THREE.Group();
    rbox(1.6, 0.88, 0.6, 0.04, mat(0x1f1633, { roughness: 0.5 }), 0, 0.44, 0, coffee);
    rbox(1.68, 0.05, 0.66, 0.03, mat(0xf3ede4, { roughness: 0.3 }), 0, 0.9, 0, coffee);
    rbox(0.4, 0.5, 0.35, 0.05, mat(0x111827, { metalness: 0.5, roughness: 0.3 }), -0.4, 1.18, -0.05, coffee);
    box(0.28, 0.05, 0.02, new THREE.MeshStandardMaterial({ color: 0x111827, emissive: 0xc2ef4e, emissiveIntensity: 0.9 }), -0.4, 1.3, 0.13, coffee, false);
    [0.15, 0.32, 0.49].forEach((mx, i) => cyl(0.05, 0.043, 0.1, 16, mat([0xfa7faa, 0xffffff, 0x6a5fc1][i], { roughness: 0.3 }), mx, 0.98, 0.12, coffee));
    cyl(0.16, 0.16, 0.42, 20, new THREE.MeshPhysicalMaterial({ color: 0x93c5fd, transparent: true, opacity: 0.6, roughness: 0.05, clearcoat: 1 }), 0.55, 1.14, -0.08, coffee);
    coffee.position.set(-0.8, 0, 6.35);
    scene.add(coffee);
    contactShadow(-0.8, 6.35, 2.0, 1.0, 0.45);
    nav.blockRect(-0.8, 6.35, 1.6, 0.6, 0.18);

    // Tempat sampah & APAR
    cyl(0.16, 0.13, 0.38, 16, mat(0x6a5fc1, { roughness: 0.4 }), -4.4, 0.19, 4.0);
    nav.blockCircle(-4.4, 4.0, 0.15);

    plant(0.9, 6.4, 1);
    plant(1.5, -6.4, 1.25);
    plant(-10.4, 6.3, 1.1);
    plant(-10.3, 2.6, 0.9);
    floorLamp(-10.4, -2.7);
    floorLamp(1.5, 2.3);

    // ------------------------------------------------------------------
    // Cahaya: matahari, langit, lampu — mengikuti jam WIB
    // ------------------------------------------------------------------
    const hemi = new THREE.HemisphereLight(0xf8fafc, 0x6b5b8c, 0.9);
    scene.add(hemi);
    const sun = new THREE.DirectionalLight(0xfff4e0, 2.2);
    sun.castShadow = true;
    sun.shadow.camera.left = -16;
    sun.shadow.camera.right = 16;
    sun.shadow.camera.top = 13;
    sun.shadow.camera.bottom = -13;
    sun.shadow.camera.near = 1;
    sun.shadow.camera.far = 70;
    sun.shadow.bias = -0.0004;
    sun.shadow.normalBias = 0.025;
    sun.shadow.radius = 4;
    scene.add(sun);
    scene.add(sun.target);

    // Lampu ruangan (point light hanya di kualitas tinggi)
    const roomLights = [];
    [[-7.0, -4.2], [-3.4, 0.4], [-7.0, 3.8], [6.6, -2.2], [6.6, 4.2]].forEach(([x, z]) => {
        const l = new THREE.PointLight(0xffe6b8, 0, 9, 1.6);
        l.position.set(x, 3.2, z);
        scene.add(l);
        roomLights.push(l);
    });

    const SKY = [
        // [jam, langit atas, langit bawah, warna matahari, intensitas matahari, langit (hemi), lampu]
        [0, '#0b1026', '#1c2550', 0x8fa8ff, 0.25, 0.35, 1],
        [5, '#1d2b5c', '#e7a37a', 0xffb38a, 0.6, 0.5, 0.7],
        [7, '#7fb6ea', '#fbe3c4', 0xffe2b8, 1.8, 0.85, 0.15],
        [12, '#5aa6ee', '#dff1ff', 0xfff7ea, 2.6, 1.0, 0],
        [16, '#6aa8e8', '#ffe6c2', 0xffe1b0, 2.1, 0.9, 0.05],
        [18, '#3a3f7a', '#f59e6b', 0xff9e6b, 0.9, 0.6, 0.6],
        [19.5, '#141a3d', '#3b2f63', 0x9fb2ff, 0.35, 0.4, 1],
        [24, '#0b1026', '#1c2550', 0x8fa8ff, 0.25, 0.35, 1]
    ];

    function lerpHex(a, b, t) {
        return new THREE.Color(a).lerp(new THREE.Color(b), t);
    }

    let lastSkyKey = '';
    function setTimeOfDay(hour) {
        let i = 0;
        while (i < SKY.length - 2 && hour >= SKY[i + 1][0]) i++;
        const A = SKY[i];
        const B = SKY[i + 1];
        const t = Math.min(1, Math.max(0, (hour - A[0]) / (B[0] - A[0])));
        const top = lerpHex(A[1], B[1], t);
        const bottom = lerpHex(A[2], B[2], t);
        const key = top.getHexString() + bottom.getHexString();
        if (key !== lastSkyKey) {
            lastSkyKey = key;
            sky.redraw((g, w, h) => {
                const grad = g.createLinearGradient(0, 0, 0, h);
                grad.addColorStop(0, '#' + top.getHexString());
                grad.addColorStop(1, '#' + bottom.getHexString());
                g.fillStyle = grad;
                g.fillRect(0, 0, w, h);
            });
        }
        sun.color.copy(lerpHex(A[3], B[3], t));
        sun.intensity = A[4] + (B[4] - A[4]) * t;
        hemi.intensity = A[5] + (B[5] - A[5]) * t;
        const night = A[6] + (B[6] - A[6]) * t;

        // Matahari bergerak dari timur (kanan) ke barat (kiri); malam = cahaya bulan dari atas.
        const dayP = Math.min(1, Math.max(0, (hour - 6) / 12));
        const az = Math.PI * (0.15 + dayP * 0.7);
        const elev = night > 0.8 ? 0.9 : 0.35 + Math.sin(dayP * Math.PI) * 0.75;
        sun.position.set(Math.cos(az) * 22, 8 + elev * 14, 8 + Math.sin(az) * 6);
        sun.target.position.set(0, 0, 0);

        glassMat.emissive.copy(bottom.clone().lerp(top, 0.4));
        glassMat.emissiveIntensity = 0.35 + (1 - night) * 0.45;
        lampMats.forEach((m) => { m.emissiveIntensity = 0.25 + night * 1.6; });
        // Lampu yang redup pun tetap dihitung GPU di setiap piksel, jadi lepaskan dari adegan saat siang.
        const lampsOn = ctx.quality.tier !== 'low' && night > 0.1;
        roomLights.forEach((l) => { l.intensity = night * 7; l.visible = lampsOn; });
        scene.environmentIntensity = 0.22 + (1 - night) * 0.28;
        // Kualitas rendah tanpa lampu titik: angkat cahaya langit sedikit agar ruangan tidak gelap.
        if (ctx.quality.tier === 'low') hemi.intensity += night * 0.35;
        ctx.renderer.toneMappingExposure = 1.0 + night * 0.15;
        return night;
    }

    // ------------------------------------------------------------------
    // Papan rapat
    // ------------------------------------------------------------------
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

    function drawBoard(planState) {
        board.redraw((g, w, h) => {
            g.fillStyle = '#fbfbfd';
            g.fillRect(0, 0, w, h);
            g.fillStyle = 'rgba(31,22,51,0.04)';
            for (let i = 0; i < 6; i++) g.fillRect(rand() * w, rand() * h, 160, 3);
            g.fillStyle = '#1f1633';
            g.fillRect(0, 0, w, 84);
            g.fillStyle = '#c2ef4e';
            g.font = 'bold 40px "Space Grotesk", Rubik, sans-serif';
            g.fillText(planState ? 'RENCANA KERJA AGEN' : 'PAPAN RAPAT AGEN', 32, 56);
            g.fillStyle = '#ffffff';
            g.font = '28px Rubik, sans-serif';
            g.textAlign = 'right';
            g.fillText(new Date().toLocaleDateString('id-ID', { weekday: 'short', day: 'numeric', month: 'short' }), w - 32, 55);
            g.textAlign = 'left';

            if (planState && Array.isArray(planState.steps)) {
                g.fillStyle = '#422082';
                g.font = 'bold 34px Rubik, sans-serif';
                const goalLines = wrapText(g, planState.goal, w - 64).slice(0, 2);
                goalLines.forEach((ln, i) => g.fillText(ln, 32, 138 + i * 40));
                let y = 138 + goalLines.length * 40 + 26;
                planState.steps.slice(0, 6).forEach((st, i) => {
                    const icon = { done: '✔', running: '▶', awaiting_approval: '⏸', skipped: '–', error: '✖' }[st.status] || '○';
                    const color = { done: '#16a34a', running: '#6a5fc1', awaiting_approval: '#d97706', skipped: '#94a3b8', error: '#dc2626' }[st.status] || '#475569';
                    if (st.status === 'running') {
                        g.fillStyle = 'rgba(106,95,193,0.1)';
                        g.fillRect(20, y - 36, w - 40, 50);
                    }
                    g.fillStyle = color;
                    g.font = 'bold 32px Rubik, sans-serif';
                    g.fillText(icon, 36, y);
                    g.fillStyle = st.status === 'skipped' ? '#94a3b8' : '#1f1633';
                    g.font = (st.status === 'running' ? 'bold ' : '') + '30px Rubik, sans-serif';
                    const title = (i + 1) + '. ' + st.title;
                    g.fillText(title.length > 52 ? title.slice(0, 51) + '…' : title, 84, y);
                    y += 54;
                });
            } else {
                const rows = [
                    ['Usulan restock', data.pending.restock, '#65a30d'],
                    ['Anomali stok', data.pending.anomaly, '#db2777'],
                    ['Stok tidak bergerak', data.pending.dead, '#0284c7']
                ];
                rows.forEach(([label, val, color], i) => {
                    const y = 170 + i * 110;
                    g.fillStyle = color;
                    g.beginPath();
                    g.arc(60, y - 14, 20, 0, Math.PI * 2);
                    g.fill();
                    g.fillStyle = '#1f1633';
                    g.font = '38px Rubik, sans-serif';
                    g.fillText(label, 100, y);
                    g.font = 'bold 56px "Space Grotesk", Rubik, sans-serif';
                    g.textAlign = 'right';
                    g.fillText(String(val), w - 52, y + 4);
                    g.textAlign = 'left';
                    g.strokeStyle = 'rgba(31,22,51,0.08)';
                    g.lineWidth = 2;
                    g.beginPath(); g.moveTo(32, y + 36); g.lineTo(w - 32, y + 36); g.stroke();
                });
                g.fillStyle = '#5a546b';
                g.font = 'italic 30px Rubik, sans-serif';
                const total = data.pending.restock + data.pending.anomaly + data.pending.dead;
                g.fillText(total > 0 ? total + ' usulan menunggu keputusan Anda' : 'Semua usulan sudah diputuskan', 32, h - 36);
            }
        });
    }
    drawBoard(null);

    function tick(t, now) {
        const d = new Date();
        secondHand.rotation.z = -(d.getSeconds() / 60) * Math.PI * 2;
        minuteHand.rotation.z = -((d.getMinutes() + d.getSeconds() / 60) / 60) * Math.PI * 2;
        hourHand.rotation.z = -(((d.getHours() % 12) + d.getMinutes() / 60) / 12) * Math.PI * 2;
        screens.forEach((m, i) => { m.emissiveIntensity = 0.55 + Math.sin(t * 1.3 + i) * 0.06 + (Math.sin(t * 17 + i * 3) > 0.97 ? 0.15 : 0); });
        printerLed.material.emissiveIntensity = 0.6 + Math.abs(Math.sin(t * 2)) * 0.8;
        acLed.material.emissiveIntensity = 0.8 + Math.sin(t * 0.7) * 0.2;
    }

    return {
        meetingSeats,
        meetingChairs,
        deskScreens,
        drawBoard,
        drawTv,
        setTimeOfDay,
        sun,
        tick,
        homes: {
            manager: { x: -8.0, z: -4.62, rot: Math.PI },
            restock: { x: -8.6, z: 4.17, rot: Math.PI },
            audit: { x: -5.6, z: 4.17, rot: Math.PI }
        }
    };
}
