<script setup lang="ts">
import { nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import UiCount from './UiCount.vue';

/**
 * Abas (role tab) com o mesmo desenho do UiPageTabs (as abas do Firebase: 40 px, a ativa no primary com o indicador de
 * 3 px, divisória embaixo), para trocar o conteúdo sem mudar de endereço: janela, menu do sino, painel de ajuda e a
 * adoção da assinatura; o v-model é a chave da aba ativa e `count` vai num contador pequeno ao lado. Sem espaço
 * (celular), a linha rola de lado: a aba ativa entra na tela ao abrir e a borda direita esmaece enquanto houver abas
 * escondidas. Teclado: só a aba ativa entra no Tab; ← → Home End mudam de aba. `label` (obrigatório): o nome do grupo de
 * abas para o leitor de tela ("Seções do envelope").
 */
defineProps<{ tabs: { key: string; label: string; count?: number }[]; label: string }>();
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
function onKey(e: KeyboardEvent, tabs: { key: string }[], index: number) {
    const last = tabs.length - 1;
    const keys: Record<string, number> = { ArrowRight: index === last ? 0 : index + 1, ArrowLeft: index === 0 ? last : index - 1, Home: 0, End: last };
    const next = keys[e.key];
    if (next === undefined) return;
    e.preventDefault();
    model.value = tabs[next].key;
    nextTick(() => list.value?.querySelector<HTMLElement>('[aria-selected="true"]')?.focus());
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
        :aria-label="label"
        class="ods-section-tabs scrollbar-none"
        :class="{ '[mask-image:linear-gradient(to_right,black_85%,transparent)]': more }"
        @scroll.passive="update"
    >
        <button
            v-for="(t, i) in tabs"
            :key="t.key"
            role="tab"
            type="button"
            :aria-selected="model === t.key"
            :tabindex="model === t.key || (!tabs.some((x) => x.key === model) && i === 0) ? 0 : -1"
            class="ods-section-tab"
            @click="model = t.key"
            @keydown="onKey($event, tabs, i)"
        >
            {{ t.label }}<UiCount v-if="t.count !== undefined" :value="t.count" tone="neutral" />
        </button>
    </div>
</template>
