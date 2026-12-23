<script setup lang="ts">
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';
import UiModal from '@/Components/ui/UiModal.vue';
import UiButton from '@/Components/ui/UiButton.vue';

/**
 * Confirmação antes de corrigir um envelope em curso (lista e página do envelope): a correção pausa as assinaturas até as
 * correções saírem. Sem nada mudado, dá para desistir na página do envelope.
 */
const props = defineProps<{ envelopeId: string | null }>();
const open = defineModel<boolean>('open', { default: false });
const busy = ref(false);
function confirm() {
    if (!props.envelopeId) return;
    const close = () => (open.value = false);
    // Recusada, o aviso do canto diz o motivo.
    router.post(route('envelopes.correct', props.envelopeId), {}, { onStart: () => (busy.value = true), onFinish: () => (busy.value = false), onSuccess: close, onError: close });
}
</script>

<template>
    <UiModal v-model:open="open" title="Corrigir o envelope?" size="sm">
        <p class="text-sm text-on-surface-variant">
            Enquanto você corrige, ninguém consegue assinar. Quem já assinou continua com a assinatura, e os outros voltam a assinar quando você enviar as correções. Se mudar de ideia
            antes de alterar algo, é só desistir da correção na página do envelope.
        </p>
        <template #footer>
            <UiButton variant="ghost" @click="open = false">Cancelar</UiButton>
            <UiButton variant="primary" :loading="busy" @click="confirm">Corrigir</UiButton>
        </template>
    </UiModal>
</template>
