<script setup lang="ts">
import { ChevronLeft, ChevronRight } from '@lucide/vue';

const props = defineProps<{ meta: { current_page: number; last_page: number; total: number; per_page?: number }; perPageOptions?: number[] }>();
const emit = defineEmits<{ page: [n: number]; perPage: [n: number] }>();
</script>

<template>
    <nav class="flex flex-wrap items-center justify-end gap-4 py-4 text-sm" aria-label="Paginação">
        <label v-if="perPageOptions && props.meta.per_page" class="flex items-center gap-2">
            Resultados por página
            <select class="h-8 rounded-sm border border-ink-500 px-2" :value="props.meta.per_page" @change="emit('perPage', Number(($event.target as HTMLSelectElement).value))">
                <option v-for="n in perPageOptions" :key="n" :value="n">{{ n }}/página</option>
            </select>
        </label>
        <span>Página {{ meta.current_page }} de {{ Math.max(meta.last_page, 1) }} · {{ meta.total }} resultado(s)</span>
        <div class="flex gap-1">
            <button type="button" class="rounded-sm border border-ink-500 p-1 disabled:opacity-30" :disabled="meta.current_page <= 1" aria-label="Página anterior" @click="emit('page', meta.current_page - 1)"><ChevronLeft :size="18" /></button>
            <button type="button" class="rounded-sm border border-ink-500 p-1 disabled:opacity-30" :disabled="meta.current_page >= meta.last_page" aria-label="Próxima página" @click="emit('page', meta.current_page + 1)"><ChevronRight :size="18" /></button>
        </div>
    </nav>
</template>
