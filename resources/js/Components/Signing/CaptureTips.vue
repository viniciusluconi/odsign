<script setup lang="ts">
import type { Component } from 'vue';

/** Dicas antes de abrir a câmera (documento pessoal e selfie com documento): o título e cada dica com o ícone de 18 em ultramar. */
defineProps<{ title: string; tips: { icon: Component; text: string }[] }>();
</script>

<template>
    <div class="rounded-md bg-surface-container-high p-4">
        <p class="ods-label">{{ title }}</p>
        <ul class="space-y-2 text-sm text-on-surface-variant">
            <li v-for="t in tips" :key="t.text" class="flex gap-2"><component :is="t.icon" :size="18" class="mt-px shrink-0 text-accent-600" aria-hidden="true" />{{ t.text }}</li>
        </ul>
    </div>
</template>
