<script setup lang="ts">
import UiPagination from './UiPagination.vue';
import UiTableScroll from './UiTableScroll.vue';

/**
 * Cartão das tabelas das listagens (app e Superadmin), a tabela do Firebase: o cartão contornado de raio 12, a
 * `<table class="ods-table">` no slot, que rola de lado dentro dele (UiTableScroll), e a paginação no pé, à direita (`meta` do Laravel,
 * com o "Itens por página" quando há `perPageOptions`). Logo depois de um UiFilterBar, a barra de filtros vira o topo
 * do mesmo cartão (components.css); lista que não é tabela vai no UiListPanel. Na tabela: a célula principal encolhe, as
 * secundárias com `hidden md:table-cell` e o essencial repetido sob a primeira coluna no celular; ordenação pelo
 * UiSortHeader, o ⋮ da linha pelo UiRowMenu e a linha escolhida com `data-selected="true"`. Sem linhas, mostre o
 * UiEmptyState no lugar dele.
 */
const props = defineProps<{ meta?: { current_page: number; last_page: number; total: number; per_page?: number; from?: number | null; to?: number | null } | null; perPageOptions?: number[] }>();
const emit = defineEmits<{ page: [n: number]; perPage: [n: number] }>();
</script>

<template>
    <div class="ods-panel ods-list-panel ods-data-table">
        <UiTableScroll><slot /></UiTableScroll>
        <UiPagination v-if="props.meta" :meta="props.meta" :per-page-options="perPageOptions" @page="(n) => emit('page', n)" @per-page="(n) => emit('perPage', n)" />
    </div>
</template>
