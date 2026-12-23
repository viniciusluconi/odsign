<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useForm, usePage } from '@inertiajs/vue3';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiPhoneInput from '@/Components/ui/UiPhoneInput.vue';
import { normalizePhone, phoneFieldValue } from '@/lib/phone';
import UiButton from '@/Components/ui/UiButton.vue';
import UiDrawer from '@/Components/ui/UiDrawer.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiSelect from '@/Components/ui/UiSelect.vue';
import { PASSWORD_MIN } from '@/lib/validation';
import RemotePicker, { type PickItem } from './RemotePicker.vue';
import { picked, searchAccounts } from './lookups';
import type { UserRow } from './types';
import { MOVE_EFFECT } from './userActions';

/**
 * Criar/editar usuário de cliente: quem é, onde fica (conta, com a busca no servidor, e papel) e a senha. Conceder Superadmin
 * fica na página Equipe. `fixedAccount`: a conta da página (novo usuário nela, sem trocar); `defaultAccount`: a do filtro.
 */
const props = defineProps<{ user: UserRow | null; roles: Record<string, string>; fixedAccount?: PickItem | null; defaultAccount?: PickItem | null }>();
const open = defineModel<boolean>('open', { default: false });
const form = useForm({ name: '', email: '', phone: '', account_id: null as number | null, role: 'sender', status: 'active', password: '' });
const account = ref<PickItem | null>(null);
watch(account, (a) => (form.account_id = a?.id ?? null));
/** Conta trocada na edição: diz o que fica na conta de origem. */
const moving = computed(() => !!props.user?.account_id && !!form.account_id && form.account_id !== props.user.account_id);
/** Com a confirmação pelo WhatsApp obrigatória, o pré-cadastro já pede o celular (a pessoa confirma no 1º acesso). */
const phoneRequired = computed(() => !!usePage().props.platform?.phone_required);

watch(open, (v) => {
    if (!v) return;
    const u = props.user;
    account.value = (u ? picked(u.account_id, u.account) : null) ?? props.fixedAccount ?? props.defaultAccount ?? null;
    form.defaults({ name: u?.name ?? '', email: u?.email ?? '', phone: phoneFieldValue(u?.phone), account_id: account.value?.id ?? null, role: u?.role ?? 'sender', status: u?.status ?? 'active', password: '' });
    form.reset();
    form.clearErrors();
});
function submit() {
    const o = { preserveScroll: true, onSuccess: () => (open.value = false) };
    if (props.user) form.put(route('superadmin.users.update', props.user.id), o);
    else form.post(route('superadmin.users.store'), o);
}
</script>

<template>
    <UiDrawer v-model:open="open" :title="user ? 'Editar usuário' : 'Novo usuário'">
        <form id="u-form" class="space-y-6" @submit.prevent="submit">
            <UiInput id="u-name" v-model="form.name" label="Nome" required :error="form.errors.name" />
            <UiInput id="u-email" v-model="form.email" label="E-mail" type="email" required :error="form.errors.email" />
            <div>
                <UiPhoneInput
                    id="u-phone"
                    v-model="form.phone"
                    label="Celular (WhatsApp)"
                    :required="phoneRequired && !user"
                    :error="form.errors.phone"
                    :help="user?.phone && normalizePhone(form.phone) !== user.phone ? 'Trocar o número pede uma nova confirmação pelo WhatsApp.' : 'A pessoa confirma o número com um código pelo WhatsApp no primeiro acesso.'"
                />
                <UiBadge v-if="user?.phone" class="mt-1.5" :tone="user.phone_verified ? 'success' : 'warning'">{{ user.phone_verified ? 'Celular confirmado' : 'Celular não confirmado' }}</UiBadge>
            </div>
            <RemotePicker id="u-account" v-model:selected="account" variant="field" label="Conta" required search-placeholder="Nome, e-mail ou CNPJ da conta" :fetcher="searchAccounts" :disabled="!!fixedAccount && !user" :error="form.errors.account_id" />
            <UiAlert v-if="moving" tone="info">{{ MOVE_EFFECT.join(' ') }}</UiAlert>
            <UiSelect id="u-role" v-model="form.role" label="Papel na conta" :options="Object.entries(roles).map(([value, label]) => ({ value, label }))" :error="form.errors.role" />
            <UiSelect v-if="user" id="u-status" v-model="form.status" label="Situação" :options="[{ value: 'active', label: 'Ativo' }, { value: 'blocked', label: 'Bloqueado' }]" :error="form.errors.status" />
            <UiInput
                id="u-password"
                v-model="form.password"
                :label="user ? 'Nova senha (opcional)' : 'Senha'"
                type="password"
                autocomplete="new-password"
                :required="!user"
                :help="user ? `Em branco, a senha atual continua. Mínimo de ${PASSWORD_MIN} caracteres.` : `Mínimo de ${PASSWORD_MIN} caracteres. A pessoa já pode entrar com ela, sem convite.`"
                :error="form.errors.password"
            />
        </form>
        <template #footer>
            <UiButton variant="ghost" @click="open = false">Cancelar</UiButton>
            <UiButton variant="primary" type="submit" form="u-form" :loading="form.processing">{{ user ? 'Salvar' : 'Criar usuário' }}</UiButton>
        </template>
    </UiDrawer>
</template>
