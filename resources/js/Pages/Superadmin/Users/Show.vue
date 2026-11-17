<script setup lang="ts">
import UiEmptyState from '@/Components/ui/UiEmptyState.vue';
import UiDataTable from '@/Components/ui/UiDataTable.vue';
import { computed, ref } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { LogIn, MoreHorizontal, Pencil } from '@/icons';
import SuperadminLayout from '@/Layouts/SuperadminLayout.vue';
import StatCard from '@/Components/StatCard.vue';
import UiAvatar from '@/Components/ui/UiAvatar.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import UiDropdown from '@/Components/ui/UiDropdown.vue';
import UiTabs from '@/Components/ui/UiTabs.vue';
import ActivityTimeline from '@/Components/Superadmin/ActivityTimeline.vue';
import FeatureOverrides from '@/Components/Superadmin/FeatureOverrides.vue';
import UserFormDrawer from '@/Components/Superadmin/UserFormDrawer.vue';
import ImpersonateDialog, { type ImpersonateTarget } from '@/Components/Superadmin/ImpersonateDialog.vue';
import { userMenu, userStatus } from '@/Components/Superadmin/userActions';
import type { ActivityItem, CustomerCan, FeatureRow, UserRow } from '@/Components/Superadmin/types';
import { formatDate, relativeTime } from '@/lib/format';
import { formatPhone } from '@/lib/phone';

const props = defineProps<{
    user: UserRow & { created_at: string | null; email_verified_at: string | null; timezone: string | null; plan: string | null; account_status: string | null };
    stats: { sessions: number; envelopes_sent: number; envelopes_month: number };
    sessions: { id: string; ip: string | null; agent: string; last_activity: string }[];
    features: FeatureRow[];
    activity: ActivityItem[];
    roles: Record<string, string>;
    can: CustomerCan;
}>();
const me = computed(() => usePage().props.auth.user?.id);
const tab = ref('activity');
const editOpen = ref(false);
const impersonating = ref<ImpersonateTarget | null>(null);
const status = computed(() => userStatus(props.user));
const canImpersonate = computed(() => !props.user.deleted && props.user.status === 'active' && props.user.id !== me.value && !props.user.is_superadmin);
const menu = computed(() => [
    ...userMenu(props.user, me.value, { edit: () => (editOpen.value = true) }).filter((i) => !['Editar', 'Acessar como'].includes(i.label)),
    { divider: true, label: '', hidden: !props.can.team || props.user.deleted },
    { label: 'Promover à equipe Superadmin', hidden: !props.can.team || props.user.deleted || props.user.status !== 'active', action: () => router.post(route('superadmin.team.store'), { user_id: props.user.id }) },
]);
function saveFeatures(values: Record<string, string>) {
    router.put(route('superadmin.users.features', props.user.id), { features: values }, { preserveScroll: true });
}
const browser = (ua: string) => (/Edg\//.test(ua) ? 'Edge' : /Chrome\//.test(ua) ? 'Chrome' : /Firefox\//.test(ua) ? 'Firefox' : /Safari\//.test(ua) ? 'Safari' : 'Navegador');
const os = (ua: string) => (/Windows/.test(ua) ? 'Windows' : /Android/.test(ua) ? 'Android' : /iPhone|iPad/.test(ua) ? 'iOS' : /Mac OS/.test(ua) ? 'macOS' : /Linux/.test(ua) ? 'Linux' : '');
</script>

<template>
    <Head :title="user.name" />
    <SuperadminLayout title="Clientes" :back="{ href: route('superadmin.users.index'), label: 'Clientes' }">
        <!-- Cabeçalho do usuário: no celular, os botões descem para uma linha própria (Editar só com o ícone ao lado do Acessar como). -->
        <section class="mb-6 flex flex-col gap-4 rounded-lg border border-ink-100 bg-white p-4 sm:flex-row sm:items-start sm:p-6">
            <div class="flex min-w-0 flex-1 items-start gap-4">
                <UiAvatar :name="user.name" :src="user.avatar_url" :color-index="user.id" size="lg" />
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                        <h2 class="min-w-0 text-xl font-semibold break-words sm:text-2xl">{{ user.name }}</h2>
                        <UiBadge :tone="status.tone">{{ status.label }}</UiBadge>
                        <UiBadge tone="info">{{ roles[user.role] }}</UiBadge>
                        <UiBadge v-if="user.is_superadmin" tone="accent">Equipe Superadmin</UiBadge>
                    </div>
                    <p class="mt-1 text-sm break-words text-ink-700">
                        {{ user.email }} ·
                        <Link v-if="user.account_id && can.accounts" :href="route('superadmin.accounts.show', user.account_id)" class="font-medium text-ink-900 hover:underline">{{ user.account }}</Link>
                        <span v-else>{{ user.account ?? 'sem conta' }}</span>
                    </p>
                    <p class="mt-0.5 text-xs text-ink-500">Último acesso {{ user.last_login_at ? relativeTime(user.last_login_at) : 'nunca' }}</p>
                </div>
            </div>
            <div class="flex shrink-0 items-center gap-2">
                <UiButton v-if="canImpersonate" class="flex-1 sm:flex-none" @click="impersonating = user"><LogIn :size="20" />Acessar como</UiButton>
                <UiButton v-if="!user.deleted" @click="editOpen = true"><Pencil :size="20" />Editar</UiButton>
                <UiDropdown :items="menu" label="Mais ações do usuário"><UiButton icon aria-label="Mais ações"><MoreHorizontal :size="24" /></UiButton></UiDropdown>
            </div>
        </section>

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
            <div class="space-y-6">
                <div class="grid grid-cols-2 gap-3 sm:gap-4">
                    <StatCard label="Envelopes no mês" :value="stats.envelopes_month" :detail="`${stats.envelopes_sent} no total`" />
                    <StatCard label="Sessões ativas" :value="stats.sessions" :tone="stats.sessions ? 'accent' : 'muted'" />
                </div>
                <UiCard title="Detalhes">
                    <!-- Tablet: os dados em duas colunas (a coluna lateral só existe do computador para cima). -->
                    <dl class="grid grid-cols-1 gap-y-2.5 text-sm md:grid-cols-2 md:gap-x-8 lg:grid-cols-1">
                        <div class="flex justify-between gap-3">
                            <dt class="shrink-0 text-ink-700">Conta</dt>
                            <dd class="flex min-w-0 flex-wrap items-center justify-end gap-1.5 text-right">
                                <Link v-if="user.account_id && can.accounts" :href="route('superadmin.accounts.show', user.account_id)" class="hover:underline">{{ user.account }}</Link><span v-else>{{ user.account ?? '—' }}</span>
                                <UiBadge v-if="user.account_status === 'suspended'" tone="warning">suspensa</UiBadge>
                            </dd>
                        </div>
                        <div class="flex justify-between gap-3"><dt class="text-ink-700">Plano</dt><dd class="text-right">{{ user.plan ?? '—' }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-ink-700">Papel</dt><dd class="text-right">{{ roles[user.role] }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-ink-700">E-mail verificado</dt><dd class="text-right">{{ user.email_verified_at ? formatDate(user.email_verified_at, false) : 'não' }}</dd></div>
                        <div class="flex justify-between gap-3">
                            <dt class="shrink-0 text-ink-700">Celular</dt>
                            <dd class="flex min-w-0 flex-wrap items-center justify-end gap-1.5 text-right">
                                <span class="tabular-nums">{{ user.phone ? formatPhone(user.phone) : '—' }}</span>
                                <UiBadge v-if="user.phone" :tone="user.phone_verified ? 'success' : 'warning'">{{ user.phone_verified ? 'confirmado' : 'não confirmado' }}</UiBadge>
                            </dd>
                        </div>
                        <div class="flex justify-between gap-3"><dt class="text-ink-700">Fuso horário</dt><dd class="text-right">{{ user.timezone ?? 'padrão' }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-ink-700">Criado em</dt><dd class="text-right">{{ formatDate(user.created_at, false) }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-ink-700">ID</dt><dd class="font-medium tabular-nums">{{ user.id }}</dd></div>
                    </dl>
                </UiCard>
            </div>
            <div class="min-w-0 lg:col-span-2">
                <UiTabs v-model="tab" :tabs="[{ key: 'activity', label: 'Atividade' }, { key: 'sessions', label: 'Sessões', count: stats.sessions }, { key: 'features', label: 'Funcionalidades' }]" class="mb-4" />
                <UiCard v-if="tab === 'activity'"><ActivityTimeline :items="activity" empty="Este usuário ainda não tem atividade registrada." /></UiCard>
                <template v-else-if="tab === 'sessions'">
                    <div v-if="sessions.length" class="flex flex-wrap items-center justify-between gap-3">
                        <p class="min-w-[12rem] flex-1 text-sm text-ink-700">Encerrar desconecta a pessoa de todos os aparelhos.</p>
                        <UiButton @click="router.post(route('superadmin.users.sessions', user.id), {}, { preserveScroll: true })">Encerrar todas</UiButton>
                    </div>
                    <UiDataTable>
                        <table v-if="sessions.length" class="ods-table">
                            <thead><tr><th>Dispositivo</th><th class="hidden sm:table-cell">IP</th><th>Última atividade</th></tr></thead>
                            <tbody>
                                <tr v-for="s in sessions" :key="s.id">
                                    <td v-tooltip="s.agent">
                                        {{ browser(s.agent) }} <span class="text-ink-500">{{ os(s.agent) }}</span>
                                        <span v-if="s.ip" class="block text-xs font-medium text-ink-700 tabular-nums sm:hidden">{{ s.ip }}</span>
                                    </td>
                                    <td class="hidden text-xs font-medium tabular-nums sm:table-cell">{{ s.ip ?? '—' }}</td>
                                    <td v-tooltip="formatDate(s.last_activity)" class="whitespace-nowrap">{{ relativeTime(s.last_activity) }}</td>
                                </tr>
                            </tbody>
                        </table>
                        <UiEmptyState v-else title="Nenhuma sessão ativa" description="A pessoa não está conectada em nenhum aparelho." />
                    </UiDataTable>
                </template>
                <UiCard v-else title="Funcionalidades do usuário">
                    <FeatureOverrides :features="features" hint="O ajuste do usuário vale sobre os outros: usuário > conta > plano > padrão da plataforma." :context="{ scope: 'user', plan: user.plan, accountId: user.account_id }" @save="saveFeatures" />
                </UiCard>
            </div>
        </div>

        <UserFormDrawer v-model:open="editOpen" :user="user" :roles="roles" />
        <ImpersonateDialog v-model:target="impersonating" />
    </SuperadminLayout>
</template>
