<script setup lang="ts">
import { X, ArrowLeft } from '@/icons';
import { useWorkspaceAppearance } from '@/composables/useWorkspaceAppearance';
import UiStepper from '@/Components/ui/UiStepper.vue';
import UiToaster from '@/Components/ui/UiToaster.vue';

// Preparar: no celular, as ações (slot `actions`) saem do cabeçalho e vão para a barra de baixo, ao alcance do polegar.
useWorkspaceAppearance();

defineProps<{ steps: { label: string; href?: string }[]; current: number; backHref?: string }>();
const emit = defineEmits<{ close: [] }>();
</script>

<template>
    <!-- Celular com a barra de ações embaixo: a altura dela (--ods-bottom-bar) leva os avisos rápidos para cima dela. -->
    <div class="ods-workspace ods-focus flex h-dvh flex-col overflow-hidden" :class="{ 'max-sm:[--ods-bottom-bar:calc(3.625rem_+_max(0.75rem,env(safe-area-inset-bottom)))]': $slots.actions }">
        <!-- Barra superior do fluxo em tela cheia (como os assistentes do console do Firebase): fechar, voltar, o título ou os
             passos e as ações à direita. -->
        <header class="ods-focus-bar">
            <button type="button" class="ods-icon-button" aria-label="Guardar e fechar" v-tooltip.bottom="'Guardar e fechar'" @click="emit('close')"><X :size="24" /></button>
            <a v-if="backHref" :href="backHref" class="ods-icon-button" aria-label="Voltar"><ArrowLeft :size="24" /></a>
            <h1 v-if="steps.length === 1" class="ods-focus-title">{{ steps[0].label }}</h1>
            <UiStepper v-else :steps="steps" :current="current" />
            <div class="ml-auto flex shrink-0 items-center gap-4">
                <slot name="status" />
                <div class="flex items-center gap-2 max-sm:hidden"><slot name="actions" /></div>
            </div>
        </header>
        <!-- Região principal (o leitor de tela pula para ela pelas regiões, como no app). É a única que rola (28/11/2026): o
             `relative` prende nela o que tem posição absoluta (os textos sr-only dos contadores esticavam a página e davam uma
             segunda barra de rolagem), e o quadro inteiro fica na altura da janela, sem rolar. -->
        <main id="conteudo" tabindex="-1" class="relative min-h-0 flex-1 overflow-y-auto"><slot /></main>
        <!-- Celular: as ações do fluxo numa barra fixa compacta embaixo, na zona do polegar (a principal por último, a mais larga). -->
        <div v-if="$slots.actions" class="ods-bottom-actions sm:hidden">
            <slot name="actions" />
        </div>
        <UiToaster />
    </div>
</template>
