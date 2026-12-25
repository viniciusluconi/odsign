<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import { Copy } from '@/icons';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiDetail from '@/Components/ui/UiDetail.vue';
import UiModal from '@/Components/ui/UiModal.vue';
import { copyText } from '@/lib/clipboard';
import { money } from '@/lib/format';
import { http, HttpError } from '@/lib/http';
import { envelopes, extraName, invoiceNote, monthName, type UsageInvoice } from './usage';

/** Uma fatura do uso: a conta feita por faixa e, quando o cartão falhou, tentar de novo, trocar o cartão ou pagar com Pix. */
const props = defineProps<{ invoice: UsageInvoice | null; card: string | null; readonly: boolean }>();
const emit = defineEmits<{ close: []; card: [] }>();
const open = computed({ get: () => !!props.invoice, set: (v) => !v && emit('close') });
const pix = ref<{ image: string | null; payload: string } | null>(null);
const loadingPix = ref(false);
const retrying = ref(false);
const failure = ref<string | null>(null);
let timer: ReturnType<typeof setInterval> | undefined;
const stop = () => clearInterval(timer);
onBeforeUnmount(stop);
watch(
    () => [props.invoice?.id, props.invoice?.status],
    () => {
        pix.value = null;
        failure.value = null;
        stop();
    },
);
async function showPix() {
    if (!props.invoice || loadingPix.value) return;
    loadingPix.value = true;
    failure.value = null;
    try {
        pix.value = (await http<{ pix: { image: string | null; payload: string } }>(route('settings.plan.invoice.pix', props.invoice.id), 'POST')).pix;
        // O banco confirma em segundos: a página acompanha enquanto o QR Code está na tela.
        stop();
        timer = setInterval(() => document.visibilityState === 'visible' && router.reload({ only: ['usageBilling', 'overdue', 'payments'] }), 5000);
    } catch (e) {
        failure.value = e instanceof HttpError ? e.message : 'Não foi possível gerar o Pix agora. Tente de novo.';
    } finally {
        loadingPix.value = false;
    }
}
const retry = () =>
    props.invoice && router.post(route('settings.plan.invoice.retry', props.invoice.id), {}, { preserveScroll: true, preserveState: true, onStart: () => (retrying.value = true), onFinish: () => (retrying.value = false) });
const copy = () => pix.value && copyText(pix.value.payload, 'Código Pix');
</script>

<template>
    <UiModal v-model:open="open" :title="invoice ? `${invoice.kind === 'overage' ? 'Excedente' : 'Fatura'} de ${monthName(invoice.month)}` : ''" size="md">
        <div v-if="invoice" class="space-y-6">
            <UiAlert v-if="invoice.payable" tone="warning">{{ invoiceNote(invoice, card) }}</UiAlert>
            <p v-else class="text-sm text-on-surface-variant">{{ invoiceNote(invoice, card) }}</p>
            <dl class="space-y-2.5 text-sm">
                <UiDetail label="Envelopes enviados">{{ invoice.envelopes.toLocaleString('pt-BR') }}</UiDetail>
                <UiDetail v-if="invoice.free" label="Grátis">{{ invoice.free.toLocaleString('pt-BR') }}</UiDetail>
                <UiDetail v-for="l in invoice.lines" :key="l.from" :label="`${envelopes(l.quantity)} × ${money(l.price)}`"><span class="tabular-nums">{{ money(l.amount) }}</span></UiDetail>
                <UiDetail v-for="e in invoice.extras" :key="e.key" :label="`${extraName(e)} × ${money(e.price)}`"><span class="tabular-nums">{{ money(e.amount) }}</span></UiDetail>
                <UiDetail v-if="invoice.carried" label="Acumulado de meses anteriores"><span class="tabular-nums">{{ money(invoice.carried) }}</span></UiDetail>
                <div class="flex items-baseline justify-between gap-4 border-t border-outline-variant pt-3">
                    <dt class="text-base font-semibold">Total</dt>
                    <dd class="text-xl font-semibold tabular-nums">{{ money(invoice.total) }}</dd>
                </div>
            </dl>
            <div v-if="pix && invoice.payable" class="space-y-4 border-t border-outline-variant pt-6 text-sm">
                <img v-if="pix.image" :src="`data:image/png;base64,${pix.image}`" alt="QR Code Pix" class="mx-auto size-[200px] rounded-md border border-outline-variant" />
                <div class="flex gap-2">
                    <input :value="pix.payload" readonly aria-label="Código Pix copia e cola" class="ods-field min-w-0 flex-1 bg-surface-container-high px-3 text-xs font-medium text-on-surface" @focus="($event.target as HTMLInputElement).select()" />
                    <UiButton variant="primary" @click="copy"><Copy :size="18" />Copiar</UiButton>
                </div>
                <p class="text-on-surface-variant">Leia o QR Code no app do seu banco ou use o Pix copia e cola. Assim que o Pix for pago, a fatura muda aqui sozinha.</p>
            </div>
            <UiAlert v-if="failure" tone="danger">{{ failure }}</UiAlert>
        </div>
        <template #footer>
            <template v-if="invoice?.payable && !readonly">
                <UiButton variant="ghost" @click="emit('card')">{{ card ? 'Trocar o cartão' : 'Cadastrar cartão' }}</UiButton>
                <UiButton v-if="card" :variant="pix ? 'ghost' : 'tonal'" :loading="retrying" @click="retry">Tentar no cartão de novo</UiButton>
                <UiButton v-if="!pix" variant="primary" :loading="loadingPix" @click="showPix">Pagar com Pix</UiButton>
            </template>
            <UiButton v-else variant="ghost" @click="emit('close')">Fechar</UiButton>
        </template>
    </UiModal>
</template>
