/**
 * Layar monitor yang hidup untuk meja staf kantor 3D.
 * Setiap peran punya tampilan kerja sendiri (chat, grafik stok, tabel audit, daftar PO).
 * Saat staf tidak di mejanya, layar menampilkan screensaver redup.
 * Kanvas digambar ulang ~5 kali per detik agar ringan.
 */
import * as THREE from 'three';

const W = 256;
const H = 150;

const THEMES = {
    chat: { accent: '#8b7ff0', title: 'Chat Agen' },
    chart: { accent: '#84cc16', title: 'Stok per Gudang' },
    table: { accent: '#ec4899', title: 'Audit Mutasi' },
    list: { accent: '#0ea5e9', title: 'Pesanan Pembelian' }
};

const CHAT_LINES = [
    ['u', 'Stok susu kotak aman?'],
    ['a', 'Sisa 12, di bawah batas minimum.'],
    ['a', 'Saya siapkan draft restock 48 pcs.'],
    ['u', 'Oke, kirim ke supplier.'],
    ['a', 'Draft siap, menunggu persetujuan.'],
    ['u', 'Ada anomali minggu ini?'],
    ['a', '1 mutasi keluar tidak wajar.']
];

function rand(seed) {
    const x = Math.sin(seed * 127.1) * 43758.5453;
    return x - Math.floor(x);
}

function roundRect(g, x, y, w, h, r) {
    g.beginPath();
    g.moveTo(x + r, y);
    g.arcTo(x + w, y, x + w, y + h, r);
    g.arcTo(x + w, y + h, x, y + h, r);
    g.arcTo(x, y + h, x, y, r);
    g.arcTo(x, y, x + w, y, r);
    g.closePath();
}

export function createScreen(kind, seed) {
    const theme = THEMES[kind] || THEMES.chat;
    const canvas = document.createElement('canvas');
    canvas.width = W;
    canvas.height = H;
    const g = canvas.getContext('2d');
    const tex = new THREE.CanvasTexture(canvas);
    tex.colorSpace = THREE.SRGBColorSpace;
    const material = new THREE.MeshStandardMaterial({
        color: 0x000000, roughness: 0.25, emissive: 0xffffff, emissiveMap: tex, emissiveIntensity: 0.6
    });

    const bars = [0.6, 0.4, 0.8, 0.3, 0.55].map((v, i) => ({ v, target: v, seed: seed * 10 + i }));
    let lastDraw = -1;
    let active = false;

    function header(t) {
        g.fillStyle = '#0f1224';
        g.fillRect(0, 0, W, H);
        g.fillStyle = '#1b1f3a';
        g.fillRect(0, 0, W, 20);
        g.fillStyle = theme.accent;
        g.beginPath();
        g.arc(11, 10, 4, 0, Math.PI * 2);
        g.fill();
        g.fillStyle = '#e5e7f5';
        g.font = 'bold 11px sans-serif';
        g.fillText(theme.title, 20, 14);
        // Indikator aktivitas berkedip di pojok kanan
        g.fillStyle = Math.sin(t * 5) > 0 ? '#22c55e' : '#166534';
        g.fillRect(W - 14, 7, 6, 6);
    }

    function drawChat(t) {
        const step = Math.floor(t / 2.2);
        const shown = 4;
        let y = 28;
        for (let k = shown - 1; k >= 0; k--) {
            const [who, text] = CHAT_LINES[(step - k + CHAT_LINES.length * 100) % CHAT_LINES.length];
            // Pesan terbaru "diketik" huruf demi huruf
            const typed = k === 0 ? text.slice(0, Math.floor(((t % 2.2) / 1.4) * text.length)) : text;
            g.font = '10px sans-serif';
            const w = Math.min(190, g.measureText(text).width + 14);
            const x = who === 'u' ? W - w - 8 : 8;
            g.fillStyle = who === 'u' ? theme.accent : '#2a2f52';
            roundRect(g, x, y, w, 22, 7);
            g.fill();
            g.fillStyle = '#ffffff';
            g.fillText(typed, x + 7, y + 15);
            y += 29;
        }
    }

    function drawChart(t) {
        const n = bars.length;
        const bw = 32;
        const gap = (W - 24 - n * bw) / (n - 1);
        bars.forEach((b, i) => {
            if (rand(b.seed + Math.floor(t / 1.5)) > 0.6) b.target = 0.2 + rand(b.seed * 3 + Math.floor(t / 1.5)) * 0.75;
            b.v += (b.target - b.v) * 0.25;
            const h = b.v * 95;
            const x = 12 + i * (bw + gap);
            g.fillStyle = b.v < 0.3 ? '#ef4444' : theme.accent;
            g.fillRect(x, H - 22 - h, bw, h);
        });
        g.strokeStyle = '#f59e0b';
        g.setLineDash([4, 3]);
        g.beginPath();
        g.moveTo(8, H - 22 - 0.3 * 95);
        g.lineTo(W - 8, H - 22 - 0.3 * 95);
        g.stroke();
        g.setLineDash([]);
        g.fillStyle = '#9ca3c7';
        g.font = '9px sans-serif';
        ['PST', 'SSU', 'CBG', 'TMR', 'UTR'].forEach((l, i) => g.fillText(l, 16 + i * (bw + gap), H - 8));
    }

    function drawTable(t) {
        const rowH = 16;
        const offset = (t * 14) % rowH;
        const first = Math.floor((t * 14) / rowH);
        g.save();
        g.beginPath();
        g.rect(0, 22, W, H - 22);
        g.clip();
        for (let r = 0; r < 9; r++) {
            const id = first + r;
            const y = 24 + r * rowH - offset;
            const flagged = rand(id + seed) > 0.82;
            g.fillStyle = flagged ? 'rgba(236,72,153,0.35)' : (id % 2 ? '#151937' : '#0f1224');
            g.fillRect(4, y, W - 8, rowH - 2);
            g.fillStyle = flagged ? '#fbcfe8' : '#c7cbe6';
            g.font = '9px monospace';
            g.fillText('TRX-' + String(1000 + id), 8, y + 11);
            g.fillText((rand(id) > 0.5 ? 'OUT ' : 'IN  ') + String(Math.floor(rand(id * 7) * 90 + 5)).padStart(3, ' '), 92, y + 11);
            g.fillText(flagged ? '⚠ cek' : 'ok', 200, y + 11);
        }
        g.restore();
    }

    function drawList(t) {
        const done = Math.floor(t / 1.8) % 6;
        for (let i = 0; i < 5; i++) {
            const y = 30 + i * 23;
            g.fillStyle = '#1b1f3a';
            roundRect(g, 8, y, W - 16, 18, 5);
            g.fill();
            const ok = i < done;
            g.fillStyle = ok ? '#22c55e' : '#374151';
            g.fillRect(14, y + 5, 8, 8);
            g.fillStyle = '#dbe2f5';
            g.font = '10px sans-serif';
            g.fillText('PO-' + String(240 + i) + '  ' + ['Susu Kotak', 'Gula 1kg', 'Minyak 2L', 'Kopi Sachet', 'Teh Celup'][i], 30, y + 13);
            g.fillStyle = ok ? '#86efac' : '#9ca3af';
            g.fillText(ok ? 'terkirim' : 'draft', W - 58, y + 13);
        }
    }

    function drawIdle(t) {
        g.fillStyle = '#0b0d1a';
        g.fillRect(0, 0, W, H);
        const x = W / 2 + Math.sin(t * 0.4 + seed) * 70;
        const y = H / 2 + Math.cos(t * 0.31 + seed) * 35;
        g.fillStyle = theme.accent;
        g.globalAlpha = 0.6;
        g.font = 'bold 16px sans-serif';
        g.textAlign = 'center';
        g.fillText('Agenstok', x, y);
        g.textAlign = 'left';
        g.globalAlpha = 1;
    }

    function update(t, isActive) {
        active = isActive;
        if (t - lastDraw < 0.2) return;
        lastDraw = t;
        if (!active) {
            drawIdle(t);
        } else {
            header(t);
            if (kind === 'chart') drawChart(t);
            else if (kind === 'table') drawTable(t);
            else if (kind === 'list') drawList(t);
            else drawChat(t);
        }
        tex.needsUpdate = true;
    }

    update(0, false);
    return { material, update };
}
