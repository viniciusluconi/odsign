<script setup lang="ts">
import { ExternalLink } from '@/icons';

/** Links para a central de ajuda e a referência da API, abertos em outra aba (cartões laterais de Configurações › API). */
defineProps<{ links: { label: string; href: string }[] }>();
</script>

<template>
    <ul class="space-y-2 border-t border-ink-100 pt-4 text-sm">
        <li v-for="l in links" :key="l.href">
            <a :href="l.href" target="_blank" rel="noopener" class="inline-flex items-center gap-1 text-accent-600 hover:underline">{{ l.label }}<ExternalLink :size="16" aria-hidden="true" /><span class="sr-only"> (abre em outra aba)</span></a>
        </li>
    </ul>
</template>
