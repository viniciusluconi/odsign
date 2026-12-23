<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
import { Head, usePage } from '@inertiajs/vue3';
import { CheckCheck, Settings, Trash2 } from '@/icons';
import AppLayout from '@/Layouts/AppLayout.vue';
import UiPageHeader from '@/Components/ui/UiPageHeader.vue';
import UiPageTabs from '@/Components/ui/UiPageTabs.vue';
import UiFilterBar from '@/Components/ui/UiFilterBar.vue';
import UiListPanel from '@/Components/ui/UiListPanel.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiFilterMenu from '@/Components/ui/UiFilterMenu.vue';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiTooltip from '@/Components/ui/UiTooltip.vue';
import ConfirmDialog from '@/Components/ConfirmDialog.vue';
import NotificationList from '@/Components/Notifications/NotificationList.vue';
import { useConfirm } from '@/composables/useConfirm';
import { deleteRead, markAllRead, markSeen, summary, useNotificationFeed, type NotificationFilter } from '@/lib/notifications';

/**
 * Página "Notificações": a caixa de entrada completa do sino, com Todas e Não lidas, filtro por categoria,
 * "Marcar todas como lidas" (com Desfazer) e "Excluir lidas" (de vez, sem Desfazer). A aba e a categoria ficam no endereço. Abas, filtro e
 * lista num painel só, como em Envelopes (UiPageTabs → UiFilterBar → UiListPanel).
 */
const props = defineProps<{ categories: { key: string; label: string }[]; filter: NotificationFilter; category: string | null }>();
const page = usePage();
const readonly = computed(() => !!page.props.auth.impersonating);
// O endereço vale mais que as props: no Voltar do navegador, o Inertia monta a página com as da primeira visita. Um endereço
// antigo com ?filter=archived abre em Todas (as Arquivadas saíram: Excluir é definitivo).
const url = new URLSearchParams(window.location.search);
const tab = ref<NotificationFilter>(url.get('filter') === 'unread' ? 'unread' : 'all');
const topic = ref<string | null>(props.categories.find((c) => c.key === url.get('category'))?.key ?? null);
const { state: feed, load, more } = useNotificationFeed(tab.value, topic.value, 25);

const tabs = computed(() => [
    { key: 'all', label: 'Todas' },
    { key: 'unread', label: 'Não lidas', count: summary.unread || undefined },
]);
const categoryOptions = computed(() => [{ value: null, label: 'Todas' }, ...props.categories.map((c) => ({ value: c.key, label: c.label }))]);

const { request, ask } = useConfirm();
function confirmDeleteRead() {
    const category = props.categories.find((c) => c.key === topic.value)?.label;
    ask({
        title: 'Excluir as notificações lidas?',
        body: `Todas as que você já leu${category ? ` na categoria ${category}` : ''} saem de vez. Não dá para desfazer.`,
        confirm: 'Excluir',
        danger: true,
        run: (done) => void deleteRead(topic.value).then(done),
    });
}

watch([tab, topic], ([f, c]) => {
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
                <UiButton variant="ghost" :href="route('settings.notifications')"><Settings :size="18" />Preferências</UiButton>
            </UiPageHeader>
            <UiAlert v-if="readonly" tone="info" class="mb-6">No "acessar como" as notificações ficam só para leitura: nada é marcado como lido nem excluído.</UiAlert>
            <UiPageTabs v-model="tab" :tabs="tabs" label="Filtrar notificações" />
            <UiFilterBar v-if="categories.length > 1 || !readonly">
                <UiFilterMenu v-if="categories.length > 1" v-model="topic" label="Categoria" :options="categoryOptions" placeholder="Todas" />
                <div v-if="!readonly" class="ods-filter-actions">
                    <UiTooltip :text="summary.unread ? null : 'Nenhuma notificação não lida.'">
                        <UiButton variant="ghost" :disabled="!summary.unread" @click="markAllRead(topic)"><CheckCheck :size="18" />Marcar todas como lidas</UiButton>
                    </UiTooltip>
                    <UiButton variant="ghost" @click="confirmDeleteRead"><Trash2 :size="18" />Excluir lidas</UiButton>
                </div>
            </UiFilterBar>
            <UiListPanel class="py-2">
                <NotificationList :feed="feed" :readonly="readonly" @retry="load()" @more="more()" />
            </UiListPanel>
            <p class="mt-3 text-xs text-on-surface-variant">As notificações ficam disponíveis por 90 dias. O histórico completo de cada envelope continua na trilha de auditoria.</p>
        </div>
        <ConfirmDialog v-model:request="request" />
    </AppLayout>
</template>
