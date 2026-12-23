<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { Download, Plus, Users } from '@/icons';
import SuperadminLayout from '@/Layouts/SuperadminLayout.vue';
import PageTabs from '@/Components/ui/UiPageTabs.vue';
import { planTabs } from '@/Components/Superadmin/planTabs';
import StatCard from '@/Components/StatCard.vue';
import StatGrid from '@/Components/Superadmin/StatGrid.vue';
import UiAvatar from '@/Components/ui/UiAvatar.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCopyField from '@/Components/ui/UiCopyField.vue';
import UiDataTable from '@/Components/ui/UiDataTable.vue';
import UiDrawer from '@/Components/ui/UiDrawer.vue';
import UiEmptyState from '@/Components/ui/UiEmptyState.vue';
import UiFilterBar from '@/Components/ui/UiFilterBar.vue';
import UiFilterMenu from '@/Components/ui/UiFilterMenu.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiRowMenu from '@/Components/ui/UiRowMenu.vue';
import UiSelect from '@/Components/ui/UiSelect.vue';
import UiTextarea from '@/Components/ui/UiTextarea.vue';
import { money } from '@/lib/format';
import { phoneFieldValue } from '@/lib/phone';
import { useConfirm } from '@/composables/useConfirm';
import ConfirmDialog from '@/Components/ConfirmDialog.vue';

/**
 * Parceiros (Superadmin › Planos › Parceiros): quem indica clientes pelo link odsign.com.br/?parceiro=CODIGO. A conta
 * nasce ligada ao parceiro, com o cupom dele; a comissão do mês é o percentual sobre os pagamentos confirmados dessas
 * contas, e o CSV vai para o pagamento, que é manual.
 */
interface Report {
    accounts: number;
    paying: number;
    payments: number;
    revenue: number;
    commission: number;
}
interface Partner {
    id: number;
    name: string;
    document: string | null;
    email: string | null;
    phone: string | null;
    code: string;
    coupon_id: number | null;
    coupon: string | null;
    commission_pct: number;
    status: 'active' | 'inactive';
    notes: string | null;
    link: string;
    report: Report | null;
}
const props = defineProps<{
    month: string;
    months: string[];
    partners: Partner[];
    coupons: { value: number; label: string }[];
    totals: { revenue: number; commission: number; accounts: number };
}>();

const monthLabel = (m: string) => {
    const [y, mo] = m.split('-').map(Number);
    return new Date(y, mo - 1, 1).toLocaleDateString('pt-BR', { month: 'long', year: 'numeric' });
};
const monthOptions = computed(() => props.months.map((m) => ({ value: m, label: monthLabel(m) })));
const pickMonth = (m: string) => router.get(route('superadmin.partners.index'), { mes: m }, { preserveState: true, preserveScroll: true, replace: true });

const open = ref(false);
const editing = ref<Partner | null>(null);
const form = useForm({ name: '', document: '', email: '', phone: '', code: '', coupon_id: null as number | null, commission_pct: '' as string | number, status: 'active', notes: '' });
function edit(p?: Partner) {
    editing.value = p ?? null;
    form.clearErrors();
    Object.assign(form, p ? { name: p.name, document: p.document ?? '', email: p.email ?? '', phone: phoneFieldValue(p.phone), code: p.code, coupon_id: p.coupon_id, commission_pct: p.commission_pct, status: p.status, notes: p.notes ?? '' } : { name: '', document: '', email: '', phone: '', code: '', coupon_id: null, commission_pct: '', status: 'active', notes: '' });
    open.value = true;
}
function save() {
    const done = { preserveScroll: true, onSuccess: () => (open.value = false) };
    if (editing.value) form.put(route('superadmin.partners.update', editing.value.id), done);
    else form.post(route('superadmin.partners.store'), done);
}
/** Excluir é definitivo: confirma antes. As contas indicadas continuam, sem o vínculo com o parceiro. */
const { request: confirmRequest, ask } = useConfirm();
function remove(p: Partner) {
    ask({
        title: `Excluir ${p.name}?`,
        details: [{ label: 'Parceiro', value: p.name }, { label: 'Código', value: p.code }],
        body: ['O parceiro sai de vez e o link de indicação deixa de valer. As contas indicadas continuam, sem o vínculo com ele (e fora da comissão).', 'Não dá para desfazer.'],
        confirm: 'Excluir',
        danger: true,
        run: (close) => router.delete(route('superadmin.partners.destroy', p.id), { preserveScroll: true, onFinish: close }),
    });
}
const menu = (p: Partner) => [
    { label: 'Editar', action: () => edit(p) },
    { label: 'Excluir', danger: true, action: () => remove(p) },
];
</script>

<template>
    <Head title="Planos · Parceiros" />
    <SuperadminLayout title="Planos">
        <template #actions><UiButton variant="primary" @click="edit()"><Plus :size="18" />Novo parceiro</UiButton></template>

        <PageTabs model-value="partners" :tabs="planTabs()" label="Planos" />

        <StatGrid :columns="3">
            <StatCard label="Contas indicadas" :value="totals.accounts" detail="por todos os parceiros" />
            <StatCard label="Receita no mês" :value="money(totals.revenue)" :detail="`pagamentos confirmados em ${monthLabel(month)}`" />
            <StatCard label="Comissão do mês" :value="money(totals.commission)" detail="pagamento manual" />
        </StatGrid>

        <UiFilterBar>
            <UiFilterMenu label="Mês" :default-value="month" :model-value="month" :options="monthOptions" @update:model-value="(v) => pickMonth(String(v))" />
            <div class="ods-filter-actions">
                <UiButton :href="route('superadmin.partners.export', { mes: month })" external><Download :size="18" />Comissão em CSV</UiButton>
            </div>
        </UiFilterBar>

        <UiDataTable>
            <table v-if="partners.length" class="ods-table">
                <thead>
                    <tr>
                        <th class="w-full max-w-0">Parceiro</th>
                        <th class="hidden md:table-cell">Cupom</th>
                        <th class="hidden text-right xl:table-cell">Comissão</th>
                        <th class="hidden text-right md:table-cell">Contas</th>
                        <th class="hidden text-right xl:table-cell">Receita no mês</th>
                        <th class="text-right">Comissão no mês</th>
                        <th class="w-12"><span class="sr-only">Ações</span></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="p in partners" :key="p.id">
                        <td class="w-full max-w-0">
                            <div class="flex items-center gap-3">
                                <UiAvatar :name="p.name" :color-index="p.id" size="md" />
                                <div class="min-w-0">
                                    <p class="flex min-w-0 items-center gap-2">
                                        <button type="button" class="ods-row-link truncate text-left font-medium" @click="edit(p)">{{ p.name }}</button>
                                        <UiBadge v-if="p.status !== 'active'" tone="neutral">Inativo</UiBadge>
                                    </p>
                                    <p class="truncate text-xs text-on-surface-variant">{{ p.code }}<span class="md:hidden"> · {{ p.report?.accounts ?? 0 }} {{ (p.report?.accounts ?? 0) === 1 ? 'conta' : 'contas' }}</span></p>
                                </div>
                            </div>
                        </td>
                        <td class="hidden md:table-cell">{{ p.coupon ?? '—' }}</td>
                        <td class="hidden text-right tabular-nums xl:table-cell">{{ p.commission_pct.toLocaleString('pt-BR') }}%</td>
                        <td class="hidden text-right md:table-cell">{{ p.report?.accounts ?? 0 }}</td>
                        <td class="hidden text-right whitespace-nowrap xl:table-cell">{{ money(p.report?.revenue ?? 0) }}</td>
                        <td class="text-right whitespace-nowrap">{{ money(p.report?.commission ?? 0) }}</td>
                        <td><UiRowMenu :items="menu(p)" :label="`Ações de ${p.name}`" /></td>
                    </tr>
                </tbody>
            </table>
            <UiEmptyState v-else title="Nenhum parceiro ainda" description="Cadastre o primeiro contador ou parceiro que vai indicar clientes.">
                <template #icon><Users :size="48" /></template>
                <UiButton variant="primary" @click="edit()"><Plus :size="18" />Novo parceiro</UiButton>
            </UiEmptyState>
        </UiDataTable>

        <UiDrawer v-model:open="open" :title="editing ? 'Editar parceiro' : 'Novo parceiro'">
            <form id="partner-form" class="space-y-6" @submit.prevent="save">
                <UiInput id="partner-name" v-model="form.name" label="Nome" required :error="form.errors.name" />
                <div class="grid grid-cols-1 gap-x-4 gap-y-6 sm:grid-cols-2">
                    <UiInput id="partner-document" v-model="form.document" label="CPF ou CNPJ" :error="form.errors.document" />
                    <UiInput id="partner-phone" v-model="form.phone" label="Celular" :error="form.errors.phone" />
                </div>
                <UiInput id="partner-email" v-model="form.email" label="E-mail" type="email" :error="form.errors.email" />
                <div class="grid grid-cols-1 gap-x-4 gap-y-6 sm:grid-cols-2">
                    <UiInput id="partner-code" v-model="form.code" label="Código do link" required help="Vai no link e na origem do cadastro." :error="form.errors.code" />
                    <UiInput id="partner-commission" v-model="form.commission_pct" label="Comissão (%)" type="number" min="0" max="100" step="0.01" required help="Sobre os pagamentos confirmados." :error="form.errors.commission_pct" />
                </div>
                <UiSelect id="partner-coupon" v-model="form.coupon_id" label="Cupom ligado" :options="coupons" placeholder="Sem cupom" help="Aplicado às contas que chegam pelo link do parceiro." :error="form.errors.coupon_id" />
                <UiSelect
                    id="partner-status"
                    v-model="form.status"
                    label="Situação"
                    :options="[
                        { value: 'active', label: 'Ativo' },
                        { value: 'inactive', label: 'Inativo (o link deixa de atribuir contas)' },
                    ]"
                    :error="form.errors.status"
                />
                <UiTextarea id="partner-notes" v-model="form.notes" label="Observações" :rows="3" :error="form.errors.notes" />
                <UiCopyField v-if="editing" :value="editing.link" what="Link do parceiro" label="Link do parceiro" />
            </form>
            <template #footer>
                <UiButton variant="ghost" @click="open = false">Cancelar</UiButton>
                <UiButton type="submit" form="partner-form" variant="primary" :loading="form.processing">Salvar</UiButton>
            </template>
        </UiDrawer>
        <ConfirmDialog v-model:request="confirmRequest" />
    </SuperadminLayout>
</template>
