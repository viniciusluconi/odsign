/**
 * Detector de rosto de frente (pico, Markuš et al. 2013, licença MIT; https://github.com/nenadmarkus/picojs): uma
 * cascata de árvores de decisão que só compara a intensidade de pares de pixels. Roda em JavaScript puro, em qualquer
 * navegador (inclusive o Safari do iPhone), sem WebAssembly nem modelos grandes: a cascata tem 240 KB e é a mesma que o
 * servidor usa para conferir a selfie (resources/identity/facefinder.bin, app/Services/Identity/FaceDetector.php).
 *
 * Só diz onde há um rosto de frente na imagem: não reconhece nem compara pessoas.
 */
import cascadeUrl from '../../identity/facefinder.bin?url';

export interface Face {
    /** Centro (em pixels da imagem analisada). */
    x: number;
    y: number;
    /** Lado do quadrado do rosto. */
    size: number;
    /** Pontuação do agrupamento (soma das detecções; com a memória, de vários quadros). */
    score: number;
}

type Classifier = (r: number, c: number, s: number, pixels: Uint8Array, ldim: number) => number;

let loading: Promise<Classifier> | null = null;

/** Carrega a cascata uma vez (o arquivo vem do build, com cache). */
export function loadFaceDetector(): Promise<Classifier> {
    loading ??= fetch(cascadeUrl)
        .then((res) => {
            if (!res.ok) throw new Error('Não foi possível carregar o detector de rosto.');
            return res.arrayBuffer();
        })
        .then((buffer) => unpack(new Int8Array(buffer)))
        .catch((e) => {
            loading = null;
            throw e;
        });
    return loading;
}

function unpack(bytes: Int8Array): Classifier {
    const view = new DataView(bytes.buffer, bytes.byteOffset, bytes.byteLength);
    const depth = view.getInt32(8, true);
    const trees = view.getInt32(12, true);
    const pow = 1 << depth;
    const codes = new Int8Array(trees * 4 * pow);
    const preds = new Float32Array(trees * pow);
    const thresh = new Float32Array(trees);
    let p = 16;
    for (let t = 0; t < trees; t++) {
        codes.set(bytes.subarray(p, p + 4 * pow - 4), t * 4 * pow + 4);
        p += 4 * pow - 4;
        for (let i = 0; i < pow; i++, p += 4) preds[t * pow + i] = view.getFloat32(p, true);
        thresh[t] = view.getFloat32(p, true);
        p += 4;
    }
    return (r, c, s, pixels, ldim) => {
        r *= 256;
        c *= 256;
        let root = 0;
        let o = 0;
        for (let i = 0; i < trees; i++) {
            let idx = 1;
            for (let j = 0; j < depth; j++) {
                const k = root + 4 * idx;
                idx = 2 * idx + (pixels[((r + codes[k] * s) >> 8) * ldim + ((c + codes[k + 1] * s) >> 8)] <= pixels[((r + codes[k + 2] * s) >> 8) * ldim + ((c + codes[k + 3] * s) >> 8)] ? 1 : 0);
            }
            o += preds[pow * i + idx - pow];
            if (o <= thresh[i]) return -1;
            root += 4 * pow;
        }
        return o - thresh[trees - 1];
    };
}

/** Cinza no peso do pico (0,2 R + 0,7 G + 0,1 B). */
export function toGray(rgba: Uint8ClampedArray, width: number, height: number): Uint8Array {
    const out = new Uint8Array(width * height);
    for (let i = 0, p = 0; i < out.length; i++, p += 4) out[i] = (2 * rgba[p] + 7 * rgba[p + 1] + rgba[p + 2]) / 10;
    return out;
}

/** Varre a imagem em várias escalas (janela crescendo 10% e andando 10% do tamanho a cada passo). */
export function scan(classify: Classifier, pixels: Uint8Array, rows: number, cols: number, minSize: number, maxSize: number): [number, number, number, number][] {
    const dets: [number, number, number, number][] = [];
    for (let s = minSize; s <= maxSize; s *= 1.1) {
        const step = Math.max(1, (0.1 * s) | 0);
        const offset = (s / 2 + 1) | 0;
        for (let r = offset; r <= rows - offset; r += step) {
            for (let c = offset; c <= cols - offset; c += step) {
                const q = classify(r, c, s, pixels, cols);
                if (q > 0) dets.push([r, c, s, q]);
            }
        }
    }
    return dets;
}

/** Junta detecções sobrepostas: média da posição e do tamanho, soma das pontuações. */
export function cluster(dets: [number, number, number, number][], iou = 0.2): Face[] {
    const sorted = [...dets].sort((a, b) => b[3] - a[3]);
    const used = new Array<boolean>(sorted.length).fill(false);
    const overlap = (a: number[], b: number[]) => {
        const or = Math.max(0, Math.min(a[0] + a[2] / 2, b[0] + b[2] / 2) - Math.max(a[0] - a[2] / 2, b[0] - b[2] / 2));
        const oc = Math.max(0, Math.min(a[1] + a[2] / 2, b[1] + b[2] / 2) - Math.max(a[1] - a[2] / 2, b[1] - b[2] / 2));
        return (or * oc) / (a[2] * a[2] + b[2] * b[2] - or * oc);
    };
    const faces: Face[] = [];
    for (let i = 0; i < sorted.length; i++) {
        if (used[i]) continue;
        let r = 0;
        let c = 0;
        let s = 0;
        let q = 0;
        let n = 0;
        for (let j = i; j < sorted.length; j++) {
            if (overlap(sorted[i], sorted[j]) > iou) {
                used[j] = true;
                r += sorted[j][0];
                c += sorted[j][1];
                s += sorted[j][2];
                q += sorted[j][3];
                n++;
            }
        }
        faces.push({ x: c / n, y: r / n, size: s / n, score: q });
    }
    return faces;
}

/**
 * Detecções dos últimos quadros somadas (memória circular): no vídeo, um rosto de verdade aparece quadro a quadro e
 * soma pontos; um falso positivo isolado não passa do limite.
 */
export class FaceTracker {
    private memory: [number, number, number, number][][] = [];
    private next = 0;

    constructor(
        private classify: Classifier,
        private frames = 5,
    ) {}

    reset(): void {
        this.memory = [];
        this.next = 0;
    }

    /** Rostos com pontuação acima de `minScore`, do maior para o menor. */
    detect(pixels: Uint8Array, rows: number, cols: number, minSize: number, maxSize: number, minScore = 40): Face[] {
        this.memory[this.next] = scan(this.classify, pixels, rows, cols, minSize, maxSize);
        this.next = (this.next + 1) % this.frames;
        return cluster(this.memory.flat())
            .filter((f) => f.score >= minScore)
            .sort((a, b) => b.size - a.size);
    }
}
