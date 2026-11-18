<script setup lang="ts">
import UiPagination from './UiPagination.vue';

/**
 * Área de tabela das listagens (mesmo visual de Envelopes): painel do kit, `table.ods-table` com rolagem horizontal
 * e paginação embaixo. O slot recebe a tabela e o estado vazio da página (UiEmptyState); com `meta`, mostra a paginação.
 * Na tabela: a célula principal encolhe (`w-full max-w-0`), as colunas secundárias somem no celular (`hidden
 * md:table-cell` no th e no td) e o essencial repete sob a primeira coluna (`md:hidden`); o ⋮ da linha é o UiRowMenu.
 */
const props = defineProps<{ meta?: { current_page: number; last_page: number; total: number; per_page?: number } | null; perPageOptions?: number[] }>();
const emit = defineEmits<{ page: [n: number]; perPage: [n: number] }>();
</script>

<template>
    <div class="ods-panel mt-4">
        <!-- relative: elementos com posição absoluta (rótulos sr-only) ficam dentro da rolagem e não alargam a página. -->
        <div class="relative overflow-x-auto rounded-lg"><slot /></div>
        <UiPagination v-if="props.meta" class="rounded-b-lg border-t border-linha-tabela px-3 sm:px-4" :meta="props.meta" :per-page-options="perPageOptions" @page="(n) => emit('page', n)" @per-page="(n) => emit('perPage', n)" />
    </div>
</template>
