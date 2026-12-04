<script setup lang="ts">
import type { Component } from 'vue';

/**
 * Passo antes do documento na assinatura (código de acesso e código pelo WhatsApp ou SMS): o cartão centralizado sob a
 * barra superior, com o ícone de 32 em ultramar, o título de 20, o conteúdo no slot (a frase, o campo e o botão) e, no
 * pé, com quem falar quando algo não confere (`contact`).
 */
defineProps<{ icon: Component; title: string; contact: string }>();
</script>

<template>
    <main class="flex flex-1 items-center justify-center px-4 py-8 sm:p-6">
        <div class="w-full max-w-sm rounded-lg bg-surface p-6 shadow-sm sm:p-8">
            <component :is="icon" :size="32" class="mb-3 text-accent-600" />
            <h2 class="text-xl font-semibold">{{ title }}</h2>
            <slot />
            <p class="mt-5 border-t border-outline-variant pt-4 text-xs text-on-surface-variant [overflow-wrap:anywhere]">{{ contact }}</p>
        </div>
    </main>
</template>
