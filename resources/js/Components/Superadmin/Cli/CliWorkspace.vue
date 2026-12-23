<script setup lang="ts">
import '../../../../css/cli.css';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiDropdown from '@/Components/ui/UiDropdown.vue';
import UiSpinner from '@/Components/ui/UiSpinner.vue';
import { trapTabWithin } from '@/composables/useDialogFocus';
import type { Connection } from '@/lib/cli/connection';
import { isTouch, preferences } from '@/lib/cli/preferences';
import type { Reason } from '@/lib/cli/protocol';
import { schemeOf } from '@/lib/cli/themes';
import { provideCli } from '@/lib/cli/workspace';
import { lockScroll } from '@/lib/scrollLock';
import CliBar from './CliBar.vue';
import CliKeys from './CliKeys.vue';
import CliLayout from './CliLayout.vue';
import CliPalette from './CliPalette.vue';
import CliPreferences from './CliPreferences.vue';
import CliQuestion from './CliQuestion.vue';
import CliShortcuts from './CliShortcuts.vue';
import CliSide from './CliSide.vue';
import CliStatus from './CliStatus.vue';

/**
 * A CLI aberta, na tela toda: a barra com as abas, os terminais (que se dividem em painéis), o painel lateral (arquivos, comandos e
 * histórico) e a barra de situação. Fica por cima do Superadmin, na camada das gavetas: as janelas e os menus dela abrem acima.
 */
const props = defineProps<{ connection: Connection }>();
const emit = defineEmits<{ closed: [reason: Reason] }>();
const cli = provideCli(props.connection, (reason) => emit('closed', reason));
const { state, ui, tab, menu, dark } = cli;
const root = ref<HTMLElement>();
const pointer = ref<InstanceType<typeof UiDropdown>>();
const touch = isTouch();

const scheme = computed(() => schemeOf(preferences.scheme));
const left = computed(() => (props.connection.state.next === null ? 0 : Math.max(0, Math.ceil((props.connection.state.next - now.value) / 1000))));
const now = ref(Date.now());
const clock = setInterval(() => (now.value = Date.now()), 1000);

// A moldura acompanha o tema do terminal, escuro ou claro, e a página volta ao dela ao sair.
const before = document.documentElement.dataset.odsWorkspace;
watch(dark, (value) => (document.documentElement.dataset.odsWorkspace = value ? 'dark' : 'light'), { immediate: true });

// No celular, o teclado cobre a página: a CLI fica só com a parte que se vê.
const view = ref<Record<string, string>>({});
function fit() {
    const v = window.visualViewport;
    view.value = v && v.height < window.innerHeight - 1 ? { top: `${v.offsetTop}px`, height: `${v.height}px` } : {};
}

// O menu do botão direito e o das marcas dos comandos: o mesmo menu do kit, no lugar do clique.
watch(menu, (value) => value && pointer.value?.show(), { flush: 'post' });

const unlock = lockScroll();
onMounted(() => {
    fit();
    root.value?.focus({ preventScroll: true });
    window.visualViewport?.addEventListener('resize', fit);
    window.visualViewport?.addEventListener('scroll', fit);
});
onBeforeUnmount(() => {
    clearInterval(clock);
    unlock();
    window.visualViewport?.removeEventListener('resize', fit);
    window.visualViewport?.removeEventListener('scroll', fit);
    if (before) document.documentElement.dataset.odsWorkspace = before;
});
</script>

<template>
    <Teleport to="body">
        <div
            ref="root"
            class="ods-cli"
            role="dialog"
            aria-modal="true"
            aria-label="CLI do servidor"
            tabindex="-1"
            :style="{ '--term': scheme.background, '--term-ink': scheme.foreground, ...view }"
            @keydown="root && trapTabWithin(root, $event)"
            @keydown.capture="cli.touch"
            @pointerdown.capture="cli.touch"
            @wheel.capture.passive="cli.touch"
            @touchmove.capture.passive="cli.touch"
            @dragover.prevent
            @drop.prevent
        >
            <CliBar />
            <div class="ods-cli-body">
                <div class="ods-cli-stage">
                    <div class="ods-cli-notices">
                        <UiAlert v-if="!connection.state.online" tone="warning" title="A conexão com o servidor caiu">
                            Os terminais continuam lá. {{ left > 1 ? `Nova tentativa em ${left} s.` : 'Tentando de novo…' }}
                            <template #action><UiButton variant="text" @click="(connection.hurry(), cli.focus())">Tentar agora</UiButton></template>
                        </UiAlert>
                        <UiAlert v-else-if="state.idle !== null" tone="warning" :title="`A CLI será bloqueada em ${state.idle} s por falta de uso`">
                            Os terminais continuam abertos no servidor.
                            <template #action><UiButton variant="text" @click="cli.stay()">Continuar</UiButton></template>
                        </UiAlert>
                    </div>
                    <CliLayout v-if="state.ready && tab" :key="tab.id" :pane="tab.zoomed ? { id: tab.active } : tab.root" />
                    <div v-else class="ods-cli-wait"><UiSpinner />Abrindo o terminal…</div>
                </div>
                <CliSide v-if="ui.panel" />
            </div>
            <CliKeys v-if="touch" />
            <CliStatus />

            <UiDropdown v-if="menu" ref="pointer" :items="menu.items" label="Ações" align="left" :style="{ position: 'fixed', left: `${menu.x}px`, top: `${menu.y}px` }">
                <!-- O foco que volta ao gatilho ao fechar segue para o terminal. -->
                <button type="button" tabindex="-1" class="sr-only" @focus="cli.focus()">Ações</button>
            </UiDropdown>
            <span v-if="ui.hint" class="ods-tooltip-bubble" :style="{ left: `${ui.hint.x + 12}px`, top: `${ui.hint.y + 16}px` }">{{ ui.hint.text }}</span>
            <CliPalette />
            <CliPreferences />
            <CliShortcuts />
            <CliQuestion />
        </div>
    </Teleport>
</template>
