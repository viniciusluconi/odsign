<script setup lang="ts">
import { computed, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import UsageDialog from '@/Components/Plans/UsageDialog.vue';
import UsageInvoiceDialog from '@/Components/Plans/UsageInvoiceDialog.vue';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import UiDetail from '@/Components/ui/UiDetail.vue';
import UiModal from '@/Components/ui/UiModal.vue';
import UiSwitch from '@/Components/ui/UiSwitch.vue';
import UiTableScroll from '@/Components/ui/UiTableScroll.vue';
import { formatDate, money } from '@/lib/format';
import { envelopes, extraName, invoiceNote, monthName, tierRows, type UsageBilling } from './usage';

/**
 * Pague pelo uso e excedente em Plano e cobrança: ativar ou acompanhar o mês, ligar o excedente, o cartão e as faturas. Só aparece para
 * as contas liberadas (UsageScreens). No "acessar como", só leitura.
 */
const props = defineProps<{ usage: UsageBilling; planName: string | null; document: string | null; phone: string | null; readonly: boolean }>();

const mode = ref<'usage' | 'overage' | 'card' | null>(props.usage.open && !props.readonly ? 'usage' : null);
const cardLabel = computed(() => props.usage.card?.label ?? null);
/** O mês em curso: o do Pague pelo uso ou, num plano com mensalidade, o do excedente. */
const month = computed(() => (props.usage.on ? props.usage.current : props.usage.overage?.on ? props.usage.overage.current : null));
const tiers = computed(() => tierRows(props.usage.price.tiers));
const closes = computed(() => formatDate(props.usage.closes_on));
const small = computed(() => !!month.value && month.value.amount > 0 && month.value.amount + props.usage.balance.carried < props.usage.price.minimum);

const busy = ref(false);
const track = { preserveScroll: true, onStart: () => (busy.value = true), onFinish: () => (busy.value = false) };
const leaveOpen = ref(false);
const leave = () => router.post(route('settings.plan.usage.leave'), {}, { ...track, onSuccess: () => (leaveOpen.value = false) });
/** Ligar pede a confirmação do preço; desligar vale na hora. */
const overage = computed({
    get: () => !!props.usage.overage?.on,
    set: (on) => (on ? (mode.value = 'overage') : router.post(route('settings.plan.overage'), { on: false }, track)),
});
const removeCard = () => router.delete(route('settings.plan.card.remove'), track);

const invoiceId = ref<number | null>(null);
const invoice = computed(() => props.usage.invoices.find((i) => i.id === invoiceId.value) ?? null);
const SHOWN = 3;
const all = ref(false);
const invoices = computed(() => (all.value ? props.usage.invoices : props.usage.invoices.filter((i, n) => n < SHOWN || i.payable)));
const TONES = { open: 'warning', overdue: 'danger', paid: 'success', carried: 'neutral', free: 'neutral', waived: 'neutral' } as const;
</script>

<template>
    <UiAlert v-if="usage.starts_on && !usage.on" tone="info" title="Pague pelo uso marcado">
        Começa em <b>{{ formatDate(usage.starts_on) }}</b>, no fim do período já pago do {{ planName }}. Para continuar no plano atual, use Desfazer cancelamento.
    </UiAlert>
    <UiAlert v-if="usage.next_price && (usage.on || usage.overage?.on)" tone="info" :title="`Novos preços a partir de ${formatDate(usage.next_price.starts_on)}`">
        <template v-if="usage.on">
            {{ tierRows(usage.next_price.tiers).map((t) => `${t.label}: ${t.price}`).join('; ') }}<template v-if="usage.next_price.link !== null">; link curto: {{ money(usage.next_price.link) }}; final personalizado: {{ money(usage.next_price.custom_link) }} por mês</template>.
        </template>
        <template v-else>Excedente: {{ money(usage.next_price.overage) }} por envelope.</template>
        O que for usado antes segue nos preços de hoje.
    </UiAlert>
    <UiAlert v-if="usage.cheaper" tone="info" :title="`O plano ${usage.cheaper.plan} sairia mais barato neste mês`">
        Com {{ envelopes(usage.cheaper.envelopes) }}, você paga {{ money(usage.cheaper.cost) }}; no {{ usage.cheaper.plan }}, seriam {{ money(usage.cheaper.price) }} por mês.
        <template v-if="!readonly" #action>
            <UiButton variant="ghost" :href="route('settings.plan.payment', { plano: usage.cheaper.plan_id })">Ver o {{ usage.cheaper.plan }}</UiButton>
        </template>
    </UiAlert>

    <UiCard v-if="usage.on || (usage.offered && !usage.starts_on)" title="Pague pelo uso">
        <template #actions>
            <UiButton v-if="usage.on && !readonly" variant="ghost" @click="leaveOpen = true">Cancelar Pague pelo uso</UiButton>
            <UiButton v-else-if="!usage.on && !usage.blocker && !readonly" variant="primary" @click="mode = 'usage'">Ativar</UiButton>
        </template>
        <div class="grid grid-cols-1 gap-x-10 gap-y-6 lg:grid-cols-2">
            <div v-if="usage.on && month" class="space-y-4">
                <div>
                    <p class="text-sm text-on-surface-variant">Neste mês, até agora</p>
                    <p class="text-2xl font-semibold tabular-nums">{{ money(month.amount) }}</p>
                    <p class="text-sm text-on-surface-variant">
                        {{ envelopes(month.envelopes) }}<template v-if="usage.cap !== null"> de {{ usage.cap.toLocaleString('pt-BR') }}, o limite até pagar a primeira fatura</template>
                    </p>
                </div>
                <dl class="space-y-2.5 text-sm">
                    <UiDetail v-if="month.free" label="Grátis">{{ month.free.toLocaleString('pt-BR') }}</UiDetail>
                    <UiDetail v-for="l in month.lines" :key="l.from" :label="`${envelopes(l.quantity)} × ${money(l.price)}`"><span class="tabular-nums">{{ money(l.amount) }}</span></UiDetail>
                    <UiDetail v-for="e in month.extras" :key="e.key" :label="`${extraName(e)} × ${money(e.price)}`"><span class="tabular-nums">{{ money(e.amount) }}</span></UiDetail>
                    <UiDetail v-if="usage.balance.carried" label="Acumulado de meses anteriores"><span class="tabular-nums">{{ money(usage.balance.carried) }}</span></UiDetail>
                </dl>
                <p class="text-sm text-on-surface-variant">
                    A fatura fecha em {{ closes }} e é cobrada no cartão no mesmo dia.<template v-if="small"> Abaixo de {{ money(usage.price.minimum) }}, o valor passa para o mês seguinte.</template>
                </p>
            </div>
            <div v-else class="space-y-2 text-sm">
                <p class="text-base font-medium">Sem mensalidade. Você usa no mês e paga depois, no cartão.</p>
                <p class="text-on-surface-variant">Todos os recursos, usuários e WhatsApp sem limite, e a fatura só do que você usar.</p>
                <p v-if="usage.blocker" class="text-on-surface-variant">{{ usage.blocker }}</p>
            </div>
            <div>
                <p class="mb-2 text-sm font-medium text-on-surface-variant">Preço por envelope</p>
                <dl class="space-y-2.5 text-sm">
                    <UiDetail v-if="usage.free_until" :label="`${envelopes(usage.price.free_envelopes)} por mês, até ${monthName(usage.free_until)}`">Grátis</UiDetail>
                    <UiDetail v-for="t in tiers" :key="t.key" :label="t.label"><span class="tabular-nums">{{ t.price }}</span></UiDetail>
                </dl>
                <p class="mt-3 text-xs text-on-surface-variant">Cada faixa vale só para os envelopes dela.</p>
                <template v-if="usage.price.link !== null">
                    <p class="mt-6 mb-2 text-sm font-medium text-on-surface-variant">Links curtos</p>
                    <dl class="space-y-2.5 text-sm">
                        <UiDetail label="Cada link criado"><span class="tabular-nums">{{ money(usage.price.link) }}</span></UiDetail>
                        <UiDetail label="Final personalizado, por mês"><span class="tabular-nums">{{ money(usage.price.custom_link) }}</span></UiDetail>
                    </dl>
                </template>
            </div>
        </div>
    </UiCard>

    <UiCard v-if="usage.overage && !usage.on" title="Excedente">
        <div class="space-y-4">
            <UiSwitch v-model="overage" :disabled="readonly || busy || (!usage.overage.on && !!usage.overage.blocker)" label="Continuar enviando depois do limite do plano" :description="`Cada envelope além do limite custa ${money(usage.price.overage)}, numa fatura separada da mensalidade.`" />
            <p v-if="usage.overage.blocker && !usage.overage.on" class="text-sm text-on-surface-variant">{{ usage.overage.blocker }}</p>
            <p v-if="usage.overage.on && month" class="text-sm">
                Neste mês, até agora: <b>{{ month.envelopes === 1 ? '1 excedente' : `${month.envelopes.toLocaleString('pt-BR')} excedentes` }}</b>, {{ money(month.amount) }}.
                <span class="text-on-surface-variant">A fatura fecha em {{ closes }}.<template v-if="small"> Abaixo de {{ money(usage.price.minimum) }}, o valor passa para o mês seguinte.</template></span>
            </p>
        </div>
    </UiCard>

    <UiCard v-if="usage.card || usage.on || usage.invoices.length" title="Faturas do uso" :padded="false">
        <template v-if="!readonly" #actions>
            <UiButton v-if="usage.card && !usage.card.needed" variant="ghost" :loading="busy" @click="removeCard">Remover cartão</UiButton>
            <UiButton variant="secondary" @click="mode = 'card'">{{ usage.card ? 'Trocar cartão' : 'Cadastrar cartão' }}</UiButton>
        </template>
        <p class="px-4 pb-4 text-sm text-on-surface-variant sm:px-6">{{ usage.card ? `Cobradas no cartão ${usage.card.label}.` : 'Nenhum cartão cadastrado.' }}<template v-if="!usage.invoices.length"> A primeira fatura fecha em {{ closes }}.</template></p>
        <UiTableScroll v-if="usage.invoices.length" label="Faturas do uso">
            <table class="ods-table">
                <thead>
                    <tr>
                        <th>Mês</th>
                        <th class="hidden text-right sm:table-cell">Envelopes</th>
                        <th class="text-right">Total</th>
                        <th class="hidden md:table-cell">Situação</th>
                        <th class="w-0"><span class="sr-only">Detalhes</span></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="i in invoices" :key="i.id">
                        <td class="w-full max-w-0">
                            <p class="first-letter:uppercase">{{ monthName(i.month) }}<template v-if="i.kind === 'overage'"> (excedente)</template></p>
                            <p class="mt-1 md:hidden"><UiBadge :tone="TONES[i.status]">{{ i.status_label }}</UiBadge></p>
                        </td>
                        <td class="hidden text-right tabular-nums sm:table-cell">{{ i.envelopes.toLocaleString('pt-BR') }}</td>
                        <td class="text-right whitespace-nowrap tabular-nums">{{ money(i.total) }}</td>
                        <td class="hidden whitespace-nowrap md:table-cell"><UiBadge v-tooltip="invoiceNote(i, cardLabel)" :tone="TONES[i.status]">{{ i.status_label }}</UiBadge></td>
                        <td class="text-right whitespace-nowrap">
                            <UiButton variant="link" @click="invoiceId = i.id">{{ i.payable && !readonly ? 'Pagar' : 'Ver' }}<span class="sr-only"> a fatura de {{ monthName(i.month) }}</span></UiButton>
                        </td>
                    </tr>
                </tbody>
            </table>
        </UiTableScroll>
        <template v-if="usage.invoices.length > invoices.length || all" #footer>
            <UiButton variant="ghost" :aria-expanded="all" @click="all = !all">{{ all ? 'Mostrar menos' : `Ver todas as ${usage.invoices.length} faturas` }}</UiButton>
        </template>
    </UiCard>

    <UsageDialog :mode="mode" :usage="usage" :plan-name="planName" :document="document" :phone="phone" @close="mode = null" />
    <UsageInvoiceDialog :invoice="invoice" :card="cardLabel" :readonly="readonly" @close="invoiceId = null" @card="((invoiceId = null), (mode = 'card'))" />
    <UiModal v-model:open="leaveOpen" title="Cancelar o Pague pelo uso?" size="md">
        <div class="space-y-3 text-sm">
            <p v-if="usage.balance.total">O que você já usou e ainda não pagou, <b>{{ money(usage.balance.total) }}</b> até agora, segue para a fatura de {{ closes }}.</p>
            <p v-else>Não há nada a pagar.</p>
            <p class="text-on-surface-variant">
                {{ usage.fallback ? `A conta vai agora para o plano ${usage.fallback}, com os envelopes grátis que restarem neste mês.` : 'O envio de envelopes para agora, até você contratar um plano ou voltar ao Pague pelo uso. Seus envelopes, documentos e modelos continuam disponíveis.' }}
            </p>
            <p v-if="usage.links_after">{{ usage.links_after }}</p>
        </div>
        <template #footer>
            <UiButton variant="ghost" :disabled="busy" @click="leaveOpen = false">Voltar</UiButton>
            <UiButton variant="danger" :loading="busy" @click="leave">Cancelar Pague pelo uso</UiButton>
        </template>
    </UiModal>
</template>
