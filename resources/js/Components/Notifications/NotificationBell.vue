<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import { Bell, Settings, X } from '@/icons';
import UiTabs from '@/Components/ui/UiTabs.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiTooltip from '@/Components/ui/UiTooltip.vue';
import NotificationList from './NotificationList.vue';
import { applySummary, markAllRead, markSeen, refreshSummary, summary, titleWithCount, useNotificationFeed, type NotificationFilter } from '@/lib/notifications';
import { badgeLabel } from '@/lib/format';
import { PANEL_EVENT } from '@/lib/panels';

/**
 * Sino do cabeçalho (app e Superadmin). O contador mostra as novas desde a última abertura ("9+" a partir de 10) e zera
 * ao abrir o painel, que é a folha dos alertas do console do Firebase, abaixo da barra superior: com 1696 px ou mais,
 * encaixada à direita, empurra o conteúdo e fica aberta enquanto a pessoa usa a página; abaixo disso, vai por cima (as
 * tabelas ficariam espremidas) e também fecha ao clicar fora; no celular, ocupa a largura toda. O X, o sino, o Esc e a navegação fecham sempre.
 * Os contadores chegam a cada página e são consultados a cada minuto com a aba visível (5 min em segundo plano); o
 * título da aba leva o contador, como "(3) Envelopes · ODSign". No "acessar como", tudo fica só para leitura.
 */
const page = usePage();
const readonly = computed(() => !!page.props.auth.impersonating);
const open = ref(false);
const filter = ref<NotificationFilter>('all');
const trigger = ref<HTMLButtonElement | null>(null);
const panel = ref<HTMLElement | null>(null);
const announce = ref('');
const { state: feed, load, more } = useNotificationFeed('all', null, 15);

const label = computed(() => (summary.unseen ? `Notificações, ${summary.unseen === 1 ? '1 nova' : `${summary.unseen} novas`}` : 'Notificações'));
const tabs = computed(() => [
    { key: 'all', label: 'Todas' },
    { key: 'unread', label: 'Não lidas', count: summary.unread || undefined },
]);

// Contadores que vêm com cada página (props compartilhadas).
watch(
    () => page.props.notifications,
    (s) => applySummary(s),
    { immediate: true },
);
watch(
    () => summary.unseen,
    (now, before) => {
        document.title = titleWithCount(document.title);
        if (before !== undefined && now > before) announce.value = now === 1 ? 'Você tem 1 notificação nova.' : `Você tem ${now} notificações novas.`;
    },
);
watch(filter, (f) => {
    feed.filter = f;
    void load();
});

/** Encaixada ao lado do conteúdo: o mesmo corte da folha no workspace.css. */
const docked = () => window.matchMedia('(min-width: 1696px)').matches;

async function show(fromKeyboard: boolean) {
    open.value = true;
    window.dispatchEvent(new CustomEvent(PANEL_EVENT, { detail: 'notificacoes' }));
    await nextTick();
    const initial = fromKeyboard ? panel.value?.querySelector<HTMLElement>('[role="tab"][aria-selected="true"]') : panel.value;
    initial?.focus({ preventScroll: true });
    void load();
    if (!readonly.value) void markSeen();
}
function hide(focusTrigger = false) {
    if (!open.value) return;
    open.value = false;
    if (focusTrigger) trigger.value?.focus();
}
function toggle(event: MouseEvent) {
    if (open.value) hide();
    else void show(event.detail === 0);
}
function onDoc(e: MouseEvent) {
    const t = e.target as Node;
    if (!open.value || docked() || trigger.value?.contains(t) || panel.value?.contains(t)) return;
    // Menus, dicas e a confirmação do Excluir abertos a partir do painel ficam no <body>.
    if ((t as HTMLElement).closest?.('[role="menu"], [role="tooltip"], .ods-modal-backdrop')) return;
    hide();
}
function onKey(e: KeyboardEvent) {
    if (e.key === 'Escape' && open.value) {
        e.preventDefault();
        hide(true);
    }
}
/**
 * O painel fica depois do conteúdo no documento, longe do sino: Shift+Tab no primeiro item volta ao sino (o painel
 * continua aberto) e Tab no último devolve o foco a ele, de onde o Tab segue pela barra; por cima do conteúdo, também
 * fecha (como no UiDropdown).
 */
function onPanelKey(e: KeyboardEvent) {
    if (e.key !== 'Tab' || !panel.value) return;
    const items = Array.from(panel.value.querySelectorAll<HTMLElement>('a[href], button:not([disabled]), [tabindex]')).filter((n) => n.tabIndex >= 0 && n.getClientRects().length > 0);
    const first = items[0];
    const last = items[items.length - 1];
    if (e.shiftKey && document.activeElement === first) {
        e.preventDefault();
        trigger.value?.focus();
    } else if (!e.shiftKey && document.activeElement === last) {
        e.preventDefault();
        if (docked()) trigger.value?.focus();
        else hide(true);
    }
}

// Consulta periódica: 60 s com a aba visível, 5 min em segundo plano; ao voltar para a aba, na hora.
let timer: ReturnType<typeof setTimeout> | undefined;
function schedule() {
    clearTimeout(timer);
    timer = setTimeout(tick, document.visibilityState === 'visible' ? 60_000 : 300_000);
}
async function tick() {
    const before = summary.unseen;
    const s = await refreshSummary();
    // Painel aberto e aviso novo: entra no topo da lista, sem toast, e já conta como visto.
    if (s && open.value && s.unseen > 0 && s.unseen !== before) {
        await load();
        if (!readonly.value) void markSeen();
    }
    schedule();
}
function onPanel(e: Event) {
    if ((e as CustomEvent<string>).detail !== 'notificacoes') hide();
}
function onVisibility() {
    if (document.visibilityState === 'visible') void tick();
    else schedule();
}

const offNavigate = router.on('navigate', () => {
    hide();
    schedule();
});
onMounted(() => {
    document.addEventListener('mousedown', onDoc);
    document.addEventListener('keydown', onKey);
    document.addEventListener('visibilitychange', onVisibility);
    window.addEventListener(PANEL_EVENT, onPanel);
    document.title = titleWithCount(document.title);
    schedule();
});
onBeforeUnmount(() => {
    clearTimeout(timer);
    offNavigate();
    document.removeEventListener('mousedown', onDoc);
    document.removeEventListener('keydown', onKey);
    document.removeEventListener('visibilitychange', onVisibility);
    window.removeEventListener(PANEL_EVENT, onPanel);
});
</script>

<template>
    <div class="relative">
        <button
            ref="trigger"
            type="button"
            class="ods-icon-button relative"
            v-tooltip.bottom="open ? null : 'Notificações'"
            :aria-label="label"
            :aria-expanded="open"
            aria-haspopup="dialog"
            aria-controls="painel-notificacoes"
            @click="toggle"
        >
            <Bell :size="24" />
            <span
                v-if="summary.unseen"
                class="ods-nav-badge"
                aria-hidden="true"
                >{{ badgeLabel(summary.unseen) }}</span
            >
        </button>
        <span class="sr-only" aria-live="polite">{{ announce }}</span>
        <Teleport v-if="open" to="#area-conteudo">
            <aside id="painel-notificacoes" ref="panel" role="dialog" tabindex="-1" aria-label="Notificações" class="ods-notifications" @keydown="onPanelKey">
                <div class="ods-notifications-head">
                    <h2 class="ods-sheet-title">Notificações</h2>
                    <button type="button" class="ods-icon-button" aria-label="Fechar notificações" v-tooltip.bottom="'Fechar'" @click="hide(true)"><X :size="20" /></button>
                </div>
                <UiTabs v-model="filter" :tabs="tabs" label="Filtrar notificações" class="shrink-0" />
                <div class="ods-notifications-tools">
                    <UiTooltip v-if="!readonly" :text="summary.unread ? null : 'Nenhuma notificação não lida.'">
                        <UiButton variant="ghost" :disabled="!summary.unread" @click="markAllRead()">Marcar todas como lidas</UiButton>
                    </UiTooltip>
                    <Link :href="route('settings.notifications')" class="ods-icon-button" aria-label="Preferências de notificação" v-tooltip.bottom="'Preferências'"><Settings :size="20" /></Link>
                </div>
                <div class="ods-notifications-body">
                    <NotificationList :feed="feed" compact :readonly="readonly" @navigate="hide()" @retry="load()" @more="more()" />
                </div>
                <div class="ods-notifications-foot">
                    <UiButton variant="ghost" :href="route('notifications.index')">Ver todas as notificações</UiButton>
                </div>
            </aside>
        </Teleport>
    </div>
</template>
