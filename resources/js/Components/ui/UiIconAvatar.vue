<script setup lang="ts">
import { computed, type Component } from 'vue';
import tokens from '@/tokens.json';
import { TONE_SOFT, type Tone } from '@/lib/tones';

/**
 * Círculo com ícone. Duas formas:
 *  - entidade que não é pessoa (conta = Building2, plano = Package...): `:color-index` = id da entidade, nas cores e
 *    tamanhos do UiAvatar (md em todas as listas, sm fora delas), ícone em nanquim;
 *  - ícone de destaque ou de situação (integração, canal, "Tudo em dia"): `tone` (accent = névoa com o ícone em ultramar;
 *    neutral, success, danger, warning, info = fundo -100 com o ícone -600), no lugar do círculo escrito à mão.
 * Tamanhos e ícone (metade do círculo): xs 20/16 · sm 28/16 · md 40/20 · lg 56/28 (cabeçalho de página e de detalhe).
 * Decorativo (aria-hidden): o nome vem do texto ao lado.
 */
const props = withDefaults(defineProps<{ icon: Component; colorIndex?: number; tone?: Tone; size?: 'xs' | 'sm' | 'md' | 'lg'; filled?: boolean }>(), { size: 'md' });
const ICON = { xs: 16, sm: 16, md: 20, lg: 28 } as const;
const bg = computed(() => (props.tone ? undefined : { background: props.colorIndex !== undefined ? tokens.color.recipient[props.colorIndex % tokens.color.recipient.length] : tokens.color.accent['100'] }));
</script>

<template>
    <span
        class="inline-flex shrink-0 items-center justify-center rounded-full"
        :class="[{ xs: 'h-5 w-5', sm: 'h-7 w-7', md: 'h-10 w-10', lg: 'h-14 w-14' }[size], tone ? TONE_SOFT[tone] : 'text-ink-900']"
        :style="bg"
        aria-hidden="true"
        ><component :is="icon" :size="ICON[size]" :filled="filled"
    /></span>
</template>
