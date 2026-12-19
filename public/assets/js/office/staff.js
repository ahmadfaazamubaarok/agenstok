import * as THREE from 'three';
import { GLTFLoader } from 'three/addons/loaders/GLTFLoader.js';
import * as SkeletonUtils from 'three/addons/utils/SkeletonUtils.js';
import { angleLerp } from './util.js';

/**
 * Staf agen: karakter manusia "Mini Characters" karya Kenney (CC0), satu model per peran,
 * dianimasikan dengan klip bawaannya (idle, walk, sit, interact, emote).
 */
const MODEL_BASE = '/assets/models/people/character-';
const MODELS = { manager: 'male-d', restock: 'female-c', audit: 'female-d', logistics: 'worker' };
const TARGET_HEIGHT = 1.4;
const WALK_SPEED = 1.9;
// Pose "sit" Kenney adalah duduk di lantai. Hasil pengukuran: bagian bawah pantat ada di y ≈ −0,17 dan punggung
// di z ≈ −0,32 dari pangkal model. Dudukan kursi di y 0,53 dan sandaran mulai di z −0,20, jadi model dinaikkan
// dan dimajukan agar tidak menembus kursi.
const SIT_OFFSET = { y: 0.71, z: 0.14 };

// Nama gerakan yang dipakai kantor 3D → nama klip di model Kenney.
const CLIPS = {
    Idle: 'idle',
    Walking: 'walk',
    Sitting: 'sit',
    Wave: 'interact-right',
    ThumbsUp: 'emote-yes',
    Yes: 'emote-yes',
    No: 'emote-no',
    Jump: 'jump',
    Dance: 'jump',
    PickUp: 'pick-up'
};
// Klip gerakan singkat yang diputar sekali lalu kembali ke pose dasar.
const ONE_SHOT = ['interact-right', 'emote-yes', 'emote-no', 'pick-up'];

export const ROLES = {
    manager: { name: 'Manajer', color: 0x6a5fc1, desc: 'Menerima perintah dari chat, menyusun rencana kerja, dan memimpin rapat agen.', bubble: 'Siaga di chat' },
    restock: { name: 'Staf Stok', color: 0x65a30d, desc: 'Menghitung kebutuhan restock dari pemakaian 30 hari dan memeriksa rak gudang.', bubble: 'Pantau stok' },
    audit: { name: 'Staf Audit', color: 0xdb2777, desc: 'Memeriksa transaksi yang janggal dan stok yang tidak bergerak.', bubble: 'Cek anomali' },
    logistics: { name: 'Logistik', color: 0x0284c7, desc: 'Mengurus barang masuk/keluar, forklift, dan pesanan pembelian.', bubble: 'Siap angkut' }
};

export async function buildStaff(ctx, homes) {
    const { scene, nav, labelsLayer, kit, reduceMotion } = ctx;
    const staff = {};
    const loader = new GLTFLoader();
    const models = {};
    await Promise.all(Object.entries(MODELS).map(async ([role, file]) => {
        try {
            models[role] = await loader.loadAsync(MODEL_BASE + file + '.glb');
        } catch (e) {
            console.warn('Model karakter ' + file + ' gagal dimuat, memakai bentuk sederhana.', e);
            models[role] = null;
        }
    }));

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

    function createCharacter(role, home) {
        const info = ROLES[role];
        const root = new THREE.Group();
        root.position.set(home.x, 0, home.z);
        root.rotation.y = home.rot;
        scene.add(root);

        let model;
        let mixer = null;
        const actions = {};
        const face = null;
        const gltf = models[role];
        let workRig = null;

        if (gltf) {
            model = SkeletonUtils.clone(gltf.scene);
            const bb = new THREE.Box3().setFromObject(gltf.scene);
            model.scale.setScalar(TARGET_HEIGHT / Math.max(0.001, bb.max.y - bb.min.y));
            model.traverse((o) => {
                if (!o.isMesh) return;
                o.castShadow = true;
                o.receiveShadow = true;
                o.frustumCulled = false;
                if (o.material) {
                    o.material = o.material.clone();
                    o.material.roughness = 0.7;
                    o.material.metalness = 0;
                }
            });
            // Tulang badan & kepala untuk pose bekerja (condong ke layar). Klip "sit" tidak menggerakkan
            // keduanya, jadi rotasinya ditulis absolut: pose diam + putaran kecil pada sumbu model.
            const torso = model.getObjectByName('torso');
            const head = model.getObjectByName('head');
            if (torso && head) {
                model.updateMatrixWorld(true);
                const toParent = (bone, v) => v.clone().applyQuaternion(bone.parent.getWorldQuaternion(new THREE.Quaternion()).invert()).normalize();
                workRig = {
                    torso, head,
                    torsoRest: torso.quaternion.clone(), headRest: head.quaternion.clone(),
                    torsoX: toParent(torso, new THREE.Vector3(1, 0, 0)),
                    headX: toParent(head, new THREE.Vector3(1, 0, 0)),
                    headY: toParent(head, new THREE.Vector3(0, 1, 0))
                };
            }
            mixer = new THREE.AnimationMixer(model);
            const byName = {};
            gltf.animations.forEach((clip) => { byName[clip.name] = clip; });
            Object.entries(CLIPS).forEach(([alias, clipName]) => {
                const clip = byName[clipName];
                if (!clip) return;
                const a = mixer.clipAction(clip);
                if (ONE_SHOT.includes(clipName)) {
                    a.clampWhenFinished = true;
                    a.loop = THREE.LoopOnce;
                }
                actions[alias] = a;
            });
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
            role, info, root, model, mixer, actions, face, ring, labelEl, bubbleEl, workRig, sitSpot: null, work: 0, atDesk: false,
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
            s.actions[s.base].reset().fadeIn(0.3).play();
        }
    }

    /** Gerakan singkat: Wave, ThumbsUp, Yes, No, Jump, Dance. */
    function emote(role, name, seconds) {
        const s = staff[role];
        if (!s || !s.mixer || !s.actions[name] || s.path.length) return;
        // Klip emote adalah pose berdiri; diputar saat duduk akan membuat karakter melayang di atas kursi.
        if (s.seated) return;
        if (s.emoteAction) s.emoteAction.fadeOut(0.15);
        const a = s.actions[name];
        a.reset().setEffectiveWeight(1).fadeIn(0.2).play();
        if (s.base && s.actions[s.base] && !s.seated) s.actions[s.base].fadeOut(0.2);
        s.emoteAction = a;
        // Klip berulang (mis. lompat/menari) dihentikan oleh timer.
        s.emoteTimer = seconds || (a.loop === THREE.LoopOnce ? 0 : Math.max(0.9, a.getClip().duration * 2));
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
    function moveStaff(role, x, z, bubble, talking, faceTo, opts) {
        const s = staff[role];
        if (!s) return;
        // Duduk di kursi selain kursi meja sendiri (mis. kursi rapat).
        s.sitSpot = opts && opts.sit ? { x, z } : null;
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
    const qLean = new THREE.Quaternion();
    const qTurn = new THREE.Quaternion();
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

            const atDesk = !moving && s.goingHome !== false && Math.hypot(p.x - s.home.x, p.z - s.home.z) < 0.1;
            const atSpot = !moving && s.sitSpot !== null && Math.hypot(p.x - s.sitSpot.x, p.z - s.sitSpot.z) < 0.1;
            const wantSit = atDesk || atSpot;
            s.seated = wantSit;
            if (!s.emoteAction || moving) setBase(s, moving ? 'Walking' : (wantSit ? 'Sitting' : 'Idle'));
            if (s.mixer && s.actions.Walking) s.actions.Walking.timeScale = 1.15;

            // Duduk: sesuaikan posisi pose duduk ke dudukan kursi.
            s.sitBlend += ((wantSit ? 1 : 0) - s.sitBlend) * Math.min(1, dt * 5);
            s.model.position.y = SIT_OFFSET.y * s.sitBlend;
            s.model.position.z = SIT_OFFSET.z * s.sitBlend;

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

            // Bekerja di meja: badan condong ke layar, kepala sedikit menunduk membaca, sesekali menoleh.
            s.atDesk = atDesk && s.sitBlend > 0.9;
            s.work += ((s.atDesk ? 1 : 0) - s.work) * Math.min(1, dt * 3);
            if (s.workRig && s.seated && s.work > 0.001) {
                const r = s.workRig;
                const w = reduceMotion ? s.work * 0.6 : s.work;
                const ph = s.root.id;
                const cyc = (t + ph * 3.7) % 11;
                const glance = reduceMotion || cyc > 2.4 ? 0 : Math.sin((cyc / 2.4) * Math.PI);
                const nod = reduceMotion ? 0 : Math.sin(t * 0.9 + ph) * 0.03;
                qLean.setFromAxisAngle(r.torsoX, 0.13 * w);
                r.torso.quaternion.copy(r.torsoRest).premultiply(qLean);
                qLean.setFromAxisAngle(r.headX, (0.1 + nod) * w * (1 - glance * 0.7));
                qTurn.setFromAxisAngle(r.headY, glance * 0.5 * (ph % 2 ? 1 : -1) * w);
                r.head.quaternion.copy(r.headRest).premultiply(qTurn).premultiply(qLean);
            }


            s.ring.material.opacity = s.talking ? 0.5 + Math.sin(t * 6) * 0.3 : 0.4;
            labelPos.set(p.x, (s.seated ? 1.5 : 1.75), p.z);
            project(labelPos, s.labelEl);
            if (s.labelEl) s.labelEl.classList.toggle('is-talking', s.talking);
        });
    }

    // Kursi tiap staf jadi rintangan bagi staf lain (agar tidak berjalan menembus rekan yang duduk).
    // Staf pemilik kursi tetap bisa keluar-masuk: titik awal/akhir jalur boleh berada di rintangan.
    Object.values(homes).forEach((h) => nav.blockCircle(h.x, h.z, 0.3, 0.12));

    const pickTargets = [];
    Object.keys(ROLES).forEach((role) => {
        const s = createCharacter(role, homes[role]);
        pickTargets.push(s.root);
    });

    function pick(raycaster) {
        const hits = raycaster.intersectObjects(pickTargets, true);
        if (!hits.length) return null;
        let o = hits[0].object;
        while (o && !pickTargets.includes(o)) o = o.parent;
        return o ? Object.values(staff).find((s) => s.root === o) : null;
    }

    function say(role, text) {
        const s = staff[role];
        if (s) setBubble(s, text);
    }

    return { staff, moveStaff, sendHome, emote, setMood, say, tick, pick, hasModel: Object.values(models).some(Boolean), sitOffset: SIT_OFFSET };
}
