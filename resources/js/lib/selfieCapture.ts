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
 * - A cada ~150 ms: o rosto (resources/js/lib/faceDetect.ts) é medido contra a oval (longe, perto, fora do centro, luz),
 *   com folga: o rosto pode passar um pouco da oval. O documento conta quando há perto da moldura dele o retângulo de um
 *   cartão (resources/js/lib/cardFinder.ts) ou a foto do titular impressa nele (um rosto pequeno, achado pelo mesmo
 *   detector). O foco é o do recorte que seria enviado. São as mesmas contas do servidor, para a moldura verde não ser
 *   recusada depois. Mensagens na ordem do que mais atrapalha; as molduras ficam verdes quando estão boas, mas a foto só
 *   sai pelo botão Tirar a foto.
 * - A foto é o recorte das duas molduras, do quadro do vídeo SEM espelhar (o texto do documento fica legível), com a
 *   posição das molduras (`guides`) em frações da foto. O servidor refaz tudo (app/Services/Identity).
 */
import { CARD_RATIO, FrameAnalyzer, LIVE, expand, toVideoRect, type FrameReport, type Rect } from '@/lib/idCapture';
import { CARD_MARGIN_X, CARD_MARGIN_Y, CARD_WIDTH, findCard } from '@/lib/cardFinder';
import { FACE_INPUT, loadFaceDetector, type Face, type FaceDetector } from '@/lib/faceDetect';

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
    /**
     * Luz no rosto (0–255), baixa de propósito: a mesma luz mede menos na pele escura, e só o rosto no escuro de verdade
     * volta (IdDocumentService::SELFIE_FACE_LIGHT_MIN). Com o fundo claro assim, a luz está atrás da pessoa.
     */
    faceDark: 15,
    backlight: 55,
    /** Foto borrada: pouca nitidez e muito desfoque ao mesmo tempo (IdDocumentService: abaixo de 12 e acima de 0,75). */
    minSharpness: 14,
    maxBlur: 0.72,
    /** Cartão: pontuação do retângulo (um pouco acima do mínimo do servidor, IdDocumentService::CARD_MIN_SCORE) e reflexo. */
    cardScore: 0.3,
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
    /** Pontuação do retângulo mais parecido com um documento perto da moldura (null sem nenhum). */
    cardScore: number | null;
    /** A foto do titular impressa no documento apareceu na moldura dele (só procurada sem o retângulo). */
    docPhoto: boolean;
    faceOk: boolean;
    cardOk: boolean;
    /** O recorte que seria enviado está nítido. */
    sharp: boolean;
}

/** Na moldura do documento, rosto a partir desta fração da largura da foto enviada é o da pessoa. */
const FACE_IN_CARD = 0.25;

const NO_FACE: FaceReport = { found: false, x: 0, y: 0, size: 0, ratio: 0, dx: 0, dy: 0, brightness: 0, frame: 0, move: 0 };

const inside = (x: number, y: number, r: Rect) => x >= r.x && x <= r.x + r.w && y >= r.y && y <= r.y + r.h;

/** Pixels da área `r` do vídeo reduzida a w × h (`mirrored`: no sentido da tela). */
class Sampler {
    private canvas = document.createElement('canvas');
    private ctx = this.canvas.getContext('2d', { willReadFrequently: true })!;

    read(video: HTMLVideoElement, r: Rect, w: number, h: number, mirrored = false): Uint8ClampedArray {
        if (this.canvas.width !== w || this.canvas.height !== h) {
            this.canvas.width = w;
            this.canvas.height = h;
        }
        this.ctx.imageSmoothingQuality = 'high';
        this.ctx.setTransform(mirrored ? -1 : 1, 0, 0, 1, mirrored ? w : 0, 0);
        this.ctx.drawImage(video, r.x, r.y, r.w, r.h, 0, 0, w, h);
        return this.ctx.getImageData(0, 0, w, h).data;
    }
}

/** Luminosidade (0–255) de cada pixel, com os pesos do servidor. */
function luminosity(rgba: Uint8ClampedArray): Uint8Array {
    const out = new Uint8Array(rgba.length / 4);
    for (let i = 0, p = 0; i < out.length; i++, p += 4) out[i] = rgba[p] * 0.299 + rgba[p + 1] * 0.587 + rgba[p + 2] * 0.114;
    return out;
}

export class SelfieAnalyzer {
    private card = new FrameAnalyzer();
    private detect: FaceDetector | null = null;
    private faceSampler = new Sampler();
    private cardSampler = new Sampler();
    private photoSampler = new Sampler();
    private last: Face | null = null;
    private lastScore: number | null = null;
    /** O detector de rosto carregou (sem ele, só o cartão é analisado e o botão libera em 3 s). */
    ready = false;

    async load(): Promise<boolean> {
        try {
            this.detect = await loadFaceDetector();
            this.ready = true;
        } catch {
            this.ready = false;
        }
        return this.ready;
    }

    reset(): void {
        this.card.reset();
        this.last = null;
        this.lastScore = null;
    }

    /** Analisa o quadro atual: o rosto no quadro todo (`area` = onde ele aparece na tela) e o cartão na moldura dele. */
    analyze(video: HTMLVideoElement, guides: SelfieGuides, mirrored: boolean, area: Rect): SelfieReport {
        const face = this.face(video, guides, mirrored, area);
        const cardRect = toVideoRect(video, guides.card, mirrored, 'contain', VIDEO_POS_Y);
        const card = this.card.analyze(video, cardRect);
        const L = SELFIE_LIVE;
        // Vale o melhor dos dois últimos quadros: um tremor não apaga a moldura verde.
        const score = this.cardScore(video, cardRect);
        const cardScore = Math.max(score ?? -Infinity, this.lastScore ?? -Infinity);
        this.lastScore = score;
        const docPhoto = cardScore < L.cardScore && this.docPhoto(video, cardRect);
        const faceOk =
            face.found &&
            face.ratio >= L.minFace &&
            face.ratio <= L.maxFace &&
            Math.abs(face.dx) <= L.maxOffsetX &&
            Math.abs(face.dy) <= L.maxOffsetY &&
            face.brightness >= L.faceDark;
        const cardOk = card.glare <= L.cardGlare && (cardScore >= L.cardScore || docPhoto);
        const shot = this.card.shot(video, selfieCrop(video, guides, mirrored));
        const sharp = shot.light >= LIVE.minLight && (shot.sharpness >= L.minSharpness || shot.blur <= L.maxBlur);
        return { face, card, cardScore: score, docPhoto, faceOk, cardOk, sharp };
    }

    /** O retângulo de um documento perto da moldura, medido como no servidor (CardFinder::find). */
    private cardScore(video: HTMLVideoElement, rect: Rect): number | null {
        const r = expand(rect, CARD_MARGIN_X, CARD_MARGIN_Y, video.videoWidth, video.videoHeight);
        if (r.w < 60 || r.h < 40) return null;
        const h = Math.min(2 * CARD_WIDTH, Math.max(24, Math.round((r.h * CARD_WIDTH) / r.w)));
        return findCard(luminosity(this.cardSampler.read(video, r, CARD_WIDTH, h)), CARD_WIDTH, h, (rect.w * CARD_WIDTH) / r.w);
    }

    /** A foto do titular impressa no documento (um rosto pequeno) aparece na moldura do documento? */
    private docPhoto(video: HTMLVideoElement, rect: Rect): boolean {
        if (!this.detect || rect.w < 8 || rect.h < 8) return false;
        const r = expand(rect, 0.06, 0.06, video.videoWidth, video.videoHeight);
        const h = Math.min(FACE_INPUT, Math.max(16, Math.round((FACE_INPUT * r.h) / r.w)));
        return this.detect(this.photoSampler.read(video, r, FACE_INPUT, h), FACE_INPUT, h).some((f) => f.size < h * 0.9);
    }

    /**
     * Rosto no quadro todo, desenhado espelhado como na tela (as medidas já saem no sentido da tela). Entre os rostos
     * achados, o da pessoa é o mais perto da oval e com pelo menos 30% dela (rostos pequenos ao fundo ficam de fora). Dentro
     * da moldura do documento, só conta um rosto grande demais para ser a foto do titular impressa nele: a pessoa segura o
     * documento com a outra mão (a regra do servidor, IdDocumentService::SELFIE_FACE_IN_CARD).
     */
    private face(video: HTMLVideoElement, guides: SelfieGuides, mirrored: boolean, area: Rect): FaceReport {
        if (!this.detect || !area.w || !area.h) return NO_FACE;
        const k = FACE_INPUT / Math.max(area.w, area.h);
        const w = Math.max(16, Math.round(area.w * k));
        const h = Math.max(16, Math.round(area.h * k));
        const px = this.faceSampler.read(video, { x: 0, y: 0, w: video.videoWidth, h: video.videoHeight }, w, h, mirrored);
        const gray = luminosity(px);
        const guide = guides.face;
        const ovalW = guide.w * k;
        const toScreen = (f: Face) => ({ x: area.x + f.x / k, y: area.y + f.y / k });
        const ocx = guide.x + guide.w / 2;
        const ocy = guide.y + guide.h / 2;
        const inCard = ((FACE_IN_CARD * selfieCrop(video, guides, mirrored).w) / video.videoWidth) * area.w * k;
        const found = this.detect(px, w, h)
            .filter((f) => f.size >= ovalW * 0.3 && (f.size >= inCard || !inside(toScreen(f).x, toScreen(f).y, guides.card)))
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
        if (f.brightness < L.faceDark) return f.frame - f.brightness > L.backlight ? 'Luz forte atrás de você: fique de frente para a luz' : 'Pouca luz no rosto: procure um lugar mais claro';
        if (f.ratio < L.minFace) return 'Aproxime o celular do rosto';
        if (f.ratio > L.maxFace) return 'Afaste um pouco o celular';
        if (Math.abs(f.dx) > L.maxOffsetX || Math.abs(f.dy) > L.maxOffsetY) return 'Centralize o rosto na moldura oval';
    }
    const c = r.card;
    if (c.glare > L.cardGlare || c.brightness > 250) return 'Reflexo no documento: incline-o um pouco';
    if (!r.cardOk) return 'Segure o documento inteiro na moldura ao lado do rosto';
    if (!r.sharp || f.move > L.maxMove || c.motion > 22) return 'Segure firme…';
    return detector ? 'Tudo certo: toque em Tirar a foto' : 'Rosto e documento nas molduras? Toque em Tirar a foto';
}

/** Menor lado do recorte enviado, com folga sobre os 360 px que o servidor pede. */
const MIN_SIDE = 380;

/**
 * Recorte enviado, em pixels do vídeo: as duas molduras com folga. Webcam simples em janela grande deixa a moldura com
 * poucos pixels do vídeo: a folga cresce até o menor lado chegar a MIN_SIDE, sem mudar nada na tela.
 */
export function selfieCrop(video: HTMLVideoElement, guides: SelfieGuides, mirrored: boolean): Rect {
    const f = toVideoRect(video, guides.face, mirrored, 'contain', VIDEO_POS_Y);
    const c = toVideoRect(video, guides.card, mirrored, 'contain', VIDEO_POS_Y);
    const x0 = Math.min(f.x, c.x);
    const y0 = Math.min(f.y, c.y);
    const union = { x: x0, y: y0, w: Math.max(f.x + f.w, c.x + c.w) - x0, h: Math.max(f.y + f.h, c.y + c.h) - y0 };
    const crop = expand(union, 0.1, 0.12, video.videoWidth, video.videoHeight);
    const w = Math.max(crop.w, Math.min(MIN_SIDE, video.videoWidth));
    const h = Math.max(crop.h, Math.min(MIN_SIDE, video.videoHeight));
    return {
        x: Math.min(Math.max(0, crop.x - (w - crop.w) / 2), video.videoWidth - w),
        y: Math.min(Math.max(0, crop.y - (h - crop.h) / 2), video.videoHeight - h),
        w,
        h,
    };
}

/**
 * Recorte das duas molduras (selfieCrop) do quadro atual, sem espelhar, em JPEG de até `maxSide` pixels no lado maior.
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
    const crop = selfieCrop(video, guides, mirrored);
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
