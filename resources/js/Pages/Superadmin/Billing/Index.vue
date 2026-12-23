<script setup lang="ts">
import UiFilterMenu from '@/Components/ui/UiFilterMenu.vue';
import UiFilterBar from '@/Components/ui/UiFilterBar.vue';
import UiDataTable from '@/Components/ui/UiDataTable.vue';
import { computed, ref, watch } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { MessageSquareText, Plus, Repeat, Building2 } from '@/icons';
import BillingReminders, { type ReminderSettings } from '@/Components/Superadmin/BillingReminders.vue';
import ConfirmDialog from '@/Components/ConfirmDialog.vue';
import OneOffDrawer from '@/Components/Superadmin/OneOffDrawer.vue';
import RemotePicker from '@/Components/Superadmin/RemotePicker.vue';
import SaveActions from '@/Components/Superadmin/SaveActions.vue';
import SearchInput from '@/Components/Superadmin/SearchInput.vue';
import UsageBillingTab from '@/Components/Superadmin/UsageBillingTab.vue';
import type { UsageOverview } from '@/Components/Superadmin/usageActions';
import SubscriptionDrawer, { type PlanOption, type SubscriptionDraft } from '@/Components/Superadmin/SubscriptionDrawer.vue';
import { BILLING_TYPES, paymentMenu, type PaymentRow } from '@/Components/Superadmin/paymentActions';
import { picked, searchAccounts } from '@/Components/Superadmin/lookups';
import { useConfirm } from '@/composables/useConfirm';
import SuperadminLayout from '@/Layouts/SuperadminLayout.vue';
import StatCard from '@/Components/StatCard.vue';
import StatGrid from '@/Components/Superadmin/StatGrid.vue';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiIconAvatar from '@/Components/ui/UiIconAvatar.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import UiDetail from '@/Components/ui/UiDetail.vue';
import UiModal from '@/Components/ui/UiModal.vue';
import UiRowMenu from '@/Components/ui/UiRowMenu.vue';
import UiEmptyState from '@/Components/ui/UiEmptyState.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import PageTabs from '@/Components/ui/UiPageTabs.vue';
import ViewPills from '@/Components/Superadmin/ViewPills.vue';
import { useTabUrl } from '@/composables/useTabUrl';
import { useFeature } from '@/composables/useFeature';
import { formatDate, money, relativeTime, todayISO } from '@/lib/format';
import { billingTone } from '@/lib/tones';
import type { Paginated } from '@/types';

type Pay = PaymentRow;
interface Sub { id: number; account: string; account_id: number; plan: string; plan_id: number | null; status: string; status_label: string; value: number; discount: number; effective: number; courtesy: boolean; billing_type: string | null; next_due_date: string | null; asaas: boolean; unconfirmed: boolean; trial_ends_at: string | null; canceled_at: string | null; ends_at: string | null }
interface Filters { status: string | null; account: number | null; account_name: string | null; q: string; period: string; sub_q: string; sub_view: string }
const props = defineProps<{
    tab: string;
    payments: Paginated<Pay>;
    subscriptions: Paginated<Sub> & { counts: Record<string, number> };
    plans: PlanOption[];
    usage: UsageOverview | null;
    asaasActive: boolean;
    overdueDays: number;
    reminders: ReminderSettings;
    filters: Filters;
    periods: Record<string, string>;
    stats: { mrr: number; overdue_count: number; overdue_value: number; received_month: number; received_month_count: number; pending_value: number; subscriptions: number; courtesy: number };
    counts: Record<string, number>;
}>();
const { has } = useFeature();
const tab = useTabUrl(props.tab, ['payments', 'subscriptions', ...(props.usage ? ['usage'] : []), 'settings', 'reminders']);
const subDrawer = ref(false);
const payDrawer = ref(false);
const today = todayISO();
const overdue = useForm({ overdue_days: props.overdueDays });
/** Os filtros vão na URL (o nome da conta não: ele volta do servidor). */
function apply(p: Record<string, unknown>, which: 'payments' | 'subscriptions' = 'payments') {
    const { account_name: _name, ...filters } = props.filters;
    router.get(route('superadmin.billing.index'), { ...filters, tab: which, ...p } as Record<string, any>, { preserveState: true, replace: true });
}
const tone = billingTone;
const total = computed(() => Object.values(props.counts).reduce((a, b) => a + Number(b), 0));
const status = computed({ get: () => props.filters.status ?? 'all', set: (v: string) => apply({ status: v === 'all' ? null : v, page: 1 }) });
const views = computed(() => [
    { key: 'all', label: 'Todas', count: total.value },
    { key: 'pending', label: 'Pendentes', count: props.counts.pending ?? 0 },
    { key: 'overdue', label: 'Vencidas', count: props.counts.overdue ?? 0 },
    { key: 'received', label: 'Pagas', count: props.counts.received ?? 0 },
    { key: 'canceled', label: 'Canceladas', count: props.counts.canceled ?? 0 },
    { key: 'refunded', label: 'Estornadas', count: props.counts.refunded ?? 0 },
]);
const accountFilter = computed(() => picked(props.filters.account, props.filters.account_name));
// Busca das Faturas (ID do Asaas, descrição ou conta) e das Assinaturas (pela conta), com espera de 350 ms.
const q = ref(props.filters.q);
const subQ = ref(props.filters.sub_q);
let t: ReturnType<typeof setTimeout> | undefined;
let skipSearch = false;
watch(q, (v) => {
    clearTimeout(t);
    if (skipSearch) return void (skipSearch = false);
    t = setTimeout(() => apply({ q: v, page: 1 }), 350);
});
let skipSubSearch = false;
watch(subQ, (v) => {
    clearTimeout(t);
    if (skipSubSearch) return void (skipSubSearch = false);
    t = setTimeout(() => apply({ sub_q: v, sub_page: 1 }, 'subscriptions'), 350);
});
const subsFiltered = computed(() => !!props.filters.sub_q || props.filters.sub_view !== 'all');
/** Limpa a busca e o filtro das Assinaturas num pedido só. */
function clearSubFilters() {
    if (subQ.value) skipSubSearch = true;
    subQ.value = '';
    apply({ sub_q: '', sub_view: null, sub_page: 1 }, 'subscriptions');
}
const subView = computed({ get: () => props.filters.sub_view, set: (v: string) => apply({ sub_view: v === 'all' ? null : v, sub_page: 1 }, 'subscriptions') });
const subViews = computed(() => [
    { key: 'all', label: 'Todas', count: props.subscriptions.counts.all ?? 0 },
    { key: 'trial', label: 'Teste grátis', count: props.subscriptions.counts.trial ?? 0 },
    { key: 'courtesy', label: 'Cortesia', count: props.subscriptions.counts.courtesy ?? 0 },
    { key: 'canceled', label: 'Cancelada pelo cliente', count: props.subscriptions.counts.canceled ?? 0 },
]);
const { request: confirmRequest, ask } = useConfirm();
const tabs = computed(() => [
    { key: 'payments', label: 'Faturas', count: total.value },
    { key: 'subscriptions', label: 'Assinaturas', count: props.subscriptions.counts.all ?? 0 },
    ...(props.usage ? [{ key: 'usage', label: 'Pague pelo uso', count: props.usage.stats.accounts }] : []),
    { key: 'settings', label: 'Inadimplência', tone: props.overdueDays ? ('success' as const) : ('neutral' as const) },
    {
        key: 'reminders',
        label: 'Lembretes por SMS',
        icon: MessageSquareText,
        tone: (props.reminders.before_enabled && props.reminders.before_ready.ready) || (props.reminders.overdue_enabled && props.reminders.overdue_ready.ready) ? ('success' as const) : ('neutral' as const),
    },
]);
const payMenu = (p: Pay) => paymentMenu(p, ask, { account: has('superadmin.accounts') });
const detailId = ref<number | null>(null);
const payment = computed(() => props.payments.data.find((p) => p.id === detailId.value));
const paymentOpen = computed({ get: () => !!payment.value, set: (value: boolean) => { if (!value) detailId.value = null; } });
const detailMenu = computed(() => payment.value ? payMenu(payment.value).filter((i) => !i.hidden) : []);
const editingSub = ref<Sub | null>(null);
const subDraft = computed<SubscriptionDraft | null>(() => (editingSub.value ? { plan_id: editingSub.value.plan_id, discount: editingSub.value.courtesy || editingSub.value.status === 'trial' ? null : editingSub.value.discount, courtesy: editingSub.value.courtesy, billing_type: editingSub.value.billing_type, next_due_date: editingSub.value.next_due_date } : null));
const editSub = (s?: Sub) => {
    editingSub.value = s ?? null;
    subDrawer.value = true;
};
const subMenu = (s: Sub) => [
    { label: 'Alterar', action: () => editSub(s) },
    { label: 'Ver conta', action: () => router.visit(route('superadmin.accounts.show', s.account_id)), hidden: !has('superadmin.accounts') },
];
const isLate = (d: string | null, s: string) => !!d && s === 'pending' && d < today;
const plural = (n: number, one: string, many: string) => `${n.toLocaleString('pt-BR')} ${n === 1 ? one : many}`;
const typeLabel = (v: string | null) => BILLING_TYPES.find((t) => t.value === v)?.label ?? '';
/** Próximo marco da assinatura: fim do teste, fim do plano cancelado ou o vencimento. */
const subDue = (s: Sub) => (s.status === 'trial' ? `teste até ${formatDate(s.trial_ends_at, false)}` : s.canceled_at ? `plano até ${formatDate(s.ends_at, false)}` : formatDate(s.next_due_date, false));
const paymentsFiltered = computed(() => !!props.filters.status || !!props.filters.account || !!props.filters.q || props.filters.period !== 'all');
/** Limpa busca, situação, conta e período num pedido só (sem o segundo pedido da busca). */
function clearFilters() {
    if (q.value) skipSearch = true;
    q.value = '';
    apply({ status: null, account: null, q: '', period: 'all', page: 1 });
}
</script>

<template>
    <Head title="Cobranças" />
    <SuperadminLayout title="Cobranças">
        <!-- Ações da aba: em Faturas a principal é a cobrança avulsa; em Assinaturas, a nova assinatura. As abas de ajuste não têm. -->
        <template v-if="tab === 'payments' || tab === 'subscriptions'" #actions>
            <template v-if="tab === 'payments'">
                <UiButton @click="editSub()"><Repeat :size="18" />Nova assinatura</UiButton>
                <UiButton variant="primary" @click="payDrawer = true"><Plus :size="18" />Cobrança avulsa</UiButton>
            </template>
            <template v-else>
                <UiButton @click="payDrawer = true"><Plus :size="18" />Cobrança avulsa</UiButton>
                <UiButton variant="primary" @click="editSub()"><Repeat :size="18" />Nova assinatura</UiButton>
            </template>
        </template>

        <!-- A aba do uso tem os próprios números. -->
        <StatGrid v-if="tab !== 'usage'">
            <StatCard label="Receita recorrente" :value="money(stats.mrr)" :detail="`por mês · ${plural(stats.subscriptions, 'pagante', 'pagantes')}${stats.courtesy ? ` · ${plural(stats.courtesy, 'cortesia', 'cortesias')}` : ''}`" />
            <StatCard label="Recebido no mês" :value="money(stats.received_month)" :detail="plural(stats.received_month_count, 'pagamento', 'pagamentos')" :href="route('superadmin.billing.index', { status: 'received' })" />
            <StatCard label="A receber" :value="money(stats.pending_value)" :detail="plural(counts.pending ?? 0, 'pendente', 'pendentes')" :href="route('superadmin.billing.index', { status: 'pending' })" />
            <StatCard label="Vencidas" :value="money(stats.overdue_value)" :detail="`${stats.overdue_count.toLocaleString('pt-BR')} em atraso`" :tone="stats.overdue_count ? 'danger' : undefined" :href="route('superadmin.billing.index', { status: 'overdue' })" />
        </StatGrid>

        <UiAlert v-if="!asaasActive" tone="warning" class="mb-5">
            Asaas desligado: as cobranças ficam só registradas aqui (sem Pix, boleto ou cartão e sem baixa automática).
            <template v-if="has('superadmin.integrations')" #action><UiButton variant="ghost" size="sm" :href="route('superadmin.integrations.index', { tab: 'asaas' })">Configurar o Asaas</UiButton></template>
        </UiAlert>

        <PageTabs v-model="tab" :tabs="tabs" label="Cobranças" />

        <!-- Faturas -->
        <template v-if="tab === 'payments'">
            <UiFilterBar :clearable="paymentsFiltered" @clear="clearFilters">
                <SearchInput caption="Pesquisa" v-model="q" placeholder="ID do Asaas, descrição ou conta" />
                <ViewPills v-model="status" :views="views" />
                <RemotePicker label="Conta" all-label="Todas as contas" search-placeholder="Nome, e-mail ou CNPJ da conta" :fetcher="searchAccounts" :selected="accountFilter" @update:selected="(a) => apply({ account: a?.id ?? null, page: 1 })" />
                <UiFilterMenu label="Período" default-value="all" :model-value="filters.period" :options="Object.entries(periods).map(([value, label]) => ({ value, label }))" @update:model-value="(v) => apply({ period: v, page: 1 })" />
            </UiFilterBar>
            <UiDataTable :meta="payments.meta" @page="(n) => apply({ page: n })">
                <table v-if="payments.data.length" class="ods-table">
                    <thead><tr><th>Conta</th><th class="hidden xl:table-cell">Descrição</th><th class="text-right">Valor</th><th class="hidden md:table-cell">Vencimento</th><th class="hidden xl:table-cell">Forma</th><th class="hidden sm:table-cell">Situação</th><th class="w-12"><span class="sr-only">Ações</span></th></tr></thead>
                    <tbody>
                        <tr v-for="p in payments.data" :key="p.id">
                            <!-- A conta encolhe em qualquer largura: com 7 colunas no xl e o menu lateral aberto, a tabela cabe sem rolar. -->
                            <td class="w-full max-w-0">
                                <div class="flex items-center gap-3">
                                    <UiIconAvatar :icon="Building2" :color-index="p.account_id" size="md" />
                                    <div class="min-w-0">
                                        <Link v-if="has('superadmin.accounts')" :href="route('superadmin.accounts.show', p.account_id)" class="ods-row-link block truncate font-medium">{{ p.account }}</Link>
                                        <span v-else class="block truncate font-medium">{{ p.account }}</span>
                                        <!-- Tablet: a descrição abaixo do nome (a coluna entra no computador largo) -->
                                        <p v-if="p.description" class="hidden truncate text-xs text-on-surface-variant md:block xl:hidden">{{ p.description }}</p>
                                        <!-- Celular: vencimento e situação abaixo do nome -->
                                        <p class="mt-0.5 flex flex-wrap items-center gap-x-1.5 gap-y-1 text-xs text-on-surface-variant md:hidden">
                                            <span>Vence {{ formatDate(p.due_date, false) }}</span>
                                            <span v-if="p.status === 'overdue' || isLate(p.due_date, p.status)" class="text-danger-600">{{ relativeTime(p.due_date) }}</span>
                                            <UiBadge class="sm:hidden" :tone="tone(p.status)">{{ p.status_label }}</UiBadge>
                                        </p>
                                    </div>
                                </div>
                            </td>
                            <td class="hidden xl:table-cell">
                                <span class="block max-w-xs min-w-52">{{ p.description ?? '—' }}</span>
                                <UiBadge v-if="p.asaas" tone="info" class="mt-1">Asaas</UiBadge>
                                <UiBadge v-else-if="p.unconfirmed" tone="warning" class="mt-1">Sem resposta do Asaas</UiBadge>
                            </td>
                            <td class="text-right font-medium whitespace-nowrap tabular-nums">
                                <button type="button" class="ods-hit rounded-sm text-accent-600 hover:underline" :aria-label="`Ver detalhes da cobrança de ${money(p.value)}`" @click="detailId = p.id">{{ money(p.value) }}</button>
                            </td>
                            <td class="hidden whitespace-nowrap md:table-cell">
                                {{ formatDate(p.due_date, false) }}
                                <span v-if="p.status === 'overdue' || isLate(p.due_date, p.status)" class="block text-xs text-danger-600">{{ relativeTime(p.due_date) }}</span>
                            </td>
                            <td class="hidden whitespace-nowrap text-on-surface-variant xl:table-cell">{{ typeLabel(p.billing_type) }}</td>
                            <td class="hidden whitespace-nowrap sm:table-cell"><UiBadge :tone="tone(p.status)">{{ p.status_label }}</UiBadge></td>
                            <td><UiRowMenu :items="payMenu(p)" :label="`Ações da cobrança de ${p.account}`" /></td>
                        </tr>
                    </tbody>
                </table>
                <UiEmptyState v-else-if="paymentsFiltered" title="Nenhuma cobrança encontrada" description="Nenhuma cobrança com essa busca ou esses filtros.">
                    <UiButton @click="clearFilters">Limpar filtros</UiButton>
                </UiEmptyState>
                <UiEmptyState v-else title="Nenhuma cobrança ainda" description="Assine uma conta em um plano para gerar as cobranças recorrentes ou crie uma cobrança avulsa.">
                    <UiButton variant="primary" @click="payDrawer = true"><Plus :size="18" />Cobrança avulsa</UiButton>
                </UiEmptyState>
            </UiDataTable>
        </template>

        <!-- Assinaturas -->
        <template v-else-if="tab === 'subscriptions'">
        <UiFilterBar :clearable="subsFiltered" @clear="clearSubFilters">
            <SearchInput caption="Pesquisa" v-model="subQ" placeholder="Conta, e-mail ou CPF/CNPJ" />
            <ViewPills v-model="subView" :views="subViews" />
        </UiFilterBar>
        <UiDataTable :meta="subscriptions.meta" @page="(n) => apply({ sub_page: n }, 'subscriptions')">
            <table v-if="subscriptions.data.length" class="ods-table">
                <thead><tr><th>Conta</th><th class="hidden xl:table-cell">Plano</th><th class="hidden text-right sm:table-cell">Valor/ciclo</th><th class="hidden md:table-cell">Próximo venc.</th><th class="hidden xl:table-cell">Situação</th><th class="w-12 sm:w-24"><span class="sr-only">Ações</span></th></tr></thead>
                <tbody>
                    <tr v-for="s in subscriptions.data" :key="s.id">
                        <td class="w-full max-w-0">
                            <div class="flex items-center gap-3">
                                <UiIconAvatar :icon="Building2" :color-index="s.account_id" size="md" />
                                <div class="min-w-0">
                                    <Link v-if="has('superadmin.accounts')" :href="route('superadmin.accounts.show', s.account_id)" class="ods-row-link block truncate font-medium">{{ s.account }}</Link>
                                    <span v-else class="block truncate font-medium">{{ s.account }}</span>
                                    <!-- Até o computador largo: o plano e a situação abaixo do nome (no celular, também o valor e o próximo marco) -->
                                    <p class="mt-0.5 flex flex-wrap items-center gap-x-1.5 gap-y-1 text-xs text-on-surface-variant xl:hidden">
                                        <span class="max-w-full truncate">{{ s.plan }}</span>
                                        <span v-if="!s.courtesy" class="font-medium whitespace-nowrap sm:hidden">{{ money(s.effective) }}</span>
                                        <span class="whitespace-nowrap md:hidden">{{ s.next_due_date && s.status !== 'trial' && !s.canceled_at ? 'vence ' : '' }}{{ subDue(s) }}</span>
                                        <UiBadge v-if="s.canceled_at" tone="warning">Cancelada pelo cliente</UiBadge>
                                        <UiBadge v-else :tone="tone(s.status)">{{ s.status_label }}</UiBadge>
                                    </p>
                                </div>
                            </div>
                        </td>
                        <td class="hidden whitespace-nowrap xl:table-cell"><UiBadge tone="info">{{ s.plan }}</UiBadge><UiBadge v-if="s.asaas" tone="neutral" class="ml-1">Asaas</UiBadge><UiBadge v-else-if="s.unconfirmed" tone="warning" class="mt-1 flex w-fit">Sem resposta do Asaas</UiBadge></td>
                        <td class="hidden text-right whitespace-nowrap tabular-nums sm:table-cell">
                            <span class="font-medium">{{ s.courtesy ? 'cortesia' : money(s.effective) }}</span>
                            <span v-if="s.discount && !s.courtesy" class="block text-xs text-on-surface-variant"><s>{{ money(s.value) }}</s> · −{{ money(s.discount) }}</span>
                        </td>
                        <td class="hidden whitespace-nowrap md:table-cell">{{ subDue(s) }}</td>
                        <td class="hidden whitespace-nowrap xl:table-cell"><UiBadge v-if="s.canceled_at" tone="warning">Cancelada pelo cliente</UiBadge><UiBadge v-else :tone="tone(s.status)">{{ s.status_label }}</UiBadge></td>
                        <!-- No celular, no menu da linha: a largura fica para o nome da conta. -->
                        <td class="text-right">
                            <UiButton size="sm" class="max-sm:hidden" :aria-label="`Alterar a assinatura de ${s.account}`" @click="editSub(s)">Alterar</UiButton>
                            <UiRowMenu class="sm:hidden" :items="subMenu(s)" :label="`Ações da assinatura de ${s.account}`" />
                        </td>
                    </tr>
                </tbody>
            </table>
            <UiEmptyState v-else-if="subsFiltered" title="Nenhuma assinatura encontrada" description="Nenhuma assinatura com essa busca ou esse filtro.">
                <UiButton @click="clearSubFilters">Limpar filtros</UiButton>
            </UiEmptyState>
            <UiEmptyState v-else title="Nenhuma assinatura" description="Assine uma conta em um plano para gerar cobranças recorrentes.">
                <UiButton variant="primary" @click="editSub()"><Repeat :size="18" />Nova assinatura</UiButton>
            </UiEmptyState>
        </UiDataTable>
        </template>

        <!-- Pague pelo uso e excedente -->
        <UsageBillingTab v-else-if="tab === 'usage' && usage" :usage="usage" :ask="ask" />

        <!-- Lembretes por SMS -->
        <BillingReminders v-else-if="tab === 'reminders'" :reminders="reminders" />

        <!-- Inadimplência -->
        <div v-else class="grid grid-cols-1 items-start gap-6 xl:grid-cols-3">
            <form class="xl:col-span-2" @submit.prevent="overdue.put(route('superadmin.billing.settings'), { preserveScroll: true })">
                <UiCard title="Conta em atraso" description="Para o envio de envelopes da conta com cobrança vencida há mais dias do que o informado. As pessoas continuam entrando, vendo e baixando tudo, e o envio volta sozinho quando não restar cobrança vencida (paga ou cancelada).">
                    <div class="max-w-xs">
                        <UiInput id="overdue-days" v-model.number="overdue.overdue_days" type="number" min="0" max="120" label="Dias de atraso para parar os envios" help="0 desliga. O aviso por e-mail sai 3 dias antes." :error="overdue.errors.overdue_days" />
                    </div>
                    <p class="ods-help mt-4">Contas suspensas pela equipe e a conta da equipe do Superadmin ficam de fora.</p>
                    <template #footer><SaveActions :dirty="overdue.isDirty" :processing="overdue.processing" submit /></template>
                </UiCard>
            </form>
            <UiCard title="Situação atual">
                <dl class="space-y-2.5 text-sm">
                    <UiDetail label="Parar os envios"><UiBadge :tone="overdueDays ? 'success' : 'neutral'">{{ overdueDays ? `após ${plural(overdueDays, 'dia', 'dias')}` : 'desligada' }}</UiBadge></UiDetail>
                    <UiDetail label="Cobranças vencidas">{{ stats.overdue_count }}</UiDetail>
                    <UiDetail label="Valor em atraso">{{ money(stats.overdue_value) }}</UiDetail>
                    <UiDetail label="Asaas" :value="asaasActive ? 'ativo' : 'desligado'" />
                </dl>
                <p class="ods-help mt-4">A verificação roda todo dia pelo agendador (<code>billing:suspend-overdue</code>). Antes de parar os envios, cada cobrança é conferida no Asaas: sem resposta dele, a conta fica para o dia seguinte.</p>
            </UiCard>
        </div>

        <UiModal v-model:open="paymentOpen" title="Detalhes da cobrança" size="xl">
            <template v-if="detailMenu.length" #actions><UiRowMenu :items="detailMenu" label="Mais ações da cobrança" /></template>
            <template v-if="payment">
                <dl class="ods-detail-summary ods-payment-summary">
                    <UiDetail stacked label="Cobrança"><span class="font-medium">#{{ payment.id }}</span></UiDetail>
                    <UiDetail stacked label="Vencimento">{{ formatDate(payment.due_date, false) }}</UiDetail>
                    <UiDetail stacked label="Valor"><span class="text-xl font-semibold">{{ money(payment.value) }}</span></UiDetail>
                </dl>
                <dl class="ods-payment-details">
                    <UiDetail stacked label="Conta" :value="payment.account" />
                    <UiDetail stacked label="Forma de pagamento" :value="typeLabel(payment.billing_type) || null" />
                    <UiDetail stacked label="Situação"><UiBadge :tone="tone(payment.status)">{{ payment.status_label }}</UiBadge></UiDetail>
                    <UiDetail v-if="payment.description" stacked label="Descrição" :value="payment.description" />
                </dl>
            </template>
        </UiModal>
        <ConfirmDialog v-model:request="confirmRequest" />
        <SubscriptionDrawer v-model:open="subDrawer" :plans="plans" :account="editingSub ? { id: editingSub.account_id, name: editingSub.account } : null" :draft="subDraft" />
        <OneOffDrawer v-model:open="payDrawer" />
    </SuperadminLayout>
</template>
