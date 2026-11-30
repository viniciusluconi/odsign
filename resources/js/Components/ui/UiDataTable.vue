<script setup lang="ts">
import UiPagination from './UiPagination.vue';

/**
 * Painel das tabelas das listagens (app e Superadmin): a paginação em cima (`meta` do Laravel, com o "itens por página"
 * quando há `perPageOptions`) e, no slot, a `<table class="ods-table">`, que rola de lado dentro do painel. Logo depois
 * de um UiPageTabs, de um UiFilterBar ou de um UiBulkBar, eles viram um painel só (workspace.css); lista que não é
 * tabela vai no UiListPanel. Na tabela: a célula principal
 * encolhe, as secundárias com `hidden md:table-cell` e o essencial repetido sob a primeira coluna no celular; ordenação
 * pelo UiSortHeader e o ⋮ da linha pelo UiRowMenu. Sem linhas, mostre o UiEmptyState no lugar dele.
 */
const props = defineProps<{ meta?: { current_page: number; last_page: number; total: number; per_page?: number } | null; perPageOptions?: number[] }>();
const emit = defineEmits<{ page: [n: number]; perPage: [n: number] }>();
</script>

<template>
    <div class="ods-panel ods-list-panel ods-data-table">
        <UiPagination v-if="props.meta" :meta="props.meta" :per-page-options="perPageOptions" @page="(n) => emit('page', n)" @per-page="(n) => emit('perPage', n)" />
        <div class="ods-table-scroll relative overflow-x-auto"><slot /></div>
    </div>
</template>
