<script setup lang="ts">
import { ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { MoreVertical } from '@lucide/vue';
import SettingsLayout from '@/Layouts/SettingsLayout.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiDrawer from '@/Components/ui/UiDrawer.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiSelect from '@/Components/ui/UiSelect.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiDropdown from '@/Components/ui/UiDropdown.vue';
import { formatDate } from '@/lib/format';
import { PASSWORD_MIN } from '@/lib/validation';

interface U { id: number; name: string; email: string; role: string; status: string; last_login_at: string | null; deleted_at: string | null }
const props = defineProps<{ users: U[]; roles: Record<string, string>; view: string; limit: number | null }>();
const drawer = ref(false);
const editing = ref<U | null>(null);
const form = useForm({ name: '', email: '', role: 'sender', status: 'active', password: '' });
function open(u?: U) {
    editing.value = u ?? null;
    form.defaults({ name: u?.name ?? '', email: u?.email ?? '', role: u?.role ?? 'sender', status: u?.status ?? 'active', password: '' });
    form.reset();
    form.clearErrors();
    drawer.value = true;
}
function submit() {
    const o = { preserveScroll: true, onSuccess: () => (drawer.value = false) };
    if (editing.value) form.put(route('settings.users.update', editing.value.id), o);
    else form.post(route('settings.users.store'), o);
}
const roleOptions = Object.entries(props.roles).map(([value, label]) => ({ value, label }));
</script>

<template>
    <Head title="Usuários" />
    <SettingsLayout title="Usuários">
        <div class="flex max-w-5xl items-center justify-between">
            <p class="text-sm text-ink-700">{{ users.length }} usuário(s){{ limit !== null ? ` · limite do plano: ${limit}` : '' }}</p>
            <div class="flex gap-2">
                <UiButton variant="ghost" @click="router.get(route('settings.users'), { view: view === 'deleted' ? 'all' : 'deleted' })">{{ view === 'deleted' ? 'Ver ativos' : 'Ver excluídos' }}</UiButton>
                <UiButton variant="primary" @click="open()">Adicionar usuário</UiButton>
            </div>
        </div>
        <table class="ods-table mt-4 max-w-5xl">
            <thead><tr><th>Nome</th><th>Papel</th><th>Estado</th><th>Último acesso</th><th class="w-12"></th></tr></thead>
            <tbody>
                <tr v-for="u in users" :key="u.id">
                    <td>{{ u.name }}<br /><span class="text-xs text-ink-700">{{ u.email }}</span></td>
                    <td>{{ roles[u.role] }}</td>
                    <td><UiBadge :tone="u.status === 'active' ? 'success' : 'danger'">{{ u.status === 'active' ? 'Ativo' : 'Bloqueado' }}</UiBadge></td>
                    <td>{{ formatDate(u.last_login_at) }}</td>
                    <td>
                        <UiDropdown :items="u.deleted_at ? [{ label: 'Restaurar', action: () => router.post(route('settings.users.restore', u.id)) }] : [{ label: 'Editar', action: () => open(u) }, { label: 'Excluir', danger: true, action: () => router.delete(route('settings.users.destroy', u.id), { preserveScroll: true }) }]">
                            <button type="button" class="rounded-sm p-2 hover:bg-ink-050" :aria-label="`Ações para ${u.name}`"><MoreVertical :size="20" /></button>
                        </UiDropdown>
                    </td>
                </tr>
            </tbody>
        </table>
        <UiDrawer v-model:open="drawer" :title="editing ? 'Editar usuário' : 'Adicionar usuário'">
            <form id="user-form" class="space-y-4" @submit.prevent="submit">
                <UiInput v-model="form.name" label="Nome" required :error="form.errors.name" />
                <UiInput v-model="form.email" label="E-mail" type="email" required :error="form.errors.email" />
                <UiSelect v-model="form.role" label="Papel" :options="roleOptions" />
                <UiSelect v-if="editing" v-model="form.status" label="Estado" :options="[{ value: 'active', label: 'Ativo' }, { value: 'blocked', label: 'Bloqueado' }]" />
                <UiInput v-model="form.password" :label="editing ? 'Nova senha (opcional)' : 'Senha'" type="password" :required="!editing" :help="`Mínimo de ${PASSWORD_MIN} caracteres.`" :error="form.errors.password" />
            </form>
            <template #footer><UiButton variant="ghost" @click="drawer = false">Cancelar</UiButton><UiButton variant="primary" type="submit" form="user-form" :loading="form.processing">Salvar</UiButton></template>
        </UiDrawer>
    </SettingsLayout>
</template>
