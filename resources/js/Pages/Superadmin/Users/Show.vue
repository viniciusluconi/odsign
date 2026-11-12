<script setup lang="ts">
import UiEmptyState from '@/Components/ui/UiEmptyState.vue';
import UiDataTable from '@/Components/ui/UiDataTable.vue';
import { computed, ref } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { ArrowLeft, LogIn, MoreHorizontal, Pencil } from '@/icons';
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
import { userMenu, userStatus } from '@/Components/Superadmin/userActions';
import type { ActivityItem, CustomerCan, FeatureRow, Option, UserRow } from '@/Components/Superadmin/types';
import { formatDate, relativeTime } from '@/lib/format';
import { formatPhone } from '@/lib/phone';

const props = defineProps<{
    user: UserRow & { created_at: string | null; email_verified_at: string | null; timezone: string | null; plan: string | null; account_status: string | null };
    stats: { sessions: number; envelopes_sent: number; envelopes_month: number };
    sessions: { id: string; ip: string | null; agent: string; last_activity: string }[];
    features: FeatureRow[];
    activity: ActivityItem[];
    accounts: Option[];
    roles: Record<string, string>;
    can: CustomerCan;
}>();
const me = computed(() => usePage().props.auth.user?.id);
const tab = ref('activity');
const editOpen = ref(false);
const status = computed(() => userStatus(props.user));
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
    <SuperadminLayout title="Clientes">
        <Link :href="route('superadmin.users.index')" class="mb-4 inline-flex items-center gap-1 text-sm text-ink-700 hover:text-ink-900"><ArrowLeft :size="18" />Usuários</Link>

        <section class="mb-6 flex flex-wrap items-start gap-5 rounded-lg border border-ink-100 bg-white p-6">
            <UiAvatar :name="user.name" :src="user.avatar_url" :color-index="user.id" size="lg" />
            <div class="min-w-0 flex-1">
                <div class="flex flex-wrap items-center gap-2">
                    <h2 class="text-2xl font-semibold">{{ user.name }}</h2>
                    <UiBadge :tone="status.tone">{{ status.label }}</UiBadge>
                    <UiBadge tone="info">{{ roles[user.role] }}</UiBadge>
                    <UiBadge v-if="user.is_superadmin" tone="accent">Equipe Superadmin</UiBadge>
                </div>
                <p class="mt-1 text-sm text-ink-700">
                    {{ user.email }} ·
                    <Link v-if="user.account_id && can.accounts" :href="route('superadmin.accounts.show', user.account_id)" class="font-medium text-ink-900 hover:underline">{{ user.account }}</Link>
                    <span v-else>{{ user.account ?? 'sem conta' }}</span>
                    · último acesso {{ user.last_login_at ? relativeTime(user.last_login_at) : 'nunca' }}
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <UiButton v-if="!user.deleted && user.status === 'active' && user.id !== me && !user.is_superadmin" variant="secondary" @click="router.post(route('superadmin.impersonate', user.id))"><LogIn :size="20" />Acessar como</UiButton>
                <UiButton v-if="!user.deleted" variant="secondary" @click="editOpen = true"><Pencil :size="20" />Editar</UiButton>
                <UiDropdown :items="menu"><button type="button" class="rounded-sm border border-ink-300 p-2 hover:bg-ink-050" aria-label="Mais ações"><MoreHorizontal :size="24" /></button></UiDropdown>
            </div>
        </section>

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
            <div class="space-y-6">
                <div class="grid grid-cols-2 gap-4">
                    <StatCard label="Envelopes no mês" :value="stats.envelopes_month" :detail="`${stats.envelopes_sent} no total`" />
                    <StatCard label="Sessões ativas" :value="stats.sessions" :tone="stats.sessions ? 'accent' : 'muted'" />
                </div>
                <UiCard title="Detalhes">
                    <dl class="space-y-2.5 text-sm">
                        <div class="flex justify-between gap-3"><dt class="text-ink-700">Conta</dt><dd class="text-right">{{ user.account ?? '—' }} <UiBadge v-if="user.account_status === 'suspended'" tone="warning">suspensa</UiBadge></dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-ink-700">Plano</dt><dd>{{ user.plan ?? '—' }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-ink-700">Papel</dt><dd>{{ roles[user.role] }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-ink-700">E-mail verificado</dt><dd>{{ user.email_verified_at ? formatDate(user.email_verified_at, false) : 'não' }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-ink-700">Celular (WhatsApp)</dt><dd class="text-right"><span class="tabular-nums">{{ user.phone ? formatPhone(user.phone) : '—' }}</span> <UiBadge v-if="user.phone" :tone="user.phone_verified ? 'success' : 'warning'">{{ user.phone_verified ? 'confirmado' : 'não confirmado' }}</UiBadge></dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-ink-700">Fuso horário</dt><dd>{{ user.timezone ?? 'padrão' }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-ink-700">Criado em</dt><dd>{{ formatDate(user.created_at, false) }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-ink-700">ID</dt><dd class="font-medium tabular-nums">{{ user.id }}</dd></div>
                    </dl>
                </UiCard>
            </div>
            <div class="lg:col-span-2">
                <UiTabs v-model="tab" :tabs="[{ key: 'activity', label: 'Atividade' }, { key: 'sessions', label: 'Sessões', count: stats.sessions }, { key: 'features', label: 'Funcionalidades' }]" class="mb-4" />
                <UiCard v-if="tab === 'activity'"><ActivityTimeline :items="activity" empty="Este usuário ainda não tem atividade registrada." /></UiCard>
                <template v-else-if="tab === 'sessions'">
                    <div v-if="sessions.length" class="flex justify-end"><UiButton @click="router.post(route('superadmin.users.sessions', user.id), {}, { preserveScroll: true })">Encerrar todas</UiButton></div>
                    <UiDataTable>
                    <table v-if="sessions.length" class="ods-table">
                        <thead><tr><th>Dispositivo</th><th>IP</th><th>Última atividade</th></tr></thead>
                        <tbody>
                            <tr v-for="s in sessions" :key="s.id"><td v-tooltip="s.agent">{{ browser(s.agent) }} <span class="text-ink-500">{{ os(s.agent) }}</span></td><td class="font-medium tabular-nums text-xs">{{ s.ip ?? '—' }}</td><td :title="formatDate(s.last_activity)">{{ relativeTime(s.last_activity) }}</td></tr>
                        </tbody>
                    </table>
                    <UiEmptyState v-else title="Nenhuma sessão ativa" />
                    </UiDataTable>
                </template>
                <UiCard v-else title="Funcionalidades do usuário">
                    <FeatureOverrides :features="features" hint="Ajuste individual tem a maior prioridade: usuário > conta > plano > global." @save="saveFeatures" />
                </UiCard>
            </div>
        </div>

        <UserFormDrawer v-model:open="editOpen" :user="user" :accounts="accounts" :roles="roles" />
    </SuperadminLayout>
</template>
