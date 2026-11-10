<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { MoreVertical } from '@lucide/vue';
import SuperadminLayout from '@/Layouts/SuperadminLayout.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiDrawer from '@/Components/ui/UiDrawer.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiSelect from '@/Components/ui/UiSelect.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiDropdown from '@/Components/ui/UiDropdown.vue';
import UiPagination from '@/Components/ui/UiPagination.vue';
import UiEmptyState from '@/Components/ui/UiEmptyState.vue';
import { formatDate } from '@/lib/format';
import { PASSWORD_MIN } from '@/lib/validation';
import type { Paginated } from '@/types';

interface Acc { id: number; name: string; document: string | null; email: string | null; status: string; plan: string | null; plan_id: number | null; users_count: number; custom_limits: Record<string, number | null>; created_at: string; deleted: boolean }
const props = defineProps<{ accounts: Paginated<Acc>; plans: { id: number; name: string }[]; filters: { q: string; view: string; plan: string | null } }>();
const q = ref(props.filters.q);
const selected = ref<number[]>([]);
const drawer = ref(false);
const editing = ref<Acc | null>(null);
const form = useForm({ name: '', document: '', email: '', plan_id: null as number | null, custom_limits: { max_users: null as number | null, max_envelopes_month: null as number | null, max_storage_mb: null as number | null }, admin_name: '', admin_email: '', admin_password: '' });
const apply = (p: Record<string, unknown>) => router.get(route('superadmin.accounts.index'), { ...props.filters, ...p } as Record<string, any>, { preserveState: true, replace: true });
let t: ReturnType<typeof setTimeout> | undefined;
watch(q, (v) => {
    clearTimeout(t);
    t = setTimeout(() => apply({ q: v, page: 1 }), 350);
});
function open(a?: Acc) {
    editing.value = a ?? null;
    form.defaults({
        name: a?.name ?? '', document: a?.document ?? '', email: a?.email ?? '', plan_id: a?.plan_id ?? null,
        custom_limits: { max_users: a?.custom_limits?.max_users ?? null, max_envelopes_month: a?.custom_limits?.max_envelopes_month ?? null, max_storage_mb: a?.custom_limits?.max_storage_mb ?? null },
        admin_name: '', admin_email: '', admin_password: '',
    });
    form.reset();
    form.clearErrors();
    drawer.value = true;
}
function submit() {
    const o = { preserveScroll: true, onSuccess: () => (drawer.value = false) };
    if (editing.value) form.put(route('superadmin.accounts.update', editing.value.id), o);
    else form.post(route('superadmin.accounts.store'), o);
}
function bulk(action: string) {
    router.post(route('superadmin.accounts.bulk'), { action, ids: selected.value }, { preserveScroll: true, onSuccess: () => (selected.value = []) });
}
const allChecked = computed({ get: () => !!props.accounts.data.length && selected.value.length === props.accounts.data.length, set: (v: boolean) => (selected.value = v ? props.accounts.data.map((a) => a.id) : []) });
const menu = (a: Acc) =>
    a.deleted
        ? [{ label: 'Restaurar', action: () => router.post(route('superadmin.accounts.restore', a.id), {}, { preserveScroll: true }) }]
        : [
              { label: 'Abrir', action: () => router.visit(route('superadmin.accounts.show', a.id)) },
              { label: 'Editar', action: () => open(a) },
              { label: a.status === 'active' ? 'Suspender' : 'Reativar', action: () => router.post(route('superadmin.accounts.status', a.id), {}, { preserveScroll: true }) },
              { label: 'Excluir', danger: true, action: () => router.delete(route('superadmin.accounts.destroy', a.id), { preserveScroll: true }) },
          ];
</script>

<template>
    <Head title="Contas" />
    <SuperadminLayout title="Contas">
        <template #actions><UiButton variant="primary" @click="open()">Nova conta</UiButton></template>
        <div class="mb-4 flex flex-wrap items-center gap-3">
            <input v-model="q" type="search" placeholder="Buscar por nome, e-mail ou CPF/CNPJ" class="h-10 w-80 rounded-sm border border-ink-500 bg-white px-3" aria-label="Buscar contas" />
            <div class="w-44"><UiSelect :model-value="filters.view" :options="[{ value: 'all', label: 'Todas' }, { value: 'active', label: 'Ativas' }, { value: 'suspended', label: 'Suspensas' }, { value: 'deleted', label: 'Lixeira' }]" aria-label="Situação" @update:model-value="(v) => apply({ view: v, page: 1 })" /></div>
            <div class="w-44"><UiSelect :model-value="filters.plan ? Number(filters.plan) : null" placeholder="Todos os planos" :options="plans.map((p) => ({ value: p.id, label: p.name }))" aria-label="Plano" @update:model-value="(v) => apply({ plan: v, page: 1 })" /></div>
        </div>
        <div v-if="selected.length" class="mb-3 flex items-center gap-2 rounded-sm bg-accent-100 px-4 py-2 text-sm">
            <b>{{ selected.length }} selecionada(s)</b>
            <template v-if="filters.view === 'deleted'"><UiButton size="sm" @click="bulk('restore')">Restaurar</UiButton></template>
            <template v-else><UiButton size="sm" @click="bulk('suspend')">Suspender</UiButton><UiButton size="sm" @click="bulk('activate')">Reativar</UiButton><UiButton size="sm" @click="bulk('delete')">Excluir</UiButton></template>
        </div>
        <div class="rounded-lg border border-ink-100 bg-white">
            <table v-if="accounts.data.length" class="ods-table">
                <thead><tr><th class="w-10"><input v-model="allChecked" type="checkbox" class="accent-[#260559]" aria-label="Selecionar tudo" /></th><th>Conta</th><th>Plano</th><th>Usuários</th><th>Situação</th><th>Criada</th><th class="w-12"></th></tr></thead>
                <tbody>
                    <tr v-for="a in accounts.data" :key="a.id">
                        <td><input v-model="selected" type="checkbox" :value="a.id" class="accent-[#260559]" :aria-label="`Selecionar ${a.name}`" /></td>
                        <td><Link :href="route('superadmin.accounts.show', a.id)" class="font-medium hover:underline">{{ a.name }}</Link><br /><span class="text-xs text-ink-700">{{ a.email }} {{ a.document ? `· ${a.document}` : '' }}</span></td>
                        <td>{{ a.plan ?? '—' }}</td>
                        <td>{{ a.users_count }}</td>
                        <td><UiBadge :tone="a.deleted ? 'neutral' : a.status === 'active' ? 'success' : 'danger'">{{ a.deleted ? 'Excluída' : a.status === 'active' ? 'Ativa' : 'Suspensa' }}</UiBadge></td>
                        <td>{{ formatDate(a.created_at, false) }}</td>
                        <td><UiDropdown :items="menu(a)"><button type="button" class="rounded-sm p-2 hover:bg-ink-050" :aria-label="`Ações para ${a.name}`"><MoreVertical :size="20" /></button></UiDropdown></td>
                    </tr>
                </tbody>
            </table>
            <UiEmptyState v-else title="Nenhuma conta encontrada" />
        </div>
        <UiPagination :meta="accounts.meta" @page="(n) => apply({ page: n })" />

        <UiDrawer v-model:open="drawer" :title="editing ? 'Editar conta' : 'Nova conta'">
            <form id="acc-form" class="space-y-4" @submit.prevent="submit">
                <UiInput v-model="form.name" label="Nome" required :error="form.errors.name" />
                <div class="grid grid-cols-2 gap-3"><UiInput v-model="form.document" label="CPF/CNPJ" :error="form.errors.document" /><UiInput v-model="form.email" label="E-mail" type="email" :error="form.errors.email" /></div>
                <UiSelect v-model="form.plan_id" label="Plano" placeholder="Sem plano" :options="plans.map((p) => ({ value: p.id, label: p.name }))" />
                <fieldset><legend class="ods-label">Limites personalizados (vazio = do plano)</legend>
                    <div class="grid grid-cols-3 gap-2"><UiInput v-model.number="form.custom_limits.max_users" type="number" min="0" label="Usuários" size="sm" /><UiInput v-model.number="form.custom_limits.max_envelopes_month" type="number" min="0" label="Envelopes/mês" size="sm" /><UiInput v-model.number="form.custom_limits.max_storage_mb" type="number" min="0" label="Armaz. (MB)" size="sm" /></div>
                </fieldset>
                <fieldset v-if="!editing" class="space-y-3 border-t border-ink-100 pt-4"><legend class="ods-label">Administrador da conta (opcional)</legend>
                    <UiInput v-model="form.admin_name" label="Nome" />
                    <UiInput v-model="form.admin_email" label="E-mail" type="email" :error="form.errors.admin_email" />
                    <UiInput v-model="form.admin_password" label="Senha" type="password" :help="`Mínimo de ${PASSWORD_MIN} caracteres.`" :error="form.errors.admin_password" />
                </fieldset>
            </form>
            <template #footer><UiButton variant="ghost" @click="drawer = false">Cancelar</UiButton><UiButton variant="primary" type="submit" form="acc-form" :loading="form.processing">Salvar</UiButton></template>
        </UiDrawer>
    </SuperadminLayout>
</template>
