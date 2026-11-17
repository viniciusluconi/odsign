<script setup lang="ts">
import UiDataTable from '@/Components/ui/UiDataTable.vue';
import { computed, onMounted, ref, watch } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { History, MonitorSmartphone, Plus, ShieldCheck } from '@/icons';
import SuperadminLayout from '@/Layouts/SuperadminLayout.vue';
import StatCard from '@/Components/StatCard.vue';
import UiAvatar from '@/Components/ui/UiAvatar.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiDrawer from '@/Components/ui/UiDrawer.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiModal from '@/Components/ui/UiModal.vue';
import UiPhoneInput from '@/Components/ui/UiPhoneInput.vue';
import UiSearchInput from '@/Components/ui/UiSearchInput.vue';
import UiSwitch from '@/Components/ui/UiSwitch.vue';
import UiTabs from '@/Components/ui/UiTabs.vue';
import { http } from '@/lib/http';
import { formatDate, relativeTime } from '@/lib/format';
import { PASSWORD_MIN } from '@/lib/validation';

interface Member { id: number; name: string; email: string; avatar_url: string | null; status: string; account: string | null; last_login_at: string | null; created_at: string | null; sessions: number; me: boolean; modules: Record<string, boolean> }
interface Module { key: string; name: string; description: string }
interface Candidate { id: number; name: string; email: string; avatar_url: string | null; account: string | null }
const props = defineProps<{ members: Member[]; modules: Module[]; stats: { members: number; active_7d: number; impersonations_30d: number }; selected: number | null }>();

/**
 * Perfis prontos de acesso, como os "roles" de painéis SaaS; qualquer ajuste vira "Personalizado". Suporte atende pelo
 * Atendimento sem ver as credenciais das Integrações; Operações continua com o Atendimento que já tinha pelo WhatsApp.
 */
const PRESETS: { key: string; label: string; modules: string[] }[] = [
    { key: 'full', label: 'Acesso total', modules: props.modules.map((m) => m.key) },
    { key: 'support', label: 'Suporte', modules: ['superadmin.accounts', 'superadmin.users', 'superadmin.support'] },
    { key: 'finance', label: 'Financeiro', modules: ['superadmin.accounts', 'superadmin.plans', 'superadmin.billing'] },
    { key: 'ops', label: 'Operações', modules: ['superadmin.support', 'superadmin.integrations', 'superadmin.system'] },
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
const applyPreset = (target: Record<string, boolean>, mods: string[]) => props.modules.forEach((m) => (target[m.key] = mods.includes(m.key)));
const saving = ref(false);
function savePerms() {
    if (!current.value) return;
    saving.value = true;
    router.put(route('superadmin.team.permissions', current.value.id), { modules: permList.value }, { preserveScroll: true, onSuccess: () => (permOpen.value = false), onFinish: () => (saving.value = false) });
}
const revokeOpen = ref(false);
function revoke() {
    if (!current.value) return;
    router.post(route('superadmin.team.revoke', current.value.id), {}, { preserveScroll: true, onSuccess: () => ((revokeOpen.value = false), (permOpen.value = false)) });
}

// ---- Adicionar membro
const addOpen = ref(false);
const addMode = ref('promote');
const search = ref('');
const candidates = ref<Candidate[]>([]);
const picked = ref<Candidate | null>(null);
const addMods = ref<Record<string, boolean>>({});
const form = useForm({ name: '', email: '', phone: '', password: '' });
function openAdd() {
    addMode.value = 'promote';
    search.value = '';
    candidates.value = [];
    picked.value = null;
    addMods.value = Object.fromEntries(props.modules.map((m) => [m.key, true]));
    form.reset();
    form.clearErrors();
    addOpen.value = true;
}
let t: ReturnType<typeof setTimeout> | undefined;
watch(search, (q) => {
    clearTimeout(t);
    if (q.length < 2) return void (candidates.value = []);
    t = setTimeout(async () => {
        candidates.value = await http<Candidate[]>(route('superadmin.team.candidates', { q })).catch(() => []);
    }, 250);
});
const addList = computed(() => Object.keys(addMods.value).filter((k) => addMods.value[k]));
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
});
</script>

<template>
    <Head title="Equipe Superadmin" />
    <SuperadminLayout title="Equipe Superadmin">
        <template #actions><UiButton variant="primary" @click="openAdd"><Plus :size="20" />Adicionar membro</UiButton></template>
        <div class="mb-6 grid grid-cols-2 gap-3 sm:grid-cols-3 sm:gap-4">
            <StatCard label="Membros da equipe" :value="stats.members" :icon="ShieldCheck" tone="accent" />
            <StatCard label="Ativos em 7 dias" :value="stats.active_7d" :detail="`de ${plural(stats.members, 'membro', 'membros')}`" />
            <StatCard class="col-span-2 sm:col-span-1" label="“Acessar como”" :value="stats.impersonations_30d" detail="sessões nos últimos 30 dias" :href="route('superadmin.activity', { q: 'impersonate_start', period: '30d' })" />
        </div>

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
                                    <p class="truncate text-xs text-ink-700">{{ m.email }}</p>
                                    <!-- Até o computador largo: o último acesso abaixo do nome (no celular, também o perfil de acesso). -->
                                    <p class="mt-0.5 truncate text-xs text-ink-700 xl:hidden"><span class="md:hidden">{{ presetOf(enabledOf(m)) }} · </span>último acesso {{ m.last_login_at ? relativeTime(m.last_login_at) : 'nunca' }}</p>
                                </div>
                            </div>
                        </td>
                        <td class="hidden md:table-cell">
                            <p class="text-sm font-medium">{{ presetOf(enabledOf(m)) }}</p>
                            <div class="mt-1 flex flex-wrap gap-1">
                                <span v-for="mod in modules" :key="mod.key" class="rounded-sm px-1.5 py-0.5 text-[11px]" :class="m.modules[mod.key] ? 'bg-accent-100 text-accent-600' : 'bg-ink-050 text-ink-500 line-through'" v-tooltip="mod.description">{{ mod.name }}</span>
                            </div>
                        </td>
                        <td class="hidden whitespace-nowrap text-ink-700 xl:table-cell" v-tooltip="formatDate(m.last_login_at)">{{ m.last_login_at ? relativeTime(m.last_login_at) : 'nunca' }}</td>
                        <td class="hidden text-right tabular-nums sm:table-cell"><span class="inline-flex items-center gap-1" v-tooltip="plural(m.sessions, 'sessão ativa', 'sessões ativas')"><MonitorSmartphone :size="16" class="text-ink-700" />{{ m.sessions }}</span></td>
                        <td class="text-right">
                            <!-- Ver atividade: o Log de atividades filtrado pelo que a pessoa fez (no celular, só o ícone). -->
                            <span class="inline-flex items-center justify-end gap-1">
                                <UiButton size="sm" variant="ghost" :href="route('superadmin.activity', { actor: m.id })" :aria-label="`Ver atividade de ${m.name}`"><History :size="18" /><span class="hidden sm:inline">Ver atividade</span></UiButton>
                                <UiButton size="sm" variant="secondary" @click="openPerms(m)">Permissões</UiButton>
                            </span>
                        </td>
                    </tr>
                </tbody>
            </table>
        </UiDataTable>
        <p class="mt-3 text-xs text-ink-700">A equipe fica fora da lista de usuários dos clientes e não pode ser acessada pelo “Acessar como”.</p>

        <!-- Permissões -->
        <UiDrawer v-model:open="permOpen" :title="current ? `Permissões · ${current.name}` : 'Permissões'">
            <div v-if="current" class="space-y-6">
                <section aria-labelledby="perm-preset">
                    <h3 id="perm-preset" class="mb-2 font-sans text-sm font-medium">Perfil de acesso</h3>
                    <div class="flex flex-wrap gap-2">
                        <button v-for="p in PRESETS" :key="p.key" type="button" class="h-8 rounded-full border px-3 text-sm" :class="presetOf(permList) === p.label ? 'border-brand-900 bg-brand-900 text-white' : 'border-ink-300 hover:border-ink-500'" :aria-pressed="presetOf(permList) === p.label" @click="applyPreset(perms, p.modules)">{{ p.label }}</button>
                        <span v-if="presetOf(permList) === 'Personalizado'" class="inline-flex h-8 items-center rounded-full border border-dashed border-ink-500 px-3 text-sm text-ink-700">Personalizado</span>
                    </div>
                </section>
                <section aria-labelledby="perm-modules">
                    <h3 id="perm-modules" class="mb-2 font-sans text-sm font-medium">Módulos</h3>
                    <ul class="divide-y divide-ink-100 rounded-md border border-ink-100">
                        <li v-for="mod in modules" :key="mod.key" class="flex items-center justify-between gap-3 px-4 py-3">
                            <div class="min-w-0"><p class="text-sm font-medium">{{ mod.name }}</p><p class="text-xs text-ink-700">{{ mod.description }}</p></div>
                            <UiSwitch v-model="perms[mod.key]" :disabled="current.me && mod.key === 'superadmin.team'" :aria-label="mod.name" />
                        </li>
                    </ul>
                    <p class="ods-help mt-2">Painel, Funcionalidades e Log de atividades ficam sempre disponíveis para a equipe.</p>
                </section>
                <section v-if="!current.me" class="rounded-canto border border-danger-600/30 bg-danger-100/40 p-4" aria-labelledby="perm-revoke">
                    <h3 id="perm-revoke" class="font-sans text-sm font-medium text-danger-600">Revogar acesso de Superadmin</h3>
                    <p class="mt-1 text-xs text-ink-700">{{ current.name }} volta a ser um usuário comum{{ current.account ? ` da conta ${current.account}` : '' }} e todas as sessões são encerradas.</p>
                    <UiButton class="mt-3" size="sm" variant="danger" @click="revokeOpen = true">Revogar acesso</UiButton>
                </section>
            </div>
            <template #footer><UiButton variant="ghost" @click="permOpen = false">Cancelar</UiButton><UiButton variant="primary" :loading="saving" @click="savePerms">Salvar permissões</UiButton></template>
        </UiDrawer>

        <UiModal v-model:open="revokeOpen" title="Revogar acesso?" size="sm">
            <p class="text-sm">{{ current?.name }} perde o acesso ao painel Superadmin na hora.</p>
            <template #footer><UiButton variant="ghost" @click="revokeOpen = false">Cancelar</UiButton><UiButton variant="danger" @click="revoke">Revogar</UiButton></template>
        </UiModal>

        <!-- Adicionar membro: quem (usuário existente ou acesso novo) e, embaixo, o perfil de acesso, como em Permissões -->
        <UiDrawer v-model:open="addOpen" title="Adicionar à equipe">
            <div class="space-y-6">
                <section>
                    <UiTabs v-model="addMode" :tabs="[{ key: 'promote', label: 'Usuário existente' }, { key: 'create', label: 'Novo acesso' }]" class="mb-5" />
                    <div v-if="addMode === 'promote'">
                        <div v-if="picked" class="flex items-center gap-3 rounded-md border border-accent-600/40 bg-accent-100/30 px-3 py-2">
                            <UiAvatar :name="picked.name" :src="picked.avatar_url" :color-index="picked.id" size="sm" />
                            <div class="min-w-0 flex-1"><p class="truncate text-sm font-medium">{{ picked.name }}</p><p class="truncate text-xs text-ink-700">{{ picked.email }} · {{ picked.account ?? 'sem conta' }}</p></div>
                            <button type="button" class="text-sm text-accent-600 hover:underline" @click="picked = null">Trocar</button>
                        </div>
                        <template v-else>
                            <UiSearchInput v-model="search" placeholder="Buscar usuário por nome ou e-mail" label="Buscar usuário" />
                            <ul v-if="candidates.length" class="mt-2 divide-y divide-ink-100 rounded-md border border-ink-100">
                                <li v-for="c in candidates" :key="c.id">
                                    <button type="button" class="flex w-full items-center gap-3 px-3 py-2 text-left hover:bg-ink-050" @click="picked = c">
                                        <UiAvatar :name="c.name" :src="c.avatar_url" :color-index="c.id" size="md" />
                                        <span class="min-w-0"><span class="block truncate text-sm font-medium">{{ c.name }}</span><span class="block truncate text-xs text-ink-700">{{ c.email }} · {{ c.account ?? 'sem conta' }}</span></span>
                                    </button>
                                </li>
                            </ul>
                            <p v-else class="ods-help mt-2">{{ search.length >= 2 ? 'Nenhum usuário ativo encontrado.' : 'Digite ao menos 2 letras do nome ou do e-mail.' }}</p>
                        </template>
                    </div>
                    <form v-else id="team-form" class="space-y-5" @submit.prevent="submitAdd">
                        <UiInput id="team-name" v-model="form.name" label="Nome" required :error="form.errors.name" />
                        <UiInput id="team-email" v-model="form.email" label="E-mail" type="email" required :error="form.errors.email" />
                        <UiPhoneInput id="team-phone" v-model="form.phone" label="Celular (WhatsApp, opcional)" :error="form.errors.phone" />
                        <UiInput id="team-password" v-model="form.password" label="Senha" type="password" autocomplete="new-password" required :help="`Mínimo de ${PASSWORD_MIN} caracteres. Fica na conta interna da plataforma.`" :error="form.errors.password" />
                    </form>
                </section>
                <section class="border-t border-ink-100 pt-5" aria-labelledby="add-preset">
                    <h3 id="add-preset" class="mb-2 font-sans text-sm font-medium">Perfil de acesso</h3>
                    <div class="mb-3 flex flex-wrap gap-2">
                        <button v-for="p in PRESETS" :key="p.key" type="button" class="h-8 rounded-full border px-3 text-sm" :class="presetOf(addList) === p.label ? 'border-brand-900 bg-brand-900 text-white' : 'border-ink-300 hover:border-ink-500'" :aria-pressed="presetOf(addList) === p.label" @click="applyPreset(addMods, p.modules)">{{ p.label }}</button>
                        <span v-if="presetOf(addList) === 'Personalizado'" class="inline-flex h-8 items-center rounded-full border border-dashed border-ink-500 px-3 text-sm text-ink-700">Personalizado</span>
                    </div>
                    <ul class="divide-y divide-ink-100 rounded-md border border-ink-100">
                        <li v-for="mod in modules" :key="mod.key" class="flex items-center justify-between gap-3 px-4 py-3">
                            <div class="min-w-0"><p class="text-sm font-medium">{{ mod.name }}</p><p class="text-xs text-ink-700">{{ mod.description }}</p></div>
                            <UiSwitch v-model="addMods[mod.key]" :aria-label="mod.name" />
                        </li>
                    </ul>
                </section>
            </div>
            <template #footer>
                <UiButton variant="ghost" @click="addOpen = false">Cancelar</UiButton>
                <UiButton variant="primary" :disabled="addMode === 'promote' && !picked" :loading="form.processing" @click="submitAdd">Adicionar à equipe</UiButton>
            </template>
        </UiDrawer>
    </SuperadminLayout>
</template>
