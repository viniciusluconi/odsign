<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import { Bell, CheckCheck, Settings, X } from '@/icons';
import UiTabs from '@/Components/ui/UiTabs.vue';
import NotificationList from './NotificationList.vue';
import { applySummary, markAllRead, markSeen, refreshSummary, summary, titleWithCount, useNotificationFeed, type NotificationFilter } from '@/lib/notifications';
import { badgeLabel } from '@/lib/format';
import { PANEL_EVENT } from '@/lib/support';

/**
 * Sino do cabeçalho (app e Superadmin). O contador mostra as novas desde a última abertura ("9+" a partir de 10) e zera
 * ao abrir o painel; cada aviso continua não lido até ser aberto. O painel é lateral: encostado na borda direita da
 * tela, logo abaixo do cabeçalho (que continua visível, com o sino para fechar) e com a altura toda, descendo de trás do
 * cabeçalho (fica numa camada abaixo dele, z-20 contra z-30); no celular ocupa a largura toda. No topo, na mesma linha,
 * as abas Todas e Não lidas e os botões "Marcar todas como lidas", preferências e fechar (sem título); no pé, o link
 * para a página completa; fecha no X, no Esc, num clique fora, ao navegar ou quando o painel Ajuda abre (abrir o
 * sino fecha a Ajuda: os dois ficam no mesmo lugar).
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

const WIDTH = 416;
/**
 * Encostado na borda direita, da linha de baixo do cabeçalho até o fim da tela. O cabeçalho do Superadmin rola com a
 * página no computador e o aviso do "acessar como" fica acima do cabeçalho: o topo acompanha a rolagem.
 */
function place() {
    const header = (trigger.value?.closest('header') ?? trigger.value)?.getBoundingClientRect();
    if (!header) return;
    const top = `${Math.max(0, Math.round(header.bottom))}px`;
    const vw = document.documentElement.clientWidth;
    pos.value = vw < 640 ? { top, left: '0px', right: '0px', bottom: '0px' } : { top, right: '0px', bottom: '0px', width: `${Math.min(WIDTH, vw)}px` };
}
function onScroll(e: Event) {
    if (open.value && !panel.value?.contains(e.target as Node)) place();
}

async function show() {
    place();
    open.value = true;
    window.dispatchEvent(new CustomEvent(PANEL_EVENT, { detail: 'notificacoes' }));
    await nextTick();
    // Foco na aba ativa (o painel mantém a sombra; quem usa teclado começa pelas abas).
    panel.value?.querySelector<HTMLElement>('[role="tab"][aria-selected="true"]')?.focus();
    void load();
    if (!readonly.value) void markSeen();
}
function hide(focusTrigger = false) {
    if (!open.value) return;
    open.value = false;
    if (focusTrigger) trigger.value?.focus();
}
function toggle() {
    if (open.value) hide();
    else void show();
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
    const items = Array.from(panel.value.querySelectorAll<HTMLElement>('a[href], button:not([disabled]), [tabindex]:not([tabindex="-1"])')).filter((n) => n.getClientRects().length > 0);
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
            class="relative rounded-sm p-2 hover:bg-ink-050"
            :class="open ? 'bg-ink-050 text-ink-900' : 'text-ink-700'"
            :aria-label="label"
            :aria-expanded="open"
            aria-haspopup="dialog"
            aria-controls="painel-notificacoes"
            @click="toggle"
        >
            <Bell :size="24" />
            <span
                v-if="summary.unseen"
                class="absolute top-1 right-1 flex h-[18px] min-w-[18px] items-center justify-center rounded-full bg-accent-600 px-1 text-[11px] leading-none font-semibold text-white ring-2 ring-white"
                aria-hidden="true"
                >{{ badgeLabel(summary.unseen) }}</span
            >
        </button>
        <span class="sr-only" aria-live="polite">{{ announce }}</span>
        <Teleport to="body">
            <Transition
                enter-from-class="-translate-y-full"
                leave-to-class="-translate-y-full"
                enter-active-class="transition-transform duration-200 ease-out motion-reduce:transition-none"
                leave-active-class="transition-transform duration-150 ease-in motion-reduce:transition-none"
            >
                <aside
                    v-if="open"
                    id="painel-notificacoes"
                    ref="panel"
                    role="dialog"
                    aria-label="Notificações"
                    class="fixed z-20 flex flex-col overflow-hidden bg-white shadow-menu sm:border-l sm:border-ink-100"
                    :style="pos"
                    @keydown="onPanelKey"
                >
                    <!-- Abas e botões na mesma linha, sobre a divisória das abas (a borda é da linha inteira). -->
                    <div class="flex shrink-0 items-end gap-2 border-b border-ink-100 px-4 pt-2">
                        <UiTabs v-model="filter" :tabs="tabs" class="min-w-0 flex-1 border-b-0!" />
                        <!-- Botões de 32 px com a área de toque de 40 (ods-hit); gap-2 para as áreas não se sobreporem. -->
                        <div class="-mr-1.5 flex shrink-0 items-center gap-2 pb-2">
                            <button
                                v-if="!readonly"
                                type="button"
                                class="ods-hit rounded-sm p-1.5 text-ink-700 hover:bg-ink-050 hover:text-ink-900 disabled:opacity-40"
                                :disabled="!summary.unread"
                                aria-label="Marcar todas como lidas"
                                v-tooltip.bottom="summary.unread ? 'Marcar todas como lidas' : null"
                                @click="markAllRead()"
                            >
                                <CheckCheck :size="20" />
                            </button>
                            <Link :href="route('settings.notifications')" class="ods-hit rounded-sm p-1.5 text-ink-700 hover:bg-ink-050 hover:text-ink-900" aria-label="Preferências de notificação" v-tooltip.bottom="'Preferências'">
                                <Settings :size="20" />
                            </Link>
                            <button type="button" class="ods-hit rounded-sm p-1.5 text-ink-700 hover:bg-ink-050 hover:text-ink-900" aria-label="Fechar notificações" v-tooltip.bottom="'Fechar'" @click="hide(true)"><X :size="20" /></button>
                        </div>
                    </div>
                    <div class="min-h-0 flex-1 overflow-y-auto overscroll-contain pb-1">
                        <NotificationList :feed="feed" compact :readonly="readonly" @navigate="hide()" @retry="load()" @more="more()" />
                    </div>
                    <div class="shrink-0 border-t border-ink-100 px-4 py-3 text-center">
                        <Link :href="route('notifications.index')" class="text-sm font-medium text-accent-600 hover:underline">Ver todas as notificações</Link>
                    </div>
                </aside>
            </Transition>
        </Teleport>
    </div>
</template>
