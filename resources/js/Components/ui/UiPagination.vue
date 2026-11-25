<script setup lang="ts">
import { nextTick, ref, useId, watch } from 'vue';
import { ChevronLeft, ChevronRight } from '@/icons';
import UiSelect from './UiSelect.vue';

/**
 * Paginação das listas (no topo do UiDataTable): "itens por página" à esquerda (com `perPageOptions`; o rótulo ligado ao
 * seletor por um id único, para duas listas na mesma página), Anterior · página / total · Próxima no meio e o total à
 * direita; no celular, a navegação desce para uma linha própria. Some quando não há itens. Emite `page` e `perPage`.
 * Teclado: ao chegar à primeira ou à última página, o botão usado fica desabilitado e o foco passa ao outro (sem isso,
 * caía no início da página).
 */
const props = defineProps<{ meta: { current_page: number; last_page: number; total: number; per_page?: number }; perPageOptions?: number[] }>();
const emit = defineEmits<{ page: [n: number]; perPage: [n: number] }>();
const uid = useId();
const prev = ref<HTMLButtonElement | null>(null);
const next = ref<HTMLButtonElement | null>(null);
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
            <UiSelect class="w-16" size="sm" :aria-labelledby="uid" :model-value="meta.per_page" :options="perPageOptions.map((n) => ({ value: n, label: String(n) }))" @update:model-value="(v) => emit('perPage', Number(v))" />
            <span :id="uid">itens por página</span>
        </div>
        <div class="ods-page-navigation">
            <button ref="prev" type="button" aria-label="Página anterior" :disabled="meta.current_page <= 1" @click="go('prev')">
                <ChevronLeft :size="16" /><span>Anterior</span>
            </button>
            <span aria-current="page" class="ods-page-number"><span class="sr-only">Página </span>{{ meta.current_page }}</span><span class="ods-page-denominator"><span aria-hidden="true">/ </span><span class="sr-only">de </span>{{ meta.last_page }}</span>
            <button ref="next" type="button" aria-label="Próxima página" :disabled="meta.current_page >= meta.last_page" @click="go('next')">
                <span>Próxima</span><ChevronRight :size="16" />
            </button>
        </div>
        <span class="ods-page-total">Total de {{ meta.total.toLocaleString('pt-BR') }} {{ meta.total === 1 ? 'item' : 'itens' }}</span>
    </nav>
</template>
