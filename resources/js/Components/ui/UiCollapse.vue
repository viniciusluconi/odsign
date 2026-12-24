<script setup lang="ts">
import { onBeforeUnmount, ref, watch } from 'vue';

/**
 * Expansão padrão (a mesma dos grupos do menu lateral): altura animada em 200ms via grid-template-rows.
 * O conteúdo só é montado na primeira abertura e fica `inert` quando fechado. Aberto e parado, o overflow
 * fica visível para não cortar menus suspensos e o halo de foco. `eager`: montado desde o início, ainda fechado (a senha do
 * login, para o gerenciador de senhas achar o campo).
 */
const props = defineProps<{ open: boolean; id?: string; eager?: boolean }>();
const DURATION = 200;
const mounted = ref(props.open || props.eager);
const settled = ref(props.open);
let timer: ReturnType<typeof setTimeout> | undefined;
watch(
    () => props.open,
    (v) => {
        clearTimeout(timer);
        settled.value = false;
        if (v) mounted.value = true;
        if (v) timer = setTimeout(() => (settled.value = true), DURATION);
    },
);
onBeforeUnmount(() => clearTimeout(timer));
</script>

<template>
    <div class="grid transition-[grid-template-rows] duration-200" :class="open ? 'grid-rows-[1fr]' : 'grid-rows-[0fr]'">
        <!-- min-w-0: item de grid não cresce até a largura mínima do conteúdo (no celular empurrava a página para o lado) -->
        <div :id="id" class="min-h-0 min-w-0" :class="{ 'overflow-hidden': !settled }" :inert="!open"><slot v-if="mounted" /></div>
    </div>
</template>
