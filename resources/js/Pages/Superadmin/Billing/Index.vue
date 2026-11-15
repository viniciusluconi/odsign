<script setup lang="ts">
import UiFilterMenu from '@/Components/ui/UiFilterMenu.vue';
import UiFilterBar from '@/Components/ui/UiFilterBar.vue';
import UiDataTable from '@/Components/ui/UiDataTable.vue';
import { computed, ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { AlarmClock, CircleAlert, MessageSquareText, MoreVertical, Plus, Receipt, Repeat, Building2 } from '@/icons';
import BillingReminders, { type ReminderSettings } from '@/Components/Superadmin/BillingReminders.vue';
import SuperadminLayout from '@/Layouts/SuperadminLayout.vue';
import StatCard from '@/Components/StatCard.vue';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiIconAvatar from '@/Components/ui/UiIconAvatar.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import UiDrawer from '@/Components/ui/UiDrawer.vue';
import UiDropdown from '@/Components/ui/UiDropdown.vue';
import UiEmptyState from '@/Components/ui/UiEmptyState.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiPagination from '@/Components/ui/UiPagination.vue';
import UiSelect from '@/Components/ui/UiSelect.vue';
import UiSwitch from '@/Components/ui/UiSwitch.vue';
import PageTabs from '@/Components/Superadmin/PageTabs.vue';
import ViewPills from '@/Components/Superadmin/ViewPills.vue';
import { useTabUrl } from '@/Components/Superadmin/useTabUrl';
import { useFeature } from '@/composables/useFeature';
import { formatDate, money, relativeTime, todayISO } from '@/lib/format';
import type { Paginated } from '@/types';

interface Pay { id: number; account: string; account_id: number; value: number; due_date: string; status: string; status_label: string; billing_type: string; description: string | null; invoice_url: string | null; asaas: boolean }
interface Sub { id: number; account: string; account_id: number; plan: string; plan_id: number | null; status: string; status_label: string; value: number; discount: number; effective: number; courtesy: boolean; billing_type: string | null; next_due_date: string | null; asaas: boolean; trial_ends_at: string | null; canceled_at: string | null; ends_at: string | null }
const props = defineProps<{
    tab: string;
    payments: Paginated<Pay>;
    subscriptions: Sub[];
    accounts: { id: number; name: string }[];
    plans: { id: number; name: string; price: string; discount_pct: number; cycle: string }[];
    asaasActive: boolean;
    overdueDays: number;
    reminders: ReminderSettings;
    filters: { status: string | null; account: string | null };
    stats: { mrr: number; overdue_count: number; overdue_value: number; received_month: number; received_month_count: number; pending_value: number; subscriptions: number; courtesy: number };
    counts: Record<string, number>;
}>();
const { has } = useFeature();
const tab = useTabUrl(props.tab, ['payments', 'subscriptions', 'settings', 'reminders']);
const subDrawer = ref(false);
const payDrawer = ref(false);
const today = todayISO();
const types = [{ value: 'UNDEFINED', label: 'Cliente escolhe' }, { value: 'PIX', label: 'Pix' }, { value: 'BOLETO', label: 'Boleto' }, { value: 'CREDIT_CARD', label: 'Cartão' }];
const sub = useForm({ account_id: null as number | null, plan_id: null as number | null, discount: 0, courtesy: false, billing_type: 'UNDEFINED', next_due_date: today });
const pay = useForm({ account_id: null as number | null, value: '' as number | string, due_date: today, description: '', billing_type: 'UNDEFINED' });
const overdue = useForm({ overdue_days: props.overdueDays });
const apply = (p: Record<string, unknown>) => router.get(route('superadmin.billing.index'), { tab: 'payments', ...props.filters, ...p } as Record<string, any>, { preserveState: true, replace: true });
type Tone = 'success' | 'danger' | 'info' | 'neutral' | 'warning';
const tone = (s: string): Tone => (['received', 'active'].includes(s) ? 'success' : s === 'overdue' ? 'danger' : s === 'courtesy' || s === 'trial' ? 'info' : s === 'pending' ? 'warning' : 'neutral');
/** Escolher o plano na nova assinatura já traz o desconto dele (em reais, como no servidor); dá para mudar. */
function planChosen(id: unknown) {
    const p = props.plans.find((x) => x.id === id);
    if (p) sub.discount = Math.round(Number(p.price) * (p.discount_pct ?? 0)) / 100;
}
const chosenPct = computed(() => props.plans.find((x) => x.id === sub.plan_id)?.discount_pct ?? 0);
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
/** Só pendentes e vencidas podem ser pagas/canceladas (o backend recusa as demais). */
const settled = (p: Pay) => !['pending', 'overdue'].includes(p.status);
const tabs = computed(() => [
    { key: 'payments', label: 'Faturas', icon: Receipt, count: total.value },
    { key: 'subscriptions', label: 'Assinaturas', icon: Repeat, count: props.subscriptions.length },
    { key: 'settings', label: 'Inadimplência', icon: AlarmClock, tone: props.overdueDays ? ('success' as const) : ('neutral' as const) },
    {
        key: 'reminders',
        label: 'Lembretes por SMS',
        icon: MessageSquareText,
        tone: (props.reminders.before_enabled && props.reminders.before_ready.ready) || (props.reminders.overdue_enabled && props.reminders.overdue_ready.ready) ? ('success' as const) : ('neutral' as const),
    },
]);
const payMenu = (p: Pay) => [
    { label: 'Abrir link de pagamento', action: () => window.open(p.invoice_url!, '_blank'), hidden: !p.invoice_url },
    { label: 'Reenviar link', action: () => router.post(route('superadmin.billing.resend', p.id), {}, { preserveScroll: true }), hidden: !p.invoice_url },
    { label: 'Marcar como paga', action: () => router.post(route('superadmin.billing.paid', p.id), {}, { preserveScroll: true }), hidden: settled(p) },
    { label: 'Ver conta', hidden: !has('superadmin.accounts'), action: () => router.visit(route('superadmin.accounts.show', { account: p.account_id, tab: 'billing' })) },
    { divider: true, label: '', hidden: settled(p) },
    { label: 'Cancelar cobrança', danger: true, action: () => router.post(route('superadmin.billing.cancel', p.id), {}, { preserveScroll: true }), hidden: settled(p) },
];
const editingSub = ref<Sub | null>(null);
const editSub = (s?: Sub) => {
    editingSub.value = s ?? null;
    // Plano pelo id (nomes de plano podem se repetir); fora de venda, fica para escolher.
    sub.defaults({ account_id: s?.account_id ?? null, plan_id: props.plans.find((p) => p.id === s?.plan_id)?.id ?? null, discount: s?.discount ?? 0, courtesy: s?.courtesy ?? false, billing_type: types.find((t) => t.value === s?.billing_type)?.value ?? 'UNDEFINED', next_due_date: s?.next_due_date ?? today });
    sub.reset();
    sub.clearErrors();
    subDrawer.value = true;
};
const isLate = (d: string | null, s: string) => !!d && s === 'pending' && d < today;
const plural = (n: number, one: string, many: string) => `${n.toLocaleString('pt-BR')} ${n === 1 ? one : many}`;
const typeLabel = (v: string | null) => types.find((t) => t.value === v)?.label ?? '';
/** Próximo marco da assinatura: fim do teste, fim do plano cancelado ou o vencimento. */
const subDue = (s: Sub) => (s.status === 'trial' ? `teste até ${formatDate(s.trial_ends_at, false)}` : s.canceled_at ? `plano até ${formatDate(s.ends_at, false)}` : formatDate(s.next_due_date, false));
const clearFilters = () => apply({ status: null, account: null, page: 1 });
</script>

<template>
    <Head title="Cobranças" />
    <SuperadminLayout title="Cobranças">
        <!-- Ações da aba: em Faturas a principal é a cobrança avulsa; em Assinaturas, a nova assinatura. As abas de ajuste não têm. -->
        <template v-if="tab === 'payments' || tab === 'subscriptions'" #actions>
            <template v-if="tab === 'payments'">
                <UiButton @click="editSub()"><Repeat :size="20" />Nova assinatura</UiButton>
                <UiButton variant="primary" @click="payDrawer = true"><Plus :size="20" />Cobrança avulsa</UiButton>
            </template>
            <template v-else>
                <UiButton @click="payDrawer = true"><Plus :size="20" />Cobrança avulsa</UiButton>
                <UiButton variant="primary" @click="editSub()"><Repeat :size="20" />Nova assinatura</UiButton>
            </template>
        </template>

        <div class="mb-6 grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4">
            <StatCard label="Receita recorrente" :value="money(stats.mrr)" :detail="`por mês · ${plural(stats.subscriptions, 'pagante', 'pagantes')}${stats.courtesy ? ` · ${plural(stats.courtesy, 'cortesia', 'cortesias')}` : ''}`" tone="accent" />
            <StatCard label="Recebido no mês" :value="money(stats.received_month)" :detail="plural(stats.received_month_count, 'pagamento', 'pagamentos')" tone="success" :href="route('superadmin.billing.index', { status: 'received' })" />
            <StatCard label="A receber" :value="money(stats.pending_value)" :detail="plural(counts.pending ?? 0, 'pendente', 'pendentes')" :href="route('superadmin.billing.index', { status: 'pending' })" />
            <StatCard label="Vencidas" :value="money(stats.overdue_value)" :detail="`${stats.overdue_count.toLocaleString('pt-BR')} em atraso`" :tone="stats.overdue_count ? 'danger' : 'default'" :icon="stats.overdue_count ? CircleAlert : undefined" :href="route('superadmin.billing.index', { status: 'overdue' })" />
        </div>

        <UiAlert v-if="!asaasActive" tone="warning" class="mb-5">
            Asaas desligado: as cobranças ficam só registradas aqui (sem Pix, boleto ou cartão e sem baixa automática).
            <Link v-if="has('superadmin.integrations')" :href="route('superadmin.integrations.index', { tab: 'asaas' })" class="font-medium underline">Configurar o Asaas</Link>
        </UiAlert>

        <PageTabs v-model="tab" :tabs="tabs" label="Cobranças" />

        <!-- Faturas -->
        <template v-if="tab === 'payments'">
            <UiFilterBar>
                <ViewPills v-model="status" :views="views" />
                <UiFilterMenu label="Conta" placeholder="Todas" :model-value="filters.account ? Number(filters.account) : null" :options="[{ value: null, label: 'Todas as contas' }, ...accounts.map((a) => ({ value: a.id, label: a.name }))]" @update:model-value="(v) => apply({ account: v, page: 1 })" />
                <button v-if="filters.status || filters.account" type="button" class="text-sm text-accent-600 hover:underline" @click="clearFilters">Limpar filtros</button>
            </UiFilterBar>
            <UiDataTable>
                <table v-if="payments.data.length" class="ods-table">
                    <thead><tr><th>Conta</th><th class="hidden xl:table-cell">Descrição</th><th class="text-right">Valor</th><th class="hidden md:table-cell">Vencimento</th><th class="hidden xl:table-cell">Forma</th><th class="hidden sm:table-cell">Situação</th><th class="w-12"><span class="sr-only">Ações</span></th></tr></thead>
                    <tbody>
                        <tr v-for="p in payments.data" :key="p.id">
                            <td class="w-full max-w-0 xl:w-auto xl:max-w-none">
                                <div class="flex items-center gap-3">
                                    <UiIconAvatar :icon="Building2" :color-index="p.account_id" size="md" />
                                    <div class="min-w-0">
                                        <Link v-if="has('superadmin.accounts')" :href="route('superadmin.accounts.show', p.account_id)" class="block truncate font-medium hover:underline">{{ p.account }}</Link>
                                        <span v-else class="block truncate font-medium">{{ p.account }}</span>
                                        <!-- Tablet: a descrição abaixo do nome (a coluna entra no computador largo) -->
                                        <p v-if="p.description" class="hidden truncate text-xs text-ink-700 md:block xl:hidden">{{ p.description }}</p>
                                        <!-- Celular: vencimento e situação abaixo do nome -->
                                        <p class="mt-0.5 flex flex-wrap items-center gap-x-1.5 gap-y-1 text-xs text-ink-700 md:hidden">
                                            <span>Vence {{ formatDate(p.due_date, false) }}</span>
                                            <span v-if="p.status === 'overdue' || isLate(p.due_date, p.status)" class="text-danger-600">{{ relativeTime(p.due_date) }}</span>
                                            <UiBadge class="sm:hidden" :tone="tone(p.status)">{{ p.status_label }}</UiBadge>
                                        </p>
                                    </div>
                                </div>
                            </td>
                            <td class="hidden xl:table-cell">
                                <span class="block max-w-xs">{{ p.description ?? '—' }}</span>
                                <UiBadge v-if="p.asaas" tone="info" class="mt-1">Asaas</UiBadge>
                            </td>
                            <td class="text-right font-medium whitespace-nowrap tabular-nums">{{ money(p.value) }}</td>
                            <td class="hidden whitespace-nowrap md:table-cell">
                                {{ formatDate(p.due_date, false) }}
                                <span v-if="p.status === 'overdue' || isLate(p.due_date, p.status)" class="block text-xs text-danger-600">{{ relativeTime(p.due_date) }}</span>
                            </td>
                            <td class="hidden whitespace-nowrap text-ink-700 xl:table-cell">{{ typeLabel(p.billing_type) }}</td>
                            <td class="hidden whitespace-nowrap sm:table-cell"><UiBadge :tone="tone(p.status)">{{ p.status_label }}</UiBadge></td>
                            <td><UiDropdown :items="payMenu(p)"><button type="button" class="rounded-sm p-2 hover:bg-ink-050" :aria-label="`Ações da cobrança de ${p.account}`"><MoreVertical :size="24" /></button></UiDropdown></td>
                        </tr>
                    </tbody>
                </table>
                <UiEmptyState v-else-if="filters.status || filters.account" title="Nenhuma cobrança encontrada" description="Nenhuma cobrança com esses filtros.">
                    <UiButton @click="clearFilters">Limpar filtros</UiButton>
                </UiEmptyState>
                <UiEmptyState v-else title="Nenhuma cobrança ainda" description="Assine uma conta em um plano para gerar as cobranças recorrentes ou crie uma cobrança avulsa.">
                    <UiButton variant="primary" @click="payDrawer = true"><Plus :size="20" />Cobrança avulsa</UiButton>
                </UiEmptyState>
            </UiDataTable>
            <UiPagination :meta="payments.meta" @page="(n) => apply({ page: n })" />
        </template>

        <!-- Assinaturas -->
        <UiDataTable v-else-if="tab === 'subscriptions'">
            <table v-if="subscriptions.length" class="ods-table">
                <thead><tr><th>Conta</th><th class="hidden xl:table-cell">Plano</th><th class="text-right">Valor/ciclo</th><th class="hidden md:table-cell">Próximo venc.</th><th class="hidden sm:table-cell">Situação</th><th class="w-24"><span class="sr-only">Ações</span></th></tr></thead>
                <tbody>
                    <tr v-for="s in subscriptions" :key="s.id">
                        <td class="w-full max-w-0 xl:w-auto xl:max-w-none">
                            <div class="flex items-center gap-3">
                                <UiIconAvatar :icon="Building2" :color-index="s.account_id" size="md" />
                                <div class="min-w-0">
                                    <Link v-if="has('superadmin.accounts')" :href="route('superadmin.accounts.show', s.account_id)" class="block truncate font-medium hover:underline">{{ s.account }}</Link>
                                    <span v-else class="block truncate font-medium">{{ s.account }}</span>
                                    <!-- Até o computador largo: o plano abaixo do nome (no celular, também o próximo marco e a situação) -->
                                    <p class="mt-0.5 flex flex-wrap items-center gap-x-1.5 gap-y-1 text-xs text-ink-700 xl:hidden">
                                        <span>{{ s.plan }}<span class="md:hidden"> · {{ subDue(s) }}</span></span>
                                        <UiBadge v-if="s.canceled_at" class="sm:hidden" tone="warning">Cancelada pelo cliente</UiBadge>
                                        <UiBadge v-else class="sm:hidden" :tone="tone(s.status)">{{ s.status_label }}</UiBadge>
                                    </p>
                                </div>
                            </div>
                        </td>
                        <td class="hidden whitespace-nowrap xl:table-cell"><UiBadge tone="info">{{ s.plan }}</UiBadge><UiBadge v-if="s.asaas" tone="neutral" class="ml-1">Asaas</UiBadge></td>
                        <td class="text-right whitespace-nowrap tabular-nums">
                            <span class="font-medium">{{ s.courtesy ? 'cortesia' : money(s.effective) }}</span>
                            <span v-if="s.discount && !s.courtesy" class="block text-xs text-ink-500"><s>{{ money(s.value) }}</s> · −{{ money(s.discount) }}</span>
                        </td>
                        <td class="hidden whitespace-nowrap md:table-cell">{{ subDue(s) }}</td>
                        <td class="hidden whitespace-nowrap sm:table-cell"><UiBadge v-if="s.canceled_at" tone="warning">Cancelada pelo cliente</UiBadge><UiBadge v-else :tone="tone(s.status)">{{ s.status_label }}</UiBadge></td>
                        <td class="text-right"><UiButton size="sm" @click="editSub(s)">Alterar</UiButton></td>
                    </tr>
                </tbody>
            </table>
            <UiEmptyState v-else title="Nenhuma assinatura" description="Assine uma conta em um plano para gerar cobranças recorrentes.">
                <UiButton variant="primary" @click="editSub()"><Repeat :size="20" />Nova assinatura</UiButton>
            </UiEmptyState>
        </UiDataTable>

        <!-- Lembretes por SMS -->
        <BillingReminders v-else-if="tab === 'reminders'" :reminders="reminders" />

        <!-- Inadimplência -->
        <div v-else class="grid grid-cols-1 items-start gap-6 lg:grid-cols-3">
            <form class="lg:col-span-2" @submit.prevent="overdue.put(route('superadmin.billing.settings'), { preserveScroll: true })">
                <UiCard title="Suspensão automática" description="Suspende a conta com cobrança vencida há mais dias do que o informado. Ela volta sozinha quando não restar cobrança vencida (paga ou cancelada).">
                    <div class="max-w-xs">
                        <UiInput id="overdue-days" v-model.number="overdue.overdue_days" type="number" min="0" max="120" label="Dias de atraso para suspender" help="0 desliga a suspensão automática." :error="overdue.errors.overdue_days" />
                    </div>
                    <p class="ods-help mt-4">Contas suspensas à mão e a conta da equipe do Superadmin ficam de fora.</p>
                    <template #footer>
                        <span v-if="overdue.isDirty" class="text-sm text-ink-700">Há alterações não salvas.</span>
                        <UiButton type="submit" variant="primary" :loading="overdue.processing" :disabled="!overdue.isDirty">Salvar</UiButton>
                    </template>
                </UiCard>
            </form>
            <UiCard title="Situação atual">
                <dl class="space-y-2.5 text-sm">
                    <div class="flex justify-between gap-3"><dt class="text-ink-700">Suspensão automática</dt><dd><UiBadge :tone="overdueDays ? 'success' : 'neutral'">{{ overdueDays ? `após ${plural(overdueDays, 'dia', 'dias')}` : 'desligada' }}</UiBadge></dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-ink-700">Cobranças vencidas</dt><dd class="tabular-nums">{{ stats.overdue_count }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-ink-700">Valor em atraso</dt><dd class="tabular-nums">{{ money(stats.overdue_value) }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-ink-700">Asaas</dt><dd>{{ asaasActive ? 'ativo' : 'desligado' }}</dd></div>
                </dl>
                <p class="ods-help mt-4">A verificação roda todo dia pelo agendador (<code>billing:suspend-overdue</code>).</p>
            </UiCard>
        </div>

        <UiDrawer v-model:open="subDrawer" :title="editingSub ? `Assinatura · ${editingSub.account}` : 'Nova assinatura'">
            <form id="sub-form" class="space-y-5" @submit.prevent="sub.post(route('superadmin.billing.subscribe'), { preserveScroll: true, onSuccess: () => (subDrawer = false) })">
                <UiSelect id="sub-account" v-model="sub.account_id" label="Conta" placeholder="Selecione" :options="accounts.map((a) => ({ value: a.id, label: a.name }))" :error="sub.errors.account_id" />
                <UiSelect
                    id="sub-plan"
                    v-model="sub.plan_id"
                    label="Plano"
                    placeholder="Selecione"
                    :options="plans.map((p) => ({ value: p.id, label: `${p.name} — ${money(p.price)}/${p.cycle === 'yearly' ? 'ano' : 'mês'}${p.discount_pct ? ` (${p.discount_pct}% de desconto)` : ''}` }))"
                    :error="sub.errors.plan_id"
                    @update:model-value="planChosen"
                />
                <UiSwitch v-model="sub.courtesy" label="Cortesia" description="A conta usa o plano sem pagar: nenhuma cobrança é gerada." />
                <div class="sm:w-1/2 sm:pr-1.5">
                    <UiInput id="sub-discount" v-model.number="sub.discount" type="number" step="0.01" min="0" label="Desconto (R$)" :help="chosenPct ? `Preenchido com o desconto do plano (${chosenPct}%).` : 'Por ciclo, sobre o preço do plano.'" :error="sub.errors.discount" />
                </div>
                <div class="grid grid-cols-1 gap-x-3 gap-y-5 sm:grid-cols-2">
                    <UiSelect id="sub-type" v-model="sub.billing_type" label="Forma de pagamento" :options="types" :error="sub.errors.billing_type" />
                    <UiInput id="sub-due" v-model="sub.next_due_date" type="date" label="Primeiro vencimento" :error="sub.errors.next_due_date" />
                </div>
            </form>
            <template #footer><UiButton variant="ghost" @click="subDrawer = false">Cancelar</UiButton><UiButton variant="primary" type="submit" form="sub-form" :loading="sub.processing">{{ editingSub ? 'Salvar' : 'Criar assinatura' }}</UiButton></template>
        </UiDrawer>
        <UiDrawer v-model:open="payDrawer" title="Cobrança avulsa">
            <form id="pay-form" class="space-y-5" @submit.prevent="pay.post(route('superadmin.billing.one-off'), { preserveScroll: true, onSuccess: () => ((payDrawer = false), pay.reset()) })">
                <UiSelect id="pay-account" v-model="pay.account_id" label="Conta" placeholder="Selecione" :options="accounts.map((a) => ({ value: a.id, label: a.name }))" :error="pay.errors.account_id" />
                <UiInput id="pay-description" v-model="pay.description" label="Descrição" required placeholder="Ex.: Implantação e treinamento" :error="pay.errors.description" />
                <div class="grid grid-cols-1 gap-x-3 gap-y-5 sm:grid-cols-2">
                    <UiInput id="pay-value" v-model="pay.value" type="number" step="0.01" min="1" label="Valor (R$)" required :error="pay.errors.value" />
                    <UiInput id="pay-due" v-model="pay.due_date" type="date" label="Vencimento" required :error="pay.errors.due_date" />
                </div>
                <UiSelect id="pay-type" v-model="pay.billing_type" label="Forma de pagamento" :options="types" :error="pay.errors.billing_type" />
            </form>
            <template #footer><UiButton variant="ghost" @click="payDrawer = false">Cancelar</UiButton><UiButton variant="primary" type="submit" form="pay-form" :loading="pay.processing">Criar cobrança</UiButton></template>
        </UiDrawer>
    </SuperadminLayout>
</template>
