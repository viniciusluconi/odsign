<script setup lang="ts">
import { Smartphone } from '@/icons';
import UiButton from '@/Components/ui/UiButton.vue';

/** Continuar no celular (documento pessoal e selfie com documento): QR Code e o link pessoal curto. */
defineProps<{ token: string; handoffUrl: string; hint: string }>();
const emit = defineEmits<{ back: [] }>();
</script>

<template>
    <Smartphone :size="32" class="mb-3 text-accent-600" />
    <h2 class="pr-10 text-xl font-semibold">Continue pelo celular</h2>
    <p class="mt-1 text-sm text-on-surface-variant">{{ hint }}</p>
    <div class="mt-5 flex flex-col items-center rounded-lg border border-outline-variant p-4">
        <img :src="route('signing.qrcode', token)" alt="QR Code do seu link pessoal" class="h-48 w-48" />
        <p class="mt-3 text-center text-sm font-medium break-all tabular-nums">{{ handoffUrl }}</p>
        <p class="mt-1 text-center text-xs text-on-surface-variant">Este link é pessoal: não compartilhe.</p>
    </div>
    <UiButton variant="secondary" block class="mt-6" @click="emit('back')">Usar a câmera deste computador</UiButton>
</template>
