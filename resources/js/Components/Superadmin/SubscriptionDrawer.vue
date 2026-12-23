<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import UiButton from '@/Components/ui/UiButton.vue';
import UiDrawer from '@/Components/ui/UiDrawer.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiDateInput from '@/Components/ui/UiDateInput.vue';
import UiSelect from '@/Components/ui/UiSelect.vue';
import UiSwitch from '@/Components/ui/UiSwitch.vue';
import { money, todayISO } from '@/lib/format';
import RemotePicker, { type PickItem } from './RemotePicker.vue';
import { searchAccounts } from './lookups';
import { BILLING_TYPES } from './paymentActions';

export interface PlanOption { id: number; name: string; price: string | number; discount_pct: number; cycle: string }
/** Valores de partida (a assinatura em vigor, ao trocar). `discount` null: nenhum combinado ainda, vale o do plano. */
export interface SubscriptionDraft { plan_id: number | null; discount: number | null; courtesy: boolean; billing_type: string | null; next_due_date: string | null }

/**
 * Assinatura da conta (BillingService::subscribe: troca a em vigor, aqui e no Asaas; recusada ou sem resposta, nada muda na
 * conta). Em Cobranças a conta é escolhida com a busca no servidor; na página da conta ela vem fixa (`account`).
 * `courtesy`: abre já como cortesia (Dar cortesia).
 */
const props = defineProps<{ plans: PlanOption[]; account?: PickItem | null; draft?: SubscriptionDraft | null; courtesy?: boolean; title?: string }>();
const open = defineModel<boolean>('open', { default: false });
const TYPES = BILLING_TYPES;
const form = useForm({ account_id: null as number | null, plan_id: null as number | null, discount: 0, courtesy: false, billing_type: 'UNDEFINED', next_due_date: todayISO() });
const chosen = ref<PickItem | null>(null);
watch(chosen, (a) => (form.account_id = a?.id ?? null));
const planOf = (id: unknown) => props.plans.find((p) => p.id === id);
/** Desconto do plano em reais, como no servidor (Plan::discountAmount). */
const planDiscount = (id: unknown) => Math.round(Number(planOf(id)?.price ?? 0) * (planOf(id)?.discount_pct ?? 0)) / 100;
watch(open, (v) => {
    if (!v) return;
    const d = props.draft;
    chosen.value = props.account ?? null;
    // Plano pelo id (nomes de plano podem se repetir); fora de venda, fica para escolher.
    const plan_id = planOf(d?.plan_id)?.id ?? null;
    form.defaults({
        account_id: props.account?.id ?? null,
        plan_id,
        discount: d?.discount ?? planDiscount(plan_id),
        courtesy: props.courtesy || (d?.courtesy ?? false),
        billing_type: TYPES.find((t) => t.value === d?.billing_type)?.value ?? 'UNDEFINED',
        next_due_date: d?.next_due_date && d.next_due_date >= todayISO() ? d.next_due_date : todayISO(),
    });
    form.reset();
    form.clearErrors();
});
/** Escolher o plano já traz o desconto dele; dá para mudar. */
function planChosen(id: unknown) {
    if (planOf(id)) form.discount = planDiscount(id);
}
/** Diz que o valor veio do plano só quando é mesmo o dele. */
const discountHelp = computed(() => {
    const pct = planOf(form.plan_id)?.discount_pct;
    if (!pct) return 'Por ciclo, sobre o preço do plano.';
    const own = planDiscount(form.plan_id);
    return Number(form.discount) === own ? `Preenchido com o desconto do plano (${pct}%).` : `Por ciclo, sobre o preço do plano. O desconto do plano é de ${money(own)} (${pct}%).`;
});
const submit = () => form.post(route('superadmin.billing.subscribe'), { preserveScroll: true, onSuccess: () => (open.value = false) });
</script>

<template>
    <UiDrawer v-model:open="open" :title="title ?? (account ? `Assinatura · ${account.name}` : 'Nova assinatura')">
        <form id="sub-form" class="space-y-6" @submit.prevent="submit">
            <RemotePicker v-if="!account" id="sub-account" v-model:selected="chosen" variant="field" label="Conta" required search-placeholder="Nome, e-mail ou CNPJ da conta" :fetcher="searchAccounts" :error="form.errors.account_id" />
            <UiSelect
                id="sub-plan"
                v-model="form.plan_id"
                label="Plano"
                placeholder="Selecione"
                :options="plans.map((p) => ({ value: p.id, label: `${p.name} — ${money(p.price)}/${p.cycle === 'yearly' ? 'ano' : 'mês'}${p.discount_pct ? ` (${p.discount_pct}% de desconto)` : ''}` }))"
                :error="form.errors.plan_id"
                @update:model-value="planChosen"
            />
            <UiSwitch v-model="form.courtesy" label="Cortesia" description="A conta usa o plano sem pagar: nenhuma cobrança é gerada." />
            <div class="sm:w-1/2 sm:pr-1.5">
                <UiInput id="sub-discount" v-model.number="form.discount" type="number" step="0.01" min="0" label="Desconto (R$)" :help="discountHelp" :error="form.errors.discount" />
            </div>
            <div class="grid grid-cols-1 gap-x-4 gap-y-6 sm:grid-cols-2">
                <UiSelect id="sub-type" v-model="form.billing_type" label="Forma de pagamento" :options="TYPES" :error="form.errors.billing_type" />
                <UiDateInput id="sub-due" v-model="form.next_due_date" label="Primeiro vencimento" :error="form.errors.next_due_date" />
            </div>
            <p class="ods-help">A assinatura em vigor da conta é trocada por esta, aqui e no Asaas. Se o Asaas recusar ou não responder, nada muda na conta.</p>
        </form>
        <template #footer><UiButton variant="ghost" @click="open = false">Cancelar</UiButton><UiButton variant="primary" type="submit" form="sub-form" :loading="form.processing">Salvar assinatura</UiButton></template>
    </UiDrawer>
</template>
