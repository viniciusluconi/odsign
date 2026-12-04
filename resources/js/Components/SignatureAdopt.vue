<script setup lang="ts">
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import { Eraser, Upload } from '@/icons';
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
    /** Formas permitidas; só ['draw'] = assinatura manuscrita (desenhada na tela, sem estilo pronto nem imagem). */
    modes?: Mode[];
}>();
const allowed = computed<Mode[]>(() => (props.modes?.length ? props.modes : ['style', 'draw', 'upload']));
const drawOnly = computed(() => allowed.value.length === 1 && allowed.value[0] === 'draw');
const fullName = ref(props.name);
const ini = ref(props.initials || makeInitials(props.name));
const tab = ref<Mode>(allowed.value.includes(props.preferred?.type as Mode) ? (props.preferred!.type as Mode) : allowed.value[0]);
// Manuscrita: as iniciais (usadas só em campos de envelopes antigos) acompanham o nome.
watch(fullName, (n) => drawOnly.value && (ini.value = makeInitials(n) || ini.value));
const font = ref(props.preferred?.font ?? SIGNATURE_FONTS[0].key);
const canvas = ref<HTMLCanvasElement | null>(null);
const drawn = ref(false);
const uploaded = ref<string | null>(null);
const error = ref<string | null>(null);
let drawing = false;
let lastPt: { x: number; y: number } | null = null;

function setupCanvas() {
    const c = canvas.value;
    if (!c) return;
    const ratio = window.devicePixelRatio || 1;
    c.width = c.clientWidth * ratio;
    c.height = c.clientHeight * ratio;
    const ctx = c.getContext('2d')!;
    ctx.scale(ratio, ratio);
    ctx.lineWidth = 2.6;
    ctx.lineCap = 'round';
    ctx.lineJoin = 'round';
    // O canvas não lê as variáveis do CSS: o nanquim vem do espelho dos tokens.
    ctx.strokeStyle = tokens.color.palette.nanquim;
    drawn.value = false;
}
function pt(e: PointerEvent) {
    const r = canvas.value!.getBoundingClientRect();
    return { x: e.clientX - r.left, y: e.clientY - r.top };
}
function down(e: PointerEvent) {
    drawing = true;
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
watch(tab, async (t) => {
    error.value = null;
    if (t === 'draw') {
        await nextTick();
        setupCanvas();
    }
});
onMounted(() => tab.value === 'draw' && setupCanvas());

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

/** Gera as imagens finais. Retorna null se faltar algo. */
async function produce(): Promise<AdoptedSignature | null> {
    error.value = null;
    if (!fullName.value.trim() || !ini.value.trim()) {
        error.value = 'Informe nome completo e iniciais.';
        return null;
    }
    const initialsImg = await textToPng(ini.value.trim(), font.value);
    if (tab.value === 'style') {
        return { type: 'style', full_name: fullName.value.trim(), initials: ini.value.trim(), signature: await textToPng(fullName.value.trim(), font.value), initials_image: initialsImg, font: font.value };
    }
    if (tab.value === 'draw') {
        const img = canvas.value && drawn.value ? trim(canvas.value) : '';
        if (!img) {
            error.value = 'Desenhe sua assinatura no quadro.';
            return null;
        }
        return { type: 'draw', full_name: fullName.value.trim(), initials: ini.value.trim(), signature: img, initials_image: initialsImg, font: null };
    }
    if (!uploaded.value) {
        error.value = 'Escolha uma imagem da sua assinatura.';
        return null;
    }
    return { type: 'upload', full_name: fullName.value.trim(), initials: ini.value.trim(), signature: uploaded.value, initials_image: initialsImg, font: null };
}
defineExpose({ produce });
</script>

<template>
    <div>
        <p class="mb-4 text-sm">{{ drawOnly ? 'Confirme seu nome e desenhe sua assinatura no quadro.' : 'Confirme seu nome, iniciais e assinatura.' }}</p>
        <div class="grid gap-4" :class="{ 'sm:grid-cols-[1fr_140px]': !drawOnly }">
            <UiInput id="sig-name" v-model="fullName" label="Nome completo" required maxlength="150" />
            <UiInput v-if="!drawOnly" id="sig-initials" v-model="ini" label="Iniciais" required maxlength="10" />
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
                <label v-for="f in SIGNATURE_FONTS" :key="f.key" class="flex items-center gap-3 rounded-lg border px-3 py-2 sm:gap-4 sm:px-4" :class="font === f.key ? 'border-primary bg-primary-container' : 'border-outline-variant hover:border-outline'">
                    <input v-model="font" type="radio" name="sig-font" :value="f.key" class="shrink-0 accent-accent-600" />
                    <span class="min-w-0 border-t-[1.5px] border-l-[1.5px] border-nanquim pt-1 pl-3"
                        ><span class="block text-xs font-semibold text-on-surface-variant">Assinado eletronicamente</span
                        ><span :class="f.cls" class="block text-2xl leading-tight break-words sm:text-3xl">{{ fullName || 'Seu nome' }}</span></span
                    >
                    <span :class="f.cls" class="ml-auto shrink-0 text-2xl">{{ ini }}</span>
                </label>
            </div>
            <div v-else-if="tab === 'draw'">
                <div class="relative overflow-hidden rounded-md border border-outline bg-branco">
                    <canvas ref="canvas" class="w-full touch-none" :class="drawOnly ? 'h-56' : 'h-48'" aria-label="Desenhe sua assinatura" @pointerdown="down" @pointermove="move" @pointerup="up" @pointerleave="up" />
                    <span class="pointer-events-none absolute inset-x-8 bottom-10 border-b border-dashed border-outline" aria-hidden="true" />
                    <UiButton variant="ghost" size="sm" class="absolute top-1 right-1" @click="setupCanvas"><Eraser :size="18" />Limpar</UiButton>
                </div>
                <p class="ods-help mt-1">Use o mouse, o dedo ou uma caneta.</p>
            </div>
            <div v-else>
                <label class="relative flex h-48 flex-col items-center justify-center gap-2 rounded-lg border-2 border-dashed border-outline bg-surface-container-low text-sm transition-colors hover:border-primary hover:bg-primary-container">
                    <img v-if="uploaded" :src="uploaded" alt="Pré-visualização da assinatura" class="max-h-32" />
                    <template v-else><Upload :size="24" />Carregar a sua assinatura<span class="text-xs text-on-surface-variant">GIF, JPG, PNG ou BMP · até 3 MB</span></template>
                    <input type="file" class="sr-only" accept="image/png,image/jpeg,image/gif,image/bmp" @change="onFile" />
                </label>
            </div>
        </div>
        <p v-if="error" class="ods-error" role="alert">{{ error }}</p>
    </div>
</template>
