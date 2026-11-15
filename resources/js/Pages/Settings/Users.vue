<script setup lang="ts">
import UiDataTable from '@/Components/ui/UiDataTable.vue';
import UiFilterBar from '@/Components/ui/UiFilterBar.vue';
import UiFilterMenu from '@/Components/ui/UiFilterMenu.vue';
import { computed, ref } from 'vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import UiPhoneInput from '@/Components/ui/UiPhoneInput.vue';
import { formatPhone, normalizePhone } from '@/lib/phone';
import { MoreVertical, Users as UsersIcon } from '@/icons';
import SettingsLayout from '@/Layouts/SettingsLayout.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiDrawer from '@/Components/ui/UiDrawer.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiSelect from '@/Components/ui/UiSelect.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiAvatar from '@/Components/ui/UiAvatar.vue';
import UiDropdown from '@/Components/ui/UiDropdown.vue';
import UiEmptyState from '@/Components/ui/UiEmptyState.vue';
import UiTooltip from '@/Components/ui/UiTooltip.vue';
import { formatDate } from '@/lib/format';
import { PASSWORD_MIN } from '@/lib/validation';

interface U { id: number; name: string; email: string; phone: string | null; phone_verified: boolean; avatar_url: string | null; role: string; status: string; last_login_at: string | null; deleted_at: string | null }
const props = defineProps<{ users: U[]; roles: Record<string, string>; view: string; limit: number | null }>();
const page = usePage();
const appName = computed(() => page.props.app.name);
const meId = computed(() => page.props.auth.user?.id);
const drawer = ref(false);
const editing = ref<U | null>(null);
const form = useForm({ name: '', email: '', phone: '', role: 'sender', status: 'active', password: '' });
/** Pré-cadastro: com a confirmação pelo WhatsApp obrigatória, o celular é pedido aqui e confirmado pela pessoa no 1º acesso. */
const phoneRequired = computed(() => !!page.props.platform?.phone_required);
// O próprio administrador não tira o próprio acesso nem se exclui (o servidor também recusa).
const editingSelf = computed(() => !!editing.value && editing.value.id === meId.value);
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
/** O que cada papel pode fazer (a tabela completa está em Usuários e permissões, na central de ajuda). */
const ROLE_HELP: Record<string, string> = {
    admin: 'Cuida de toda a conta: usuários, plano e cobrança, API e os envelopes de todos.',
    sender: 'Envia envelopes e vê os que enviou e os que recebeu.',
    viewer: 'Acompanha e baixa os envelopes de toda a conta, sem enviar.',
};

const deleted = computed(() => props.view === 'deleted');
// Limite do plano: conta só os usuários da lista Ativos (os excluídos não contam; os bloqueados, sim).
const atLimit = computed(() => !deleted.value && props.limit !== null && props.users.length >= props.limit);
const countLabel = computed(() => {
    const n = props.users.length;
    if (deleted.value) return n === 1 ? '1 usuário excluído' : `${n} usuários excluídos`;
    if (props.limit !== null) return `${n} de ${props.limit} ${props.limit === 1 ? 'usuário' : 'usuários'} do plano`;
    return n === 1 ? '1 usuário' : `${n} usuários`;
});
const status = (u: U) => (u.status === 'active' ? { tone: 'success' as const, label: 'Ativo' } : { tone: 'danger' as const, label: 'Bloqueado' });
function actions(u: U) {
    if (u.deleted_at) return [{ label: 'Restaurar', action: () => router.post(route('settings.users.restore', u.id)) }];
    return [
        { label: 'Editar', action: () => open(u) },
        { label: 'Excluir', danger: true, hidden: u.id === meId.value, action: () => router.delete(route('settings.users.destroy', u.id), { preserveScroll: true }) },
    ];
}
</script>

<template>
    <Head title="Usuários" />
    <SettingsLayout title="Usuários" width="max-w-5xl">
        <template #actions>
            <UiTooltip v-if="atLimit" :text="`O plano permite até ${limit} ${limit === 1 ? 'usuário' : 'usuários'}. Para adicionar mais, mude de plano em Plano e cobrança.`">
                <UiButton variant="primary" disabled>Adicionar usuário</UiButton>
            </UiTooltip>
            <UiButton v-else variant="primary" @click="open()">Adicionar usuário</UiButton>
        </template>
        <UiFilterBar class="max-w-5xl">
            <UiFilterMenu label="Exibir" :model-value="deleted ? 'deleted' : 'all'" :options="[{ value: 'all', label: 'Ativos' }, { value: 'deleted', label: 'Excluídos' }]" @update:model-value="(v) => router.get(route('settings.users'), { view: v })" />
            <span class="ml-auto text-sm text-ink-700" :class="{ 'font-medium text-warning-600': atLimit }">{{ countLabel }}</span>
        </UiFilterBar>
        <UiDataTable class="max-w-5xl">
            <UiEmptyState v-if="!users.length" :title="deleted ? 'Nenhum usuário excluído' : 'Nenhum usuário'" :description="deleted ? 'Quem você excluir aparece aqui e pode ser restaurado.' : 'Adicione as pessoas da sua equipe que vão usar a conta.'">
                <template #icon><UsersIcon :size="28" /></template>
            </UiEmptyState>
            <table v-else class="ods-table">
                <thead>
                    <tr>
                        <th>Nome</th>
                        <th class="hidden md:table-cell">Papel</th>
                        <th class="hidden sm:table-cell">Estado</th>
                        <th class="hidden lg:table-cell">Último acesso</th>
                        <th class="w-12"><span class="sr-only">Ações</span></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="u in users" :key="u.id">
                        <td class="w-full max-w-0">
                            <div class="flex items-center gap-3">
                                <UiAvatar :name="u.name" :src="u.avatar_url" :color-index="u.id" size="md" />
                                <div class="min-w-0">
                                    <p class="truncate">{{ u.name }}<span v-if="u.id === meId" class="text-ink-700"> (você)</span></p>
                                    <p class="truncate text-xs text-ink-700">
                                        {{ u.email }}<template v-if="u.phone"> · <span class="tabular-nums">{{ formatPhone(u.phone) }}</span><span v-if="!u.phone_verified" class="text-warning-600"> (não confirmado)</span></template>
                                    </p>
                                    <!-- Celular: papel e estado abaixo do nome (as colunas ficam escondidas). -->
                                    <p class="mt-1 flex flex-wrap items-center gap-1.5 text-xs text-ink-700 md:hidden">
                                        {{ roles[u.role] }}<UiBadge class="sm:hidden" :tone="status(u).tone">{{ status(u).label }}</UiBadge>
                                    </p>
                                </div>
                            </div>
                        </td>
                        <td class="hidden md:table-cell">{{ roles[u.role] }}</td>
                        <td class="hidden sm:table-cell"><UiBadge :tone="status(u).tone">{{ status(u).label }}</UiBadge></td>
                        <td class="hidden whitespace-nowrap lg:table-cell" :class="{ 'text-ink-700': !u.last_login_at }">{{ u.last_login_at ? formatDate(u.last_login_at) : 'Nunca entrou' }}</td>
                        <td>
                            <UiDropdown :items="actions(u)">
                                <button type="button" class="rounded-sm p-2 hover:bg-ink-050" :aria-label="`Ações para ${u.name}`"><MoreVertical :size="24" /></button>
                            </UiDropdown>
                        </td>
                    </tr>
                </tbody>
            </table>
        </UiDataTable>
        <UiDrawer v-model:open="drawer" :title="editing ? 'Editar usuário' : 'Adicionar usuário'">
            <form id="user-form" class="space-y-4" @submit.prevent="submit">
                <UiInput id="user-name" v-model="form.name" label="Nome" required :error="form.errors.name" />
                <UiInput id="user-email" v-model="form.email" label="E-mail" type="email" required help="É o login da pessoa." :error="form.errors.email" />
                <UiPhoneInput
                    id="user-phone"
                    v-model="form.phone"
                    label="Celular (WhatsApp)"
                    :required="phoneRequired && !editing"
                    :error="form.errors.phone"
                    :help="editing && editing.phone && normalizePhone(form.phone) !== editing.phone ? 'Trocar o número pede uma nova confirmação pelo WhatsApp.' : 'A pessoa confirma o número com um código pelo WhatsApp no primeiro acesso.'"
                />
                <UiSelect
                    id="user-role"
                    v-model="form.role"
                    label="Papel"
                    :options="roleOptions"
                    :disabled="editingSelf"
                    :help="editingSelf ? 'Você não pode tirar o seu próprio acesso de administrador.' : ROLE_HELP[form.role]"
                    :error="form.errors.role"
                />
                <UiSelect v-if="editing && !editingSelf" id="user-status" v-model="form.status" label="Estado" :options="[{ value: 'active', label: 'Ativo' }, { value: 'blocked', label: 'Bloqueado' }]" help="Bloqueado não entra, mas os envelopes dele continuam na conta." />
                <UiInput id="user-password" v-model="form.password" :label="editing ? 'Nova senha (opcional)' : 'Senha'" type="password" autocomplete="new-password" :required="!editing" :help="editing ? `Vazio, a senha não muda. Mínimo de ${PASSWORD_MIN} caracteres.` : `Mínimo de ${PASSWORD_MIN} caracteres.`" :error="form.errors.password" />
                <p v-if="!editing" class="text-xs text-ink-700">O {{ appName }} não envia convite: passe o e-mail e a senha à pessoa por um canal seguro.</p>
            </form>
            <template #footer><UiButton variant="ghost" @click="drawer = false">Cancelar</UiButton><UiButton variant="primary" type="submit" form="user-form" :loading="form.processing">Salvar</UiButton></template>
        </UiDrawer>
    </SettingsLayout>
</template>
