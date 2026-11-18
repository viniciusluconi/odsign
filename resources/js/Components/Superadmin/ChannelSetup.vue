<script setup lang="ts">
import type { Component } from 'vue';
import UiIconAvatar from '@/Components/ui/UiIconAvatar.vue';

/**
 * Cartão "Conecte o … da plataforma" do topo de Superadmin › WhatsApp e › SMS enquanto o canal não está conectado: o ícone
 * do canal (UiIconAvatar lg em névoa), o título, o que o canal faz (slot padrão), o passo a passo (`steps`, numerado) e a
 * ação que leva à aba Conexão (slot `actions`; a principal em primary). A página não o mostra na própria aba Conexão.
 */
defineProps<{ icon: Component; title: string; steps: string[] }>();
</script>

<template>
    <section class="mb-6 flex flex-wrap items-start gap-5 rounded-lg border border-ink-100 bg-white p-4 sm:p-6">
        <UiIconAvatar :icon="icon" tone="accent" size="lg" />
        <div class="min-w-[14rem] flex-1">
            <h2 class="text-xl font-semibold">{{ title }}</h2>
            <p class="mt-1 max-w-2xl text-sm text-ink-700"><slot /></p>
            <ol class="mt-3 list-decimal space-y-1 pl-5 text-sm text-ink-700">
                <li v-for="s in steps" :key="s">{{ s }}</li>
            </ol>
            <div v-if="$slots.actions" class="mt-4 flex flex-wrap gap-3"><slot name="actions" /></div>
        </div>
    </section>
</template>
