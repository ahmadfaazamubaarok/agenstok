/**
 * Peta jalan sederhana untuk robot: grid 0,25 m di atas lantai, rintangan berupa persegi
 * (meja, rak, dinding partisi) dan lingkaran (meja rapat). Jalur dicari dengan A* lalu
 * dirapikan (string pulling) agar langkah robot terlihat alami, bukan zig-zag.
 */
export function createNav(bounds, cell) {
    const size = cell || 0.25;
    const cols = Math.ceil((bounds.maxX - bounds.minX) / size);
    const rows = Math.ceil((bounds.maxZ - bounds.minZ) / size);
    const blocked = new Uint8Array(cols * rows);

    const toCol = (x) => Math.max(0, Math.min(cols - 1, Math.floor((x - bounds.minX) / size)));
    const toRow = (z) => Math.max(0, Math.min(rows - 1, Math.floor((z - bounds.minZ) / size)));
    const cx = (c) => bounds.minX + (c + 0.5) * size;
    const cz = (r) => bounds.minZ + (r + 0.5) * size;

    function blockRect(x, z, w, d, pad) {
        const p = pad === undefined ? 0.22 : pad;
        const c0 = toCol(x - w / 2 - p);
        const c1 = toCol(x + w / 2 + p);
        const r0 = toRow(z - d / 2 - p);
        const r1 = toRow(z + d / 2 + p);
        for (let r = r0; r <= r1; r++) {
            for (let c = c0; c <= c1; c++) blocked[r * cols + c] = 1;
        }
    }

    function blockCircle(x, z, radius, pad) {
        const rr = radius + (pad === undefined ? 0.22 : pad);
        for (let r = toRow(z - rr); r <= toRow(z + rr); r++) {
            for (let c = toCol(x - rr); c <= toCol(x + rr); c++) {
                if (Math.hypot(cx(c) - x, cz(r) - z) <= rr) blocked[r * cols + c] = 1;
            }
        }
    }

    function isFree(c, r) {
        return c >= 0 && r >= 0 && c < cols && r < rows && !blocked[r * cols + c];
    }

    function nearestFree(c, r) {
        if (isFree(c, r)) return [c, r];
        for (let rad = 1; rad < 12; rad++) {
            for (let dr = -rad; dr <= rad; dr++) {
                for (let dc = -rad; dc <= rad; dc++) {
                    if (Math.max(Math.abs(dr), Math.abs(dc)) !== rad) continue;
                    if (isFree(c + dc, r + dr)) return [c + dc, r + dr];
                }
            }
        }
        return [c, r];
    }

    function lineFree(c0, r0, c1, r1) {
        const steps = Math.max(Math.abs(c1 - c0), Math.abs(r1 - r0)) * 2;
        for (let i = 0; i <= steps; i++) {
            const t = steps === 0 ? 0 : i / steps;
            const c = Math.round(c0 + (c1 - c0) * t);
            const r = Math.round(r0 + (r1 - r0) * t);
            if (!isFree(c, r)) return false;
        }
        return true;
    }

    /**
     * Cari jalur dari (x0,z0) ke (x1,z1). Titik awal/akhir boleh berada di dalam rintangan
     * (mis. kursi di depan meja): robot keluar/masuk lewat sel bebas terdekat.
     * @returns {Array<{x:number,z:number}>}
     */
    function findPath(x0, z0, x1, z1) {
        const [sc, sr] = nearestFree(toCol(x0), toRow(z0));
        const [ec, er] = nearestFree(toCol(x1), toRow(z1));
        const start = sr * cols + sc;
        const goal = er * cols + ec;

        const g = new Float32Array(cols * rows).fill(Infinity);
        const came = new Int32Array(cols * rows).fill(-1);
        const closed = new Uint8Array(cols * rows);
        const open = [start];
        g[start] = 0;
        const h = (i) => Math.hypot((i % cols) - ec, Math.floor(i / cols) - er);
        const f = new Float32Array(cols * rows).fill(Infinity);
        f[start] = h(start);

        let found = false;
        let guard = 0;
        while (open.length && guard++ < 20000) {
            let bi = 0;
            for (let i = 1; i < open.length; i++) if (f[open[i]] < f[open[bi]]) bi = i;
            const cur = open.splice(bi, 1)[0];
            if (cur === goal) {
                found = true;
                break;
            }
            closed[cur] = 1;
            const c = cur % cols;
            const r = Math.floor(cur / cols);
            for (let dr = -1; dr <= 1; dr++) {
                for (let dc = -1; dc <= 1; dc++) {
                    if (!dr && !dc) continue;
                    const nc = c + dc;
                    const nr = r + dr;
                    if (!isFree(nc, nr)) continue;
                    if (dr && dc && (!isFree(c + dc, r) || !isFree(c, r + dr))) continue;
                    const ni = nr * cols + nc;
                    if (closed[ni]) continue;
                    const cost = g[cur] + (dr && dc ? 1.414 : 1);
                    if (cost < g[ni]) {
                        g[ni] = cost;
                        f[ni] = cost + h(ni);
                        came[ni] = cur;
                        if (!open.includes(ni)) open.push(ni);
                    }
                }
            }
        }

        if (!found) return [{ x: x1, z: z1 }];

        const cells = [];
        for (let i = goal; i !== -1; i = came[i]) cells.push(i);
        cells.reverse();

        // Rapikan: lompat ke sel terjauh yang masih terlihat lurus.
        const pts = [];
        let anchor = 0;
        while (anchor < cells.length - 1) {
            let next = anchor + 1;
            for (let j = cells.length - 1; j > anchor + 1; j--) {
                if (lineFree(cells[anchor] % cols, Math.floor(cells[anchor] / cols), cells[j] % cols, Math.floor(cells[j] / cols))) {
                    next = j;
                    break;
                }
            }
            pts.push({ x: cx(cells[next] % cols), z: cz(Math.floor(cells[next] / cols)) });
            anchor = next;
        }
        pts.push({ x: x1, z: z1 });
        return pts;
    }

    return { blockRect, blockCircle, findPath };
}
