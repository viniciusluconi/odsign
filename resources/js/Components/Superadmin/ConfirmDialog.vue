<script setup lang="ts">
import { computed, ref } from 'vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiModal from '@/Components/ui/UiModal.vue';
import type { ConfirmRequest } from './useConfirm';

/**
 * Confirmação das ações sem volta do Superadmin: o que acontece (o impacto real, em frases curtas), os dados do alvo
 * (conta, valor, vencimento...) e o rodapé [Cancelar] [Ação]. A ação roda pelo `run` do pedido, que chama `done` no fim
 * da visita (sucesso ou erro) para fechar a janela.
 */
const request = defineModel<ConfirmRequest | null>('request', { default: null });
const busy = ref(false);
const open = computed({ get: () => !!request.value, set: (v) => !v && !busy.value && (request.value = null) });
const paragraphs = computed(() => ([] as string[]).concat(request.value?.body ?? []).filter(Boolean));
function confirm() {
    const r = request.value;
    if (!r || busy.value) return;
    busy.value = true;
    r.run(() => {
        busy.value = false;
        request.value = null;
    });
}
</script>

<template>
    <UiModal v-model:open="open" :title="request?.title" size="sm" :dismissible="!busy">
        <template v-if="request">
            <dl v-if="request.details?.length" class="mb-4 space-y-2 rounded-canto bg-surface-muted px-4 py-3 text-sm">
                <div v-for="d in request.details" :key="d.label" class="flex justify-between gap-3">
                    <dt class="shrink-0 text-ink-700">{{ d.label }}</dt>
                    <dd class="min-w-0 text-right font-medium break-words">{{ d.value }}</dd>
                </div>
            </dl>
            <div class="space-y-2 text-sm">
                <p v-for="(p, i) in paragraphs" :key="i">{{ p }}</p>
            </div>
            <slot />
        </template>
        <template #footer>
            <UiButton variant="ghost" :disabled="busy" @click="open = false">Cancelar</UiButton>
            <UiButton :variant="request?.danger ? 'danger' : 'primary'" :loading="busy" @click="confirm">{{ request?.confirm ?? 'Confirmar' }}</UiButton>
        </template>
    </UiModal>
</template>
