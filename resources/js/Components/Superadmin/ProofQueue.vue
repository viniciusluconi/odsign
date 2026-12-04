<script setup lang="ts">
import { ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { RotateCcw } from '@/icons';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import { useFeature } from '@/composables/useFeature';
import { formatDate, formatDateTime, relativeTime } from '@/lib/format';

export interface QueuedProof {
    id: number;
    kind: 'timestamp' | 'seal';
    kind_label: string;
    status: 'pending' | 'failed';
    account: { id: number; name: string } | null;
    envelope: string | null;
    attempts: number;
    error: string | null;
    last_attempt_at: string | null;
    next_attempt_at: string | null;
    created_at: string | null;
}
export interface ProofQueueData { total: number; items: QueuedProof[] }

/**
 * Provas dos envelopes concluídos (carimbo do tempo e selo) pendentes ou com falha: conta, envelope, tentativas e o erro;
 * Reemitir usa o mesmo reprocessamento da página do envelope (a prova emitida nunca muda).
 */
defineProps<{ data: ProofQueueData }>();
const { has } = useFeature();
const busy = ref<number | null>(null);
const reissue = (p: QueuedProof) => router.post(route('superadmin.system.proofs.retry', p.id), {}, { preserveScroll: true, onStart: () => (busy.value = p.id), onFinish: () => (busy.value = null) });
</script>

<template>
    <UiCard :title="`Provas pendentes ou com falha${data.total ? ` (${data.total.toLocaleString('pt-BR')})` : ''}`" description="Carimbo do tempo (FreeTSA) e selo ICP-Brasil dos envelopes concluídos." :padded="false">
        <ul v-if="data.items.length" class="divide-y divide-outline-variant">
            <li v-for="p in data.items" :key="p.id" class="flex min-h-14 flex-wrap items-start gap-x-3 gap-y-2 px-4 py-3 sm:px-6">
                <div class="min-w-[12rem] flex-1">
                    <p class="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm">
                        <span class="font-medium">{{ p.kind_label }}</span>
                        <UiBadge :tone="p.status === 'failed' ? 'danger' : 'warning'">{{ p.status === 'failed' ? 'Com falha' : 'Pendente' }}</UiBadge>
                    </p>
                    <p class="text-xs text-on-surface-variant">
                        <Link v-if="p.account && has('superadmin.accounts')" :href="route('superadmin.accounts.show', p.account.id)" class="font-medium text-on-surface hover:underline">{{ p.account.name }}</Link
                        ><span v-else>{{ p.account?.name ?? 'Conta excluída' }}</span>
                        · envelope <span class="font-medium tabular-nums">{{ p.envelope }}</span> · {{ p.attempts === 1 ? '1 tentativa' : `${p.attempts} tentativas` }}
                        <template v-if="p.last_attempt_at"> · última <span v-tooltip="formatDate(p.last_attempt_at)">{{ relativeTime(p.last_attempt_at) }}</span></template>
                    </p>
                    <p v-if="p.status === 'pending' && p.next_attempt_at" class="text-xs text-on-surface-variant">Próxima tentativa {{ formatDateTime(p.next_attempt_at) }}.</p>
                    <p v-if="p.error" class="mt-1 line-clamp-2 text-xs break-words" :class="p.status === 'failed' ? 'text-danger-600' : 'text-on-surface-variant'" v-tooltip.truncated="p.error">{{ p.error }}</p>
                </div>
                <UiButton size="sm" variant="ghost" class="shrink-0" :loading="busy === p.id" :aria-label="`Reemitir ${p.kind_label} do envelope ${p.envelope}`" @click="reissue(p)"><RotateCcw :size="18" />Reemitir</UiButton>
            </li>
        </ul>
        <p v-else class="px-4 py-5 text-sm text-on-surface-variant sm:px-6">Nenhuma prova pendente ou com falha.</p>
        <p v-if="data.total > data.items.length" class="border-t border-outline-variant px-4 py-3 text-xs text-on-surface-variant sm:px-6">Mostrando as {{ data.items.length }} mais recentes de {{ data.total.toLocaleString('pt-BR') }}.</p>
    </UiCard>
</template>
