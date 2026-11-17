<script setup lang="ts">
import UiEmptyState from '@/Components/ui/UiEmptyState.vue';
import UiDataTable from '@/Components/ui/UiDataTable.vue';
import { computed, ref, watch } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { ChevronDown, MoreVertical, Plus, Building2 } from '@/icons';
import SuperadminLayout from '@/Layouts/SuperadminLayout.vue';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiAvatar from '@/Components/ui/UiAvatar.vue';
import UiIconAvatar from '@/Components/ui/UiIconAvatar.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import UiDropdown from '@/Components/ui/UiDropdown.vue';
import UiTabs from '@/Components/ui/UiTabs.vue';
import AccountTimeline, { type TimelineItem } from '@/Components/Superadmin/AccountTimeline.vue';
import AccountFormDrawer from '@/Components/Superadmin/AccountFormDrawer.vue';
import ConfirmDialog from '@/Components/Superadmin/ConfirmDialog.vue';
import ExtendDialog, { type ExtendTarget } from '@/Components/Superadmin/ExtendDialog.vue';
import FeatureOverrides from '@/Components/Superadmin/FeatureOverrides.vue';
import ImpersonateDialog, { type ImpersonateTarget } from '@/Components/Superadmin/ImpersonateDialog.vue';
import OneOffDrawer from '@/Components/Superadmin/OneOffDrawer.vue';
import SubscriptionDrawer, { type PlanOption, type SubscriptionDraft } from '@/Components/Superadmin/SubscriptionDrawer.vue';
import UsageMeter from '@/Components/Superadmin/UsageMeter.vue';
import UserFormDrawer from '@/Components/Superadmin/UserFormDrawer.vue';
import { confirmSuspend } from '@/Components/Superadmin/accountActions';
import { paymentMenu, type PaymentRow } from '@/Components/Superadmin/paymentActions';
import { useConfirm } from '@/Components/Superadmin/useConfirm';
import { userMenu, userStatus } from '@/Components/Superadmin/userActions';
import type { AccountSituation, CustomerCan, FeatureRow, Option, UserRow } from '@/Components/Superadmin/types';
import { formatDate, money, relativeTime } from '@/lib/format';

interface Sub { status: string; status_label: string; value: number; next_due_date: string | null; trial_ends_at: string | null; canceled_at: string | null; ends_at: string | null; plan_id: number | null; discount: number; courtesy: boolean; billing_type: string | null; cycle: string | null }
const props = defineProps<{
    account: {
        id: number; name: string; document: string | null; email: string | null; status: string; plan: string | null; plan_id: number | null; custom_limits: Record<string, number | null>; deleted: boolean; created_at: string; suspended_at: string | null;
        admin_id: number | null; admin: ImpersonateTarget | null; subscription: Sub | null; mrr: number | null; situation: AccountSituation; last_access_at: string | null;
        trial_ended: boolean; free_until: string | null; free_ended: boolean; can_extend_free: boolean; awaiting_plan: boolean; signup_origin: string | null;
    };
    usage: { users: number; max_users: number | null; envelopes_month: number; envelopes_total: number; max_envelopes_month: number | null; storage_mb: number; whatsapp_month: number; max_whatsapp_month: number | null; sms_month: number; max_sms_month: number | null };
    users: UserRow[];
    payments: PaymentRow[];
    features: FeatureRow[];
    timeline: TimelineItem[];
    plans: Option[];
    subscriptionPlans: PlanOption[];
    roles: Record<string, string>;
    can: CustomerCan;
    tab: string;
}>();
const me = computed(() => usePage().props.auth.user?.id);
const tab = ref(['overview', 'users', 'features', 'billing', 'activity'].includes(props.tab) ? props.tab : 'overview');
watch(tab, (t) => {
    const url = new URL(window.location.href);
    if (t === 'overview') url.searchParams.delete('tab');
    else url.searchParams.set('tab', t);
    window.history.replaceState(window.history.state, '', url);
});
const activeUsers = computed(() => props.users.filter((u) => !u.deleted));
const tabs = computed(() => [
    { key: 'overview', label: 'Visão geral' },
    { key: 'users', label: 'Usuários', count: activeUsers.value.length },
    { key: 'features', label: 'Funcionalidades' },
    { key: 'billing', label: 'Cobranças', count: props.payments.length },
    { key: 'activity', label: 'Atividade' },
]);
const { request: confirmRequest, ask } = useConfirm();
const editOpen = ref(false);
const userOpen = ref(false);
const editingUser = ref<UserRow | null>(null);
const impersonating = ref<ImpersonateTarget | null>(null);
const extending = ref<ExtendTarget | null>(null);
const subOpen = ref(false);
const courtesy = ref(false);
const payOpen = ref(false);
const self = computed(() => ({ id: props.account.id, name: props.account.name }));
const base = () => ({ name: props.account.name, document: props.account.document, email: props.account.email, plan_id: props.account.plan_id, custom_limits: props.account.custom_limits });
function saveFeatures(values: Record<string, string>) {
    router.put(route('superadmin.accounts.update', props.account.id), { ...base(), features: Object.fromEntries(Object.entries(values).map(([k, v]) => [k, v === 'inherit' ? null : v === 'on'])) } as Record<string, any>, { preserveScroll: true });
}
function openUser(u?: UserRow) {
    editingUser.value = u ?? null;
    userOpen.value = true;
}
/** Gaveta de assinatura com o que está em vigor (Trocar plano) ou já como cortesia (Dar cortesia). */
const draft = computed<SubscriptionDraft | null>(() => {
    const s = props.account.subscription;
    return s ? { plan_id: s.plan_id, discount: s.discount, courtesy: s.courtesy, billing_type: s.billing_type, next_due_date: s.next_due_date } : { plan_id: props.account.plan_id, discount: 0, courtesy: false, billing_type: null, next_due_date: null };
});
function openSubscription(asCourtesy: boolean) {
    courtesy.value = asCourtesy;
    subOpen.value = true;
}
const inTrial = computed(() => props.account.subscription?.status === 'trial');
const actions = computed(() => [
    { label: 'Trocar plano', hidden: !props.can.billing || props.account.deleted, action: () => openSubscription(false) },
    { label: 'Dar cortesia', hidden: !props.can.billing || props.account.deleted || props.account.subscription?.status === 'courtesy', action: () => openSubscription(true) },
    { label: 'Estender teste', hidden: !inTrial.value || props.account.deleted, action: () => (extending.value = { type: 'trial', accountId: props.account.id, until: props.account.subscription?.trial_ends_at ?? null }) },
    { label: 'Estender dias grátis', hidden: !props.account.can_extend_free || props.account.deleted, action: () => (extending.value = { type: 'free', accountId: props.account.id, until: props.account.free_until, reactivates: props.account.awaiting_plan }) },
    { divider: true, label: '' },
    { label: 'Acessar como admin', hidden: !props.account.admin || props.account.deleted, action: () => (impersonating.value = props.account.admin) },
    { label: 'Editar dados da conta', hidden: props.account.deleted, action: () => (editOpen.value = true) },
    { label: 'Ver usuários na lista geral', hidden: !props.can.users, action: () => router.visit(route('superadmin.users.index', { account: props.account.id })) },
    { label: 'Ver tudo no Log', action: () => router.visit(route('superadmin.activity', { account: props.account.id, period: 'all' })) },
    { divider: true, label: '' },
    { label: props.account.status === 'active' ? 'Suspender conta' : 'Reativar conta', hidden: props.account.deleted, danger: props.account.status === 'active', action: () => (props.account.status === 'active' ? ask(confirmSuspend(props.account)) : router.post(route('superadmin.accounts.status', props.account.id), {}, { preserveScroll: true })) },
    { label: 'Excluir conta', danger: true, hidden: props.account.deleted, action: () => router.delete(route('superadmin.accounts.destroy', props.account.id)) },
    { label: 'Restaurar conta', hidden: !props.account.deleted, action: () => router.post(route('superadmin.accounts.restore', props.account.id), {}, { preserveScroll: true }) },
]);
const customLimits = computed(() => Object.values(props.account.custom_limits ?? {}).some((v) => v !== null));
/** Um aviso só, o mais importante, sobre o que acontece com a conta (suspensa aguardando plano, cancelamento, envios pausados). */
const planNote = computed<{ tone: 'warning' | 'info'; text: string } | null>(() => {
    const a = props.account;
    if (a.awaiting_plan) return { tone: 'warning', text: 'Suspensa até contratar um plano pago: o administrador só entra em Plano e cobrança e, ao pagar, a conta volta sozinha.' };
    if (a.subscription?.canceled_at) return { tone: 'info', text: 'Sem renovação (assinatura inativa no Asaas): o cliente pode desfazer até o último dia. Depois, a conta vai para o plano gratuito, se os dias grátis ainda valerem, ou fica suspensa até contratar um plano.' };
    if (a.trial_ended && !a.subscription) return { tone: 'warning', text: 'Sem plano gratuito para voltar: envios pausados até a conta assinar.' };
    if (a.free_ended) return { tone: 'warning', text: 'O plano gratuito não renova: envios pausados até a conta contratar um plano pago.' };
    return null;
});
/** Próximo marco da conta: fim do teste, fim do plano cancelado, o vencimento ou o fim dos dias grátis. */
const nextDate = computed(() => {
    const s = props.account.subscription;
    if (s?.status === 'trial') return { label: 'Teste até', value: formatDate(s.trial_ends_at, false) };
    if (s?.canceled_at) return { label: 'Plano até', value: formatDate(s.ends_at, false) };
    if (s?.next_due_date && s.status !== 'courtesy') return { label: 'Próximo vencimento', value: formatDate(s.next_due_date, false) };
    if (props.account.free_until) return { label: 'Dias grátis até', value: formatDate(props.account.free_until, false) };
    return { label: 'Próximo vencimento', value: '—' };
});
const envelopesUse = computed(() => `${props.usage.envelopes_month.toLocaleString('pt-BR')}${props.usage.max_envelopes_month === null ? '' : ` de ${props.usage.max_envelopes_month.toLocaleString('pt-BR')}`}`);
const facts = computed(() => [
    { label: 'Plano', value: props.account.plan ?? 'Sem plano', detail: props.account.subscription?.status_label ?? (props.account.trial_ended ? 'teste encerrado' : 'sem assinatura') },
    { label: 'Receita', value: props.account.mrr === null ? '—' : money(props.account.mrr), detail: props.account.subscription?.courtesy || props.account.subscription?.status === 'courtesy' ? 'cortesia' : props.account.mrr === null ? 'sem assinatura paga' : 'por mês' },
    { label: nextDate.value.label, value: nextDate.value.value, detail: null },
    { label: 'Envelopes no mês', value: envelopesUse.value, detail: props.usage.max_envelopes_month === null ? 'sem limite' : `${Math.round((props.usage.envelopes_month / Math.max(1, props.usage.max_envelopes_month)) * 100)}% do limite` },
    { label: 'Último acesso', value: props.account.last_access_at ? relativeTime(props.account.last_access_at) : 'nunca', detail: null },
]);
const payMenu = (p: PaymentRow) => paymentMenu(p, ask);
const paymentTone = (s: string) => (s === 'received' ? 'success' : s === 'overdue' ? 'danger' : s === 'pending' ? 'warning' : 'neutral');
const logUrl = computed(() => route('superadmin.activity', { account: props.account.id, period: 'all' }));
</script>

<template>
    <Head :title="account.name" />
    <SuperadminLayout title="Clientes" :back="{ href: route('superadmin.accounts.index'), label: 'Clientes' }">
        <!-- Cabeçalho da conta: situação com o motivo, os números que importam e as ações num menu só. -->
        <section class="mb-6 rounded-lg border border-ink-100 bg-white p-4 sm:p-6">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-start">
                <div class="flex min-w-0 flex-1 items-start gap-4">
                    <UiIconAvatar :icon="Building2" :color-index="account.id" size="lg" />
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                            <h2 class="min-w-0 text-xl font-semibold break-words sm:text-2xl">{{ account.name }}</h2>
                            <UiBadge :tone="account.situation.tone">{{ account.situation.label }}</UiBadge>
                            <UiBadge v-if="account.plan" tone="info">{{ account.plan }}</UiBadge>
                        </div>
                        <p v-if="account.situation.reason" class="mt-1 text-sm" :class="account.status === 'suspended' ? 'text-danger-600' : 'text-ink-700'">
                            {{ account.status === 'suspended' ? 'Suspensa' : 'Situação' }}: {{ account.situation.reason }}<template v-if="account.status === 'suspended' && account.suspended_at"> · {{ relativeTime(account.suspended_at) }}</template>
                        </p>
                        <p class="mt-1 text-sm break-words text-ink-700">{{ account.email ?? 'sem e-mail' }}<template v-if="account.document"> · {{ account.document }}</template></p>
                        <p class="mt-0.5 text-xs text-ink-500">Cliente desde {{ formatDate(account.created_at, false) }} · ID <span class="tabular-nums">{{ account.id }}</span></p>
                    </div>
                </div>
                <UiDropdown :items="actions" label="Ações da conta">
                    <UiButton variant="primary" class="max-sm:w-full">Ações <ChevronDown :size="20" /></UiButton>
                </UiDropdown>
            </div>
            <dl class="mt-5 grid grid-cols-2 gap-x-4 gap-y-3 border-t border-ink-100 pt-4 sm:grid-cols-3 xl:grid-cols-5">
                <div v-for="f in facts" :key="f.label" class="min-w-0">
                    <dt class="text-xs text-ink-700">{{ f.label }}</dt>
                    <dd class="truncate font-display text-lg font-semibold tabular-nums" v-tooltip.truncated="f.value">{{ f.value }}</dd>
                    <dd v-if="f.detail" class="truncate text-xs text-ink-500">{{ f.detail }}</dd>
                </div>
            </dl>
        </section>

        <UiTabs v-model="tab" :tabs="tabs" class="mb-6" />

        <template v-if="tab === 'overview'">
            <div class="mb-6 grid grid-cols-2 gap-3 sm:gap-4 md:grid-cols-3 xl:grid-cols-5">
                <UsageMeter label="Usuários" :value="usage.users" :max="usage.max_users" />
                <UsageMeter label="Envelopes no mês" :value="usage.envelopes_month" :max="usage.max_envelopes_month" />
                <UsageMeter label="WhatsApp no mês" :value="usage.whatsapp_month" :max="usage.max_whatsapp_month" />
                <UsageMeter label="SMS no mês" :value="usage.sms_month" :max="usage.max_sms_month" />
                <!-- Armazenamento não é limite de plano (sempre ilimitado): por último e, no celular, na largura toda. -->
                <UsageMeter class="col-span-2 md:col-span-1" label="Armazenamento" :value="usage.storage_mb" :max="null" unit="MB" />
            </div>
            <!-- Tablet: plano e pessoas lado a lado e a atividade embaixo, na largura toda. -->
            <div class="grid grid-cols-1 items-start gap-6 md:grid-cols-2 lg:grid-cols-3">
                <UiCard title="Plano e assinatura">
                    <template v-if="can.billing && !account.deleted" #actions><button type="button" class="text-sm text-accent-600 hover:underline" @click="openSubscription(false)">Trocar plano</button></template>
                    <dl class="space-y-2.5 text-sm">
                        <div class="flex items-baseline justify-between gap-3"><dt class="text-ink-700">Plano</dt><dd class="font-medium">{{ account.plan ?? 'Sem plano' }}</dd></div>
                        <div v-if="customLimits" class="flex justify-between gap-3"><dt class="text-ink-700">Limites</dt><dd><UiBadge tone="accent">personalizados</UiBadge></dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-ink-700">Assinatura</dt><dd class="text-right">{{ account.subscription?.status_label ?? (account.trial_ended ? 'teste grátis encerrado' : 'nenhuma') }}</dd></div>
                        <div v-if="account.free_until" class="flex justify-between gap-3"><dt class="text-ink-700">Dias grátis</dt><dd class="text-right">{{ account.free_ended || account.awaiting_plan ? 'encerrados em' : 'até' }} {{ formatDate(account.free_until, false) }}</dd></div>
                        <div v-if="account.subscription?.status === 'trial'" class="flex justify-between gap-3"><dt class="text-ink-700">Teste até</dt><dd>{{ formatDate(account.subscription.trial_ends_at, false) }}</dd></div>
                        <template v-else-if="account.subscription?.canceled_at">
                            <div class="flex justify-between gap-3"><dt class="text-ink-700">Cancelada pelo cliente</dt><dd>{{ formatDate(account.subscription.canceled_at, false) }}</dd></div>
                            <div class="flex justify-between gap-3"><dt class="text-ink-700">Plano até</dt><dd>{{ formatDate(account.subscription.ends_at, false) }}</dd></div>
                        </template>
                        <template v-else-if="account.subscription">
                            <div class="flex justify-between gap-3"><dt class="text-ink-700">Valor</dt><dd class="tabular-nums">{{ money(account.subscription.value) }}<span v-if="account.subscription.cycle" class="text-ink-700">/{{ account.subscription.cycle === 'yearly' ? 'ano' : 'mês' }}</span></dd></div>
                            <div class="flex justify-between gap-3"><dt class="text-ink-700">Próximo vencimento</dt><dd>{{ formatDate(account.subscription.next_due_date, false) }}</dd></div>
                        </template>
                        <div class="flex justify-between gap-3"><dt class="text-ink-700">Envelopes enviados</dt><dd class="tabular-nums">{{ usage.envelopes_total }} no total</dd></div>
                        <div v-if="account.signup_origin" class="flex justify-between gap-4"><dt class="shrink-0 text-ink-700">Origem do cadastro</dt><dd v-tooltip.truncated="account.signup_origin" class="min-w-0 truncate">{{ account.signup_origin }}</dd></div>
                    </dl>
                    <UiAlert v-if="planNote" :tone="planNote.tone" class="mt-4">{{ planNote.text }}</UiAlert>
                </UiCard>
                <UiCard title="Pessoas">
                    <template v-if="activeUsers.length" #actions><button type="button" class="text-sm text-accent-600 hover:underline" @click="tab = 'users'">Ver todos</button></template>
                    <ul v-if="activeUsers.length" class="space-y-3">
                        <li v-for="u in activeUsers.slice(0, 5)" :key="u.id" class="flex items-center gap-3">
                            <UiAvatar :name="u.name" :src="u.avatar_url" :color-index="u.id" size="md" />
                            <div class="min-w-0 flex-1">
                                <p class="flex min-w-0 items-center gap-1.5 text-sm">
                                    <Link v-if="can.users" :href="route('superadmin.users.show', u.id)" class="truncate font-medium hover:underline">{{ u.name }}</Link><span v-else class="truncate font-medium">{{ u.name }}</span>
                                    <UiBadge v-if="u.is_superadmin" tone="accent">Equipe</UiBadge>
                                </p>
                                <p class="truncate text-xs text-ink-700">{{ roles[u.role] }} · {{ u.last_login_at ? relativeTime(u.last_login_at) : 'nunca acessou' }}</p>
                            </div>
                        </li>
                    </ul>
                    <template v-else>
                        <p class="text-sm text-ink-700">Nenhum usuário nesta conta.</p>
                        <UiButton v-if="can.users" size="sm" class="mt-3" @click="openUser()"><Plus :size="18" />Adicionar usuário</UiButton>
                    </template>
                </UiCard>
                <UiCard title="Atividade recente" class="md:col-span-2 lg:col-span-1">
                    <template v-if="timeline.length" #actions><button type="button" class="text-sm text-accent-600 hover:underline" @click="tab = 'activity'">Ver tudo</button></template>
                    <AccountTimeline :items="timeline.slice(0, 5)" />
                </UiCard>
            </div>
        </template>

        <template v-else-if="tab === 'users'">
            <div v-if="can.users && users.length" class="flex justify-end"><UiButton variant="primary" @click="openUser()"><Plus :size="20" />Adicionar usuário</UiButton></div>
            <UiDataTable>
                <table v-if="users.length" class="ods-table">
                    <thead><tr><th>Usuário</th><th class="hidden md:table-cell">Papel</th><th class="hidden sm:table-cell">Situação</th><th class="hidden lg:table-cell">Último acesso</th><th class="w-12"><span class="sr-only">Ações</span></th></tr></thead>
                    <tbody>
                        <tr v-for="u in users" :key="u.id" :class="{ 'opacity-60': u.deleted }">
                            <td class="w-full max-w-0">
                                <div class="flex items-center gap-3">
                                    <UiAvatar :name="u.name" :src="u.avatar_url" :color-index="u.id" size="md" />
                                    <div class="min-w-0">
                                        <p class="flex min-w-0 items-center gap-1.5">
                                            <Link v-if="can.users" :href="route('superadmin.users.show', u.id)" class="truncate font-medium hover:underline">{{ u.name }}</Link><span v-else class="truncate font-medium">{{ u.name }}</span>
                                            <UiBadge v-if="u.is_superadmin" tone="accent">Equipe</UiBadge>
                                        </p>
                                        <p class="truncate text-xs text-ink-700">{{ u.email }}</p>
                                        <!-- Celular: papel e situação abaixo do nome (as colunas ficam escondidas). -->
                                        <p class="mt-1 flex flex-wrap items-center gap-1.5 text-xs text-ink-700 md:hidden">
                                            <span>{{ roles[u.role] }}</span><UiBadge class="sm:hidden" :tone="userStatus(u).tone">{{ userStatus(u).label }}</UiBadge>
                                        </p>
                                    </div>
                                </div>
                            </td>
                            <td class="hidden whitespace-nowrap md:table-cell">{{ roles[u.role] }}</td>
                            <td class="hidden whitespace-nowrap sm:table-cell"><UiBadge :tone="userStatus(u).tone">{{ userStatus(u).label }}</UiBadge></td>
                            <td class="hidden whitespace-nowrap text-ink-700 lg:table-cell" v-tooltip="formatDate(u.last_login_at)">{{ u.last_login_at ? relativeTime(u.last_login_at) : 'nunca' }}</td>
                            <td>
                                <UiDropdown v-if="can.users && !u.is_superadmin" :items="userMenu(u, me, { edit: () => openUser(u), detail: true, impersonate: (x) => (impersonating = x) })"><button type="button" class="rounded-sm p-2 hover:bg-ink-050" :aria-label="`Ações para ${u.name}`"><MoreVertical :size="24" /></button></UiDropdown>
                            </td>
                        </tr>
                    </tbody>
                </table>
                <UiEmptyState v-else title="Nenhum usuário nesta conta" :description="can.users ? 'Adicione quem vai usar o ODSign nesta conta.' : undefined">
                    <UiButton v-if="can.users" variant="primary" @click="openUser()"><Plus :size="20" />Adicionar usuário</UiButton>
                </UiEmptyState>
            </UiDataTable>
        </template>

        <UiCard v-else-if="tab === 'features'" title="Funcionalidades da conta">
            <FeatureOverrides :features="features" hint="Herdar segue o plano (ou o padrão da plataforma). O ajuste de um usuário fica no perfil dele." :context="{ scope: 'account', plan: account.plan }" @save="saveFeatures" />
        </UiCard>

        <template v-else-if="tab === 'billing'">
            <div v-if="can.billing && payments.length" class="flex flex-wrap justify-end gap-2">
                <UiButton :href="route('superadmin.billing.index', { account: account.id })">Ver em Cobranças</UiButton>
                <UiButton v-if="!account.deleted" variant="primary" @click="payOpen = true"><Plus :size="20" />Cobrança avulsa</UiButton>
            </div>
            <UiDataTable>
                <table v-if="payments.length" class="ods-table">
                    <thead><tr><th>Vencimento</th><th class="hidden md:table-cell">Descrição</th><th class="text-right">Valor</th><th class="hidden sm:table-cell">Situação</th><th v-if="can.billing" class="w-12"><span class="sr-only">Ações</span></th></tr></thead>
                    <tbody>
                        <tr v-for="p in payments" :key="p.id">
                            <td class="w-full max-w-0 md:w-auto md:max-w-none">
                                <span class="whitespace-nowrap">{{ formatDate(p.due_date, false) }}</span>
                                <!-- Celular: a descrição e a situação abaixo do vencimento. -->
                                <p class="mt-0.5 flex flex-wrap items-center gap-1.5 text-xs text-ink-700 md:hidden">
                                    <span v-if="p.description" class="max-w-full truncate">{{ p.description }}</span>
                                    <UiBadge class="sm:hidden" :tone="paymentTone(p.status)">{{ p.status_label }}</UiBadge>
                                </p>
                            </td>
                            <td class="hidden md:table-cell"><span class="block max-w-xs truncate" v-tooltip.truncated="p.description ?? ''">{{ p.description ?? '—' }}</span></td>
                            <td class="text-right whitespace-nowrap tabular-nums">{{ money(p.value) }}</td>
                            <td class="hidden whitespace-nowrap sm:table-cell"><UiBadge :tone="paymentTone(p.status)">{{ p.status_label }}</UiBadge></td>
                            <td v-if="can.billing"><UiDropdown :items="payMenu(p)"><button type="button" class="rounded-sm p-2 hover:bg-ink-050" :aria-label="`Ações da cobrança de ${formatDate(p.due_date, false)}`"><MoreVertical :size="24" /></button></UiDropdown></td>
                        </tr>
                    </tbody>
                </table>
                <UiEmptyState v-else title="Nenhuma cobrança" description="As faturas desta conta aparecem aqui.">
                    <div v-if="can.billing" class="flex flex-wrap justify-center gap-2">
                        <UiButton :href="route('superadmin.billing.index', { account: account.id })">Ver em Cobranças</UiButton>
                        <UiButton v-if="!account.deleted" variant="primary" @click="payOpen = true"><Plus :size="20" />Cobrança avulsa</UiButton>
                    </div>
                </UiEmptyState>
            </UiDataTable>
        </template>

        <UiCard v-else title="Atividade da conta" description="O log, as cobranças e as conversas de atendimento, do mais novo para o mais antigo.">
            <template #actions><Link :href="logUrl" class="text-sm text-accent-600 hover:underline">Ver tudo no Log</Link></template>
            <AccountTimeline :items="timeline" />
        </UiCard>

        <AccountFormDrawer v-model:open="editOpen" :account="account" :plans="plans" />
        <UserFormDrawer v-model:open="userOpen" :user="editingUser" :roles="roles" :fixed-account="self" />
        <SubscriptionDrawer v-if="can.billing" v-model:open="subOpen" :plans="subscriptionPlans" :account="self" :draft="draft" :courtesy="courtesy" :title="courtesy ? `Dar cortesia · ${account.name}` : `Trocar plano · ${account.name}`" />
        <OneOffDrawer v-if="can.billing" v-model:open="payOpen" :account="self" />
        <ExtendDialog v-model:target="extending" />
        <ImpersonateDialog v-model:target="impersonating" />
        <ConfirmDialog v-model:request="confirmRequest" />
    </SuperadminLayout>
</template>
