<script setup lang="ts">
import { computed, nextTick, ref, useTemplateRef, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import CardFields from '@/Components/Plans/CardFields.vue';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCheckbox from '@/Components/ui/UiCheckbox.vue';
import UiModal from '@/Components/ui/UiModal.vue';
import { formatDate, money } from '@/lib/format';
import { focusInvalid, scrollToElement } from '@/lib/scroll';
import { envelopes, tierRows, type UsageBilling } from './usage';

/**
 * Ativar o Pague pelo uso, ligar o excedente ou trocar o cartão, numa janela só: o que se paga e quando, o cartão (se ainda não há um) e
 * a autorização. O cartão é guardado antes; se a ativação falhar depois, ele não precisa ser digitado de novo.
 */
type Mode = 'usage' | 'overage' | 'card';
const props = defineProps<{ mode: Mode | null; usage: UsageBilling; planName: string | null; document: string | null; phone: string | null }>();
const emit = defineEmits<{ close: [] }>();
const open = computed({ get: () => !!props.mode, set: (v) => !v && emit('close') });
const card = useTemplateRef<InstanceType<typeof CardFields>>('card');
const form = useTemplateRef<HTMLFormElement>('form');
const accept = ref(false);
const busy = ref(false);
const failure = ref<string | null>(null);
/** O cartão já foi guardado nesta janela: falta só ativar. */
const saved = ref(false);
watch(
    () => props.mode,
    () => ((accept.value = false), (failure.value = null), (saved.value = false)),
);
const asksCard = computed(() => props.mode === 'card' || (!props.usage.card && !saved.value));
const title = computed(() => (props.mode === 'card' ? (props.usage.card ? 'Trocar o cartão' : 'Cadastrar cartão') : props.mode === 'overage' ? 'Ligar o excedente' : 'Ativar o Pague pelo uso'));
const button = computed(() => (props.mode === 'card' ? 'Guardar cartão' : props.mode === 'overage' ? 'Ligar excedente' : 'Ativar'));
const openInvoice = computed(() => props.usage.invoices.some((i) => i.payable));

/** O campo com erro ou, sem ele, a frase do fim: numa tela curta, os dois ficam longe do botão. */
async function showFailure() {
    await nextTick();
    if (!focusInvalid(form.value ?? undefined)) scrollToElement(form.value?.lastElementChild, 'nearest');
}
async function submit() {
    if (busy.value) return;
    failure.value = null;
    if (props.mode !== 'card' && !accept.value) {
        failure.value = 'Autorize a cobrança no cartão para continuar.';
        return showFailure();
    }
    busy.value = true;
    if (asksCard.value) {
        const error = await card.value?.save();
        if (error) {
            failure.value = error.message;
            busy.value = false;
            return showFailure();
        }
        saved.value = true;
    }
    const done = { preserveScroll: true, onSuccess: () => emit('close'), onFinish: () => (busy.value = false) };
    if (props.mode === 'card') router.reload({ onSuccess: () => emit('close'), onFinish: () => (busy.value = false) });
    else if (props.mode === 'overage') router.post(route('settings.plan.overage'), { on: true, price_id: props.usage.price.id }, done);
    else router.post(route('settings.plan.usage'), { price_id: props.usage.price.id, accept: true }, done);
}
</script>

<template>
    <UiModal v-model:open="open" :title="title" size="md" :dismissible="!busy">
        <form v-if="mode" ref="form" id="usage-dialog" class="space-y-6" novalidate @submit.prevent="submit">
            <div v-if="mode === 'usage'" class="space-y-4 text-sm">
                <p>
                    Sem mensalidade: você envia quanto precisar e paga só o que usou. <b>Nada é cobrado agora.</b>
                    <template v-if="usage.would_start"> Começa em <b>{{ formatDate(usage.would_start) }}</b>, no fim do período já pago do {{ planName }}, que não é mais renovado.</template>
                </p>
                <dl class="ods-detail-summary space-y-2">
                    <div v-if="usage.free_until" class="flex items-baseline justify-between gap-4">
                        <dt>{{ envelopes(usage.price.free_envelopes) }} por mês, no primeiro ano</dt>
                        <dd class="font-medium">Grátis</dd>
                    </div>
                    <div v-for="t in tierRows(usage.price.tiers)" :key="t.key" class="flex items-baseline justify-between gap-4">
                        <dt>{{ t.label }}</dt>
                        <dd class="font-medium tabular-nums">{{ t.price }}</dd>
                    </div>
                    <template v-if="usage.price.link !== null">
                        <div class="flex items-baseline justify-between gap-4 border-t border-outline-variant pt-2">
                            <dt>Link curto criado</dt>
                            <dd class="font-medium tabular-nums">{{ money(usage.price.link) }}</dd>
                        </div>
                        <div class="flex items-baseline justify-between gap-4">
                            <dt>Link curto com final personalizado, por mês</dt>
                            <dd class="font-medium tabular-nums">{{ money(usage.price.custom_link) }}</dd>
                        </div>
                    </template>
                </dl>
                <ul class="list-disc space-y-1 pl-5 text-on-surface-variant">
                    <li>Cada faixa vale só para os envelopes dela.</li>
                    <li>A fatura fecha no dia 1º e é cobrada no cartão no mesmo dia. Abaixo de {{ money(usage.price.minimum) }}, passa para o mês seguinte.</li>
                    <li v-if="usage.cap !== null">Contas novas enviam até <b class="text-on-surface">{{ envelopes(usage.cap) }} por mês</b> até pagar a primeira fatura.</li>
                </ul>
            </div>
            <div v-else-if="mode === 'overage'" class="space-y-4 text-sm">
                <p>
                    Quando os envelopes do plano {{ planName }} acabarem, os envios continuam, a <b>{{ money(usage.price.overage) }}</b> por envelope. Sem usar, nada é cobrado, e você pode desligar quando quiser.
                </p>
                <ul class="list-disc space-y-1 pl-5 text-on-surface-variant">
                    <li>O excedente sai numa fatura separada da mensalidade, no dia 1º, no cartão. Abaixo de {{ money(usage.price.minimum) }}, passa para o mês seguinte.</li>
                    <li v-if="usage.overage?.cap != null">Até pagar a primeira fatura, são no máximo <b class="text-on-surface">{{ envelopes(usage.overage.cap) }} excedentes por mês</b>.</li>
                </ul>
            </div>
            <p v-else class="text-sm">
                {{ usage.card ? `O novo cartão entra no lugar do ${usage.card.label} nas próximas faturas do uso.` : 'Ele paga as faturas do uso, no dia 1º.' }}
                <template v-if="openInvoice"> A fatura em aberto é cobrada nele agora.</template>
                <template v-else> Nada é cobrado agora.</template>
            </p>

            <CardFields v-if="asksCard" ref="card" :document="document" :needs-document="usage.needs_document" :phone="phone" />
            <p v-else class="text-sm">Cartão: <b>{{ usage.card?.label ?? 'o que você acabou de cadastrar' }}</b>.</p>

            <UiCheckbox v-if="mode !== 'card'" v-model="accept" label="Autorizo a cobrança das faturas neste cartão, no dia 1º de cada mês, pelo que eu usar." />
            <UiAlert v-if="failure" tone="danger">{{ failure }}</UiAlert>
        </form>
        <template #footer>
            <UiButton variant="ghost" :disabled="busy" @click="emit('close')">Cancelar</UiButton>
            <UiButton variant="primary" type="submit" form="usage-dialog" :loading="busy">{{ button }}</UiButton>
        </template>
    </UiModal>
</template>
