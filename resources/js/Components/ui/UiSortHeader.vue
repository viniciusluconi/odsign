<script setup lang="ts">
import { ArrowDown, ArrowUp } from '@/icons';

/**
 * Cabeçalho de coluna ordenável das listagens, o das tabelas do Firebase (12/16 500 em on-surface-variant): na coluna
 * atual, o texto em on-surface com ↑ (A–Z) ou ↓ (Z–A); nas outras, a seta só aparece com o mouse ou o foco.
 */
defineProps<{ label: string; direction?: 'asc' | 'desc' | null }>();
defineEmits<{ sort: [] }>();
</script>

<template>
    <th :aria-sort="direction === 'asc' ? 'ascending' : direction === 'desc' ? 'descending' : undefined">
        <button type="button" class="ods-sort ods-hit" @click="$emit('sort')">
            {{ label }} <component :is="direction === 'desc' ? ArrowDown : ArrowUp" :size="16" aria-hidden="true" />
        </button>
    </th>
</template>
