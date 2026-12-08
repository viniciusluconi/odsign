<script setup lang="ts">
import { nextTick, onBeforeUnmount, onMounted, ref, watch, type Component } from 'vue';
import { Link } from '@inertiajs/vue3';
import { TONE_DOT } from '@/lib/tones';
import UiCount from './UiCount.vue';

export interface PageTab {
    key: string;
    label: string;
    icon?: Component;
    count?: number;
    /** Bolinha de situação ao lado do rótulo (success ligado ou pronto, danger/warning pede atenção, neutral desligado). */
    tone?: 'success' | 'danger' | 'warning' | 'neutral' | null;
    /** O que a bolinha diz, para o leitor de tela (padrão pela cor: "ligado", "precisa de atenção", "desligado"). */
    toneLabel?: string;
    /** Com href a aba vira link Inertia (rota própria); sem href, alterna o v-model. */
    href?: string;
}

/**
 * Abas de toda página do aplicativo e do Superadmin, as abas do Firebase: faixa com a divisória de 1 px embaixo, abas de
 * 40 px em 14/20 500, a ativa no primary com o indicador de 3 px em cima da divisória, na largura do texto; ícone de 20,
 * contador (selo pequeno) ou bolinha de situação ao lado do rótulo. Ficam no cabeçalho da página, sempre na linha toda do
 * conteúdo (nunca dentro de uma coluna), com a lista num cartão abaixo (UiDataTable, UiListPanel). O slot `end` fica à direita na linha das abas (uma contagem, um limite do plano).
 * Sem espaço (celular), a linha rola de lado: a aba ativa entra na tela ao abrir e a borda direita esmaece enquanto
 * houver abas escondidas.
 */
defineProps<{ tabs: PageTab[]; label: string }>();
const model = defineModel<string>();
const TONE_LABEL = { success: 'ligado', danger: 'precisa de atenção', warning: 'precisa de atenção', neutral: 'desligado' } as const;

const nav = ref<HTMLElement | null>(null);
const more = ref(false);
function update() {
    const el = nav.value;
    if (el) more.value = el.scrollLeft + el.clientWidth < el.scrollWidth - 4;
}
/** Rola só a linha das abas (nunca a página) até a aba ativa. */
function reveal() {
    const el = nav.value;
    const active = el?.querySelector<HTMLElement>('[aria-current="page"]');
    if (!el || !active) return;
    const left = active.offsetLeft;
    const right = left + active.offsetWidth;
    if (right > el.scrollLeft + el.clientWidth) el.scrollLeft = right - el.clientWidth + 24;
    else if (left < el.scrollLeft) el.scrollLeft = Math.max(0, left - 24);
}
const sync = () => {
    reveal();
    update();
};
onMounted(() => {
    sync();
    // A fonte do app chega depois do primeiro desenho e muda a largura das abas.
    document.fonts?.ready.then(sync);
    window.addEventListener('resize', update);
});
onBeforeUnmount(() => window.removeEventListener('resize', update));
watch(model, () => nextTick(sync));
</script>

<template>
    <nav
        ref="nav"
        class="ods-page-tabs scrollbar-none"
        :class="{ '[mask-image:linear-gradient(to_right,black_85%,transparent)]': more }"
        :aria-label="label"
        @scroll.passive="update"
    >
        <component
            :is="t.href ? Link : 'button'"
            v-for="t in tabs"
            :key="t.key"
            :href="t.href"
            :type="t.href ? undefined : 'button'"
            class="ods-page-tab"
            :aria-current="model === t.key ? 'page' : undefined"
            @click="!t.href && (model = t.key)"
        >
            <span v-if="t.icon" class="ods-tab-icon" aria-hidden="true"><component :is="t.icon" :size="20" /></span>{{ t.label }}
            <UiCount v-if="t.count !== undefined" :value="t.count" tone="neutral" />
            <template v-if="t.tone"><span class="ods-tab-dot" :class="TONE_DOT[t.tone]" aria-hidden="true" /><span class="sr-only">({{ t.toneLabel ?? TONE_LABEL[t.tone] }})</span></template>
        </component>
        <div v-if="$slots.end" class="ods-tabs-end"><slot name="end" /></div>
    </nav>
</template>
