<script setup lang="ts">
import { computed } from 'vue';
import { Bell, CheckCheck } from '@/icons';
import ConfirmDialog from '@/Components/ConfirmDialog.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiEmptyState from '@/Components/ui/UiEmptyState.vue';
import NotificationItem from './NotificationItem.vue';
import { useConfirm } from '@/composables/useConfirm';
import { dateGroup, remove, type AppNotification, type FeedState } from '@/lib/notifications';

/**
 * Lista da central de notificações: cartões na folha do sino (`compact`) e linhas na página, com os avisos agrupados por
 * dia (Hoje, Ontem, Últimos 7 dias, Mais antigas; na folha, os dias só para o leitor de tela), os avisos fantasmas no
 * primeiro carregamento, o erro de rede diferente de "nada por aqui" e o "Carregar mais".
 */
const props = defineProps<{ feed: FeedState; compact?: boolean; readonly?: boolean }>();
const emit = defineEmits<{ navigate: []; retry: []; more: [] }>();

/** Excluir é definitivo: confirma antes, com o aviso escolhido à vista. */
const { request, ask } = useConfirm();
function confirmRemove(n: AppNotification) {
    ask({
        title: 'Excluir a notificação?',
        details: [{ label: 'Notificação', value: n.title }],
        body: 'Ela sai de vez. Não dá para desfazer.',
        confirm: 'Excluir',
        danger: true,
        run: (done) => void remove(n).then(done),
    });
}

const groups = computed(() => {
    const out: { label: string; items: AppNotification[] }[] = [];
    for (const n of props.feed.items) {
        const label = dateGroup(n.created_at);
        const last = out[out.length - 1];
        if (last?.label === label) last.items.push(n);
        else out.push({ label, items: [n] });
    }
    return out;
});

const empty = computed(
    () =>
        ({
            all: { icon: Bell, title: 'Nenhuma notificação por aqui', text: 'Aberturas, assinaturas, prazos e avisos da conta aparecem aqui assim que acontecerem.' },
            unread: { icon: CheckCheck, title: 'Tudo em dia', text: 'Você não tem notificações não lidas.' },
        })[props.feed.filter],
);
</script>

<template>
    <div :aria-busy="feed.loading">
        <ul v-if="feed.loading || (!feed.loaded && !feed.error)" class="ods-notice-list" :class="{ 'ods-notice-list--cards': compact }" aria-label="Carregando notificações">
            <li v-for="i in 3" :key="i" class="ods-notice animate-pulse" :class="{ 'ods-notice--card': compact }">
                <span class="ods-notice-icon" />
                <span class="ods-notice-meta"><span class="ods-notice-ghost w-24" /></span>
                <span class="ods-notice-text"><span class="ods-notice-ghost w-2/3" /><span class="ods-notice-ghost mt-2 w-11/12" /></span>
            </li>
        </ul>
        <div v-else-if="feed.error" class="flex flex-col items-center gap-3 px-6 py-10 text-center">
            <p class="text-sm text-on-surface-variant">Não foi possível carregar as notificações.</p>
            <UiButton variant="secondary" @click="emit('retry')">Tentar de novo</UiButton>
        </div>
        <UiEmptyState v-else-if="!feed.items.length" compact :title="empty.title" :description="empty.text">
            <template #icon><component :is="empty.icon" :size="48" /></template>
        </UiEmptyState>
        <template v-else>
            <template v-for="g in groups" :key="g.label">
                <component :is="compact ? 'h3' : 'h2'" class="ods-notice-day" :class="{ 'sr-only': compact }">{{ g.label }}</component>
                <ul class="ods-notice-list" :class="{ 'ods-notice-list--cards': compact }">
                    <NotificationItem v-for="n in g.items" :key="n.id" :notification="n" :compact="compact" :readonly="readonly" @navigate="emit('navigate')" @remove="confirmRemove(n)" />
                </ul>
            </template>
            <div v-if="feed.next" class="px-4 py-2 text-center">
                <UiButton variant="ghost" :loading="feed.loadingMore" @click="emit('more')">Carregar mais</UiButton>
            </div>
        </template>
        <ConfirmDialog v-model:request="request" />
    </div>
</template>
