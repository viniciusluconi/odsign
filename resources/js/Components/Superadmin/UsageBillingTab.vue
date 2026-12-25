<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { Building2 } from '@/icons';
import StatCard from '@/Components/StatCard.vue';
import SearchInput from '@/Components/Superadmin/SearchInput.vue';
import StatGrid from '@/Components/Superadmin/StatGrid.vue';
import ViewPills from '@/Components/Superadmin/ViewPills.vue';
import { INVOICE_TONES, invoiceMenu, KIND_LABELS, nextTry, type UsageInvoiceRow, type UsageOverview } from '@/Components/Superadmin/usageActions';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiDataTable from '@/Components/ui/UiDataTable.vue';
import UiEmptyState from '@/Components/ui/UiEmptyState.vue';
import UiFilterBar from '@/Components/ui/UiFilterBar.vue';
import UiIconAvatar from '@/Components/ui/UiIconAvatar.vue';
import UiRowMenu from '@/Components/ui/UiRowMenu.vue';
import { envelopes, extraName, monthName, usedText } from '@/Components/Plans/usage';
import type { ConfirmRequest } from '@/composables/useConfirm';
import { useFeature } from '@/composables/useFeature';
import { formatDate, money } from '@/lib/format';

/** Superadmin › Cobranças › Pague pelo uso: as contas que pagam por envelope, as faturas e os atrasos. */
const props = defineProps<{ usage: UsageOverview; ask: (r: ConfirmRequest) => void }>();
const { has } = useFeature();
const seesAccounts = computed(() => has('superadmin.accounts'));
const url = (p: Record<string, unknown> = {}) => route('superadmin.billing.index', { tab: 'usage', usage_view: props.usage.view, usage_q: props.usage.q || undefined, ...p } as Record<string, any>);
const go = (p: Record<string, unknown>) => router.get(url(p), {}, { preserveState: true, preserveScroll: true, replace: true });
const q = ref(props.usage.q);
let timer: ReturnType<typeof setTimeout> | undefined;
let skip = false;
watch(q, (v) => {
    clearTimeout(timer);
    if (skip) return void (skip = false);
    timer = setTimeout(() => go({ usage_q: v || undefined }), 350);
});
const view = computed({ get: () => props.usage.view, set: (v: string) => go({ usage_view: v }) });
const views = computed(() => [
    { key: 'accounts', label: 'Contas', count: props.usage.counts.accounts },
    { key: 'open', label: 'Faturas em aberto', count: props.usage.counts.open },
    { key: 'late', label: 'Em atraso', count: props.usage.counts.late },
    { key: 'all', label: 'Todas as faturas', count: props.usage.counts.all },
]);
const filtered = computed(() => !!props.usage.q);
function clear() {
    if (q.value) skip = true;
    q.value = '';
    go({ usage_q: undefined });
}
const menu = (i: UsageInvoiceRow) => invoiceMenu(i, props.ask, { account: seesAccounts.value });
/** O que falta saber da fatura em aberto, numa linha. */
const progress = (i: UsageInvoiceRow) => (i.status === 'open' ? [i.result_label, nextTry(i)].filter(Boolean).join(' · ') : i.paid_at ? `em ${formatDate(i.paid_at, false)}` : '');
</script>

<template>
    <StatGrid>
        <StatCard label="Contas" :value="usage.stats.accounts.toLocaleString('pt-BR')" :detail="`${envelopes(usage.stats.envelopes)} neste mês`" />
        <StatCard label="Pago no mês" :value="money(usage.stats.paid_month)" />
        <StatCard label="Em aberto" :value="money(usage.stats.open_value)" :href="url({ usage_view: 'open', usage_q: undefined })" />
        <StatCard label="Em atraso" :value="money(usage.stats.late_value)" :detail="`${usage.stats.late_count.toLocaleString('pt-BR')} ${usage.stats.late_count === 1 ? 'fatura' : 'faturas'}`" :tone="usage.stats.late_count ? 'danger' : undefined" :href="url({ usage_view: 'late', usage_q: undefined })" />
    </StatGrid>
    <UiFilterBar :clearable="filtered" @clear="clear">
        <SearchInput v-model="q" caption="Pesquisa" placeholder="Conta, e-mail ou CPF/CNPJ" />
        <ViewPills v-model="view" :views="views" label="Ver" />
    </UiFilterBar>
    <UiDataTable :meta="usage.meta" @page="(n) => go({ usage_page: n })">
        <table v-if="usage.accounts.length" class="ods-table">
            <thead>
                <tr>
                    <th>Conta</th><th class="hidden md:table-cell">Tipo</th><th class="text-right">Neste mês</th><th class="hidden text-right lg:table-cell">Em aberto</th><th class="hidden xl:table-cell">Limite por mês</th><th class="hidden xl:table-cell">Cartão</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="a in usage.accounts" :key="a.id">
                    <td class="w-full max-w-0">
                        <div class="flex items-center gap-3">
                            <UiIconAvatar :icon="Building2" :color-index="a.id" size="md" />
                            <div class="min-w-0">
                                <Link v-if="seesAccounts" :href="route('superadmin.accounts.show', { account: a.id, tab: 'billing' })" class="ods-row-link block truncate font-medium">{{ a.name }}</Link>
                                <span v-else class="block truncate font-medium">{{ a.name }}</span>
                                <p class="mt-0.5 flex flex-wrap items-center gap-x-1.5 gap-y-1 text-xs text-on-surface-variant">
                                    <span class="md:hidden">{{ a.kind ? KIND_LABELS[a.kind] : 'Não usa mais' }}</span>
                                    <span v-if="a.open" class="lg:hidden">{{ money(a.open) }} em aberto</span>
                                    <UiBadge v-if="a.paused" tone="warning">Envios parados</UiBadge>
                                </p>
                            </div>
                        </div>
                    </td>
                    <td class="hidden whitespace-nowrap md:table-cell">
                        {{ a.kind ? KIND_LABELS[a.kind] : 'Não usa mais' }}
                        <span v-if="a.kind !== 'usage' && a.plan" class="block text-xs text-on-surface-variant">{{ a.plan }}</span>
                    </td>
                    <td class="text-right whitespace-nowrap tabular-nums">
                        <span class="font-medium">{{ money(a.amount) }}</span>
                        <span class="block text-xs text-on-surface-variant">{{ usedText(a.envelopes, a.extras) }}</span>
                    </td>
                    <td class="hidden text-right whitespace-nowrap tabular-nums lg:table-cell">{{ a.open ? money(a.open) : '—' }}</td>
                    <td class="hidden whitespace-nowrap xl:table-cell">{{ a.kind ? (a.cap === null ? 'sem limite' : envelopes(a.cap)) : '—' }}</td>
                    <td class="hidden whitespace-nowrap xl:table-cell">{{ a.card ?? 'sem cartão' }}</td>
                </tr>
            </tbody>
        </table>
        <table v-else-if="usage.invoices.length" class="ods-table">
            <thead>
                <tr><th>Conta</th><th class="hidden md:table-cell">Mês</th><th class="hidden text-right lg:table-cell">Envelopes</th><th class="text-right">Total</th><th class="hidden sm:table-cell">Situação</th><th class="w-12"><span class="sr-only">Ações</span></th></tr>
            </thead>
            <tbody>
                <tr v-for="i in usage.invoices" :key="i.id">
                    <td class="w-full max-w-0">
                        <div class="flex items-center gap-3">
                            <UiIconAvatar :icon="Building2" :color-index="i.account_id" size="md" />
                            <div class="min-w-0">
                                <Link v-if="seesAccounts" :href="route('superadmin.accounts.show', { account: i.account_id, tab: 'billing' })" class="ods-row-link block truncate font-medium">{{ i.account }}</Link>
                                <span v-else class="block truncate font-medium">{{ i.account }}</span>
                                <p class="mt-0.5 flex flex-wrap items-center gap-x-1.5 gap-y-1 text-xs text-on-surface-variant">
                                    <span>{{ KIND_LABELS[i.kind] }}<span class="md:hidden"> · {{ monthName(i.month) }}</span></span>
                                    <UiBadge class="sm:hidden" :tone="i.late ? 'danger' : INVOICE_TONES[i.status]">{{ i.late ? 'Em atraso' : i.status_label }}</UiBadge>
                                </p>
                            </div>
                        </div>
                    </td>
                    <td class="hidden whitespace-nowrap md:table-cell">{{ monthName(i.month) }}</td>
                    <td class="hidden text-right whitespace-nowrap tabular-nums lg:table-cell">
                        {{ i.envelopes.toLocaleString('pt-BR') }}
                        <span v-if="i.free" class="block text-xs text-on-surface-variant">{{ i.free }} grátis</span>
                        <span v-for="e in i.extras" :key="e.key" class="block text-xs text-on-surface-variant">{{ extraName(e) }}</span>
                    </td>
                    <td class="text-right font-medium whitespace-nowrap tabular-nums">{{ money(i.total) }}</td>
                    <td class="hidden sm:table-cell">
                        <UiBadge class="whitespace-nowrap" :tone="i.late ? 'danger' : INVOICE_TONES[i.status]">{{ i.late ? 'Em atraso' : i.status_label }}</UiBadge>
                        <span v-if="progress(i)" class="mt-1 block max-w-56 text-xs text-on-surface-variant">{{ progress(i) }}</span>
                    </td>
                    <td><UiRowMenu :items="menu(i)" :label="`Ações da fatura de ${i.account}, ${monthName(i.month)}`" /></td>
                </tr>
            </tbody>
        </table>
        <UiEmptyState v-else-if="filtered" title="Nada encontrado" description="Nenhuma conta com essa busca."><UiButton @click="clear">Limpar filtros</UiButton></UiEmptyState>
        <UiEmptyState v-else-if="usage.view === 'accounts'" title="Nenhuma conta ainda" description="Libere o Pague pelo uso ou o excedente na página de uma conta, em Funcionalidades. Ela aparece aqui quando ativar." />
        <UiEmptyState v-else title="Nenhuma fatura" :description="usage.view === 'late' ? 'Nenhuma fatura em atraso.' : usage.view === 'open' ? 'Nenhuma fatura em aberto.' : 'As faturas fecham no dia 1º de cada mês.'" />
    </UiDataTable>
</template>
