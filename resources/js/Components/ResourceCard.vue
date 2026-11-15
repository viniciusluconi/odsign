<script setup lang="ts">
import { computed, ref } from 'vue';
import { formatTime } from '@/lib/format';

/**
 * Card compacto de uso de recurso: valor atual à esquerda e minigráfico (área) do histórico
 * recente à direita. Padrão: percentual (escala 0–100, cor por limite). Com `format`, mostra
 * outra unidade (ex.: tráfego, "2,1 KB/s") e a escala acompanha o maior valor do histórico.
 */
const props = defineProps<{
    label: string;
    value: number | null;
    detail?: string;
    points: { t: number; v: number | null }[];
    format?: (v: number) => string;
}>();

const W = 120;
const H = 40;

const isPercent = computed(() => !props.format);
const fmt = (v: number) => (props.format ? props.format(v) : `${v.toLocaleString('pt-BR', { maximumFractionDigits: 1 })}%`);

/** Separa número e unidade para exibir a unidade menor ("12,3" + "%", "2,1" + "KB/s"). */
const display = computed(() => {
    if (props.value === null) return { num: '—', unit: '' };
    if (isPercent.value) return { num: props.value.toLocaleString('pt-BR', { maximumFractionDigits: 1 }), unit: '%' };
    const [num, ...unit] = fmt(props.value).split(' ');
    return { num, unit: unit.join(' ') };
});

const tone = computed(() => {
    const p = isPercent.value ? (props.value ?? 0) : 0;
    if (p >= 90) return { text: 'text-danger-600', stroke: 'var(--danger-600)', dot: 'bg-danger-600' };
    if (p >= 75) return { text: 'text-warning-600', stroke: 'var(--warning-600)', dot: 'bg-warning-600' };
    return { text: 'text-accent-600', stroke: 'var(--accent-600)', dot: 'bg-accent-600' };
});

const valid = computed(() => props.points.filter((p): p is { t: number; v: number } => p.v !== null));
const max = computed(() => (isPercent.value ? 100 : Math.max(1, ...valid.value.map((p) => p.v)) * 1.15));

const coords = computed(() => {
    const pts = valid.value;
    if (!pts.length) return [];
    const n = pts.length;
    // 2px de folga no topo e na base para a linha não encostar na borda do gráfico
    return pts.map((p, i) => ({ x: n === 1 ? W : (i / (n - 1)) * W, y: H - 2 - (Math.min(max.value, Math.max(0, p.v)) / max.value) * (H - 4), ...p }));
});

const line = computed(() => {
    const c = coords.value;
    if (!c.length) return '';
    const pts = c.length === 1 ? [{ ...c[0], x: 0 }, c[0]] : c;
    return pts.map((p, i) => `${i ? 'L' : 'M'}${p.x.toFixed(1)},${p.y.toFixed(1)}`).join(' ');
});
const area = computed(() => (line.value ? `${line.value} L${W},${H} L0,${H} Z` : ''));

const hover = ref<number | null>(null);
const hovered = computed(() => (hover.value === null ? null : coords.value[hover.value] ?? null));
// ponto marcado: o do mouse ou o mais recente (HTML por cima do SVG para não deformar com o viewBox esticado)
const marker = computed(() => hovered.value ?? coords.value[coords.value.length - 1] ?? null);
const gradId = `rc-${Math.random().toString(36).slice(2, 8)}`;

function onMove(e: PointerEvent) {
    const c = coords.value;
    if (c.length < 2) return;
    const rect = (e.currentTarget as SVGElement).getBoundingClientRect();
    const x = ((e.clientX - rect.left) / rect.width) * W;
    hover.value = Math.max(0, Math.min(c.length - 1, Math.round((x / W) * (c.length - 1))));
}

function time(t: number): string {
    return formatTime(t * 1000, true);
}
</script>

<template>
    <div class="@container rounded-lg border border-ink-100 bg-white px-4 py-3 sm:px-5 sm:py-4">
        <!-- Estreito (duas colunas no celular), o gráfico desce para baixo do valor e ocupa a largura toda. -->
        <div class="flex items-baseline justify-between gap-2">
            <p class="truncate text-sm text-ink-700">{{ label }}</p>
            <p v-if="hovered" class="shrink-0 text-xs text-ink-700 tabular-nums"><span class="font-medium text-ink-900">{{ fmt(hovered.v) }}</span><span class="hidden @[13rem]:inline"> · {{ time(hovered.t) }}</span></p>
        </div>
        <div class="mt-1 grid grid-cols-1 items-end gap-x-3 @[13rem]:grid-cols-[minmax(0,1fr)_auto]">
            <p class="truncate font-display text-2xl font-semibold tabular-nums @[16rem]:text-3xl" :class="tone.text">
                {{ display.num }}<span v-if="display.unit" class="ml-1 text-sm font-medium">{{ display.unit }}</span>
            </p>
            <div class="relative mt-1.5 h-8 w-full @[13rem]:mt-0 @[13rem]:h-9 @[13rem]:w-24 @[13rem]:self-end @[16rem]:row-span-2 @[16rem]:h-10 @[18rem]:w-32">
                <svg :viewBox="`0 0 ${W} ${H}`" preserveAspectRatio="none" class="h-full w-full overflow-visible" role="img" :aria-label="`Histórico de ${label}`" @pointermove="onMove" @pointerleave="hover = null">
                    <defs>
                        <linearGradient :id="gradId" x1="0" y1="0" x2="0" y2="1">
                            <stop offset="0%" :stop-color="tone.stroke" stop-opacity="0.18" />
                            <stop offset="100%" :stop-color="tone.stroke" stop-opacity="0" />
                        </linearGradient>
                    </defs>
                    <line x1="0" :x2="W" :y1="H" :y2="H" stroke="var(--ink-100)" vector-effect="non-scaling-stroke" />
                    <path v-if="area" :d="area" :fill="`url(#${gradId})`" />
                    <path v-if="line" :d="line" fill="none" :stroke="tone.stroke" stroke-width="1.75" stroke-linejoin="round" stroke-linecap="round" vector-effect="non-scaling-stroke" />
                    <line v-if="hovered" :x1="hovered.x" :x2="hovered.x" y1="0" :y2="H" stroke="var(--ink-300)" vector-effect="non-scaling-stroke" />
                </svg>
                <span
                    v-if="marker"
                    class="pointer-events-none absolute h-1.5 w-1.5 -translate-x-1/2 -translate-y-1/2 rounded-full ring-2 ring-white"
                    :class="tone.dot"
                    :style="{ left: `${(marker.x / W) * 100}%`, top: `${(marker.y / H) * 100}%` }"
                />
            </div>
            <p v-if="detail" class="mt-1 truncate text-xs text-ink-700 @[13rem]:col-span-2 @[13rem]:mt-0 @[16rem]:col-span-1" v-tooltip.truncated="detail">{{ detail }}</p>
        </div>
    </div>
</template>
