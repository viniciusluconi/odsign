<script setup lang="ts">
import { ref, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import UiButton from '@/Components/ui/UiButton.vue';
import UiDrawer from '@/Components/ui/UiDrawer.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiSelect from '@/Components/ui/UiSelect.vue';
import { todayISO } from '@/lib/format';
import RemotePicker, { type PickItem } from './RemotePicker.vue';
import { searchAccounts } from './lookups';

/** Cobrança avulsa (BillingService::oneOff; recusa do Asaas não cria a local). Na página da conta, a conta vem fixa. */
const props = defineProps<{ account?: PickItem | null }>();
const open = defineModel<boolean>('open', { default: false });
const TYPES = [
    { value: 'UNDEFINED', label: 'Cliente escolhe' },
    { value: 'PIX', label: 'Pix' },
    { value: 'BOLETO', label: 'Boleto' },
    { value: 'CREDIT_CARD', label: 'Cartão' },
];
const form = useForm({ account_id: null as number | null, value: '' as number | string, due_date: todayISO(), description: '', billing_type: 'UNDEFINED' });
const chosen = ref<PickItem | null>(null);
watch(chosen, (a) => (form.account_id = a?.id ?? null));
watch(open, (v) => {
    if (!v) return;
    chosen.value = props.account ?? null;
    form.defaults({ account_id: props.account?.id ?? null, value: '', due_date: todayISO(), description: '', billing_type: 'UNDEFINED' });
    form.reset();
    form.clearErrors();
});
const submit = () => form.post(route('superadmin.billing.one-off'), { preserveScroll: true, onSuccess: () => (open.value = false) });
</script>

<template>
    <UiDrawer v-model:open="open" :title="account ? `Cobrança avulsa · ${account.name}` : 'Cobrança avulsa'">
        <form id="pay-form" class="space-y-5" @submit.prevent="submit">
            <RemotePicker v-if="!account" id="pay-account" v-model:selected="chosen" variant="field" label="Conta" required search-placeholder="Nome, e-mail ou CNPJ da conta" :fetcher="searchAccounts" :error="form.errors.account_id" />
            <UiInput id="pay-description" v-model="form.description" label="Descrição" required placeholder="Ex.: Implantação e treinamento" :error="form.errors.description" />
            <div class="grid grid-cols-1 gap-x-3 gap-y-5 sm:grid-cols-2">
                <UiInput id="pay-value" v-model="form.value" type="number" step="0.01" min="1" label="Valor (R$)" required :error="form.errors.value" />
                <UiInput id="pay-due" v-model="form.due_date" type="date" label="Vencimento" required :error="form.errors.due_date" />
            </div>
            <UiSelect id="pay-type" v-model="form.billing_type" label="Forma de pagamento" :options="TYPES" :error="form.errors.billing_type" />
        </form>
        <template #footer><UiButton variant="ghost" @click="open = false">Cancelar</UiButton><UiButton variant="primary" type="submit" form="pay-form" :loading="form.processing">Criar cobrança</UiButton></template>
    </UiDrawer>
</template>
