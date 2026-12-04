<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ArrowLeft } from '@/icons';

/**
 * Voltar no topo das páginas de detalhe ("← Envelopes", "← Envios em massa"): o botão de ícone `arrow_back` do Material 3
 * com o texto ao lado, em on-surface-variant, e 16 px de respiro embaixo, no lugar do link copiado em cada página (app e
 * Superadmin). `href` é o destino; com `action`, o clique roda a ação (ex.: voltar à lista na mesma página) e o `href`
 * fica para abrir em outra aba.
 */
const props = defineProps<{ href: string; label: string; action?: () => void }>();
</script>

<template>
    <a v-if="props.action" :href="href" class="ods-back" @click.prevent="props.action()"><span class="ods-back-icon" aria-hidden="true"><ArrowLeft :size="24" /></span>{{ label }}</a>
    <Link v-else :href="href" class="ods-back"><span class="ods-back-icon" aria-hidden="true"><ArrowLeft :size="24" /></span>{{ label }}</Link>
</template>
