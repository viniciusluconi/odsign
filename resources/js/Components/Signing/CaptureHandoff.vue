<script setup lang="ts">
import { Smartphone } from '@/icons';
import UiButton from '@/Components/ui/UiButton.vue';

/** Continuar no celular (documento pessoal e selfie com documento): QR Code e o link pessoal curto. */
defineProps<{ token: string; handoffUrl: string; hint: string }>();
const emit = defineEmits<{ back: [] }>();
</script>

<template>
    <Smartphone :size="32" class="mb-3 text-accent-600" />
    <h2 class="text-xl font-semibold">Continue pelo celular</h2>
    <p class="mt-1 text-sm text-ink-700">{{ hint }}</p>
    <div class="mt-5 flex justify-center"><img :src="route('signing.qrcode', token)" alt="QR Code do seu link pessoal" class="h-48 w-48" /></div>
    <p class="mt-3 text-center text-sm font-medium break-all tabular-nums">{{ handoffUrl }}</p>
    <p class="mt-3 text-center text-xs text-ink-700">Este link é pessoal: não compartilhe.</p>
    <div class="mt-6 flex flex-col gap-3 sm:flex-row">
        <UiButton variant="secondary" class="sm:flex-1" @click="emit('back')">Usar a câmera deste computador</UiButton>
    </div>
</template>
