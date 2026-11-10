<script setup lang="ts">
import { ArrowDown, ArrowUp, ArrowUpDown } from '@lucide/vue';

/** Cabeçalho de coluna ordenável das listagens: ⇅ quando não ordena; ↑ (A–Z) ou ↓ (Z–A) na coluna atual, sem mudar a cor. */
defineProps<{ label: string; direction?: 'asc' | 'desc' | null }>();
defineEmits<{ sort: [] }>();
</script>

<template>
    <th :aria-sort="direction === 'asc' ? 'ascending' : direction === 'desc' ? 'descending' : undefined">
        <button type="button" class="inline-flex items-center gap-1" @click="$emit('sort')">
            {{ label }} <component :is="direction === 'asc' ? ArrowUp : direction === 'desc' ? ArrowDown : ArrowUpDown" :size="14" aria-hidden="true" />
        </button>
    </th>
</template>
