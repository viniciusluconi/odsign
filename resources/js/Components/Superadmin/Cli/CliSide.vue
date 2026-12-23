<script setup lang="ts">
import { onMounted, ref, watch } from 'vue';
import { X } from '@/icons';
import UiTabs from '@/Components/ui/UiTabs.vue';
import { isTouch, preferences } from '@/lib/cli/preferences';
import { useCli, type PanelName } from '@/lib/cli/workspace';
import CliCommands from './CliCommands.vue';
import CliFiles from './CliFiles.vue';
import CliHistory from './CliHistory.vue';

/** O painel lateral: arquivos do servidor, comandos guardados e histórico. A largura se ajusta pela borda; no celular, ocupa a tela. */
const { ui, focus } = useCli();
const root = ref<HTMLElement>();
const TABS = [
    { key: 'files', label: 'Arquivos' },
    { key: 'commands', label: 'Comandos' },
    { key: 'history', label: 'Histórico' },
];
/** Os comandos e o histórico já abrem prontos para procurar; trocando de aba dentro do painel, o foco fica na aba. */
function seek() {
    if (ui.panel !== 'files' && !isTouch() && !root.value?.contains(document.activeElement)) root.value?.querySelector<HTMLElement>('input[type="search"]')?.focus();
}
onMounted(seek);
watch(() => ui.panel, seek, { flush: 'post' });

const width = (value: number) => (preferences.panel = Math.round(Math.max(280, Math.min(720, value))));

function pull(e: PointerEvent) {
    const handle = e.currentTarget as HTMLElement;
    const start = preferences.panel + e.clientX;
    const move = (m: PointerEvent) => width(start - m.clientX);
    handle.setPointerCapture(e.pointerId);
    handle.addEventListener('pointermove', move);
    handle.addEventListener('lostpointercapture', () => handle.removeEventListener('pointermove', move), { once: true });
}
function close() {
    ui.panel = null;
    focus();
}
</script>

<template>
    <aside ref="root" class="ods-cli-side" aria-label="Painel lateral" :style="{ '--side': `${preferences.panel}px` }" @keydown.esc="close">
        <div
            role="separator"
            tabindex="0"
            class="ods-cli-divider ods-cli-side-edge"
            data-row
            aria-orientation="vertical"
            aria-label="Largura do painel"
            aria-valuemin="280"
            aria-valuemax="720"
            :aria-valuenow="preferences.panel"
            @pointerdown.prevent="pull"
            @dblclick="width(380)"
            @keydown.left.prevent="width(preferences.panel + 20)"
            @keydown.right.prevent="width(preferences.panel - 20)"
        />
        <header class="ods-cli-side-head">
            <UiTabs class="min-w-0 flex-1" :model-value="ui.panel ?? 'files'" :tabs="TABS" label="Painel lateral" @update:model-value="ui.panel = $event as PanelName" />
            <button type="button" class="ods-icon-button" aria-label="Fechar o painel" @click="close"><X :size="20" /></button>
        </header>
        <CliFiles v-if="ui.panel === 'files'" />
        <CliCommands v-else-if="ui.panel === 'commands'" />
        <CliHistory v-else />
    </aside>
</template>
