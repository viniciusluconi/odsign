<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { Check, ChevronDown, Clock, CreditCard, ExternalLink } from '@/icons';
import SettingsLayout from '@/Layouts/SettingsLayout.vue';
import PlanCompare from '@/Components/Plans/PlanCompare.vue';
import PlanIncluded from '@/Components/Plans/PlanIncluded.vue';
import PlanQuotas from '@/Components/Plans/PlanQuotas.vue';
import { unlimitedPhrase, type PlanComparison, type PlanIncluded as Included, type PlanQuota, type PlanUnlimited } from '@/Components/Plans/plans';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import UiCollapse from '@/Components/ui/UiCollapse.vue';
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
    // Plano gratuito de entrada: vale este número de dias, só no cadastro.
    free_days?: number | null;
    purchasable: boolean;
    // price já com o desconto do plano (list_price = de tabela); trial_days = teste grátis do ciclo (0 = sem teste).
    monthly: { plan_id: number; price: number; list_price: number; discount_pct: number; trial_days: number } | null;
    yearly: { plan_id: number; price: number; list_price: number; discount_pct: number; trial_days: number; per_month: number; savings_pct: number | null; savings_value: number | null; months_free: number | null } | null;
    highlights: string[];
    // Limites do cartão (os ilimitados em destaque) e "Tudo do plano anterior, e mais", sem o que vale em todos os planos.
    quotas: PlanQuota[];
    extras: string[];
    previous: string | null;
}
type Cycle = 'yearly' | 'monthly';

const props = defineProps<{
    account: { name: string; has_document: boolean };
    plan: { id: number; name: string; cycle: string; price: number; free: boolean } | null;
    // coupon: cupom da contratação (vale em todas as renovações enquanto plano e ciclo forem mantidos).
    subscription: { status: string; status_label: string; value: number; next_due_date: string | null; courtesy: boolean; coupon: { code: string; pct: number; discount: number } | null } | null;
    pending: { id: number; plan: string | null; cycle: string | null; value: number; coupon: { code: string; pct: number; discount: number } | null; created_at: string | null; invoice_url: string | null } | null;
    usage: Record<'envelopes' | 'users' | 'whatsapp' | 'sms', { used: number; limit: number | null }>;
    payments: { id: number; description: string | null; value: number; due_date: string | null; status: string; status_label: string; invoice_url: string | null; checkout: boolean }[];
    // included/comparison: "Incluído em todos os planos" e o comparativo (só o que muda), os mesmos do site.
    catalog: { offers: Offer[]; max_savings_pct: number | null; comparison?: PlanComparison; included?: Included; unlimited?: PlanUnlimited };
    selected: { plan_id: number; cycle: Cycle } | null;
    // Cupom vindo de um link (?cupom=): segue para a página de pagamento, que confere e aplica.
    coupon: string | null;
    checkoutAvailable: boolean;
    supportUrl: string | null;
    trial: { plan_id: number; plan: string | null; cycle: string | null; until: string | null; days_left: number | null; fallback: string | null } | null;
    trialEnded: { plan: string | null } | null;
    trialAvailable: boolean;
    freePeriod: { until: string; days_left: number | null; ended: boolean } | null;
    awaitingPlan: { reason: string | null; plan: string | null } | null;
    // Cancelar plano: até quando o plano segue (o vencimento já pago; com a mensalidade vencida, hoje) e o que vem depois.
    cancellation: { ends_at: string; unpaid: boolean; fallback: string | null; pending: string | null } | null;
    // Plano já cancelado, ainda em vigor até `until` (sem renovação); `resumable`: dá para desfazer (até o último dia), com a
    // próxima cobrança de `value` em `resume_due`.
    canceled: { plan: string | null; until: string | null; canceled_at: string | null; fallback: string | null; resumable: boolean; resume_due: string; value: number } | null;
}>();

// Anual é sempre o ponto de partida; só começa no mensal quando a pessoa escolheu um plano mensal no site.
const cycle = ref<Cycle>(props.selected?.cycle === 'monthly' ? 'monthly' : 'yearly');
const offers = computed(() => props.catalog.offers);
const hasYearly = computed(() => offers.value.some((o) => o.yearly));

/** Plano (id) que vale para o ciclo escolhido; ofertas sem a periodicidade escolhida caem na outra. */
function planFor(o: Offer): { id: number; cycle: Cycle; price: number; trial_days: number } | null {
    if (o.free && o.monthly) return { id: o.monthly.plan_id, cycle: 'monthly', price: 0, trial_days: 0 };
    if (cycle.value === 'yearly' && o.yearly) return { id: o.yearly.plan_id, cycle: 'yearly', price: o.yearly.price, trial_days: o.yearly.trial_days };
    if (o.monthly) return { id: o.monthly.plan_id, cycle: 'monthly', price: o.monthly.price, trial_days: o.monthly.trial_days };
    if (o.yearly) return { id: o.yearly.plan_id, cycle: 'yearly', price: o.yearly.price, trial_days: o.yearly.trial_days };
    return null;
}
const isCurrent = (o: Offer) => !!props.plan && [o.monthly?.plan_id, o.yearly?.plan_id].includes(props.plan.id);
// No teste grátis (ou com ele encerrado sem assinatura) o plano atual também se contrata: é assim que o teste vira assinatura.
const buysCurrent = computed(() => !!props.trial || !!props.trialEnded);
// Envios pausados até assinar um plano pago (teste grátis ou dias grátis encerrados), quando a conta ainda não foi suspensa.
const paused = computed(() => !props.awaitingPlan && (!!props.trialEnded || !!props.freePeriod?.ended));
const isCurrentExact = (o: Offer) => !!props.plan && planFor(o)?.id === props.plan.id && !buysCurrent.value;
const isSelected = (o: Offer) => !!props.selected && [o.monthly?.plan_id, o.yearly?.plan_id].includes(props.selected.plan_id);
const paidNow = computed(() => !!props.plan && !props.plan.free && !buysCurrent.value);
/** Dias de teste grátis que a conta pode usar neste cartão (0 = sem teste ou já usado). */
const trialFor = (o: Offer) => (props.trialAvailable && o.purchasable && !o.free && !isCurrent(o) ? (planFor(o)?.trial_days ?? 0) : 0);
const days = (n: number) => (n === 1 ? '1 dia' : `${n} dias`);

// Teste grátis: confirmação antes de começar (é um por conta).
const trialOffer = ref<Offer | null>(null);
const trialOpen = computed({ get: () => !!trialOffer.value, set: (v) => !v && (trialOffer.value = null) });
const starting = ref(false);
function startTrial() {
    const p = trialOffer.value && planFor(trialOffer.value);
    if (!p) return;
    router.post(route('settings.plan.trial'), { plan_id: p.id }, {
        preserveScroll: true,
        onStart: () => (starting.value = true),
        onFinish: () => ((starting.value = false), (trialOffer.value = null)),
    });
}

/** Contratar leva à página de pagamento do app (cartão, Pix ou boleto), com o plano e o ciclo escolhidos. */
function choose(o: Offer) {
    const p = planFor(o);
    if (p) router.visit(route('settings.plan.payment', props.coupon ? { plano: p.id, cupom: props.coupon } : { plano: p.id }));
}
function cancelPending() {
    router.post(route('settings.plan.cancel'), {}, { preserveScroll: true });
}

// Cancelar o plano: confirmação com o que acontece (a cobrança recorrente para na hora e o plano segue até o vencimento pago).
// No "acessar como", o botão não aparece (cancelar é decisão do próprio cliente; o servidor também recusa).
const impersonating = computed(() => !!usePage().props.auth.impersonating);
const cancelOpen = ref(false);
const canceling = ref(false);
function cancelPlan() {
    router.post(route('settings.plan.cancel-subscription'), {}, {
        preserveScroll: true,
        onStart: () => (canceling.value = true),
        onFinish: () => ((canceling.value = false), (cancelOpen.value = false)),
    });
}

// Desfazer o cancelamento (até o último dia): a renovação volta como antes, com a próxima cobrança no vencimento de sempre.
const resumeOpen = ref(false);
const resuming = ref(false);
function resumePlan() {
    router.post(route('settings.plan.resume'), {}, {
        preserveScroll: true,
        onStart: () => (resuming.value = true),
        onFinish: () => ((resuming.value = false), (resumeOpen.value = false)),
    });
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

// O que vale em todos os planos (destaque do título e "Incluído em todos os planos") e o comparativo, aberto sob demanda.
const allUnlimited = computed(() => unlimitedPhrase(props.catalog.unlimited));
const included = computed(() => props.catalog.included ?? null);
const hasIncluded = computed(() => !!included.value && (included.value.highlights.length > 0 || Object.keys(included.value.groups).length > 0));
const comparison = computed(() => props.catalog.comparison ?? {});
const hasComparison = computed(() => offers.value.length > 1 && Object.keys(comparison.value).length > 0);
const compareOpen = ref(false);
const comparePlans = computed(() => offers.value.map((o) => ({ key: o.key, name: o.name, badge: o.badge, current: isCurrent(o) })));
function showIncluded() {
    document.getElementById('incluido-planos')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
}
</script>

<template>
    <Head title="Plano e cobrança" />
    <SettingsLayout title="Plano e cobrança">
        <div class="grid max-w-6xl grid-cols-1 gap-6">
            <UiAlert v-if="pending" tone="warning" title="Aguardando pagamento">
                <p>
                    Pedido do plano <b>{{ pending.plan }}</b> ({{ cycleLabel(pending.cycle) }}) de <b>{{ money(pending.value) }}</b><template v-if="pending.coupon">, com o cupom {{ pending.coupon.code }}</template>. O novo plano é ativado assim que o pagamento for confirmado; até lá
                    seu plano atual continua valendo.
                </p>
                <div class="mt-3 flex flex-wrap gap-2">
                    <Link :href="route('settings.plan.payment')" :class="extBtn('accent', 'sm')"><CreditCard :size="18" />Pagar agora</Link>
                    <UiButton variant="ghost" size="sm" @click="cancelPending">Cancelar pedido</UiButton>
                </div>
            </UiAlert>

            <UiAlert v-if="canceled" tone="warning" title="Plano cancelado">
                <p>
                    Você continua com o plano <b>{{ canceled.plan }}</b>, com todos os recursos, até <b>{{ formatDate(canceled.until) }}</b>. A cobrança recorrente já foi cancelada:
                    nenhuma nova cobrança será feita.
                    {{ canceled.fallback ? `Depois dessa data, a conta vai para o plano ${canceled.fallback}.` : 'Depois dessa data, a conta fica suspensa até contratar um plano; seus envelopes, documentos e modelos continuam guardados.' }}
                </p>
                <template v-if="canceled.resumable && !impersonating">
                    <p class="mt-2">Mudou de ideia? Desfaça o cancelamento até {{ formatDate(canceled.until) }}: a renovação volta como antes, sem perder nenhum dia.</p>
                    <div class="mt-3"><UiButton variant="accent" size="sm" @click="resumeOpen = true">Desfazer cancelamento</UiButton></div>
                </template>
            </UiAlert>

            <UiAlert v-if="trial" tone="info" :title="`Teste grátis do plano ${trial.plan}`">
                <p>
                    <template v-if="trial.days_left === 1">Hoje é o último dia do teste.</template>
                    <template v-else>Faltam <b>{{ trial.days_left }} dias</b> (vai até {{ formatDate(trial.until) }}).</template>
                    Assine para continuar com o plano sem interrupção; sem assinatura, a conta
                    {{ trial.fallback ? `volta ao plano ${trial.fallback}` : 'para de enviar envelopes' }} no fim do teste. Ao assinar, a cobrança começa no dia e o teste termina.
                </p>
                <div v-if="checkoutAvailable" class="mt-3">
                    <Link :href="route('settings.plan.payment', { plano: trial.plan_id })" :class="extBtn('accent', 'sm')"><CreditCard :size="18" />Assinar agora</Link>
                </div>
            </UiAlert>
            <UiAlert v-else-if="awaitingPlan" tone="danger" title="Conta suspensa">
                <p>
                    {{
                        awaitingPlan.reason === 'trial'
                            ? 'O teste grátis terminou sem um plano pago.'
                            : awaitingPlan.reason === 'canceled'
                              ? `O plano ${awaitingPlan.plan ?? ''} foi cancelado e o período pago terminou.`
                              : `Os dias grátis do plano ${awaitingPlan.plan ?? 'gratuito'} terminaram.`
                    }}
                    Para reativar a conta, contrate um dos planos pagos abaixo: assim que o pagamento for confirmado, tudo volta a funcionar. Seus envelopes, documentos e
                    modelos continuam guardados.
                </p>
            </UiAlert>
            <UiAlert v-else-if="paused" tone="warning" :title="trialEnded ? 'Seu teste grátis terminou' : 'Seus dias grátis terminaram'">
                <p>
                    Para voltar a enviar envelopes, contrate um dos planos pagos abaixo. Tudo o que você já enviou continua disponível, e quem recebeu um envelope ainda pode
                    assinar.
                </p>
            </UiAlert>
            <UiAlert v-else-if="freePeriod && (freePeriod.days_left ?? 99) <= 7" tone="info" title="Seus dias grátis estão acabando">
                <p>
                    O plano {{ plan?.name }} é grátis até <b>{{ formatDate(freePeriod.until) }}</b><template v-if="freePeriod.days_left === 1"> (hoje é o último dia)</template> e
                    não é renovado. Contrate um plano para continuar: sem ele, a conta é suspensa no dia seguinte.
                </p>
            </UiAlert>

            <div class="grid grid-cols-1 gap-4 lg:grid-cols-3">
                <UiCard title="Plano atual" class="lg:col-span-1">
                    <p class="font-display text-2xl font-semibold">{{ plan?.name ?? 'Sem plano' }}</p>
                    <p v-if="plan" class="mt-1 text-sm text-ink-700">
                        <template v-if="awaitingPlan">Conta suspensa até contratar um plano pago</template>
                        <template v-else-if="plan.free && freePeriod?.ended">Dias grátis encerrados: contrate um plano para continuar</template>
                        <template v-else-if="plan.free && freePeriod">Grátis até {{ formatDate(freePeriod.until) }}<template v-if="freePeriod.days_left"> ({{ freePeriod.days_left === 1 ? 'último dia' : `${freePeriod.days_left} dias restantes` }})</template></template>
                        <template v-else-if="plan.free">Gratuito</template>
                        <template v-else>{{ money(plan.price) }} por {{ plan.cycle === 'yearly' ? 'ano' : 'mês' }}</template>
                    </p>
                    <div v-if="subscription" class="mt-4 space-y-1 text-sm">
                        <p v-if="canceled">Assinatura: <UiBadge tone="warning">Cancelada</UiBadge></p>
                        <p v-else>Assinatura: <UiBadge :tone="subscription.status === 'active' ? 'success' : subscription.status === 'overdue' ? 'danger' : 'info'">{{ subscription.status_label }}</UiBadge></p>
                        <p v-if="trial" class="text-ink-700">Até {{ formatDate(trial.until) }}, sem cobrança</p>
                        <p v-else-if="canceled" class="text-ink-700">Acesso até {{ formatDate(canceled.until) }}, sem renovação</p>
                        <p v-else-if="subscription.next_due_date && !subscription.courtesy" class="text-ink-700">Próximo vencimento: {{ formatDate(subscription.next_due_date) }}</p>
                        <p v-if="subscription.coupon && !trial" class="text-ink-700">Cupom {{ subscription.coupon.code }} ({{ subscription.coupon.pct }}% de desconto), em todas as renovações deste plano e ciclo</p>
                    </div>
                    <p v-else-if="trialEnded" class="mt-4 text-sm text-ink-700">Teste grátis encerrado: envio de envelopes pausado até assinar.</p>
                    <div v-if="cancellation && !impersonating" class="mt-4">
                        <UiButton variant="ghost" size="sm" class="-ml-3" @click="cancelOpen = true">Cancelar plano</UiButton>
                    </div>
                </UiCard>
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:col-span-2">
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
                        <p class="text-sm text-ink-700">
                            <b v-if="allUnlimited" class="font-semibold text-accent-600">{{ allUnlimited }} em todos os planos. </b>Preços em reais. A renovação é automática no fim de cada ciclo.
                        </p>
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

                <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-4">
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
                                <p class="font-display text-2xl font-semibold xl:text-[26px]">Grátis</p>
                                <p class="text-xs text-ink-700">por {{ days(o.free_days ?? 30) }}, só no cadastro</p>
                            </template>
                            <template v-else-if="cycle === 'yearly' && o.yearly">
                                <p v-if="o.yearly.discount_pct" class="mb-1"><span class="rounded-sm bg-success-100 px-2 py-0.5 text-xs font-semibold text-success-600">{{ o.yearly.discount_pct }}% de desconto</span></p>
                                <p v-if="o.monthly" class="text-sm text-ink-700"><s>{{ money(o.monthly.price) }}/mês</s> no mensal</p>
                                <p class="flex flex-wrap items-baseline gap-x-1">
                                    <span class="font-display text-2xl font-semibold tabular-nums xl:text-[26px]">{{ money(o.yearly.per_month) }}</span><span class="text-sm text-ink-700">/mês</span>
                                </p>
                                <p class="text-xs text-ink-700">
                                    {{ money(o.yearly.price) }} cobrados por ano<template v-if="o.yearly.discount_pct"> (de <s>{{ money(o.yearly.list_price) }}</s>)</template>
                                </p>
                                <p v-if="o.yearly.savings_pct" class="mt-1 text-xs font-semibold text-success-600">
                                    Economize {{ o.yearly.savings_pct }}% ({{ money(o.yearly.savings_value) }} por ano)<template v-if="o.yearly.months_free"> · {{ o.yearly.months_free }} {{ o.yearly.months_free === 1 ? 'mês grátis' : 'meses grátis' }}</template>
                                </p>
                            </template>
                            <template v-else-if="o.monthly">
                                <p v-if="o.monthly.discount_pct" class="mb-1"><span class="rounded-sm bg-success-100 px-2 py-0.5 text-xs font-semibold text-success-600">{{ o.monthly.discount_pct }}% de desconto</span></p>
                                <p class="flex flex-wrap items-baseline gap-x-1"><span class="font-display text-2xl font-semibold tabular-nums xl:text-[26px]">{{ money(o.monthly.price) }}</span><span class="text-sm text-ink-700">/mês</span></p>
                                <p class="text-xs text-ink-700"><template v-if="o.monthly.discount_pct"><s>{{ money(o.monthly.list_price) }}/mês</s> · </template>cobrança mensal</p>
                                <p v-if="o.yearly?.savings_pct" class="mt-1 text-xs text-success-600">No anual: {{ money(o.yearly.per_month) }}/mês (economize {{ o.yearly.savings_pct }}%)</p>
                            </template>
                            <template v-else-if="o.yearly">
                                <p v-if="o.yearly.discount_pct" class="mb-1"><span class="rounded-sm bg-success-100 px-2 py-0.5 text-xs font-semibold text-success-600">{{ o.yearly.discount_pct }}% de desconto</span></p>
                                <p class="flex flex-wrap items-baseline gap-x-1"><span class="font-display text-2xl font-semibold tabular-nums xl:text-[26px]">{{ money(o.yearly.per_month) }}</span><span class="text-sm text-ink-700">/mês</span></p>
                                <p class="text-xs text-ink-700">
                                    {{ money(o.yearly.price) }} cobrados por ano<template v-if="o.yearly.discount_pct"> (de <s>{{ money(o.yearly.list_price) }}</s>)</template> · só anual
                                </p>
                            </template>
                            <p v-if="trialFor(o)" class="mt-2 flex items-center gap-1 text-xs font-semibold text-accent-600"><Clock :size="16" />{{ days(trialFor(o)) }} grátis, sem cartão</p>
                        </div>

                        <div class="mt-4">
                            <UiButton v-if="isCurrentExact(o)" block disabled>Plano atual</UiButton>
                            <UiButton v-else-if="o.free" block disabled>Só no cadastro</UiButton>
                            <a v-else-if="!o.purchasable && supportUrl" :href="supportUrl" target="_blank" rel="noopener" :class="[extBtn('secondary', 'md'), 'w-full']">Fale com a gente</a>
                            <UiButton v-else-if="!o.purchasable" block disabled>Fale com a gente</UiButton>
                            <template v-else-if="trialFor(o)">
                                <UiButton block variant="accent" @click="trialOffer = o">Testar grátis por {{ days(trialFor(o)) }}</UiButton>
                                <button v-if="!blockedReason()" type="button" class="mt-2 w-full text-center text-sm font-medium text-accent-600 hover:underline" @click="choose(o)">ou contratar agora</button>
                            </template>
                            <UiTooltip v-else-if="blockedReason()" :text="blockedReason()" class="block">
                                <UiButton block variant="accent" disabled>{{ buysCurrent && isCurrent(o) ? 'Assinar este plano' : paidNow ? 'Mudar para este plano' : 'Contratar' }}</UiButton>
                            </UiTooltip>
                            <UiButton v-else block variant="accent" @click="choose(o)">{{ buysCurrent && isCurrent(o) ? 'Assinar este plano' : paidNow || isCurrent(o) ? 'Mudar para este plano' : 'Contratar' }}</UiButton>
                        </div>

                        <PlanQuotas :quotas="o.quotas ?? []" class="mt-5 border-t border-ink-100 pt-4" />
                        <template v-if="!o.previous || o.extras.length || o.benefits.length">
                            <p class="mt-4 text-xs font-semibold text-ink-700">{{ o.previous ? `Tudo do ${o.previous}, e mais:` : 'Inclui:' }}</p>
                            <ul class="mt-2 space-y-2 text-sm">
                                <li v-if="!o.previous && hasIncluded" class="flex gap-2">
                                    <Check :size="18" class="shrink-0 text-accent-600" /><button type="button" class="text-left font-medium text-accent-600 hover:underline" @click="showIncluded">Tudo o que vem em todos os planos</button>
                                </li>
                                <li v-for="x in [...o.extras, ...o.benefits]" :key="x" class="flex gap-2"><Check :size="18" class="shrink-0 text-accent-600" />{{ x }}</li>
                            </ul>
                        </template>
                    </article>
                </div>
                <p class="mt-3 text-xs text-ink-700">
                    O pagamento é feito aqui mesmo, por cartão de crédito, Pix ou boleto, processado com segurança pelo Asaas. O novo plano é ativado automaticamente quando o pagamento é confirmado.
                </p>

                <div v-if="hasIncluded && included" id="incluido-planos" class="mt-6 scroll-mt-24"><PlanIncluded :included="included" /></div>

                <UiCard v-if="hasComparison" class="mt-6" :padded="false">
                    <button
                        type="button"
                        class="flex w-full items-center justify-between gap-3 px-4 py-3 text-left sm:px-5"
                        :aria-expanded="compareOpen"
                        aria-controls="comparativo-planos"
                        @click="compareOpen = !compareOpen"
                    >
                        <span>
                            <span class="block text-base font-semibold">Compare os planos</span>
                            <span class="block text-sm text-ink-700">Só o que muda de um plano para outro.</span>
                        </span>
                        <ChevronDown :size="20" class="shrink-0 text-ink-500 transition-transform duration-200" :class="{ 'rotate-180': compareOpen }" />
                    </button>
                    <UiCollapse id="comparativo-planos" :open="compareOpen">
                        <div class="border-t border-ink-100"><PlanCompare :plans="comparePlans" :comparison="comparison" /></div>
                    </UiCollapse>
                </UiCard>
            </section>

            <UiCard v-if="payments.length" title="Cobranças" :padded="false">
                <div class="relative overflow-x-auto">
                    <table class="ods-table">
                        <thead><tr><th>Descrição</th><th>Vencimento</th><th class="text-right">Valor</th><th>Situação</th><th class="w-24"></th></tr></thead>
                        <tbody>
                            <tr v-for="p in payments" :key="p.id">
                                <td>{{ p.description ?? '—' }}</td>
                                <td class="whitespace-nowrap">{{ formatDate(p.due_date) }}</td>
                                <td class="text-right tabular-nums">{{ money(p.value) }}</td>
                                <td><UiBadge :tone="p.status === 'received' ? 'success' : p.status === 'overdue' ? 'danger' : p.status === 'pending' ? 'warning' : 'neutral'">{{ p.status_label }}</UiBadge></td>
                                <td class="text-right">
                                    <Link v-if="p.checkout" :href="route('settings.plan.payment')" class="text-sm font-medium text-accent-600 hover:underline">Pagar</Link>
                                    <a v-else-if="p.invoice_url" :href="p.invoice_url" target="_blank" rel="noopener" class="inline-flex items-center gap-1 text-sm font-medium text-accent-600 hover:underline">Pagar<ExternalLink :size="16" /></a>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </UiCard>
        </div>

        <UiModal v-model:open="cancelOpen" :title="`Cancelar o plano ${plan?.name ?? ''}?`" size="md">
            <div v-if="cancellation" class="space-y-3 text-sm">
                <p v-if="cancellation.unpaid">
                    A mensalidade em aberto não foi paga. Ao cancelar, a cobrança recorrente e essa mensalidade são canceladas, e o acesso ao plano {{ plan?.name }} vai até
                    hoje, <b>{{ formatDate(cancellation.ends_at) }}</b>.
                </p>
                <p v-else>
                    A cobrança recorrente é cancelada agora e nenhuma nova cobrança será feita. Você continua com o plano {{ plan?.name }}, com todos os recursos, até
                    <b>{{ formatDate(cancellation.ends_at) }}</b>, o vencimento do período já pago.
                </p>
                <p class="text-ink-700">
                    {{ cancellation.fallback ? `Depois dessa data, a conta vai para o plano ${cancellation.fallback}.` : 'Depois dessa data, a conta fica suspensa até você contratar um plano. Seus envelopes, documentos e modelos continuam guardados.' }}
                </p>
                <p v-if="cancellation.pending" class="text-ink-700">O pedido do plano {{ cancellation.pending }} que aguarda pagamento também é cancelado.</p>
            </div>
            <template #footer>
                <UiButton variant="ghost" :disabled="canceling" @click="cancelOpen = false">Manter o plano</UiButton>
                <UiButton variant="danger" :loading="canceling" @click="cancelPlan">Cancelar plano</UiButton>
            </template>
        </UiModal>

        <UiModal v-model:open="resumeOpen" title="Desfazer o cancelamento?" size="md">
            <div v-if="canceled" class="space-y-3 text-sm">
                <p>
                    O plano {{ canceled.plan }} volta a renovar automaticamente, como antes: a próxima cobrança, de <b>{{ money(canceled.value) }}</b>, vence em
                    <b>{{ formatDate(canceled.resume_due) }}</b>.
                </p>
                <p class="text-ink-700">Nada muda até lá: você continua com o plano e os recursos dele.</p>
            </div>
            <template #footer>
                <UiButton variant="ghost" :disabled="resuming" @click="resumeOpen = false">Voltar</UiButton>
                <UiButton variant="accent" :loading="resuming" @click="resumePlan">Desfazer cancelamento</UiButton>
            </template>
        </UiModal>

        <UiModal v-model:open="trialOpen" :title="trialOffer ? `Testar o plano ${trialOffer.name} grátis` : 'Teste grátis'" size="md">
            <div v-if="trialOffer" class="space-y-3 text-sm">
                <p>
                    Por {{ days(planFor(trialOffer)?.trial_days ?? 0) }} sua conta usa o plano {{ trialOffer.name }}, com os limites e os recursos dele, sem cartão e sem cobrança. Para continuar
                    depois, é só assinar.
                </p>
                <p class="text-ink-700">
                    O teste grátis vale uma vez por conta. Sem assinatura, no fim do teste a conta volta ao plano gratuito, se os seus dias grátis ainda estiverem valendo; senão,
                    é suspensa até contratar um plano.
                </p>
            </div>
            <template #footer>
                <UiButton variant="ghost" @click="trialOffer = null">Cancelar</UiButton>
                <UiButton variant="accent" :loading="starting" @click="startTrial">Começar o teste</UiButton>
            </template>
        </UiModal>
    </SettingsLayout>
</template>
