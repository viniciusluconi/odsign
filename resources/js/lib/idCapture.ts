/**
 * Captura do documento pessoal pela câmera do navegador (a selfie com documento reaproveita a câmera, a geometria e a
 * análise do cartão: resources/js/lib/selfieCapture.ts), no padrão do DocuSign ID Verification: a câmera abre na
 * própria página (getUserMedia), nunca por <input type="file"> nem pelo aplicativo de câmera do celular, então não há
 * como escolher uma foto da galeria. Uma moldura no formato do cartão guia o enquadramento e cada quadro do vídeo é
 * analisado (bordas do documento na moldura, foco, luz e reflexo) só para orientar: com o documento bem enquadrado a
 * moldura fica verde, mas a foto só sai quando a pessoa toca em "Tirar a foto" (nunca automaticamente). O servidor
 * refaz a análise e reconhece o documento (app/Services/Identity), sem confiar nestas medidas.
 */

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
}

/** Limites da análise ao vivo (o servidor tem os seus, um pouco mais rígidos no foco). */
// Tolerantes de propósito (quem assina pode ter pouca prática com a câmera): o verso claro da CNH/CIN sobre mesa clara
// mostra poucas bordas, e mão tremendo um pouco é normal. O servidor refaz a análise e lê o documento (OCR).
export const LIVE = { minSides: 2, minDensity: 0.01, darkBelow: 45, brightAbove: 250, maxGlare: 0.1, minSharpness: 20, maxMotion: 18 };

const AW = 320;

/**
 * Há uma borda reta paralela ao lado? O trecho [a0, a1] do lado é dividido em 8 partes; em cada uma, a linha (ou
 * coluna) da faixa [from, to] com maior gradiente médio é o pico. É borda quando ao menos `minSeg` partes (4) têm pico
 * nítido e os picos estão alinhados, a até `tol` (metade da faixa) um do outro (mais tolerante que o servidor,
 * ImageAnalyzer::edge, para o verso claro achar a moldura).
 */
function edge(l: Float32Array, w: number, h: number, horizontal: boolean, from: number, to: number, a0: number, a1: number, minSeg = 4, tol?: number): boolean {
    const f = Math.max(1, Math.floor(from));
    const t = Math.min((horizontal ? h : w) - 2, Math.ceil(to));
    if (t - f < 3) return false;
    const len = a1 - a0;
    const start = a0 + len * 0.08;
    const seg = (len * 0.84) / 8;
    const maxQ = (horizontal ? w : h) - 1;
    const peaks: number[] = [];
    for (let s = 0; s < 8; s++) {
        const qa = Math.max(1, Math.floor(start + s * seg));
        const qb = Math.min(maxQ, Math.floor(start + (s + 1) * seg));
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
        if (best >= 10 && best >= 1.8 * Math.max(median, 2)) peaks.push(at);
    }
    return peaks.length >= minSeg && Math.max(...peaks) - Math.min(...peaks) <= Math.max(3, tol ?? (t - f) * 0.5);
}

export class FrameAnalyzer {
    private canvas = document.createElement('canvas');
    private ctx = this.canvas.getContext('2d', { willReadFrequently: true })!;
    private previous: Float32Array | null = null;

    reset(): void {
        this.previous = null;
    }

    /**
     * Analisa o quadro atual dentro da moldura (`guide` em pixels do vídeo). `loose` (selfie): o documento seguro na mão
     * raramente fica alinhado às linhas, então, se as bordas não estiverem junto delas, elas são procuradas também numa
     * faixa mais larga (até 25% para dentro, 3 trechos de 8). Faixas largas demais pegariam as linhas de texto do
     * documento no lugar da borda.
     */
    analyze(video: HTMLVideoElement, guide: Rect, loose = false): FrameReport {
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
        let flags = [
            edge(l, w, h, true, gy0 - by, gy0 + by, gx0, gx1),
            edge(l, w, h, true, gy1 - by, gy1 + by, gx0, gx1),
            edge(l, w, h, false, gx0 - bx, gx0 + bx, gy0, gy1),
            edge(l, w, h, false, gx1 - bx, gx1 + bx, gy0, gy1),
        ];
        if (loose && flags.filter(Boolean).length < LIVE.minSides) {
            const wide = [
                edge(l, w, h, true, gy0 - by, gy0 + gh * 0.25, gx0, gx1, 3),
                edge(l, w, h, true, gy1 - gh * 0.25, gy1 + by, gx0, gx1, 3),
                edge(l, w, h, false, gx0 - bx, gx0 + gw * 0.25, gy0, gy1, 3),
                edge(l, w, h, false, gx1 - gw * 0.25, gx1 + bx, gy0, gy1, 3),
            ];
            flags = flags.map((f, i) => f || wide[i]);
        }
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

/** O quadro está bom para fotografar (documento enquadrado, nítido, sem reflexo e com luz suficiente)? */
export function frameOk(r: FrameReport): boolean {
    return (
        r.density >= LIVE.minDensity &&
        (r.sides >= LIVE.minSides || (!r.far && !r.close && r.density >= 0.03)) &&
        r.brightness >= LIVE.darkBelow &&
        r.brightness <= LIVE.brightAbove &&
        r.glare <= LIVE.maxGlare &&
        r.sharpness >= LIVE.minSharpness
    );
}

/** Orientação para a pessoa, na ordem do que mais atrapalha. */
export function guidance(r: FrameReport | null, side: 'front' | 'back'): string {
    const what = side === 'front' ? 'a frente do documento (lado com a foto)' : 'o verso do documento';
    if (!r || r.density < LIVE.minDensity) return `Posicione ${what} dentro da moldura`;
    if (r.brightness < LIVE.darkBelow) return 'Pouca luz: procure um lugar mais iluminado';
    if (r.brightness > LIVE.brightAbove || r.glare > LIVE.maxGlare) return 'Reflexo no documento: incline-o um pouco ou afaste da luz';
    if (r.close) return 'Afaste um pouco: o documento precisa caber inteiro na moldura';
    if (r.far) return 'Aproxime o documento até ele preencher a moldura';
    if (r.sides < LIVE.minSides && r.density < 0.03) return 'Encaixe o documento inteiro na moldura';
    if (r.sharpness < LIVE.minSharpness) return 'Imagem desfocada: segure firme e espere focar';
    if (r.motion > LIVE.maxMotion) return 'Segure firme…';
    return 'Documento detectado: toque em Tirar a foto';
}

/** Recorta a moldura (com 5% de folga) do quadro atual em JPEG de até `maxWidth` pixels de largura. */
export async function captureFrame(video: HTMLVideoElement, guide: Rect, maxWidth = 1600): Promise<{ blob: Blob; width: number; height: number }> {
    const crop = expand(guide, 0.05, 0.05, video.videoWidth, video.videoHeight);
    const width = Math.max(1, Math.min(maxWidth, Math.round(crop.w)));
    const height = Math.max(1, Math.round((width * crop.h) / crop.w));
    const canvas = document.createElement('canvas');
    canvas.width = width;
    canvas.height = height;
    const ctx = canvas.getContext('2d')!;
    ctx.imageSmoothingQuality = 'high';
    ctx.drawImage(video, crop.x, crop.y, crop.w, crop.h, 0, 0, width, height);
    const blob = await new Promise<Blob>((resolve, reject) => canvas.toBlob((b) => (b ? resolve(b) : reject(new Error('Não foi possível gerar a foto.'))), 'image/jpeg', 0.92));
    return { blob, width, height };
}

/** Aparelho de toque (celular/tablet): a captura é feita nele; no computador, oferece continuar no celular. */
export function isMobileDevice(): boolean {
    return window.matchMedia?.('(pointer: coarse)').matches || /Android|iPhone|iPad|iPod|Mobile/i.test(navigator.userAgent);
}
