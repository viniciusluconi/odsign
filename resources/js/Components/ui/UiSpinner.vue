<script setup lang="ts">
/**
 * Indicador circular do Material 3 (indeterminado: o arco cresce e encolhe enquanto gira), no primary; dentro de um botão,
 * na cor do texto dele. sm 16 px (dentro de botão e linha de texto, como no `loading` do UiButton), md 24 px e lg 48 px
 * (área inteira carregando), com o traço de 2, 3 e 4 px. `label`: o que o leitor de tela anuncia ("Carregando..."), como
 * texto `sr-only` dentro do role status (o aria-label numa região vazia não era anunciado). `decorative`: o texto ao lado
 * já diz o que carrega ("Pesquisando…", "Buscando usuários…"): só o anel, escondido do leitor de tela, e a região viva
 * (`role="status"`) fica no texto, em quem usa; sem ele, o leitor lia duas vezes e havia uma região viva dentro da outra.
 * Com movimento reduzido, gira mais devagar (app.css), sem parar.
 */
withDefaults(defineProps<{ size?: 'sm' | 'md' | 'lg'; label?: string; decorative?: boolean }>(), { size: 'md', label: 'Carregando...' });
const PX = { sm: 16, md: 24, lg: 48 } as const;
const STROKE = { sm: 2, md: 3, lg: 4 } as const;
</script>

<template>
    <span :role="decorative ? undefined : 'status'" :aria-hidden="decorative ? 'true' : undefined" class="ods-spinner" :style="{ width: `${PX[size]}px`, height: `${PX[size]}px` }"
        ><svg class="block animate-spin" viewBox="0 0 48 48" width="100%" height="100%" aria-hidden="true"><circle cx="24" cy="24" :r="24 - (STROKE[size] * 48) / PX[size] / 2 - 1" :stroke-width="(STROKE[size] * 48) / PX[size]" /></svg
        ><span v-if="!decorative" class="sr-only">{{ label }}</span></span
    >
</template>
