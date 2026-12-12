<script setup lang="ts">
import type { Component } from 'vue';
import { Info, CircleCheck, CircleAlert, TriangleAlert } from '@/icons';

/**
 * Aviso na página, o callout do Firebase: raio 12, 12px 24px, o contêiner da cor, sem borda, e tudo na tinta dele: o ícone
 * de 20, o texto 14/20 500 (400 embaixo de um `title`) e as ações. `tone` info, success, warning, danger ou accent
 * (contêiner do primary, para o que é do produto, como "Em correção"). O texto vai no slot e as ações no slot `action`
 * (UiButton `ghost`, que aqui sai na tinta do aviso): ficam à direita ou, sem espaço, na linha de baixo. `icon`: outro
 * ícone no lugar do da situação (o canal por onde o código chegou: SMS, WhatsApp, Google). Erro e aviso são anunciados na
 * hora pelo leitor de tela (role alert); informação, sucesso e destaque, com calma (role status). `prominent` (12/12/2026):
 * o aviso que abre uma tela (o Aceite via WhatsApp em Preparar), com o ícone de 24 num círculo cheio, o título 16/24 e o
 * contorno da cor.
 */
withDefaults(defineProps<{ tone?: 'info' | 'success' | 'warning' | 'danger' | 'accent'; title?: string; icon?: Component; prominent?: boolean }>(), {
    tone: 'info',
    title: undefined,
    icon: undefined,
    prominent: false,
});
</script>

<template>
    <div class="ods-alert" :class="[`ods-alert--${tone}`, { 'ods-alert--prominent': prominent }]" :role="tone === 'danger' || tone === 'warning' ? 'alert' : 'status'">
        <div class="ods-alert-main">
            <span v-if="prominent" class="ods-alert-badge" aria-hidden="true"><component :is="icon ?? { info: Info, success: CircleCheck, warning: TriangleAlert, danger: CircleAlert, accent: Info }[tone]" :size="24" /></span>
            <component :is="icon ?? { info: Info, success: CircleCheck, warning: TriangleAlert, danger: CircleAlert, accent: Info }[tone]" v-else :size="20" aria-hidden="true" />
            <div class="ods-alert-body">
                <p v-if="title" class="ods-alert-title">{{ title }}</p>
                <div v-if="$slots.default" :class="{ 'ods-alert-text': title }"><slot /></div>
            </div>
        </div>
        <div v-if="$slots.action" class="ods-alert-action"><slot name="action" /></div>
    </div>
</template>
