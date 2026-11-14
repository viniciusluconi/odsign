<script setup lang="ts">
/** Cabeçalho das páginas de listagem: título grande à esquerda e botões da página à direita (app e Superadmin). */
defineProps<{ title: string }>();
</script>

<template>
    <div class="flex flex-wrap items-center justify-between gap-4">
        <h1 class="min-w-0 text-2xl leading-8 font-semibold break-words sm:text-[32px] sm:leading-10">{{ title }}</h1>
        <div v-if="$slots.default" class="flex flex-wrap items-center gap-2"><slot /></div>
    </div>
</template>
