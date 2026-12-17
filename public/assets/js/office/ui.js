/**
 * Layar penuh (kanvas 3D memenuhi layar, kontrol mengambang) dan chat sebagai pop-up kanan.
 */
export function setupFullscreen(opts) {
    const workspace = document.getElementById('stoqAgentWorkspace');
    const fsBtn = document.getElementById('stoqOfficeFullscreenBtn');
    const chatBtn = document.getElementById('stoqOfficeChatBtn');
    const badge = document.getElementById('stoqOfficeChatBadge');
    const panel = document.getElementById('stoqAiWorkspaceChat');
    const input = document.getElementById('stoqAiInput');
    const closeBtn = document.getElementById('stoqAiPopupClose');
    const topbar = workspace ? workspace.querySelector('.stoq-office-topbar') : null;

    // Pop-up chat dimulai tepat di bawah toolbar mengambang (tingginya berubah saat tombol membungkus).
    function syncTop() {
        if (!workspace || !topbar) return;
        workspace.style.setProperty('--office-top', (topbar.offsetHeight + 22) + 'px');
    }
    if (window.ResizeObserver && topbar) new ResizeObserver(syncTop).observe(topbar);
    let toastHome = null;
    let unseen = 0;

    function isFullscreen() {
        return !!(workspace && workspace.classList.contains('is-fullscreen'));
    }

    function isChatOpen() {
        return !!(workspace && workspace.classList.contains('is-chat-open'));
    }

    function setBadge(n) {
        unseen = n;
        if (!badge) return;
        badge.hidden = n <= 0;
        badge.textContent = n > 9 ? '9+' : String(n);
    }

    function setChat(open, focus) {
        if (!workspace) return;
        workspace.classList.toggle('is-chat-open', open);
        if (chatBtn) chatBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (panel && isFullscreen()) panel.setAttribute('aria-hidden', open ? 'false' : 'true');
        if (open) {
            setBadge(0);
            if (focus && input) setTimeout(() => input.focus(), 220);
        }
    }

    function apply(on) {
        if (!workspace) return;
        workspace.classList.toggle('is-fullscreen', on);
        document.documentElement.classList.toggle('stoq-office-fs-lock', on);
        if (!on) {
            workspace.classList.remove('is-chat-open');
            if (panel) panel.removeAttribute('aria-hidden');
        } else if (panel) {
            panel.setAttribute('aria-hidden', 'true');
        }
        if (fsBtn) {
            fsBtn.textContent = on ? 'Keluar Layar Penuh' : 'Layar Penuh';
            fsBtn.setAttribute('aria-pressed', on ? 'true' : 'false');
        }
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
        setBadge(0);
        requestAnimationFrame(() => {
            syncTop();
            opts.onChange(on);
        });
    }

    async function toggle() {
        if (!workspace) return;
        if (isFullscreen()) {
            if (document.fullscreenElement === workspace && document.exitFullscreen) {
                await document.exitFullscreen().catch(() => {});
            }
            apply(false);
            return;
        }
        apply(true);
        if (workspace.requestFullscreen) {
            // Bila browser menolak (mis. iOS), tetap pakai layar penuh berbasis CSS.
            await workspace.requestFullscreen({ navigationUI: 'hide' }).catch(() => {});
        }
    }

    if (fsBtn) {
        if (!workspace) fsBtn.hidden = true;
        else fsBtn.addEventListener('click', toggle);
    }
    if (chatBtn) chatBtn.addEventListener('click', () => setChat(!isChatOpen(), true));
    if (closeBtn) closeBtn.addEventListener('click', () => {
        setChat(false);
        if (chatBtn) chatBtn.focus();
    });
    document.addEventListener('fullscreenchange', () => {
        if (!document.fullscreenElement && isFullscreen()) apply(false);
    });
    document.addEventListener('keydown', (e) => {
        if (e.key !== 'Escape' || !isFullscreen() || opts.isBusy()) return;
        if (isChatOpen()) {
            e.stopPropagation();
            setChat(false);
            if (chatBtn) chatBtn.focus();
        } else if (!document.fullscreenElement) {
            apply(false);
        }
    }, true);

    /** Dipanggil saat ada balasan/draft baru: beri lencana, atau buka chat bila butuh persetujuan. */
    function notify(needsAttention) {
        if (!isFullscreen() || isChatOpen()) return;
        if (needsAttention) {
            setChat(true, false);
        } else {
            setBadge(unseen + 1);
        }
    }

    return { isFullscreen, isChatOpen, setChat, notify, toggle };
}

/**
 * Kualitas grafis: Otomatis / Tinggi / Sedang / Rendah. Disimpan di localStorage.
 */
export function detectTier(gpu) {
    const cores = navigator.hardwareConcurrency || 4;
    const mem = navigator.deviceMemory || 8;
    const name = String(gpu || '').toLowerCase();
    if (window.innerWidth < 768 || cores <= 4 || mem <= 4) return 'low';
    if (/swiftshader|llvmpipe|software|microsoft basic/.test(name)) return 'low';
    // GPU terintegrasi (Intel UHD/Iris, APU AMD, GPU ponsel) cukup untuk kualitas Sedang.
    if (/intel|uhd|iris|mali|adreno|powervr|radeon\(tm\) graphics|vega \d+ graphics/.test(name)) return 'medium';
    if (cores >= 8 && mem >= 8) return 'high';
    return 'medium';
}

/** Nama GPU dari WebGL (bila browser mengizinkan). */
export function gpuName(renderer) {
    try {
        const gl = renderer.getContext();
        const ext = gl.getExtension('WEBGL_debug_renderer_info');
        return ext ? gl.getParameter(ext.UNMASKED_RENDERER_WEBGL) : gl.getParameter(gl.RENDERER);
    } catch {
        return '';
    }
}

export const TIER_LABEL = { auto: 'Otomatis', high: 'Tinggi', medium: 'Sedang', low: 'Rendah' };
const PREF_KEY = 'agenstok_office_quality';

export function loadQualityPref() {
    try {
        const v = localStorage.getItem(PREF_KEY);
        return TIER_LABEL[v] ? v : 'auto';
    } catch {
        return 'auto';
    }
}

export function saveQualityPref(v) {
    try { localStorage.setItem(PREF_KEY, v); } catch { /* abaikan */ }
}
