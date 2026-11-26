<script setup lang="ts">
import { onBeforeUnmount, watchEffect } from 'vue';
import { pageTitle } from '@/lib/pageTitle';

/**
 * Cabeçalho das páginas de listagem (app e Superadmin), no Windows 11: o título (Title, 28/36) à esquerda e os comandos da
 * página à direita, como no Configurações. O título também vai para o caminho da barra de endereço e para a aba.
 */
const props = defineProps<{ title: string }>();
watchEffect(() => (pageTitle.value = props.title));
onBeforeUnmount(() => {
    if (pageTitle.value === props.title) pageTitle.value = null;
});
</script>

<template>
    <div class="flex flex-wrap items-center justify-between gap-4">
        <h1 class="ods-page-title">{{ title }}</h1>
        <div v-if="$slots.default" class="ods-command-bar"><slot /></div>
    </div>
</template>
