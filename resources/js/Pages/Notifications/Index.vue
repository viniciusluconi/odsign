<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
import { Head, usePage } from '@inertiajs/vue3';
import { Bell, CheckCheck, Mail, Settings, Trash2 } from '@/icons';
import AppLayout from '@/Layouts/AppLayout.vue';
import UiPageHeader from '@/Components/ui/UiPageHeader.vue';
import UiPageTabs from '@/Components/ui/UiPageTabs.vue';
import UiFilterBar from '@/Components/ui/UiFilterBar.vue';
import UiListPanel from '@/Components/ui/UiListPanel.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiFilterMenu from '@/Components/ui/UiFilterMenu.vue';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiTooltip from '@/Components/ui/UiTooltip.vue';
import NotificationList from '@/Components/Notifications/NotificationList.vue';
import { deleteRead, markAllRead, markSeen, summary, useNotificationFeed, type NotificationFilter } from '@/lib/notifications';

/**
 * Página "Notificações": a caixa de entrada completa do sino, com Todas e Não lidas, filtro por categoria,
 * "Marcar todas como lidas" (com Desfazer) e "Excluir lidas" (de vez, sem Desfazer). A aba e a categoria ficam no endereço. Abas, filtro e
 * lista num painel só, como em Envelopes (UiPageTabs → UiFilterBar → UiListPanel).
 */
const props = defineProps<{ categories: { key: string; label: string }[]; filter: NotificationFilter; category: string | null }>();
const page = usePage();
const readonly = computed(() => !!page.props.auth.impersonating);
// Um endereço antigo com ?filter=archived abre em Todas (as Arquivadas saíram: Excluir é definitivo).
const filter = ref<NotificationFilter>(props.filter === 'unread' ? 'unread' : 'all');
const category = ref<string | null>(props.category);
const { state: feed, load, more } = useNotificationFeed(filter.value, props.category, 25);

const tabs = computed(() => [
    { key: 'all', label: 'Todas', icon: Bell },
    { key: 'unread', label: 'Não lidas', icon: Mail, count: summary.unread || undefined },
]);
const categoryOptions = computed(() => [{ value: null, label: 'Todas as categorias' }, ...props.categories.map((c) => ({ value: c.key, label: c.label }))]);

watch([filter, category], ([f, c]) => {
    feed.filter = f;
    feed.category = c;
    const params = new URLSearchParams();
    if (f !== 'all') params.set('filter', f);
    if (c) params.set('category', c);
    const qs = params.toString();
    window.history.replaceState(window.history.state, '', `${route('notifications.index')}${qs ? `?${qs}` : ''}`);
    void load();
});

onMounted(() => {
    void load();
    if (!readonly.value) void markSeen();
});
</script>

<template>
    <Head title="Notificações" />
    <AppLayout>
        <div class="ods-page">
            <!-- Cabeçalho só com as preferências; as ações sobre a lista ficam na linha do filtro, logo acima dela. -->
            <UiPageHeader title="Notificações">
                <UiButton size="sm" variant="ghost" :href="route('settings.notifications')"><Settings :size="18" />Preferências</UiButton>
            </UiPageHeader>
            <UiAlert v-if="readonly" tone="info" class="mt-6">No "acessar como" as notificações ficam só para leitura: nada é marcado como lido nem excluído.</UiAlert>
            <UiPageTabs v-model="filter" class="mt-6" :tabs="tabs" label="Filtrar notificações" />
            <UiFilterBar v-if="categories.length > 1 || !readonly">
                <UiFilterMenu v-if="categories.length > 1" v-model="category" label="Categoria" :options="categoryOptions" placeholder="Todas as categorias" />
                <div v-if="!readonly" class="ml-auto flex flex-wrap items-center gap-1">
                    <UiTooltip :text="summary.unread ? null : 'Nenhuma notificação não lida.'">
                        <UiButton size="sm" variant="ghost" :disabled="!summary.unread" @click="markAllRead(category)"><CheckCheck :size="18" />Marcar todas como lidas</UiButton>
                    </UiTooltip>
                    <UiButton size="sm" variant="ghost" @click="deleteRead(category)"><Trash2 :size="18" />Excluir lidas</UiButton>
                </div>
            </UiFilterBar>
            <UiListPanel class="py-1">
                <NotificationList :feed="feed" :readonly="readonly" show-category @retry="load()" @more="more()" />
            </UiListPanel>
            <p class="mt-3 text-xs text-on-surface-variant">As notificações ficam disponíveis por 90 dias. O histórico completo de cada envelope continua na trilha de auditoria.</p>
        </div>
    </AppLayout>
</template>
