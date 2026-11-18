<script setup lang="ts">
import { Inbox } from '@/icons';

/**
 * Estado vazio das listas e painéis: ícone de 28 no círculo de 56 (slot `icon`, padrão Inbox), título, uma frase e, no
 * slot padrão, a ação que resolve (ex.: "Adicionar contato"). `compact`: nos painéis estreitos (sino, gavetas), com menos
 * respiro e o título em 16 px. Erro de carregamento não é estado vazio: diga o que falhou e ofereça "Tentar de novo".
 */
defineProps<{ title: string; description?: string; compact?: boolean }>();
</script>

<template>
    <div class="flex flex-col items-center justify-center text-center" :class="compact ? 'px-5 py-7' : 'px-5 py-9 sm:py-11'">
        <div class="flex h-14 w-14 items-center justify-center rounded-full bg-surface-tint text-accent-600" :class="compact ? 'mb-3' : 'mb-4'" aria-hidden="true"><slot name="icon"><Inbox :size="28" /></slot></div>
        <h3 :class="compact ? 'text-base font-medium' : 'text-lg font-semibold'">{{ title }}</h3>
        <p v-if="description" class="mt-1 text-sm text-ink-700" :class="compact ? 'max-w-xs' : 'max-w-md'">{{ description }}</p>
        <div v-if="$slots.default" class="mt-5"><slot /></div>
    </div>
</template>
