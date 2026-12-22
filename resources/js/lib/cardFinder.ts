/**
 * Acha um documento seguro na mão perto da moldura da selfie: o retângulo inteiro do cartão, em pé ou deitado e
 * inclinado até 24°. Porte de app/Services/Identity/CardFinder.php, com a mesma conta e o mesmo modelo
 * (resources/identity/card-model.json), para a moldura só ficar verde com o que o servidor aceita: mudou a conta aqui,
 * mude lá. A explicação de cada passo está no PHP.
 */
import model from '../../identity/card-model.json';

const ANGLES = [0, -4, 4, -8, 8, -12, 12, -16, 16, -20, 20, -24, 24];
const SCALES = [0.6, 0.68, 0.77, 0.87, 0.98, 1.1, 1.24];
const RATIOS = [1.36, 1.5, 1.62, 0.7];
const EDGE = 6;
const DETAIL = 10;

/** Largura da versão reduzida da área de busca e folga em volta da moldura (frações da largura e da altura dela). */
export const CARD_WIDTH = 160;
export const CARD_MARGIN_X = 0.3;
export const CARD_MARGIN_Y = 0.4;

interface Placed {
    x: number;
    y: number;
    w: number;
    h: number;
    edges: number;
    sides: number[];
}

interface Sums {
    rows: Int32Array;
    columns: Int32Array;
    detail: Int32Array;
}

/**
 * Pontuação do retângulo mais parecido com um documento (negativa: não parece; positiva: parece), ou null sem nenhum
 * retângulo. `gray` é a luminosidade (0 a 255, inteira) da área reduzida e `frame` a largura da moldura nessa escala.
 */
export function findCard(gray: ArrayLike<number>, w: number, h: number, frame: number): number | null {
    const soft = soften(gray, w, h);
    const all: { edges: number; features: number[] }[] = [];
    for (const angle of ANGLES) {
        const sums = edges(rotate(soft, w, h, angle), w, h);
        const found: Placed[] = [];
        for (const scale of SCALES) {
            for (const ratio of RATIOS) {
                const cw = Math.trunc(frame * scale * (ratio > 1 ? 1 : 0.7));
                const ch = Math.trunc(cw / ratio);
                const c = ch >= 20 ? place(sums, w, h, cw, ch) : null;
                if (c) found.push(c);
            }
        }
        const keep: Placed[] = [];
        for (const c of found.sort((a, b) => b.edges - a.edges)) {
            const same = keep.some((k) => Math.abs(c.x + c.w / 2 - k.x - k.w / 2) + Math.abs(c.y + c.h / 2 - k.y - k.h / 2) <= 0.15 * frame && Math.abs(c.w - k.w) <= 0.2 * frame);
            if (!same) keep.push(c);
            if (keep.length === 3) break;
        }
        for (const c of keep) all.push({ edges: c.edges, features: features(c, angle, sums, w, h, frame) });
    }
    const best = all.sort((a, b) => b.edges - a.edges).slice(0, 10);
    return best.length ? Math.max(...best.map((c) => score(c.features))) : null;
}

/** Melhor posição de um retângulo cw × ch: a que tem mais borda nos lados. */
function place({ rows, columns }: Sums, w: number, h: number, cw: number, ch: number): Placed | null {
    const mx = Math.trunc(cw * 0.06);
    const my = Math.trunc(ch * 0.06);
    const lx = cw - 2 * mx;
    const ly = ch - 2 * my;
    const stride = w + 1;
    let best: Placed | null = null;
    let max = 0.5;
    for (let y = 1; y < h - ch - 1; y += 2) {
        const top = y * stride + mx;
        const bottom = top + ch * stride;
        const a = (y + my) * w;
        const b = a + ly * w;
        for (let x = 1; x < w - cw - 1; x += 2) {
            const t = (rows[top + x + lx] - rows[top + x]) / lx;
            const u = (rows[bottom + x + lx] - rows[bottom + x]) / lx;
            if (t < 0.35 && u < 0.35) continue;
            const l = (columns[b + x] - columns[a + x]) / ly;
            const r = (columns[b + x + cw] - columns[a + x + cw]) / ly;
            // Os quatro em ordem crescente, sem criar uma lista a cada posição.
            const p = Math.min(t, u);
            const q = Math.max(t, u);
            const i = Math.min(l, r);
            const j = Math.max(l, r);
            const m0 = Math.max(p, i);
            const m1 = Math.min(q, j);
            const s0 = Math.min(p, i);
            const s1 = Math.min(m0, m1);
            const s2 = Math.max(m0, m1);
            const s3 = Math.max(q, j);
            const total = 0.2 * s0 + 0.5 * s1 + 0.2 * s2 + 0.1 * s3;
            if (total > max) {
                max = total;
                best = { x, y, w: cw, h: ch, edges: total, sides: [s0, s1, s2, s3] };
            }
        }
    }
    return best;
}

/** Medidas da votação, na ordem do PHP. */
function features(c: Placed, angle: number, { rows, columns, detail }: Sums, w: number, h: number, frame: number): number[] {
    const { x, y, w: cw, h: ch } = c;
    const mx = Math.max(1, Math.trunc(cw * 0.06));
    const my = Math.max(1, Math.trunc(ch * 0.06));
    const stride = w + 1;
    const sum = (xa: number, ya: number, xb: number, yb: number) => detail[yb * stride + xb] - detail[ya * stride + xb] - detail[yb * stride + xa] + detail[ya * stride + xa];
    const inside = sum(x + 2 * mx, y + 2 * my, x + cw - 2 * mx, y + ch - 2 * my) / Math.max(1, (cw - 4 * mx) * (ch - 4 * my));
    const m = Math.max(4, Math.trunc(0.12 * cw));
    const [ra, rb, rc, rd] = [Math.max(0, x - m), Math.max(0, y - m), Math.min(w, x + cw + m), Math.min(h, y + ch + m)];
    const around = (sum(ra, rb, rc, rd) - sum(x - 1, y - 1, x + cw + 1, y + ch + 1)) / Math.max(1, (rc - ra) * (rd - rb) - (cw + 2) * (ch + 2));
    let across = 0;
    for (let q = y + Math.trunc(ch * 0.15); q < y + Math.trunc(ch * 0.85); q++) across = Math.max(across, rows[q * stride + x + cw - mx] - rows[q * stride + x + mx]);
    let down = 0;
    for (let q = x + Math.trunc(cw * 0.15); q < x + Math.trunc(cw * 0.85); q++) down = Math.max(down, columns[(y + ch - my) * w + q] - columns[(y + my) * w + q]);
    // Cada lado prolongado para além dos dois cantos: a borda do cartão acaba ali; a de muro, porta ou grade continua.
    const beyond: number[] = [];
    const ex = Math.max(6, Math.trunc(cw * 0.25));
    const ey = Math.max(6, Math.trunc(ch * 0.25));
    const [xa, xb, xc, xd] = [Math.max(0, x - ex), Math.max(0, x - 2), Math.min(w, x + cw + 3), Math.min(w, x + cw + ex)];
    for (const q of [y, y + ch]) {
        const row = q * stride;
        beyond.push((rows[row + xb] - rows[row + xa] + Math.max(0, rows[row + Math.max(xc, xd)] - rows[row + xc])) / Math.max(1, xb - xa + Math.max(0, xd - xc)));
    }
    const [ya, yb, yc, yd] = [Math.max(0, y - ey), Math.max(0, y - 2), Math.min(h, y + ch + 3), Math.min(h, y + ch + ey)];
    for (const q of [x, x + cw]) {
        beyond.push((columns[yb * w + q] - columns[ya * w + q] + Math.max(0, columns[Math.max(yc, yd) * w + q] - columns[yc * w + q])) / Math.max(1, yb - ya + Math.max(0, yd - yc)));
    }
    beyond.sort((a, b) => a - b);
    return [
        ...c.sides, c.edges, (beyond[0] + beyond[1] + beyond[2] + beyond[3]) / 4, beyond[2], beyond[3], inside, around,
        across / (cw - 2 * mx), down / (ch - 2 * my), cw / frame, Math.abs(angle) / 24, ch > cw ? 1 : 0,
    ];
}

/** Somas acumuladas das bordas deitadas (por linha), das em pé (por coluna) e dos pixels com detalhe (por área). */
function edges(l: Float64Array, w: number, h: number): Sums {
    const flat = new Uint8Array(w * h);
    const steep = new Uint8Array(w * h);
    const fine = new Uint8Array(w * h);
    for (let y = 1; y < h - 1; y++) {
        for (let x = 1, p = y * w + 1; x < w - 1; x++, p++) {
            const gx = Math.abs(l[p + 1] - l[p - 1]);
            const gy = Math.abs(l[p + w] - l[p - w]);
            if (gx + gy < EDGE) continue;
            if (gx + gy >= DETAIL) fine[p] = 1;
            if (gy >= EDGE && gy >= 2 * gx) flat[p] = flat[p - w] = flat[p + w] = 1;
            else if (gx >= EDGE && gx >= 2 * gy) steep[p] = steep[p - 1] = steep[p + 1] = 1;
        }
    }
    const stride = w + 1;
    const rows = new Int32Array(stride * h);
    const columns = new Int32Array(w * (h + 1));
    const detail = new Int32Array(stride * (h + 1));
    for (let y = 0, p = 0; y < h; y++) {
        for (let x = 0, n = 0, d = 0; x < w; x++, p++) {
            rows[y * stride + x + 1] = n += flat[p];
            columns[p + w] = columns[p] + steep[p];
            detail[(y + 1) * stride + x + 1] = (d += fine[p]) + detail[y * stride + x + 1];
        }
    }
    return { rows, columns, detail };
}

/** Média de 3 × 3, com a borda repetida. */
function soften(l: ArrayLike<number>, w: number, h: number): Float64Array {
    const out = new Float64Array(w * h);
    for (let y = 0, p = 0; y < h; y++) {
        const a = Math.max(0, y - 1) * w;
        const b = y * w;
        const c = Math.min(h - 1, y + 1) * w;
        for (let x = 0; x < w; x++) {
            const i = x > 0 ? x - 1 : 0;
            const j = x < w - 1 ? x + 1 : x;
            out[p++] = (l[a + i] + l[a + x] + l[a + j] + l[b + i] + l[b + x] + l[b + j] + l[c + i] + l[c + x] + l[c + j]) / 9;
        }
    }
    return out;
}

/** Gira em torno do centro, com interpolação e a borda repetida. */
function rotate(l: Float64Array, w: number, h: number, angle: number): Float64Array {
    if (!angle) return l;
    const cos = Math.cos((angle * Math.PI) / 180);
    const sin = Math.sin((angle * Math.PI) / 180);
    const cx = w / 2;
    const cy = h / 2;
    const maxX = w - 1.001;
    const maxY = h - 1.001;
    const out = new Float64Array(w * h);
    for (let y = 0, o = 0; y < h; y++) {
        let sx = cx - cx * cos - (y - cy) * sin;
        let sy = cy - cx * sin + (y - cy) * cos;
        for (let x = 0; x < w; x++, sx += cos, sy += sin) {
            let fx = sx < 0 ? 0 : sx > maxX ? maxX : sx;
            let fy = sy < 0 ? 0 : sy > maxY ? maxY : sy;
            const ix = Math.trunc(fx);
            const iy = Math.trunc(fy);
            const p = iy * w + ix;
            fx -= ix;
            fy -= iy;
            out[o++] = (l[p] * (1 - fx) + l[p + 1] * fx) * (1 - fy) + (l[p + w] * (1 - fx) + l[p + w + 1] * fx) * fy;
        }
    }
    return out;
}

/** Votação das árvores: nó [medida, corte, nó se menor ou igual, nó se maior]; medida -1 é uma folha, com o voto no corte. */
function score(f: number[]): number {
    let total = model.base;
    for (const tree of model.trees) {
        let n = tree[0];
        while (n[0] >= 0) n = tree[f[n[0]] <= n[1] ? n[2] : n[3]];
        total += model.rate * n[1];
    }
    return total;
}
