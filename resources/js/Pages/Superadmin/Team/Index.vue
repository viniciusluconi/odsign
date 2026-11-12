<script setup lang="ts">
import UiDataTable from '@/Components/ui/UiDataTable.vue';
import { computed, onMounted, ref, watch } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { Check, MonitorSmartphone, Plus, Search, ShieldCheck } from '@/icons';
import SuperadminLayout from '@/Layouts/SuperadminLayout.vue';
import StatCard from '@/Components/StatCard.vue';
import UiAvatar from '@/Components/ui/UiAvatar.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiDrawer from '@/Components/ui/UiDrawer.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiModal from '@/Components/ui/UiModal.vue';
import UiPhoneInput from '@/Components/ui/UiPhoneInput.vue';
import UiSwitch from '@/Components/ui/UiSwitch.vue';
import UiTabs from '@/Components/ui/UiTabs.vue';
import { http } from '@/lib/http';
import { formatDate, relativeTime } from '@/lib/format';
import { PASSWORD_MIN } from '@/lib/validation';

interface Member { id: number; name: string; email: string; avatar_url: string | null; status: string; account: string | null; last_login_at: string | null; created_at: string | null; sessions: number; me: boolean; modules: Record<string, boolean> }
interface Module { key: string; name: string; description: string }
interface Candidate { id: number; name: string; email: string; avatar_url: string | null; account: string | null }
const props = defineProps<{ members: Member[]; modules: Module[]; stats: { members: number; active_7d: number; impersonations_30d: number }; selected: number | null }>();

/** Perfis prontos de acesso, como os "roles" de painéis SaaS; qualquer ajuste vira "Personalizado". */
const PRESETS: { key: string; label: string; modules: string[] }[] = [
    { key: 'full', label: 'Acesso total', modules: props.modules.map((m) => m.key) },
    { key: 'support', label: 'Suporte', modules: ['superadmin.accounts', 'superadmin.users'] },
    { key: 'finance', label: 'Financeiro', modules: ['superadmin.accounts', 'superadmin.plans', 'superadmin.billing'] },
    { key: 'ops', label: 'Operações', modules: ['superadmin.integrations', 'superadmin.system'] },
];
const presetOf = (mods: string[]) => PRESETS.find((p) => p.modules.length === mods.length && p.modules.every((m) => mods.includes(m)))?.label ?? 'Personalizado';
const enabledOf = (m: Member) => props.modules.filter((x) => m.modules[x.key]).map((x) => x.key);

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
            <StatCard label="Ativos em 7 dias" :value="stats.active_7d" :detail="`de ${stats.members} membro(s)`" />
            <StatCard label="“Acessar como” em 30 dias" :value="stats.impersonations_30d" detail="sessões abertas em nome de clientes" :href="route('superadmin.activity', { q: 'impersonate_start', period: '30d' })" />
        </div>

        <div>
            <div>
                <UiDataTable>
                    <table class="ods-table">
                        <thead><tr><th>Membro</th><th class="hidden md:table-cell">Acesso</th><th class="hidden lg:table-cell">Último acesso</th><th class="text-right hidden sm:table-cell">Sessões</th><th class="w-28"></th></tr></thead>
                        <tbody>
                            <tr v-for="m in members" :key="m.id">
                                <td>
                                    <div class="flex items-center gap-3">
                                        <UiAvatar :name="m.name" :src="m.avatar_url" :color-index="m.id" size="md" />
                                        <div class="min-w-0">
                                            <p class="font-medium">{{ m.name }} <UiBadge v-if="m.me" tone="info">Você</UiBadge> <UiBadge v-if="m.status !== 'active'" tone="danger">Bloqueado</UiBadge></p>
                                            <p class="truncate text-xs text-ink-700">{{ m.email }}</p>
                                        </div>
                                    </div>
                                </td>
                                <td class="hidden md:table-cell">
                                    <p class="text-sm font-medium">{{ presetOf(enabledOf(m)) }}</p>
                                    <div class="mt-1 flex flex-wrap gap-1">
                                        <span v-for="mod in modules" :key="mod.key" class="rounded-sm px-1.5 py-0.5 text-[11px]" :class="m.modules[mod.key] ? 'bg-accent-100 text-accent-600' : 'bg-ink-050 text-ink-500 line-through'" v-tooltip="mod.description">{{ mod.name }}</span>
                                    </div>
                                </td>
                                <td class="whitespace-nowrap text-ink-700 hidden lg:table-cell" v-tooltip="formatDate(m.last_login_at)">{{ m.last_login_at ? relativeTime(m.last_login_at) : 'nunca' }}</td>
                                <td class="text-right tabular-nums hidden sm:table-cell"><span class="inline-flex items-center gap-1"><MonitorSmartphone :size="16" class="text-ink-700" />{{ m.sessions }}</span></td>
                                <td class="text-right"><UiButton size="sm" variant="secondary" @click="openPerms(m)">Permissões</UiButton></td>
                            </tr>
                        </tbody>
                    </table>
                </UiDataTable>
                <p class="mt-3 text-xs text-ink-700">Membros da equipe não aparecem em Clientes › Usuários e não podem ser acessados via “Acessar como”. As permissões usam as funcionalidades <code>superadmin.*</code> com ajuste por usuário.</p>
            </div>
        </div>

        <!-- Permissões -->
        <UiDrawer v-model:open="permOpen" :title="current ? `Permissões · ${current.name}` : 'Permissões'">
            <template v-if="current">
                <p class="mb-2 text-sm font-medium">Perfil de acesso</p>
                <div class="mb-5 flex flex-wrap gap-2">
                    <button v-for="p in PRESETS" :key="p.key" type="button" class="rounded-full border px-3 py-1 text-sm" :class="presetOf(permList) === p.label ? 'border-brand-900 bg-brand-900 text-white' : 'border-ink-300 hover:border-ink-500'" @click="applyPreset(perms, p.modules)">{{ p.label }}</button>
                    <span v-if="presetOf(permList) === 'Personalizado'" class="rounded-full border border-dashed border-ink-500 px-3 py-1 text-sm text-ink-700">Personalizado</span>
                </div>
                <ul class="divide-y divide-ink-100 rounded-sm border border-ink-100">
                    <li v-for="mod in modules" :key="mod.key" class="flex items-center justify-between gap-3 px-4 py-3">
                        <div><p class="text-sm font-medium">{{ mod.name }}</p><p class="text-xs text-ink-700">{{ mod.description }}</p></div>
                        <UiSwitch v-model="perms[mod.key]" :disabled="current.me && mod.key === 'superadmin.team'" :aria-label="mod.name" />
                    </li>
                </ul>
                <p class="mt-3 text-xs text-ink-700">Painel, Funcionalidades e Log de atividades ficam sempre disponíveis para a equipe.</p>
                <div v-if="!current.me" class="mt-6 rounded-sm border border-danger-600/30 bg-danger-100/40 p-4">
                    <p class="text-sm font-medium text-danger-600">Revogar acesso de Superadmin</p>
                    <p class="mt-1 text-xs text-ink-700">{{ current.name }} volta a ser um usuário comum da conta {{ current.account ?? '' }} e todas as sessões são encerradas.</p>
                    <UiButton class="mt-3" size="sm" variant="danger" @click="revokeOpen = true">Revogar acesso</UiButton>
                </div>
            </template>
            <template #footer><UiButton variant="ghost" @click="permOpen = false">Cancelar</UiButton><UiButton variant="primary" :loading="saving" @click="savePerms">Salvar permissões</UiButton></template>
        </UiDrawer>

        <UiModal v-model:open="revokeOpen" title="Revogar acesso?" size="sm">
            <p class="text-sm">{{ current?.name }} perderá o acesso ao painel Superadmin imediatamente.</p>
            <template #footer><UiButton variant="ghost" @click="revokeOpen = false">Cancelar</UiButton><UiButton variant="danger" @click="revoke">Revogar</UiButton></template>
        </UiModal>

        <!-- Adicionar membro -->
        <UiDrawer v-model:open="addOpen" title="Adicionar à equipe">
            <UiTabs v-model="addMode" :tabs="[{ key: 'promote', label: 'Usuário existente' }, { key: 'create', label: 'Novo acesso' }]" class="mb-5" />
            <div v-if="addMode === 'promote'">
                <div v-if="picked" class="flex items-center gap-3 rounded-sm border border-accent-600/40 bg-accent-100/30 px-3 py-2">
                    <UiAvatar :name="picked.name" :src="picked.avatar_url" :color-index="picked.id" size="sm" />
                    <div class="min-w-0 flex-1"><p class="text-sm font-medium">{{ picked.name }}</p><p class="truncate text-xs text-ink-700">{{ picked.email }} · {{ picked.account ?? 'sem conta' }}</p></div>
                    <button type="button" class="text-sm text-ink-700 hover:underline" @click="picked = null">Trocar</button>
                </div>
                <template v-else>
                    <label class="relative block">
                        <Search :size="20" class="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-ink-700" />
                        <input v-model="search" type="search" placeholder="Buscar usuário por nome ou e-mail" class="block h-10 w-full rounded-sm border border-ink-500 bg-white pr-3 pl-10" aria-label="Buscar usuário" />
                    </label>
                    <ul v-if="candidates.length" class="mt-2 divide-y divide-ink-100 rounded-sm border border-ink-100">
                        <li v-for="c in candidates" :key="c.id">
                            <button type="button" class="flex w-full items-center gap-3 px-3 py-2 text-left hover:bg-ink-050" @click="picked = c">
                                <UiAvatar :name="c.name" :src="c.avatar_url" :color-index="c.id" size="md" />
                                <span class="min-w-0"><span class="block text-sm font-medium">{{ c.name }}</span><span class="block truncate text-xs text-ink-700">{{ c.email }} · {{ c.account ?? 'sem conta' }}</span></span>
                            </button>
                        </li>
                    </ul>
                    <p v-else-if="search.length >= 2" class="mt-2 text-sm text-ink-700">Nenhum usuário ativo encontrado.</p>
                </template>
            </div>
            <form v-else id="team-form" class="space-y-4" @submit.prevent="submitAdd">
                <UiInput v-model="form.name" label="Nome" required :error="form.errors.name" />
                <UiInput v-model="form.email" label="E-mail" type="email" required :error="form.errors.email" />
                <UiPhoneInput v-model="form.phone" label="Celular (WhatsApp, opcional)" :error="form.errors.phone" />
                <UiInput v-model="form.password" label="Senha" type="password" required :help="`Mínimo de ${PASSWORD_MIN} caracteres. Fica na conta interna da plataforma.`" :error="form.errors.password" />
            </form>
            <p class="mt-6 mb-2 text-sm font-medium">Perfil de acesso</p>
            <div class="mb-3 flex flex-wrap gap-2">
                <button v-for="p in PRESETS" :key="p.key" type="button" class="rounded-full border px-3 py-1 text-sm" :class="presetOf(addList) === p.label ? 'border-brand-900 bg-brand-900 text-white' : 'border-ink-300 hover:border-ink-500'" @click="applyPreset(addMods, p.modules)">{{ p.label }}</button>
            </div>
            <ul class="grid grid-cols-2 gap-2">
                <li v-for="mod in modules" :key="mod.key">
                    <button type="button" class="flex w-full items-center gap-2 rounded-sm border px-3 py-2 text-left text-sm" :class="addMods[mod.key] ? 'border-accent-600/50 bg-accent-100/40' : 'border-ink-100 text-ink-700'" :aria-pressed="addMods[mod.key]" @click="addMods[mod.key] = !addMods[mod.key]">
                        <Check :size="18" class="shrink-0" :class="addMods[mod.key] ? 'opacity-100' : 'opacity-0'" />{{ mod.name }}
                    </button>
                </li>
            </ul>
            <template #footer>
                <UiButton variant="ghost" @click="addOpen = false">Cancelar</UiButton>
                <UiButton variant="primary" :disabled="addMode === 'promote' && !picked" :loading="form.processing" @click="submitAdd">Adicionar</UiButton>
            </template>
        </UiDrawer>
    </SuperadminLayout>
</template>
