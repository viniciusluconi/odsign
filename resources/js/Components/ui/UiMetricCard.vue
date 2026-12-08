<script setup lang="ts">
import type { Component } from 'vue';
import { Link } from '@inertiajs/vue3';
import { ChevronRight } from '@/icons';

/**
 * Moldura comum dos cartões de indicador (StatCard e ResourceCard; use um deles nas telas), como os do Início do
 * Firebase (cartão contornado, raio 12): o rótulo 14/20 500 em on-surface-variant em cima (com o ícone de atenção de 20
 * antes dele, quando há) e, no slot, o valor (26/32 500, `.ods-metric-value`). Com `href`, o cartão inteiro vira link, com
 * a seta no fim do rótulo. Dois por linha no celular (a grade é da tela).
 */
defineProps<{ label: string; href?: string; icon?: Component }>();
</script>

<template>
    <component :is="href ? Link : 'div'" :href="href" class="ods-panel ods-metric-card @container block">
        <div class="ods-metric-head">
            <span v-if="icon" class="ods-metric-icon" aria-hidden="true"><component :is="icon" :size="20" /></span>
            <span class="ods-metric-label flex-1">{{ label }}</span>
            <ChevronRight v-if="href" :size="20" class="shrink-0 text-on-surface-variant" aria-hidden="true" />
        </div>
        <div class="mt-2"><slot /></div>
    </component>
</template>
