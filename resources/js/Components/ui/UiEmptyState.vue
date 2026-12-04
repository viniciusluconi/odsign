<script setup lang="ts">
import { Inbox } from '@/icons';

/**
 * Estado vazio das listas e painéis, como o do Firebase ("Nenhum usuário para este projeto ainda"): o ícone de 48 em
 * on-surface-variant, sem moldura (slot `icon`, padrão Inbox), o título 16/24 500, uma frase em 14/20 e, no slot padrão,
 * a ação que resolve (ex.: "Adicionar contato"). `compact`: nos painéis estreitos (sino, gavetas), com menos respiro e o
 * ícone de 40. Erro de carregamento não é estado vazio: diga o que falhou e ofereça "Tentar de novo".
 */
defineProps<{ title: string; description?: string; compact?: boolean }>();
</script>

<template>
    <div class="ods-empty" :class="{ 'ods-empty--compact': compact }">
        <div class="ods-empty-icon" aria-hidden="true"><slot name="icon"><Inbox :size="compact ? 40 : 48" /></slot></div>
        <h3 class="ods-empty-title">{{ title }}</h3>
        <p v-if="description" class="ods-empty-text">{{ description }}</p>
        <div v-if="$slots.default" class="ods-empty-action"><slot /></div>
    </div>
</template>
