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
    <div class="flex h-dvh flex-col bg-workspace text-ink-900">
        <header class="ods-workspace-header z-30 flex min-h-(--header-h) shrink-0 items-center gap-3 px-4">
            <button type="button" class="rounded-sm p-2 hover:bg-ink-050" aria-label="Guardar e fechar" v-tooltip="'Guardar e fechar'" @click="emit('close')"><X :size="24" /></button>
            <a v-if="backHref" :href="backHref" class="rounded-sm p-2 hover:bg-ink-050" aria-label="Voltar"><ArrowLeft :size="24" /></a>
            <span class="h-8 w-px bg-ink-100" aria-hidden="true" />
            <!-- Uma etapa só (Preparar): o nome dela, que no celular sai para os botões caberem. -->
            <span v-if="steps.length === 1" class="min-w-0 truncate text-sm font-medium text-ink-900 max-sm:hidden">{{ steps[0].label }}</span>
            <UiStepper v-else :steps="steps" :current="current" />
            <div class="ml-auto flex items-center gap-2 max-sm:hidden"><slot name="actions" /></div>
        </header>
        <!-- Região principal (o leitor de tela pula para ela pelas regiões, como no app). -->
        <main id="conteudo" tabindex="-1" class="min-h-0 flex-1"><slot /></main>
        <!-- Celular: as ações do fluxo numa barra fixa compacta embaixo, na zona do polegar (a principal por último, a mais larga). -->
        <div v-if="$slots.actions" class="flex shrink-0 items-center gap-2 border-t border-panel-edge bg-surface px-4 pt-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] sm:hidden [&>*:last-child]:flex-1">
            <slot name="actions" />
        </div>
        <HelpPanel v-if="page.props.support" />
        <HelpFab v-if="page.props.support" :open="support.open" :unread="support.unread" controls="painel-ajuda" class="max-lg:hidden" @toggle="toggleSupport()" />
        <UiToaster />
    </div>
</template>
