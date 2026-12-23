<script setup lang="ts">
import UiEmptyState from '@/Components/ui/UiEmptyState.vue';
import UiDataTable from '@/Components/ui/UiDataTable.vue';
import { computed, ref } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { LogIn, Pencil } from '@/icons';
import SuperadminLayout from '@/Layouts/SuperadminLayout.vue';
import StatCard from '@/Components/StatCard.vue';
import StatGrid from '@/Components/Superadmin/StatGrid.vue';
import UiAvatar from '@/Components/ui/UiAvatar.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import UiDetail from '@/Components/ui/UiDetail.vue';
import UiRowMenu from '@/Components/ui/UiRowMenu.vue';
import UiPageTabs from '@/Components/ui/UiPageTabs.vue';
import UiTooltip from '@/Components/ui/UiTooltip.vue';
import ActivityTimeline from '@/Components/Superadmin/ActivityTimeline.vue';
import DetailHeader from '@/Components/Superadmin/DetailHeader.vue';
import FeatureOverrides from '@/Components/Superadmin/FeatureOverrides.vue';
import { useTabUrl } from '@/Components/Superadmin/useTabUrl';
import UserFormDrawer from '@/Components/Superadmin/UserFormDrawer.vue';
import ImpersonateDialog, { type ImpersonateTarget } from '@/Components/Superadmin/ImpersonateDialog.vue';
import { confirmEndSessions, userMenu, userStatus } from '@/Components/Superadmin/userActions';
import ConfirmDialog from '@/Components/ConfirmDialog.vue';
import { useConfirm } from '@/composables/useConfirm';
import type { ActivityItem, CustomerCan, FeatureRow, UserRow } from '@/Components/Superadmin/types';
import { formatDate, relativeTime } from '@/lib/format';
import { formatPhone } from '@/lib/phone';

const props = defineProps<{
    user: UserRow & { created_at: string | null; email_verified_at: string | null; timezone: string | null; plan: string | null; account_status: string | null };
    stats: { sessions: number; envelopes_sent: number; envelopes_month: number };
    /** Navegadores e aparelhos dos apps (`app`: App do iPhone ou do Android, com o nome do aparelho em `agent`). */
    sessions: { id: string; app: string | null; ip: string | null; agent: string; last_activity: string | null }[];
    featureRows: FeatureRow[];
    activity: ActivityItem[];
    roles: Record<string, string>;
    can: CustomerCan;
}>();
const me = computed(() => usePage().props.auth.user?.id);
// A aba fica no endereço (?tab=sessions, ?tab=features): o link volta à mesma aba e o Voltar do navegador também.
const tab = useTabUrl('activity', ['activity', 'sessions', 'features']);
const editOpen = ref(false);
const impersonating = ref<ImpersonateTarget | null>(null);
const status = computed(() => userStatus(props.user));
const { request: confirmRequest, ask } = useConfirm();
const canImpersonate = computed(() => props.user.status === 'active' && props.user.id !== me.value && !props.user.is_superadmin);
const menu = computed(() => [
    ...userMenu(props.user, me.value, { edit: () => (editOpen.value = true), ask }).filter((i) => i.label !== 'Editar' && !i.label.startsWith('Acessar como')),
    { divider: true, label: '', hidden: !props.can.team },
    // Só abre Adicionar à equipe com a pessoa: o acesso é escolhido e confirmado lá.
    { label: 'Promover à equipe Superadmin', hidden: !props.can.team || props.user.status !== 'active', action: () => router.visit(route('superadmin.team.index', { add: props.user.id })) },
]);
function saveFeatures(values: Record<string, string>) {
    router.put(route('superadmin.users.features', props.user.id), { features: values }, { preserveScroll: true });
}
const browser = (ua: string) => (/Edg\//.test(ua) ? 'Edge' : /Chrome\//.test(ua) ? 'Chrome' : /Firefox\//.test(ua) ? 'Firefox' : /Safari\//.test(ua) ? 'Safari' : 'Navegador');
const os = (ua: string) => (/Windows/.test(ua) ? 'Windows' : /Android/.test(ua) ? 'Android' : /iPhone|iPad/.test(ua) ? 'iOS' : /Mac OS/.test(ua) ? 'macOS' : /Linux/.test(ua) ? 'Linux' : '');
</script>

<template>
    <Head :title="user.name" />
    <SuperadminLayout title="Contas e usuários" :back="{ href: route('superadmin.users.index'), label: 'Contas e usuários' }">
        <!-- Cabeçalho do usuário: no celular, os botões descem para uma linha própria. -->
        <DetailHeader :title="user.name">
            <template #avatar><UiAvatar :name="user.name" :src="user.avatar_url" :color-index="user.id" size="lg" /></template>
            <template #badges>
                <UiBadge :tone="status.tone">{{ status.label }}</UiBadge>
                <UiBadge tone="info">{{ roles[user.role] }}</UiBadge>
                <UiBadge v-if="user.is_superadmin" tone="accent">Equipe Superadmin</UiBadge>
            </template>
            <p class="mt-1 text-sm break-words text-on-surface-variant">
                {{ user.email }} ·
                <Link v-if="user.account_id && can.accounts" :href="route('superadmin.accounts.show', user.account_id)" class="font-medium text-on-surface hover:underline">{{ user.account }}</Link>
                <span v-else>{{ user.account ?? 'sem conta' }}</span>
            </p>
            <p class="mt-0.5 text-xs text-on-surface-variant">Último acesso {{ user.last_login_at ? relativeTime(user.last_login_at) : 'nunca' }}</p>
            <template #actions>
                <UiTooltip v-if="canImpersonate" :text="user.impersonate_refusal" class="flex-1 sm:flex-none">
                    <UiButton class="max-sm:w-full" :disabled="!!user.impersonate_refusal" @click="impersonating = user"><LogIn :size="18" />Acessar como</UiButton>
                </UiTooltip>
                <UiButton @click="editOpen = true"><Pencil :size="18" />Editar</UiButton>
                <UiRowMenu :items="menu" label="Mais ações do usuário" />
            </template>
        </DetailHeader>

        <!-- As abas na linha toda do conteúdo, acima das duas colunas (08/12/2026); numa coluna só, o conteúdo da aba vem logo abaixo delas. -->
        <UiPageTabs
            v-model="tab"
            label="Seções do usuário"
            :tabs="[
                { key: 'activity', label: 'Atividade' },
                { key: 'sessions', label: 'Sessões', count: stats.sessions },
                { key: 'features', label: 'Funcionalidades' },
            ]"
        />
        <div class="grid grid-cols-1 gap-6 xl:grid-cols-3">
            <div class="space-y-6 max-xl:order-last">
                <StatGrid :columns="2">
                    <StatCard label="Envelopes no mês" :value="stats.envelopes_month" :detail="`${stats.envelopes_sent.toLocaleString('pt-BR')} no total`" />
                    <StatCard label="Sessões ativas" :value="stats.sessions" />
                </StatGrid>
                <UiCard title="Detalhes">
                    <!-- Tablet: os dados em duas colunas (a coluna lateral só existe do computador largo para cima). -->
                    <dl class="grid grid-cols-1 gap-y-2.5 text-sm md:grid-cols-2 md:gap-x-8 xl:grid-cols-1">
                        <UiDetail label="Conta">
                            <span class="inline-flex flex-wrap items-center justify-end gap-1.5">
                                <Link v-if="user.account_id && can.accounts" :href="route('superadmin.accounts.show', user.account_id)" class="hover:underline">{{ user.account }}</Link><span v-else>{{ user.account ?? '—' }}</span>
                                <UiBadge v-if="user.account_status === 'suspended'" tone="warning">suspensa</UiBadge>
                            </span>
                        </UiDetail>
                        <UiDetail label="Plano" :value="user.plan" />
                        <UiDetail label="Papel" :value="roles[user.role]" />
                        <UiDetail label="E-mail verificado" :value="user.email_verified_at ? formatDate(user.email_verified_at, false) : 'não'" />
                        <UiDetail label="Celular">
                            <span class="inline-flex flex-wrap items-center justify-end gap-1.5">
                                <span>{{ user.phone ? formatPhone(user.phone) : '—' }}</span>
                                <UiBadge v-if="user.phone" :tone="user.phone_verified ? 'success' : 'warning'">{{ user.phone_verified ? 'confirmado' : 'não confirmado' }}</UiBadge>
                            </span>
                        </UiDetail>
                        <UiDetail label="Fuso horário" :value="user.timezone ?? 'padrão'" />
                        <UiDetail label="Criado em" :value="formatDate(user.created_at, false)" />
                        <UiDetail label="ID"><span class="font-medium">{{ user.id }}</span></UiDetail>
                    </dl>
                </UiCard>
            </div>
            <div class="min-w-0 xl:col-span-2">
                <UiCard v-if="tab === 'activity'"><ActivityTimeline :items="activity" empty="Este usuário ainda não tem atividade registrada." /></UiCard>
                <template v-else-if="tab === 'sessions'">
                    <div v-if="sessions.length" class="flex flex-wrap items-center justify-between gap-3">
                        <p class="min-w-[12rem] flex-1 text-sm text-on-surface-variant">Encerrar desconecta a pessoa de todos os navegadores e dos apps do celular.</p>
                        <UiButton @click="ask(confirmEndSessions(user))">Encerrar todas</UiButton>
                    </div>
                    <UiDataTable>
                        <table v-if="sessions.length" class="ods-table">
                            <thead><tr><th>Dispositivo</th><th class="hidden sm:table-cell">IP</th><th>Última atividade</th></tr></thead>
                            <tbody>
                                <tr v-for="s in sessions" :key="s.id">
                                    <td v-tooltip="s.app ? null : s.agent" class="break-words">
                                        {{ s.app ?? browser(s.agent) }} <span class="text-on-surface-variant">{{ s.app ? s.agent : os(s.agent) }}</span>
                                        <span v-if="s.ip" class="block text-xs font-medium break-all text-on-surface-variant sm:hidden">{{ s.ip }}</span>
                                    </td>
                                    <td class="hidden text-xs font-medium break-all sm:table-cell">{{ s.ip ?? '—' }}</td>
                                    <td v-tooltip="formatDate(s.last_activity)" class="whitespace-nowrap">{{ relativeTime(s.last_activity) }}</td>
                                </tr>
                            </tbody>
                        </table>
                        <UiEmptyState v-else title="Nenhuma sessão recente" description="Um navegador com o Manter conectado ainda pode voltar sem pedir a senha. Encerrar sessões também o desconecta.">
                            <UiButton @click="ask(confirmEndSessions(user))">Encerrar sessões</UiButton>
                        </UiEmptyState>
                    </UiDataTable>
                </template>
                <FeatureOverrides v-else title="Funcionalidades do usuário" :features="featureRows" hint="O ajuste do usuário vale sobre os outros: usuário > conta > plano > padrão da plataforma." :context="{ scope: 'user', plan: user.plan, accountId: user.account_id }" @save="saveFeatures" />
            </div>
        </div>

        <UserFormDrawer v-model:open="editOpen" :user="user" :roles="roles" />
        <ImpersonateDialog v-model:target="impersonating" />
        <ConfirmDialog v-model:request="confirmRequest" />
    </SuperadminLayout>
</template>
