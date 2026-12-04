<script setup lang="ts">
import type { Component } from 'vue';
import { Info, CircleCheck, CircleAlert, TriangleAlert } from '@/icons';

/**
 * Aviso na página, o callout do Firebase: raio 8, 12px 16px, o fundo da cor bem claro, sem borda, o ícone de 20 na cor e o
 * texto 14/20 em on-surface. `tone` info, success, warning, danger ou accent (contêiner do primary, para o que é do
 * produto, como "Em correção"). `title` em 500 e o texto no slot; slot `action` à direita (botões de texto do UiButton,
 * `variant="ghost" size="sm"`). `icon`: outro ícone no lugar do da situação, na mesma cor (o canal por onde o código
 * chegou: SMS, WhatsApp, Google). Erro e aviso são anunciados na hora pelo leitor de tela (role alert); informação,
 * sucesso e destaque, com calma (role status).
 */
withDefaults(defineProps<{ tone?: 'info' | 'success' | 'warning' | 'danger' | 'accent'; title?: string; icon?: Component }>(), { tone: 'info', title: undefined, icon: undefined });
</script>

<template>
    <div class="ods-alert" :class="`ods-alert--${tone}`" :role="tone === 'danger' || tone === 'warning' ? 'alert' : 'status'">
        <component :is="icon ?? { info: Info, success: CircleCheck, warning: TriangleAlert, danger: CircleAlert, accent: Info }[tone]" :size="20" aria-hidden="true" />
        <div class="min-w-0 flex-1"><p v-if="title" class="ods-alert-title">{{ title }}</p><slot /></div>
        <div v-if="$slots.action" class="ods-alert-action"><slot name="action" /></div>
    </div>
</template>
