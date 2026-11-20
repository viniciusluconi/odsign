<script setup lang="ts">
import { Sparkles } from '@/icons';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiDataTable from '@/Components/ui/UiDataTable.vue';
import UiEmptyState from '@/Components/ui/UiEmptyState.vue';
import UiIconAvatar from '@/Components/ui/UiIconAvatar.vue';
import UiSpinner from '@/Components/ui/UiSpinner.vue';
import UiTooltip from '@/Components/ui/UiTooltip.vue';
import { formatDateTime, relativeTime } from '@/lib/format';
import { itemIcon, pendingText, statusTone, type QueueEntry, type ReviewItem, type ReviewSummary } from './reviews';

/**
 * Itens de uma categoria de Revisões de IA: a última revisão de cada um (a pílula abre a gaveta), os achados e Revisar.
 * Na fila ou em andamento, a pílula mostra isso no lugar da última revisão.
 */
const props = defineProps<{
    items: ReviewItem[];
    reviews: Record<string, ReviewSummary>;
    /** A que está em andamento e as da fila, por chave. */
    active: Record<string, QueueEntry>;
    /** Por que não dá para revisar o item agora (null = dá). */
    blockedReason: (item: ReviewItem) => string | null;
    /** Relógio da página (ms), para "há 2 dias" andar sozinho. */
    now: number;
}>();
const emit = defineEmits<{ review: [item: ReviewItem]; open: [id: number, item: ReviewItem] }>();

/** Revisão a abrir pela pílula: a da fila ou em andamento; senão, a última. */
function shown(item: ReviewItem): { id: number; label: string; tone: ReturnType<typeof statusTone>; when: string; title: string | null; running: boolean } | null {
    void props.now;
    const a = props.active[item.key];
    if (a) {
        return a.status === 'running'
            ? { id: a.id, label: 'Em andamento', tone: 'info', when: a.started_at ? `começou ${relativeTime(a.started_at)}` : '', title: null, running: true }
            : { id: a.id, label: `Na fila · ${a.position}º`, tone: 'neutral', when: a.position === 1 ? 'é a próxima' : `${a.position}ª da fila`, title: null, running: false };
    }
    const r = props.reviews[item.key];
    if (!r) return null;
    return { id: r.id, label: r.status_label, tone: statusTone(r.status), when: r.last_review_iso ? relativeTime(r.last_review_iso) : '', title: r.last_review_iso ? formatDateTime(r.last_review_iso) : null, running: false };
}
function findings(item: ReviewItem): { text: string; tone: 'warning' | null } | null {
    const r = props.reviews[item.key];
    if (!r || props.active[item.key]?.status === 'running') return null;
    if (r.pending) return { text: pendingText(r.pending, r.pending_major), tone: r.pending_major ? 'warning' : null };
    if (r.findings) return { text: r.findings === 1 ? '1 corrigido' : `${r.findings} corrigidos`, tone: null };
    return r.status === 'integro' ? { text: 'nenhum', tone: null } : null;
}
</script>

<template>
    <UiDataTable class="!mt-0">
        <table v-if="items.length" class="ods-table">
            <thead>
                <tr>
                    <th>Item</th>
                    <th class="hidden w-52 md:table-cell">Última revisão</th>
                    <th class="hidden w-36 xl:table-cell">Achados</th>
                    <th class="w-12 sm:w-36"><span class="sr-only">Ações</span></th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="item in items" :key="item.key">
                    <td class="w-full max-w-0">
                        <div class="flex items-center gap-3">
                            <UiIconAvatar :icon="itemIcon(item.key, item.category)" />
                            <div class="min-w-0">
                                <p class="font-medium">{{ item.name }}</p>
                                <p v-if="item.description" class="text-xs text-ink-700">{{ item.description }}</p>
                                <p v-else class="truncate font-mono text-xs text-ink-700">{{ item.key }}</p>
                                <!-- Celular e tablet: a última revisão e os achados sob o nome (as colunas ficam escondidas). -->
                                <button v-if="shown(item)" type="button" class="mt-1.5 flex flex-wrap items-center gap-x-2 gap-y-1 text-left md:hidden" :aria-label="`Ver a revisão de ${item.name}`" @click="emit('open', shown(item)!.id, item)">
                                    <UiBadge :tone="shown(item)!.tone"><UiSpinner v-if="shown(item)!.running" size="sm" label="Em andamento" />{{ shown(item)!.label }}</UiBadge>
                                    <span v-if="shown(item)!.when" class="text-xs text-ink-700">{{ shown(item)!.when }}</span>
                                </button>
                                <span v-else class="block text-xs text-ink-700 md:hidden">Nunca revisado</span>
                                <span v-if="findings(item)" class="mt-1 block text-xs xl:hidden" :class="findings(item)!.tone ? 'text-warning-600' : 'text-ink-700'">Achados · {{ findings(item)!.text }}</span>
                            </div>
                        </div>
                    </td>
                    <td class="hidden md:table-cell">
                        <button v-if="shown(item)" type="button" class="flex flex-col items-start gap-1 text-left" :aria-label="`Ver a revisão de ${item.name}`" @click="emit('open', shown(item)!.id, item)">
                            <UiBadge :tone="shown(item)!.tone" class="whitespace-nowrap"><UiSpinner v-if="shown(item)!.running" size="sm" label="Em andamento" />{{ shown(item)!.label }}</UiBadge>
                            <span v-if="shown(item)!.when" class="text-xs text-ink-700" v-tooltip="shown(item)!.title">{{ shown(item)!.when }}</span>
                        </button>
                        <span v-else class="text-xs text-ink-500">nunca revisado</span>
                    </td>
                    <td class="hidden xl:table-cell">
                        <UiBadge v-if="findings(item)?.tone" tone="warning" class="whitespace-nowrap">{{ findings(item)!.text }}</UiBadge>
                        <span v-else-if="findings(item)" class="text-sm text-ink-700">{{ findings(item)!.text }}</span>
                        <span v-else class="text-xs text-ink-500">—</span>
                    </td>
                    <td class="text-right">
                        <UiTooltip v-if="blockedReason(item)" :text="blockedReason(item)!">
                            <UiButton size="sm" variant="ghost" disabled :aria-label="`Revisar ${item.name}`"><Sparkles :size="18" /><span class="hidden sm:inline">Revisar</span></UiButton>
                        </UiTooltip>
                        <UiButton v-else size="sm" variant="ghost" :aria-label="`Revisar ${item.name}`" @click="emit('review', item)"><Sparkles :size="18" /><span class="hidden sm:inline">Revisar</span></UiButton>
                    </td>
                </tr>
            </tbody>
        </table>
        <UiEmptyState v-else title="Nenhum item encontrado">
            <slot name="empty-action" />
        </UiEmptyState>
    </UiDataTable>
</template>
