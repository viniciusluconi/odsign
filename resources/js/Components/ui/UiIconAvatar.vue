<script setup lang="ts">
import { computed, type Component } from 'vue';
import tokens from '@/tokens.json';

/**
 * Avatar com ícone para entidades que não são pessoas (conta = Building2, plano = Package...): sem iniciais nem foto.
 * Cores (alternadas por colorIndex) e tamanhos iguais aos do UiAvatar.
 */
const props = withDefaults(defineProps<{ icon: Component; colorIndex?: number; size?: 'xs' | 'sm' | 'md' | 'lg' }>(), { size: 'md' });
const ICON = { xs: 16, sm: 16, md: 20, lg: 28 } as const;
const bg = computed(() => (props.colorIndex !== undefined ? tokens.color.recipient[props.colorIndex % tokens.color.recipient.length] : tokens.color.accent['100']));
</script>

<template>
    <span class="inline-flex shrink-0 items-center justify-center rounded-full text-ink-900" :class="{ xs: 'h-5 w-5', sm: 'h-7 w-7', md: 'h-10 w-10', lg: 'h-14 w-14' }[size]" :style="{ background: bg }" aria-hidden="true"><component :is="icon" :size="ICON[size]" /></span>
</template>
