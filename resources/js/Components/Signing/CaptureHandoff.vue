<script setup lang="ts">
import { onBeforeUnmount, onMounted } from 'vue';
import { router } from '@inertiajs/vue3';
import { Smartphone } from '@/icons';
import UiButton from '@/Components/ui/UiButton.vue';

/**
 * Continuar no celular (documento pessoal e selfie com documento): QR Code e o link pessoal curto. Enquanto está na tela,
 * pergunta a cada 4 s o que já veio do celular; com o envelope, se a assinatura terminar por lá, esta página mostra os
 * downloads e o documento assinado.
 */
defineProps<{ token: string; handoffUrl: string; hint: string }>();
const emit = defineEmits<{ back: [] }>();

let poll: ReturnType<typeof setInterval> | undefined;
onMounted(() => {
    poll = setInterval(() => {
        router.reload({
            only: ['auth', 'state', 'envelope'],
            // Falha passageira (limite de pedidos da rede, servidor ou internet): o QR Code fica, e a próxima consulta tenta de
            // novo. As demais (link que não vale mais) aparecem como em qualquer página.
            onHttpException: (response) => (response.status === 429 || response.status >= 500 ? false : undefined),
            onNetworkError: () => false,
        });
    }, 4000);
});
onBeforeUnmount(() => clearInterval(poll));
</script>

<template>
    <Smartphone :size="32" class="mb-3 text-accent-600" />
    <h2 class="pr-10 text-xl font-semibold">Continue pelo celular</h2>
    <p class="mt-1 text-sm text-on-surface-variant">{{ hint }}</p>
    <div class="mt-5 flex flex-col items-center rounded-lg border border-outline-control p-4">
        <img :src="route('signing.qrcode', token)" alt="QR Code do seu link pessoal" class="h-48 w-48" />
        <p class="mt-3 text-center text-sm font-medium break-all tabular-nums">{{ handoffUrl }}</p>
        <p class="mt-1 text-center text-xs text-on-surface-variant">Este link é pessoal: não compartilhe.</p>
    </div>
    <UiButton variant="secondary" block class="mt-6" @click="emit('back')">Usar a câmera deste computador</UiButton>
</template>
