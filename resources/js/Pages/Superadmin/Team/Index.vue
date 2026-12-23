<script setup lang="ts">
import UiDataTable from '@/Components/ui/UiDataTable.vue';
import { computed, onMounted, ref } from 'vue';
import { useRemoteSearch } from '@/composables/useRemoteSearch';
import UiSearchError from '@/Components/ui/UiSearchError.vue';
import UiSpinner from '@/Components/ui/UiSpinner.vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { History, MonitorSmartphone, Plus } from '@/icons';
import SuperadminLayout from '@/Layouts/SuperadminLayout.vue';
import PageTabs from '@/Components/ui/UiPageTabs.vue';
import { settingsTabs } from '@/Components/Superadmin/settingsTabs';
import { useFeature } from '@/composables/useFeature';
import StatCard from '@/Components/StatCard.vue';
import StatGrid from '@/Components/Superadmin/StatGrid.vue';
import UiAvatar from '@/Components/ui/UiAvatar.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiDrawer from '@/Components/ui/UiDrawer.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiPhoneInput from '@/Components/ui/UiPhoneInput.vue';
import UiRowMenu from '@/Components/ui/UiRowMenu.vue';
import UiSearchInput from '@/Components/ui/UiSearchInput.vue';
import UiTabs from '@/Components/ui/UiTabs.vue';
import UiTooltip from '@/Components/ui/UiTooltip.vue';
import ConfirmDialog from '@/Components/ConfirmDialog.vue';
import ModuleAccess, { type AccessPreset } from '@/Components/Superadmin/ModuleAccess.vue';
import { useConfirm } from '@/composables/useConfirm';
import { http } from '@/lib/http';
import { formatDate, relativeTime } from '@/lib/format';
import { PASSWORD_MIN } from '@/lib/validation';

interface Member { id: number; name: string; email: string; avatar_url: string | null; status: string; account: string | null; last_login_at: string | null; created_at: string | null; sessions: number; me: boolean; modules: Record<string, boolean> }
interface Module { key: string; name: string; description: string }
interface Candidate { id: number; name: string; email: string; avatar_url: string | null; account: string | null }
const { has } = useFeature();
const props = defineProps<{ members: Member[]; modules: Module[]; stats: { members: number; active_7d: number; impersonations_30d: number }; selected: number | null; candidate: Candidate | null }>();

/** Perfis prontos de acesso, como os "roles" de painéis SaaS; qualquer ajuste vira "Personalizado". */
const PRESETS: AccessPreset[] = [
    { key: 'full', label: 'Acesso total', modules: props.modules.map((m) => m.key) },
    { key: 'support', label: 'Suporte', modules: ['superadmin.accounts', 'superadmin.users'] },
    { key: 'finance', label: 'Financeiro', modules: ['superadmin.accounts', 'superadmin.plans', 'superadmin.billing'] },
    { key: 'ops', label: 'Operações', modules: ['superadmin.integrations', 'superadmin.system'] },
];
const presetOf = (mods: string[]) => PRESETS.find((p) => p.modules.length === mods.length && p.modules.every((m) => mods.includes(m)))?.label ?? 'Personalizado';
const enabledOf = (m: Member) => props.modules.filter((x) => m.modules[x.key]).map((x) => x.key);
const plural = (n: number, one: string, many: string) => `${n.toLocaleString('pt-BR')} ${n === 1 ? one : many}`;

// ---- Permissões de um membro
const permOpen = ref(false);
const current = ref<Member | null>(null);
const perms = ref<Record<string, boolean>>({});
function openPerms(m: Member) {
    current.value = m;
    perms.value = { ...m.modules };
    permOpen.value = true;
}
const permList = computed(() => Object.keys(perms.value).filter((k) => perms.value[k]));
const saving = ref(false);
function savePerms() {
    if (!current.value) return;
    saving.value = true;
    router.put(route('superadmin.team.permissions', current.value.id), { modules: permList.value }, { preserveScroll: true, onSuccess: () => (permOpen.value = false), onFinish: () => (saving.value = false) });
}
const { request: confirmRequest, ask } = useConfirm();
function revoke() {
    const m = current.value;
    if (!m) return;
    ask({
        title: `Revogar o acesso de ${m.name}?`,
        details: [
            { label: 'E-mail', value: m.email },
            { label: 'Perfil de acesso', value: presetOf(enabledOf(m)) },
        ],
        body: [`${m.name} perde o acesso ao painel Superadmin na hora, volta a ser um usuário comum${m.account ? ` da conta ${m.account}` : ''} e todas as sessões são encerradas.`],
        confirm: 'Revogar acesso',
        danger: true,
        run: (done) => router.post(route('superadmin.team.revoke', m.id), {}, { preserveScroll: true, onSuccess: () => (permOpen.value = false), onFinish: done }),
    });
}

// ---- Adicionar membro
const addOpen = ref(false);
const addMode = ref('promote');
const search = ref('');
const picked = ref<Candidate | null>(null);
const addMods = ref<Record<string, boolean>>({});
const form = useForm({ name: '', email: '', phone: '', password: '' });
/** Começa sem nenhum módulo: o acesso é sempre uma escolha. `candidate`: a pessoa de Promover à equipe (perfil do usuário). */
function openAdd(candidate: Candidate | null = null) {
    addMode.value = 'promote';
    search.value = '';
    picked.value = candidate;
    addMods.value = {};
    form.reset();
    form.clearErrors();
    addOpen.value = true;
}
const { results, loading, failed, retry } = useRemoteSearch(search, (q) => http<Candidate[]>(route('superadmin.team.candidates', { q })));
const addList = computed(() => Object.keys(addMods.value).filter((k) => addMods.value[k]));
/** O que falta para adicionar (a dica do botão desabilitado). */
const addMissing = computed(() => (addMode.value === 'promote' && !picked.value ? 'Busque e escolha o usuário que entra na equipe.' : !addList.value.length ? 'Escolha o perfil de acesso ou ao menos um módulo.' : null));
function submitAdd() {
    const o = { preserveScroll: true, onSuccess: () => (addOpen.value = false) };
    if (addMode.value === 'promote') {
        if (!picked.value) return;
        router.post(route('superadmin.team.store'), { user_id: picked.value.id, modules: addList.value }, o);
    } else {
        form.transform((d) => ({ ...d, modules: addList.value })).post(route('superadmin.team.store'), o);
    }
}

onMounted(() => {
    const m = props.members.find((x) => x.id === props.selected);
    if (m) openPerms(m);
    else if (props.candidate) openAdd(props.candidate);
});
</script>

<template>
    <Head title="Equipe Superadmin" />
    <SuperadminLayout title="Configurações">
        <template #actions><UiButton variant="primary" @click="openAdd()"><Plus :size="18" />Adicionar membro</UiButton></template>
        <PageTabs model-value="team" :tabs="settingsTabs(has)" label="Configurações" />
        <StatGrid :columns="3">
            <StatCard label="Membros da equipe" :value="stats.members" />
            <StatCard label="Ativos em 7 dias" :value="stats.active_7d" :detail="`de ${plural(stats.members, 'membro', 'membros')}`" />
            <StatCard label="“Acessar como”" :value="stats.impersonations_30d" detail="sessões nos últimos 30 dias" :href="route('superadmin.activity', { q: 'impersonate_start', period: '30d' })" />
        </StatGrid>

        <UiDataTable>
            <table class="ods-table">
                <thead><tr><th>Membro</th><th class="hidden md:table-cell">Acesso</th><th class="hidden xl:table-cell">Último acesso</th><th class="hidden text-right sm:table-cell">Sessões</th><th><span class="sr-only">Ações</span></th></tr></thead>
                <tbody>
                    <tr v-for="m in members" :key="m.id">
                        <td class="w-full max-w-0 md:w-auto md:max-w-none">
                            <div class="flex items-center gap-3">
                                <UiAvatar :name="m.name" :src="m.avatar_url" :color-index="m.id" size="md" />
                                <div class="min-w-0">
                                    <p class="flex min-w-0 flex-wrap items-center gap-x-1.5 gap-y-0.5"><span class="truncate font-medium">{{ m.name }}</span><UiBadge v-if="m.me" tone="info">Você</UiBadge><UiBadge v-if="m.status !== 'active'" tone="danger">Bloqueado</UiBadge></p>
                                    <p class="truncate text-xs text-on-surface-variant">{{ m.email }}</p>
                                    <!-- Até o computador largo: o último acesso abaixo do nome (no celular, também o perfil de acesso). -->
                                    <p class="mt-0.5 truncate text-xs text-on-surface-variant xl:hidden"><span class="md:hidden">{{ presetOf(enabledOf(m)) }} · </span>último acesso {{ m.last_login_at ? relativeTime(m.last_login_at) : 'nunca' }}</p>
                                </div>
                            </div>
                        </td>
                        <td class="hidden md:table-cell">
                            <p class="text-sm font-medium">{{ presetOf(enabledOf(m)) }}</p>
                            <div class="mt-1 flex flex-wrap gap-1">
                                <!-- O riscado não chega ao leitor de tela: a situação de cada módulo vai em texto escondido. -->
                                <UiBadge v-for="mod in modules" :key="mod.key" v-tooltip="mod.description" :tone="m.modules[mod.key] ? 'accent' : 'neutral'" :class="{ 'line-through': !m.modules[mod.key] }"
                                    >{{ mod.name }}<span class="sr-only">{{ m.modules[mod.key] ? ' (com acesso)' : ' (sem acesso)' }}</span></UiBadge
                                >
                            </div>
                        </td>
                        <td class="hidden whitespace-nowrap text-on-surface-variant xl:table-cell" v-tooltip="formatDate(m.last_login_at)">{{ m.last_login_at ? relativeTime(m.last_login_at) : 'nunca' }}</td>
                        <td class="hidden text-right tabular-nums sm:table-cell"><span class="inline-flex items-center gap-1" v-tooltip="plural(m.sessions, 'sessão ativa', 'sessões ativas')"><MonitorSmartphone :size="16" class="text-on-surface-variant" />{{ m.sessions }}</span></td>
                        <td class="text-right">
                            <!-- Ver atividade: o Log de atividades filtrado pelo que a pessoa fez. No celular, as duas ações no ⋮. -->
                            <span class="hidden items-center justify-end gap-1 sm:inline-flex">
                                <UiButton size="sm" variant="ghost" :href="route('superadmin.activity', { actor: m.id })" :aria-label="`Ver atividade de ${m.name}`"><History :size="18" />Ver atividade</UiButton>
                                <UiButton size="sm" variant="secondary" @click="openPerms(m)">Permissões</UiButton>
                            </span>
                            <span class="sm:hidden"><UiRowMenu :items="[{ label: 'Permissões', action: () => openPerms(m) }, { label: 'Ver atividade', href: route('superadmin.activity', { actor: m.id }) }]" :label="`Ações para ${m.name}`" /></span>
                        </td>
                    </tr>
                </tbody>
            </table>
        </UiDataTable>
        <p class="mt-3 text-xs text-on-surface-variant">A equipe fica fora da lista de usuários dos clientes e não pode ser acessada pelo “Acessar como”.</p>

        <!-- Permissões -->
        <UiDrawer v-model:open="permOpen" :title="current ? `Permissões · ${current.name}` : 'Permissões'">
            <div v-if="current" class="space-y-6">
                <ModuleAccess v-model="perms" :modules="modules" :presets="PRESETS" :locked="current.me ? 'superadmin.team' : null" id-prefix="perm" />
                <section v-if="!current.me" class="border-t border-outline-variant pt-6" aria-labelledby="perm-revoke">
                    <h3 id="perm-revoke" class="ods-section-title">Revogar acesso de Superadmin</h3>
                    <p class="mt-1 text-sm text-on-surface-variant">{{ current.name }} volta a ser um usuário comum{{ current.account ? ` da conta ${current.account}` : '' }} e todas as sessões são encerradas.</p>
                    <UiButton class="mt-4" variant="secondary-danger" @click="revoke">Revogar acesso</UiButton>
                </section>
            </div>
            <template #footer><UiButton variant="ghost" @click="permOpen = false">Cancelar</UiButton><UiButton variant="primary" :loading="saving" @click="savePerms">Salvar permissões</UiButton></template>
        </UiDrawer>

        <ConfirmDialog v-model:request="confirmRequest" />

        <!-- Adicionar membro: quem (usuário existente ou acesso novo) e, embaixo, o perfil de acesso, como em Permissões -->
        <UiDrawer v-model:open="addOpen" title="Adicionar à equipe">
            <div class="space-y-6">
                <section>
                    <UiTabs v-model="addMode" label="Quem adicionar" :tabs="[{ key: 'promote', label: 'Usuário existente' }, { key: 'create', label: 'Novo acesso' }]" class="mb-5" />
                    <div v-if="addMode === 'promote'">
                        <div v-if="picked" class="ods-choice-card flex items-center gap-4" aria-pressed="true">
                            <UiAvatar :name="picked.name" :src="picked.avatar_url" :color-index="picked.id" size="md" />
                            <div class="min-w-0 flex-1"><p class="ods-choice-card-title truncate">{{ picked.name }}</p><p class="ods-list-detail truncate">{{ picked.email }} · {{ picked.account ?? 'sem conta' }}</p></div>
                            <UiButton variant="ghost" size="sm" :aria-label="`Trocar ${picked.name} por outro usuário`" @click="picked = null">Trocar</UiButton>
                        </div>
                        <template v-else>
                            <UiSearchInput v-model="search" placeholder="Buscar usuário por nome ou e-mail" label="Buscar usuário" />
                            <p v-if="loading" role="status" class="mt-2 flex items-center gap-2 text-sm text-on-surface-variant"><UiSpinner size="sm" decorative />Buscando usuários…</p>
                            <UiSearchError v-else-if="failed" @retry="retry" />
                            <ul v-else-if="results?.length" class="ods-panel mt-2 py-2">
                                <li v-for="c in results" :key="c.id">
                                    <button type="button" class="ods-list-item" @click="picked = c">
                                        <UiAvatar :name="c.name" :src="c.avatar_url" :color-index="c.id" size="md" />
                                        <span class="min-w-0"><span class="block truncate">{{ c.name }}</span><span class="ods-list-detail truncate">{{ c.email }} · {{ c.account ?? 'sem conta' }}</span></span>
                                    </button>
                                </li>
                            </ul>
                            <p v-else class="ods-help mt-2">{{ search.length >= 2 ? 'Nenhum usuário ativo encontrado.' : 'Digite ao menos 2 letras do nome ou do e-mail.' }}</p>
                        </template>
                    </div>
                    <form v-else id="team-form" class="space-y-6" @submit.prevent="submitAdd">
                        <UiInput id="team-name" v-model="form.name" label="Nome" required :error="form.errors.name" />
                        <UiInput id="team-email" v-model="form.email" label="E-mail" type="email" required :error="form.errors.email" />
                        <UiPhoneInput id="team-phone" v-model="form.phone" label="Celular (WhatsApp, opcional)" :error="form.errors.phone" />
                        <UiInput id="team-password" v-model="form.password" label="Senha" type="password" autocomplete="new-password" required :help="`Mínimo de ${PASSWORD_MIN} caracteres. Fica na conta interna da plataforma.`" :error="form.errors.password" />
                    </form>
                </section>
                <div class="border-t border-outline-variant pt-6">
                    <ModuleAccess v-model="addMods" :modules="modules" :presets="PRESETS" id-prefix="add" />
                </div>
            </div>
            <template #footer>
                <UiButton variant="ghost" @click="addOpen = false">Cancelar</UiButton>
                <UiTooltip :text="addMissing">
                    <UiButton variant="primary" class="max-sm:w-full" :disabled="!!addMissing" :loading="form.processing" @click="submitAdd">Adicionar à equipe</UiButton>
                </UiTooltip>
            </template>
        </UiDrawer>
    </SuperadminLayout>
</template>
