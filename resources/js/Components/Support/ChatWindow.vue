<script setup lang="ts">
import { nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { X } from '@/icons';
import { trapTabWithin } from '@/composables/useDialogFocus';

/**
 * Janela do atendimento no painel Ajuda do app (HelpPanel):
 * abre acima do botão flutuante do canto inferior direito (HelpFab), com 380 px de largura e até 600 px de altura (sem
 * passar do cabeçalho), crescendo a partir dele (e encolhendo de volta ao fechar); no celular ocupa a tela inteira, acompanhando a parte visível
 * (visualViewport: com o teclado aberto, a caixa de mensagem fica colada nele), com a página por trás travada (o iOS
 * rolava a página ao focar o campo e a janela pulava). Não fecha com um clique fora (a pessoa segue as instruções na tela): o X e o Esc
 * emitem `close` (menos o Esc dentro de um menu, de uma lista ou de uma busca), e quem usa fecha e devolve o foco ao
 * botão. Slot `actions`: botões do cabeçalho antes do X; `title`: o lugar do título (ex.: a identidade
 * do assistente); `bordered` separa o cabeçalho do conteúdo (sem abas).
 * `teleport` false deixa a janela no lugar, dentro de quem a usa.
 */
const props = withDefaults(defineProps<{ open: boolean; id: string; title: string; bordered?: boolean; teleport?: boolean }>(), { teleport: true });
const emit = defineEmits<{ close: [] }>();
const el = ref<HTMLElement | null>(null);
const pos = ref<Record<string, string>>({});
const mobile = ref(false);

/**
 * Celular, com a janela aberta: a página por trás fica parada (body fixo na posição em que estava) e volta ao mesmo ponto
 * ao fechar. Sem isso o iOS rolava a página ao abrir o teclado e a janela saía do lugar.
 */
let lockedY: number | null = null;
function lockPage() {
    if (lockedY !== null) return;
    lockedY = window.scrollY;
    Object.assign(document.body.style, { position: 'fixed', top: `-${lockedY}px`, left: '0', right: '0', width: '100%' });
    document.documentElement.style.overflow = 'hidden';
}
function unlockPage() {
    if (lockedY === null) return;
    const y = lockedY;
    lockedY = null;
    Object.assign(document.body.style, { position: '', top: '', left: '', right: '', width: '' });
    document.documentElement.style.overflow = '';
    // Sem a rolagem suave do site: a página volta ao ponto em que estava, de uma vez.
    window.scrollTo({ top: y, behavior: 'instant' });
}

/** Celular: tela cheia, do tamanho da parte visível (acima do teclado). Computador: pelas classes. */
function place() {
    mobile.value = document.documentElement.clientWidth < 640;
    if (!mobile.value || !props.open) {
        unlockPage();
        pos.value = {};
        return;
    }
    lockPage();
    const vv = window.visualViewport;
    pos.value = vv ? { top: `${Math.round(vv.offsetTop)}px`, left: '0px', right: '0px', height: `${Math.round(vv.height)}px` } : { top: '0px', left: '0px', right: '0px', bottom: '0px' };
}
/** Reposiciona no próximo quadro (o teclado anima e dispara vários eventos seguidos). */
let frame = 0;
function schedule() {
    if (!frame) {
        frame = requestAnimationFrame(() => {
            frame = 0;
            place();
        });
    }
}
/** Campo focado: o teclado ainda está subindo; confere de novo quando a animação termina. */
function onFocusIn() {
    if (!mobile.value) return;
    schedule();
    window.setTimeout(schedule, 350);
}
function onKey(e: KeyboardEvent) {
    if (e.key !== 'Escape' || !props.open || e.defaultPrevented) return;
    if (e.target instanceof Element && e.target.closest('[role="menu"], [role="listbox"], [role="combobox"]')) return;
    e.preventDefault();
    emit('close');
}

/**
 * Celular: a janela cobre a tela inteira, então se comporta como uma janela modal: o foco entra nela ao abrir (no painel,
 * sem abrir o teclado), o Tab gira dentro dela e o leitor de tela não lê a página escondida atrás (aria-modal). No
 * computador ela fica ao lado da página, que segue no Tab.
 */
watch(
    () => props.open,
    async (open) => {
        place();
        if (!open || !mobile.value) return;
        await nextTick();
        if (el.value && !el.value.contains(document.activeElement)) el.value.focus({ preventScroll: true });
    },
);
function onPanelKey(e: KeyboardEvent) {
    if (mobile.value && el.value) trapTabWithin(el.value, e);
}
onMounted(() => {
    window.addEventListener('resize', schedule);
    window.visualViewport?.addEventListener('resize', schedule);
    window.visualViewport?.addEventListener('scroll', schedule);
    document.addEventListener('keydown', onKey);
    if (props.open) place();
});
onBeforeUnmount(() => {
    window.removeEventListener('resize', schedule);
    window.visualViewport?.removeEventListener('resize', schedule);
    window.visualViewport?.removeEventListener('scroll', schedule);
    document.removeEventListener('keydown', onKey);
    cancelAnimationFrame(frame);
    unlockPage();
});
defineExpose({ el });
</script>

<template>
    <Teleport to="body" :disabled="!teleport">
        <!-- Abre do botão flutuante: cresce a partir do canto inferior direito, com um leve impulso no fim, e encolhe de volta
             para ele ao fechar (no celular, que ocupa a tela, só sobe e desce). -->
        <Transition
            enter-from-class="translate-y-6 opacity-0 sm:translate-y-4 sm:scale-[0.6]"
            leave-to-class="translate-y-6 opacity-0 sm:translate-y-4 sm:scale-[0.6]"
            enter-active-class="transition duration-[250ms] ease-[cubic-bezier(0.34,1.56,0.64,1)] motion-reduce:transition-none"
            leave-active-class="transition duration-150 ease-in motion-reduce:transition-none"
        >
            <aside
                v-if="open"
                :id="id"
                ref="el"
                role="dialog"
                aria-label="Ajuda"
                :aria-modal="mobile ? 'true' : undefined"
                tabindex="-1"
                class="fixed flex origin-bottom-right flex-col overflow-hidden overscroll-contain bg-surface shadow-menu sm:right-6 sm:bottom-[5.25rem] sm:h-[min(600px,calc(100dvh-10rem))] sm:w-[380px] sm:rounded-lg sm:border sm:border-ink-100"
                :class="mobile ? 'z-50' : 'z-40'"
                :style="pos"
                @focusin="onFocusIn"
                @keydown="onPanelKey"
            >
                <div class="flex shrink-0 items-center justify-between gap-2 px-4" :class="bordered ? 'border-b border-ink-100 py-3' : 'pt-3'">
                    <slot name="title">
                        <h2 class="min-w-0 truncate text-base font-semibold text-ink-900">{{ title }}</h2>
                    </slot>
                    <div class="flex shrink-0 items-center gap-1">
                        <slot name="actions" />
                        <button type="button" class="ods-hit -mr-1.5 rounded-sm p-1.5 text-ink-700 hover:bg-ink-050 hover:text-ink-900" aria-label="Fechar a Ajuda" v-tooltip.bottom="'Fechar'" @click="emit('close')">
                            <X :size="20" />
                        </button>
                    </div>
                </div>
                <slot />
            </aside>
        </Transition>
    </Teleport>
</template>
