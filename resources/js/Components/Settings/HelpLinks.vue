<script setup lang="ts">
import { ExternalLink } from '@/icons';
import UiButton from '@/Components/ui/UiButton.vue';

/**
 * Links para a central de ajuda e a referência da API, abertos em outra aba (cartões laterais de Configurações › API):
 * o link de texto do kit (`UiButton variant="link"`, a área de toque de 40 px), com a seta de outra aba.
 */
defineProps<{ links: { label: string; href: string }[] }>();
</script>

<template>
    <ul class="space-y-2 border-t border-outline-variant pt-4 text-sm">
        <li v-for="l in links" :key="l.href">
            <UiButton variant="link" external :href="l.href" target="_blank" rel="noopener" class="text-left">{{ l.label }}<ExternalLink :size="16" class="shrink-0" /><span class="sr-only"> (abre em outra aba)</span></UiButton>
        </li>
    </ul>
</template>
