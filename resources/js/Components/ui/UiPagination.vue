<script setup lang="ts">
import { useId } from 'vue';
import { ChevronLeft, ChevronRight } from '@/icons';
import UiSelect from './UiSelect.vue';

/**
 * Paginação das listas (no topo do UiDataTable): "itens por página" à esquerda (com `perPageOptions`; o rótulo ligado ao
 * seletor por um id único, para duas listas na mesma página), Anterior · página / total · Próxima no meio e o total à
 * direita; no celular, a navegação desce para uma linha própria. Some quando não há itens. Emite `page` e `perPage`.
 */
defineProps<{ meta: { current_page: number; last_page: number; total: number; per_page?: number }; perPageOptions?: number[] }>();
const emit = defineEmits<{ page: [n: number]; perPage: [n: number] }>();
const uid = useId();
</script>

<template>
    <nav v-if="meta.total > 0" class="ods-pager" aria-label="Paginação">
        <div v-if="perPageOptions && meta.per_page" class="ods-page-size">
            <UiSelect class="w-16" size="sm" :aria-labelledby="uid" :model-value="meta.per_page" :options="perPageOptions.map((n) => ({ value: n, label: String(n) }))" @update:model-value="(v) => emit('perPage', Number(v))" />
            <span :id="uid">itens por página</span>
        </div>
        <div class="ods-page-navigation">
            <button type="button" aria-label="Página anterior" :disabled="meta.current_page <= 1" @click="emit('page', meta.current_page - 1)">
                <ChevronLeft :size="16" /><span>Anterior</span>
            </button>
            <span aria-current="page" class="ods-page-number"><span class="sr-only">Página </span>{{ meta.current_page }}</span><span class="ods-page-denominator"><span aria-hidden="true">/ </span><span class="sr-only">de </span>{{ meta.last_page }}</span>
            <button type="button" aria-label="Próxima página" :disabled="meta.current_page >= meta.last_page" @click="emit('page', meta.current_page + 1)">
                <span>Próxima</span><ChevronRight :size="16" />
            </button>
        </div>
        <span class="ods-page-total">Total de {{ meta.total.toLocaleString('pt-BR') }} {{ meta.total === 1 ? 'item' : 'itens' }}</span>
    </nav>
</template>
