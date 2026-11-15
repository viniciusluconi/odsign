<script setup lang="ts">
import { computed, watch } from 'vue';
import { useForm, usePage } from '@inertiajs/vue3';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiPhoneInput from '@/Components/ui/UiPhoneInput.vue';
import { normalizePhone } from '@/lib/phone';
import UiButton from '@/Components/ui/UiButton.vue';
import UiDrawer from '@/Components/ui/UiDrawer.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiSelect from '@/Components/ui/UiSelect.vue';
import { PASSWORD_MIN } from '@/lib/validation';
import type { Option, UserRow } from './types';

/** Criar/editar usuário de cliente: quem é, onde fica (conta e papel lado a lado) e a senha. Conceder Superadmin fica na página Equipe. */
const props = defineProps<{ user: UserRow | null; accounts: Option[]; roles: Record<string, string>; accountId?: number | null }>();
const open = defineModel<boolean>('open', { default: false });
const form = useForm({ name: '', email: '', phone: '', account_id: null as number | null, role: 'sender', status: 'active', password: '' });
/** Com a confirmação pelo WhatsApp obrigatória, o pré-cadastro já pede o celular (a pessoa confirma no 1º acesso). */
const phoneRequired = computed(() => !!usePage().props.platform?.phone_required);

watch(open, (v) => {
    if (!v) return;
    const u = props.user;
    form.defaults({ name: u?.name ?? '', email: u?.email ?? '', phone: u?.phone ?? '', account_id: u?.account_id ?? props.accountId ?? props.accounts[0]?.id ?? null, role: u?.role ?? 'sender', status: u?.status ?? 'active', password: '' });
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
        <form id="u-form" class="space-y-5" @submit.prevent="submit">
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
            <div class="grid grid-cols-1 gap-x-3 gap-y-5 sm:grid-cols-2">
                <UiSelect id="u-account" v-model="form.account_id" label="Conta" :disabled="!!accountId && !user" :options="accounts.map((a) => ({ value: a.id, label: a.name }))" :error="form.errors.account_id" />
                <UiSelect id="u-role" v-model="form.role" label="Papel na conta" :options="Object.entries(roles).map(([value, label]) => ({ value, label }))" :error="form.errors.role" />
            </div>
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
