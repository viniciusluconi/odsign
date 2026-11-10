<script setup lang="ts">
import { ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { MoreVertical } from '@lucide/vue';
import SuperadminLayout from '@/Layouts/SuperadminLayout.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiTabs from '@/Components/ui/UiTabs.vue';
import UiDrawer from '@/Components/ui/UiDrawer.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiSelect from '@/Components/ui/UiSelect.vue';
import UiSwitch from '@/Components/ui/UiSwitch.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiDropdown from '@/Components/ui/UiDropdown.vue';
import UiPagination from '@/Components/ui/UiPagination.vue';
import UiEmptyState from '@/Components/ui/UiEmptyState.vue';
import { money } from '@/lib/format';
import type { Paginated } from '@/types';

interface Pay { id: number; account: string; account_id: number; value: number; due_date: string; status: string; status_label: string; billing_type: string; description: string | null; invoice_url: string | null; asaas: boolean }
interface Sub { id: number; account: string; account_id: number; plan: string; status: string; status_label: string; value: number; discount: number; effective: number; courtesy: boolean; next_due_date: string | null; asaas: boolean }
const props = defineProps<{ tab: string; payments: Paginated<Pay>; subscriptions: Sub[]; accounts: { id: number; name: string }[]; plans: { id: number; name: string; price: string; cycle: string }[]; asaasActive: boolean; overdueDays: number; filters: { status: string | null; account: string | null } }>();
const tab = ref(props.tab);
const subDrawer = ref(false);
const payDrawer = ref(false);
const today = new Date().toISOString().slice(0, 10);
const types = [{ value: 'UNDEFINED', label: 'Cliente escolhe' }, { value: 'PIX', label: 'Pix' }, { value: 'BOLETO', label: 'Boleto' }, { value: 'CREDIT_CARD', label: 'Cartão' }];
const sub = useForm({ account_id: null as number | null, plan_id: null as number | null, discount: 0, courtesy: false, billing_type: 'UNDEFINED', next_due_date: today });
const pay = useForm({ account_id: null as number | null, value: '' as number | string, due_date: today, description: '', billing_type: 'UNDEFINED' });
const overdue = useForm({ overdue_days: props.overdueDays });
const apply = (p: Record<string, unknown>) => router.get(route('superadmin.billing.index'), { tab: tab.value, ...props.filters, ...p } as Record<string, any>, { preserveState: true, replace: true });
const tone = (s: string) => (['received', 'active'].includes(s) ? 'success' : ['overdue'].includes(s) ? 'danger' : s === 'courtesy' ? 'info' : 'neutral');
const payMenu = (p: Pay) => [
    { label: 'Abrir link de pagamento', action: () => window.open(p.invoice_url!, '_blank'), hidden: !p.invoice_url },
    { label: 'Reenviar link', action: () => router.post(route('superadmin.billing.resend', p.id), {}, { preserveScroll: true }), hidden: !p.invoice_url },
    { label: 'Marcar como paga', action: () => router.post(route('superadmin.billing.paid', p.id), {}, { preserveScroll: true }), hidden: ['received', 'canceled'].includes(p.status) },
    { label: 'Cancelar', danger: true, action: () => router.post(route('superadmin.billing.cancel', p.id), {}, { preserveScroll: true }), hidden: ['received', 'canceled'].includes(p.status) },
];
const editSub = (s?: Sub) => {
    sub.defaults({ account_id: s?.account_id ?? null, plan_id: props.plans.find((p) => p.name === s?.plan)?.id ?? null, discount: s?.discount ?? 0, courtesy: s?.courtesy ?? false, billing_type: 'UNDEFINED', next_due_date: s?.next_due_date ?? today });
    sub.reset();
    subDrawer.value = true;
};
</script>

<template>
    <Head title="Cobranças" />
    <SuperadminLayout title="Cobranças">
        <template #actions>
            <UiButton variant="secondary" @click="editSub()">Nova assinatura</UiButton>
            <UiButton variant="primary" @click="payDrawer = true">Cobrança avulsa</UiButton>
        </template>
        <UiAlert v-if="!asaasActive" tone="warning" class="mb-4">Asaas desligado: cobranças são registradas apenas localmente. Configure em Integrações para emitir Pix/boleto/cartão e receber status por webhook.</UiAlert>
        <UiTabs v-model="tab" :tabs="[{ key: 'payments', label: 'Faturas' }, { key: 'subscriptions', label: 'Assinaturas', count: subscriptions.length }, { key: 'settings', label: 'Inadimplência' }]" />
        <div v-if="tab === 'payments'" class="mt-4">
            <div class="mb-3 flex gap-3">
                <div class="w-48"><UiSelect :model-value="filters.status" placeholder="Todos os status" :options="[{ value: 'pending', label: 'Pendentes' }, { value: 'overdue', label: 'Vencidas' }, { value: 'received', label: 'Pagas' }, { value: 'canceled', label: 'Canceladas' }]" aria-label="Status" @update:model-value="(v) => apply({ status: v })" /></div>
                <div class="w-56"><UiSelect :model-value="filters.account ? Number(filters.account) : null" placeholder="Todas as contas" :options="accounts.map((a) => ({ value: a.id, label: a.name }))" aria-label="Conta" @update:model-value="(v) => apply({ account: v })" /></div>
            </div>
            <div class="rounded-lg border border-ink-100 bg-white">
                <table v-if="payments.data.length" class="ods-table">
                    <thead><tr><th>Conta</th><th>Descrição</th><th>Valor</th><th>Vencimento</th><th>Forma</th><th>Status</th><th class="w-12"></th></tr></thead>
                    <tbody>
                        <tr v-for="p in payments.data" :key="p.id">
                            <td>{{ p.account }}</td><td>{{ p.description ?? '—' }} <UiBadge v-if="p.asaas" tone="info">Asaas</UiBadge></td><td>{{ money(p.value) }}</td><td>{{ p.due_date }}</td><td>{{ types.find((t) => t.value === p.billing_type)?.label }}</td>
                            <td><UiBadge :tone="tone(p.status)">{{ p.status_label }}</UiBadge></td>
                            <td><UiDropdown :items="payMenu(p)"><button type="button" class="rounded-sm p-2 hover:bg-ink-050" aria-label="Ações da cobrança"><MoreVertical :size="20" /></button></UiDropdown></td>
                        </tr>
                    </tbody>
                </table>
                <UiEmptyState v-else title="Nenhuma cobrança" />
            </div>
            <UiPagination :meta="payments.meta" @page="(n) => apply({ page: n })" />
        </div>
        <div v-else-if="tab === 'subscriptions'" class="mt-4 rounded-lg border border-ink-100 bg-white">
            <table v-if="subscriptions.length" class="ods-table">
                <thead><tr><th>Conta</th><th>Plano</th><th>Valor</th><th>Desconto</th><th>Efetivo</th><th>Próximo venc.</th><th>Status</th><th></th></tr></thead>
                <tbody><tr v-for="s in subscriptions" :key="s.id"><td>{{ s.account }}</td><td>{{ s.plan }}</td><td>{{ money(s.value) }}</td><td>{{ money(s.discount) }}</td><td>{{ money(s.effective) }}</td><td>{{ s.next_due_date ?? '—' }}</td><td><UiBadge :tone="tone(s.status)">{{ s.status_label }}</UiBadge></td><td><UiButton size="sm" variant="ghost" @click="editSub(s)">Alterar</UiButton></td></tr></tbody>
            </table>
            <UiEmptyState v-else title="Nenhuma assinatura" />
        </div>
        <form v-else class="mt-4 max-w-lg space-y-4 rounded-lg border border-ink-100 bg-white p-6" @submit.prevent="overdue.put(route('superadmin.billing.settings'), { preserveScroll: true })">
            <p class="text-sm text-ink-700">Suspender automaticamente contas com cobrança vencida há mais de N dias. Use 0 para desligar. A conta é reativada sozinha quando o pagamento é confirmado.</p>
            <UiInput v-model.number="overdue.overdue_days" type="number" min="0" max="120" label="Dias de atraso para suspender" />
            <UiButton type="submit" variant="primary" :loading="overdue.processing">Salvar</UiButton>
        </form>

        <UiDrawer v-model:open="subDrawer" title="Assinatura da conta">
            <form id="sub-form" class="space-y-4" @submit.prevent="sub.post(route('superadmin.billing.subscribe'), { preserveScroll: true, onSuccess: () => (subDrawer = false) })">
                <UiSelect v-model="sub.account_id" label="Conta" placeholder="Selecione" :options="accounts.map((a) => ({ value: a.id, label: a.name }))" :error="sub.errors.account_id" />
                <UiSelect v-model="sub.plan_id" label="Plano" placeholder="Selecione" :options="plans.map((p) => ({ value: p.id, label: `${p.name} — ${money(p.price)}/${p.cycle === 'yearly' ? 'ano' : 'mês'}` }))" :error="sub.errors.plan_id" />
                <UiInput v-model.number="sub.discount" type="number" step="0.01" min="0" label="Desconto (R$)" />
                <UiSwitch v-model="sub.courtesy" label="Cortesia (sem cobrança)" />
                <UiSelect v-model="sub.billing_type" label="Forma de pagamento" :options="types" />
                <UiInput v-model="sub.next_due_date" type="date" label="Primeiro vencimento" :error="sub.errors.next_due_date" />
            </form>
            <template #footer><UiButton variant="ghost" @click="subDrawer = false">Cancelar</UiButton><UiButton variant="primary" type="submit" form="sub-form" :loading="sub.processing">Salvar</UiButton></template>
        </UiDrawer>
        <UiDrawer v-model:open="payDrawer" title="Cobrança avulsa">
            <form id="pay-form" class="space-y-4" @submit.prevent="pay.post(route('superadmin.billing.one-off'), { preserveScroll: true, onSuccess: () => ((payDrawer = false), pay.reset()) })">
                <UiSelect v-model="pay.account_id" label="Conta" placeholder="Selecione" :options="accounts.map((a) => ({ value: a.id, label: a.name }))" :error="pay.errors.account_id" />
                <UiInput v-model="pay.value" type="number" step="0.01" min="1" label="Valor (R$)" required :error="pay.errors.value" />
                <UiInput v-model="pay.due_date" type="date" label="Vencimento" required :error="pay.errors.due_date" />
                <UiInput v-model="pay.description" label="Descrição" required :error="pay.errors.description" />
                <UiSelect v-model="pay.billing_type" label="Forma de pagamento" :options="types" />
            </form>
            <template #footer><UiButton variant="ghost" @click="payDrawer = false">Cancelar</UiButton><UiButton variant="primary" type="submit" form="pay-form" :loading="pay.processing">Criar cobrança</UiButton></template>
        </UiDrawer>
    </SuperadminLayout>
</template>
