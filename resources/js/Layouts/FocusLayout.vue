<script setup lang="ts">
import { X, ArrowLeft } from '@lucide/vue';
import UiStepper from '@/Components/ui/UiStepper.vue';
import UiToaster from '@/Components/ui/UiToaster.vue';

defineProps<{ steps: { label: string; href?: string }[]; current: number; backHref?: string }>();
const emit = defineEmits<{ close: [] }>();
</script>

<template>
    <div class="flex h-screen flex-col bg-surface-muted">
        <header class="z-30 flex h-16 shrink-0 items-center gap-3 border-b border-ink-100 bg-white px-4">
            <button type="button" class="rounded-sm p-2 hover:bg-ink-050" aria-label="Guardar e fechar" v-tooltip="'Guardar e fechar'" @click="emit('close')"><X :size="22" /></button>
            <a v-if="backHref" :href="backHref" class="rounded-sm p-2 hover:bg-ink-050" aria-label="Voltar"><ArrowLeft :size="22" /></a>
            <span class="h-8 w-px bg-ink-100" />
            <UiStepper :steps="steps" :current="current" />
            <div class="ml-auto flex items-center gap-2"><slot name="actions" /></div>
        </header>
        <div class="min-h-0 flex-1"><slot /></div>
        <UiToaster />
    </div>
</template>
