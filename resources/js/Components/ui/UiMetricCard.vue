<script setup lang="ts">
import type { Component } from 'vue';
import { Link } from '@inertiajs/vue3';
import { ChevronRight } from '@/icons';

/**
 * Moldura comum dos cartões de indicador (StatCard e ResourceCard; use um deles nas telas): o ícone de 18 e o rótulo em
 * cima e, no slot, o valor. Com `href`, o cartão inteiro vira link, com a seta no fim do rótulo. Dois por linha no
 * celular (a grade é da tela).
 */
defineProps<{ label: string; href?: string; icon?: Component }>();
</script>

<template>
    <component :is="href ? Link : 'div'" :href="href" class="ods-panel ods-metric-card @container block p-3.5 sm:p-4">
        <div class="ods-metric-head">
            <span v-if="icon" class="ods-metric-icon" aria-hidden="true"><component :is="icon" :size="18" /></span>
            <span class="ods-metric-label flex-1">{{ label }}</span>
            <ChevronRight v-if="href" :size="16" class="shrink-0 text-ink-700" aria-hidden="true" />
        </div>
        <div class="mt-3"><slot /></div>
    </component>
</template>
