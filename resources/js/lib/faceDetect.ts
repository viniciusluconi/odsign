/**
 * Detector de rosto YuNet (Wu, Peng e Yu, 2023; OpenCV Zoo, licença MIT): uma rede convolucional pequena, de 53 mil pesos
 * (204 KB), em JavaScript puro, em qualquer navegador (inclusive o Safari do iPhone), sem WebAssembly nem biblioteca. É
 * a mesma rede, com os mesmos pesos, que o servidor usa para conferir a selfie (resources/identity/facenet.bin,
 * app/Services/Identity/FaceDetector.php): mudou a conta aqui, mude lá.
 *
 * Só diz onde há um rosto na imagem: não reconhece nem compara pessoas.
 */
import weightsUrl from '../../identity/facenet.bin?url';

export interface Face {
    /** Centro (em pixels da imagem analisada). */
    x: number;
    y: number;
    /** Lado do quadrado do rosto. */
    size: number;
    /** Pontuação, de 0 a 1. */
    score: number;
}

/** Maior lado da imagem na rede (FaceDetector::WIDTH), pontuação mínima (MIN_SCORE) e lado do rosto sobre a caixa (SIZE_RATIO). */
export const FACE_INPUT = 128;
const MIN_SCORE = 0.7;
const SIZE_RATIO = 1.05;

interface Layer {
    inputs: number;
    outputs: number;
    weights: Float32Array;
    bias: Float32Array;
}

/** Canais de uma etapa, um depois do outro, cada um com h × w valores. */
type Planes = Float32Array;

export type FaceDetector = (rgba: Uint8ClampedArray, width: number, height: number) => Face[];

let loading: Promise<FaceDetector> | null = null;

/** Carrega a rede uma vez (o arquivo vem do build, com cache). */
export function loadFaceDetector(): Promise<FaceDetector> {
    loading ??= fetch(weightsUrl)
        .then((res) => {
            if (!res.ok) throw new Error('Não foi possível carregar o detector de rosto.');
            return res.arrayBuffer();
        })
        .then(createFaceDetector)
        .catch((e) => {
            loading = null;
            throw e;
        });
    return loading;
}

/** Monta o detector com os pesos: em cada camada, 3 inteiros (canais e lado do filtro), os pesos e os termos constantes. */
export function createFaceDetector(buffer: ArrayBuffer): FaceDetector {
    const head = new DataView(buffer);
    const layers: Layer[] = [];
    for (let p = 0; p < buffer.byteLength; ) {
        const inputs = head.getUint32(p, true);
        const outputs = head.getUint32(p + 4, true);
        const n = inputs * outputs * head.getUint32(p + 8, true) ** 2;
        layers.push({ inputs, outputs, weights: new Float32Array(buffer, p + 12, n), bias: new Float32Array(buffer, p + 12 + 4 * n, outputs) });
        p += 12 + 4 * (n + outputs);
    }
    return (rgba, width, height) => detect(layers, rgba, width, height);
}

function detect(layers: Layer[], rgba: Uint8ClampedArray, width: number, height: number): Face[] {
    const cols = 32 * Math.ceil(width / 32);
    const rows = 32 * Math.ceil(height / 32);
    // Azul, verde e vermelho, com uma moldura de zeros; a sobra até o múltiplo de 32 fica preta.
    const pw = cols + 2;
    const plane = pw * (rows + 2);
    const input = new Float32Array(3 * plane);
    for (let y = 0, p = 0; y < height; y++) {
        for (let x = 0, q = (y + 1) * pw + 1; x < width; x++, p += 4, q++) {
            input[q] = rgba[p + 2];
            input[q + plane] = rgba[p + 1];
            input[q + 2 * plane] = rgba[p];
        }
    }
    let n = 0;
    const block = (x: Planes, h: number, w: number, relu = true) => depthwise(pointwise(x, h * w, layers[n++]), h, w, layers[n++], relu);
    let h = rows / 2;
    let w = cols / 2;
    let x = first(input, plane, pw, rows, cols, layers[n++]);
    x = pool(block(x, h, w), h, w);
    h /= 2;
    w /= 2;
    for (let i = 0; i < 4; i++) x = block(x, h, w);
    x = pool(x, h, w);
    h /= 2;
    w /= 2;
    let f8 = block(block(x, h, w), h, w);
    let f16 = block(block(pool(f8, h, w), h / 2, w / 2), h / 2, w / 2);
    let f32 = block(block(pool(f16, h / 2, w / 2), h / 4, w / 4), h / 4, w / 4);
    f32 = block(f32, h / 4, w / 4);
    f16 = block(addUpsampled(f16, f32, h / 2, w / 2), h / 2, w / 2);
    f8 = block(addUpsampled(f8, f16, h, w), h, w);
    const levels = [
        { f: f8, h, w, stride: 8 },
        { f: f16, h: h / 2, w: w / 2, stride: 16 },
        { f: f32, h: h / 4, w: w / 4, stride: 32 },
    ];
    // Em cada escala: a classe, a caixa e a chance de haver algo ali.
    const heads = [0, 1, 2].map(() => levels.map((l) => block(l.f, l.h, l.w, false)));

    const sigmoid = (v: number) => 1 / (1 + Math.exp(-v));
    const found: { x: number; y: number; w: number; h: number; score: number }[] = [];
    levels.forEach((l, i) => {
        const size = l.h * l.w;
        const box = heads[1][i];
        for (let p = 0; p < size; p++) {
            const score = Math.sqrt(sigmoid(heads[0][i][p]) * sigmoid(heads[2][i][p]));
            if (score < MIN_SCORE) continue;
            found.push({
                x: ((p % l.w) + box[p]) * l.stride,
                y: (Math.floor(p / l.w) + box[size + p]) * l.stride,
                w: Math.exp(box[2 * size + p]) * l.stride,
                h: Math.exp(box[3 * size + p]) * l.stride,
                score,
            });
        }
    });
    // Caixas sobrepostas: fica a de maior pontuação.
    const keep: typeof found = [];
    for (const f of found.sort((a, b) => b.score - a.score)) {
        const covered = keep.some((k) => {
            const ow = Math.max(0, Math.min(f.x + f.w / 2, k.x + k.w / 2) - Math.max(f.x - f.w / 2, k.x - k.w / 2));
            const oh = Math.max(0, Math.min(f.y + f.h / 2, k.y + k.h / 2) - Math.max(f.y - f.h / 2, k.y - k.h / 2));
            return ow * oh > 0.3 * (f.w * f.h + k.w * k.h - ow * oh);
        });
        if (!covered) keep.push(f);
    }
    return keep.map((f) => ({ x: f.x, y: f.y, size: f.w * SIZE_RATIO, score: f.score })).sort((a, b) => b.size - a.size);
}

/** Primeira camada: 3 × 3 sobre as três cores, de 2 em 2 pixels. */
function first(x: Planes, plane: number, pw: number, rows: number, cols: number, layer: Layer): Planes {
    const size = (rows / 2) * (cols / 2);
    const out = new Float32Array(layer.outputs * size);
    for (let o = 0; o < layer.outputs; o++) {
        const k = layer.weights.subarray(o * 27, o * 27 + 27);
        for (let y = 0, q = o * size; y < rows; y += 2) {
            for (let i = 0; i < cols; i += 2, q++) {
                let v = layer.bias[o];
                for (let c = 0; c < 3; c++) {
                    const p = c * plane + y * pw + i;
                    const j = c * 9;
                    v +=
                        k[j] * x[p] + k[j + 1] * x[p + 1] + k[j + 2] * x[p + 2] +
                        k[j + 3] * x[p + pw] + k[j + 4] * x[p + pw + 1] + k[j + 5] * x[p + pw + 2] +
                        k[j + 6] * x[p + 2 * pw] + k[j + 7] * x[p + 2 * pw + 1] + k[j + 8] * x[p + 2 * pw + 2];
                }
                out[q] = v > 0 ? v : 0;
            }
        }
    }
    return out;
}

/** Convolução 1 × 1: cada canal de saída é uma soma dos de entrada, de 4 em 4. */
function pointwise(x: Planes, size: number, layer: Layer): Planes {
    const out = new Float32Array(layer.outputs * size);
    for (let o = 0; o < layer.outputs; o++) {
        const sum = out.subarray(o * size, (o + 1) * size).fill(layer.bias[o]);
        for (let c = 0; c < layer.inputs; c += 4) {
            const i = o * layer.inputs + c;
            const k0 = layer.weights[i];
            const k1 = layer.weights[i + 1];
            const k2 = layer.weights[i + 2];
            const k3 = layer.weights[i + 3];
            for (let p = 0, a = c * size; p < size; p++, a++) sum[p] += k0 * x[a] + k1 * x[a + size] + k2 * x[a + 2 * size] + k3 * x[a + 3 * size];
        }
    }
    return out;
}

/** Convolução 3 × 3 em cada canal, com a borda zerada e, com `relu`, só os valores positivos. */
function depthwise(x: Planes, h: number, w: number, layer: Layer, relu: boolean): Planes {
    const size = h * w;
    const out = new Float32Array(x.length);
    for (let c = 0; c < layer.outputs; c++) {
        const k = layer.weights.subarray(c * 9, c * 9 + 9);
        for (let y = 0, p = c * size; y < h; y++) {
            const up = y > 0;
            const down = y < h - 1;
            for (let i = 0; i < w; i++, p++) {
                const left = i > 0;
                const right = i < w - 1;
                let v = layer.bias[c] + k[4] * x[p];
                if (left) v += k[3] * x[p - 1];
                if (right) v += k[5] * x[p + 1];
                if (up) v += k[1] * x[p - w] + (left ? k[0] * x[p - w - 1] : 0) + (right ? k[2] * x[p - w + 1] : 0);
                if (down) v += k[7] * x[p + w] + (left ? k[6] * x[p + w - 1] : 0) + (right ? k[8] * x[p + w + 1] : 0);
                out[p] = relu && v < 0 ? 0 : v;
            }
        }
    }
    return out;
}

/** Metade do tamanho: o maior de cada quadrado de 2 × 2. */
function pool(x: Planes, h: number, w: number): Planes {
    const out = new Float32Array(x.length / 4);
    const channels = x.length / (h * w);
    for (let c = 0, q = 0; c < channels; c++) {
        for (let y = 0; y < h; y += 2) {
            for (let i = 0, p = (c * h + y) * w; i < w; i += 2, p += 2) out[q++] = Math.max(x[p], x[p + 1], x[p + w], x[p + w + 1]);
        }
    }
    return out;
}

/** Soma à escala fina (h × w) a grossa, ampliada ao dobro. */
function addUpsampled(fine: Planes, coarse: Planes, h: number, w: number): Planes {
    const out = new Float32Array(fine.length);
    const channels = fine.length / (h * w);
    for (let c = 0, p = 0; c < channels; c++) {
        for (let y = 0; y < h; y++) {
            const row = ((c * h) / 2 + (y >> 1)) * (w / 2);
            for (let i = 0; i < w; i++, p++) out[p] = fine[p] + coarse[row + (i >> 1)];
        }
    }
    return out;
}
