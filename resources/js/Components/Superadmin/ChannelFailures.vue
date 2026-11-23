<script setup lang="ts">
import { computed } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { CircleCheck, MessagesSquare } from '@/icons';
import ViewPills from '@/Components/Superadmin/ViewPills.vue';
import UiDataTable from '@/Components/ui/UiDataTable.vue';
import UiEmptyState from '@/Components/ui/UiEmptyState.vue';
import UiFilterBar from '@/Components/ui/UiFilterBar.vue';
import UiFilterMenu from '@/Components/ui/UiFilterMenu.vue';
import { useFeature } from '@/composables/useFeature';
import { formatDate } from '@/lib/format';
import type { Paginated } from '@/types';

/** Envio com falha (WhatsAppController::failures e SmsController::failures). */
export interface FailedSend {
    id: number;
    at: string | null;
    action_label: string;
    /** WhatsApp: o modelo que a mensagem usou. */
    template?: string | null;
    /** Destino mascarado (+55 11 •••••-4321). */
    to: string;
    account: { id: number; name: string } | null;
    /** WhatsApp: código de erro da Meta; SMS: a situação devolvida pelo provedor. */
    code: string | null;
    error: string | null;
    /** WhatsApp: a conversa do Atendimento. */
    conversation_id?: number | null;
    /** SMS: o provedor que recusou. */
    provider?: string | null;
}
export interface FailureFilters {
    failure: 'failed' | 'skipped';
    period: string;
}

/**
 * Aba Envios com falha de Superadmin › WhatsApp e › SMS (o mesmo componente nos dois canais): as mensagens que o
 * provedor recusou, com o código e o motivo, ou que nem saíram (cota do plano, ação sem modelo...), no período, com a
 * ação, o destino mascarado e a conta. Os filtros vão para o endereço (?tab=falhas&failure=&period=).
 */
const props = defineProps<{ rows: Paginated<FailedSend>; filters: FailureFilters; routeName: 'superadmin.whatsapp.index' | 'superadmin.sms.index'; provider: string }>();
const { has } = useFeature();

const apply = (p: Record<string, unknown>) =>
    router.get(route(props.routeName), { tab: 'falhas', ...props.filters, ...p } as Record<string, any>, { preserveState: true, preserveScroll: true, replace: true, only: ['failures', 'failureFilters'] });
const views = computed(() => [
    { key: 'failed', label: `Recusadas ${props.provider === 'Meta' ? 'pela Meta' : 'pelo provedor'}` },
    { key: 'skipped', label: 'Não enviadas' },
]);
const failure = computed({ get: () => props.filters.failure, set: (v: string) => apply({ failure: v, page: 1 }) });
const PERIODS = [
    { value: 'today', label: 'Hoje' },
    { value: '7d', label: 'Últimos 7 dias' },
    { value: '30d', label: 'Últimos 30 dias' },
    { value: 'month', label: 'Este mês' },
    { value: 'all', label: 'Todo o período' },
];
const WHEN: Record<string, string> = { today: 'hoje', '7d': 'nos últimos 7 dias', '30d': 'nos últimos 30 dias', month: 'neste mês', all: 'até agora' };
const emptyText = computed(() => `${props.filters.failure === 'skipped' ? 'Nenhuma mensagem deixou de sair' : 'Nenhuma mensagem foi recusada'} ${WHEN[props.filters.period] ?? ''}. Quando houver, elas aparecem aqui com a ação, o destino, a conta e o motivo.`);
const codeLabel = (r: FailedSend) => (r.code ? `${props.provider === 'Meta' ? 'Erro' : 'Situação'} ${r.code}` : null);
</script>

<template>
    <div>
        <UiFilterBar>
            <ViewPills v-model="failure" :views="views" />
            <UiFilterMenu label="Período" :model-value="filters.period" :options="PERIODS" @update:model-value="(v) => apply({ period: v, page: 1 })" />
        </UiFilterBar>
        <!-- A paginação pelo `meta` do UiDataTable, em cima da tabela, como nas outras listagens. -->
        <UiDataTable :meta="rows.data.length ? rows.meta : null" @page="(n) => apply({ page: n })">
            <table v-if="rows.data.length" class="ods-table">
                <thead>
                    <tr>
                        <th class="hidden md:table-cell">Data</th>
                        <th>Mensagem</th>
                        <th class="hidden xl:table-cell">Destino</th>
                        <th class="hidden xl:table-cell">Conta</th>
                        <th class="hidden md:table-cell">{{ filters.failure === 'skipped' ? 'Motivo' : `Erro ${provider === 'Meta' ? 'da Meta' : 'do provedor'}` }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="r in rows.data" :key="r.id">
                        <td class="hidden align-top whitespace-nowrap text-ink-700 md:table-cell">{{ formatDate(r.at) }}</td>
                        <td class="w-full max-w-0 align-top">
                            <span class="block truncate font-medium" v-tooltip.truncated="r.action_label">{{ r.action_label }}</span>
                            <span v-if="r.template || r.provider" class="block truncate text-xs text-ink-700">{{ r.template ? `Modelo ${r.template}` : `via ${r.provider}` }}</span>
                            <!-- O que as colunas escondidas mostrariam: a data (celular), o destino e a conta (até o xl) e o erro (celular). -->
                            <span class="block truncate text-xs text-ink-700 xl:hidden"><span class="md:hidden">{{ formatDate(r.at) }} · </span><span class="tabular-nums">{{ r.to || '—' }}</span><template v-if="r.account"> · {{ r.account.name }}</template></span>
                            <span v-if="r.error || r.code" class="mt-1 block text-xs break-words text-danger-600 md:hidden"><template v-if="codeLabel(r)">{{ codeLabel(r) }}: </template>{{ r.error }}</span>
                            <Link v-if="r.conversation_id && has('superadmin.support')" :href="route('superadmin.support.index', { conversa: r.conversation_id })" class="mt-1 inline-flex items-center gap-1 text-xs text-accent-600 hover:underline"
                                ><MessagesSquare :size="16" />Ver a conversa</Link
                            >
                        </td>
                        <td class="hidden align-top whitespace-nowrap tabular-nums xl:table-cell">{{ r.to || '—' }}</td>
                        <td class="hidden align-top xl:table-cell">
                            <Link v-if="r.account && has('superadmin.accounts')" :href="route('superadmin.accounts.show', r.account.id)" class="hover:underline">{{ r.account.name }}</Link>
                            <span v-else-if="r.account">{{ r.account.name }}</span>
                            <span v-else class="text-xs text-ink-500">Plataforma</span>
                        </td>
                        <td class="hidden align-top md:table-cell">
                            <span v-if="codeLabel(r)" class="block text-xs font-medium whitespace-nowrap text-danger-600 tabular-nums">{{ codeLabel(r) }}</span>
                            <span class="line-clamp-3 max-w-sm text-sm break-words text-ink-900" v-tooltip.truncated="r.error ?? ''">{{ r.error || '—' }}</span>
                        </td>
                    </tr>
                </tbody>
            </table>
            <UiEmptyState v-else :title="filters.failure === 'skipped' ? 'Nenhum envio deixou de sair' : 'Nenhum envio com falha'" :description="emptyText">
                <template #icon><CircleCheck :size="28" /></template>
            </UiEmptyState>
        </UiDataTable>
    </div>
</template>
