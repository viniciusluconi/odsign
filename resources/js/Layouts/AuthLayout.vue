<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import AppLogo from '@/Components/AppLogo.vue';
import UiToaster from '@/Components/ui/UiToaster.vue';

/**
 * Páginas públicas de um cartão só (entrar, recuperar a senha, confirmar o celular, verificar documento, instalação):
 * o logotipo, o cartão com título e subtítulo e, abaixo dele, os links de navegação (slot `below`). `wide`: cartão mais
 * largo, para resultados e formulários em duas colunas (Verificar documento, Instalação).
 */
defineProps<{ title: string; subtitle?: string; wide?: boolean }>();
const page = usePage();
</script>

<template>
    <div class="flex min-h-screen items-center justify-center bg-surface-muted px-4 py-8 sm:py-10">
        <main class="w-full" :class="wide ? 'max-w-xl' : 'max-w-md'">
            <div class="mb-6 flex justify-center sm:mb-8"><AppLogo :name="page.props.app?.name ?? 'ODSign'" /></div>
            <div class="rounded-lg border border-ink-100 bg-white p-6 sm:p-8">
                <h1 class="text-2xl font-semibold">{{ title }}</h1>
                <p v-if="subtitle" class="mt-1 text-sm text-ink-700">{{ subtitle }}</p>
                <div class="mt-6"><slot /></div>
            </div>
            <div v-if="$slots.below" class="mt-6 text-center text-sm text-ink-700"><slot name="below" /></div>
        </main>
        <UiToaster />
    </div>
</template>
