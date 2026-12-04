<script setup lang="ts">
import { ArrowDown, ArrowUp, ArrowUpDown } from '@/icons';

/**
 * Cabeçalho de coluna ordenável das listagens (12/16 500 em on-surface-variant): ⇅ quando não ordena; na coluna atual, o
 * texto em on-surface com ↑ (A–Z) ou ↓ (Z–A), como nas tabelas do Firebase.
 */
defineProps<{ label: string; direction?: 'asc' | 'desc' | null }>();
defineEmits<{ sort: [] }>();
</script>

<template>
    <th :aria-sort="direction === 'asc' ? 'ascending' : direction === 'desc' ? 'descending' : undefined">
        <button type="button" class="ods-sort ods-hit" @click="$emit('sort')">
            {{ label }} <component :is="direction === 'asc' ? ArrowUp : direction === 'desc' ? ArrowDown : ArrowUpDown" :size="16" aria-hidden="true" />
        </button>
    </th>
</template>
