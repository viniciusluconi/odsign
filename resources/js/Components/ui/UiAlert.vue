<script setup lang="ts">
import type { Component } from 'vue';
import { Info, CircleCheck, CircleAlert, TriangleAlert } from '@/icons';

/**
 * Aviso na página (canto reto, borda e fundo da cor de feedback, ícone de situação preenchido de 20): `tone` info,
 * success, warning, danger ou accent (névoa e ultramar, para o que é do produto, como "Em correção"). `title` em 600 e o
 * texto no slot; slot `action` à direita (um link ou botão pequeno). `icon`: outro ícone no lugar do da situação, na
 * mesma cor (o canal por onde o código chegou: SMS, WhatsApp, Google). Erro e aviso são anunciados na hora pelo leitor
 * de tela (role alert); informação, sucesso e destaque, com calma (role status).
 */
withDefaults(defineProps<{ tone?: 'info' | 'success' | 'warning' | 'danger' | 'accent'; title?: string; icon?: Component }>(), { tone: 'info', title: undefined, icon: undefined });
</script>

<template>
    <div
        class="flex items-start gap-3 rounded-canto-lg border px-4 py-3 text-sm"
        :class="
            {
                info: 'border-info-600 bg-info-100',
                success: 'border-success-600 bg-success-100',
                warning: 'border-warning-600 bg-warning-100',
                danger: 'border-danger-600 bg-danger-100',
                accent: 'border-accent-600 bg-accent-100',
            }[tone]
        "
        :role="tone === 'danger' || tone === 'warning' ? 'alert' : 'status'"
    >
        <component
            :is="icon ?? { info: Info, success: CircleCheck, warning: TriangleAlert, danger: CircleAlert, accent: Info }[tone]"
            :size="20"
            :filled="!icon"
            class="shrink-0"
            :class="{ info: 'text-info-600', success: 'text-success-600', warning: 'text-warning-600', danger: 'text-danger-600', accent: 'text-accent-600' }[tone]"
            aria-hidden="true"
        />
        <div class="min-w-0 flex-1"><p v-if="title" class="font-semibold">{{ title }}</p><slot /></div>
        <slot name="action" />
    </div>
</template>
