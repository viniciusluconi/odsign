<script setup lang="ts">
import { ref } from 'vue';
import { X } from '@/icons';
import { useDialogFocus } from '@/composables/useDialogFocus';

/**
 * Gaveta à direita (480 px; `wide`, 640 px; no celular, a tela toda) para formulários e detalhes sem sair da lista:
 * título, conteúdo que rola e rodapé [Cancelar] [Principal] no slot `footer` (no celular, empilhados, a principal em
 * cima). Fecha no X, no Esc e no clique fora; o foco entra nela ao abrir e volta para quem abriu (useDialogFocus).
 */
defineProps<{ title?: string; wide?: boolean }>();
const open = defineModel<boolean>('open', { default: false });
const panel = ref<HTMLElement | null>(null);
const { trapTab } = useDialogFocus(panel, open);

function onKey(e: KeyboardEvent) {
    if (e.key === 'Escape') {
        e.stopPropagation();
        open.value = false;
    } else trapTab(e);
}
</script>

<template>
    <Teleport to="body">
        <Transition enter-from-class="opacity-0" leave-to-class="opacity-0" enter-active-class="transition duration-150" leave-active-class="transition duration-150">
            <div v-if="open" class="fixed inset-0 z-40 bg-nanquim/30 backdrop-blur-sm" @mousedown.self="open = false">
                <aside
                    ref="panel"
                    role="dialog"
                    aria-modal="true"
                    :aria-label="title"
                    tabindex="-1"
                    class="absolute top-0 right-0 flex h-full w-full flex-col bg-surface shadow-modal"
                    :class="wide ? 'max-w-[640px]' : 'max-w-[480px]'"
                    @keydown="onKey"
                >
                    <header class="flex items-center justify-between gap-3 border-b border-ink-100 px-4 py-4 sm:px-6">
                        <h2 class="text-base font-medium">{{ title }}</h2>
                        <button type="button" class="grid size-9 shrink-0 place-items-center rounded-full bg-secondary hover:bg-muted" aria-label="Fechar" @click="open = false"><X :size="18" /></button>
                    </header>
                    <div class="flex-1 overflow-y-auto px-4 py-5 sm:px-6"><slot /></div>
                    <!-- Celular: botões empilhados na largura toda, a ação principal (a última) em cima. -->
                    <footer v-if="$slots.footer" class="flex flex-col-reverse gap-2 border-t border-linha-tabela bg-workspace px-4 py-3 sm:flex-row sm:flex-wrap sm:justify-end sm:gap-3 sm:px-6 sm:py-4 [&>*]:max-sm:w-full"><slot name="footer" /></footer>
                </aside>
            </div>
        </Transition>
    </Teleport>
</template>
