<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { MessageSquareReply, MessageSquareText, SearchCheck } from '@/icons';
import SearchInput from '@/Components/Superadmin/SearchInput.vue';
import ViewPills from '@/Components/Superadmin/ViewPills.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiDataTable from '@/Components/ui/UiDataTable.vue';
import UiEmptyState from '@/Components/ui/UiEmptyState.vue';
import UiFilterBar from '@/Components/ui/UiFilterBar.vue';
import UiFilterMenu from '@/Components/ui/UiFilterMenu.vue';
import UiTooltip from '@/Components/ui/UiTooltip.vue';
import { useFeature } from '@/composables/useFeature';
import { formatDate, formatTime } from '@/lib/format';
import type { Paginated } from '@/types';
import { ATTEMPT_LABELS, SMS_TONE, type SmsAction, type SmsFilters, type SmsKpis, type SmsMessage, type SmsProvider } from './types';

/**
 * Histórico de SMS (todas as contas): texto enviado (códigos mascarados), partes, provedor (e a reserva, quando
 * entrou), tentativas, situação de entrega e respostas. SMS da SMS Mais pode ter a situação consultada na hora.
 */
const props = defineProps<{ messages: Paginated<SmsMessage>; filters: SmsFilters; actions: SmsAction[]; providers: SmsProvider[]; kpis: SmsKpis }>();
const { has } = useFeature();
const q = ref(props.filters.q);
const apply = (p: Record<string, unknown>) => router.get(route('superadmin.sms.index'), { tab: 'messages', ...props.filters, ...p } as Record<string, any>, { preserveState: true, preserveScroll: true, replace: true, only: ['messages', 'filters'] });
let timer: ReturnType<typeof setTimeout> | undefined;
let skipSearch = false;
watch(q, (v) => {
    clearTimeout(timer);
    if (skipSearch) return void (skipSearch = false);
    timer = setTimeout(() => apply({ q: v, page: 1 }), 350);
});
const view = computed({ get: () => props.filters.status || 'all', set: (v: string) => apply({ status: v, page: 1 }) });
const filtered = computed(() => !!props.filters.q || view.value !== 'all' || !!props.filters.action || !!props.filters.provider);
/** Limpa busca, situação, ação e provedor num pedido só (sem o segundo pedido da busca), como nas outras listagens. */
function clearFilters() {
    if (q.value) skipSearch = true;
    q.value = '';
    apply({ q: '', status: 'all', action: null, provider: null, page: 1 });
}
const views = computed(() => [
    { key: 'all', label: 'Todos' },
    { key: 'delivered', label: 'Entregues' },
    { key: 'pending', label: 'A caminho' },
    { key: 'uncertain', label: 'Sem confirmação', count: props.kpis.uncertain || undefined },
    { key: 'failed', label: 'Falhas', count: props.kpis.failed || undefined },
    { key: 'skipped', label: 'Não enviados', count: props.kpis.skipped || undefined },
    { key: 'replied', label: 'Respostas', count: props.kpis.replies || undefined },
]);
const when = (m: SmsMessage) => (m.delivered_at ? `entregue ${formatTime(m.delivered_at)}` : m.sent_at ? `enviado ${formatTime(m.sent_at)}` : '');
/** Tentativas por provedor, em uma linha cada (tooltip do provedor). */
const attempts = (m: SmsMessage) => m.attempts.map((a) => `${a.provider} ${ATTEMPT_LABELS[a.outcome ?? ''] ?? a.outcome ?? ''}${a.at ? ` às ${formatTime(a.at)}` : ''}${a.detail ? `: ${a.detail}` : ''}`).join('\n');
const showError = (m: SmsMessage) => !!m.error && ['failed', 'skipped', 'uncertain'].includes(m.status);
const parts = (n: number) => `${n} ${n === 1 ? 'parte' : 'partes'}`;
const checking = ref<number | null>(null);
const check = (m: SmsMessage) => router.post(route('superadmin.sms.messages.check', m.id), {}, { preserveScroll: true, onStart: () => (checking.value = m.id), onFinish: () => (checking.value = null) });
</script>

<template>
    <div>
        <UiFilterBar :clearable="filtered" @clear="clearFilters">
            <SearchInput caption="Pesquisa" v-model="q" placeholder="Celular, conta ou texto" />
            <ViewPills v-model="view" :views="views" />
            <UiFilterMenu label="Ação" :model-value="filters.action" :options="[{ value: null, label: 'Todas as ações', short: 'Todas' }, ...actions.map((a) => ({ value: a.key, label: a.label }))]" @update:model-value="(v) => apply({ action: v, page: 1 })" />
            <UiFilterMenu label="Provedor" :model-value="filters.provider" :options="[{ value: null, label: 'Todos os provedores', short: 'Todos' }, ...providers.map((p) => ({ value: p.key, label: p.label })), { value: 'firebase', label: 'Firebase' }]" @update:model-value="(v) => apply({ provider: v, page: 1 })" />
        </UiFilterBar>
        <!-- A paginação pelo `meta` do UiDataTable, em cima da tabela, como nas outras listagens. -->
        <UiDataTable :meta="messages.data.length ? messages.meta : null" @page="(n) => apply({ page: n })">
            <table v-if="messages.data.length" class="ods-table">
                <thead><tr><th class="hidden md:table-cell">Data</th><th class="max-md:pl-6 max-sm:pl-4">Para</th><th class="hidden xl:table-cell">Conta</th><th class="hidden 2xl:table-cell">Mensagem</th><th>Situação</th></tr></thead>
                <tbody>
                    <tr v-for="m in messages.data" :key="m.id">
                        <td class="hidden whitespace-nowrap text-on-surface-variant md:table-cell">{{ formatDate(m.created_at) }}</td>
                        <td class="w-full max-w-0 max-md:pl-6 max-sm:pl-4">
                            <span class="block">{{ m.to || '—' }}</span>
                            <span v-if="m.who" class="block truncate text-xs text-on-surface-variant">{{ m.who }}</span>
                            <!-- Sob o número, o que as colunas escondidas mostrariam: a mensagem, a data (celular), a conta e, no celular, o erro. -->
                            <span class="mt-1 block truncate text-sm font-medium 2xl:hidden">{{ m.action_label }}</span>
                            <span v-if="m.body" class="block truncate text-xs text-on-surface-variant 2xl:hidden" v-tooltip.truncated="m.body">{{ parts(m.segments) }} · {{ m.body }}</span>
                            <span class="block truncate text-xs text-on-surface-variant xl:hidden"><span class="md:hidden">{{ formatDate(m.created_at) }}<template v-if="m.account"> · </template></span>{{ m.account?.name }}</span>
                            <span v-if="showError(m)" class="mt-1 block text-xs break-words md:hidden" :class="m.status === 'uncertain' ? 'text-warning-600' : 'text-danger-600'">{{ m.error }}</span>
                            <span v-if="m.reply" class="mt-1 flex items-start gap-1 text-xs text-accent-600 2xl:hidden"><MessageSquareReply :size="16" class="shrink-0" /><span class="min-w-0 break-words">Resposta: {{ m.reply }}</span></span>
                        </td>
                        <td class="hidden xl:table-cell">
                            <Link v-if="m.account && has('superadmin.accounts')" v-tooltip.truncated="m.account.name" :href="route('superadmin.accounts.show', m.account.id)" class="block max-w-40 truncate hover:underline">{{ m.account.name }}</Link>
                            <span v-else-if="m.account" v-tooltip.truncated="m.account.name" class="block max-w-40 truncate">{{ m.account.name }}</span>
                            <span v-else class="text-xs text-on-surface-variant">Plataforma</span>
                            <span v-if="m.counts_quota && m.account" class="block text-xs text-on-surface-variant">conta na cota</span>
                        </td>
                        <td class="hidden 2xl:table-cell">
                            <span class="block font-medium">{{ m.action_label }}</span>
                            <span v-if="m.body" class="line-clamp-2 max-w-xs text-xs text-on-surface-variant" v-tooltip.truncated="m.body">{{ m.body }}</span>
                            <span v-if="m.body" class="block text-xs text-on-surface-variant">{{ parts(m.segments) }}</span>
                            <span v-if="m.reply" class="mt-1 flex items-start gap-1 text-xs text-accent-600"><MessageSquareReply :size="16" class="shrink-0" />Resposta: {{ m.reply }}</span>
                        </td>
                        <td>
                            <UiTooltip v-if="m.error || m.status_detail" :text="m.error || m.status_detail || ''">
                                <UiBadge :tone="SMS_TONE[m.status] ?? 'neutral'">{{ m.status_label }}</UiBadge>
                            </UiTooltip>
                            <UiBadge v-else :tone="SMS_TONE[m.status] ?? 'neutral'">{{ m.status_label }}</UiBadge>
                            <span v-if="when(m)" class="block text-xs text-on-surface-variant">{{ when(m) }}</span>
                            <span v-if="m.provider_label" class="block text-xs text-on-surface-variant">
                                <span v-if="m.attempts.length" v-tooltip="attempts(m)" class="underline decoration-dotted underline-offset-2">via {{ m.provider_label }}</span>
                                <template v-else>via {{ m.provider_label }}</template>
                                <UiBadge v-if="m.fallback" tone="info" class="ml-1">reserva</UiBadge>
                            </span>
                            <span v-if="showError(m)" class="hidden max-w-48 truncate text-xs md:block 2xl:max-w-64" :class="m.status === 'uncertain' ? 'text-warning-600' : 'text-danger-600'" v-tooltip.truncated="m.error">{{ m.error }}</span>
                            <UiButton v-if="m.can_check" size="sm" variant="ghost" class="mt-1" :loading="checking === m.id" @click="check(m)"><SearchCheck :size="18" /><span>Consultar<span class="max-sm:sr-only"> situação</span></span></UiButton>
                        </td>
                    </tr>
                </tbody>
            </table>
            <UiEmptyState v-else-if="filtered" title="Nenhum SMS encontrado" description="Nenhum SMS com essa busca ou esses filtros.">
                <template #icon><MessageSquareText :size="48" /></template>
                <UiButton @click="clearFilters">Limpar filtros</UiButton>
            </UiEmptyState>
            <UiEmptyState v-else title="Nenhum SMS aqui" description="Os envios por SMS (códigos, convites, lembretes, cobranças...) aparecem aqui com o provedor e a situação de entrega.">
                <template #icon><MessageSquareText :size="48" /></template>
            </UiEmptyState>
        </UiDataTable>
    </div>
</template>
