<script setup lang="ts">
/**
 * Indicador de carregamento (anel ultramar): sm 16 px (dentro de botão e linha de texto, como no `loading` do UiButton),
 * md 24 px e lg 48 px (área inteira carregando). `label`: o que o leitor de tela anuncia ("Carregando..."), como texto
 * `sr-only` dentro do role status (o aria-label numa região vazia não era anunciado). Com movimento reduzido, gira mais
 * devagar (app.css), sem parar.
 */
withDefaults(defineProps<{ size?: 'sm' | 'md' | 'lg'; label?: string }>(), { size: 'md', label: 'Carregando...' });
</script>

<template>
    <span role="status" class="relative inline-block shrink-0 animate-spin rounded-full border-2 border-ink-100 border-t-accent-600" :class="{ 'h-4 w-4': size === 'sm', 'h-6 w-6': size === 'md', 'h-12 w-12 border-4': size === 'lg' }"
        ><span class="sr-only">{{ label }}</span></span
    >
</template>
