<script setup lang="ts">
import { computed, watch } from 'vue';
import { useForm, usePage } from '@inertiajs/vue3';
import UiPhoneInput from '@/Components/ui/UiPhoneInput.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiDrawer from '@/Components/ui/UiDrawer.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiSelect from '@/Components/ui/UiSelect.vue';
import { PASSWORD_MIN } from '@/lib/validation';
import type { Option } from './types';

interface Editable {
    id: number;
    name: string;
    document: string | null;
    email: string | null;
    plan_id: number | null;
    custom_limits: Record<string, number | null>;
}
const props = defineProps<{ account: Editable | null; plans: Option[] }>();
const open = defineModel<boolean>('open', { default: false });
const form = useForm({ name: '', document: '', email: '', plan_id: null as number | null, custom_limits: { max_users: null as number | null, max_envelopes_month: null as number | null, max_whatsapp_month: null as number | null, max_sms_month: null as number | null }, admin_name: '', admin_email: '', admin_phone: '', admin_password: '' });
const phoneRequired = computed(() => !!usePage().props.platform?.phone_required);

watch(open, (v) => {
    if (!v) return;
    const a = props.account;
    form.defaults({
        name: a?.name ?? '', document: a?.document ?? '', email: a?.email ?? '', plan_id: a?.plan_id ?? null,
        custom_limits: { max_users: a?.custom_limits?.max_users ?? null, max_envelopes_month: a?.custom_limits?.max_envelopes_month ?? null, max_whatsapp_month: a?.custom_limits?.max_whatsapp_month ?? null, max_sms_month: a?.custom_limits?.max_sms_month ?? null },
        admin_name: '', admin_email: '', admin_phone: '', admin_password: '',
    });
    form.reset();
    form.clearErrors();
});
function submit() {
    const o = { preserveScroll: true, onSuccess: () => (open.value = false) };
    if (props.account) form.put(route('superadmin.accounts.update', props.account.id), o);
    else form.post(route('superadmin.accounts.store'), o);
}
</script>

<template>
    <UiDrawer v-model:open="open" :title="account ? 'Editar conta' : 'Nova conta'">
        <form id="acc-form" class="space-y-4" @submit.prevent="submit">
            <UiInput v-model="form.name" label="Nome" required :error="form.errors.name" />
            <div class="grid grid-cols-2 gap-3"><UiInput v-model="form.document" label="CPF/CNPJ" :error="form.errors.document" /><UiInput v-model="form.email" label="E-mail de cobrança" type="email" :error="form.errors.email" /></div>
            <UiSelect v-model="form.plan_id" label="Plano" placeholder="Sem plano" :options="plans.map((p) => ({ value: p.id, label: p.name }))" />
            <fieldset>
                <legend class="ods-label">Limites personalizados (vazio = do plano)</legend>
                <div class="grid grid-cols-2 gap-2 sm:grid-cols-4"><UiInput v-model.number="form.custom_limits.max_users" type="number" min="0" label="Usuários" size="sm" /><UiInput v-model.number="form.custom_limits.max_envelopes_month" type="number" min="0" label="Envelopes/mês" size="sm" /><UiInput v-model.number="form.custom_limits.max_whatsapp_month" type="number" min="0" label="WhatsApp/mês" size="sm" :error="form.errors['custom_limits.max_whatsapp_month']" /><UiInput v-model.number="form.custom_limits.max_sms_month" type="number" min="0" label="SMS/mês" size="sm" :error="form.errors['custom_limits.max_sms_month']" /></div>
            </fieldset>
            <fieldset v-if="!account" class="space-y-3 border-t border-ink-100 pt-4">
                <legend class="ods-label">Administrador da conta (opcional)</legend>
                <UiInput v-model="form.admin_name" label="Nome" />
                <UiInput v-model="form.admin_email" label="E-mail" type="email" :error="form.errors.admin_email" />
                <UiPhoneInput v-model="form.admin_phone" label="Celular (WhatsApp)" :required="phoneRequired && !!form.admin_email" :error="form.errors.admin_phone" help="Confirmado pela própria pessoa no primeiro acesso." />
                <UiInput v-model="form.admin_password" label="Senha" type="password" :help="`Mínimo de ${PASSWORD_MIN} caracteres.`" :error="form.errors.admin_password" />
            </fieldset>
        </form>
        <template #footer><UiButton variant="ghost" @click="open = false">Cancelar</UiButton><UiButton variant="primary" type="submit" form="acc-form" :loading="form.processing">Salvar</UiButton></template>
    </UiDrawer>
</template>
