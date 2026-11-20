<script setup lang="ts">
import UiButton from './UiButton.vue';

defineEmits<{ retry: [] }>();
</script>

<template>
    <div class="px-3 py-2 text-sm text-ink-700">
        <p role="status">Não foi possível carregar os resultados.</p>
        <UiButton variant="link" size="sm" @click="$emit('retry')">Tentar de novo</UiButton>
    </div>
</template>
