<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue';
import { ArrowDropDown, Bell, CircleX, Fullscreen, FullscreenExit, Lock, LogOut, MoreVertical, PanelRightClose, PanelRightOpen, Plus, Record, Search, Settings, Terminal, Users, X } from '@/icons';
import UiButton from '@/Components/ui/UiButton.vue';
import UiDropdown, { type MenuItem } from '@/Components/ui/UiDropdown.vue';
import { terminals, type Tab } from '@/lib/cli/layout';
import { shortcutOf } from '@/lib/cli/shortcuts';
import { useCli } from '@/lib/cli/workspace';

/**
 * A barra da CLI: as abas (arrastar muda a ordem, dois cliques renomeiam, o botão do meio fecha) e, à direita, a busca, o painel, as
 * preferências, a tela cheia, o bloqueio e a saída. Tudo o que a CLI faz está no ⋮.
 */
const cli = useCli();
const { layout, ui, state, sessions, actions } = cli;
const line: MenuItem = { divider: true, label: '' };
const hint = (label: string, key: string) => (shortcutOf(key) ? `${label} (${shortcutOf(key)})` : label);
function search() {
    if (ui.searching) cli.focus();
    ui.searching = !ui.searching;
}

const adding = computed(() => ['tab.new', 'tab.here', 'pane.right', 'pane.down'].map((key) => actions.item(key)));
const everything = computed(() => [
    actions.item('app.palette'), line,
    actions.item('text.search'), actions.item('panel.files'), actions.item('panel.commands'), actions.item('panel.history'), line,
    actions.item('pane.zoom'), actions.item('pane.together'), actions.item('text.record'), actions.item('text.save'), line,
    actions.item('view.bigger'), actions.item('view.smaller'), actions.item('view.fullscreen'), line,
    actions.item('app.shortcuts'), actions.item('app.preferences'), actions.item('app.lock'),
]);

// ---------------------------------------------------------------- abas
const inside = (t: Tab) => terminals(t.root).flatMap((id) => sessions.get(id) ?? []);
function look(t: Tab) {
    const all = inside(t).map((s) => s.state);
    const active = t.id === layout.active;
    if (all.some((s) => s.recording !== null)) return { icon: Record, note: 'gravando', tone: 'danger' };
    if (t.together) return { icon: Users, note: 'digitando em todos os painéis', tone: 'warning' };
    if (!active && all.some((s) => s.rang)) return { icon: Bell, note: 'chamou a atenção', tone: 'warning' };
    if (all.some((s) => s.ended)) return { icon: CircleX, note: 'terminou', tone: 'danger' };
    return { icon: Terminal, note: !active && all.some((s) => s.news) ? 'com saída nova' : '', tone: '' };
}
function items(t: Tab): MenuItem[] {
    const index = layout.tabs.indexOf(t);
    const rest = layout.tabs.filter((other) => other !== t);
    return [
        { label: 'Renomear', action: () => (ui.renaming = t.id), hint: 'F2' },
        { label: 'Nova aba nesta pasta', action: () => cli.open({ folder: sessions.get(t.active)?.state.folder }) },
        { label: 'Mover para a esquerda', action: () => cli.moveTab(t.id, index - 1), hidden: index === 0 },
        { label: 'Mover para a direita', action: () => cli.moveTab(t.id, index + 1), hidden: index === layout.tabs.length - 1 },
        line,
        { label: 'Fechar', action: () => cli.closeTab(t), danger: true },
        { label: 'Fechar as outras', action: () => cli.close(rest.flatMap((other) => terminals(other.root))), hidden: !rest.length, danger: true },
    ];
}
function onKey(e: KeyboardEvent, t: Tab) {
    const index = layout.tabs.indexOf(t);
    const to = { ArrowLeft: index - 1, ArrowRight: index + 1, Home: 0, End: layout.tabs.length - 1 }[e.key];
    if (to !== undefined && layout.tabs[to]) {
        e.preventDefault();
        layout.active = layout.tabs[to].id;
        void nextTick(() => strip.value?.querySelector<HTMLElement>('[aria-selected="true"]')?.focus());
    } else if (e.key === 'Delete') cli.closeTab(t);
    else if (e.key === 'F2') ui.renaming = t.id;
}

const strip = ref<HTMLElement>();
watch(() => [layout.active, layout.tabs.length], () => strip.value?.querySelector('[aria-selected="true"]')?.scrollIntoView({ block: 'nearest', inline: 'nearest' }), { flush: 'post' });

const dragged = ref<number | null>(null);
function onOver(e: DragEvent, t: Tab) {
    if (dragged.value === null) return;
    e.preventDefault();
    if (dragged.value !== t.id) cli.moveTab(dragged.value, layout.tabs.indexOf(t));
}

// ---------------------------------------------------------------- nome da aba
const vName = { mounted: (el: HTMLInputElement) => (el.focus(), el.select()) };
function rename(t: Tab, e: Event, keep = true) {
    if (ui.renaming !== t.id) return;
    if (keep) t.name = (e.target as HTMLInputElement).value.trim() || null;
    ui.renaming = null;
    void nextTick(cli.focus);
}
</script>

<template>
    <header class="ods-cli-bar">
        <div ref="strip" class="ods-cli-tabs scrollbar-none" role="tablist" aria-label="Abas">
            <div
                v-for="t in layout.tabs"
                :key="t.id"
                role="presentation"
                class="ods-cli-tab-box"
                :data-active="t.id === layout.active || undefined"
                draggable="true"
                @dragstart="dragged = t.id"
                @dragover="onOver($event, t)"
                @dragend="dragged = null"
                @mousedown.middle.prevent
                @auxclick.middle="cli.closeTab(t)"
                @contextmenu.prevent="cli.popup($event.clientX, $event.clientY, items(t))"
            >
                <input v-if="ui.renaming === t.id" v-name class="ods-cli-tab-name" aria-label="Nome da aba" maxlength="60" :value="t.name ?? cli.labelOf(t)" @blur="rename(t, $event)" @keydown.enter.prevent="rename(t, $event)" @keydown.esc.stop.prevent="rename(t, $event, false)" @keydown.stop />
                <button
                    v-else
                    type="button"
                    role="tab"
                    class="ods-cli-tab"
                    :aria-selected="t.id === layout.active"
                    :tabindex="t.id === layout.active ? 0 : -1"
                    aria-keyshortcuts="Delete F2"
                    @click="cli.activate(t.id)"
                    @dblclick="ui.renaming = t.id"
                    @keydown="onKey($event, t)"
                >
                    <component :is="look(t).icon" :size="20" :data-tone="look(t).tone || undefined" aria-hidden="true" />
                    <span class="truncate">{{ cli.labelOf(t) }}</span>
                    <span v-if="look(t).note" class="sr-only">, {{ look(t).note }}</span>
                    <span v-if="look(t).note === 'com saída nova'" class="ods-cli-news" aria-hidden="true" />
                </button>
                <!-- Só para o mouse: no teclado, Delete fecha a aba em foco. -->
                <button type="button" tabindex="-1" aria-hidden="true" class="ods-icon-button ods-cli-tab-close" @click="cli.closeTab(t)"><X :size="16" /></button>
            </div>
        </div>
        <button v-tooltip.bottom="hint('Nova aba', 'tab.new')" type="button" class="ods-icon-button" aria-label="Nova aba" @click="cli.open()"><Plus :size="20" /></button>
        <UiDropdown :items="adding" label="Abrir outro terminal" align="left">
            <button type="button" class="ods-icon-button" aria-label="Abrir outro terminal"><ArrowDropDown :size="20" /></button>
        </UiDropdown>
        <div class="ods-cli-tools">
            <div class="ods-cli-wide">
                <button v-tooltip.bottom="hint('Buscar', 'text.search')" type="button" class="ods-icon-button" aria-label="Buscar no terminal" :aria-pressed="ui.searching" @click="search"><Search :size="20" /></button>
                <button v-tooltip.bottom="hint('Preferências', 'app.preferences')" type="button" class="ods-icon-button" aria-label="Preferências" @click="actions.run('app.preferences')"><Settings :size="20" /></button>
                <button v-if="cli.canFullscreen" v-tooltip.bottom="hint(state.fullscreen ? 'Sair da tela cheia' : 'Tela cheia', 'view.fullscreen')" type="button" class="ods-icon-button" :aria-label="state.fullscreen ? 'Sair da tela cheia' : 'Tela cheia'" @click="actions.run('view.fullscreen')">
                    <component :is="state.fullscreen ? FullscreenExit : Fullscreen" :size="20" />
                </button>
                <button v-tooltip.bottom="hint('Bloquear', 'app.lock')" type="button" class="ods-icon-button" aria-label="Bloquear a CLI" @click="cli.lock()"><Lock :size="20" /></button>
            </div>
            <button v-tooltip.bottom="'Arquivos, comandos e histórico'" type="button" class="ods-icon-button" aria-label="Painel lateral" :aria-pressed="!!ui.panel" @click="actions.run(`panel.${ui.panel ?? 'files'}`)">
                <component :is="ui.panel ? PanelRightClose : PanelRightOpen" :size="20" />
            </button>
            <UiDropdown :items="everything" label="Mais ações">
                <button type="button" class="ods-icon-button" aria-label="Mais ações"><MoreVertical :size="20" /></button>
            </UiDropdown>
            <UiButton size="sm" variant="tonal" class="ods-cli-leave" aria-label="Sair da CLI" @click="cli.leave()"><LogOut :size="18" /><span>Sair</span></UiButton>
        </div>
    </header>
</template>
