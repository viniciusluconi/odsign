<script setup lang="ts">
import { computed, ref } from 'vue';
import { isLeaf, terminals, type Pane, type Split } from '@/lib/cli/layout';
import { useCli } from '@/lib/cli/workspace';
import CliPane from './CliPane.vue';

/** Os painéis de uma aba: um terminal ou uma divisão, com a divisória que se arrasta (ou anda com as setas) entre dois itens. */
defineOptions({ name: 'CliLayout' });
const props = defineProps<{ pane: Pane }>();
const cli = useCli();
const box = ref<HTMLElement>();
const split = computed(() => props.pane as Split);
const row = computed(() => split.value.direction === 'row');
const tracks = computed(() => split.value.sizes.map((size) => `minmax(0, ${size * 100}fr)`).join(' var(--cli-divider) '));
/** Menor painel, em px. */
const LEAST = 96;

const length = () => (row.value ? box.value!.clientWidth : box.value!.clientHeight);
const set = (index: number, part: number) => cli.resizeSplit(split.value, index, part, LEAST / length());

function pull(e: PointerEvent, index: number) {
    const handle = e.currentTarget as HTMLElement;
    const from = row.value ? e.clientX : e.clientY;
    const start = split.value.sizes[index];
    const total = length();
    const move = (m: PointerEvent) => set(index, start + ((row.value ? m.clientX : m.clientY) - from) / total);
    handle.setPointerCapture(e.pointerId);
    handle.addEventListener('pointermove', move);
    handle.addEventListener('lostpointercapture', () => handle.removeEventListener('pointermove', move), { once: true });
}
function onKey(e: KeyboardEvent, index: number) {
    const step = { [row.value ? 'ArrowLeft' : 'ArrowUp']: -0.05, [row.value ? 'ArrowRight' : 'ArrowDown']: 0.05 }[e.key];
    if (!step) return;
    e.preventDefault();
    set(index, split.value.sizes[index] + step);
}
const even = (index: number) => set(index, (split.value.sizes[index] + split.value.sizes[index + 1]) / 2);
const share = (index: number) => Math.round((100 * split.value.sizes[index]) / (split.value.sizes[index] + split.value.sizes[index + 1]));
</script>

<template>
    <CliPane v-if="isLeaf(pane)" :id="pane.id" :key="pane.id" />
    <div v-else ref="box" class="ods-cli-split" :style="{ [row ? 'gridTemplateColumns' : 'gridTemplateRows']: tracks }">
        <template v-for="(item, i) in pane.items" :key="terminals(item)[0]">
            <div
                v-if="i"
                role="separator"
                tabindex="0"
                class="ods-cli-divider"
                :data-row="row || undefined"
                :aria-orientation="row ? 'vertical' : 'horizontal'"
                aria-label="Divisória dos painéis"
                aria-valuemin="0"
                aria-valuemax="100"
                :aria-valuenow="share(i - 1)"
                @pointerdown.prevent="pull($event, i - 1)"
                @dblclick="even(i - 1)"
                @keydown="onKey($event, i - 1)"
            />
            <CliLayout :pane="item" />
        </template>
    </div>
</template>
