<script setup lang="ts">
import UiButton from './UiButton.vue';

/**
 * Erro de carregamento das buscas que trazem resultados pela rede (busca global, do Superadmin, da Ajuda, seletores
 * remotos): diz que não carregou e oferece "Tentar de novo" (`retry`). Não é estado vazio: "nenhum resultado" continua
 * sendo o texto da própria lista.
 */
defineEmits<{ retry: [] }>();
</script>

<template>
    <div class="px-4 py-2 text-sm text-on-surface-variant">
        <p role="status">Não foi possível carregar os resultados.</p>
        <UiButton variant="ghost" size="sm" class="-ml-3" @click="$emit('retry')">Tentar de novo</UiButton>
    </div>
</template>
