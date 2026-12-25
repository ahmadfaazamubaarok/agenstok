/**
 * Agenstok WA Gateway
 *
 * Menautkan WhatsApp milik toko sebagai "perangkat tertaut" (seperti WhatsApp Web) memakai Baileys,
 * lalu menyediakan API internal untuk aplikasi Agenstok:
 *   GET  /health
 *   GET  /sessions/:key              status + QR (data URL) bila menunggu dipindai
 *   POST /sessions/:key/start        mulai sesi / munculkan QR
 *   POST /sessions/:key/logout       putuskan & hapus sesi
 *   POST /sessions/:key/send         { to, text } kirim pesan teks
 * Pesan masuk (chat pribadi, teks) diteruskan ke WEBHOOK_URL. Aplikasi yang memutuskan mana yang disimpan.
 *
 * Semua permintaan wajib membawa header X-Gateway-Token. Mode tiruan (WA_MOCK=1) untuk pengujian
 * tanpa WhatsApp sungguhan: QR palsu, POST /sessions/:key/mock-scan, POST /sessions/:key/mock-incoming.
 */
import http from 'node:http';
import fs from 'node:fs/promises';
import path from 'node:path';
import crypto from 'node:crypto';
import { spawn } from 'node:child_process';
import QRCode from 'qrcode';
import pino from 'pino';
import makeWASocket, { useMultiFileAuthState, DisconnectReason, Browsers, fetchLatestBaileysVersion, normalizeMessageContent, downloadMediaMessage } from '@whiskeysockets/baileys';

const PORT = parseInt(process.env.PORT || '3001', 10);
const TOKEN = process.env.GATEWAY_TOKEN || '';
const WEBHOOK_URL = process.env.WEBHOOK_URL || '';
const DATA_DIR = process.env.DATA_DIR || '/data/sessions';
const MOCK = process.env.WA_MOCK === '1';
const MAX_QR_ROUNDS = 6;

const logger = pino({ level: process.env.LOG_LEVEL || 'warn' });
const sessions = new Map();

if (!TOKEN) {
    console.error('GATEWAY_TOKEN wajib diisi.');
    process.exit(1);
}

function publicState(s) {
    return {
        state: s ? s.state : 'disconnected',
        qr: s && s.state === 'qr' ? s.qr : null,
        me: s && s.me ? s.me : null,
        error: s ? s.error : null,
        mock: MOCK
    };
}

function phoneFromJid(jid) {
    if (!jid || !jid.endsWith('@s.whatsapp.net')) return null;
    return jid.split('@')[0].split(':')[0];
}

async function postWebhook(payload) {
    if (!WEBHOOK_URL) return;
    for (let attempt = 0; attempt < 3; attempt++) {
        try {
            const res = await fetch(WEBHOOK_URL, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-Gateway-Token': TOKEN },
                body: JSON.stringify(payload)
            });
            if (res.ok) return;
            logger.warn({ status: res.status }, 'webhook ditolak');
            if (res.status < 500) return;
        } catch (e) {
            logger.warn({ err: e.message }, 'webhook gagal');
        }
        await new Promise((r) => setTimeout(r, 1500 * (attempt + 1)));
    }
}

const MAX_IMAGE_BYTES = 8 * 1024 * 1024;

// PCM mentah (hasil Gemini TTS) -> OGG/Opus agar WhatsApp menampilkannya
// sebagai voice note asli (ptt). Membutuhkan ffmpeg di image gateway.
function pcmToOpus(buf, rate) {
    return new Promise((resolve, reject) => {
        const ff = spawn('ffmpeg', ['-hide_banner', '-loglevel', 'error',
            '-f', 's16le', '-ar', String(rate || 24000), '-ac', '1', '-i', 'pipe:0',
            '-c:a', 'libopus', '-b:a', '32k', '-f', 'ogg', 'pipe:1']);
        const chunks = [];
        ff.stdout.on('data', (c) => chunks.push(c));
        ff.on('error', reject);
        ff.on('close', (code) => code === 0 && chunks.length
            ? resolve(Buffer.concat(chunks))
            : reject(new Error('ffmpeg gagal mengonversi audio (kode ' + code + ').')));
        ff.stdin.end(buf);
    });
}

const MAX_AUDIO_BYTES = 5 * 1024 * 1024;
const MAX_AUDIO_SECONDS = 120;
async function startSession(key) {
    let s = sessions.get(key);
    if (s && ['connecting', 'qr', 'connected'].includes(s.state)) return s;
    s = s || { key, state: 'disconnected', qr: null, me: null, error: null, qrRounds: 0, stopped: false, sock: null };
    s.stopped = false;
    s.error = null;
    s.qrRounds = 0;
    s.qr = null;
    s.state = 'connecting';
    sessions.set(key, s);

    if (MOCK) {
        s.qr = await QRCode.toDataURL('agenstok-mock-' + key + '-' + crypto.randomUUID());
        s.state = 'qr';
        return s;
    }

    const dir = path.join(DATA_DIR, key);
    await fs.mkdir(dir, { recursive: true });
    const { state, saveCreds } = await useMultiFileAuthState(dir);
    let version;
    try {
        ({ version } = await fetchLatestBaileysVersion());
    } catch {
        version = undefined;
    }

    const sock = makeWASocket({
        version,
        auth: state,
        logger,
        browser: Browsers.ubuntu('Agenstok'),
        markOnlineOnConnect: false,
        syncFullHistory: false,
        generateHighQualityLinkPreview: false
    });
    s.sock = sock;

    sock.ev.on('creds.update', saveCreds);

    sock.ev.on('connection.update', async (u) => {
        if (u.qr) {
            s.qrRounds += 1;
            if (s.qrRounds > MAX_QR_ROUNDS) {
                s.stopped = true;
                s.state = 'disconnected';
                s.qr = null;
                s.error = 'QR kedaluwarsa karena tidak dipindai. Tekan Hubungkan lagi.';
                try { sock.end(undefined); } catch { /* abaikan */ }
                return;
            }
            s.qr = await QRCode.toDataURL(u.qr, { margin: 1, width: 320 });
            s.state = 'qr';
        }
        if (u.connection === 'open') {
            s.state = 'connected';
            s.qr = null;
            s.qrRounds = 0;
            s.error = null;
            const id = sock.user?.id || '';
            s.me = { id, phone: phoneFromJid(id.replace(/:\d+@/, '@')) || id.split(':')[0].split('@')[0], name: sock.user?.name || sock.user?.verifiedName || null };
            logger.warn({ key, phone: s.me.phone }, 'tersambung');
        }
        if (u.connection === 'close') {
            const code = u.lastDisconnect?.error?.output?.statusCode;
            s.sock = null;
            if (code === DisconnectReason.loggedOut) {
                s.state = 'disconnected';
                s.me = null;
                s.qr = null;
                s.error = 'WhatsApp diputus dari HP. Pindai QR lagi untuk menyambungkan.';
                await fs.rm(dir, { recursive: true, force: true });
                return;
            }
            if (s.stopped) {
                if (s.state !== 'disconnected') s.state = 'disconnected';
                return;
            }
            s.state = 'connecting';
            setTimeout(() => { if (!s.stopped) startSession(key).catch((e) => { s.error = e.message; }); }, 2500);
            s.state = 'reconnecting';
        }
    });

    sock.ev.on('messages.upsert', async ({ messages, type }) => {
        if (type !== 'notify') return;
        for (const msg of messages) {
            const k = msg.key || {};
            if (k.fromMe) continue;
            const jid = k.remoteJid || '';
            if (jid.endsWith('@g.us') || jid === 'status@broadcast' || jid.endsWith('@newsletter')) continue;
            const content = normalizeMessageContent(msg.message);
            if (!content) continue;
            const doc = content.documentMessage;
            const imageMsg = content.imageMessage || (doc?.mimetype?.startsWith('image/') ? doc : null);
            const text = content.conversation || content.extendedTextMessage?.text
                || imageMsg?.caption || content.videoMessage?.caption || doc?.caption || '';
            const audioMsg = !text ? content.audioMessage : null;
            if (!text && !audioMsg && !imageMsg) continue;
            const from = phoneFromJid(k.remoteJidAlt) || phoneFromJid(jid);
            if (!from) continue;

            const payload = { session: key, from, text, id: k.id, timestamp: Number(msg.messageTimestamp || 0), push_name: msg.pushName || null };
            if (audioMsg) {
                const seconds = Number(audioMsg.seconds || 0);
                if (seconds > MAX_AUDIO_SECONDS) continue;
                try {
                    const buf = await downloadMediaMessage(msg, 'buffer', {}, { logger, reuploadRequest: sock.updateMediaMessage });
                    if (!buf || buf.length === 0 || buf.length > MAX_AUDIO_BYTES) continue;
                    payload.audio = {
                        base64: buf.toString('base64'),
                        mime_type: String(audioMsg.mimetype || 'audio/ogg').split(';')[0].trim() || 'audio/ogg',
                        seconds
                    };
                } catch (e) {
                    logger.warn({ err: e.message }, 'gagal mengunduh voice note');
                    continue;
                }
            }
            if (imageMsg) {
                // Tetap tandai foto yang gagal agar caption tidak dianggap perintah teks.
                payload.image = {};
                try {
                    if (Number(imageMsg.fileLength) > MAX_IMAGE_BYTES) throw new Error('Foto melebihi 8 MiB');
                    const buf = await downloadMediaMessage(msg, 'buffer', {}, { logger, reuploadRequest: sock.updateMediaMessage });
                    if (buf && buf.length > 0 && buf.length <= MAX_IMAGE_BYTES) {
                        payload.image = {
                            base64: buf.toString('base64'),
                            mime_type: String(imageMsg.mimetype || 'image/jpeg').split(';')[0].trim() || 'image/jpeg'
                        };
                    }
                } catch (e) {
                    logger.warn({ err: e.message }, 'gagal mengunduh foto masuk');
                }
            }
            await postWebhook(payload);
        }
    });

    return s;
}

async function logoutSession(key) {
    const s = sessions.get(key);
    if (s) {
        s.stopped = true;
        if (s.sock) {
            try { await s.sock.logout(); } catch { /* abaikan */ }
            try { s.sock.end(undefined); } catch { /* abaikan */ }
        }
        s.state = 'disconnected';
        s.me = null;
        s.qr = null;
        s.qrRounds = 0;
        s.error = null;
        s.sock = null;
    }
    await fs.rm(path.join(DATA_DIR, key), { recursive: true, force: true });
}

async function sendText(key, to, text) {
    const s = sessions.get(key);
    if (!s || s.state !== 'connected') return { ok: false, error: 'WhatsApp agen belum tersambung.' };
    const digits = String(to || '').replace(/\D+/g, '');
    if (digits.length < 9) return { ok: false, error: 'Nomor tujuan tidak valid.' };
    if (!text || String(text).length > 4000) return { ok: false, error: 'Isi pesan kosong atau terlalu panjang.' };
    if (MOCK) return { ok: true, id: 'MOCK-' + crypto.randomUUID() };

    const jid = digits + '@s.whatsapp.net';
    try {
        const [exists] = await s.sock.onWhatsApp(jid);
        if (!exists || !exists.exists) return { ok: false, error: 'Nomor ' + digits + ' tidak terdaftar di WhatsApp.' };
        const sent = await s.sock.sendMessage(exists.jid || jid, { text: String(text) });
        return { ok: true, id: sent?.key?.id || null };
    } catch (e) {
        return { ok: false, error: e.message || 'Pengiriman gagal.' };
    }
}

// Pulihkan sesi yang sudah tertaut saat gateway dinyalakan ulang.
async function restoreSessions() {
    if (MOCK) return;
    await fs.mkdir(DATA_DIR, { recursive: true });
    const entries = await fs.readdir(DATA_DIR, { withFileTypes: true });
    for (const e of entries) {
        if (!e.isDirectory()) continue;
        try {
            await fs.access(path.join(DATA_DIR, e.name, 'creds.json'));
            await startSession(e.name);
        } catch { /* belum pernah tertaut */ }
    }
}

// ----------------------------------------------------------------------
// HTTP API
// ----------------------------------------------------------------------
function send(res, status, body) {
    res.writeHead(status, { 'Content-Type': 'application/json' });
    res.end(JSON.stringify(body));
}

async function sendAudio(key, to, base64, mimetype, ptt) {
    const s = sessions.get(key);
    if (!s || s.state !== 'connected') return { ok: false, error: 'WhatsApp agen belum tersambung.' };
    const digits = String(to || '').replace(/\D+/g, '');
    if (digits.length < 9) return { ok: false, error: 'Nomor tujuan tidak valid.' };
    if (!base64 || typeof base64 !== 'string') return { ok: false, error: 'Data audio kosong.' };
    if (MOCK) return { ok: true, id: 'MOCKAUDIO-' + crypto.randomUUID() };

    let buf = Buffer.from(base64, 'base64');
    if (!buf.length || buf.length > MAX_AUDIO_BYTES) return { ok: false, error: 'Ukuran audio tidak valid.' };
    let mime = String(mimetype || 'audio/mpeg');
    if (mime.startsWith('audio/pcm')) {
        const rate = parseInt((mime.match(/rate=(\d+)/) || [])[1] || '24000', 10);
        try {
            buf = await pcmToOpus(buf, rate);
            mime = 'audio/ogg; codecs=opus';
            ptt = true;
        } catch (e) {
            return { ok: false, error: e.message };
        }
    }

    const jid = digits + '@s.whatsapp.net';
    try {
        const [exists] = await s.sock.onWhatsApp(jid);
        if (!exists || !exists.exists) return { ok: false, error: 'Nomor ' + digits + ' tidak terdaftar di WhatsApp.' };
        const sent = await s.sock.sendMessage(exists.jid || jid, {
            audio: buf,
            mimetype: mime,
            ptt: Boolean(ptt)
        });
        return { ok: true, id: sent?.key?.id || null };
    } catch (e) {
        return { ok: false, error: e.message || 'Pengiriman audio gagal.' };
    }
}

const MAX_MEDIA_BYTES = 16 * 1024 * 1024;

// Kirim gambar (caption opsional) atau dokumen (nama file wajib) sebagai base64.
async function sendMedia(key, to, base64, mimetype, kind, caption, fileName) {
    const s = sessions.get(key);
    if (!s || s.state !== 'connected') return { ok: false, error: 'WhatsApp agen belum tersambung.' };
    const digits = String(to || '').replace(/\D+/g, '');
    if (digits.length < 9) return { ok: false, error: 'Nomor tujuan tidak valid.' };
    if (!base64 || typeof base64 !== 'string') return { ok: false, error: 'Data berkas kosong.' };
    const mime = String(mimetype || '').split(';')[0].trim();
    if (kind === 'image' && !['image/jpeg', 'image/png', 'image/webp'].includes(mime)) {
        return { ok: false, error: 'Format gambar harus JPEG, PNG, atau WebP.' };
    }
    if (MOCK) return { ok: true, id: 'MOCKMEDIA-' + crypto.randomUUID() };

    const buf = Buffer.from(base64, 'base64');
    if (!buf.length || buf.length > MAX_MEDIA_BYTES) return { ok: false, error: 'Ukuran berkas tidak valid (maks 16 MB).' };

    const jid = digits + '@s.whatsapp.net';
    try {
        const [exists] = await s.sock.onWhatsApp(jid);
        if (!exists || !exists.exists) return { ok: false, error: 'Nomor ' + digits + ' tidak terdaftar di WhatsApp.' };
        const content = kind === 'image'
            ? { image: buf, mimetype: mime, caption: caption ? String(caption).slice(0, 1024) : undefined }
            : { document: buf, mimetype: mime || 'application/octet-stream', fileName: String(fileName || 'berkas').slice(0, 200), caption: caption ? String(caption).slice(0, 1024) : undefined };
        const sent = await s.sock.sendMessage(exists.jid || jid, content);
        return { ok: true, id: sent?.key?.id || null };
    } catch (e) {
        return { ok: false, error: e.message || 'Pengiriman berkas gagal.' };
    }
}

async function readJson(req, maxBytes = 64 * 1024) {
    const chunks = [];
    let size = 0;
    for await (const c of req) {
        size += c.length;
        if (size > maxBytes) throw new Error('Body terlalu besar');
        chunks.push(c);
    }
    if (!chunks.length) return {};
    return JSON.parse(Buffer.concat(chunks).toString('utf8'));
}

function tokenOk(req) {
    const given = String(req.headers['x-gateway-token'] || '');
    const a = Buffer.from(given);
    const b = Buffer.from(TOKEN);
    return a.length === b.length && crypto.timingSafeEqual(a, b);
}

const server = http.createServer(async (req, res) => {
    try {
        const url = new URL(req.url, 'http://localhost');
        if (url.pathname === '/health') return send(res, 200, { ok: true, mock: MOCK, sessions: sessions.size });
        if (!tokenOk(req)) return send(res, 401, { ok: false, error: 'Token tidak valid.' });

        const m = url.pathname.match(/^\/sessions\/([a-z0-9_-]{1,40})(?:\/([a-z-]+))?$/);
        if (!m) return send(res, 404, { ok: false, error: 'Tidak ditemukan.' });
        const [, key, action] = m;

        if (req.method === 'GET' && !action) return send(res, 200, publicState(sessions.get(key)));
        if (req.method !== 'POST') return send(res, 405, { ok: false, error: 'Metode tidak didukung.' });

        if (action === 'start') {
            const s = await startSession(key);
            return send(res, 200, publicState(s));
        }
        if (action === 'logout') {
            await logoutSession(key);
            return send(res, 200, { ok: true, ...publicState(sessions.get(key)) });
        }
        if (action === 'send') {
            const body = await readJson(req);
            const r = await sendText(key, body.to, body.text);
            return send(res, r.ok ? 200 : 422, r);
        }
        if (action === 'send-audio') {
            const body = await readJson(req, 8 * 1024 * 1024);
            const r = await sendAudio(key, body.to, body.base64, body.mimetype, body.ptt !== false);
            return send(res, r.ok ? 200 : 422, r);
        }
        if (action === 'send-image' || action === 'send-document') {
            const body = await readJson(req, 24 * 1024 * 1024);
            const r = await sendMedia(key, body.to, body.base64, body.mimetype,
                action === 'send-image' ? 'image' : 'document', body.caption, body.file_name);
            return send(res, r.ok ? 200 : 422, r);
        }
        if (MOCK && action === 'mock-scan') {
            const s = sessions.get(key) || await startSession(key);
            s.state = 'connected';
            s.qr = null;
            s.me = { id: '6280000000000@s.whatsapp.net', phone: '6280000000000', name: 'Toko Demo (tiruan)' };
            return send(res, 200, publicState(s));
        }
        if (MOCK && action === 'mock-incoming') {
            const body = await readJson(req);
            await postWebhook({ session: key, from: String(body.from || ''), text: String(body.text || ''), id: 'MOCKIN-' + crypto.randomUUID(), timestamp: Math.floor(Date.now() / 1000), push_name: body.push_name || null });
            return send(res, 200, { ok: true });
        }
        return send(res, 404, { ok: false, error: 'Aksi tidak dikenal.' });
    } catch (e) {
        logger.error({ err: e.message }, 'permintaan gagal');
        return send(res, 500, { ok: false, error: 'Kesalahan gateway: ' + e.message });
    }
});

server.listen(PORT, () => {
    console.log('Agenstok WA gateway siap di port ' + PORT + (MOCK ? ' (mode tiruan)' : ''));
    restoreSessions().catch((e) => logger.error({ err: e.message }, 'gagal memulihkan sesi'));
});
