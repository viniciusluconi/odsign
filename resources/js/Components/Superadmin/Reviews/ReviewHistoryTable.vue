<script setup lang="ts">
import { ChevronRight, History } from '@/icons';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiDataTable from '@/Components/ui/UiDataTable.vue';
import UiEmptyState from '@/Components/ui/UiEmptyState.vue';
import UiIconAvatar from '@/Components/ui/UiIconAvatar.vue';
import { formatDate } from '@/lib/format';
import { duration, itemIcon, pendingText, statusTone, type HistoryRow, type Paginated, type ReviewItem } from './reviews';

/** Histórico de Revisões de IA: todas as revisões que rodaram, a mais recente primeiro; a linha abre a gaveta. */
defineProps<{
    history: Paginated<HistoryRow>;
    items: Record<string, ReviewItem>;
    categories: Record<string, string>;
    /** Nome do item quando o histórico está filtrado por um só. */
    filtered: string | null;
}>();
const emit = defineEmits<{ open: [row: HistoryRow]; page: [n: number] }>();
/** Achados e arquivos só existem depois que a revisão termina. */
const findingsText = (r: HistoryRow) => (r.status === 'running' ? '—' : r.findings ? `${r.findings} ${r.findings === 1 ? 'achado' : 'achados'}${r.pending ? ` · ${pendingText(r.pending, r.pending_major)}` : ''}` : 'nenhum');
</script>

<template>
    <UiDataTable class="!mt-0" :meta="history.meta" @page="(n) => emit('page', n)">
        <table v-if="history.data.length" class="ods-table">
            <thead>
                <tr>
                    <th>Revisão</th>
                    <th class="hidden sm:table-cell">Situação</th>
                    <th class="hidden md:table-cell">Início</th>
                    <th class="hidden text-right lg:table-cell">Duração</th>
                    <th class="hidden xl:table-cell">Achados</th>
                    <th class="hidden text-right xl:table-cell">Arquivos</th>
                    <th class="w-12"><span class="sr-only">Abrir</span></th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="r in history.data" :key="r.id">
                    <td class="w-full max-w-0">
                        <button type="button" class="flex w-full items-center gap-3 text-left" :aria-label="`Ver a revisão de ${items[r.key]?.name ?? r.key}`" @click="emit('open', r)">
                            <UiIconAvatar :icon="itemIcon(r.key, r.category)" />
                            <span class="min-w-0">
                                <span class="block truncate font-medium hover:underline">{{ items[r.key]?.name ?? r.key }}</span>
                                <span class="block truncate text-xs text-ink-700">{{ categories[r.category] ?? '' }}<span class="md:hidden"> · {{ formatDate(r.started_at) }}</span></span>
                                <UiBadge :tone="statusTone(r.status)" class="mt-1 sm:hidden">{{ r.status_label }}</UiBadge>
                            </span>
                        </button>
                    </td>
                    <td class="hidden sm:table-cell"><UiBadge :tone="statusTone(r.status)" class="whitespace-nowrap">{{ r.status_label }}</UiBadge></td>
                    <td class="hidden whitespace-nowrap md:table-cell">
                        <span class="block">{{ formatDate(r.started_at) }}</span>
                        <span v-if="r.requested_by" class="block text-xs text-ink-700">por {{ r.requested_by }}</span>
                    </td>
                    <td class="hidden text-right whitespace-nowrap tabular-nums lg:table-cell">{{ duration(r.minutes) }}</td>
                    <td class="hidden whitespace-nowrap xl:table-cell" :class="r.pending_major ? 'text-warning-600' : 'text-ink-700'">{{ findingsText(r) }}</td>
                    <td class="hidden text-right tabular-nums xl:table-cell">{{ r.status === 'running' ? '—' : r.changed_files }}</td>
                    <td>
                        <UiButton icon variant="ghost" :aria-label="`Abrir a revisão de ${items[r.key]?.name ?? r.key}`" @click="emit('open', r)"><ChevronRight :size="24" /></UiButton>
                    </td>
                </tr>
            </tbody>
        </table>
        <UiEmptyState v-else :title="filtered ? `Nenhuma revisão de ${filtered}` : 'Nenhuma revisão ainda'" description="As revisões aparecem aqui assim que começam, com o resultado, os achados e o registro de cada uma.">
            <template #icon><History :size="28" /></template>
            <template v-if="$slots['empty-action']" #default><slot name="empty-action" /></template>
        </UiEmptyState>
    </UiDataTable>
</template>
