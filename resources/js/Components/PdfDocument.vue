<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref, shallowRef, watch, nextTick } from 'vue';
// Build "legacy" do pdf.js: a padrão (moderna) chama APIs recentes sem polyfill (Map.getOrInsertComputed,
// Math.sumPrecise...) e quebra no Safari/iOS antes mesmo de baixar o PDF. A legacy traz os polyfills.
import * as pdfjs from 'pdfjs-dist/legacy/build/pdf.mjs';
import workerUrl from 'pdfjs-dist/legacy/build/pdf.worker.min.mjs?url';
import UiSpinner from './ui/UiSpinner.vue';

pdfjs.GlobalWorkerOptions.workerSrc = workerUrl;

/**
 * Renderiza um PDF página a página em <canvas>. O slot "overlay" recebe { page, width, height, scale }
 * para posicionar campos em coordenadas PDF (pontos, origem no canto superior esquerdo) × escala.
 */
const props = withDefaults(defineProps<{ url: string; scale?: number; documentId: number }>(), { scale: 1.25 });
const emit = defineEmits<{ loaded: [sizes: { w: number; h: number }[]] }>();

const doc = shallowRef<pdfjs.PDFDocumentProxy | null>(null);
const sizes = ref<{ w: number; h: number }[]>([]);
const canvases = ref<HTMLCanvasElement[]>([]);
const error = ref<string | null>(null);
const loading = ref(true);
let renderSeq = 0;

async function load() {
    loading.value = true;
    error.value = null;
    try {
        const task = pdfjs.getDocument({ url: props.url, withCredentials: true });
        doc.value = await task.promise;
        const list: { w: number; h: number }[] = [];
        for (let i = 1; i <= doc.value.numPages; i++) {
            const p = await doc.value.getPage(i);
            const vp = p.getViewport({ scale: 1 });
            list.push({ w: vp.width, h: vp.height });
        }
        sizes.value = list;
        emit('loaded', list);
        await nextTick();
        await render();
    } catch (e) {
        error.value = 'Não foi possível abrir o documento.';
        console.error(e);
    } finally {
        loading.value = false;
    }
}

async function render() {
    if (!doc.value) return;
    const seq = ++renderSeq;
    const ratio = window.devicePixelRatio || 1;
    for (let i = 1; i <= doc.value.numPages; i++) {
        if (seq !== renderSeq) return;
        const page = await doc.value.getPage(i);
        const vp = page.getViewport({ scale: props.scale * ratio });
        const canvas = canvases.value[i - 1];
        if (!canvas) continue;
        canvas.width = vp.width;
        canvas.height = vp.height;
        await page.render({ canvas, viewport: vp }).promise;
    }
}

watch(() => props.scale, () => render());
watch(() => props.url, () => load());
onMounted(load);
onBeforeUnmount(() => void doc.value?.cleanup());
</script>

<template>
    <div class="flex flex-col items-center gap-6">
        <div v-if="loading" class="py-16"><UiSpinner size="lg" /></div>
        <p v-if="error" class="py-10 text-danger-600">{{ error }}</p>
        <div
            v-for="(s, i) in sizes"
            :key="i"
            class="relative bg-white shadow-[0_1px_4px_rgba(14,19,47,0.2)]"
            :style="{ width: `${s.w * scale}px`, height: `${s.h * scale}px` }"
            :data-page="i + 1"
            :data-document="documentId"
        >
            <canvas :ref="(el) => (canvases[i] = el as HTMLCanvasElement)" class="absolute inset-0 h-full w-full" />
            <slot name="overlay" :page="i + 1" :width="s.w" :height="s.h" :scale="scale" />
        </div>
    </div>
</template>
