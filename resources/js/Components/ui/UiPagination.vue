<script setup lang="ts">
import { ChevronLeft, ChevronRight } from '@lucide/vue';
import UiSelect from './UiSelect.vue';

const props = defineProps<{ meta: { current_page: number; last_page: number; total: number; per_page?: number }; perPageOptions?: number[] }>();
const emit = defineEmits<{ page: [n: number]; perPage: [n: number] }>();
</script>

<template>
    <nav class="flex flex-wrap items-center justify-end gap-x-6 gap-y-3 py-4 text-sm text-ink-900" aria-label="Paginação">
        <div v-if="perPageOptions && props.meta.per_page" class="flex items-center gap-3">
            <span id="per-page-label">Resultados por página</span>
            <UiSelect class="w-20" size="sm" aria-labelledby="per-page-label" :model-value="props.meta.per_page" :options="perPageOptions.map((n) => ({ value: n, label: String(n) }))" @update:model-value="(v) => emit('perPage', Number(v))" />
        </div>
        <span>Página {{ meta.current_page }} de {{ Math.max(meta.last_page, 1) }} · {{ meta.total }} resultado(s)</span>
        <div class="flex gap-1.5">
            <button
                type="button"
                class="flex h-8 w-8 items-center justify-center rounded-sm border border-ink-300 text-ink-900 transition-colors hover:bg-ink-050 disabled:cursor-not-allowed disabled:border-ink-100 disabled:text-ink-300 disabled:hover:bg-transparent"
                :disabled="meta.current_page <= 1"
                aria-label="Página anterior"
                @click="emit('page', meta.current_page - 1)"
            >
                <ChevronLeft :size="16" />
            </button>
            <button
                type="button"
                class="flex h-8 w-8 items-center justify-center rounded-sm border border-ink-300 text-ink-900 transition-colors hover:bg-ink-050 disabled:cursor-not-allowed disabled:border-ink-100 disabled:text-ink-300 disabled:hover:bg-transparent"
                :disabled="meta.current_page >= meta.last_page"
                aria-label="Próxima página"
                @click="emit('page', meta.current_page + 1)"
            >
                <ChevronRight :size="16" />
            </button>
        </div>
    </nav>
</template>
