<script setup lang="ts">
import { computed } from 'vue';
import { X } from '@/icons';
import UiButton from '@/Components/ui/UiButton.vue';
import UiIconAvatar from '@/Components/ui/UiIconAvatar.vue';
import UiSpinner from '@/Components/ui/UiSpinner.vue';
import { formatTime, relativeTime } from '@/lib/format';
import { estimate, itemIcon, type QueueEntry, type ReviewItem } from './reviews';

/**
 * Faixa de Revisões de IA com a revisão em andamento e a fila: uma roda por vez e as outras começam sozinhas, na ordem.
 * Sem nenhuma rodando e com a fila cheia, a fila está parada (pré-requisito pendente) ou começando a próxima.
 */
const props = defineProps<{
    queue: QueueEntry[];
    items: Record<string, ReviewItem>;
    categories: Record<string, string>;
    averageMinutes: number;
    blocked: boolean;
    /** Relógio da página (ms), para o "há 12 min" andar sozinho. */
    now: number;
}>();
const emit = defineEmits<{ open: [entry: QueueEntry]; cancel: [entry: QueueEntry]; clear: [] }>();

const running = computed(() => props.queue.find((q) => q.status === 'running') ?? null);
const waiting = computed(() => props.queue.filter((q) => q.status === 'queued'));
const nameOf = (key: string) => props.items[key]?.name ?? key;
const categoryOf = (key: string) => props.categories[props.items[key]?.category ?? ''] ?? '';
const since = computed(() => {
    void props.now;
    const r = running.value;
    return r?.started_at ? `desde ${formatTime(r.started_at)} (${relativeTime(r.started_at)})` : '';
});
</script>

<template>
    <section class="mb-6 overflow-hidden rounded-lg border border-ink-100 bg-white" aria-label="Revisão em andamento e fila">
        <div v-if="running" class="flex flex-wrap items-center gap-x-4 gap-y-3 px-4 py-3 sm:px-5">
            <div class="flex min-w-[12rem] flex-1 items-center gap-3">
                <UiIconAvatar :icon="itemIcon(running.key, items[running.key]?.category ?? '')" />
                <div class="min-w-0">
                    <p class="flex flex-wrap items-center gap-x-2 text-xs font-medium text-accent-600">
                        <UiSpinner size="sm" label="Revisão em andamento" />{{ running.cancel_requested ? 'Cancelando…' : 'Revisando agora' }}
                    </p>
                    <p class="truncate font-medium" v-tooltip.truncated="nameOf(running.key)">{{ nameOf(running.key) }}</p>
                    <p class="text-xs text-ink-700">
                        {{ [categoryOf(running.key), since, running.requested_by ? `por ${running.requested_by}` : ''].filter(Boolean).join(' · ') }}
                    </p>
                </div>
            </div>
            <UiButton size="sm" class="max-sm:w-full" @click="emit('open', running)">Acompanhar</UiButton>
        </div>
        <div v-else class="flex items-center gap-3 px-4 py-3 text-sm sm:px-5">
            <template v-if="blocked">
                <span class="font-medium">Fila parada.</span>
                <span class="text-ink-700">Resolva os pré-requisitos do aviso acima: a próxima revisão começa sozinha depois.</span>
            </template>
            <template v-else><UiSpinner size="sm" label="Começando a próxima revisão" /><span class="text-ink-700">Começando a próxima revisão…</span></template>
        </div>

        <div v-if="waiting.length" class="border-t border-ink-100 px-4 pt-3 pb-2 sm:px-5">
            <div class="mb-1 flex items-center justify-between gap-3">
                <div class="min-w-0">
                    <p class="text-sm font-semibold">Na fila</p>
                    <p class="text-xs text-ink-700">{{ waiting.length }} {{ waiting.length === 1 ? 'revisão' : 'revisões' }} · {{ estimate(waiting.length, averageMinutes) }}</p>
                </div>
                <UiButton size="sm" variant="ghost" class="-mr-3 shrink-0" @click="emit('clear')">Esvaziar a fila</UiButton>
            </div>
            <ol class="divide-y divide-linha-tabela">
                <li v-for="q in waiting" :key="q.id" class="flex min-h-12 items-center gap-3 py-1.5">
                    <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-canto-sm bg-ink-050 text-xs font-semibold tabular-nums" aria-hidden="true">{{ q.position }}</span>
                    <button type="button" class="min-w-0 flex-1 text-left text-sm hover:underline" :aria-label="`Ver ${nameOf(q.key)} na fila`" @click="emit('open', q)">
                        <span class="block truncate">{{ nameOf(q.key) }}</span>
                        <span class="block text-xs text-ink-700">{{ categoryOf(q.key) }}</span>
                    </button>
                    <button type="button" class="-mr-2 shrink-0 rounded-sm p-2 text-ink-700 hover:bg-ink-050 hover:text-ink-900" :aria-label="`Tirar ${nameOf(q.key)} da fila`" v-tooltip="'Tirar da fila'" @click="emit('cancel', q)"><X :size="20" /></button>
                </li>
            </ol>
        </div>
    </section>
</template>
