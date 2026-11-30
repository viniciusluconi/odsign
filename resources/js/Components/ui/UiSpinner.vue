<script setup lang="ts">
/**
 * Indicador de carregamento (anel ultramar): sm 16 px (dentro de botão e linha de texto, como no `loading` do UiButton),
 * md 24 px e lg 48 px (área inteira carregando). `label`: o que o leitor de tela anuncia ("Carregando..."), como texto
 * `sr-only` dentro do role status (o aria-label numa região vazia não era anunciado). `decorative`: o texto ao lado já
 * diz o que carrega ("Pesquisando…", "Buscando usuários…"): só o anel, escondido do leitor de tela, e a região viva
 * (`role="status"`) fica no texto, em quem usa; sem ele, o leitor lia duas vezes ("Carregando... Pesquisando…") e havia
 * uma região viva dentro da outra. Com movimento reduzido, gira mais devagar (app.css), sem parar.
 */
withDefaults(defineProps<{ size?: 'sm' | 'md' | 'lg'; label?: string; decorative?: boolean }>(), { size: 'md', label: 'Carregando...' });
</script>

<template>
    <span
        :role="decorative ? undefined : 'status'"
        :aria-hidden="decorative ? 'true' : undefined"
        class="relative inline-block shrink-0 animate-spin rounded-full border-2 border-ink-100 border-t-accent-600"
        :class="{ 'h-4 w-4': size === 'sm', 'h-6 w-6': size === 'md', 'h-12 w-12 border-4': size === 'lg' }"
        ><span v-if="!decorative" class="sr-only">{{ label }}</span></span
    >
</template>
