<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { MoreVertical } from '@lucide/vue';
import SuperadminLayout from '@/Layouts/SuperadminLayout.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiDrawer from '@/Components/ui/UiDrawer.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiSelect from '@/Components/ui/UiSelect.vue';
import UiSwitch from '@/Components/ui/UiSwitch.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiDropdown from '@/Components/ui/UiDropdown.vue';
import UiPagination from '@/Components/ui/UiPagination.vue';
import UiModal from '@/Components/ui/UiModal.vue';
import { formatDate } from '@/lib/format';
import { PASSWORD_MIN } from '@/lib/validation';
import type { Paginated } from '@/types';

interface U { id: number; name: string; email: string; role: string; status: string; is_superadmin: boolean; account_id: number | null; account: string | null; last_login_at: string | null; deleted: boolean }
const props = defineProps<{ users: Paginated<U>; accounts: { id: number; name: string }[]; roles: Record<string, string>; filters: { q: string; view: string; account: string | null } }>();
const me = computed(() => usePage().props.auth.user?.id);
const q = ref(props.filters.q);
const selected = ref<number[]>([]);
const drawer = ref(false);
const moveOpen = ref(false);
const moveTo = ref<number | null>(null);
const editing = ref<U | null>(null);
const form = useForm({ name: '', email: '', account_id: null as number | null, role: 'sender', status: 'active', is_superadmin: false, password: '' });
const apply = (p: Record<string, unknown>) => router.get(route('superadmin.users.index'), { ...props.filters, ...p } as Record<string, any>, { preserveState: true, replace: true });
let t: ReturnType<typeof setTimeout> | undefined;
watch(q, (v) => {
    clearTimeout(t);
    t = setTimeout(() => apply({ q: v, page: 1 }), 350);
});
function open(u?: U) {
    editing.value = u ?? null;
    form.defaults({ name: u?.name ?? '', email: u?.email ?? '', account_id: u?.account_id ?? props.accounts[0]?.id ?? null, role: u?.role ?? 'sender', status: u?.status ?? 'active', is_superadmin: u?.is_superadmin ?? false, password: '' });
    form.reset();
    form.clearErrors();
    drawer.value = true;
}
function submit() {
    const o = { preserveScroll: true, onSuccess: () => (drawer.value = false) };
    if (editing.value) form.put(route('superadmin.users.update', editing.value.id), o);
    else form.post(route('superadmin.users.store'), o);
}
function bulk(action: string, extra: Record<string, unknown> = {}) {
    router.post(route('superadmin.users.bulk'), { action, ids: selected.value, ...extra } as Record<string, any>, { preserveScroll: true, onSuccess: () => ((selected.value = []), (moveOpen.value = false)) });
}
const post = (name: string, u: U) => () => router.post(route(name, u.id), {}, { preserveScroll: true });
const menu = (u: U) =>
    u.deleted
        ? [{ label: 'Restaurar', action: post('superadmin.users.restore', u) }]
        : [
              { label: 'Editar', action: () => open(u) },
              { label: 'Acessar como', action: post('superadmin.impersonate', u), hidden: u.id === me.value || u.status !== 'active' },
              { label: 'Enviar link de senha', action: post('superadmin.users.reset-link', u) },
              { label: 'Encerrar sessões', action: post('superadmin.users.sessions', u) },
              { label: 'Excluir', danger: true, hidden: u.id === me.value, action: () => router.delete(route('superadmin.users.destroy', u.id), { preserveScroll: true }) },
          ];
const allChecked = computed({ get: () => !!props.users.data.length && selected.value.length === props.users.data.length, set: (v: boolean) => (selected.value = v ? props.users.data.map((u) => u.id) : []) });
</script>

<template>
    <Head title="Usuários" />
    <SuperadminLayout title="Usuários">
        <template #actions><UiButton variant="primary" @click="open()">Novo usuário</UiButton></template>
        <div class="mb-4 flex flex-wrap gap-3">
            <input v-model="q" type="search" placeholder="Buscar por nome ou e-mail" class="h-10 w-80 rounded-sm border border-ink-500 bg-white px-3" aria-label="Buscar usuários" />
            <div class="w-44"><UiSelect :model-value="filters.view" :options="[{ value: 'all', label: 'Todos' }, { value: 'blocked', label: 'Bloqueados' }, { value: 'superadmins', label: 'Superadmins' }, { value: 'deleted', label: 'Lixeira' }]" aria-label="Situação" @update:model-value="(v) => apply({ view: v, page: 1 })" /></div>
            <div class="w-56"><UiSelect :model-value="filters.account ? Number(filters.account) : null" placeholder="Todas as contas" :options="accounts.map((a) => ({ value: a.id, label: a.name }))" aria-label="Conta" @update:model-value="(v) => apply({ account: v, page: 1 })" /></div>
        </div>
        <div v-if="selected.length" class="mb-3 flex flex-wrap items-center gap-2 rounded-sm bg-accent-100 px-4 py-2 text-sm">
            <b>{{ selected.length }} selecionado(s)</b>
            <template v-if="filters.view === 'deleted'"><UiButton size="sm" @click="bulk('restore')">Restaurar</UiButton></template>
            <template v-else>
                <UiButton size="sm" @click="bulk('block')">Bloquear</UiButton><UiButton size="sm" @click="bulk('unblock')">Desbloquear</UiButton>
                <UiButton size="sm" @click="moveOpen = true">Mover de conta</UiButton><UiButton size="sm" @click="bulk('logout')">Encerrar sessões</UiButton><UiButton size="sm" @click="bulk('delete')">Excluir</UiButton>
            </template>
        </div>
        <div class="rounded-lg border border-ink-100 bg-white">
            <table class="ods-table">
                <thead><tr><th class="w-10"><input v-model="allChecked" type="checkbox" class="accent-[#260559]" aria-label="Selecionar tudo" /></th><th>Usuário</th><th>Conta</th><th>Papel</th><th>Situação</th><th>Último acesso</th><th class="w-12"></th></tr></thead>
                <tbody>
                    <tr v-for="u in users.data" :key="u.id">
                        <td><input v-model="selected" type="checkbox" :value="u.id" class="accent-[#260559]" :aria-label="`Selecionar ${u.name}`" /></td>
                        <td>{{ u.name }} <UiBadge v-if="u.is_superadmin" tone="accent">Superadmin</UiBadge><br /><span class="text-xs text-ink-700">{{ u.email }}</span></td>
                        <td>{{ u.account ?? '—' }}</td>
                        <td>{{ roles[u.role] }}</td>
                        <td><UiBadge :tone="u.deleted ? 'neutral' : u.status === 'active' ? 'success' : 'danger'">{{ u.deleted ? 'Excluído' : u.status === 'active' ? 'Ativo' : 'Bloqueado' }}</UiBadge></td>
                        <td>{{ formatDate(u.last_login_at) }}</td>
                        <td><UiDropdown :items="menu(u)"><button type="button" class="rounded-sm p-2 hover:bg-ink-050" :aria-label="`Ações para ${u.name}`"><MoreVertical :size="20" /></button></UiDropdown></td>
                    </tr>
                </tbody>
            </table>
        </div>
        <UiPagination :meta="users.meta" @page="(n) => apply({ page: n })" />

        <UiDrawer v-model:open="drawer" :title="editing ? 'Editar usuário' : 'Novo usuário'">
            <form id="u-form" class="space-y-4" @submit.prevent="submit">
                <UiInput v-model="form.name" label="Nome" required :error="form.errors.name" />
                <UiInput v-model="form.email" label="E-mail" type="email" required :error="form.errors.email" />
                <UiSelect v-model="form.account_id" label="Conta" :options="accounts.map((a) => ({ value: a.id, label: a.name }))" :error="form.errors.account_id" />
                <UiSelect v-model="form.role" label="Papel na conta" :options="Object.entries(roles).map(([value, label]) => ({ value, label }))" />
                <UiSelect v-if="editing" v-model="form.status" label="Situação" :options="[{ value: 'active', label: 'Ativo' }, { value: 'blocked', label: 'Bloqueado' }]" />
                <UiSwitch v-model="form.is_superadmin" label="Superadmin" description="Acessa este painel e pode entrar como qualquer usuário." />
                <UiInput v-model="form.password" :label="editing ? 'Definir nova senha (opcional)' : 'Senha'" type="password" :required="!editing" :help="`Mínimo de ${PASSWORD_MIN} caracteres. Sem convite: o usuário já pode entrar.`" :error="form.errors.password" />
            </form>
            <template #footer><UiButton variant="ghost" @click="drawer = false">Cancelar</UiButton><UiButton variant="primary" type="submit" form="u-form" :loading="form.processing">Salvar</UiButton></template>
        </UiDrawer>
        <UiModal v-model:open="moveOpen" title="Mover para a conta" size="sm">
            <UiSelect v-model="moveTo" label="Conta de destino" :options="accounts.map((a) => ({ value: a.id, label: a.name }))" placeholder="Selecione" />
            <template #footer><UiButton variant="primary" :disabled="!moveTo" @click="bulk('move', { account_id: moveTo })">Mover</UiButton></template>
        </UiModal>
    </SuperadminLayout>
</template>
