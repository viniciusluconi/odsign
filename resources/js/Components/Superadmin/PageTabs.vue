<script setup lang="ts">
import { nextTick, onBeforeUnmount, onMounted, ref, watch, type Component } from 'vue';
import { Link } from '@inertiajs/vue3';
import { TONE_DOT } from '@/lib/tones';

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
 * Abas de seção das páginas do Superadmin: ícone, rótulo, contador ou bolinha de situação. Sem espaço (celular), a
 * linha rola de lado: a aba ativa entra na tela ao abrir e a borda direita esmaece enquanto houver abas escondidas.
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
    <nav
        ref="nav"
        class="scrollbar-none relative mb-5 flex gap-6 overflow-x-auto border-b border-ink-100"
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
            class="-mb-px flex shrink-0 items-center gap-2 border-b-3 px-1 pb-3 text-sm font-medium whitespace-nowrap transition-colors"
            :class="model === t.key ? 'border-brand-900 text-ink-900' : 'border-transparent text-ink-700 hover:text-ink-900'"
            :aria-current="model === t.key ? 'page' : undefined"
            @click="!t.href && (model = t.key)"
        >
            <component :is="t.icon" v-if="t.icon" :size="18" class="shrink-0" />{{ t.label }}
            <span v-if="t.count !== undefined" class="rounded-full bg-ink-050 px-2 py-0.5 text-xs tabular-nums">{{ t.count }}</span>
            <template v-if="t.tone"><span class="h-2 w-2 rounded-full" :class="TONE_DOT[t.tone]" aria-hidden="true" /><span class="sr-only">({{ t.toneLabel ?? TONE_LABEL[t.tone] }})</span></template>
        </component>
    </nav>
</template>
