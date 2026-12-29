import * as THREE from 'three';
import { mergeGeometries } from 'three/addons/utils/BufferGeometryUtils.js';

/**
 * Pembantu geometri, material, dan tekstur untuk kantor 3D.
 * Semua objek statis didaftarkan ke peta rintangan (nav) agar staf berjalan memutar.
 */
export function createKit(scene, opts) {
    const quality = opts.quality;
    const matCache = new Map();
    const statics = [];

    function mat(color, extra) {
        const key = color + JSON.stringify(extra || {});
        if (!matCache.has(key)) {
            matCache.set(key, new THREE.MeshStandardMaterial(Object.assign({ color, roughness: 0.72, metalness: 0.02 }, extra || {})));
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

    // Kotak dengan sudut membulat (meja, sofa, bantal) agar tidak terlihat seperti balok kaku.
    const roundedCache = new Map();
    function roundedGeo(w, h, d, r) {
        const key = [w, h, d, r].join('|');
        if (roundedCache.has(key)) return roundedCache.get(key);
        // Bevel menambah lebar ke luar; kecilkan bentuk dasar agar ukuran akhir tetap w × h × d.
        const bevel = Math.min(r * 0.6, h * 0.35, w * 0.2, d * 0.2);
        const bs = bevel * 0.9;
        const iw = Math.max(0.002, w - bs * 2);
        const id = Math.max(0.002, d - bs * 2);
        const rr = Math.max(0.0005, Math.min(r - bs, iw / 2 - 0.001, id / 2 - 0.001));
        const shape = new THREE.Shape();
        const x0 = -iw / 2;
        const y0 = -id / 2;
        w = iw;
        d = id;
        shape.moveTo(x0 + rr, y0);
        shape.lineTo(x0 + w - rr, y0);
        shape.quadraticCurveTo(x0 + w, y0, x0 + w, y0 + rr);
        shape.lineTo(x0 + w, y0 + d - rr);
        shape.quadraticCurveTo(x0 + w, y0 + d, x0 + w - rr, y0 + d);
        shape.lineTo(x0 + rr, y0 + d);
        shape.quadraticCurveTo(x0, y0 + d, x0, y0 + d - rr);
        shape.lineTo(x0, y0 + rr);
        shape.quadraticCurveTo(x0, y0, x0 + rr, y0);
        const geo = new THREE.ExtrudeGeometry(shape, {
            depth: Math.max(0.001, h - bevel * 2),
            bevelEnabled: true,
            bevelThickness: bevel,
            bevelSize: bs,
            bevelSegments: 3,
            curveSegments: 6
        });
        geo.rotateX(-Math.PI / 2);
        geo.translate(0, -h / 2 + bevel, 0);
        geo.computeVertexNormals();
        roundedCache.set(key, geo);
        return geo;
    }

    function rbox(w, h, d, r, material, x, y, z, parent, shadow) {
        return addMesh(roundedGeo(w, h, d, r), material, x, y, z, parent, shadow);
    }

    function canvasTexture(w, h, draw, repeatX, repeatY) {
        const c = document.createElement('canvas');
        c.width = w;
        c.height = h;
        draw(c.getContext('2d'), w, h);
        const tex = new THREE.CanvasTexture(c);
        tex.colorSpace = THREE.SRGBColorSpace;
        tex.anisotropy = quality.tier === 'low' ? 1 : 8;
        if (repeatX || repeatY) {
            tex.wrapS = THREE.RepeatWrapping;
            tex.wrapT = THREE.RepeatWrapping;
            tex.repeat.set(repeatX || 1, repeatY || 1);
        }
        return { tex, canvas: c, redraw: (fn) => { fn(c.getContext('2d'), w, h); tex.needsUpdate = true; } };
    }

    // Bayangan kontak lembut di bawah objek (membuat benda terasa menapak lantai).
    let blobTex = null;
    const blobMats = new Map();
    function contactShadow(x, z, w, d, opacity, parent) {
        if (!blobTex) {
            blobTex = canvasTexture(128, 128, (g, cw, ch) => {
                const grad = g.createRadialGradient(cw / 2, ch / 2, 4, cw / 2, ch / 2, cw / 2);
                grad.addColorStop(0, 'rgba(20,14,35,0.55)');
                grad.addColorStop(0.55, 'rgba(20,14,35,0.22)');
                grad.addColorStop(1, 'rgba(20,14,35,0)');
                g.fillStyle = grad;
                g.fillRect(0, 0, cw, ch);
            }).tex;
            blobTex.colorSpace = THREE.NoColorSpace;
        }
        const op = opacity === undefined ? 0.6 : opacity;
        if (!blobMats.has(op)) blobMats.set(op, new THREE.MeshBasicMaterial({ map: blobTex, transparent: true, opacity: op, depthWrite: false }));
        const m = new THREE.Mesh(new THREE.PlaneGeometry(w, d), blobMats.get(op));
        m.rotation.x = -Math.PI / 2;
        m.position.set(x, 0.018, z);
        m.renderOrder = 1;
        (parent || scene).add(m);
        return m;
    }

    let seed = 7;
    function rand() {
        seed = (seed * 16807) % 2147483647;
        return (seed - 1) / 2147483646;
    }

    function markStatic(obj) {
        statics.push(obj);
        return obj;
    }

    return { mat, addMesh, box, cyl, rbox, roundedGeo, canvasTexture, contactShadow, rand, markStatic, statics };
}

/** Hitung ulang bayangan tiap 3 frame saja; panggil sekali per frame sebelum render. */
export function throttleShadows(renderer) {
    renderer.shadowMap.autoUpdate = false;
    renderer.shadowMap.needsUpdate = renderer.info.render.frame % 3 === 0;
}

/** Turunkan resolusi gambar satu tahap, paling rendah 70% dari semula. false bila sudah mentok. */
export function lowerResolution(renderer, baseDpr) {
    const now = renderer.getPixelRatio();
    const next = Math.max(baseDpr * 0.7, now - baseDpr * 0.15);
    if (now - next < 0.01) return false;
    renderer.setPixelRatio(next);
    return true;
}

/** Jam WIB (UTC+7) sebagai angka desimal, mis. 13.5 = 13.30 WIB. */
export function wibHour() {
    const d = new Date();
    return (d.getUTCHours() + 7 + d.getUTCMinutes() / 60) % 24;
}

export function angleDiff(a, b) {
    let diff = ((b - a + Math.PI) % (Math.PI * 2)) - Math.PI;
    if (diff < -Math.PI) diff += Math.PI * 2;
    return diff;
}

export function angleLerp(a, b, k) {
    return a + angleDiff(a, b) * k;
}

export function easeInOut(p) {
    return p < 0.5 ? 2 * p * p : 1 - Math.pow(-2 * p + 2, 2) / 2;
}

export function easeOutBounce(p) {
    const n1 = 7.5625;
    const d1 = 2.75;
    if (p < 1 / d1) return n1 * p * p;
    if (p < 2 / d1) return n1 * (p -= 1.5 / d1) * p + 0.75;
    if (p < 2.5 / d1) return n1 * (p -= 2.25 / d1) * p + 0.9375;
    return n1 * (p -= 2.625 / d1) * p + 0.984375;
}

/**
 * Gabungkan semua mesh statis per material (dan pengaturan bayangan) agar jumlah draw call turun drastis.
 * Objek dengan userData.dynamic = true (dan seluruh isinya) dibiarkan apa adanya.
 * @returns {{before: number, after: number}}
 */
export function mergeStatic(scene) {
    scene.updateMatrixWorld(true);
    const groups = new Map();
    const victims = [];

    function isDynamic(o) {
        for (let p = o; p; p = p.parent) {
            if (p.userData && p.userData.dynamic) return true;
            if (!p.visible) return true;
        }
        return false;
    }

    scene.traverse((o) => {
        if (!o.isMesh || o.isInstancedMesh || o.isSkinnedMesh || Array.isArray(o.material)) return;
        if (isDynamic(o)) return;
        const key = o.material.uuid + '|' + (o.castShadow ? 1 : 0) + (o.receiveShadow ? 1 : 0) + '|' + o.renderOrder;
        if (!groups.has(key)) groups.set(key, { material: o.material, cast: o.castShadow, receive: o.receiveShadow, renderOrder: o.renderOrder, geos: [] });
        let g = o.geometry.index ? o.geometry.toNonIndexed() : o.geometry.clone();
        ['position', 'normal', 'uv'].forEach((name) => {
            if (!g.getAttribute(name)) {
                const count = g.getAttribute('position').count;
                g.setAttribute(name, new THREE.Float32BufferAttribute(new Float32Array(count * (name === 'uv' ? 2 : 3)), name === 'uv' ? 2 : 3));
            }
        });
        Object.keys(g.attributes).forEach((name) => {
            if (!['position', 'normal', 'uv'].includes(name)) g.deleteAttribute(name);
        });
        g.morphAttributes = {};
        g.clearGroups();
        g.applyMatrix4(o.matrixWorld);
        groups.get(key).geos.push(g);
        victims.push(o);
    });

    let before = victims.length;
    let after = 0;
    groups.forEach((grp) => {
        if (grp.geos.length < 2) {
            grp.geos.forEach((g) => g.dispose());
            grp.skip = true;
            return;
        }
        const merged = mergeGeometries(grp.geos, false);
        grp.geos.forEach((g) => g.dispose());
        if (!merged) {
            grp.skip = true;
            return;
        }
        merged.computeBoundingSphere();
        const mesh = new THREE.Mesh(merged, grp.material);
        mesh.castShadow = grp.cast;
        mesh.receiveShadow = grp.receive;
        mesh.renderOrder = grp.renderOrder;
        mesh.matrixAutoUpdate = false;
        mesh.userData.merged = true;
        scene.add(mesh);
        grp.mesh = mesh;
        after++;
    });

    // Hapus mesh asli yang sudah tergabung (kelompok yang dilewati tetap dipakai apa adanya).
    victims.forEach((o) => {
        const key = o.material.uuid + '|' + (o.castShadow ? 1 : 0) + (o.receiveShadow ? 1 : 0) + '|' + o.renderOrder;
        const grp = groups.get(key);
        if (grp && grp.mesh && o.parent) o.parent.remove(o);
        else if (grp && grp.skip) { before--; }
    });
    scene.updateMatrixWorld(true);
    return { before, after };
}
