/**
 * Selfie com documento pela câmera frontal do navegador (forma de autenticação "Selfie com documento"). Reaproveita a
 * câmera, a geometria e a análise do cartão do documento pessoal (resources/js/lib/idCapture.ts) e acrescenta o rosto:
 *
 * - O quadro inteiro da câmera aparece na tela (object-fit: contain, sem cortar as laterais), pedido em 4:3 quando o
 *   aparelho tem: é o campo de visão mais largo, para rosto e documento caberem com o celular perto do rosto, sem
 *   esticar o braço (o 16:9 recortado para a tela do celular obrigava a afastar muito o aparelho).
 * - Duas molduras lado a lado dentro do quadro: a oval do rosto (48% da largura no celular, com folga do lado de fora
 *   para o rosto poder passar dela sem sair do quadro) e, ao lado, o cartão do documento (40%, deitado, formato ID-1), na
 *   altura da bochecha, onde a mão naturalmente segura o documento. Na tela o
 *   vídeo fica espelhado, como num espelho: a mão esquerda aparece à esquerda. Quem segura o celular com a direita segura
 *   o documento com a esquerda, por isso o cartão começa à esquerda; o lado troca sozinho quando o rosto fica do outro
 *   lado da tela (e pelo botão da tela).
 * - A cada ~150 ms: o rosto (detector pico, resources/js/lib/faceDetect.ts) é medido contra a oval (longe, perto, fora
 *   do centro, luz), com folga: o rosto pode passar um pouco da oval. O documento conta quando a moldura dele mostra as
 *   bordas retas do cartão (junto às linhas ou um pouco para dentro) ou a foto do titular impressa nele (um rosto
 *   pequeno, achado pelo mesmo detector). Mensagens na ordem do que mais atrapalha; as molduras ficam verdes quando estão
 *   boas, mas a foto só sai pelo botão Tirar a foto.
 * - A foto é o recorte das duas molduras, do quadro do vídeo SEM espelhar (o texto do documento fica legível), com a
 *   posição das molduras (`guides`) em frações da foto. O servidor refaz tudo (app/Services/Identity).
 */
import { CARD_RATIO, FrameAnalyzer, expand, toVideoRect, type FrameReport, type Rect } from '@/lib/idCapture';
import { FaceTracker, loadFaceDetector, toGray, type Face } from '@/lib/faceDetect';

/** Lado da tela (espelhada) em que fica a moldura do documento. */
export type CardSide = 'left' | 'right';

export interface SelfieGuides {
    face: Rect;
    card: Rect;
}

/** Proporção da oval do rosto (altura ÷ largura). */
const OVAL = 1.27;

/**
 * Posição vertical do quadro no palco (object-position): com faixa sobrando em cima e embaixo (4:3 no celular em pé), o
 * quadro fica logo abaixo da barra do título e a sobra vai para baixo, onde ficam a mensagem e os botões.
 */
export const VIDEO_POS_Y = 0.28;

/** Onde o quadro da câmera (vw × vh) aparece no palco (object-fit: contain); sem o vídeo carregado, o palco inteiro. */
export function displayRect(vw: number, vh: number, width: number, height: number): Rect {
    if (!vw || !vh || !width || !height) return { x: 0, y: 0, w: width, h: height };
    const s = Math.min(width / vw, height / vh);
    return { x: (width - vw * s) / 2, y: (height - vh * s) * VIDEO_POS_Y, w: vw * s, h: vh * s };
}

/**
 * Molduras dentro do quadro da câmera (`area`, em pixels do palco): a oval do rosto e, ao lado, o cartão do documento.
 * No celular (em pé): oval com 48% da largura e cartão com 40%; da sobra, 70% fica do lado de fora da oval, para um rosto
 * até 25% maior que ela continuar inteiro no quadro (o detector só acha o rosto inteiro), e o resto na borda do cartão.
 */
export function selfieGuides(area: Rect, side: CardSide): SelfieGuides {
    const { x: ax, y: ay, w: aw, h: ah } = area;
    const portrait = ah >= aw;
    let fw: number;
    let cw: number;
    if (portrait) {
        fw = Math.min(aw * 0.48, 420);
        if (fw * OVAL > ah * 0.6) fw = (ah * 0.6) / OVAL;
        cw = Math.min(aw * 0.4, fw * 0.95);
    } else {
        fw = Math.min(ah * 0.62, 500) / OVAL;
        cw = fw;
    }
    const fh = fw * OVAL;
    const ch = cw / CARD_RATIO;
    const gap = Math.max(6, aw * 0.02);
    const free = Math.max(0, aw - fw - cw - gap);
    const outer = portrait ? free * 0.7 : free / 2;
    const edge = free - outer;
    // A oval fica um pouco acima do meio do quadro (sobra espaço embaixo para a mensagem), sem encostar no topo.
    const top = Math.max(ay + Math.min(ah * 0.08, 40), ay + ah * (portrait ? 0.45 : 0.47) - fh / 2);
    const cy = top + fh / 2;
    const cardY = cy + fh * 0.12 - ch / 2;
    // Documento à esquerda: [borda][cartão][vão][oval][folga]; à direita, o espelho disso.
    return side === 'left'
        ? { card: { x: ax + edge, y: cardY, w: cw, h: ch }, face: { x: ax + edge + cw + gap, y: top, w: fw, h: fh } }
        : { face: { x: ax + outer, y: top, w: fw, h: fh }, card: { x: ax + outer + fw + gap, y: cardY, w: cw, h: ch } };
}

/** Limites da análise ao vivo (tolerantes, como no documento: quem decide é o servidor). */
export const SELFIE_LIVE = {
    /**
     * Rosto ÷ largura da oval. O quadrado do detector vai de uma orelha à outra e passa da oval quando o rosto a
     * preenche: até 1,25 é aceito (o máximo que ainda cabe inteiro no quadro), para segurar o celular perto do rosto.
     */
    minFace: 0.5,
    maxFace: 1.25,
    /** Distância do centro do rosto ao centro da oval, em frações da oval. */
    maxOffsetX: 0.3,
    maxOffsetY: 0.28,
    /** Luz no rosto (0–255) e diferença para o fundo que indica luz forte atrás da pessoa. */
    faceDark: 55,
    backlight: 55,
    /** Cartão: conteúdo e bordas em qualquer ponto da moldura. */
    cardDensity: 0.01,
    cardSides: 2,
    cardGlare: 0.12,
    /** Movimento do rosto entre quadros (fração da oval). */
    maxMove: 0.1,
};

export interface FaceReport {
    found: boolean;
    /** Na tela: centro e lado do quadrado do rosto. */
    x: number;
    y: number;
    size: number;
    /** Rosto ÷ largura da oval e deslocamento do centro (frações da oval). */
    ratio: number;
    dx: number;
    dy: number;
    /** Luz no rosto e no quadro todo (0–255). */
    brightness: number;
    frame: number;
    /** Quanto o rosto andou desde o quadro anterior (fração da oval). */
    move: number;
}

export interface SelfieReport {
    face: FaceReport;
    card: FrameReport;
    /** A foto do titular impressa no documento apareceu na moldura do documento. */
    docPhoto: boolean;
    faceOk: boolean;
    cardOk: boolean;
}

const NO_FACE: FaceReport = { found: false, x: 0, y: 0, size: 0, ratio: 0, dx: 0, dy: 0, brightness: 0, frame: 0, move: 0 };

const inside = (x: number, y: number, r: Rect) => x >= r.x && x <= r.x + r.w && y >= r.y && y <= r.y + r.h;

export class SelfieAnalyzer {
    private canvas = document.createElement('canvas');
    private ctx = this.canvas.getContext('2d', { willReadFrequently: true })!;
    private card = new FrameAnalyzer();
    private tracker: FaceTracker | null = null;
    /** Foto do titular no documento: o mesmo detector, numa versão maior da moldura do documento. */
    private docTracker: FaceTracker | null = null;
    private docCanvas = document.createElement('canvas');
    private docCtx = this.docCanvas.getContext('2d', { willReadFrequently: true })!;
    private last: Face | null = null;
    /** O detector de rosto carregou (sem ele, só o cartão é analisado e o botão libera em 3 s). */
    ready = false;

    async load(): Promise<boolean> {
        try {
            const classify = await loadFaceDetector();
            this.tracker = new FaceTracker(classify);
            this.docTracker = new FaceTracker(classify, 3);
            this.ready = true;
        } catch {
            this.ready = false;
        }
        return this.ready;
    }

    reset(): void {
        this.card.reset();
        this.tracker?.reset();
        this.docTracker?.reset();
        this.last = null;
    }

    /** Analisa o quadro atual: o rosto no quadro todo (`area` = onde ele aparece na tela) e o cartão na moldura dele. */
    analyze(video: HTMLVideoElement, guides: SelfieGuides, mirrored: boolean, area: Rect): SelfieReport {
        const face = this.face(video, guides, mirrored, area);
        const cardRect = toVideoRect(video, guides.card, mirrored, 'contain', VIDEO_POS_Y);
        const card = this.card.analyze(video, cardRect, true);
        const docPhoto = this.docPhoto(video, cardRect);
        const L = SELFIE_LIVE;
        const faceOk =
            face.found &&
            face.ratio >= L.minFace &&
            face.ratio <= L.maxFace &&
            Math.abs(face.dx) <= L.maxOffsetX &&
            Math.abs(face.dy) <= L.maxOffsetY &&
            face.brightness >= L.faceDark &&
            !(face.brightness < 75 && face.frame - face.brightness > L.backlight);
        const cardOk = card.density >= L.cardDensity && card.glare <= L.cardGlare && (card.sides >= L.cardSides || docPhoto);
        return { face, card, docPhoto, faceOk, cardOk };
    }

    /** A foto do titular impressa no documento (um rosto pequeno) aparece na moldura do documento? */
    private docPhoto(video: HTMLVideoElement, rect: Rect): boolean {
        if (!this.docTracker || rect.w < 8 || rect.h < 8) return false;
        const r = expand(rect, 0.06, 0.06, video.videoWidth, video.videoHeight);
        const w = 180;
        const h = Math.max(40, Math.round((w * r.h) / r.w));
        if (this.docCanvas.width !== w || this.docCanvas.height !== h) {
            this.docCanvas.width = w;
            this.docCanvas.height = h;
        }
        this.docCtx.drawImage(video, r.x, r.y, r.w, r.h, 0, 0, w, h);
        const gray = toGray(this.docCtx.getImageData(0, 0, w, h).data, w, h);
        return this.docTracker.detect(gray, h, w, 22, Math.round(h * 0.9), 15).length > 0;
    }

    /**
     * Rosto no quadro todo, desenhado espelhado como na tela (as medidas já saem no sentido da tela). Entre os rostos
     * achados, o da pessoa é o mais perto da oval, fora da moldura do documento (a foto do titular impressa nele também é
     * um rosto) e com pelo menos 30% da oval (rostos pequenos ao fundo ficam de fora).
     */
    private face(video: HTMLVideoElement, guides: SelfieGuides, mirrored: boolean, area: Rect): FaceReport {
        if (!this.tracker || !area.w || !area.h) return NO_FACE;
        // Lado menor com ~200 px: o rosto na oval fica com 90 a 150 px, de sobra para o detector e leve no celular.
        const k = 200 / Math.min(area.w, area.h);
        const w = Math.max(60, Math.round(area.w * k));
        const h = Math.max(60, Math.round(area.h * k));
        if (this.canvas.width !== w || this.canvas.height !== h) {
            this.canvas.width = w;
            this.canvas.height = h;
        }
        this.ctx.setTransform(mirrored ? -1 : 1, 0, 0, 1, mirrored ? w : 0, 0);
        this.ctx.drawImage(video, 0, 0, video.videoWidth, video.videoHeight, 0, 0, w, h);
        this.ctx.setTransform(1, 0, 0, 1, 0, 0);
        const px = this.ctx.getImageData(0, 0, w, h).data;
        const gray = toGray(px, w, h);
        const guide = guides.face;
        const ovalW = guide.w * k;
        const toScreen = (f: Face) => ({ x: area.x + f.x / k, y: area.y + f.y / k });
        const ocx = guide.x + guide.w / 2;
        const ocy = guide.y + guide.h / 2;
        const found = this.tracker
            .detect(gray, h, w, Math.max(24, ovalW * 0.28), Math.min(w, h), 50)
            .filter((f) => f.size >= ovalW * 0.3 && !inside(toScreen(f).x, toScreen(f).y, guides.card))
            .map((f) => ({ f, d: Math.hypot((toScreen(f).x - ocx) / guide.w, (toScreen(f).y - ocy) / guide.h) }))
            .sort((a, b) => a.d - b.d)[0]?.f;
        let frame = 0;
        for (let i = 0; i < gray.length; i += 7) frame += gray[i];
        frame /= Math.ceil(gray.length / 7);
        if (!found) {
            this.last = null;
            return { ...NO_FACE, frame };
        }
        // Luz no meio do rosto (testa, olhos e bochechas).
        let sum = 0;
        let n = 0;
        const r = found.size * 0.3;
        for (let y = Math.max(0, Math.round(found.y - r)); y < Math.min(h, Math.round(found.y + r)); y++) {
            for (let x = Math.max(0, Math.round(found.x - r)); x < Math.min(w, Math.round(found.x + r)); x++) {
                sum += gray[y * w + x];
                n++;
            }
        }
        const move = this.last ? Math.hypot(found.x - this.last.x, found.y - this.last.y) / Math.max(1, ovalW) : 0;
        this.last = found;
        const { x, y } = toScreen(found);
        return {
            found: true,
            x,
            y,
            size: found.size / k,
            ratio: found.size / Math.max(1, ovalW),
            dx: (x - ocx) / guide.w,
            dy: (y - ocy) / guide.h,
            brightness: n ? sum / n : 0,
            frame,
            move,
        };
    }
}

/** Orientação para a pessoa, na ordem do que mais atrapalha (sem o detector, só o cartão). */
export function selfieGuidance(r: SelfieReport | null, detector: boolean): string {
    const L = SELFIE_LIVE;
    if (!r) return 'Encaixe o rosto na moldura oval e o documento na moldura ao lado';
    const f = r.face;
    if (detector) {
        if (!f.found) return 'Encaixe seu rosto na moldura oval, olhando para a câmera';
        if (f.brightness < 75 && f.frame - f.brightness > L.backlight) return 'Luz forte atrás de você: fique de frente para a luz';
        if (f.brightness < L.faceDark) return 'Pouca luz no rosto: procure um lugar mais claro';
        if (f.ratio < L.minFace) return 'Aproxime o celular do rosto';
        if (f.ratio > L.maxFace) return 'Afaste um pouco o celular';
        if (Math.abs(f.dx) > L.maxOffsetX || Math.abs(f.dy) > L.maxOffsetY) return 'Centralize o rosto na moldura oval';
    }
    const c = r.card;
    if (c.density < L.cardDensity) return 'Segure o documento na moldura ao lado do rosto';
    if (c.glare > L.cardGlare || c.brightness > 250) return 'Reflexo no documento: incline-o um pouco';
    if (!r.cardOk) {
        if (c.close) return 'Afaste um pouco o documento da câmera';
        if (c.far) return 'Aproxime o documento da câmera';
        return 'Mostre o documento inteiro na moldura, com a foto virada para a câmera';
    }
    if (f.move > L.maxMove || c.motion > 22) return 'Segure firme…';
    return detector ? 'Tudo certo: toque em Tirar a foto' : 'Rosto e documento nas molduras? Toque em Tirar a foto';
}

/**
 * Recorte das duas molduras (com folga) do quadro atual, sem espelhar, em JPEG de até `maxSide` pixels no lado maior.
 * `guides` vai em frações da foto, já no sentido da foto (o cartão que estava à esquerda da tela fica à direita).
 */
export async function captureSelfie(
    video: HTMLVideoElement,
    guides: SelfieGuides,
    mirrored: boolean,
    maxSide = 1600,
): Promise<{ blob: Blob; width: number; height: number; guides: { face: number[]; card: number[] } }> {
    const f = toVideoRect(video, guides.face, mirrored, 'contain', VIDEO_POS_Y);
    const c = toVideoRect(video, guides.card, mirrored, 'contain', VIDEO_POS_Y);
    const x0 = Math.min(f.x, c.x);
    const y0 = Math.min(f.y, c.y);
    const union = { x: x0, y: y0, w: Math.max(f.x + f.w, c.x + c.w) - x0, h: Math.max(f.y + f.h, c.y + c.h) - y0 };
    const crop = expand(union, 0.1, 0.12, video.videoWidth, video.videoHeight);
    const scale = Math.min(1, maxSide / Math.max(crop.w, crop.h));
    const width = Math.max(1, Math.round(crop.w * scale));
    const height = Math.max(1, Math.round(crop.h * scale));
    const canvas = document.createElement('canvas');
    canvas.width = width;
    canvas.height = height;
    const ctx = canvas.getContext('2d')!;
    ctx.imageSmoothingQuality = 'high';
    ctx.drawImage(video, crop.x, crop.y, crop.w, crop.h, 0, 0, width, height);
    const blob = await new Promise<Blob>((resolve, reject) => canvas.toBlob((b) => (b ? resolve(b) : reject(new Error('Não foi possível gerar a foto.'))), 'image/jpeg', 0.92));
    const rel = (r: Rect) => [(r.x - crop.x) / crop.w, (r.y - crop.y) / crop.h, r.w / crop.w, r.h / crop.h].map((v) => Math.round(v * 1000) / 1000);
    return { blob, width, height, guides: { face: rel(f), card: rel(c) } };
}
