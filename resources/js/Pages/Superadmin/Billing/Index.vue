<script setup lang="ts">
import UiFilterMenu from '@/Components/ui/UiFilterMenu.vue';
import UiFilterBar from '@/Components/ui/UiFilterBar.vue';
import UiDataTable from '@/Components/ui/UiDataTable.vue';
import { computed, ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { AlarmClock, CircleAlert, MessageSquareText, MoreVertical, Plus, Receipt, Repeat, X, Building2 } from '@/icons';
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
const filteredAccount = computed(() => props.accounts.find((a) => a.id === Number(props.filters.account)));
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
const editSub = (s?: Sub) => {
    // Plano pelo id (nomes de plano podem se repetir); fora de venda, fica para escolher.
    sub.defaults({ account_id: s?.account_id ?? null, plan_id: props.plans.find((p) => p.id === s?.plan_id)?.id ?? null, discount: s?.discount ?? 0, courtesy: s?.courtesy ?? false, billing_type: types.find((t) => t.value === s?.billing_type)?.value ?? 'UNDEFINED', next_due_date: s?.next_due_date ?? today });
    sub.reset();
    sub.clearErrors();
    subDrawer.value = true;
};
const isLate = (d: string | null, s: string) => !!d && s === 'pending' && d < today;
</script>

<template>
    <Head title="Cobranças" />
    <SuperadminLayout title="Cobranças">
        <template #actions>
            <UiButton variant="secondary" @click="editSub()"><Repeat :size="20" />Nova assinatura</UiButton>
            <UiButton variant="primary" @click="payDrawer = true"><Plus :size="20" />Cobrança avulsa</UiButton>
        </template>

        <div class="mb-6 grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4">
            <StatCard label="Receita mensal recorrente" :value="money(stats.mrr)" :detail="`${stats.subscriptions} assinatura(s) pagante(s) · ${stats.courtesy} cortesia(s)`" tone="accent" />
            <StatCard label="Recebido no mês" :value="money(stats.received_month)" :detail="`${stats.received_month_count} pagamento(s) confirmado(s)`" tone="success" :href="route('superadmin.billing.index', { status: 'received' })" />
            <StatCard label="A receber" :value="money(stats.pending_value)" :detail="`${counts.pending ?? 0} cobrança(s) pendente(s)`" :href="route('superadmin.billing.index', { status: 'pending' })" />
            <StatCard label="Vencidas" :value="money(stats.overdue_value)" :detail="`${stats.overdue_count} cobrança(s) em atraso`" :tone="stats.overdue_count ? 'danger' : 'default'" :icon="stats.overdue_count ? CircleAlert : undefined" :href="route('superadmin.billing.index', { status: 'overdue' })" />
        </div>

        <UiAlert v-if="!asaasActive" tone="warning" class="mb-5">
            Asaas desligado: cobranças são registradas apenas localmente.
            <Link v-if="has('superadmin.integrations')" :href="route('superadmin.integrations.index', { tab: 'asaas' })" class="font-medium underline">Configurar o Asaas</Link>
            para emitir Pix/boleto/cartão e receber status por webhook.
        </UiAlert>

        <PageTabs v-model="tab" :tabs="tabs" label="Cobranças" />

        <!-- Faturas -->
        <template v-if="tab === 'payments'">
            <UiFilterBar class="mb-4">
                <ViewPills v-model="status" :views="views" />
                <UiFilterMenu label="Conta" placeholder="Todas" :model-value="filters.account ? Number(filters.account) : null" :options="[{ value: null, label: 'Todas as contas' }, ...accounts.map((a) => ({ value: a.id, label: a.name }))]" @update:model-value="(v) => apply({ account: v, page: 1 })" />
            </UiFilterBar>
            <p v-if="filteredAccount" class="mb-3 inline-flex items-center gap-2 rounded-full bg-info-100 px-3 py-1 text-sm text-info-600">
                Conta: <b>{{ filteredAccount.name }}</b>
                <button type="button" class="-m-1 rounded-full p-1 hover:bg-info-600/10" aria-label="Remover filtro de conta" @click="apply({ account: null, page: 1 })"><X :size="16" /></button>
            </p>
            <UiDataTable>
                <table v-if="payments.data.length" class="ods-table">
                    <thead><tr><th>Conta</th><th class="hidden lg:table-cell">Descrição</th><th class="text-right">Valor</th><th class="hidden md:table-cell">Vencimento</th><th class="hidden lg:table-cell">Forma</th><th>Situação</th><th class="w-12"></th></tr></thead>
                    <tbody>
                        <tr v-for="p in payments.data" :key="p.id">
                            <td>
                                <div class="flex items-center gap-3">
                                    <UiIconAvatar :icon="Building2" :color-index="p.account_id" size="md" />
                                    <Link v-if="has('superadmin.accounts')" :href="route('superadmin.accounts.show', p.account_id)" class="font-medium hover:underline">{{ p.account }}</Link>
                                    <span v-else class="font-medium">{{ p.account }}</span>
                                </div>
                            </td>
                            <td class="hidden lg:table-cell">{{ p.description ?? '—' }} <UiBadge v-if="p.asaas" tone="info">Asaas</UiBadge></td>
                            <td class="text-right font-medium tabular-nums">{{ money(p.value) }}</td>
                            <td class="whitespace-nowrap hidden md:table-cell">
                                {{ formatDate(p.due_date, false) }}
                                <span v-if="p.status === 'overdue' || isLate(p.due_date, p.status)" class="block text-xs text-danger-600">{{ relativeTime(p.due_date) }}</span>
                            </td>
                            <td class="text-ink-700 hidden lg:table-cell">{{ types.find((t) => t.value === p.billing_type)?.label }}</td>
                            <td><UiBadge :tone="tone(p.status)">{{ p.status_label }}</UiBadge></td>
                            <td><UiDropdown :items="payMenu(p)"><button type="button" class="rounded-sm p-2 hover:bg-ink-050" aria-label="Ações da cobrança"><MoreVertical :size="24" /></button></UiDropdown></td>
                        </tr>
                    </tbody>
                </table>
                <UiEmptyState v-else title="Nenhuma cobrança" :description="filters.status || filters.account ? 'Ajuste os filtros.' : 'Crie uma assinatura ou uma cobrança avulsa.'">
                    <UiButton v-if="!filters.status && !filters.account" variant="primary" @click="payDrawer = true"><Plus :size="20" />Cobrança avulsa</UiButton>
                </UiEmptyState>
            </UiDataTable>
            <UiPagination :meta="payments.meta" @page="(n) => apply({ page: n })" />
        </template>

        <!-- Assinaturas -->
        <UiDataTable v-else-if="tab === 'subscriptions'">
            <table v-if="subscriptions.length" class="ods-table">
                <thead><tr><th>Conta</th><th class="hidden md:table-cell">Plano</th><th class="text-right hidden lg:table-cell">Valor</th><th class="text-right hidden lg:table-cell">Desconto</th><th class="text-right">Efetivo/ciclo</th><th class="hidden md:table-cell">Próximo venc.</th><th>Situação</th><th class="w-24"></th></tr></thead>
                <tbody>
                    <tr v-for="s in subscriptions" :key="s.id">
                        <td>
                            <div class="flex items-center gap-3">
                                <UiIconAvatar :icon="Building2" :color-index="s.account_id" size="md" />
                                <Link v-if="has('superadmin.accounts')" :href="route('superadmin.accounts.show', s.account_id)" class="font-medium hover:underline">{{ s.account }}</Link>
                                <span v-else class="font-medium">{{ s.account }}</span>
                            </div>
                        </td>
                        <td class="hidden md:table-cell"><UiBadge tone="info">{{ s.plan }}</UiBadge> <UiBadge v-if="s.asaas" tone="neutral">Asaas</UiBadge></td>
                        <td class="text-right tabular-nums hidden lg:table-cell">{{ money(s.value) }}</td>
                        <td class="text-right text-ink-700 tabular-nums hidden lg:table-cell">{{ s.discount ? `− ${money(s.discount)}` : '—' }}</td>
                        <td class="text-right font-medium tabular-nums">{{ s.courtesy ? 'cortesia' : money(s.effective) }}</td>
                        <td class="whitespace-nowrap hidden md:table-cell">
                            {{ s.status === 'trial' ? `teste até ${formatDate(s.trial_ends_at, false)}` : s.canceled_at ? `plano até ${formatDate(s.ends_at, false)}` : formatDate(s.next_due_date, false) }}
                        </td>
                        <td><UiBadge v-if="s.canceled_at" tone="warning">Cancelada pelo cliente</UiBadge><UiBadge v-else :tone="tone(s.status)">{{ s.status_label }}</UiBadge></td>
                        <td class="text-right"><UiButton size="sm" variant="secondary" @click="editSub(s)">Alterar</UiButton></td>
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
        <div v-else class="grid grid-cols-1 gap-6 lg:grid-cols-3">
            <UiCard title="Suspensão automática" class="lg:col-span-2">
                <form class="space-y-4" @submit.prevent="overdue.put(route('superadmin.billing.settings'), { preserveScroll: true })">
                    <p class="text-sm text-ink-700">Suspender automaticamente contas com cobrança vencida há mais de N dias. A conta é reativada sozinha quando não restar cobrança vencida (paga ou cancelada); contas suspensas manualmente e a conta da equipe do Superadmin não são afetadas.</p>
                    <UiInput v-model.number="overdue.overdue_days" type="number" min="0" max="120" label="Dias de atraso para suspender" help="0 desliga a suspensão automática." class="max-w-xs" :error="overdue.errors.overdue_days" />
                    <div class="border-t border-ink-100 pt-4"><UiButton type="submit" variant="primary" :loading="overdue.processing">Salvar</UiButton></div>
                </form>
            </UiCard>
            <UiCard title="Situação atual">
                <dl class="space-y-2.5 text-sm">
                    <div class="flex justify-between gap-3"><dt class="text-ink-700">Suspensão automática</dt><dd><UiBadge :tone="overdueDays ? 'success' : 'neutral'">{{ overdueDays ? `após ${overdueDays} dia(s)` : 'desligada' }}</UiBadge></dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-ink-700">Cobranças vencidas</dt><dd class="tabular-nums">{{ stats.overdue_count }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-ink-700">Valor em atraso</dt><dd class="tabular-nums">{{ money(stats.overdue_value) }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-ink-700">Asaas</dt><dd>{{ asaasActive ? 'ativo' : 'desligado' }}</dd></div>
                </dl>
                <p class="mt-4 text-xs text-ink-700">A verificação roda diariamente pelo agendador (<code>billing:suspend-overdue</code>).</p>
            </UiCard>
        </div>

        <UiDrawer v-model:open="subDrawer" title="Assinatura da conta">
            <form id="sub-form" class="space-y-4" @submit.prevent="sub.post(route('superadmin.billing.subscribe'), { preserveScroll: true, onSuccess: () => (subDrawer = false) })">
                <UiSelect v-model="sub.account_id" label="Conta" placeholder="Selecione" :options="accounts.map((a) => ({ value: a.id, label: a.name }))" :error="sub.errors.account_id" />
                <UiSelect
                    v-model="sub.plan_id"
                    label="Plano"
                    placeholder="Selecione"
                    :options="plans.map((p) => ({ value: p.id, label: `${p.name} — ${money(p.price)}/${p.cycle === 'yearly' ? 'ano' : 'mês'}${p.discount_pct ? ` (${p.discount_pct}% de desconto)` : ''}` }))"
                    :error="sub.errors.plan_id"
                    @update:model-value="planChosen"
                />
                <UiInput v-model.number="sub.discount" type="number" step="0.01" min="0" label="Desconto (R$)" :help="chosenPct ? `Preenchido com o desconto do plano (${chosenPct}%).` : undefined" :error="sub.errors.discount" />
                <UiSwitch v-model="sub.courtesy" label="Cortesia (sem cobrança)" />
                <UiSelect v-model="sub.billing_type" label="Forma de pagamento" :options="types" :error="sub.errors.billing_type" />
                <UiInput v-model="sub.next_due_date" type="date" label="Primeiro vencimento" :error="sub.errors.next_due_date" />
            </form>
            <template #footer><UiButton variant="ghost" @click="subDrawer = false">Cancelar</UiButton><UiButton variant="primary" type="submit" form="sub-form" :loading="sub.processing">Salvar</UiButton></template>
        </UiDrawer>
        <UiDrawer v-model:open="payDrawer" title="Cobrança avulsa">
            <form id="pay-form" class="space-y-4" @submit.prevent="pay.post(route('superadmin.billing.one-off'), { preserveScroll: true, onSuccess: () => ((payDrawer = false), pay.reset()) })">
                <UiSelect v-model="pay.account_id" label="Conta" placeholder="Selecione" :options="accounts.map((a) => ({ value: a.id, label: a.name }))" :error="pay.errors.account_id" />
                <UiInput v-model="pay.value" type="number" step="0.01" min="1" label="Valor (R$)" required :error="pay.errors.value" />
                <UiInput v-model="pay.due_date" type="date" label="Vencimento" required :error="pay.errors.due_date" />
                <UiInput v-model="pay.description" label="Descrição" required :error="pay.errors.description" />
                <UiSelect v-model="pay.billing_type" label="Forma de pagamento" :options="types" :error="pay.errors.billing_type" />
            </form>
            <template #footer><UiButton variant="ghost" @click="payDrawer = false">Cancelar</UiButton><UiButton variant="primary" type="submit" form="pay-form" :loading="pay.processing">Criar cobrança</UiButton></template>
        </UiDrawer>
    </SuperadminLayout>
</template>
