import * as THREE from 'three';
import { GLTFLoader } from 'three/addons/loaders/GLTFLoader.js';
import * as SkeletonUtils from 'three/addons/utils/SkeletonUtils.js';
import { angleLerp } from './util.js';

/**
 * Staf agen: model robot CC0 "RobotExpressive" (Quaternius, dimodifikasi Don McCurdy)
 * digandakan per peran, diwarnai, dan dianimasikan (Idle, Walking, Sitting, emote).
 */
const MODEL_URL = '/assets/models/robot/RobotExpressive.glb';
const TARGET_HEIGHT = 1.55;
const WALK_SPEED = 1.9;

export const ROLES = {
    manager: { name: 'Manajer', color: 0x6a5fc1, desc: 'Menerima perintah dari chat, menyusun rencana kerja, dan memimpin rapat agen.', bubble: 'Siaga di chat' },
    restock: { name: 'Staf Stok', color: 0x65a30d, desc: 'Menghitung kebutuhan restock dari pemakaian 30 hari dan memeriksa rak gudang.', bubble: 'Pantau stok' },
    audit: { name: 'Staf Audit', color: 0xdb2777, desc: 'Memeriksa transaksi yang janggal dan stok yang tidak bergerak.', bubble: 'Cek anomali' },
    logistics: { name: 'Logistik', color: 0x0284c7, desc: 'Mengurus barang masuk/keluar, forklift, dan pesanan pembelian.', bubble: 'Siap angkut' }
};

export async function buildStaff(ctx, homes) {
    const { scene, nav, labelsLayer, kit, reduceMotion } = ctx;
    const staff = {};
    let gltf = null;
    try {
        gltf = await new GLTFLoader().loadAsync(MODEL_URL);
    } catch (e) {
        console.warn('Model robot gagal dimuat, memakai bentuk sederhana.', e);
    }

    let modelScale = 1;
    if (gltf) {
        const bb = new THREE.Box3().setFromObject(gltf.scene);
        modelScale = TARGET_HEIGHT / Math.max(0.001, bb.max.y - bb.min.y);
    }

    function makeLabel(name, bubble) {
        if (!labelsLayer) return { labelEl: null, bubbleEl: null };
        const labelEl = document.createElement('div');
        labelEl.className = 'stoq-office-label-tag';
        const bubbleEl = document.createElement('span');
        bubbleEl.className = 'stoq-office-label-bubble';
        bubbleEl.textContent = bubble;
        const nameEl = document.createElement('span');
        nameEl.className = 'stoq-office-label-name';
        nameEl.textContent = name;
        labelEl.append(bubbleEl, nameEl);
        labelsLayer.appendChild(labelEl);
        return { labelEl, bubbleEl };
    }

    function addHelmet(model, color) {
        const head = model.getObjectByName('Head');
        if (!head) return;
        const helmet = new THREE.Group();
        const shell = new THREE.Mesh(new THREE.SphereGeometry(0.17, 24, 12, 0, Math.PI * 2, 0, Math.PI / 2), kit.mat(color, { roughness: 0.35 }));
        shell.castShadow = true;
        helmet.add(shell);
        const brim = new THREE.Mesh(new THREE.CylinderGeometry(0.2, 0.2, 0.015, 24), kit.mat(color, { roughness: 0.35 }));
        brim.position.set(0, 0.005, 0.03);
        helmet.add(brim);
        head.add(helmet);
        head.updateWorldMatrix(true, false);
        const ws = new THREE.Vector3();
        head.getWorldScale(ws);
        helmet.scale.setScalar(1 / ws.x);
        helmet.position.set(0, 0.24 / ws.y, 0);
    }

    function createRobot(role, home) {
        const info = ROLES[role];
        const root = new THREE.Group();
        root.position.set(home.x, 0, home.z);
        root.rotation.y = home.rot;
        scene.add(root);

        let model;
        let mixer = null;
        const actions = {};
        let face = null;

        if (gltf) {
            model = SkeletonUtils.clone(gltf.scene);
            model.scale.setScalar(modelScale);
            model.traverse((o) => {
                if (!o.isMesh) return;
                o.castShadow = true;
                o.receiveShadow = true;
                o.frustumCulled = false;
                if (o.material && o.material.name === 'Main') {
                    o.material = o.material.clone();
                    o.material.color.setHex(info.color);
                    o.material.roughness = 0.35;
                    o.material.metalness = 0.25;
                } else if (o.material) {
                    o.material = o.material.clone();
                    o.material.roughness = Math.min(o.material.roughness, 0.45);
                }
                if (o.morphTargetDictionary && o.morphTargetDictionary.Surprised !== undefined) face = o;
            });
            mixer = new THREE.AnimationMixer(model);
            gltf.animations.forEach((clip) => {
                const a = mixer.clipAction(clip);
                // "Sitting" & "Standing" adalah transisi singkat (0,42 dtk), bukan pose diam: putar sekali lalu tahan
                // di frame terakhir. Bila diulang, robot terlihat berkedut karena terus "jatuh terduduk".
                if (['Wave', 'ThumbsUp', 'Yes', 'No', 'Jump', 'Punch', 'Standing', 'Sitting'].includes(clip.name)) {
                    a.clampWhenFinished = true;
                    a.loop = THREE.LoopOnce;
                }
                actions[clip.name] = a;
            });
            if (role === 'logistics' || role === 'restock') addHelmet(model, role === 'logistics' ? 0xfacc15 : 0xf8fafc);
        } else {
            model = new THREE.Group();
            const body = new THREE.Mesh(new THREE.CapsuleGeometry(0.25, 0.7, 6, 14), kit.mat(info.color, { roughness: 0.4 }));
            body.position.y = 0.6;
            body.castShadow = true;
            model.add(body);
            const head = new THREE.Mesh(new THREE.SphereGeometry(0.22, 18, 14), kit.mat(0xd1d5db, { roughness: 0.4 }));
            head.position.y = 1.32;
            head.castShadow = true;
            model.add(head);
        }
        root.add(model);

        const shadow = kit.contactShadow(0, 0, 0.9, 0.9, 0.55, root);
        shadow.position.y = 0.02;
        const ring = new THREE.Mesh(
            new THREE.RingGeometry(0.4, 0.48, 32),
            new THREE.MeshBasicMaterial({ color: info.color, side: THREE.DoubleSide, transparent: true, opacity: 0.55, depthWrite: false })
        );
        ring.rotation.x = -Math.PI / 2;
        ring.position.y = 0.025;
        root.add(ring);

        const { labelEl, bubbleEl } = makeLabel(info.name, info.bubble);

        const s = {
            role, info, root, model, mixer, actions, face, ring, labelEl, bubbleEl,
            home, path: [], faceRot: home.rot, talking: false,
            base: null, emoteAction: null, emoteTimer: 0,
            seated: false, sitBlend: 0, expression: { Surprised: 0, Sad: 0 }, exprTarget: { Surprised: 0, Sad: 0 },
            task: info.bubble, lastTasks: []
        };
        if (mixer) {
            mixer.addEventListener('finished', (e) => {
                if (e.action === s.emoteAction) endEmote(s);
            });
        }
        setBase(s, 'Sitting', 0);
        // Saat halaman dibuka, robot langsung dalam pose duduk akhir (tanpa animasi duduk).
        if (s.actions.Sitting) s.actions.Sitting.time = s.actions.Sitting.getClip().duration;
        s.seated = true;
        staff[role] = s;
        return s;
    }

    function setBase(s, name, fade) {
        if (!s.mixer || !s.actions[name] || s.base === name) {
            s.base = name;
            return;
        }
        const next = s.actions[name];
        const prev = s.base ? s.actions[s.base] : null;
        next.reset().setEffectiveWeight(1).fadeIn(fade === undefined ? 0.35 : fade).play();
        if (prev && prev !== next) prev.fadeOut(fade === undefined ? 0.35 : fade);
        s.base = name;
    }

    function endEmote(s) {
        if (!s.emoteAction) return;
        s.emoteAction.fadeOut(0.3);
        s.emoteAction = null;
        if (s.base && s.actions[s.base]) {
            const base = s.actions[s.base].reset();
            // Setelah emote sambil duduk, kembali ke pose duduk akhir (jangan ulang gerakan duduk).
            if (s.base === 'Sitting') base.time = base.getClip().duration;
            base.fadeIn(0.3).play();
        }
    }

    /** Gerakan singkat: Wave, ThumbsUp, Yes, No, Jump, Dance. */
    function emote(role, name, seconds) {
        const s = staff[role];
        if (!s || !s.mixer || !s.actions[name] || s.path.length) return;
        if (s.seated && name !== 'Wave' && name !== 'Yes' && name !== 'No') return;
        if (s.emoteAction) s.emoteAction.fadeOut(0.15);
        const a = s.actions[name];
        a.reset().setEffectiveWeight(1).fadeIn(0.2).play();
        if (s.base && s.actions[s.base] && !s.seated) s.actions[s.base].fadeOut(0.2);
        s.emoteAction = a;
        s.emoteTimer = seconds || 0;
    }

    function setBubble(s, text) {
        if (!text) return;
        s.task = text;
        if (s.bubbleEl) s.bubbleEl.textContent = text;
        s.lastTasks.unshift({ text, at: new Date() });
        s.lastTasks = s.lastTasks.slice(0, 4);
    }

    /**
     * Kirim staf ke titik (x,z). face = [x,z] yang dihadap setelah tiba.
     */
    function moveStaff(role, x, z, bubble, talking, faceTo) {
        const s = staff[role];
        if (!s) return;
        setBubble(s, bubble);
        s.talking = !!talking;
        s.exprTarget.Surprised = talking ? 0.35 : 0;
        const atHome = Math.abs(x - s.home.x) < 0.05 && Math.abs(z - s.home.z) < 0.05;
        s.goingHome = atHome;
        s.faceRot = faceTo ? Math.atan2(faceTo[0] - x, faceTo[1] - z) : (atHome ? s.home.rot : null);
        const p = s.root.position;
        if (Math.hypot(x - p.x, z - p.z) < 0.08) {
            s.path = [];
            return;
        }
        s.path = nav.findPath(p.x, p.z, x, z);
        if (s.emoteAction) endEmote(s);
    }

    function sendHome(role, bubble) {
        const s = staff[role];
        if (!s) return;
        moveStaff(role, s.home.x, s.home.z, bubble || s.info.bubble, false);
    }

    function setMood(role, mood) {
        const s = staff[role];
        if (!s) return;
        s.exprTarget.Sad = mood === 'sad' ? 1 : 0;
        s.exprTarget.Surprised = mood === 'surprised' ? 1 : (s.talking ? 0.35 : 0);
    }

    const labelPos = new THREE.Vector3();
    function tick(t, dt, project) {
        Object.values(staff).forEach((s) => {
            const p = s.root.position;
            let moving = false;
            if (s.path.length) {
                const wp = s.path[0];
                const dx = wp.x - p.x;
                const dz = wp.z - p.z;
                const dist = Math.hypot(dx, dz);
                if (dist < 0.06) {
                    s.path.shift();
                } else {
                    moving = true;
                    const step = Math.min(dist, WALK_SPEED * dt * (reduceMotion ? 3 : 1));
                    p.x += (dx / dist) * step;
                    p.z += (dz / dist) * step;
                    s.root.rotation.y = angleLerp(s.root.rotation.y, Math.atan2(dx, dz), Math.min(1, dt * 9));
                }
            }
            if (!moving && s.faceRot !== null && s.faceRot !== undefined) {
                s.root.rotation.y = angleLerp(s.root.rotation.y, s.faceRot, Math.min(1, dt * 6));
            }

            const wantSit = !moving && s.goingHome !== false && Math.hypot(p.x - s.home.x, p.z - s.home.z) < 0.1;
            s.seated = wantSit;
            if (!s.emoteAction || moving) setBase(s, moving ? 'Walking' : (wantSit ? 'Sitting' : 'Idle'));
            if (s.mixer && s.actions.Walking) s.actions.Walking.timeScale = 1.15;

            // Duduk: turunkan robot sedikit ke kursi.
            s.sitBlend += ((wantSit ? 1 : 0) - s.sitBlend) * Math.min(1, dt * 5);
            s.model.position.y = -0.03 * s.sitBlend;
            s.model.position.z = 0.1 * s.sitBlend;

            if (s.emoteTimer > 0) {
                s.emoteTimer -= dt;
                if (s.emoteTimer <= 0) endEmote(s);
            }

            if (s.face) {
                const dict = s.face.morphTargetDictionary;
                const talkPulse = s.talking && !moving ? (Math.sin(t * 9 + s.root.id) * 0.5 + 0.5) * 0.4 : 0;
                ['Surprised', 'Sad'].forEach((k) => {
                    s.expression[k] += (s.exprTarget[k] - s.expression[k]) * Math.min(1, dt * 4);
                    if (dict[k] !== undefined) s.face.morphTargetInfluences[dict[k]] = Math.min(1, s.expression[k] + (k === 'Surprised' ? talkPulse : 0));
                });
            }
            if (s.mixer) s.mixer.update(dt);

            s.ring.material.opacity = s.talking ? 0.5 + Math.sin(t * 6) * 0.3 : 0.4;
            labelPos.set(p.x, (s.seated ? 1.55 : 1.85), p.z);
            project(labelPos, s.labelEl);
            if (s.labelEl) s.labelEl.classList.toggle('is-talking', s.talking);
        });
    }

    const pickTargets = [];
    Object.keys(ROLES).forEach((role) => {
        const s = createRobot(role, homes[role]);
        pickTargets.push(s.root);
    });

    function pick(raycaster) {
        const hits = raycaster.intersectObjects(pickTargets, true);
        if (!hits.length) return null;
        let o = hits[0].object;
        while (o && !pickTargets.includes(o)) o = o.parent;
        return o ? Object.values(staff).find((s) => s.root === o) : null;
    }

    return { staff, moveStaff, sendHome, emote, setMood, tick, pick, hasModel: !!gltf };
}
