<script setup lang="ts">
import { computed, ref } from 'vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiDetail from '@/Components/ui/UiDetail.vue';
import UiModal from '@/Components/ui/UiModal.vue';
import type { ConfirmRequest } from '@/composables/useConfirm';

/**
 * Confirmação das ações sem volta (app e Superadmin; Excluir é sempre definitivo), na janela do Material 3: o que
 * acontece (o impacto real, em frases curtas, 14/20 em on-surface-variant), os dados do alvo (conta, valor,
 * vencimento...) num bloco do contêiner e as ações à direita, [Cancelar] de texto e [Ação] preenchida. A ação roda pelo `run` do pedido, que chama `done` no fim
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
            <dl v-if="request.details?.length" class="ods-detail-summary mb-4 space-y-2">
                <UiDetail v-for="d in request.details" :key="d.label" :label="d.label"><span class="font-medium">{{ d.value }}</span></UiDetail>
            </dl>
            <div class="ods-modal-text space-y-2">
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
