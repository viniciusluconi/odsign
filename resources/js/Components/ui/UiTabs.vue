<script setup lang="ts">
import { nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';

/**
 * Abas da página (role tab). Sem espaço (celular), a linha rola de lado: a aba ativa entra na tela ao abrir e a borda
 * direita esmaece enquanto houver abas escondidas (como as abas do Superadmin, PageTabs).
 */
defineProps<{ tabs: { key: string; label: string; count?: number }[] }>();
const model = defineModel<string>();

const list = ref<HTMLElement | null>(null);
const more = ref(false);
function update() {
    const el = list.value;
    if (el) more.value = el.scrollLeft + el.clientWidth < el.scrollWidth - 4;
}
/** Rola só a linha das abas (nunca a página) até a aba ativa. */
function reveal() {
    const el = list.value;
    const active = el?.querySelector<HTMLElement>('[aria-selected="true"]');
    if (!el || !active) return;
    const left = active.offsetLeft;
    const right = left + active.offsetWidth;
    if (right > el.scrollLeft + el.clientWidth) el.scrollLeft = right - el.clientWidth + 24;
    else if (left < el.scrollLeft) el.scrollLeft = Math.max(0, left - 24);
}
onMounted(() => {
    reveal();
    update();
    window.addEventListener('resize', update);
});
onBeforeUnmount(() => window.removeEventListener('resize', update));
watch(model, () =>
    nextTick(() => {
        reveal();
        update();
    }),
);
</script>

<template>
    <div
        ref="list"
        role="tablist"
        class="scrollbar-none relative flex gap-6 overflow-x-auto border-b border-ink-100"
        :class="{ '[mask-image:linear-gradient(to_right,black_85%,transparent)]': more }"
        @scroll.passive="update"
    >
        <button
            v-for="t in tabs"
            :key="t.key"
            role="tab"
            type="button"
            :aria-selected="model === t.key"
            class="-mb-px shrink-0 border-b-3 px-1 pb-3 text-sm font-medium whitespace-nowrap transition-colors"
            :class="model === t.key ? 'border-brand-900 text-ink-900' : 'border-transparent text-ink-700 hover:text-ink-900'"
            @click="model = t.key"
        >
            {{ t.label }}<span v-if="t.count !== undefined"> ({{ t.count }})</span>
        </button>
    </div>
</template>
