<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { X, ArrowLeft } from '@/icons';
import { useWorkspaceAppearance } from '@/composables/useWorkspaceAppearance';
import UiStepper from '@/Components/ui/UiStepper.vue';
import UiToaster from '@/Components/ui/UiToaster.vue';
import HelpFab from '@/Components/Support/HelpFab.vue';
import HelpPanel from '@/Components/Support/HelpPanel.vue';
import { support, toggleSupport } from '@/lib/support';

// Preparar: o botão flutuante da Ajuda só no computador (no celular ele cobriria os botões do fluxo). No celular, as ações
// (slot `actions`) saem do cabeçalho e vão para a barra de baixo, ao alcance do polegar.
const page = usePage();
useWorkspaceAppearance();

defineProps<{ steps: { label: string; href?: string }[]; current: number; backHref?: string }>();
const emit = defineEmits<{ close: [] }>();
</script>

<template>
    <!-- Celular com a barra de ações embaixo: a altura dela (--ods-bottom-bar) leva os avisos rápidos para cima dela. -->
    <div class="ods-workspace flex h-dvh flex-col overflow-hidden" :class="{ 'max-sm:[--ods-bottom-bar:calc(3.625rem_+_max(0.75rem,env(safe-area-inset-bottom)))]': $slots.actions }">
        <header class="ods-workspace-header z-30 flex min-h-(--header-h) shrink-0 items-center gap-3 px-4">
            <button type="button" class="rounded-sm p-2 hover:bg-ink-050" aria-label="Guardar e fechar" v-tooltip="'Guardar e fechar'" @click="emit('close')"><X :size="24" /></button>
            <a v-if="backHref" :href="backHref" class="rounded-sm p-2 hover:bg-ink-050" aria-label="Voltar"><ArrowLeft :size="24" /></a>
            <span class="h-8 w-px bg-ink-100" aria-hidden="true" />
            <h1 v-if="steps.length === 1" class="min-w-0 text-sm font-medium text-ink-900">{{ steps[0].label }}</h1>
            <UiStepper v-else :steps="steps" :current="current" />
            <div class="ml-auto flex items-center gap-2 max-sm:hidden"><slot name="actions" /></div>
        </header>
        <!-- Região principal (o leitor de tela pula para ela pelas regiões, como no app). É a única que rola (28/11/2026): o
             `relative` prende nela o que tem posição absoluta (os textos sr-only dos contadores esticavam a página e davam uma
             segunda barra de rolagem), e o quadro inteiro fica na altura da janela, sem rolar. -->
        <main id="conteudo" tabindex="-1" class="relative min-h-0 flex-1 overflow-y-auto"><slot /></main>
        <!-- Celular: as ações do fluxo numa barra fixa compacta embaixo, na zona do polegar (a principal por último, a mais larga). -->
        <div v-if="$slots.actions" class="flex shrink-0 items-center gap-2 border-t border-panel-edge bg-surface px-4 pt-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] sm:hidden [&>*:last-child]:flex-1">
            <slot name="actions" />
        </div>
        <HelpPanel v-if="page.props.support" />
        <HelpFab v-if="page.props.support" :open="support.open" :unread="support.unread" controls="painel-ajuda" class="max-lg:hidden" @toggle="toggleSupport()" />
        <UiToaster />
    </div>
</template>
