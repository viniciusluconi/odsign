<script setup lang="ts">
import UiPageHeader from '@/Components/ui/UiPageHeader.vue';
import AppLayout from './AppLayout.vue';

/** `width` alinha a linha do título (e suas ações) à largura do conteúdo da página. */
defineProps<{ title: string; width?: string }>();
</script>

<template>
    <AppLayout>
        <div class="flex min-h-[calc(100vh-112px)]">
            <section class="min-w-0 flex-1 px-4 py-6 sm:px-8 lg:px-12 lg:py-8">
                <UiPageHeader :title="title" class="mb-6" :class="width"><slot name="actions" /></UiPageHeader>
                <slot />
            </section>
        </div>
    </AppLayout>
</template>
