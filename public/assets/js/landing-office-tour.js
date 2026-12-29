import * as THREE from 'three';
import { RoomEnvironment } from 'three/addons/environments/RoomEnvironment.js';
import { createKit, mergeStatic, throttleShadows, lowerResolution } from './office/util.js';
import { createNav } from './office/nav.js';
import { buildRoom, ROOM } from './office/room.js';
import { buildWarehouse } from './office/warehouse.js';
import { buildStaff } from './office/staff.js';

/**
 * Tur Kantor AI 3D untuk landing page:
 * memakai ulang modul ./office/*.js tanpa API auth, kamera mengikuti scroll dari langit ke dalam kantor.
 */
(function () {
    const section = document.getElementById('kantor-ai');
    const track = document.getElementById('officeTourTrack');
    const canvas = document.getElementById('landingOfficeCanvas');
    const wrap = document.getElementById('landingOfficeWrap');
    const loadingEl = document.getElementById('landingOfficeLoading');
    const fallbackEl = document.getElementById('landingOfficeFallback');
    const captions = Array.prototype.slice.call(document.querySelectorAll('.office-tour-cap'));
    const dots = Array.prototype.slice.call(document.querySelectorAll('.office-tour-dot'));
    const skyLayer = document.getElementById('officeTourSky');

    if (!section || !track || !canvas || !wrap) return;

    const reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    let started = false;
    let activeStep = -1;

    function getTrackProgress() {
        const rect = track.getBoundingClientRect();
        const top = window.pageYOffset + rect.top;
        const travel = track.offsetHeight - window.innerHeight;
        if (travel <= 0) return 0;
        return Math.max(0, Math.min(1, (window.pageYOffset - top) / travel));
    }

    function stepFromProgress(p) {
        if (p < 0.22) return 0;
        if (p < 0.48) return 1;
        if (p < 0.75) return 2;
        return 3;
    }

    function setCaption(step) {
        if (step === activeStep) return;
        activeStep = step;
        captions.forEach((el, i) => el.classList.toggle('is-active', i === step));
        dots.forEach((el, i) => {
            const on = i === step;
            el.classList.toggle('is-active', on);
            if (on) el.setAttribute('aria-current', 'true');
            else el.removeAttribute('aria-current');
        });
    }

    dots.forEach((dot) => {
        dot.addEventListener('click', () => {
            const idx = parseInt(dot.getAttribute('data-office-step'), 10) || 0;
            const stops = [0.06, 0.34, 0.62, 0.88];
            const top = window.pageYOffset + track.getBoundingClientRect().top;
            const travel = track.offsetHeight - window.innerHeight;
            window.scrollTo({ top: top + travel * stops[idx], behavior: 'smooth' });
        });
    });

    function initScene() {
        if (started) return;
        started = true;

        const isMobile = window.innerWidth < 760;
        const quality = { tier: isMobile ? 'low' : 'medium' };

        let renderer;
        try {
            renderer = new THREE.WebGLRenderer({
                canvas,
                antialias: !isMobile,
                alpha: false,
                powerPreference: 'high-performance'
            });
        } catch {
            if (fallbackEl) fallbackEl.hidden = false;
            if (loadingEl) loadingEl.hidden = true;
            return;
        }

        const baseDpr = Math.min(window.devicePixelRatio || 1, isMobile ? 1.25 : 1.5);
        renderer.setPixelRatio(baseDpr);
        renderer.outputColorSpace = THREE.SRGBColorSpace;
        renderer.toneMapping = THREE.ACESFilmicToneMapping;
        renderer.toneMappingExposure = 1.02;
        renderer.shadowMap.enabled = !isMobile;
        renderer.shadowMap.type = THREE.PCFShadowMap;

        const scene = new THREE.Scene();
        const pmrem = new THREE.PMREMGenerator(renderer);
        scene.environment = pmrem.fromScene(new RoomEnvironment(), 0.04).texture;
        scene.environmentIntensity = 0.45;

        const camera = new THREE.PerspectiveCamera(36, 1.6, 0.1, 220);

        const data = {
            warehouses: [
                { id: 1, code: 'GDG-01', name: 'Gudang Pusat', total: 42, out: 1, low: 3 },
                { id: 2, code: 'GDG-02', name: 'Gudang Barat', total: 28, out: 0, low: 2 },
                { id: 3, code: 'GDG-03', name: 'Gudang Timur', total: 19, out: 0, low: 1 },
                { id: 4, code: 'ET-01', name: 'Etalase Cabang', total: 15, out: 0, low: 0 }
            ],
            warehouseTotal: 4,
            pending: { restock: 3, anomaly: 1, dead: 2 },
            openPo: 2
        };

        const labelsLayer = document.createElement('div');
        const kit = createKit(scene, { quality });
        const nav = createNav({ minX: ROOM.minX + 0.15, maxX: ROOM.maxX - 0.15, minZ: ROOM.minZ + 0.15, maxZ: ROOM.maxZ + 2 }, 0.25);
        const ctx = { scene, renderer, kit, nav, data, labelsLayer, reduceMotion, quality };

        const room = buildRoom(ctx);
        const wh = buildWarehouse(ctx);
        mergeStatic(scene);

        if (room.sun) {
            room.sun.castShadow = !isMobile;
            if (!isMobile) {
                room.sun.shadow.mapSize.set(1024, 1024);
            }
        }
        room.setTimeOfDay(12.5);

        // Cerahkan latar belakang scene ke biru langit lembut agar selaras dengan transisi langit
        const skyColor = new THREE.Color('#c8e6fb');
        const officeColor = new THREE.Color('#dce8f2');
        const activeBg = new THREE.Color();
        scene.background = activeBg.copy(skyColor);

        const homes = Object.assign({}, room.homes, { logistics: { x: 4.1, z: 5.92, rot: Math.PI } });
        let team = null;
        // Karakter (±1 MB) menyusul; kantor & gudang langsung tampil tanpa menunggunya.
        buildStaff(ctx, homes).then((t) => { team = t; }).catch(() => {});

        if (loadingEl) loadingEl.hidden = true;

        function handleResize() {
            const w = wrap.clientWidth || window.innerWidth;
            const h = Math.max(1, wrap.clientHeight || window.innerHeight);
            camera.aspect = w / h;
            camera.updateProjectionMatrix();
            renderer.setSize(w, h, false);
        }
        window.addEventListener('resize', handleResize);
        if (window.ResizeObserver) new ResizeObserver(handleResize).observe(wrap);
        handleResize();

        // Arc film: Langit -> mata orang dari kejauhan -> jalan menyusuri kantor & gudang -> naik kembali melihat langit
        const posCurve = new THREE.CatmullRomCurve3([
            new THREE.Vector3(-3.0, 2.2, 26.0),    // 1. Awal: menatap langit
            new THREE.Vector3(-3.0, 2.1, 22.0),    // 2. Mata orang melihat kantor dari kejauhan
            new THREE.Vector3(-3.4, 2.0, 12.5),    // 3. Mendekat ke pintu depan kantor
            new THREE.Vector3(-4.2, 1.9, 5.2),     // 4. Masuk area kantor (perspektif mata)
            new THREE.Vector3(-5.8, 1.9, 0.2),     // 5. Melewati meja rapat & tim agen
            new THREE.Vector3(-2.0, 2.0, -3.4),    // 6. Menuju papan tulis & sisi utara
            new THREE.Vector3(3.4, 2.1, -2.4),     // 7. Melangkah masuk ke sisi gudang
            new THREE.Vector3(6.2, 2.0, 2.4),      // 8. Menyusuri lorong rak gudang
            new THREE.Vector3(9.0, 2.2, 8.8),      // 9. Keluar area logistik
            new THREE.Vector3(12.5, 11.5, 25.0)    // 10. Ending: mundur melihat kantor & gudang penuh
        ], false, 'centripetal', 0.5);

        const targetCurve = new THREE.CatmullRomCurve3([
            new THREE.Vector3(-2.6, 5.2, -6.0),    // 1. Sedikit melihat ke langit & atas gedung
            new THREE.Vector3(-2.0, 1.8, 0.0),     // 2. Melihat kantor dari kejauhan
            new THREE.Vector3(-3.2, 1.6, 0.0),     // 3. Fokus pintu & isi kantor
            new THREE.Vector3(-5.4, 1.5, -3.2),    // 4. Lurus ke meja rapat & meja kerja
            new THREE.Vector3(-1.4, 1.5, -5.0),    // 5. Menatap papan tulis & meja utara
            new THREE.Vector3(5.6, 1.5, -1.6),     // 6. Menoleh ke arah area gudang
            new THREE.Vector3(6.8, 1.5, 4.6),      // 7. Melihat sepanjang lorong rak ke depan
            new THREE.Vector3(4.0, 1.2, 1.5),      // 8. Mulai menoleh balik ke markas
            new THREE.Vector3(0.4, 0.8, 0.0),      // 9. Mengunci kantor penuh
            new THREE.Vector3(0.0, 0.6, 0.0)       // 10. Ending: kantor penuh
        ], false, 'centripetal', 0.5);

        const camPos = new THREE.Vector3();
        const camTarget = new THREE.Vector3();

        function applyCamera(p) {
            const u = Math.max(0, Math.min(1, p));
            posCurve.getPointAt(u, camPos);
            targetCurve.getPointAt(u, camTarget);
            camera.position.copy(camPos);
            camera.lookAt(camTarget);

            // Masking lingkaran sticky: membesar di awal, terbuka penuh saat tour, mengecil saat keluar
            if (!reduceMotion) {
                let radius = 150;
                if (u < 0.08) {
                    const k = u / 0.08;
                    radius = 6 + k * 144;
                } else if (u > 0.92) {
                    const k = (1 - u) / 0.08;
                    radius = Math.max(0, k * 150);
                }
                const clip = `circle(${radius.toFixed(2)}% at 50% 50%)`;
                wrap.style.clipPath = clip;
                wrap.style.webkitClipPath = clip;

                const stickyEl = wrap.parentElement;
                if (stickyEl) {
                    stickyEl.style.backgroundColor = '#ffffff';
                }
            }

            // Overlay langit hanya memudar sebentar di pembukaan
            const skyFade = Math.max(0, Math.min(1, 1 - u / 0.08));
            if (skyLayer) skyLayer.style.opacity = String(skyFade.toFixed(3));
            activeBg.lerpColors(officeColor, skyColor, skyFade);
            scene.background = activeBg;
        }

        let targetP = reduceMotion ? 0.30 : getTrackProgress();
        let currentP = targetP;
        let lastTime = performance.now();
        let inView = true;
        const fps = { frames: 0, since: performance.now() + 2000 }; // 2 detik awal untuk pemanasan

        if ('IntersectionObserver' in window) {
            new IntersectionObserver((entries) => {
                inView = entries.some((e) => e.isIntersecting);
            }, { rootMargin: '120px 0px' }).observe(section);
        }

        function tick(now) {
            requestAnimationFrame(tick);
            if (!inView) return;

            // Resolusi turun bila di bawah 40 FPS; jeda di luar layar tidak ikut dihitung.
            if (now - lastTime > 1000) {
                fps.frames = 0;
                fps.since = now;
            } else if (now > fps.since) {
                fps.frames++;
                if (now - fps.since > 2000) {
                    if ((fps.frames * 1000) / (now - fps.since) < 40) lowerResolution(renderer, baseDpr);
                    fps.frames = 0;
                    fps.since = now;
                }
            }

            const dt = Math.min(0.05, (now - lastTime) / 1000);
            lastTime = now;

            targetP = reduceMotion ? 0.30 : getTrackProgress();
            // Mengikuti kecepatan scroll secara langsung tanpa delay/magnet
            currentP = targetP;

            setCaption(stepFromProgress(currentP));
            applyCamera(currentP);

            const t = now * 0.001;
            if (team) team.tick(t, dt, () => {}); // label nama tidak ditampilkan di tur ini
            Object.entries(room.deskScreens).forEach(([role, sc]) => sc.update(t, !!(team && team.staff[role] && team.staff[role].atDesk)));
            if (wh.logisticsScreen) wh.logisticsScreen.update(t, !!(team && team.staff.logistics && team.staff.logistics.atDesk));
            wh.tick(t, now, dt);
            room.tick(t, now);
            throttleShadows(renderer);
            renderer.render(scene, camera);
        }

        setCaption(stepFromProgress(currentP));
        applyCamera(currentP);
        requestAnimationFrame(tick);
    }

    // Siapkan kantor begitu halaman selesai dimuat, sebelum pengunjung sampai ke bagian ini.
    // Mode hemat data tetap menunggu sampai bagiannya didekati.
    if (!(navigator.connection && navigator.connection.saveData)) {
        const idle = window.requestIdleCallback || ((fn) => setTimeout(fn, 200));
        const warmUp = () => idle(initScene, { timeout: 1500 });
        if (document.readyState === 'complete') warmUp();
        else window.addEventListener('load', warmUp, { once: true });
    }

    // Pengunjung yang scroll lebih cepat dari itu: mulai saat bagiannya didekati.
    if ('IntersectionObserver' in window) {
        const lazyObs = new IntersectionObserver((entries) => {
            if (entries.some((e) => e.isIntersecting)) {
                lazyObs.disconnect();
                initScene();
            }
        }, { rootMargin: '320px 0px' });
        lazyObs.observe(section);
    } else {
        initScene();
    }
})();
