<script setup lang="ts">
/**
 * "Pular para o conteúdo": o primeiro item do Tab nos layouts com menu (app e Superadmin). Escondido até receber o foco
 * (classe `.ods-skip` do app.css), leva ao `<main id="conteudo" tabindex="-1">` sem passar pelo menu lateral nem pelo
 * cabeçalho.
 */
withDefaults(defineProps<{ target?: string }>(), { target: 'conteudo' });
</script>

<template>
    <a :href="`#${target}`" class="ods-skip">Pular para o conteúdo</a>
</template>
