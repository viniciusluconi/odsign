<script setup lang="ts">
import UiDataTable from '@/Components/ui/UiDataTable.vue';
import UiDateCell from '@/Components/ui/UiDateCell.vue';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import UiPhoneInput from '@/Components/ui/UiPhoneInput.vue';
import { formatPhone, normalizePhone, phoneFieldValue } from '@/lib/phone';
import { Users as UsersIcon } from '@/icons';
import SettingsLayout from '@/Layouts/SettingsLayout.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiDrawer from '@/Components/ui/UiDrawer.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiSelect from '@/Components/ui/UiSelect.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiAvatar from '@/Components/ui/UiAvatar.vue';
import UiRowMenu from '@/Components/ui/UiRowMenu.vue';
import UiEmptyState from '@/Components/ui/UiEmptyState.vue';
import UiTooltip from '@/Components/ui/UiTooltip.vue';
import UiInfoTip from '@/Components/ui/UiInfoTip.vue';
import UiFilterBar from '@/Components/ui/UiFilterBar.vue';
import UiSearchInput from '@/Components/ui/UiSearchInput.vue';
import { formatDateTime } from '@/lib/format';
import { useConfirm } from '@/composables/useConfirm';
import ConfirmDialog from '@/Components/ConfirmDialog.vue';
import type { Paginated } from '@/types';

/**
 * Usuários da conta. Convidar pede só nome, e-mail e papel: a pessoa recebe por e-mail o convite com o link para criar a
 * própria senha (vale por `linkDays` dias e uma vez só). Ninguém define a senha de outra pessoa: na edição, o
 * administrador envia o link para criar uma nova (ou reenvia o convite, para quem ainda não entrou). O e-mail de login e o
 * celular da própria pessoa trocam em Meu perfil, e o e-mail de outra só muda quando ela confirma pelo link. Excluir é
 * definitivo (com confirmação): os envelopes, modelos e pastas da pessoa passam para quem exclui. A pesquisa só aparece
 * quando a equipe passa de uma página.
 */
interface U {
    id: number;
    name: string;
    email: string;
    phone: string | null;
    phone_verified: boolean;
    avatar_url: string | null;
    role: string;
    status: string;
    last_login_at: string | null;
    /** Último convite enviado e a situação dele (só para quem ainda não entrou). */
    invited_at: string | null;
    invite: 'sent' | 'expired' | null;
}
const props = defineProps<{ users: Paginated<U>; total: number; filters: { q: string }; roles: Record<string, string>; limit: number | null; linkDays: number }>();
const page = usePage();
const q = ref(props.filters.q);
const apply = (p: Record<string, unknown>) => router.get(route('settings.users'), { ...props.filters, ...p } as Record<string, any>, { preserveState: true, replace: true });
let typing: ReturnType<typeof setTimeout> | undefined;
watch(q, (v) => {
    clearTimeout(typing);
    typing = setTimeout(() => apply({ q: v }), 350);
});
onBeforeUnmount(() => clearTimeout(typing));
const appName = computed(() => page.props.app.name);
const meId = computed(() => page.props.auth.user?.id);
const drawer = ref(false);
const editing = ref<U | null>(null);
const form = useForm({ name: '', email: '', phone: '', role: 'sender', status: 'active' });
// O próprio administrador não tira o próprio acesso nem se exclui (o servidor também recusa).
const editingSelf = computed(() => !!editing.value && editing.value.id === meId.value);
// O e-mail de login e o celular são da própria pessoa: os seus trocam em Meu perfil, e nenhum troca no "acessar como".
const contactLock = computed(() => {
    if (!editing.value) return null;
    if (page.props.auth.impersonating) return 'É da própria pessoa: não dá para alterar no “acessar como”.';
    return editingSelf.value ? 'Para trocar, use Meu perfil.' : null;
});
const emailHelp = computed(() => {
    const u = editing.value;
    if (!u) return 'É o login da pessoa. O convite vai para este e-mail.';
    if (contactLock.value) return contactLock.value;
    if (form.email.trim().toLowerCase() !== u.email && !neverIn(u)) return 'A pessoa recebe um link neste e-mail. O login só muda quando ela confirmar.';
    return 'É o login da pessoa.';
});
const phoneHelp = computed(() => {
    const u = editing.value;
    if (contactLock.value) return contactLock.value;
    return u?.phone && normalizePhone(form.phone) !== u.phone ? 'Trocar o número pede uma nova confirmação pelo WhatsApp.' : 'A pessoa confirma o número com um código pelo WhatsApp.';
});
function open(u?: U) {
    editing.value = u ?? null;
    form.defaults({ name: u?.name ?? '', email: u?.email ?? '', phone: phoneFieldValue(u?.phone), role: u?.role ?? 'sender', status: u?.status ?? 'active' });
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

// ---------------------------------------------------------------- link para criar a senha
/** Quem nunca entrou recebe o convite (de novo); quem já entrou, o link para criar uma nova senha. */
const neverIn = (u: U) => !u.last_login_at;
const linkLabel = (u: U) => (neverIn(u) ? (u.invited_at ? 'Reenviar convite' : 'Enviar convite') : 'Enviar link para criar nova senha');
const sending = ref<number | null>(null);
function sendLink(u: U) {
    router.post(route('settings.users.password-link', u.id), {}, { preserveScroll: true, preserveState: true, onStart: () => (sending.value = u.id), onFinish: () => (sending.value = null) });
}
const passwordHelp = computed(() => {
    const u = editing.value;
    if (!u) return '';
    if (u.status !== 'active') return 'Usuário bloqueado não recebe o link. Desbloqueie antes de enviar.';
    if (neverIn(u)) return `A pessoa ainda não entrou. O convite leva o link para ela criar a própria senha (vale por ${props.linkDays} dias).`;
    return `Só a pessoa conhece a senha. Ela recebe por e-mail um link para criar uma nova (vale por ${props.linkDays} dias); a atual continua valendo até lá.`;
});

// Limite do plano: conta todos os usuários da conta (os bloqueados também).
const atLimit = computed(() => props.limit !== null && props.total >= props.limit);
const countLabel = computed(() => {
    const n = props.total.toLocaleString('pt-BR');
    if (props.limit !== null) return `${n} de ${props.limit.toLocaleString('pt-BR')} ${props.limit === 1 ? 'usuário' : 'usuários'} do plano`;
    return props.total === 1 ? '1 usuário' : `${n} usuários`;
});
/** Situação: bloqueado; convite enviado ou vencido (quem ainda não entrou); ativo. */
function status(u: U): { tone: 'success' | 'danger' | 'warning' | 'accent'; label: string; tip: string | null } {
    if (u.status !== 'active') return { tone: 'danger', label: 'Bloqueado', tip: null };
    const sent = u.invited_at ? `Enviado em ${formatDateTime(u.invited_at)}.` : '';
    if (u.invite === 'sent') return { tone: 'accent', label: 'Convite enviado', tip: `${sent} O link vale por ${props.linkDays} dias.` };
    if (u.invite === 'expired') return { tone: 'warning', label: 'Convite vencido', tip: `${sent} O link venceu: reenvie o convite pelo menu de ações.` };
    return { tone: 'success', label: 'Ativo', tip: null };
}
/** Excluir é definitivo (sem Lixeira nem Desfazer): confirma, dizendo para onde vão os envelopes da pessoa. */
const { request: confirmRequest, ask } = useConfirm();
function remove(u: U) {
    ask({
        title: `Excluir ${u.name}?`,
        details: [{ label: 'Usuário', value: u.name }, { label: 'E-mail', value: u.email }],
        body: [`${u.name} sai de vez da conta e não entra mais. Os envelopes, modelos e pastas de ${u.name} passam para você.`, 'Não dá para desfazer.'],
        confirm: 'Excluir',
        danger: true,
        run: (close) => router.delete(route('settings.users.destroy', u.id), { preserveScroll: true, onFinish: close }),
    });
}
function actions(u: U) {
    return [
        { label: 'Editar', action: () => open(u) },
        { label: linkLabel(u), hidden: !neverIn(u) || u.status !== 'active', action: () => sendLink(u) },
        { label: 'Excluir', danger: true, hidden: u.id === meId.value, action: () => remove(u) },
    ];
}
</script>

<template>
    <Head title="Usuários" />
    <SettingsLayout title="Usuários">
        <template #actions>
            <UiTooltip v-if="atLimit" :text="`O plano permite até ${limit} ${limit === 1 ? 'usuário' : 'usuários'}. Para convidar mais, mude de plano em Plano e cobrança.`">
                <UiButton variant="primary" disabled>Convidar usuário</UiButton>
            </UiTooltip>
            <UiButton v-else variant="primary" @click="open()">Convidar usuário</UiButton>
        </template>
        <!-- Quantos usuários a conta tem e quantos o plano permite. -->
        <template #description><span :class="{ 'text-warning-600': atLimit }">{{ countLabel }}</span></template>
        <UiFilterBar v-if="filters.q || total > users.meta.per_page!"><UiSearchInput v-model="q" caption="Pesquisa" placeholder="Pesquisar usuários" /></UiFilterBar>
        <UiDataTable :meta="total > users.meta.per_page! ? users.meta : null" @page="(n) => apply({ page: n })">
            <UiEmptyState v-if="!users.data.length" title="Nenhum usuário encontrado" description="Tente outro nome, e-mail ou celular.">
                <template #icon><UsersIcon :size="48" /></template>
                <UiButton variant="secondary" @click="q = ''">Limpar pesquisa</UiButton>
            </UiEmptyState>
            <table v-else class="ods-table">
                <thead>
                    <tr>
                        <th>Nome</th>
                        <th class="hidden md:table-cell">Papel</th>
                        <th class="hidden sm:table-cell">Situação</th>
                        <th class="hidden lg:table-cell">Último acesso</th>
                        <th class="w-12"><span class="sr-only">Ações</span></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="u in users.data" :key="u.id">
                        <td class="w-full max-w-0">
                            <div class="flex items-center gap-3">
                                <UiAvatar :name="u.name" :src="u.avatar_url" :color-index="u.id" size="md" />
                                <div class="min-w-0">
                                    <p class="truncate">{{ u.name }}<span v-if="u.id === meId" class="text-on-surface-variant"> (você)</span></p>
                                    <p class="truncate text-xs text-on-surface-variant">
                                        {{ u.email }}<template v-if="u.phone"> · {{ formatPhone(u.phone) }}<span v-if="!u.phone_verified" class="text-warning-600"> (não confirmado)</span></template>
                                    </p>
                                    <!-- Celular: papel e situação abaixo do nome (as colunas ficam escondidas). -->
                                    <p class="mt-1 flex flex-wrap items-center gap-1.5 text-xs text-on-surface-variant md:hidden">
                                        {{ roles[u.role] }}
                                        <span class="inline-flex items-center gap-1 sm:hidden"><UiBadge :tone="status(u).tone">{{ status(u).label }}</UiBadge><UiInfoTip v-if="status(u).tip" :label="`Sobre a situação de ${u.name}`" :text="status(u).tip!" /></span>
                                    </p>
                                </div>
                            </div>
                        </td>
                        <td class="hidden md:table-cell">{{ roles[u.role] }}</td>
                        <!-- A dica da situação no ⓘ ao lado (foco e leitor de tela); antes ficava no selo, só com o mouse. -->
                        <td class="hidden whitespace-nowrap sm:table-cell">
                            <span class="inline-flex items-center gap-1"><UiBadge :tone="status(u).tone">{{ status(u).label }}</UiBadge><UiInfoTip v-if="status(u).tip" :label="`Sobre a situação de ${u.name}`" :text="status(u).tip!" /></span>
                        </td>
                        <td class="hidden whitespace-nowrap lg:table-cell"><UiDateCell v-if="u.last_login_at" :value="u.last_login_at" /><span v-else class="text-on-surface-variant">Nunca entrou</span></td>
                        <td>
                            <UiRowMenu :items="actions(u)" :label="`Ações para ${u.name}`" />
                        </td>
                    </tr>
                </tbody>
            </table>
        </UiDataTable>
        <UiDrawer v-model:open="drawer" :title="editing ? 'Editar usuário' : 'Convidar usuário'">
            <form id="user-form" class="space-y-6" @submit.prevent="submit">
                <UiInput id="user-name" v-model="form.name" label="Nome" required :error="form.errors.name" />
                <UiInput id="user-email" v-model="form.email" label="E-mail" type="email" required :readonly="!!contactLock" :help="emailHelp" :error="form.errors.email" />
                <UiPhoneInput v-if="editing" id="user-phone" v-model="form.phone" label="Celular (WhatsApp)" :readonly="!!contactLock" :error="form.errors.phone" :help="phoneHelp" />
                <UiSelect
                    id="user-role"
                    v-model="form.role"
                    label="Papel"
                    :options="roleOptions"
                    :disabled="editingSelf"
                    :help="editingSelf ? 'Você não pode tirar o seu próprio acesso de administrador.' : ROLE_HELP[form.role]"
                    :error="form.errors.role"
                />
                <UiSelect v-if="editing && !editingSelf" id="user-status" v-model="form.status" label="Situação" :options="[{ value: 'active', label: 'Ativo' }, { value: 'blocked', label: 'Bloqueado' }]" help="Bloqueado não entra, mas os envelopes dele continuam na conta." />
                <p v-if="!editing" class="text-xs text-on-surface-variant">O {{ appName }} envia um convite para o e-mail da pessoa, com um link para ela criar a própria senha. O link vale por {{ linkDays }} dias.</p>
                <!-- A senha é só da pessoa: no lugar de digitá-la, o link para criar uma nova (ou o convite de novo). -->
                <div v-if="editing" class="border-t border-outline-variant pt-4">
                    <p class="text-sm font-medium text-on-surface">Senha</p>
                    <p class="mt-1 text-xs text-on-surface-variant">{{ passwordHelp }}</p>
                    <UiButton v-if="editing.status === 'active'" size="sm" class="mt-3" :loading="sending === editing.id" @click="sendLink(editing)">{{ linkLabel(editing) }}</UiButton>
                </div>
            </form>
            <template #footer>
                <UiButton variant="ghost" @click="drawer = false">Cancelar</UiButton>
                <UiButton variant="primary" type="submit" form="user-form" :loading="form.processing">{{ editing ? 'Salvar' : 'Enviar convite' }}</UiButton>
            </template>
        </UiDrawer>
        <ConfirmDialog v-model:request="confirmRequest" />
    </SettingsLayout>
</template>
