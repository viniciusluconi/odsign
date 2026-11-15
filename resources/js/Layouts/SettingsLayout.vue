<script setup lang="ts">
import UiPageHeader from '@/Components/ui/UiPageHeader.vue';
import AppLayout from './AppLayout.vue';

/**
 * Páginas de Configurações: título com as ações da página à direita e, opcional, uma linha de explicação embaixo
 * (`description` ou o slot `description`, quando tem link). `width` alinha a linha do título (e suas ações) à largura do
 * conteúdo da página.
 */
defineProps<{ title: string; width?: string; description?: string }>();
</script>

<template>
    <AppLayout>
        <div class="flex min-h-[calc(100vh-112px)]">
            <section class="min-w-0 flex-1 px-4 py-6 sm:px-8 lg:px-12 lg:py-8">
                <div class="mb-6" :class="width">
                    <UiPageHeader :title="title"><slot name="actions" /></UiPageHeader>
                    <p v-if="description || $slots.description" class="mt-2 max-w-3xl text-sm text-ink-700">
                        <slot name="description">{{ description }}</slot>
                    </p>
                </div>
                <slot />
            </section>
        </div>
    </AppLayout>
</template>
