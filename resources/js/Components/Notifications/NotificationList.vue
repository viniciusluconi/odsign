<script setup lang="ts">
import { computed } from 'vue';
import { Archive, Bell, CheckCheck } from '@/icons';
import UiButton from '@/Components/ui/UiButton.vue';
import NotificationItem from './NotificationItem.vue';
import { dateGroup, type AppNotification, type FeedState } from '@/lib/notifications';

/**
 * Lista da central de notificações (painel do sino e página): avisos agrupados por dia (Hoje, Ontem, Últimos 7 dias,
 * Mais antigas), linhas fantasmas no primeiro carregamento, erro de rede diferente de "nada por aqui" e "Carregar mais".
 */
const props = defineProps<{ feed: FeedState; compact?: boolean; readonly?: boolean; showCategory?: boolean }>();
const emit = defineEmits<{ navigate: []; retry: []; more: [] }>();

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
            archived: { icon: Archive, title: 'Nada arquivado', text: 'Arquive o que já resolveu para manter a caixa de entrada só com o que falta fazer.' },
        })[props.feed.filter],
);
</script>

<template>
    <div :aria-busy="feed.loading">
        <ul v-if="!feed.loaded && (feed.loading || !feed.error)" aria-label="Carregando notificações">
            <li v-for="i in 3" :key="i" class="flex gap-3 px-4 py-3">
                <span class="h-10 w-10 shrink-0 animate-pulse rounded-full bg-ink-050" />
                <span class="flex-1 space-y-2 pt-1">
                    <span class="block h-3.5 w-11/12 animate-pulse rounded-sm bg-ink-050" />
                    <span class="block h-3.5 w-2/3 animate-pulse rounded-sm bg-ink-050" />
                    <span class="block h-3 w-16 animate-pulse rounded-sm bg-ink-050" />
                </span>
            </li>
        </ul>
        <div v-else-if="feed.error && !feed.items.length" class="flex flex-col items-center gap-3 px-6 py-10 text-center">
            <p class="text-sm text-ink-700">Não foi possível carregar as notificações.</p>
            <UiButton size="sm" variant="secondary" @click="emit('retry')">Tentar de novo</UiButton>
        </div>
        <div v-else-if="!feed.items.length" class="flex flex-col items-center px-6 py-10 text-center">
            <span class="mb-3 flex h-14 w-14 items-center justify-center rounded-full bg-ink-050 text-ink-700"><component :is="empty.icon" :size="28" /></span>
            <p class="text-base font-medium text-ink-900">{{ empty.title }}</p>
            <p class="mt-1 max-w-xs text-sm text-ink-700">{{ empty.text }}</p>
        </div>
        <template v-else>
            <section v-for="g in groups" :key="g.label" :aria-label="g.label">
                <h3 class="px-4 pt-3 pb-1 font-sans text-xs font-semibold tracking-wide text-ink-700 uppercase">{{ g.label }}</h3>
                <ul>
                    <NotificationItem v-for="n in g.items" :key="n.id" :notification="n" :compact="compact" :readonly="readonly" :show-category="showCategory" @navigate="emit('navigate')" />
                </ul>
            </section>
            <div v-if="feed.next" class="px-4 py-3 text-center">
                <UiButton size="sm" variant="ghost" :loading="feed.loadingMore" @click="emit('more')">Carregar mais</UiButton>
            </div>
        </template>
    </div>
</template>
