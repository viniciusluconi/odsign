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
 * ao abrir o painel. O painel encosta à direita, abaixo do cabeçalho, e ocupa a largura disponível no celular.
 * O feed mantém os estados visto e lido e fecha junto com a navegação.
 * Os contadores chegam a cada página e são consultados a cada minuto com a aba visível (5 min em segundo plano); o
 * título da aba leva o contador, como "(3) Envelopes · ODSign". No "acessar como", tudo fica só para leitura.
 */
const page = usePage();
const readonly = computed(() => !!page.props.auth.impersonating);
const open = ref(false);
const filter = ref<NotificationFilter>('all');
const trigger = ref<HTMLButtonElement | null>(null);
const panel = ref<HTMLElement | null>(null);
const pos = ref<Record<string, string>>({});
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

// Painel lateral das notificações: no computador, à esquerda da coluna da direita (como o do console do Firebase), do
// topo ao pé com 8 px de folga; no celular, abaixo da barra superior, na largura toda.
function place() {
    const vw = document.documentElement.clientWidth;
    const rail = trigger.value?.closest('.ods-railbar')?.getBoundingClientRect();
    if (rail) {
        pos.value = { top: '8px', right: Math.round(vw - rail.left + 8) + 'px', bottom: '8px', width: Math.min(448, vw - 16) + 'px' };
        return;
    }
    const header = trigger.value?.closest('header')?.getBoundingClientRect();
    if (!header) return;
    const mobile = vw < 640;
    const top = Math.max(0, Math.round(header.bottom));
    const width = mobile ? vw : Math.min(448, vw - 16);
    const inset = mobile ? '0px' : '8px';
    pos.value = { top: top + 'px', right: inset, bottom: inset, width: width + 'px' };
}
function onScroll(e: Event) {
    if (open.value && !panel.value?.contains(e.target as Node)) place();
}

async function show(fromKeyboard: boolean) {
    place();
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
    if (!open.value || trigger.value?.contains(t) || panel.value?.contains(t)) return;
    // Menus e dicas abertos a partir do painel ficam no <body>.
    if ((t as HTMLElement).closest?.('[role="menu"], [role="tooltip"]')) return;
    hide();
}
function onKey(e: KeyboardEvent) {
    if (e.key === 'Escape' && open.value) {
        e.preventDefault();
        hide(true);
    }
}
/**
 * O painel fica no fim do <body>: o Tab depois do último item sairia da página, e o Shift+Tab no primeiro não voltava ao
 * sino. Shift+Tab no primeiro volta ao sino (o painel continua aberto); Tab no último fecha e devolve o foco ao sino,
 * de onde o Tab segue pelo cabeçalho (como no UiDropdown).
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
        hide(true);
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
    window.addEventListener('resize', place);
    window.addEventListener('scroll', onScroll, { capture: true, passive: true });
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
    window.removeEventListener('resize', place);
    window.removeEventListener('scroll', onScroll, { capture: true });
});
</script>

<template>
    <div class="relative">
        <button
            ref="trigger"
            type="button"
            class="ods-icon-button relative"
            v-tooltip.left="open ? null : 'Notificações'"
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
        <Teleport to="body">
            <Transition
                enter-from-class="-translate-y-1 opacity-0"
                leave-to-class="-translate-y-1 opacity-0"
                enter-active-class="transition duration-150 ease-out motion-reduce:transition-none"
                leave-active-class="transition duration-100 ease-in motion-reduce:transition-none"
            >
                <aside
                    v-if="open"
                    id="painel-notificacoes"
                    ref="panel"
                    role="dialog"
                    tabindex="-1"
                    aria-label="Notificações"
                    class="ods-notifications fixed flex flex-col overflow-hidden"
                    :style="pos"
                    @keydown="onPanelKey"
                >
                    <div class="flex shrink-0 flex-wrap items-center justify-between gap-2 px-6 pt-5 pb-1">
                        <h2 class="ods-sheet-title">Notificações</h2>
                        <UiTooltip v-if="!readonly" :text="summary.unread ? null : 'Nenhuma notificação não lida.'">
                            <UiButton variant="ghost" size="sm" :disabled="!summary.unread" @click="markAllRead()">Marcar todas como lidas</UiButton>
                        </UiTooltip>
                    </div>
                    <div class="flex shrink-0 items-end gap-2 border-b border-outline-variant px-4 pt-1">
                        <UiTabs v-model="filter" :tabs="tabs" label="Filtrar notificações" class="min-w-0 flex-1 border-b-0!" />
                        <div class="flex shrink-0 items-center gap-1 pb-1">
                            <Link :href="route('settings.notifications')" class="ods-icon-button" aria-label="Preferências de notificação" v-tooltip.bottom="'Preferências'">
                                <Settings :size="20" />
                            </Link>
                            <button type="button" class="ods-icon-button" aria-label="Fechar notificações" v-tooltip.bottom="'Fechar'" @click="hide(true)"><X :size="20" /></button>
                        </div>
                    </div>
                    <div class="min-h-0 flex-1 overflow-y-auto overscroll-contain px-4 py-2">
                        <NotificationList :feed="feed" compact :readonly="readonly" @navigate="hide()" @retry="load()" @more="more()" />
                    </div>
                    <div class="shrink-0 border-t border-outline-variant px-4 py-2 text-right">
                        <UiButton variant="ghost" :href="route('notifications.index')">Ver todas as notificações</UiButton>
                    </div>
                </aside>
            </Transition>
        </Teleport>
    </div>
</template>
