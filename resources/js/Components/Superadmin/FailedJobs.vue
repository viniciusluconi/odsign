<script setup lang="ts">
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { RotateCcw, Trash2 } from '@/icons';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import { formatDate, formatDateTime, relativeTime } from '@/lib/format';
import ConfirmDialog from '@/Components/ConfirmDialog.vue';
import { useConfirm } from '@/composables/useConfirm';

export interface FailedJob { id: number; uuid: string; queue: string; job: string; error: string; failed_at: string | null }
export interface FailedJobsData { total: number; items: FailedJob[] }

/** Jobs com falha da fila (failed_jobs): quando, qual, a fila e o erro resumido; Reprocessar e Descartar por linha. */
const props = defineProps<{ data: FailedJobsData }>();
const { request: confirmRequest, ask } = useConfirm();
const busy = ref<string | null>(null);
const opts = (uuid: string) => ({ preserveScroll: true, onStart: () => (busy.value = uuid), onFinish: () => (busy.value = null) });
const retry = (j: FailedJob) => router.post(route('superadmin.system.jobs.retry', j.uuid), {}, opts(j.uuid));
function discard(j: FailedJob) {
    ask({
        title: 'Descartar o job com falha?',
        details: [
            { label: 'Job', value: j.job },
            { label: 'Fila', value: j.queue },
            { label: 'Falhou', value: formatDateTime(j.failed_at) },
        ],
        body: ['O job sai da lista e não roda mais: o que ele faria (e-mail, mensagem, webhook) não acontece. Não dá para desfazer.'],
        confirm: 'Descartar job',
        danger: true,
        run: (done) => router.delete(route('superadmin.system.jobs.forget', j.uuid), { preserveScroll: true, onFinish: done }),
    });
}
function retryAll() {
    const n = props.data.total;
    ask({
        title: 'Reprocessar todos os jobs com falha?',
        body: [`${n === 1 ? 'O job volta' : `Os ${n.toLocaleString('pt-BR')} jobs voltam`} para a fila e rodam de novo agora: e-mails, mensagens de WhatsApp e SMS e webhooks podem sair outra vez.`],
        confirm: 'Reprocessar todos',
        run: (done) => router.post(route('superadmin.system.action', 'retry-failed'), {}, { preserveScroll: true, onFinish: done }),
    });
}
</script>

<template>
    <UiCard :title="`Jobs com falha${data.total ? ` (${data.total.toLocaleString('pt-BR')})` : ''}`" description="Tarefas da fila que falharam de vez: reprocesse depois de corrigir a causa ou descarte." :padded="false">
        <template v-if="data.total" #actions>
            <UiButton size="sm" @click="retryAll"><RotateCcw :size="18" />Reprocessar todos</UiButton>
        </template>
        <ul v-if="data.items.length" class="divide-y divide-outline-variant">
            <li v-for="j in data.items" :key="j.uuid" class="flex min-h-14 flex-wrap items-start gap-x-3 gap-y-2 px-4 py-3 sm:px-6">
                <div class="min-w-[12rem] flex-1">
                    <p class="text-sm font-medium break-words">{{ j.job }} <span class="font-normal text-on-surface-variant">· fila {{ j.queue }}</span></p>
                    <p class="text-xs text-on-surface-variant" v-tooltip="formatDate(j.failed_at)">{{ relativeTime(j.failed_at) }}</p>
                    <p class="mt-1 line-clamp-2 text-xs break-words text-danger-600" v-tooltip.truncated="j.error">{{ j.error || 'Sem a mensagem do erro.' }}</p>
                </div>
                <div class="flex shrink-0 gap-1">
                    <UiButton size="sm" variant="ghost" :loading="busy === j.uuid" :aria-label="`Reprocessar ${j.job}`" @click="retry(j)"><RotateCcw :size="18" /><span class="hidden sm:inline">Reprocessar</span></UiButton>
                    <UiButton size="sm" variant="ghost" icon :aria-label="`Descartar ${j.job}`" v-tooltip="'Descartar'" @click="discard(j)"><Trash2 :size="18" /></UiButton>
                </div>
            </li>
        </ul>
        <p v-else class="px-4 py-5 text-sm text-on-surface-variant sm:px-6">Nenhum job com falha.</p>
        <p v-if="data.total > data.items.length" class="border-t border-outline-variant px-4 py-3 text-xs text-on-surface-variant sm:px-6">Mostrando os {{ data.items.length }} mais recentes de {{ data.total.toLocaleString('pt-BR') }}.</p>
        <ConfirmDialog v-model:request="confirmRequest" />
    </UiCard>
</template>
