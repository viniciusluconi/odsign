<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { Eraser, UploadFilled } from '@/icons';
import UiButton from './ui/UiButton.vue';
import UiInput from './ui/UiInput.vue';
import UiTabs from './ui/UiTabs.vue';
import { SIGNATURE_FONTS, fileToPng, textToPng, trim } from '@/lib/signature';
import { initials as makeInitials } from '@/lib/format';
import tokens from '@/tokens.json';

export interface AdoptedSignature {
    type: 'style' | 'draw' | 'upload';
    full_name: string;
    initials: string;
    signature: string;
    initials_image: string | null;
    font: string | null;
}

type Mode = 'style' | 'draw' | 'upload';
const props = defineProps<{
    name: string;
    initials?: string;
    preferred?: { type: string; font: string | null } | null;
    /** Formas permitidas; só ['draw'] = assinatura na tela (desenhada, sem estilo pronto nem imagem). */
    modes?: Mode[];
    /** Desenho que a pessoa já tinha feito, noutra visita: aparece no quadro, para usar ou desenhar de novo. */
    saved?: string | null;
    /** O documento tem campo Rubricar: com o desenho, vai também a imagem das iniciais, na letra da assinatura. */
    withInitials?: boolean;
}>();
const allowed = computed<Mode[]>(() => (props.modes?.length ? props.modes : ['style', 'draw', 'upload']));
/** Assinatura na tela: o nome é o que o remetente informou, e o documento sai com ele; aqui, só para conferir. */
const drawOnly = computed(() => allowed.value.length === 1 && allowed.value[0] === 'draw');
const fullName = ref(props.name);
const ini = ref(props.initials || makeInitials(props.name));
const tab = ref<Mode>(allowed.value.includes(props.preferred?.type as Mode) ? (props.preferred!.type as Mode) : allowed.value[0]);
const font = ref(props.preferred?.font ?? SIGNATURE_FONTS[0].key);
const canvas = ref<HTMLCanvasElement | null>(null);
const drawn = ref(false);
const kept = ref(!!props.saved);
const uploaded = ref<string | null>(null);
const error = ref<string | null>(null);
let drawing = false;
let lastPt: { x: number; y: number } | null = null;

/**
 * O quadro acompanha a janela: muita gente deita o celular para assinar. O que já foi desenhado fica, menor se não couber, e
 * o traço continua embaixo do dedo.
 */
function fit() {
    const c = canvas.value;
    const ratio = window.devicePixelRatio || 1;
    const width = Math.round((c?.clientWidth ?? 0) * ratio);
    const height = Math.round((c?.clientHeight ?? 0) * ratio);
    if (!c || !width || !height || (c.width === width && c.height === height)) return;
    const before = document.createElement('canvas');
    before.width = c.width;
    before.height = c.height;
    before.getContext('2d')!.drawImage(c, 0, 0);
    c.width = width;
    c.height = height;
    const ctx = c.getContext('2d')!;
    if (drawn.value) {
        const k = Math.min(1, width / before.width, height / before.height);
        ctx.drawImage(before, 0, 0, before.width * k, before.height * k);
    }
    ctx.scale(ratio, ratio);
    ctx.lineWidth = 2.6;
    ctx.lineCap = 'round';
    ctx.lineJoin = 'round';
    // O canvas não lê as variáveis do CSS: o nanquim vem do espelho dos tokens.
    ctx.strokeStyle = tokens.color.palette.nanquim;
}
const resizer = new ResizeObserver(fit);
watch(canvas, (c) => {
    resizer.disconnect();
    drawn.value = false;
    if (c) resizer.observe(c);
});
onBeforeUnmount(() => resizer.disconnect());
function clear() {
    const c = canvas.value!;
    c.getContext('2d')!.clearRect(0, 0, c.width, c.height);
    drawn.value = false;
}
function pt(e: PointerEvent) {
    const r = canvas.value!.getBoundingClientRect();
    return { x: e.clientX - r.left, y: e.clientY - r.top };
}
function down(e: PointerEvent) {
    drawing = true;
    error.value = null;
    lastPt = pt(e);
    canvas.value!.setPointerCapture(e.pointerId);
}
function move(e: PointerEvent) {
    if (!drawing || !lastPt) return;
    const p = pt(e);
    const ctx = canvas.value!.getContext('2d')!;
    ctx.beginPath();
    ctx.moveTo(lastPt.x, lastPt.y);
    const mid = { x: (lastPt.x + p.x) / 2, y: (lastPt.y + p.y) / 2 };
    ctx.quadraticCurveTo(lastPt.x, lastPt.y, mid.x, mid.y);
    ctx.lineTo(p.x, p.y);
    ctx.stroke();
    lastPt = p;
    drawn.value = true;
}
function up() {
    drawing = false;
    lastPt = null;
}
watch(tab, () => (error.value = null));

async function onFile(e: Event) {
    const f = (e.target as HTMLInputElement).files?.[0];
    if (!f) return;
    try {
        uploaded.value = await fileToPng(f);
        error.value = null;
    } catch (err) {
        error.value = (err as Error).message;
    }
}

/** Gera as imagens finais. Retorna null se faltar algo (o motivo aparece embaixo do quadro). */
async function produce(): Promise<AdoptedSignature | null> {
    error.value = null;
    try {
        const full_name = fullName.value.trim();
        const initials = ini.value.trim();
        if (!full_name || !initials) throw new Error('Informe nome completo e iniciais.');
        const image = tab.value === 'draw' ? (canvas.value && drawn.value ? trim(canvas.value) : '') : tab.value === 'upload' ? uploaded.value : await textToPng(full_name, font.value);
        if (!image) throw new Error(tab.value === 'draw' ? 'Desenhe sua assinatura no quadro.' : 'Escolha uma imagem da sua assinatura.');
        const initials_image = drawOnly.value && !props.withInitials ? null : await textToPng(initials, font.value);
        return { type: tab.value, full_name, initials, signature: image, initials_image, font: tab.value === 'style' ? font.value : null };
    } catch (e) {
        error.value = (e as Error).message;
        return null;
    }
}
defineExpose({ produce, kept });
</script>

<template>
    <div>
        <p class="mb-4 text-sm">{{ kept ? 'Esta é a assinatura que você já desenhou. Use-a ou desenhe de novo.' : drawOnly ? 'Confira seu nome e desenhe sua assinatura no quadro.' : 'Confirme seu nome, iniciais e assinatura.' }}</p>
        <p v-if="drawOnly" class="text-sm text-on-surface-variant">No documento, seu nome sai como <b class="font-medium break-words text-on-surface">{{ name }}</b>. Se estiver errado, peça a quem enviou para corrigir.</p>
        <div v-else-if="!kept" class="grid gap-x-4 gap-y-6 sm:grid-cols-[1fr_140px]">
            <UiInput id="sig-name" v-model="fullName" label="Nome completo" required maxlength="150" />
            <UiInput id="sig-initials" v-model="ini" label="Iniciais" required maxlength="10" />
        </div>
        <UiTabs
            v-if="allowed.length > 1"
            v-model="tab"
            class="mt-6"
            label="Como fazer a assinatura"
            :tabs="[
                { key: 'style', label: 'Selecionar estilo' },
                { key: 'draw', label: 'Desenhar' },
                { key: 'upload', label: 'Carregar' },
            ].filter((t) => allowed.includes(t.key as Mode))"
        />
        <div class="mt-4 min-h-[180px]">
            <div v-if="tab === 'style'" class="grid gap-2" role="radiogroup" aria-label="Estilo da assinatura">
                <!-- Celular: nome longo quebra a linha em vez de alargar a janela; as iniciais ficam à direita. -->
                <label v-for="f in SIGNATURE_FONTS" :key="f.key" class="ods-choice-card flex items-center gap-3 sm:gap-4">
                    <input v-model="font" type="radio" name="sig-font" :value="f.key" class="ods-radio-input" />
                    <span class="min-w-0 border-t-[1.5px] border-l-[1.5px] border-on-surface pt-1 pl-3"
                        ><span class="block text-xs font-semibold text-on-surface-variant">Assinado eletronicamente</span
                        ><span :class="f.cls" class="block text-2xl leading-tight break-words sm:text-3xl">{{ fullName || 'Seu nome' }}</span></span
                    >
                    <span :class="f.cls" class="ml-auto shrink-0 text-2xl">{{ ini }}</span>
                </label>
            </div>
            <div v-else-if="kept" class="relative flex h-56 items-center justify-center overflow-hidden rounded-md border border-outline bg-branco p-8">
                <img :src="saved!" alt="Sua assinatura" class="max-h-full max-w-full object-contain" />
                <UiButton variant="ghost" size="sm" class="absolute top-1 right-1" @click="kept = false"><Eraser :size="18" />Desenhar de novo</UiButton>
            </div>
            <div v-else-if="tab === 'draw'">
                <div class="relative overflow-hidden rounded-md border border-outline bg-branco">
                    <canvas ref="canvas" class="w-full touch-none" :class="drawOnly ? 'h-56' : 'h-48'" aria-label="Desenhe sua assinatura" @pointerdown="down" @pointermove="move" @pointerup="up" @pointerleave="up" />
                    <span class="pointer-events-none absolute inset-x-8 bottom-10 border-b border-dashed border-outline" aria-hidden="true" />
                    <UiButton variant="ghost" size="sm" class="absolute top-1 right-1" @click="clear"><Eraser :size="18" />Limpar</UiButton>
                </div>
                <p class="ods-help mt-1">Use o mouse, o dedo ou uma caneta.</p>
            </div>
            <div v-else>
                <label class="ods-dropzone ods-dropzone--center relative h-48">
                    <img v-if="uploaded" :src="uploaded" alt="Pré-visualização da assinatura" class="max-h-32" />
                    <template v-else>
                        <span class="ods-dropzone-icon"><UploadFilled :size="24" aria-hidden="true" /></span>
                        <span><span class="ods-dropzone-title">Carregar a sua assinatura</span><span class="ods-dropzone-detail">GIF, JPG, PNG ou BMP · até 3 MB</span></span>
                    </template>
                    <input type="file" class="sr-only" accept="image/png,image/jpeg,image/gif,image/bmp" @change="onFile" />
                </label>
            </div>
        </div>
        <p v-if="error" class="ods-error" role="alert">{{ error }}</p>
    </div>
</template>
