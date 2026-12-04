<script setup lang="ts">
import { computed, nextTick, ref, useId, watch } from 'vue';
import { ChevronLeft, ChevronRight } from '@/icons';
import UiSelect from './UiSelect.vue';

/**
 * Paginação das listas (no pé do UiDataTable), como nas tabelas do Firebase, tudo à direita: "Itens por página" (com
 * `perPageOptions`; o rótulo ligado ao seletor por um id único, para duas listas na mesma página), "1–25 de 120" e os
 * botões de ícone ‹ › (`chevron_left`/`chevron_right`). Sem `per_page`, mostra "Página 2 de 5". Some quando não há itens.
 * Emite `page` e `perPage`. Teclado: ao chegar à primeira ou à última página, o botão usado fica desabilitado e o foco
 * passa ao outro (sem isso, caía no início da página).
 */
const props = defineProps<{ meta: { current_page: number; last_page: number; total: number; per_page?: number; from?: number | null; to?: number | null }; perPageOptions?: number[] }>();
const emit = defineEmits<{ page: [n: number]; perPage: [n: number] }>();
const uid = useId();
const prev = ref<HTMLButtonElement | null>(null);
const next = ref<HTMLButtonElement | null>(null);
const number = (n: number) => n.toLocaleString('pt-BR');
/** "1–25 de 120" (o intervalo da página e o total) ou, sem o tamanho da página, "Página 2 de 5". */
const range = computed(() => {
    const m = props.meta;
    if (!m.per_page) return `Página ${number(m.current_page)} de ${number(m.last_page)}`;
    const from = m.from ?? (m.current_page - 1) * m.per_page + 1;
    const to = m.to ?? Math.min(m.current_page * m.per_page, m.total);
    return `${number(from)}–${number(to)} de ${number(m.total)}`;
});
/** O botão usado pelo teclado (o foco estava nele), até a página nova chegar. */
let used: 'prev' | 'next' | null = null;
function go(to: 'prev' | 'next') {
    used = document.activeElement === (to === 'prev' ? prev.value : next.value) ? to : null;
    emit('page', props.meta.current_page + (to === 'prev' ? -1 : 1));
}
watch(
    () => props.meta.current_page,
    async () => {
        const was = used;
        used = null;
        if (!was) return;
        await nextTick();
        const [button, other] = was === 'prev' ? [prev.value, next.value] : [next.value, prev.value];
        if (button?.disabled && (document.activeElement === document.body || document.activeElement === button)) other?.focus();
    },
);
</script>

<template>
    <nav v-if="meta.total > 0" class="ods-pager" aria-label="Paginação">
        <div v-if="perPageOptions && meta.per_page" class="ods-page-size">
            <span :id="uid">Itens por página</span>
            <UiSelect class="w-20" size="sm" :aria-labelledby="uid" :model-value="meta.per_page" :options="perPageOptions.map((n) => ({ value: n, label: String(n) }))" @update:model-value="(v) => emit('perPage', Number(v))" />
        </div>
        <span class="ods-page-total">{{ range }}</span>
        <div class="ods-page-navigation">
            <button ref="prev" v-tooltip="'Página anterior'" type="button" class="ods-hit" aria-label="Página anterior" :disabled="meta.current_page <= 1" @click="go('prev')">
                <ChevronLeft :size="24" />
            </button>
            <button ref="next" v-tooltip="'Próxima página'" type="button" class="ods-hit" aria-label="Próxima página" :disabled="meta.current_page >= meta.last_page" @click="go('next')">
                <ChevronRight :size="24" />
            </button>
        </div>
    </nav>
</template>
