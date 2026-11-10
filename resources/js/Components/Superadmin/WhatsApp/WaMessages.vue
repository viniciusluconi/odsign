<script setup lang="ts">
import UiFilterMenu from '@/Components/ui/UiFilterMenu.vue';
import UiFilterBar from '@/Components/ui/UiFilterBar.vue';
import UiDataTable from '@/Components/ui/UiDataTable.vue';
import { computed, ref, watch } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { MessageCircle } from '@lucide/vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiEmptyState from '@/Components/ui/UiEmptyState.vue';
import UiPagination from '@/Components/ui/UiPagination.vue';
import UiTooltip from '@/Components/ui/UiTooltip.vue';
import SearchInput from '@/Components/Superadmin/SearchInput.vue';
import ViewPills from '@/Components/Superadmin/ViewPills.vue';
import { useFeature } from '@/composables/useFeature';
import { formatDate, formatTime } from '@/lib/format';
import type { Paginated } from '@/types';
import { MESSAGE_TONE, type WaAction, type WaKpis, type WaMessage } from './types';

/** Histórico de envios (todas as contas): situação de entrega pelo webhook, erro da Meta e se contou na cota. */
const props = defineProps<{ messages: Paginated<WaMessage>; filters: { status: string; action: string | null; q: string }; actions: WaAction[]; kpis: WaKpis }>();
const { has } = useFeature();
const q = ref(props.filters.q);
const apply = (p: Record<string, unknown>) => router.get(route('superadmin.whatsapp.index'), { tab: 'messages', ...props.filters, ...p } as Record<string, any>, { preserveState: true, preserveScroll: true, replace: true, only: ['messages', 'filters'] });
let timer: ReturnType<typeof setTimeout> | undefined;
watch(q, (v) => {
    clearTimeout(timer);
    timer = setTimeout(() => apply({ q: v, page: 1 }), 350);
});
const view = computed({ get: () => props.filters.status || 'all', set: (v: string) => apply({ status: v, page: 1 }) });
const views = computed(() => [
    { key: 'all', label: 'Todas' },
    { key: 'delivered', label: 'Entregues' },
    { key: 'pending', label: 'A caminho' },
    { key: 'failed', label: 'Falhas', count: props.kpis.failed || undefined },
    { key: 'skipped', label: 'Não enviadas', count: props.kpis.skipped || undefined },
]);
const when = (m: WaMessage) => (m.read_at ? `lida ${formatTime(m.read_at)}` : m.delivered_at ? `entregue ${formatTime(m.delivered_at)}` : m.sent_at ? `enviada ${formatTime(m.sent_at)}` : '');
</script>

<template>
    <div>
        <UiFilterBar class="mb-4">
            <SearchInput v-model="q" placeholder="Celular, conta ou modelo" width="w-72" />
            <ViewPills v-model="view" :views="views" />
            <UiFilterMenu label="Ação" placeholder="Todas" :model-value="filters.action" :options="[{ value: null, label: 'Todas as ações' }, ...actions.map((a) => ({ value: a.key, label: a.label }))]" @update:model-value="(v) => apply({ action: v, page: 1 })" />
        </UiFilterBar>
        <UiDataTable>
            <table v-if="messages.data.length" class="ods-table">
                <thead><tr><th>Data</th><th>Para</th><th>Conta</th><th>Ação</th><th>Situação</th></tr></thead>
                <tbody>
                    <tr v-for="m in messages.data" :key="m.id">
                        <td class="whitespace-nowrap text-ink-700">{{ formatDate(m.created_at) }}</td>
                        <td>
                            <span class="block tabular-nums">{{ m.to }}</span>
                            <span v-if="m.who" class="block text-xs text-ink-700">{{ m.who }}</span>
                        </td>
                        <td>
                            <Link v-if="m.account && has('superadmin.accounts')" :href="route('superadmin.accounts.show', m.account.id)" class="hover:underline">{{ m.account.name }}</Link>
                            <span v-else-if="m.account">{{ m.account.name }}</span>
                            <span v-else class="text-xs text-ink-500">Plataforma</span>
                            <span v-if="m.counts_quota && m.account" class="block text-xs text-ink-500">conta na cota</span>
                        </td>
                        <td>
                            <span class="block">{{ m.action_label }}</span>
                            <span v-if="m.template" class="block text-xs text-ink-700">{{ m.template }}</span>
                        </td>
                        <td>
                            <UiTooltip v-if="m.error" :text="m.error">
                                <UiBadge :tone="MESSAGE_TONE[m.status] ?? 'neutral'">{{ m.status_label }}</UiBadge>
                            </UiTooltip>
                            <UiBadge v-else :tone="MESSAGE_TONE[m.status] ?? 'neutral'">{{ m.status_label }}</UiBadge>
                            <span v-if="when(m)" class="block text-xs text-ink-700">{{ when(m) }}</span>
                            <span v-if="m.error && m.status === 'failed'" class="block max-w-xs truncate text-xs text-danger-600" v-tooltip.truncated="m.error">{{ m.error }}</span>
                        </td>
                    </tr>
                </tbody>
            </table>
            <UiEmptyState v-else title="Nenhuma mensagem aqui" description="Os envios pelo WhatsApp (códigos, convites, lembretes...) aparecem aqui com a situação de entrega.">
                <template #icon><MessageCircle :size="28" /></template>
            </UiEmptyState>
        </UiDataTable>
        <UiPagination :meta="messages.meta" @page="(n) => apply({ page: n })" />
    </div>
</template>
