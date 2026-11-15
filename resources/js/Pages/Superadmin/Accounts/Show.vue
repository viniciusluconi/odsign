<script setup lang="ts">
import UiEmptyState from '@/Components/ui/UiEmptyState.vue';
import UiDataTable from '@/Components/ui/UiDataTable.vue';
import { computed, ref, watch } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { LogIn, MoreHorizontal, MoreVertical, Pencil, Plus, Building2 } from '@/icons';
import SuperadminLayout from '@/Layouts/SuperadminLayout.vue';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiAvatar from '@/Components/ui/UiAvatar.vue';
import UiIconAvatar from '@/Components/ui/UiIconAvatar.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import UiDropdown from '@/Components/ui/UiDropdown.vue';
import UiTabs from '@/Components/ui/UiTabs.vue';
import ActivityTimeline from '@/Components/Superadmin/ActivityTimeline.vue';
import AccountFormDrawer from '@/Components/Superadmin/AccountFormDrawer.vue';
import FeatureOverrides from '@/Components/Superadmin/FeatureOverrides.vue';
import UsageMeter from '@/Components/Superadmin/UsageMeter.vue';
import UserFormDrawer from '@/Components/Superadmin/UserFormDrawer.vue';
import { userMenu, userStatus } from '@/Components/Superadmin/userActions';
import type { ActivityItem, CustomerCan, FeatureRow, Option, UserRow } from '@/Components/Superadmin/types';
import { formatDate, money, relativeTime } from '@/lib/format';
import { useFeature } from '@/composables/useFeature';

const props = defineProps<{
    account: { id: number; name: string; document: string | null; email: string | null; status: string; plan: string | null; plan_id: number | null; custom_limits: Record<string, number | null>; deleted: boolean; created_at: string; suspended_at: string | null; admin_id: number | null; subscription: { status: string; status_label: string; value: number; next_due_date: string | null; trial_ends_at: string | null; canceled_at: string | null; ends_at: string | null } | null; trial_ended: boolean; free_until: string | null; free_ended: boolean; awaiting_plan: boolean; signup_origin: string | null };
    usage: { users: number; max_users: number | null; envelopes_month: number; envelopes_total: number; max_envelopes_month: number | null; storage_mb: number; whatsapp_month: number; max_whatsapp_month: number | null; sms_month: number; max_sms_month: number | null };
    users: UserRow[];
    payments: { id: number; value: number; due_date: string; status: string }[];
    features: FeatureRow[];
    activity: ActivityItem[];
    plans: Option[];
    roles: Record<string, string>;
    can: CustomerCan;
    tab: string;
}>();
const { has } = useFeature();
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
const editOpen = ref(false);
const userOpen = ref(false);
const editingUser = ref<UserRow | null>(null);
const accountOption = computed(() => [{ id: props.account.id, name: props.account.name }]);
const base = () => ({ name: props.account.name, document: props.account.document, email: props.account.email, plan_id: props.account.plan_id, custom_limits: props.account.custom_limits });
function saveFeatures(values: Record<string, string>) {
    router.put(route('superadmin.accounts.update', props.account.id), { ...base(), features: Object.fromEntries(Object.entries(values).map(([k, v]) => [k, v === 'inherit' ? null : v === 'on'])) } as Record<string, any>, { preserveScroll: true });
}
function openUser(u?: UserRow) {
    editingUser.value = u ?? null;
    userOpen.value = true;
}
const moreMenu = computed(() => [
    { label: props.account.status === 'active' ? 'Suspender conta' : 'Reativar conta', action: () => router.post(route('superadmin.accounts.status', props.account.id), {}, { preserveScroll: true }) },
    { label: 'Ver usuários na lista geral', hidden: !props.can.users, action: () => router.visit(route('superadmin.users.index', { account: props.account.id })) },
    { divider: true, label: '' },
    { label: 'Excluir conta', danger: true, action: () => router.delete(route('superadmin.accounts.destroy', props.account.id)) },
]);
const status = computed(() => (props.account.deleted ? { label: 'Excluída', tone: 'neutral' as const } : props.account.status === 'active' ? { label: 'Ativa', tone: 'success' as const } : { label: 'Suspensa', tone: 'danger' as const }));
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
const paymentTone = (s: string) => (s === 'received' || s === 'confirmed' ? 'success' : s === 'overdue' ? 'danger' : 'neutral');
const PAYMENT: Record<string, string> = { received: 'Paga', confirmed: 'Confirmada', overdue: 'Vencida', pending: 'Pendente', canceled: 'Cancelada', cancelled: 'Cancelada' };
</script>

<template>
    <Head :title="account.name" />
    <SuperadminLayout title="Clientes" :back="{ href: route('superadmin.accounts.index'), label: 'Contas' }">
        <!-- Cabeçalho da conta: no celular, os botões descem para uma linha própria (Editar só com o ícone ao lado do Acessar como). -->
        <section class="mb-6 flex flex-col gap-4 rounded-lg border border-ink-100 bg-white p-4 sm:flex-row sm:items-start sm:p-6">
            <div class="flex min-w-0 flex-1 items-start gap-4">
                <UiIconAvatar :icon="Building2" :color-index="account.id" size="lg" />
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                        <h2 class="min-w-0 text-xl font-semibold break-words sm:text-2xl">{{ account.name }}</h2>
                        <UiBadge :tone="status.tone">{{ status.label }}</UiBadge>
                        <UiBadge v-if="account.plan" tone="info">{{ account.plan }}</UiBadge>
                    </div>
                    <p class="mt-1 text-sm break-words text-ink-700">{{ account.email ?? 'sem e-mail' }}<template v-if="account.document"> · {{ account.document }}</template></p>
                    <p class="mt-0.5 text-xs text-ink-500">Cliente desde {{ formatDate(account.created_at, false) }} · ID <span class="tabular-nums">{{ account.id }}</span></p>
                    <p v-if="account.status === 'suspended' && account.suspended_at" class="mt-1 text-sm text-danger-600">Suspensa {{ relativeTime(account.suspended_at) }}.</p>
                </div>
            </div>
            <div class="flex shrink-0 items-center gap-2">
                <UiButton v-if="account.admin_id" class="flex-1 sm:flex-none" @click="router.post(route('superadmin.impersonate', account.admin_id))"><LogIn :size="20" />Acessar como admin</UiButton>
                <UiButton @click="editOpen = true"><Pencil :size="20" /><span :class="{ 'max-sm:sr-only': account.admin_id }">Editar</span></UiButton>
                <UiDropdown :items="moreMenu" label="Mais ações da conta"><UiButton icon aria-label="Mais ações"><MoreHorizontal :size="24" /></UiButton></UiDropdown>
            </div>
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
                    <dl class="space-y-2.5 text-sm">
                        <div class="flex items-baseline justify-between gap-3">
                            <dt class="text-ink-700">Plano</dt>
                            <dd class="flex min-w-0 flex-wrap items-baseline justify-end gap-x-2 text-right">
                                <span class="font-medium">{{ account.plan ?? 'Sem plano' }}</span>
                                <button type="button" class="text-accent-600 hover:underline" @click="editOpen = true">Alterar</button>
                            </dd>
                        </div>
                        <div v-if="customLimits" class="flex justify-between gap-3"><dt class="text-ink-700">Limites</dt><dd><UiBadge tone="accent">personalizados</UiBadge></dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-ink-700">Assinatura</dt><dd class="text-right">{{ account.subscription?.status_label ?? (account.trial_ended ? 'teste grátis encerrado' : 'nenhuma') }}</dd></div>
                        <div v-if="account.free_until" class="flex justify-between gap-3"><dt class="text-ink-700">Dias grátis</dt><dd class="text-right">{{ account.free_ended || account.awaiting_plan ? 'encerrados em' : 'até' }} {{ formatDate(account.free_until, false) }}</dd></div>
                        <div v-if="account.subscription?.status === 'trial'" class="flex justify-between gap-3"><dt class="text-ink-700">Teste até</dt><dd>{{ formatDate(account.subscription.trial_ends_at, false) }}</dd></div>
                        <template v-else-if="account.subscription?.canceled_at">
                            <div class="flex justify-between gap-3"><dt class="text-ink-700">Cancelada pelo cliente</dt><dd>{{ formatDate(account.subscription.canceled_at, false) }}</dd></div>
                            <div class="flex justify-between gap-3"><dt class="text-ink-700">Plano até</dt><dd>{{ formatDate(account.subscription.ends_at, false) }}</dd></div>
                        </template>
                        <template v-else-if="account.subscription">
                            <div class="flex justify-between gap-3"><dt class="text-ink-700">Valor</dt><dd class="tabular-nums">{{ money(account.subscription.value) }}</dd></div>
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
                    <template v-if="activity.length" #actions><button type="button" class="text-sm text-accent-600 hover:underline" @click="tab = 'activity'">Ver tudo</button></template>
                    <ActivityTimeline :items="activity.slice(0, 5)" />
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
                                <UiDropdown v-if="can.users && !u.is_superadmin" :items="userMenu(u, me, { edit: () => openUser(u), detail: true })"><button type="button" class="rounded-sm p-2 hover:bg-ink-050" :aria-label="`Ações para ${u.name}`"><MoreVertical :size="24" /></button></UiDropdown>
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
            <FeatureOverrides :features="features" hint="Herdar segue o plano (ou o padrão da plataforma). O ajuste de um usuário fica no perfil dele." @save="saveFeatures" />
        </UiCard>

        <template v-else-if="tab === 'billing'">
            <div v-if="has('superadmin.billing') && payments.length" class="flex justify-end"><UiButton :href="route('superadmin.billing.index', { account: account.id })">Ver em Cobranças</UiButton></div>
            <UiDataTable>
                <table v-if="payments.length" class="ods-table">
                    <thead><tr><th>Vencimento</th><th class="text-right">Valor</th><th>Situação</th></tr></thead>
                    <tbody>
                        <tr v-for="p in payments" :key="p.id"><td>{{ formatDate(p.due_date, false) }}</td><td class="text-right tabular-nums">{{ money(p.value) }}</td><td><UiBadge :tone="paymentTone(p.status)">{{ PAYMENT[p.status] ?? p.status }}</UiBadge></td></tr>
                    </tbody>
                </table>
                <UiEmptyState v-else title="Nenhuma cobrança" description="As faturas desta conta aparecem aqui.">
                    <UiButton v-if="has('superadmin.billing')" :href="route('superadmin.billing.index')">Ir para Cobranças</UiButton>
                </UiEmptyState>
            </UiDataTable>
        </template>

        <UiCard v-else title="Atividade da conta"><ActivityTimeline :items="activity" /></UiCard>

        <AccountFormDrawer v-model:open="editOpen" :account="account" :plans="plans" />
        <UserFormDrawer v-model:open="userOpen" :user="editingUser" :accounts="accountOption" :roles="roles" :account-id="account.id" />
    </SuperadminLayout>
</template>
