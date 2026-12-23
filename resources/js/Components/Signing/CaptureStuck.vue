<script setup lang="ts">
/** Foto recusada 3 vezes no mesmo passo (documento pessoal e selfie): um fundo escuro e com quem falar, junto do Tentar de novo. */
defineProps<{ tip: string; sender: { name: string; email: string } }>();
</script>

<template>
    <p class="mt-3 max-w-md rounded-lg bg-nanquim px-4 py-2 text-center text-sm">
        Não está conseguindo? {{ tip }} Se não der certo, fale com {{ sender.name }} (<a :href="`mailto:${sender.email}`" class="pointer-events-auto underline [overflow-wrap:anywhere]">{{ sender.email }}</a>).
    </p>
</template>
