<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { Check, CreditCard, ExternalLink, Sparkles } from '@lucide/vue';
import SettingsLayout from '@/Layouts/SettingsLayout.vue';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiModal from '@/Components/ui/UiModal.vue';
import UiTooltip from '@/Components/ui/UiTooltip.vue';
import UsageMeter from '@/Components/Superadmin/UsageMeter.vue';
import { formatDate, money } from '@/lib/format';

interface Offer {
    key: string;
    name: string;
    description: string | null;
    badge: string | null;
    benefits: string[];
    cta: string;
    free: boolean;
    purchasable: boolean;
    monthly: { plan_id: number; price: number } | null;
    yearly: { plan_id: number; price: number; per_month: number; savings_pct: number | null; savings_value: number | null; months_free: number | null } | null;
    highlights: string[];
    extras: string[];
    previous: string | null;
}
type Cycle = 'yearly' | 'monthly';

const props = defineProps<{
    account: { name: string; has_document: boolean };
    plan: { id: number; name: string; cycle: string; price: number; free: boolean } | null;
    subscription: { status: string; status_label: string; value: number; next_due_date: string | null; courtesy: boolean } | null;
    pending: { id: number; plan: string | null; cycle: string | null; value: number; created_at: string | null; invoice_url: string | null } | null;
    usage: Record<'envelopes' | 'users' | 'whatsapp' | 'sms', { used: number; limit: number | null }>;
    payments: { id: number; description: string | null; value: number; due_date: string | null; status: string; status_label: string; invoice_url: string | null }[];
    catalog: { offers: Offer[]; max_savings_pct: number | null };
    selected: { plan_id: number; cycle: Cycle } | null;
    checkoutAvailable: boolean;
    supportUrl: string | null;
}>();

// Anual é sempre o ponto de partida; só começa no mensal quando a pessoa escolheu um plano mensal no site.
const cycle = ref<Cycle>(props.selected?.cycle === 'monthly' ? 'monthly' : 'yearly');
const offers = computed(() => props.catalog.offers);
const hasYearly = computed(() => offers.value.some((o) => o.yearly));

/** Plano (id) que vale para o ciclo escolhido; ofertas sem a periodicidade escolhida caem na outra. */
function planFor(o: Offer): { id: number; cycle: Cycle; price: number } | null {
    if (o.free && o.monthly) return { id: o.monthly.plan_id, cycle: 'monthly', price: 0 };
    if (cycle.value === 'yearly' && o.yearly) return { id: o.yearly.plan_id, cycle: 'yearly', price: o.yearly.price };
    if (o.monthly) return { id: o.monthly.plan_id, cycle: 'monthly', price: o.monthly.price };
    if (o.yearly) return { id: o.yearly.plan_id, cycle: 'yearly', price: o.yearly.price };
    return null;
}
const isCurrent = (o: Offer) => !!props.plan && [o.monthly?.plan_id, o.yearly?.plan_id].includes(props.plan.id);
const isCurrentExact = (o: Offer) => !!props.plan && planFor(o)?.id === props.plan.id;
const isSelected = (o: Offer) => !!props.selected && [o.monthly?.plan_id, o.yearly?.plan_id].includes(props.selected.plan_id);
const paidNow = computed(() => !!props.plan && !props.plan.free);

const confirming = ref<{ offer: Offer; plan: { id: number; cycle: Cycle; price: number } } | null>(null);
const form = useForm({ plan_id: 0, document: '' });
function choose(o: Offer) {
    const p = planFor(o);
    if (!p) return;
    form.plan_id = p.id;
    form.clearErrors();
    confirming.value = { offer: o, plan: p };
}
function submit() {
    form.post(route('settings.plan.checkout'), { preserveScroll: true, onSuccess: () => (confirming.value = null) });
}
function cancelPending() {
    router.post(route('settings.plan.cancel'), {}, { preserveScroll: true });
}
const blockedReason = (): string | null => (props.checkoutAvailable ? null : 'A contratação online está indisponível no momento. Fale com o suporte.');
/** Link externo (Asaas, suporte) com o visual do UiButton: o Link do Inertia não serve para outro domínio. */
const extBtn = (variant: 'accent' | 'secondary', size: 'sm' | 'md') => [
    'inline-flex items-center justify-center gap-2 rounded-sm font-medium whitespace-nowrap transition-colors duration-100 border',
    size === 'sm' ? 'h-8 px-3 text-sm' : 'h-10 px-3 text-base',
    variant === 'accent' ? 'bg-accent-600 text-white hover:bg-accent-700 border-transparent' : 'bg-transparent text-ink-900 border-ink-500 hover:bg-ink-050',
];
const cycleLabel = (c: string | null) => (c === 'yearly' ? 'anual' : 'mensal');
const pctYearly = computed(() => props.catalog.max_savings_pct);
</script>

<template>
    <Head title="Plano e cobrança" />
    <SettingsLayout title="Plano e cobrança">
        <div class="grid max-w-6xl gap-6">
            <UiAlert v-if="pending" tone="warning" title="Aguardando pagamento">
                <p>
                    Pedido do plano <b>{{ pending.plan }}</b> ({{ cycleLabel(pending.cycle) }}) de <b>{{ money(pending.value) }}</b>. O novo plano é ativado assim que o pagamento for confirmado; até lá
                    seu plano atual continua valendo.
                </p>
                <div class="mt-3 flex flex-wrap gap-2">
                    <a v-if="pending.invoice_url" :href="pending.invoice_url" target="_blank" rel="noopener" :class="extBtn('accent', 'sm')"><CreditCard :size="16" />Pagar agora</a>
                    <span v-else class="text-sm text-ink-700">O link de pagamento aparece aqui em instantes. Atualize a página.</span>
                    <UiButton variant="ghost" size="sm" @click="cancelPending">Cancelar pedido</UiButton>
                </div>
            </UiAlert>

            <div class="grid gap-4 lg:grid-cols-3">
                <UiCard title="Plano atual" class="lg:col-span-1">
                    <p class="text-2xl font-semibold">{{ plan?.name ?? 'Sem plano' }}</p>
                    <p v-if="plan" class="mt-1 text-sm text-ink-700">
                        <template v-if="plan.free">Gratuito</template>
                        <template v-else>{{ money(plan.price) }} por {{ plan.cycle === 'yearly' ? 'ano' : 'mês' }}</template>
                    </p>
                    <div v-if="subscription" class="mt-4 space-y-1 text-sm">
                        <p>Assinatura: <UiBadge :tone="subscription.status === 'active' ? 'success' : subscription.status === 'overdue' ? 'danger' : 'info'">{{ subscription.status_label }}</UiBadge></p>
                        <p v-if="subscription.next_due_date && !subscription.courtesy" class="text-ink-700">Próximo vencimento: {{ formatDate(subscription.next_due_date) }}</p>
                    </div>
                    <p v-if="paidNow" class="mt-4 text-xs text-ink-700">
                        Para cancelar ou voltar ao plano gratuito, fale com o suporte<template v-if="supportUrl">: <a :href="supportUrl" target="_blank" rel="noopener" class="text-accent-600 hover:underline">abrir o suporte</a></template>.
                    </p>
                </UiCard>
                <div class="grid gap-4 sm:grid-cols-2 lg:col-span-2">
                    <UsageMeter label="Envelopes enviados neste mês" :value="usage.envelopes.used" :max="usage.envelopes.limit" />
                    <UsageMeter label="Usuários" :value="usage.users.used" :max="usage.users.limit" />
                    <UsageMeter label="WhatsApp neste mês" :value="usage.whatsapp.used" :max="usage.whatsapp.limit === 0 ? 0 : usage.whatsapp.limit" />
                    <UsageMeter label="SMS neste mês" :value="usage.sms.used" :max="usage.sms.limit === 0 ? 0 : usage.sms.limit" />
                </div>
            </div>

            <section aria-labelledby="planos-titulo">
                <div class="mb-4 flex flex-wrap items-end justify-between gap-4">
                    <div>
                        <h2 id="planos-titulo" class="text-xl font-semibold">Planos</h2>
                        <p class="text-sm text-ink-700">Preços em reais. A renovação é automática no fim de cada ciclo.</p>
                    </div>
                    <div v-if="hasYearly" class="flex flex-col items-end gap-1">
                        <span v-if="pctYearly" class="rounded-sm bg-success-100 px-2 py-0.5 text-xs font-semibold text-success-600">Economize até {{ pctYearly }}% no plano anual</span>
                        <div class="flex rounded-sm border border-ink-100 bg-ink-050 p-0.5" role="group" aria-label="Periodicidade da cobrança">
                            <button type="button" class="rounded-sm px-4 py-1.5 text-sm" :class="cycle === 'yearly' ? 'bg-white font-semibold shadow-sm' : 'text-ink-700'" :aria-pressed="cycle === 'yearly'" @click="cycle = 'yearly'">Anual</button>
                            <button type="button" class="rounded-sm px-4 py-1.5 text-sm" :class="cycle === 'monthly' ? 'bg-white font-semibold shadow-sm' : 'text-ink-700'" :aria-pressed="cycle === 'monthly'" @click="cycle = 'monthly'">Mensal</button>
                        </div>
                    </div>
                </div>

                <UiAlert v-if="!checkoutAvailable" tone="info" class="mb-4">
                    A contratação online está indisponível no momento.
                    <template v-if="supportUrl"><a :href="supportUrl" target="_blank" rel="noopener" class="font-medium text-accent-600 hover:underline">Fale com o suporte</a> para mudar de plano.</template>
                    <template v-else>Fale com o suporte para mudar de plano.</template>
                </UiAlert>

                <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                    <article
                        v-for="o in offers"
                        :key="o.key"
                        class="relative flex flex-col rounded-lg border bg-white p-5"
                        :class="o.badge || isSelected(o) ? 'border-2 border-accent-600' : 'border-ink-100'"
                    >
                        <span v-if="o.badge" class="absolute -top-3 left-5 rounded-sm bg-accent-600 px-2 py-0.5 text-xs font-semibold text-white">{{ o.badge }}</span>
                        <div class="flex items-start justify-between gap-2">
                            <h3 class="text-lg font-semibold">{{ o.name }}</h3>
                            <UiBadge v-if="isCurrent(o)" tone="success">Seu plano</UiBadge>
                        </div>
                        <p v-if="o.description" class="mt-1 min-h-10 text-sm text-ink-700">{{ o.description }}</p>

                        <div class="mt-4 min-h-24">
                            <template v-if="o.free">
                                <p class="text-2xl font-semibold xl:text-[26px]">Grátis</p>
                                <p class="text-xs text-ink-700">sem cobrança</p>
                            </template>
                            <template v-else-if="cycle === 'yearly' && o.yearly">
                                <p v-if="o.monthly" class="text-sm text-ink-700"><s>{{ money(o.monthly.price) }}/mês</s> no mensal</p>
                                <p class="flex flex-wrap items-baseline gap-x-1">
                                    <span class="text-2xl font-semibold tabular-nums xl:text-[26px]">{{ money(o.yearly.per_month) }}</span><span class="text-sm text-ink-700">/mês</span>
                                </p>
                                <p class="text-xs text-ink-700">{{ money(o.yearly.price) }} cobrados por ano</p>
                                <p v-if="o.yearly.savings_pct" class="mt-1 text-xs font-semibold text-success-600">
                                    Economize {{ o.yearly.savings_pct }}% ({{ money(o.yearly.savings_value) }} por ano)<template v-if="o.yearly.months_free"> · {{ o.yearly.months_free }} {{ o.yearly.months_free === 1 ? 'mês grátis' : 'meses grátis' }}</template>
                                </p>
                            </template>
                            <template v-else-if="o.monthly">
                                <p class="flex flex-wrap items-baseline gap-x-1"><span class="text-2xl font-semibold tabular-nums xl:text-[26px]">{{ money(o.monthly.price) }}</span><span class="text-sm text-ink-700">/mês</span></p>
                                <p class="text-xs text-ink-700">cobrança mensal</p>
                                <p v-if="o.yearly?.savings_pct" class="mt-1 text-xs text-success-600">No anual: {{ money(o.yearly.per_month) }}/mês (economize {{ o.yearly.savings_pct }}%)</p>
                            </template>
                            <template v-else-if="o.yearly">
                                <p class="flex flex-wrap items-baseline gap-x-1"><span class="text-2xl font-semibold tabular-nums xl:text-[26px]">{{ money(o.yearly.per_month) }}</span><span class="text-sm text-ink-700">/mês</span></p>
                                <p class="text-xs text-ink-700">{{ money(o.yearly.price) }} cobrados por ano · só anual</p>
                            </template>
                        </div>

                        <div class="mt-4">
                            <UiButton v-if="isCurrentExact(o)" block disabled>Plano atual</UiButton>
                            <UiButton v-else-if="o.free" block disabled>{{ paidNow ? 'Pelo suporte' : 'Plano gratuito' }}</UiButton>
                            <a v-else-if="!o.purchasable && supportUrl" :href="supportUrl" target="_blank" rel="noopener" :class="[extBtn('secondary', 'md'), 'w-full']">Fale com a gente</a>
                            <UiButton v-else-if="!o.purchasable" block disabled>Fale com a gente</UiButton>
                            <UiTooltip v-else-if="blockedReason()" :text="blockedReason()" class="block">
                                <UiButton block variant="accent" disabled>{{ paidNow ? 'Mudar para este plano' : 'Contratar' }}</UiButton>
                            </UiTooltip>
                            <UiButton v-else block variant="accent" @click="choose(o)">{{ paidNow || isCurrent(o) ? 'Mudar para este plano' : 'Contratar' }}</UiButton>
                        </div>

                        <ul class="mt-5 space-y-2 border-t border-ink-100 pt-4 text-sm">
                            <li v-for="h in o.highlights" :key="h" class="flex gap-2"><Check :size="16" class="mt-0.5 shrink-0 text-accent-600" />{{ h }}</li>
                        </ul>
                        <template v-if="o.extras.length || o.benefits.length">
                            <p class="mt-4 text-xs font-semibold text-ink-700">{{ o.previous ? `Tudo do ${o.previous}, e mais:` : 'Inclui:' }}</p>
                            <ul class="mt-2 space-y-2 text-sm">
                                <li v-for="x in [...o.extras, ...o.benefits]" :key="x" class="flex gap-2"><Sparkles :size="16" class="mt-0.5 shrink-0 text-accent-600" />{{ x }}</li>
                            </ul>
                        </template>
                    </article>
                </div>
                <p class="mt-3 text-xs text-ink-700">
                    O pagamento é feito na página segura do Asaas, por Pix, boleto ou cartão de crédito. O novo plano é ativado automaticamente quando o pagamento é confirmado.
                </p>
            </section>

            <UiCard v-if="payments.length" title="Cobranças" :padded="false">
                <div class="overflow-x-auto">
                    <table class="ods-table">
                        <thead><tr><th>Descrição</th><th>Vencimento</th><th class="text-right">Valor</th><th>Situação</th><th class="w-24"></th></tr></thead>
                        <tbody>
                            <tr v-for="p in payments" :key="p.id">
                                <td>{{ p.description ?? '—' }}</td>
                                <td class="whitespace-nowrap">{{ formatDate(p.due_date) }}</td>
                                <td class="text-right tabular-nums">{{ money(p.value) }}</td>
                                <td><UiBadge :tone="p.status === 'received' ? 'success' : p.status === 'overdue' ? 'danger' : p.status === 'pending' ? 'warning' : 'neutral'">{{ p.status_label }}</UiBadge></td>
                                <td class="text-right">
                                    <a v-if="p.invoice_url" :href="p.invoice_url" target="_blank" rel="noopener" class="inline-flex items-center gap-1 text-sm font-medium text-accent-600 hover:underline">Pagar<ExternalLink :size="14" /></a>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </UiCard>
        </div>

        <UiModal :open="!!confirming" title="Confirmar contratação" size="sm" @update:open="(v: boolean) => !v && (confirming = null)">
            <form v-if="confirming" id="checkout-form" class="space-y-4" @submit.prevent="submit">
                <div class="rounded-lg bg-surface-muted p-4">
                    <p class="text-sm text-ink-700">Plano {{ confirming.plan.cycle === 'yearly' ? 'anual' : 'mensal' }}</p>
                    <p class="text-lg font-semibold">{{ confirming.offer.name }}</p>
                    <p class="mt-1 text-sm">
                        <b>{{ money(confirming.plan.price) }}</b> por {{ confirming.plan.cycle === 'yearly' ? 'ano' : 'mês' }}, com renovação automática.
                    </p>
                    <p v-if="confirming.plan.cycle === 'yearly' && confirming.offer.yearly?.savings_pct" class="mt-1 text-xs font-semibold text-success-600">
                        Você economiza {{ money(confirming.offer.yearly.savings_value) }} por ano em relação ao mensal.
                    </p>
                </div>
                <UiInput v-if="!account.has_document" v-model="form.document" label="CPF ou CNPJ da conta" required inputmode="numeric" placeholder="Somente números" :error="form.errors.document" help="Usado na cobrança e no cadastro do pagador." />
                <p class="text-sm text-ink-700">Você será levado à página de pagamento para escolher Pix, boleto ou cartão. Seu plano atual continua valendo até o pagamento ser confirmado.</p>
                <p v-if="form.errors.plan_id" class="text-sm text-danger-600">{{ form.errors.plan_id }}</p>
            </form>
            <template #footer>
                <UiButton variant="ghost" @click="confirming = null">Voltar</UiButton>
                <UiButton variant="accent" type="submit" form="checkout-form" :loading="form.processing">Ir para o pagamento</UiButton>
            </template>
        </UiModal>
    </SettingsLayout>
</template>
