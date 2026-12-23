/**
 * Captura do documento pessoal pela câmera do navegador (a selfie com documento reaproveita a câmera, a geometria e a
 * análise do cartão: resources/js/lib/selfieCapture.ts), no padrão do DocuSign ID Verification: a câmera abre na
 * própria página (getUserMedia), nunca por <input type="file"> nem pelo aplicativo de câmera do celular, então não há
 * como escolher uma foto da galeria. Uma moldura no formato do cartão guia o enquadramento e cada quadro do vídeo é
 * analisado (bordas do documento na moldura, foco, luz e reflexo) só para orientar: com o documento bem enquadrado a
 * moldura fica verde, mas a foto só sai quando a pessoa toca em "Tirar a foto" (nunca automaticamente). Ao toque, a
 * página tira uma rajada curta e envia o quadro mais nítido (o próprio toque costuma tremer o celular). O servidor refaz
 * a análise com os mesmos critérios e recusa a foto escura, sem a forma de um documento ou borrada
 * (app/Services/Identity/IdDocumentService.php), sem confiar nestas medidas. A página mede também o próprio recorte que
 * enviaria, com a conta do servidor (`FrameAnalyzer.shot`): moldura verde é foto aceita.
 */
import { HttpError } from '@/lib/http';

/** Proporção do cartão ID-1 (RG novo/CIN, CNH em cartão): 85,60 × 53,98 mm. */
export const CARD_RATIO = 85.6 / 53.98;

export interface Rect {
    x: number;
    y: number;
    w: number;
    h: number;
}

export type CameraErrorKind = 'insecure' | 'unsupported' | 'denied' | 'notfound' | 'busy' | 'failed';

export class CameraError extends Error {
    constructor(
        public kind: CameraErrorKind,
        message: string,
    ) {
        super(message);
    }
}

export interface CameraHandle {
    stream: MediaStream;
    track: MediaStreamTrack;
    deviceId: string | null;
    label: string;
    /** 'environment' (traseira), 'user' (frontal/webcam) ou null quando o navegador não informa. */
    facing: string | null;
    torch: boolean;
}

const REAR = /back|rear|traseira|environment|trás|tras\b|posterior|world/i;
const FRONT = /front|frontal|user|facetime|selfie/i;
/** Lentes secundárias: ultra-angular, teleobjetiva, macro, profundidade, infravermelho (pior foco para documento). */
const SECONDARY = /ultra|grande.?angular|wide.?angle|tele|zoom|macro|depth|profundidade|infra|\bir\b|mono/i;

/** Câmera pedida: traseira (documento pessoal) ou frontal (selfie com documento). */
export type Facing = 'environment' | 'user';

function constraints(deviceId?: string | null, facing: Facing = 'environment'): MediaStreamConstraints {
    // Resolução alta (o texto pequeno do documento precisa de detalhe) e o formato nativo da câmera, sem o navegador
    // recortar ou redimensionar o quadro para caber na proporção pedida (resizeMode "none"). Na selfie, 4:3: é o sensor
    // inteiro, com o campo de visão mais largo que o 16:9 (que corta as laterais com o celular em pé), então rosto e
    // documento cabem com o celular mais perto, sem esticar o braço. Sem formato 4:3 de boa resolução, a câmera fica
    // no 16:9 Full HD (o mais próximo do pedido), nunca numa resolução baixa.
    const size: MediaTrackConstraints = facing === 'user' ? { width: { ideal: 1920 }, height: { ideal: 1440 }, aspectRatio: { ideal: 4 / 3 } } : { width: { ideal: 2560 }, height: { ideal: 1440 } };
    const video = { ...size, frameRate: { ideal: 30, max: 30 }, resizeMode: { ideal: 'none' } } as MediaTrackConstraints;
    if (deviceId) video.deviceId = { exact: deviceId };
    else video.facingMode = { ideal: facing };
    return { audio: false, video };
}

function cameraError(e: unknown): CameraError {
    switch ((e as DOMException | undefined)?.name) {
        case 'NotAllowedError':
        case 'SecurityError':
            return new CameraError('denied', 'O acesso à câmera foi negado.');
        case 'NotFoundError':
        case 'DevicesNotFoundError':
        case 'OverconstrainedError':
            return new CameraError('notfound', 'Nenhuma câmera foi encontrada neste aparelho.');
        case 'NotReadableError':
        case 'TrackStartError':
        case 'AbortError':
            return new CameraError('busy', 'A câmera está em uso por outro aplicativo.');
        default:
            return new CameraError('failed', 'Não foi possível abrir a câmera.');
    }
}

function describe(stream: MediaStream): CameraHandle {
    const track = stream.getVideoTracks()[0];
    const settings = track.getSettings?.() ?? {};
    const caps = (track.getCapabilities?.() ?? {}) as MediaTrackCapabilities & { torch?: boolean };
    const label = track.label ?? '';
    return {
        stream,
        track,
        deviceId: settings.deviceId ?? null,
        label,
        facing: (settings.facingMode as string | undefined) ?? (REAR.test(label) ? 'environment' : FRONT.test(label) ? 'user' : null),
        torch: !!caps.torch,
    };
}

export async function listCameras(): Promise<MediaDeviceInfo[]> {
    try {
        return (await navigator.mediaDevices.enumerateDevices()).filter((d) => d.kind === 'videoinput');
    } catch {
        return [];
    }
}

/**
 * Câmera principal traseira. `facingMode: environment` costuma abrir a principal, mas em aparelhos com várias lentes
 * o navegador pode escolher a ultra-angular ou a teleobjetiva (o facingMode não escolhe entre lentes traseiras); com a
 * permissão concedida os rótulos ficam disponíveis e a principal é escolhida pelo nome: traseira, sem lente
 * secundária e, no Android, a de menor índice ("camera2 0, facing back").
 */
async function bestRearCamera(current: CameraHandle): Promise<MediaDeviceInfo | null> {
    const cams = await listCameras();
    if (cams.length < 2) return null;
    const isRear = current.facing === 'environment' || REAR.test(current.label);
    if (isRear && !SECONDARY.test(current.label)) return null;
    const score = (d: MediaDeviceInfo) => {
        let s = 0;
        if (REAR.test(d.label)) s += 10;
        if (FRONT.test(d.label)) s -= 10;
        if (SECONDARY.test(d.label)) s -= 6;
        const index = /camera2? (\d+)/i.exec(d.label);
        if (index) s -= Number(index[1]) * 0.1;
        return s;
    };
    const best = [...cams].sort((a, b) => score(b) - score(a))[0];
    return best && score(best) > 0 && best.deviceId !== current.deviceId ? best : null;
}

/** Foco contínuo quando a câmera permite (documento a ~20 cm). */
async function tune(handle: CameraHandle): Promise<void> {
    const caps = (handle.track.getCapabilities?.() ?? {}) as { focusMode?: string[] };
    if (!caps.focusMode?.includes('continuous')) return;
    try {
        await handle.track.applyConstraints({ advanced: [{ focusMode: 'continuous' }] } as unknown as MediaTrackConstraints);
    } catch {
        // sem ajuste de foco: segue com o padrão da câmera
    }
}

/**
 * Abre a câmera (a escolhida, a principal traseira ou, na selfie, a frontal). Erros viram CameraError com o motivo para
 * a tela.
 */
export async function openCamera(deviceId?: string | null, facing: Facing = 'environment'): Promise<CameraHandle> {
    if (!window.isSecureContext) throw new CameraError('insecure', 'A câmera só funciona em uma conexão segura (https).');
    if (!navigator.mediaDevices?.getUserMedia) throw new CameraError('unsupported', 'Este navegador não permite usar a câmera.');
    let handle: CameraHandle;
    try {
        handle = describe(await navigator.mediaDevices.getUserMedia(constraints(deviceId, facing)));
    } catch (e) {
        if (deviceId && (e as DOMException)?.name === 'OverconstrainedError') return openCamera(null, facing);
        throw cameraError(e);
    }
    if (!deviceId && facing === 'environment') {
        const best = await bestRearCamera(handle);
        if (best) {
            stopCamera(handle);
            try {
                handle = describe(await navigator.mediaDevices.getUserMedia(constraints(best.deviceId)));
            } catch {
                handle = describe(await navigator.mediaDevices.getUserMedia(constraints(null)));
            }
        }
    }
    await tune(handle);
    return handle;
}

export function stopCamera(handle: CameraHandle | null | undefined): void {
    handle?.stream.getTracks().forEach((t) => t.stop());
}

export async function setTorch(handle: CameraHandle, on: boolean): Promise<boolean> {
    try {
        await handle.track.applyConstraints({ advanced: [{ torch: on }] } as unknown as MediaTrackConstraints);
        return true;
    } catch {
        return false;
    }
}

// ---------------------------------------------------------------- geometria

/**
 * Retângulo na tela (relativo ao elemento de vídeo com object-fit: cover, ou contain na selfie) em pixels do vídeo. Com
 * o vídeo espelhado na tela (selfie), o retângulo é desespelhado antes: o quadro do vídeo nunca é espelhado (o
 * object-position horizontal é sempre o centro, então o espelho não muda a posição do quadro).
 */
export function toVideoRect(video: HTMLVideoElement, r: Rect, mirrored = false, fit: 'cover' | 'contain' = 'cover', posY = 0.5): Rect {
    const vw = video.videoWidth;
    const vh = video.videoHeight;
    const s = (fit === 'cover' ? Math.max : Math.min)(video.clientWidth / vw, video.clientHeight / vh);
    // posY: o object-position vertical do vídeo (0,5 = centralizado).
    const ox = (video.clientWidth - vw * s) / 2;
    const oy = (video.clientHeight - vh * s) * posY;
    const x = mirrored ? video.clientWidth - r.x - r.w : r.x;
    return { x: (x - ox) / s, y: (r.y - oy) / s, w: r.w / s, h: r.h / s };
}

/** Amplia o retângulo por frações da largura e da altura, sem sair do quadro. */
export function expand(r: Rect, fx: number, fy: number, maxW: number, maxH: number): Rect {
    const x = Math.max(0, r.x - r.w * fx);
    const y = Math.max(0, r.y - r.h * fy);
    const x2 = Math.min(maxW, r.x + r.w * (1 + fx));
    const y2 = Math.min(maxH, r.y + r.h * (1 + fy));
    return { x, y, w: Math.max(1, x2 - x), h: Math.max(1, y2 - y) };
}

/** Recorte enviado ao servidor: a moldura (em pixels do vídeo) com 5% de folga. */
export function cropFor(video: HTMLVideoElement, guide: Rect): Rect {
    return expand(guide, 0.05, 0.05, video.videoWidth, video.videoHeight);
}

/** Moldura na tela: cartão deitado, o maior possível sem passar de 90% da largura nem de 42% da altura. */
export function frameFor(width: number, height: number): Rect {
    let w = Math.min(width * 0.9, 640);
    let h = w / CARD_RATIO;
    if (h > height * 0.42) {
        h = height * 0.42;
        w = h * CARD_RATIO;
    }
    return { x: (width - w) / 2, y: Math.max(64, (height - h) / 2 - height * 0.05), w, h };
}

// ---------------------------------------------------------------- análise ao vivo

export interface FrameReport {
    /** Luminosidade média da moldura (0–255). */
    brightness: number;
    /** Fração de pixels estourados (reflexo). */
    glare: number;
    /** Variância do laplaciano na área interna: foco. */
    sharpness: number;
    /** Fração de pixels com borda forte: há texto/foto (documento) na moldura. */
    density: number;
    /** Lados do documento alinhados às linhas da moldura (0–4). */
    sides: number;
    /** Margem da moldura vazia (fundo) em volta do conteúdo: documento pequeno, longe da câmera. */
    far: boolean;
    /** Conteúdo também por fora da moldura: documento grande demais, perto da câmera. */
    close: boolean;
    /** Diferença média para o quadro anterior: mão tremendo ou documento se mexendo. */
    motion: number;
    /** Partes da moldura (de 12, numa grade 4 × 3) com bordas fortes: documento maior que a moldura enche quase todas. */
    coverage: number;
    /** O recorte que seria enviado agora, medido como no servidor (FrameAnalyzer.shot); null quando não medido. */
    shot: ShotReport | null;
}

/** Medidas de uma foto com a conta do servidor (ImageAnalyzer::analyze e ::blur). */
export interface ShotReport {
    /** Ponto claro da foto (percentil 97 da luz, 0–255): documento preto com boa luz não é foto escura. */
    light: number;
    /** Nitidez (variância do laplaciano). */
    sharpness: number;
    density: number;
    /** Lados com uma borda reta junto à margem do recorte (0–4). */
    sides: number;
    coverage: number;
    /** Desfoque (0 nítida, 1 borrada). */
    blur: number;
}

/**
 * Limites da análise ao vivo. Tolerantes de propósito (quem assina pode ter pouca prática com a câmera): o verso claro
 * da CNH/CIN sobre mesa clara mostra poucas bordas, e mão tremendo um pouco é normal. A moldura verde é um pouco mais
 * exigente que o servidor (IdDocumentService: luz a partir de 48, desfoque até 0,48, conteúdo em 8 partes com 4% de
 * bordas), para o quadro verde não ser recusado depois.
 */
export const LIVE = { minSides: 2, minDensity: 0.01, minLight: 52, brightAbove: 250, maxGlare: 0.1, maxBlur: 0.45, fillCoverage: 9, fillDensity: 0.04, maxMotion: 18 };

/** Largura do recorte nas medidas do servidor (ImageAnalyzer::WIDTH) e as faixas em que ele procura as bordas (BANDS). */
const SHOT_WIDTH = 360;
const BANDS = [0.24, 0.155];

/** Pico mínimo da borda no recorte: 10 no servidor; um pouco mais aqui, porque o JPEG e a redução mudam a conta. */
const SHOT_PEAK = 12;

/** Largura do recorte na medida do desfoque: a mesma do servidor (ImageAnalyzer::BLUR_WIDTH). */
export const BLUR_WIDTH = 480;

/** Tamanho da média que borra a foto de novo na medida do desfoque (ImageAnalyzer::BLUR_FILTER). */
const BLUR_FILTER = 11;

const AW = 320;

/**
 * Desfoque (0 nítido, 1 todo borrado) da área [x0, x1) × [y0, y1) da luminância, pela métrica de Crété-Roffet et al.
 * ("The blur effect", SPIE 2007), a mesma do servidor (ImageAnalyzer::blur) e do skimage.measure.blur_effect: compara o
 * Sobel da foto com o da foto borrada de novo (média de 11 px) em cada direção. Na foto nítida, borrar de novo apaga boa
 * parte das variações; na já borrada, quase nada muda. É uma razão, então não depende de quanto texto o documento tem.
 * Vale a pior direção (foto tremida é borrada numa direção só). A área precisa de 7 px de folga para os filtros.
 */
export function blurEffect(l: Float32Array, w: number, h: number, x0: number, x1: number, y0: number, y1: number): number {
    const r = BLUR_FILTER >> 1;
    const n = 2 * r + 1;
    const b = new Float32Array(l.length);
    // Área lisa (sem nenhuma variação): nada a medir, conta como borrada.
    const ratio = (m1: number, m2: number) => (m1 > 0 ? (m1 - m2) / m1 : 1);

    // Na horizontal: média de 11 px em cada linha e Sobel horizontal.
    for (let y = y0 - 1; y <= y1; y++) {
        const row = y * w;
        let s = 0;
        for (let i = -r; i <= r; i++) s += l[row + Math.min(w - 1, Math.max(0, x0 - 1 + i))];
        for (let x = x0 - 1; x <= x1; x++) {
            b[row + x] = s / n;
            s += l[row + Math.min(w - 1, x + 1 + r)] - l[row + Math.max(0, x - r)];
        }
    }
    let m1 = 0;
    let m2 = 0;
    for (let y = y0; y < y1; y++) {
        for (let x = x0, i = y * w + x0; x < x1; x++, i++) {
            const s = Math.abs(l[i - w + 1] + 2 * l[i + 1] + l[i + w + 1] - l[i - w - 1] - 2 * l[i - 1] - l[i + w - 1]);
            const t = Math.abs(b[i - w + 1] + 2 * b[i + 1] + b[i + w + 1] - b[i - w - 1] - 2 * b[i - 1] - b[i + w - 1]);
            m1 += s;
            if (s > t) m2 += s - t;
        }
    }
    const horizontal = ratio(m1, m2);

    // Na vertical: média de 11 px em cada coluna e Sobel vertical.
    for (let x = x0 - 1; x <= x1; x++) {
        let s = 0;
        for (let i = -r; i <= r; i++) s += l[Math.min(h - 1, Math.max(0, y0 - 1 + i)) * w + x];
        for (let y = y0 - 1; y <= y1; y++) {
            b[y * w + x] = s / n;
            s += l[Math.min(h - 1, y + 1 + r) * w + x] - l[Math.max(0, y - r) * w + x];
        }
    }
    m1 = 0;
    m2 = 0;
    for (let y = y0; y < y1; y++) {
        for (let x = x0, i = y * w + x0; x < x1; x++, i++) {
            const s = Math.abs(l[i + w - 1] + 2 * l[i + w] + l[i + w + 1] - l[i - w - 1] - 2 * l[i - w] - l[i - w + 1]);
            const t = Math.abs(b[i + w - 1] + 2 * b[i + w] + b[i + w + 1] - b[i - w - 1] - 2 * b[i - w] - b[i - w + 1]);
            m1 += s;
            if (s > t) m2 += s - t;
        }
    }

    return Math.max(horizontal, ratio(m1, m2));
}

/** Luminância (0–255) dos pixels RGBA, como no servidor (inteira). */
function luminance(px: Uint8ClampedArray, n: number): Float32Array {
    const l = new Float32Array(n);
    for (let i = 0, p = 0; i < n; i++, p += 4) l[i] = Math.floor(px[p] * 0.299 + px[p + 1] * 0.587 + px[p + 2] * 0.114);
    return l;
}

/**
 * Há uma borda reta paralela ao lado? O trecho [a0, a1] do lado é dividido em 8 partes; em cada uma, a linha (ou
 * coluna) da faixa [from, to] com maior gradiente médio é o pico. É borda quando ao menos 4 partes têm pico nítido e os
 * picos estão alinhados, a até metade da faixa um do outro. Tolerante, para o verso claro achar a moldura: é o mesmo
 * critério do servidor no documento pessoal (ImageAnalyzer::edge com TOLERANT).
 */
function edge(l: Float32Array, w: number, h: number, horizontal: boolean, from: number, to: number, a0 = 0, a1 = horizontal ? w : h, minPeak = 10): boolean {
    const f = Math.max(1, Math.floor(from));
    const t = Math.min((horizontal ? h : w) - 2, Math.floor(to));
    if (t - f < 3) return false;
    const start = Math.floor(a0 + (a1 - a0) * 0.08);
    const seg = Math.max(4, Math.floor((Math.floor(a0 + (a1 - a0) * 0.92) - start) / 8));
    const maxQ = (horizontal ? w : h) - 1;
    const peaks: number[] = [];
    for (let s = 0; s < 8; s++) {
        const qa = Math.max(1, start + s * seg);
        const qb = Math.min(maxQ, qa + seg);
        const values: number[] = [];
        let best = -1;
        let at = f;
        for (let p = f; p <= t; p++) {
            let g = 0;
            for (let q = qa; q < qb; q++) {
                g += horizontal ? Math.abs(l[(p + 1) * w + q] - l[(p - 1) * w + q]) : Math.abs(l[q * w + p + 1] - l[q * w + p - 1]);
            }
            const v = g / Math.max(1, qb - qa);
            values.push(v);
            if (v > best) {
                best = v;
                at = p;
            }
        }
        values.sort((x, y) => x - y);
        const median = values[values.length >> 1];
        if (best >= minPeak && best >= 1.8 * Math.max(median, 2)) peaks.push(at);
    }
    return peaks.length >= 4 && Math.max(...peaks) - Math.min(...peaks) <= Math.max(3, (t - f) * 0.5);
}

/** As medidas do servidor na luminância `l` da foto reduzida a w × h: ImageAnalyzer::analyze, conta por conta. */
export function measureShot(l: Float32Array, w: number, h: number): Omit<ShotReport, 'blur'> {
    const strong = (i: number) => Math.abs(l[i + 1] - l[i - 1]) + Math.abs(l[i + w] - l[i - w]) > 48;
    // Área interna: sem as faixas das margens (fundo e bordas do cartão).
    const x0 = Math.max(1, Math.floor(w * 0.12));
    const x1 = Math.min(w - 2, Math.floor(w * 0.88));
    const y0 = Math.max(1, Math.floor(h * 0.15));
    const y1 = Math.min(h - 2, Math.floor(h * 0.85));
    const levels = new Uint32Array(256);
    let edges = 0;
    let lap = 0;
    let lapSq = 0;
    for (let y = y0; y < y1; y++) {
        for (let x = x0, i = y * w + x0; x < x1; x++, i++) {
            levels[l[i]]++;
            if (strong(i)) edges++;
            const v = 4 * l[i] - l[i - 1] - l[i + 1] - l[i - w] - l[i + w];
            lap += v;
            lapSq += v * v;
        }
    }
    const n = Math.max(1, (x1 - x0) * (y1 - y0));
    let light = 255;
    for (let above = levels[light]; light > 0 && above <= n * 0.03; ) above += levels[--light];
    let coverage = 0;
    for (let row = 0; row < 3; row++) {
        for (let col = 0; col < 4; col++) {
            const xa = Math.max(1, Math.floor(w * 0.08 + (w * 0.84 * col) / 4));
            const xb = Math.min(w - 1, Math.floor(w * 0.08 + (w * 0.84 * (col + 1)) / 4));
            const ya = Math.max(1, Math.floor(h * 0.1 + (h * 0.8 * row) / 3));
            const yb = Math.min(h - 1, Math.floor(h * 0.1 + (h * 0.8 * (row + 1)) / 3));
            let filled = 0;
            for (let y = ya; y < yb; y++) for (let x = xa; x < xb; x++) if (strong(y * w + x)) filled++;
            if (filled >= 0.01 * (xb - xa) * (yb - ya)) coverage++;
        }
    }
    const found = (horizontal: boolean, size: number, end: boolean) =>
        BANDS.some((b) => edge(l, w, h, horizontal, end ? size * (1 - b) : 0, end ? size : size * b, undefined, undefined, SHOT_PEAK));
    const sides = [found(true, h, false), found(true, h, true), found(false, w, false), found(false, w, true)].filter(Boolean).length;
    return { light, sharpness: Math.max(0, lapSq / n - (lap / n) ** 2), density: edges / n, sides, coverage };
}

export class FrameAnalyzer {
    private canvas = document.createElement('canvas');
    private ctx = this.canvas.getContext('2d', { willReadFrequently: true })!;
    private focusCanvas = document.createElement('canvas');
    private focusCtx = this.focusCanvas.getContext('2d', { willReadFrequently: true })!;
    private shotCanvas = document.createElement('canvas');
    private shotCtx = this.shotCanvas.getContext('2d', { willReadFrequently: true })!;
    private previous: Float32Array | null = null;

    reset(): void {
        this.previous = null;
    }

    /**
     * Desfoque do recorte `crop` de `source` (em pixels da fonte: o vídeo ao vivo ou a foto da rajada), medido como o
     * servidor mede a foto recebida (ImageAnalyzer::blur): a área interna (12–88% da largura, 15–85% da altura) do
     * recorte reduzido a BLUR_WIDTH de largura, sem ampliar.
     */
    blur(source: CanvasImageSource, crop: Rect): number {
        const w = Math.max(16, Math.min(BLUR_WIDTH, Math.round(crop.w)));
        const h = Math.max(8, Math.round((w * crop.h) / crop.w));
        const x0 = Math.max(1, Math.floor(w * 0.12));
        const x1 = Math.min(w - 2, Math.floor(w * 0.88));
        const y0 = Math.max(1, Math.floor(h * 0.15));
        const y1 = Math.min(h - 2, Math.floor(h * 0.85));
        // Só a área interna, com folga para a média e o Sobel.
        const m = (BLUR_FILTER >> 1) + 2;
        const ax = Math.max(0, x0 - m);
        const ay = Math.max(0, y0 - m);
        const aw = Math.min(w, x1 + m) - ax;
        const ah = Math.min(h, y1 + m) - ay;
        if (this.focusCanvas.width !== aw || this.focusCanvas.height !== ah) {
            this.focusCanvas.width = aw;
            this.focusCanvas.height = ah;
        }
        const k = crop.w / w;
        this.focusCtx.imageSmoothingQuality = 'high';
        this.focusCtx.drawImage(source, crop.x + ax * k, crop.y + ay * k, aw * k, ah * k, 0, 0, aw, ah);
        const l = luminance(this.focusCtx.getImageData(0, 0, aw, ah).data, aw * ah);
        return blurEffect(l, aw, ah, x0 - ax, x1 - ax, y0 - ay, y1 - ay);
    }

    /** O recorte `crop` de `source` medido como o servidor mede a foto recebida (ImageAnalyzer): luz, forma e nitidez. */
    shot(source: CanvasImageSource, crop: Rect): ShotReport {
        const w = SHOT_WIDTH;
        const h = Math.max(3, Math.round((w * crop.h) / crop.w));
        if (this.shotCanvas.width !== w || this.shotCanvas.height !== h) {
            this.shotCanvas.width = w;
            this.shotCanvas.height = h;
        }
        this.shotCtx.imageSmoothingQuality = 'high';
        this.shotCtx.drawImage(source, crop.x, crop.y, crop.w, crop.h, 0, 0, w, h);
        return { ...measureShot(luminance(this.shotCtx.getImageData(0, 0, w, h).data, w * h), w, h), blur: this.blur(source, crop) };
    }

    /**
     * Analisa o quadro atual dentro da moldura (`guide` em pixels do vídeo).
     */
    analyze(video: HTMLVideoElement, guide: Rect): FrameReport {
        // Região analisada: a moldura com 15% de folga, para achar as bordas do cartão em volta das linhas.
        const region = expand(guide, 0.15, 0.15, video.videoWidth, video.videoHeight);
        const w = AW;
        const h = Math.max(16, Math.round((AW * region.h) / region.w));
        if (this.canvas.width !== w || this.canvas.height !== h) {
            this.canvas.width = w;
            this.canvas.height = h;
            this.previous = null;
        }
        this.ctx.drawImage(video, region.x, region.y, region.w, region.h, 0, 0, w, h);
        const px = this.ctx.getImageData(0, 0, w, h).data;
        const l = new Float32Array(w * h);
        for (let i = 0, p = 0; i < l.length; i++, p += 4) l[i] = px[p] * 0.299 + px[p + 1] * 0.587 + px[p + 2] * 0.114;

        const gx0 = ((guide.x - region.x) / region.w) * w;
        const gx1 = ((guide.x + guide.w - region.x) / region.w) * w;
        const gy0 = ((guide.y - region.y) / region.h) * h;
        const gy1 = ((guide.y + guide.h - region.y) / region.h) * h;
        const gw = gx1 - gx0;
        const gh = gy1 - gy0;

        // Luz, reflexo, foco e conteúdo na área interna da moldura.
        const x0 = Math.max(1, Math.floor(gx0 + gw * 0.12));
        const x1 = Math.min(w - 2, Math.ceil(gx1 - gw * 0.12));
        const y0 = Math.max(1, Math.floor(gy0 + gh * 0.15));
        const y1 = Math.min(h - 2, Math.ceil(gy1 - gh * 0.15));
        let n = 0;
        let sum = 0;
        let glare = 0;
        let edges = 0;
        let lap = 0;
        let lapSq = 0;
        for (let y = y0; y < y1; y++) {
            for (let x = x0; x < x1; x++) {
                const i = y * w + x;
                const v = l[i];
                n++;
                sum += v;
                if (v >= 250) glare++;
                const left = l[i - 1];
                const right = l[i + 1];
                const up = l[i - w];
                const down = l[i + w];
                if (Math.abs(right - left) + Math.abs(down - up) > 48) edges++;
                const lv = 4 * v - left - right - up - down;
                lap += lv;
                lapSq += lv * lv;
            }
        }
        n = Math.max(1, n);
        const lapMean = lap / n;

        // Lados do documento junto às linhas da moldura e, se não estiverem, bem para dentro (documento longe).
        const bx = gw * 0.09;
        const by = gh * 0.12;
        const flags = [
            edge(l, w, h, true, gy0 - by, gy0 + by, gx0, gx1),
            edge(l, w, h, true, gy1 - by, gy1 + by, gx0, gx1),
            edge(l, w, h, false, gx0 - bx, gx0 + bx, gy0, gy1),
            edge(l, w, h, false, gx1 - bx, gx1 + bx, gy0, gy1),
        ];
        const sides = flags.filter(Boolean).length;
        // Fora do alinhamento: o documento está longe (faixa interna da moldura vazia, só fundo) ou perto demais
        // (texto e bordas também na faixa de fora da moldura).
        let far = false;
        let close = false;
        if (sides < LIVE.minSides) {
            const outer = [
                density(l, w, gx0, gy0 - gh * 0.14, gx1, gy0 - 3),
                density(l, w, gx0, gy1 + 3, gx1, gy1 + gh * 0.14),
                density(l, w, gx0 - gw * 0.12, gy0, gx0 - 3, gy1),
                density(l, w, gx1 + 3, gy0, gx1 + gw * 0.12, gy1),
            ];
            const inner = [
                density(l, w, gx0, gy0 + 3, gx1, gy0 + gh * 0.12),
                density(l, w, gx0, gy1 - gh * 0.12, gx1, gy1 - 3),
                density(l, w, gx0 + 3, gy0, gx0 + gw * 0.1, gy1),
                density(l, w, gx1 - gw * 0.1, gy0, gx1 - 3, gy1),
            ];
            close = outer.filter((d) => d > 0.05).length >= 3;
            far = !close && inner.filter((d) => d < 0.012).length >= 3;
        }

        // Conteúdo espalhado (como ImageAnalyzer::coverage): das 12 partes da área do recorte enviado (moldura + 5%,
        // sem 8% dos lados e 10% de cima e de baixo), quantas têm bordas fortes em ao menos 1% dos pixels.
        const cx = gx0 - gw * 0.05 + gw * 1.1 * 0.08;
        const cw = gw * 1.1 * 0.84;
        const cy = gy0 - gh * 0.05 + gh * 1.1 * 0.1;
        const ch = gh * 1.1 * 0.8;
        let coverage = 0;
        for (let row = 0; row < 3; row++) {
            for (let col = 0; col < 4; col++) {
                if (density(l, w, cx + (cw * col) / 4, cy + (ch * row) / 3, cx + (cw * (col + 1)) / 4, cy + (ch * (row + 1)) / 3) >= 0.01) coverage++;
            }
        }

        // Movimento: diferença média para o quadro anterior numa grade 32 × 20.
        const grid = new Float32Array(32 * 20);
        for (let gy = 0; gy < 20; gy++) {
            for (let gx = 0; gx < 32; gx++) grid[gy * 32 + gx] = l[Math.floor(((gy + 0.5) * h) / 20) * w + Math.floor(((gx + 0.5) * w) / 32)];
        }
        let motion = 0;
        if (this.previous) {
            for (let i = 0; i < grid.length; i++) motion += Math.abs(grid[i] - this.previous[i]);
            motion /= grid.length;
        }
        this.previous = grid;

        return {
            brightness: sum / n,
            glare: glare / n,
            sharpness: Math.max(0, lapSq / n - lapMean * lapMean),
            density: edges / n,
            sides,
            far,
            close,
            motion,
            coverage,
            shot: null,
        };
    }
}

/** Fração de pixels com borda forte no retângulo (limitado ao quadro analisado). */
function density(l: Float32Array, w: number, x0: number, y0: number, x1: number, y1: number): number {
    const h = l.length / w;
    const xa = Math.max(1, Math.floor(x0));
    const xb = Math.min(w - 2, Math.ceil(x1));
    const ya = Math.max(1, Math.floor(y0));
    const yb = Math.min(h - 2, Math.ceil(y1));
    let n = 0;
    let edges = 0;
    for (let y = ya; y < yb; y++) {
        for (let x = xa; x < xb; x++) {
            const i = y * w + x;
            n++;
            if (Math.abs(l[i + 1] - l[i - 1]) + Math.abs(l[i + w] - l[i - w]) > 48) edges++;
        }
    }
    return n ? edges / n : 0;
}

/**
 * A forma de um documento na moldura: 2 bordas retas do cartão junto às linhas ou, com o documento maior que a moldura,
 * conteúdo forte em quase toda ela. Vale para o que está em volta da moldura e para o próprio recorte que iria ao
 * servidor, que confere só ele (IdDocumentService::looksLikeDocument).
 */
function documentShape(r: FrameReport): boolean {
    return [r, r.shot].every((m) => !!m && (m.sides >= LIVE.minSides || (m.coverage >= LIVE.fillCoverage && m.density >= LIVE.fillDensity)));
}

/** O quadro está bom para fotografar (documento enquadrado, nítido, sem reflexo e com luz suficiente)? */
export function frameOk(r: FrameReport): boolean {
    return (
        r.density >= LIVE.minDensity &&
        documentShape(r) &&
        r.shot !== null &&
        r.shot.light >= LIVE.minLight &&
        r.shot.blur <= LIVE.maxBlur &&
        r.brightness <= LIVE.brightAbove &&
        r.glare <= LIVE.maxGlare
    );
}

/** Orientação para a pessoa, na ordem do que mais atrapalha. */
export function guidance(r: FrameReport | null, side: 'front' | 'back'): string {
    const what = side === 'front' ? 'a frente do documento (lado com a foto)' : 'o verso do documento';
    if (!r || r.density < LIVE.minDensity) return `Posicione ${what} dentro da moldura`;
    if (r.shot && r.shot.light < LIVE.minLight) return 'Pouca luz: procure um lugar mais iluminado';
    if (r.brightness > LIVE.brightAbove || r.glare > LIVE.maxGlare) return 'Reflexo no documento: incline-o um pouco ou afaste da luz';
    if (r.close) return 'Afaste um pouco: o documento precisa caber inteiro na moldura';
    if (r.far) return 'Aproxime o documento até ele preencher a moldura';
    if (!documentShape(r)) return 'Encaixe o documento inteiro na moldura';
    if (!r.shot || r.shot.blur > LIVE.maxBlur) return 'Imagem desfocada: segure firme e espere focar';
    if (r.motion > LIVE.maxMotion) return 'Segure firme…';
    return 'Documento detectado: toque em Tirar a foto';
}

const wait = (ms: number) => new Promise<void>((resolve) => setTimeout(resolve, ms));

/**
 * Tira a foto: recorta a moldura (com 5% de folga) numa rajada curta, `shots` quadros a cada `gap` ms a partir do
 * toque, e devolve em JPEG de até `maxWidth` pixels de largura o quadro menos borrado, pela mesma medida do servidor
 * (o toque no botão costuma tremer o celular justo no primeiro quadro; um dos seguintes sai firme).
 */
export async function captureSharpest(
    video: HTMLVideoElement,
    guide: Rect,
    analyzer: FrameAnalyzer,
    maxWidth = 1600,
    shots = 4,
    gap = 90,
): Promise<{ blob: Blob; width: number; height: number; blur: number }> {
    const crop = cropFor(video, guide);
    const width = Math.max(1, Math.min(maxWidth, Math.round(crop.w)));
    const height = Math.max(1, Math.round((width * crop.h) / crop.w));
    let best: HTMLCanvasElement | null = null;
    let spare: HTMLCanvasElement | null = null;
    let bestBlur = Infinity;
    for (let i = 0; i < shots; i++) {
        if (i) await wait(gap);
        const canvas: HTMLCanvasElement = spare ?? document.createElement('canvas');
        canvas.width = width;
        canvas.height = height;
        const ctx = canvas.getContext('2d')!;
        ctx.imageSmoothingQuality = 'high';
        ctx.drawImage(video, crop.x, crop.y, crop.w, crop.h, 0, 0, width, height);
        const blur = analyzer.blur(canvas, { x: 0, y: 0, w: width, h: height });
        if (!best || blur < bestBlur) {
            spare = best;
            best = canvas;
            bestBlur = blur;
        } else {
            spare = canvas;
        }
    }
    const shot = best!;
    const blob = await new Promise<Blob>((resolve, reject) => shot.toBlob((b) => (b ? resolve(b) : reject(new Error('Não foi possível gerar a foto.'))), 'image/jpeg', 0.92));
    return { blob, width, height, blur: bestBlur };
}

/**
 * Mensagem para a foto que não chegou a ser conferida. O 422 traz o texto do próprio app; nos demais (limite de pedidos,
 * sessão vencida, servidor ou internet fora) a resposta vem em inglês ou vazia, e a pessoa precisa saber só o que fazer.
 */
export function captureFailure(e: unknown): string {
    // O que não vem do http() falhou antes do envio, ao gerar a foto; sem resposta (sem internet, servidor fora), o status é 0.
    if (!(e instanceof HttpError)) return 'Não conseguimos tirar a foto. Tente de novo.';
    if (e.status === 0) return 'Não conseguimos enviar a foto. Confira sua internet e tente de novo.';
    if (e.status === 422) return e.message;
    if (e.status === 429) return 'Muitas tentativas seguidas. Espere um minuto e tente de novo.';
    if (e.status < 500 && e.status !== 413) return 'Esta página ficou aberta por muito tempo. Atualize a página e tire a foto de novo.';
    return 'Não conseguimos conferir a foto agora. Espere um instante e tente de novo.';
}

/** Aparelho de toque (celular/tablet): a captura é feita nele; no computador, oferece continuar no celular. */
export function isMobileDevice(): boolean {
    return window.matchMedia?.('(pointer: coarse)').matches || /Android|iPhone|iPad|iPod|Mobile/i.test(navigator.userAgent);
}
