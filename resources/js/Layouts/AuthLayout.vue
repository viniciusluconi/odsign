<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import AppLogo from '@/Components/AppLogo.vue';
import UiToaster from '@/Components/ui/UiToaster.vue';

defineProps<{ title: string; subtitle?: string }>();
const page = usePage();
</script>

<template>
    <div class="flex min-h-screen items-center justify-center bg-surface-muted px-4 py-10">
        <div class="w-full max-w-md">
            <div class="mb-8 flex justify-center"><AppLogo :name="page.props.app?.name ?? 'ODSign'" /></div>
            <div class="rounded-lg border border-ink-100 bg-white p-8">
                <h1 class="text-2xl font-semibold">{{ title }}</h1>
                <p v-if="subtitle" class="mt-1 text-sm text-ink-700">{{ subtitle }}</p>
                <div class="mt-6"><slot /></div>
            </div>
            <slot name="below" />
        </div>
        <UiToaster />
    </div>
</template>
