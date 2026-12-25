<script setup lang="ts">
import UiEmptyState from '@/Components/ui/UiEmptyState.vue';
import UiDataTable from '@/Components/ui/UiDataTable.vue';
import { computed, ref } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { ArrowDropDown, Plus, Building2 } from '@/icons';
import SuperadminLayout from '@/Layouts/SuperadminLayout.vue';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiAvatar from '@/Components/ui/UiAvatar.vue';
import UiIconAvatar from '@/Components/ui/UiIconAvatar.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import UiDetail from '@/Components/ui/UiDetail.vue';
import UiDropdown from '@/Components/ui/UiDropdown.vue';
import UiRowMenu from '@/Components/ui/UiRowMenu.vue';
import UiPageTabs from '@/Components/ui/UiPageTabs.vue';
import AccountTimeline, { type TimelineItem } from '@/Components/Superadmin/AccountTimeline.vue';
import AccountFormDrawer from '@/Components/Superadmin/AccountFormDrawer.vue';
import ConfirmDialog from '@/Components/ConfirmDialog.vue';
import DetailHeader from '@/Components/Superadmin/DetailHeader.vue';
import { useTabUrl } from '@/composables/useTabUrl';
import ExtendDialog, { type ExtendTarget } from '@/Components/Superadmin/ExtendDialog.vue';
import FeatureOverrides from '@/Components/Superadmin/FeatureOverrides.vue';
import ImpersonateDialog, { type ImpersonateTarget } from '@/Components/Superadmin/ImpersonateDialog.vue';
import OneOffDrawer from '@/Components/Superadmin/OneOffDrawer.vue';
import SubscriptionDrawer, { type PlanOption, type SubscriptionDraft } from '@/Components/Superadmin/SubscriptionDrawer.vue';
import UsageMeter from '@/Components/Superadmin/UsageMeter.vue';
import UserFormDrawer from '@/Components/Superadmin/UserFormDrawer.vue';
import { confirmSettle, KIND_LABELS, type UsageAccount } from '@/Components/Superadmin/usageActions';
import { confirmDeleteAccount, confirmSuspend, reactivate } from '@/Components/Superadmin/accountActions';
import { paymentMenu, type PaymentRow } from '@/Components/Superadmin/paymentActions';
import { useConfirm } from '@/composables/useConfirm';
import { userMenu, userStatus } from '@/Components/Superadmin/userActions';
import type { AccountSituation, CustomerCan, FeatureRow, Option, UserRow } from '@/Components/Superadmin/types';
import { envelopes } from '@/Components/Plans/usage';
import { formatDate, money, relativeTime } from '@/lib/format';
import { billingTone } from '@/lib/tones';

interface Sub { status: string; status_label: string; value: number; next_due_date: string | null; trial_ends_at: string | null; canceled_at: string | null; ends_at: string | null; plan_id: number | null; discount: number; courtesy: boolean; billing_type: string | null; cycle: string | null }
const props = defineProps<{
    account: {
        id: number; name: string; document: string | null; email: string | null; status: string; plan: string | null; plan_id: number | null; custom_limits: Record<string, number | null>; created_at: string; suspended_at: string | null;
        admin_id: number | null; admin: ImpersonateTarget | null; subscription: Sub | null; mrr: number | null; situation: AccountSituation; last_access_at: string | null;
        trial_ended: boolean; free_until: string | null; free_ended: boolean; can_extend_free: boolean; awaiting_plan: boolean; signup_origin: string | null;
    };
    usage: { users: number; max_users: number | null; envelopes_month: number; envelopes_total: number; max_envelopes_month: number | null; storage_mb: number; whatsapp_month: number; max_whatsapp_month: number | null; sms_month: number; max_sms_month: number | null; links: { links: { used: number; limit: number | null }; custom: { used: number; limit: number | null } } | null };
    users: UserRow[];
    payments: PaymentRow[];
    featureRows: FeatureRow[];
    timeline: TimelineItem[];
    plans: Option[];
    subscriptionPlans: PlanOption[];
    usageBilling: UsageAccount | null;
    roles: Record<string, string>;
    can: CustomerCan;
    tab: string;
}>();
const me = computed(() => usePage().props.auth.user?.id);
const tab = useTabUrl(props.tab, ['overview', 'users', 'features', 'billing', 'activity']);
const tabs = computed(() => [
    { key: 'overview', label: 'Visão geral' },
    { key: 'users', label: 'Usuários', count: props.users.length },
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
function saveFeatures(values: Record<string, string>) {
    router.put(route('superadmin.accounts.update', props.account.id), { features: Object.fromEntries(Object.entries(values).map(([k, v]) => [k, v === 'inherit' ? null : v === 'on'])) } as Record<string, any>, { preserveScroll: true });
}
function openUser(u?: UserRow) {
    editingUser.value = u ?? null;
    userOpen.value = true;
}
/** Gaveta de assinatura com o que está em vigor (Trocar plano) ou já como cortesia (Dar cortesia). */
const draft = computed<SubscriptionDraft | null>(() => {
    const s = props.account.subscription;
    // Em teste e na cortesia não há desconto combinado: vale o do plano, como em quem ainda não tem assinatura.
    return s ? { plan_id: s.plan_id, discount: s.courtesy || s.status === 'trial' ? null : s.discount, courtesy: s.courtesy, billing_type: s.billing_type, next_due_date: s.next_due_date } : { plan_id: props.account.plan_id, discount: null, courtesy: false, billing_type: null, next_due_date: null };
});
function openSubscription(asCourtesy: boolean) {
    courtesy.value = asCourtesy;
    subOpen.value = true;
}
const inTrial = computed(() => props.account.subscription?.status === 'trial');
const actions = computed(() => [
    { label: 'Trocar plano', hidden: !props.can.billing, action: () => openSubscription(false) },
    { label: 'Dar cortesia', hidden: !props.can.billing || props.account.subscription?.status === 'courtesy', action: () => openSubscription(true) },
    { label: 'Estender teste', hidden: !inTrial.value, action: () => (extending.value = { type: 'trial', accountId: props.account.id, until: props.account.subscription?.trial_ends_at ?? null }) },
    { label: 'Estender dias grátis', hidden: !props.account.can_extend_free, action: () => (extending.value = { type: 'free', accountId: props.account.id, until: props.account.free_until, reactivates: props.account.awaiting_plan }) },
    { divider: true, label: '' },
    { label: props.account.admin?.refusal ? 'Acessar como admin (conta suspensa)' : 'Acessar como admin', disabled: !!props.account.admin?.refusal, hidden: !props.account.admin, action: () => (impersonating.value = props.account.admin) },
    { label: 'Editar dados da conta', action: () => (editOpen.value = true) },
    { label: 'Ver usuários na lista geral', hidden: !props.can.users, action: () => router.visit(route('superadmin.users.index', { account: props.account.id })) },
    { label: 'Ver tudo no Log', action: () => router.visit(route('superadmin.activity', { account: props.account.id, period: 'all' })) },
    { divider: true, label: '' },
    { label: props.account.status === 'active' ? 'Suspender conta' : 'Reativar conta', danger: props.account.status === 'active', action: () => (props.account.status === 'active' ? ask(confirmSuspend(props.account)) : reactivate(props.account.id)) },
    { label: 'Excluir conta', danger: true, action: () => ask(confirmDeleteAccount(props.account, undefined, props.usageBilling?.must_settle ? props.usageBilling.balance.total : 0)) },
]);
const customLimits = computed(() => Object.values(props.account.custom_limits ?? {}).some((v) => v !== null));
/** Um aviso só, o mais importante, sobre o que acontece com a conta (envios parados, cancelamento). */
const planNote = computed<{ tone: 'warning' | 'info'; text: string } | null>(() => {
    const a = props.account;
    if (a.awaiting_plan) return { tone: 'warning', text: 'Envios parados até contratar um plano pago: a conta entra, vê e baixa tudo e, ao pagar, volta a enviar sozinha.' };
    if (a.subscription?.canceled_at) return { tone: 'info', text: 'Sem renovação (assinatura inativa no Asaas): o cliente pode desfazer até o último dia. Depois, a conta vai para o plano gratuito, se os dias grátis ainda valerem, ou para de enviar até contratar um plano.' };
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
const paymentTone = billingTone;
const logUrl = computed(() => route('superadmin.activity', { account: props.account.id, period: 'all' }));
</script>

<template>
    <Head :title="account.name" />
    <SuperadminLayout title="Contas e usuários" :back="{ href: route('superadmin.accounts.index'), label: 'Contas e usuários' }">
        <!-- Cabeçalho da conta: situação com o motivo, os números que importam e as ações num menu só. -->
        <DetailHeader :title="account.name">
            <template #avatar><UiIconAvatar :icon="Building2" :color-index="account.id" size="lg" /></template>
            <template #badges>
                <UiBadge :tone="account.situation.tone">{{ account.situation.label }}</UiBadge>
                <UiBadge v-if="account.plan" tone="info">{{ account.plan }}</UiBadge>
            </template>
            <p v-if="account.situation.reason" class="mt-1 text-sm" :class="account.status === 'suspended' ? 'text-danger-600' : 'text-on-surface-variant'">
                {{ account.status === 'suspended' ? account.situation.label : 'Situação' }}: {{ account.situation.reason }}<template v-if="account.status === 'suspended' && account.suspended_at"> · {{ relativeTime(account.suspended_at) }}</template>
            </p>
            <p class="mt-1 text-sm break-words text-on-surface-variant">{{ account.email ?? 'sem e-mail' }}<template v-if="account.document"> · <span class="whitespace-nowrap">{{ account.document }}</span></template></p>
            <p class="mt-0.5 text-xs text-on-surface-variant">Cliente desde {{ formatDate(account.created_at, false) }} · ID {{ account.id }}</p>
            <template #actions>
                <UiDropdown :items="actions" label="Ações da conta" class="max-sm:w-full">
                    <UiButton variant="primary" class="max-sm:w-full">Ações<ArrowDropDown :size="18" aria-hidden="true" /></UiButton>
                </UiDropdown>
            </template>
            <template #footer>
                <dl class="grid grid-cols-2 gap-x-4 gap-y-3 sm:grid-cols-3 xl:grid-cols-5">
                    <div v-for="f in facts" :key="f.label" class="min-w-0">
                        <dt class="text-xs text-on-surface-variant">{{ f.label }}</dt>
                        <dd class="truncate text-lg font-semibold" v-tooltip.truncated="f.value">{{ f.value }}</dd>
                        <dd v-if="f.detail" class="truncate text-xs text-on-surface-variant">{{ f.detail }}</dd>
                    </div>
                </dl>
            </template>
        </DetailHeader>

        <UiPageTabs v-model="tab" :tabs="tabs" label="Seções da conta" class="mb-6" />

        <template v-if="tab === 'overview'">
            <div class="mb-6 grid grid-cols-2 gap-3 sm:gap-4 md:grid-cols-3 xl:grid-cols-5">
                <UsageMeter label="Usuários" :value="usage.users" :max="usage.max_users" />
                <UsageMeter label="Envelopes no mês" :value="usage.envelopes_month" :max="usage.max_envelopes_month" />
                <UsageMeter label="WhatsApp no mês" :value="usage.whatsapp_month" :max="usage.max_whatsapp_month" />
                <UsageMeter label="SMS no mês" :value="usage.sms_month" :max="usage.max_sms_month" />
                <template v-if="usage.links">
                    <UsageMeter label="Links curtos no mês" :value="usage.links.links.used" :max="usage.links.links.limit" />
                    <UsageMeter label="Finais personalizados" :value="usage.links.custom.used" :max="usage.links.custom.limit" />
                </template>
                <!-- Armazenamento não é limite de plano (sempre ilimitado): por último e, no celular, na largura toda. -->
                <UsageMeter class="col-span-2 md:col-span-1" label="Armazenamento" :value="usage.storage_mb" :max="null" unit="MB" />
            </div>
            <!-- Até o computador largo: plano e pessoas lado a lado e a atividade embaixo, na largura toda. -->
            <div class="grid grid-cols-1 items-start gap-6 md:grid-cols-2 xl:grid-cols-3">
                <UiCard title="Plano e assinatura">
                    <template v-if="can.billing" #actions><UiButton variant="ghost" @click="openSubscription(false)">Trocar plano</UiButton></template>
                    <dl class="space-y-2.5 text-sm">
                        <UiDetail label="Plano"><span class="font-medium">{{ account.plan ?? 'Sem plano' }}</span></UiDetail>
                        <UiDetail v-if="customLimits" label="Limites"><UiBadge tone="accent">personalizados</UiBadge></UiDetail>
                        <UiDetail label="Assinatura" :value="account.subscription?.status_label ?? (account.trial_ended ? 'teste grátis encerrado' : 'nenhuma')" />
                        <UiDetail v-if="account.free_until" label="Dias grátis" :value="`${account.free_ended || account.awaiting_plan ? 'encerrados em' : 'até'} ${formatDate(account.free_until, false)}`" />
                        <UiDetail v-if="account.subscription?.status === 'trial'" label="Teste até" :value="formatDate(account.subscription.trial_ends_at, false)" />
                        <template v-else-if="account.subscription?.canceled_at">
                            <UiDetail label="Cancelada pelo cliente" :value="formatDate(account.subscription.canceled_at, false)" />
                            <UiDetail label="Plano até" :value="formatDate(account.subscription.ends_at, false)" />
                        </template>
                        <template v-else-if="account.subscription">
                            <UiDetail label="Valor">{{ money(account.subscription.value) }}<span v-if="account.subscription.cycle" class="text-on-surface-variant">/{{ account.subscription.cycle === 'yearly' ? 'ano' : 'mês' }}</span></UiDetail>
                            <UiDetail label="Próximo vencimento" :value="formatDate(account.subscription.next_due_date, false)" />
                        </template>
                        <UiDetail label="Envelopes enviados">{{ usage.envelopes_total }} no total</UiDetail>
                        <UiDetail v-if="account.signup_origin" label="Origem do cadastro"><span v-tooltip.truncated="account.signup_origin" class="block truncate">{{ account.signup_origin }}</span></UiDetail>
                    </dl>
                    <UiAlert v-if="planNote" :tone="planNote.tone" class="mt-4">{{ planNote.text }}</UiAlert>
                </UiCard>
                <UiCard title="Pessoas">
                    <template v-if="users.length" #actions><UiButton variant="ghost" @click="tab = 'users'">Ver todos</UiButton></template>
                    <ul v-if="users.length" class="space-y-3">
                        <li v-for="u in users.slice(0, 5)" :key="u.id" class="flex items-center gap-3">
                            <UiAvatar :name="u.name" :src="u.avatar_url" :color-index="u.id" size="md" />
                            <div class="min-w-0 flex-1">
                                <p class="flex min-w-0 items-center gap-1.5 text-sm">
                                    <Link v-if="can.users && (!u.is_superadmin || can.team)" :href="route('superadmin.users.show', u.id)" class="ods-row-link truncate font-medium">{{ u.name }}</Link><span v-else class="truncate font-medium">{{ u.name }}</span>
                                    <UiBadge v-if="u.is_superadmin" tone="accent">Equipe</UiBadge>
                                </p>
                                <p class="truncate text-xs text-on-surface-variant">{{ roles[u.role] }} · {{ u.last_login_at ? relativeTime(u.last_login_at) : 'nunca acessou' }}</p>
                            </div>
                        </li>
                    </ul>
                    <template v-else>
                        <p class="text-sm text-on-surface-variant">Nenhum usuário nesta conta.</p>
                        <UiButton v-if="can.users" size="sm" class="mt-3" @click="openUser()"><Plus :size="18" />Adicionar usuário</UiButton>
                    </template>
                </UiCard>
                <UiCard title="Atividade recente" class="md:col-span-2 xl:col-span-1">
                    <template v-if="timeline.length" #actions><UiButton variant="ghost" @click="tab = 'activity'">Ver tudo</UiButton></template>
                    <AccountTimeline :items="timeline.slice(0, 5)" />
                </UiCard>
            </div>
        </template>

        <template v-else-if="tab === 'users'">
            <div v-if="can.users && users.length" class="flex justify-end"><UiButton variant="primary" @click="openUser()"><Plus :size="18" />Adicionar usuário</UiButton></div>
            <UiDataTable>
                <table v-if="users.length" class="ods-table">
                    <thead><tr><th>Usuário</th><th class="hidden md:table-cell">Papel</th><th class="hidden sm:table-cell">Situação</th><th class="hidden lg:table-cell">Último acesso</th><th class="w-12"><span class="sr-only">Ações</span></th></tr></thead>
                    <tbody>
                        <tr v-for="u in users" :key="u.id">
                            <td class="w-full max-w-0">
                                <div class="flex items-center gap-3">
                                    <UiAvatar :name="u.name" :src="u.avatar_url" :color-index="u.id" size="md" />
                                    <div class="min-w-0">
                                        <p class="flex min-w-0 items-center gap-1.5">
                                            <Link v-if="can.users && (!u.is_superadmin || can.team)" :href="route('superadmin.users.show', u.id)" class="ods-row-link truncate font-medium">{{ u.name }}</Link><span v-else class="truncate font-medium">{{ u.name }}</span>
                                            <UiBadge v-if="u.is_superadmin" tone="accent">Equipe</UiBadge>
                                        </p>
                                        <p class="truncate text-xs text-on-surface-variant">{{ u.email }}</p>
                                        <!-- Celular: papel e situação abaixo do nome (as colunas ficam escondidas). -->
                                        <p class="mt-1 flex flex-wrap items-center gap-1.5 text-xs text-on-surface-variant md:hidden">
                                            <span>{{ roles[u.role] }}</span><UiBadge class="sm:hidden" :tone="userStatus(u).tone">{{ userStatus(u).label }}</UiBadge>
                                        </p>
                                    </div>
                                </div>
                            </td>
                            <td class="hidden whitespace-nowrap md:table-cell">{{ roles[u.role] }}</td>
                            <td class="hidden whitespace-nowrap sm:table-cell"><UiBadge :tone="userStatus(u).tone">{{ userStatus(u).label }}</UiBadge></td>
                            <td class="hidden whitespace-nowrap text-on-surface-variant lg:table-cell" v-tooltip="formatDate(u.last_login_at)">{{ u.last_login_at ? relativeTime(u.last_login_at) : 'nunca' }}</td>
                            <td>
                                <UiRowMenu v-if="can.users && !u.is_superadmin" :items="userMenu(u, me, { edit: () => openUser(u), detail: true, impersonate: (x) => (impersonating = x), ask })" :label="`Ações para ${u.name}`" />
                            </td>
                        </tr>
                    </tbody>
                </table>
                <UiEmptyState v-else title="Nenhum usuário nesta conta" :description="can.users ? 'Adicione quem vai usar o ODSign nesta conta.' : undefined">
                    <UiButton v-if="can.users" variant="primary" @click="openUser()"><Plus :size="18" />Adicionar usuário</UiButton>
                </UiEmptyState>
            </UiDataTable>
        </template>

        <FeatureOverrides v-else-if="tab === 'features'" title="Funcionalidades da conta" :features="featureRows" hint="Herdar segue o plano (ou o padrão da plataforma). O ajuste de um usuário fica no perfil dele." :context="{ scope: 'account', plan: account.plan }" @save="saveFeatures" />

        <template v-else-if="tab === 'billing'">
            <!-- Pague pelo uso ou excedente: o que ainda não foi cobrado. As faturas estão em Cobranças. -->
            <UiCard v-if="usageBilling" class="mb-6" :title="usageBilling.kind ? KIND_LABELS[usageBilling.kind] : 'Uso por envelope'" :description="usageBilling.kind ? undefined : 'A conta não usa mais o Pague pelo uso nem o excedente.'">
                <template v-if="can.billing" #actions>
                    <UiButton variant="ghost" :href="route('superadmin.billing.index', { tab: 'usage', usage_view: 'all', usage_q: account.name })">Ver faturas</UiButton>
                    <UiButton v-if="usageBilling.balance.total > 0" @click="ask(confirmSettle(account, usageBilling.balance))">Cobrar já o uso</UiButton>
                </template>
                <dl class="grid grid-cols-2 gap-4 text-sm lg:grid-cols-4">
                    <UiDetail stacked label="Neste mês, até agora">{{ money(usageBilling.amount) }} · {{ envelopes(usageBilling.envelopes) }}</UiDetail>
                    <UiDetail stacked label="Faturas em aberto">{{ money(usageBilling.open) }}</UiDetail>
                    <UiDetail stacked label="Limite por mês">{{ usageBilling.cap === null ? 'sem limite' : envelopes(usageBilling.cap) }}</UiDetail>
                    <UiDetail stacked label="Cartão">{{ usageBilling.card ?? 'sem cartão' }}</UiDetail>
                </dl>
            </UiCard>
            <div v-if="can.billing && payments.length" class="flex flex-wrap justify-end gap-2">
                <UiButton :href="route('superadmin.billing.index', { account: account.id })">Ver em Cobranças</UiButton>
                <UiButton variant="primary" @click="payOpen = true"><Plus :size="18" />Cobrança avulsa</UiButton>
            </div>
            <UiDataTable>
                <table v-if="payments.length" class="ods-table">
                    <thead><tr><th>Vencimento</th><th class="hidden md:table-cell">Descrição</th><th class="text-right">Valor</th><th class="hidden sm:table-cell">Situação</th><th v-if="can.billing" class="w-12"><span class="sr-only">Ações</span></th></tr></thead>
                    <tbody>
                        <tr v-for="p in payments" :key="p.id">
                            <td class="w-full max-w-0 md:w-auto md:max-w-none">
                                <span class="whitespace-nowrap">{{ formatDate(p.due_date, false) }}</span>
                                <!-- Celular: a descrição e a situação abaixo do vencimento. -->
                                <p class="mt-0.5 flex flex-wrap items-center gap-1.5 text-xs text-on-surface-variant md:hidden">
                                    <span v-if="p.description" class="max-w-full truncate">{{ p.description }}</span>
                                    <UiBadge class="sm:hidden" :tone="paymentTone(p.status)">{{ p.status_label }}</UiBadge>
                                </p>
                            </td>
                            <td class="hidden md:table-cell"><span class="block max-w-xs truncate" v-tooltip.truncated="p.description ?? ''">{{ p.description ?? '—' }}</span></td>
                            <td class="text-right whitespace-nowrap tabular-nums">{{ money(p.value) }}</td>
                            <td class="hidden whitespace-nowrap sm:table-cell"><UiBadge :tone="paymentTone(p.status)">{{ p.status_label }}</UiBadge></td>
                            <td v-if="can.billing"><UiRowMenu :items="payMenu(p)" :label="`Ações da cobrança de ${formatDate(p.due_date, false)}`" /></td>
                        </tr>
                    </tbody>
                </table>
                <UiEmptyState v-else title="Nenhuma cobrança" description="As faturas desta conta aparecem aqui.">
                    <div v-if="can.billing" class="flex flex-wrap justify-center gap-2">
                        <UiButton :href="route('superadmin.billing.index', { account: account.id })">Ver em Cobranças</UiButton>
                        <UiButton variant="primary" @click="payOpen = true"><Plus :size="18" />Cobrança avulsa</UiButton>
                    </div>
                </UiEmptyState>
            </UiDataTable>
        </template>

        <UiCard v-else title="Atividade da conta" description="O log e as cobranças, do mais novo para o mais antigo.">
            <template #actions><UiButton variant="ghost" :href="logUrl">Ver tudo no Log</UiButton></template>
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
