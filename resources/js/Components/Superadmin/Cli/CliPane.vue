<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { ArrowDown, Maximize, Minimize, Users, X } from '@/icons';
import UiButton from '@/Components/ui/UiButton.vue';
import UiProgress from '@/Components/ui/UiProgress.vue';
import { preferences } from '@/lib/cli/preferences';
import { droppedOf, hasFiles } from '@/lib/cli/transfers';
import { useCli } from '@/lib/cli/workspace';
import CliSearch from './CliSearch.vue';

/** Um terminal na tela, com o cabeçalho quando a aba está dividida, a busca, o aviso de que terminou e o menu do botão direito. */
const props = defineProps<{ id: number }>();
const cli = useCli();
const { tab, divided, ui, sessions, actions } = cli;
const session = sessions.get(props.id)!;
const { state } = session;
const box = ref<HTMLElement>();
const active = computed(() => tab.value?.active === props.id);
const over = ref(false);
const name = computed(() => (state.busy && state.process ? state.process : state.folder || 'Terminal'));
const ended = computed(() => {
    const code = state.ended?.code ?? 0;
    return code < 0 ? `O servidor derrubou este terminal (sinal ${-code}).` : `Este terminal terminou${code ? `, com o código ${code}` : ''}.`;
});

let settle: ReturnType<typeof setTimeout> | undefined;
const observer = new ResizeObserver(() => {
    clearTimeout(settle);
    settle = setTimeout(() => session.fit(), 60); // o programa redesenha a cada tamanho novo: só o final conta
});
onMounted(() => {
    void cli.place(props.id, box.value!);
    observer.observe(box.value!);
});
onBeforeUnmount(() => {
    clearTimeout(settle);
    observer.disconnect();
    session.unmount(box.value!);
});

function onDrop(e: DragEvent) {
    over.value = false;
    cli.select(props.id);
    cli.drop(session, droppedOf(e.dataTransfer));
}
function onMenu(e: MouseEvent) {
    if (e.shiftKey) return; // com Shift, o menu do navegador
    e.preventDefault();
    cli.select(props.id);
    if (session.term.modes.mouseTrackingMode !== 'none') return; // o programa em uso cuida do mouse
    if (preferences.rightClick === 'paste') {
        if (!session.term.hasSelection()) return void cli.pasteClipboard();
        void cli.copy(session.term.getSelection());
        return session.term.clearSelection();
    }
    const line = { divider: true, label: '' };
    cli.popup(e.clientX, e.clientY, [
        actions.item('text.copy', { disabled: !session.term.hasSelection() }), actions.item('text.paste'), actions.item('text.all'), actions.item('text.search'), line,
        actions.item('pane.right'), actions.item('pane.down'), actions.item('pane.zoom', { checked: undefined, label: tab.value?.zoomed ? 'Voltar aos painéis' : 'Ampliar este painel' }), line,
        actions.item('text.clear'), actions.item('text.save'), line,
        actions.item('pane.close', { danger: true }),
    ]);
}
</script>

<template>
    <section class="ods-cli-pane" :aria-label="`Terminal: ${name}`" :data-active="(divided && active) || undefined" @focusin="cli.select(id)" @contextmenu="onMenu">
        <header v-if="divided" class="ods-cli-pane-head" @mousedown.prevent="cli.select(id), cli.focus()">
            <Users v-if="tab?.together" :size="16" class="mr-2" data-tone="warning" aria-hidden="true" />
            <span class="min-w-0 flex-1 truncate">{{ name }}</span>
            <button type="button" class="ods-icon-button" :aria-label="tab?.zoomed ? 'Voltar aos painéis' : 'Ampliar este painel'" @click="cli.select(id), actions.run('pane.zoom')">
                <component :is="tab?.zoomed ? Minimize : Maximize" :size="16" />
            </button>
            <button type="button" class="ods-icon-button" aria-label="Fechar este painel" @click="cli.close([id])"><X :size="16" /></button>
        </header>
        <div
            class="ods-cli-screen"
            :data-flash="state.flash || undefined"
            @mousedown.self.prevent="cli.select(id), session.focus()"
            @dragover.prevent="over = hasFiles($event.dataTransfer)"
            @dragleave="($event.currentTarget as HTMLElement).contains($event.relatedTarget as Node | null) || (over = false)"
            @drop.prevent.stop="onDrop"
        >
            <UiProgress v-if="state.progress" class="ods-cli-progress" :value="state.progress.value" :tone="state.progress.tone" :indeterminate="state.progress.value === null" label="Progresso do programa" />
            <div ref="box" class="ods-cli-box" />
            <button v-if="state.away" type="button" class="ods-icon-button ods-cli-end" aria-label="Ir para o fim" @click="session.term.scrollToBottom(), session.focus()"><ArrowDown :size="20" /></button>
            <CliSearch v-if="ui.searching && active" :session="session" />
            <p v-if="over" class="ods-cli-drop">Solte para enviar a {{ state.folder || '/' }}</p>
        </div>
        <footer v-if="state.ended" class="ods-cli-over" role="status">
            <span class="min-w-0 flex-1">{{ ended }}</span>
            <UiButton size="sm" variant="ghost" @click="cli.discard(id)">Fechar</UiButton>
            <UiButton size="sm" variant="tonal" @click="cli.reopen(id)">Abrir outro</UiButton>
        </footer>
    </section>
</template>
