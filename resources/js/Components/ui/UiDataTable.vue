<script setup lang="ts">
import UiPagination from './UiPagination.vue';

const props = defineProps<{ meta?: { current_page: number; last_page: number; total: number; per_page?: number } | null; perPageOptions?: number[] }>();
const emit = defineEmits<{ page: [n: number]; perPage: [n: number] }>();
</script>

<template>
    <div class="ods-panel ods-data-table">
        <UiPagination v-if="props.meta" :meta="props.meta" :per-page-options="perPageOptions" @page="(n) => emit('page', n)" @per-page="(n) => emit('perPage', n)" />
        <div class="ods-table-scroll relative overflow-x-auto"><slot /></div>
    </div>
</template>
