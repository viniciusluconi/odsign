<script setup lang="ts">
import { onBeforeUnmount, onMounted, onUpdated, ref, useTemplateRef } from 'vue';

/**
 * A área em volta de uma tabela, que rola de lado quando ela não cabe (no UiDataTable e nas tabelas dentro de um cartão).
 * Só enquanto há o que rolar, ela recebe o foco do teclado, para as setas rolarem, e tem um nome para o leitor de tela
 * (`label`).
 */
withDefaults(defineProps<{ label?: string }>(), { label: 'Tabela que rola para os lados' });
const box = useTemplateRef<HTMLElement>('box');
const scrolls = ref(false);
const update = () => (scrolls.value = !!box.value && box.value.scrollWidth > box.value.clientWidth + 1);
let resized: ResizeObserver | undefined;
onMounted(() => {
    resized = new ResizeObserver(update);
    if (box.value) resized.observe(box.value);
});
onUpdated(update);
onBeforeUnmount(() => resized?.disconnect());
</script>

<template>
    <div ref="box" class="ods-table-scroll relative overflow-x-auto" :tabindex="scrolls ? 0 : undefined" :role="scrolls ? 'region' : undefined" :aria-label="scrolls ? label : undefined"><slot /></div>
</template>
