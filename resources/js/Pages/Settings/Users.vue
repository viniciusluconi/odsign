<script setup lang="ts">
import UiDataTable from '@/Components/ui/UiDataTable.vue';
import UiFilterBar from '@/Components/ui/UiFilterBar.vue';
import UiFilterMenu from '@/Components/ui/UiFilterMenu.vue';
import { computed, ref } from 'vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import UiPhoneInput from '@/Components/ui/UiPhoneInput.vue';
import { formatPhone, normalizePhone } from '@/lib/phone';
import { MoreVertical } from '@lucide/vue';
import SettingsLayout from '@/Layouts/SettingsLayout.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiDrawer from '@/Components/ui/UiDrawer.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiSelect from '@/Components/ui/UiSelect.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiAvatar from '@/Components/ui/UiAvatar.vue';
import UiDropdown from '@/Components/ui/UiDropdown.vue';
import { formatDate } from '@/lib/format';
import { PASSWORD_MIN } from '@/lib/validation';

interface U { id: number; name: string; email: string; phone: string | null; phone_verified: boolean; avatar_url: string | null; role: string; status: string; last_login_at: string | null; deleted_at: string | null }
const props = defineProps<{ users: U[]; roles: Record<string, string>; view: string; limit: number | null }>();
const drawer = ref(false);
const editing = ref<U | null>(null);
const form = useForm({ name: '', email: '', phone: '', role: 'sender', status: 'active', password: '' });
/** Pré-cadastro: com a confirmação pelo WhatsApp obrigatória, o celular é pedido aqui e confirmado pela pessoa no 1º acesso. */
const phoneRequired = computed(() => !!usePage().props.platform?.phone_required);
function open(u?: U) {
    editing.value = u ?? null;
    form.defaults({ name: u?.name ?? '', email: u?.email ?? '', phone: u?.phone ?? '', role: u?.role ?? 'sender', status: u?.status ?? 'active', password: '' });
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
    <SettingsLayout title="Usuários" width="max-w-5xl">
        <template #actions>
            <UiButton variant="primary" @click="open()">Adicionar usuário</UiButton>
        </template>
        <UiFilterBar class="max-w-5xl">
            <UiFilterMenu label="Exibir" :model-value="view === 'deleted' ? 'deleted' : 'all'" :options="[{ value: 'all', label: 'Ativos' }, { value: 'deleted', label: 'Excluídos' }]" @update:model-value="(v) => router.get(route('settings.users'), { view: v })" />
            <span class="ml-auto text-sm text-ink-700">{{ users.length }} usuário(s){{ limit !== null ? ` · limite do plano: ${limit}` : '' }}</span>
        </UiFilterBar>
        <UiDataTable class="max-w-5xl">
        <table class="ods-table">
            <thead><tr><th>Nome</th><th class="hidden md:table-cell">Papel</th><th class="hidden sm:table-cell">Estado</th><th class="hidden lg:table-cell">Último acesso</th><th class="w-12"><span class="sr-only">Ações</span></th></tr></thead>
            <tbody>
                <tr v-for="u in users" :key="u.id">
                    <td class="w-full max-w-0 md:w-auto md:max-w-none">
                        <div class="flex items-center gap-3">
                            <UiAvatar :name="u.name" :src="u.avatar_url" :color-index="u.id" size="md" />
                            <div class="min-w-0">
                                <p>{{ u.name }}</p>
                                <p class="truncate text-xs text-ink-700">{{ u.email }}<template v-if="u.phone"> · {{ formatPhone(u.phone) }}<span v-if="!u.phone_verified" class="text-warning-600"> (não confirmado)</span></template></p>
                                <!-- Celular: papel e estado abaixo do nome (as colunas ficam escondidas). -->
                                <p class="mt-1 flex flex-wrap items-center gap-1.5 text-xs text-ink-700 md:hidden">
                                    {{ roles[u.role] }}<UiBadge class="sm:hidden" :tone="u.status === 'active' ? 'success' : 'danger'">{{ u.status === 'active' ? 'Ativo' : 'Bloqueado' }}</UiBadge>
                                </p>
                            </div>
                        </div>
                    </td>
                    <td class="hidden md:table-cell">{{ roles[u.role] }}</td>
                    <td class="hidden sm:table-cell"><UiBadge :tone="u.status === 'active' ? 'success' : 'danger'">{{ u.status === 'active' ? 'Ativo' : 'Bloqueado' }}</UiBadge></td>
                    <td class="hidden lg:table-cell">{{ formatDate(u.last_login_at) }}</td>
                    <td>
                        <UiDropdown :items="u.deleted_at ? [{ label: 'Restaurar', action: () => router.post(route('settings.users.restore', u.id)) }] : [{ label: 'Editar', action: () => open(u) }, { label: 'Excluir', danger: true, action: () => router.delete(route('settings.users.destroy', u.id), { preserveScroll: true }) }]">
                            <button type="button" class="rounded-sm p-2 hover:bg-ink-050" :aria-label="`Ações para ${u.name}`"><MoreVertical :size="20" /></button>
                        </UiDropdown>
                    </td>
                </tr>
            </tbody>
        </table>
        </UiDataTable>
        <UiDrawer v-model:open="drawer" :title="editing ? 'Editar usuário' : 'Adicionar usuário'">
            <form id="user-form" class="space-y-4" @submit.prevent="submit">
                <UiInput v-model="form.name" label="Nome" required :error="form.errors.name" />
                <UiInput v-model="form.email" label="E-mail" type="email" required :error="form.errors.email" />
                <UiPhoneInput v-model="form.phone" label="Celular (WhatsApp)" :required="phoneRequired && !editing" :error="form.errors.phone" :help="editing && editing.phone && normalizePhone(form.phone) !== editing.phone ? 'Trocar o número pede uma nova confirmação pelo WhatsApp.' : 'A pessoa confirma o número com um código pelo WhatsApp no primeiro acesso.'" />
                <UiSelect v-model="form.role" label="Papel" :options="roleOptions" />
                <UiSelect v-if="editing" v-model="form.status" label="Estado" :options="[{ value: 'active', label: 'Ativo' }, { value: 'blocked', label: 'Bloqueado' }]" />
                <UiInput v-model="form.password" :label="editing ? 'Nova senha (opcional)' : 'Senha'" type="password" :required="!editing" :help="`Mínimo de ${PASSWORD_MIN} caracteres.`" :error="form.errors.password" />
            </form>
            <template #footer><UiButton variant="ghost" @click="drawer = false">Cancelar</UiButton><UiButton variant="primary" type="submit" form="user-form" :loading="form.processing">Salvar</UiButton></template>
        </UiDrawer>
    </SettingsLayout>
</template>
