<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ArrowLeft } from '@/icons';

/**
 * Link de voltar no topo das páginas de detalhe ("← Envelopes", "← Envios em massa"): 14 px em grafite, seta de 18 e 16 px
 * de respiro embaixo, no lugar do link copiado em cada página (app e Superadmin). `href` é o destino; com `action`, o
 * clique roda a ação (ex.: voltar à lista na mesma página) e o `href` fica para abrir em outra aba.
 */
const props = defineProps<{ href: string; label: string; action?: () => void }>();
// ods-hit: área de toque de 40 px no link de 20 (app.css).
const classes = 'ods-hit mb-4 inline-flex items-center gap-1 text-sm text-ink-700 hover:text-ink-900';
</script>

<template>
    <a v-if="props.action" :href="href" :class="classes" @click.prevent="props.action()"><ArrowLeft :size="18" aria-hidden="true" />{{ label }}</a>
    <Link v-else :href="href" :class="classes"><ArrowLeft :size="18" aria-hidden="true" />{{ label }}</Link>
</template>
