<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { FileText, RotateCcw } from '@/icons';
import { openPdf, pdfProblem, type PdfFile, type SheetSize } from '@/lib/pdf';
import UiButton from './ui/UiButton.vue';
import UiSpinner from './ui/UiSpinner.vue';

/**
 * Leitor de PDF. Cada folha tem a caixa do tamanho certo desde a abertura, e só as que estão perto da tela ficam desenhadas:
 * com todas, um contrato longo esgota a memória do celular. `scale` é a escala pedida; a folha que passaria de `room` (a
 * largura livre) encolhe até caber. O texto de cada folha vai ao lado do desenho, só para o leitor de tela. O slot "overlay"
 * recebe { page, width, height, scale } para posicionar campos em coordenadas PDF (pontos, origem no canto superior
 * esquerdo) × a escala da folha. `status` diz se dá para confiar no que está na tela: abrindo, pronto ou com falha (o
 * documento não abriu ou uma folha não apareceu por inteiro); `refused`, que o servidor não entrega mais o arquivo para esta
 * página.
 */
const props = defineProps<{ url: string; documentId: number; scale: number; room: number }>();
const emit = defineEmits<{ loaded: [sizes: SheetSize[]]; status: [status: 'opening' | 'ready' | 'failed']; refused: [] }>();

/** Teto de uma folha desenhada, em pixels: o do canvas no iPhone. */
const MAX_PIXELS = 16_000_000;

interface Sheet extends SheetSize {
    /** A menos de uma tela de distância. */
    near: boolean;
    drawn: boolean;
    broken: boolean;
    /** O que o leitor de tela lê no lugar do desenho; null até a folha chegar perto da tela. */
    text: string | null;
}
const root = ref<HTMLElement | null>(null);
const sheets = ref<Sheet[]>([]);
const error = ref<string | null>(null);
const loading = ref(true);
const status = computed(() => (error.value || sheets.value.some((s) => s.broken) ? 'failed' : loading.value ? 'opening' : 'ready'));
watch(status, (s) => emit('status', s), { immediate: true });

let file: PdfFile | null = null;
let boxes: HTMLElement[] = [];
let observers: IntersectionObserver[] = [];
const canvases = new Map<number, { el: HTMLCanvasElement; density: number }>();
let drawing: { index: number; left: boolean; cancel?: () => void } | null = null;
/** Conta as aberturas: o que sobrou da anterior é descartado. */
let turn = 0;

async function load() {
    close();
    const mine = turn;
    loading.value = true;
    error.value = null;
    sheets.value.forEach((s) => (s.broken = false));
    try {
        const opened = await openPdf(props.url);
        if (mine !== turn) return opened.close();
        file = opened;
        sheets.value = file.sizes.map((size) => ({ ...size, near: false, drawn: false, broken: false, text: null }));
        emit('loaded', file.sizes);
        await nextTick();
        boxes = Array.from(root.value!.querySelectorAll<HTMLElement>('[data-page]'));
        // Desenha uma tela à frente e uma atrás, para a rolagem não mostrar folha em branco, e guarda um pouco além disso.
        observe('100% 0px', (i, inside) => {
            sheets.value[i].near = inside;
            if (!inside && drawing?.index === i) leave();
            void draw();
        });
        observe('250% 0px', (i, inside) => !inside && release(i));
        loading.value = false;
    } catch (e) {
        if (mine !== turn) return;
        console.error((e as Error).message);
        sheets.value = [];
        error.value = pdfProblem(e);
        loading.value = false;
        if ([403, 404, 410].includes((e as { status?: number }).status ?? 0)) emit('refused');
    }
}
function close() {
    turn++;
    observers.forEach((o) => o.disconnect());
    observers = [];
    if (drawing) leave();
    drawing = null;
    for (const i of [...canvases.keys()]) release(i);
    file?.close();
    file = null;
}
function observe(rootMargin: string, change: (index: number, inside: boolean) => void) {
    const observer = new IntersectionObserver((entries) => entries.forEach((e) => change(boxes.indexOf(e.target as HTMLElement), e.isIntersecting)), { rootMargin });
    boxes.forEach((box) => observer.observe(box));
    observers.push(observer);
}

const scaleOf = (s: SheetSize) => Math.min(props.scale, props.room / s.w);
/** Zoom dos dedos: a página não muda de tamanho, mas o que está à vista é desenhado de novo, nítido. */
let pinch = 1;
function onScreen(i: number): boolean {
    const { top, bottom } = boxes[i].getBoundingClientRect();
    const view = window.visualViewport;
    const start = view?.offsetTop ?? 0;
    return bottom > start && top < start + (view?.height ?? window.innerHeight);
}
/** Pixels por ponto do PDF: os da tela e, no zoom dos dedos, até 2 por pixel ampliado, que já é nítido. */
function density(i: number): number {
    const { w, h } = sheets.value[i];
    const screen = window.devicePixelRatio;
    const zoomed = pinch > 1 && onScreen(i) ? Math.max(screen, Math.min(screen, 2) * pinch) : screen;
    return Math.min(scaleOf(sheets.value[i]) * zoomed, Math.sqrt(MAX_PIXELS / (w * h)));
}
function sharp(i: number): boolean {
    const ratio = (canvases.get(i)?.density ?? 0) / density(i);
    return !(ratio < 0.9 || ratio > 2.1);
}
/** A folha que falta (ou que mudou de tamanho) mais perto do meio da tela. */
function nextSheet(): number | undefined {
    const middle = window.innerHeight / 2;
    const distance = (i: number) => {
        const { top, bottom } = boxes[i].getBoundingClientRect();
        return Math.max(top - middle, middle - bottom, 0);
    };
    const waiting = sheets.value.flatMap((s, i) => (s.near && !s.broken && !sharp(i) ? [i] : []));
    return waiting.sort((a, b) => distance(a) - distance(b))[0];
}
/** Uma folha por vez, num canvas novo que só troca o anterior quando está pronto. */
async function draw() {
    const index = drawing || !file ? undefined : nextSheet();
    if (index === undefined) return;
    const mine = turn;
    const source = file!;
    const job = (drawing = { index, left: false } as NonNullable<typeof drawing>);
    const scale = density(index);
    const undecoded = source.undecoded();
    const el = document.createElement('canvas');
    try {
        const page = await source.page(index + 1);
        if (!job.left) {
            const viewport = page.getViewport({ scale });
            el.width = viewport.width;
            el.height = viewport.height;
            const task = page.render({ canvas: el, viewport });
            job.cancel = () => task.cancel();
            await task.promise;
            page.cleanup();
        }
        if (mine === turn && !job.left) {
            show(index, el, scale);
            void read(index);
            // O pdf.js segue em frente sem a imagem que não conseguiu ler: a folha saiu incompleta.
            if (source.undecoded() > undecoded) sheets.value[index].broken = true;
        }
    } catch (e) {
        if (mine === turn && !job.left) {
            console.error((e as Error).message);
            sheets.value[index].broken = true;
        }
    }
    if (job.left) discard(el);
    if (mine !== turn) return;
    drawing = null;
    void draw();
}
async function read(index: number) {
    const mine = turn;
    if (sheets.value[index].text !== null) return;
    try {
        const { items } = await (await file!.page(index + 1)).getTextContent();
        if (mine === turn) sheets.value[index].text = items.map((item) => ('str' in item ? item.str + (item.hasEOL ? '\n' : '') : '')).join('').trim();
    } catch {
        // Sem o texto, o leitor de tela ainda diz o número da página.
    }
}
/** A folha saiu de perto da tela enquanto era desenhada. */
function leave() {
    drawing!.left = true;
    drawing!.cancel?.();
}
function show(i: number, el: HTMLCanvasElement, density: number) {
    const previous = canvases.get(i)?.el;
    el.className = 'h-full w-full';
    boxes[i].firstElementChild!.replaceChildren(el);
    canvases.set(i, { el, density });
    sheets.value[i].drawn = true;
    if (previous) discard(previous);
}
function release(i: number) {
    const canvas = canvases.get(i);
    if (!canvas) return;
    canvas.el.remove();
    canvases.delete(i);
    discard(canvas.el);
    if (sheets.value[i]) sheets.value[i].drawn = false;
}
/** Sem tamanho, o canvas devolve a memória na hora (o Safari demora a recolher o que saiu da página). */
function discard(el: HTMLCanvasElement) {
    el.width = el.height = 0;
}

let settle: ReturnType<typeof setTimeout> | undefined;
function onZoom() {
    const scale = window.visualViewport?.scale ?? 1;
    if (scale === 1 && pinch === 1) return;
    clearTimeout(settle);
    settle = setTimeout(() => {
        pinch = scale;
        void draw();
    }, 200);
}
const redraw = () => void draw();
watch(() => [props.scale, props.room], redraw, { flush: 'post' });
watch(() => props.url, load);
onMounted(() => {
    void load();
    window.addEventListener('resize', redraw);
    window.visualViewport?.addEventListener('resize', onZoom);
    window.visualViewport?.addEventListener('scroll', onZoom);
});
onBeforeUnmount(() => {
    close();
    sheets.value = [];
    loading.value = false;
    clearTimeout(settle);
    window.removeEventListener('resize', redraw);
    window.visualViewport?.removeEventListener('resize', onZoom);
    window.visualViewport?.removeEventListener('scroll', onZoom);
});

/** Espera o que está na tela terminar de aparecer; false quando o documento não abriu ou uma folha ficou incompleta. */
async function settled(): Promise<boolean> {
    while (status.value !== 'failed' && (loading.value || sheets.value.some((s, i) => !s.drawn && onScreen(i)))) await new Promise((resolve) => setTimeout(resolve, 50));
    return status.value === 'ready';
}
defineExpose({ settled });
</script>

<template>
    <div ref="root" class="flex flex-col items-center gap-6">
        <div v-if="loading && !sheets.length" class="py-16"><UiSpinner size="lg" label="Carregando o documento" /></div>
        <!-- Falha ao abrir (rede instável no celular, por exemplo): o motivo e como tentar de novo, sem recarregar a página -->
        <div v-if="error" class="mx-4 flex max-w-sm flex-col items-center ods-panel px-6 py-8 text-center" role="alert" data-problem>
            <FileText :size="32" class="text-on-surface-variant" aria-hidden="true" />
            <p class="mt-3 font-medium">Não foi possível abrir o documento.</p>
            <p class="mt-1 text-sm text-on-surface-variant">{{ error }}</p>
            <UiButton variant="secondary" class="mt-4" @click="load"><RotateCcw :size="18" />Tentar de novo</UiButton>
        </div>
        <div
            v-for="(s, i) in sheets"
            :key="i"
            class="relative bg-branco [outline:1px_solid_var(--card-outline)]"
            :style="{ width: `${s.w * scaleOf(s)}px`, height: `${s.h * scaleOf(s)}px` }"
            :data-page="i + 1"
            :data-document="documentId"
        >
            <!-- O canvas entra aqui (show) -->
            <div class="absolute inset-0" role="img" :aria-label="`Página ${i + 1} de ${sheets.length}`" />
            <p v-if="s.text !== null" class="sr-only">{{ s.text || 'Esta página é uma imagem, sem texto para o leitor de tela.' }}</p>
            <div v-if="s.near && !s.drawn && !s.broken" class="absolute inset-0 flex items-start justify-center py-16"><UiSpinner class="sticky top-1/2" decorative /></div>
            <slot name="overlay" :page="i + 1" :width="s.w" :height="s.h" :scale="scaleOf(s)" />
            <div v-if="s.broken" class="absolute inset-0 flex items-start justify-center p-4">
                <div class="sticky top-20 z-10 flex max-w-sm flex-col items-center ods-panel px-6 py-5 text-center" role="alert" data-problem>
                    <p class="font-medium">Esta página não apareceu por inteiro.</p>
                    <p class="mt-1 text-sm text-on-surface-variant">Confira a sua conexão e tente de novo. Se continuar assim, fale com quem enviou.</p>
                    <UiButton variant="secondary" class="mt-4" @click="load"><RotateCcw :size="18" />Tentar de novo</UiButton>
                </div>
            </div>
        </div>
    </div>
</template>
