<script setup lang="ts">
import { ref } from 'vue';
import { X } from '@/icons';
import { useDialogFocus, useDialogFoot } from '@/composables/useDialogFocus';

/**
 * Painel lateral modal do Material 3 à direita (`--drawer-w`, 480 px; `wide`, 640 px; no celular, a tela toda), com os
 * cantos de 16 do lado de dentro, para formulários e detalhes sem sair da lista: título 22/28 com o botão de fechar de
 * ícone, conteúdo que rola e as ações [Cancelar] [Principal] no slot `footer`, sobre a divisória (no celular, empilhadas,
 * a principal em cima). Fecha no X, no Esc e no clique fora; o foco entra nela ao abrir e volta para quem abriu (useDialogFocus).
 */
defineProps<{ title?: string; wide?: boolean }>();
const open = defineModel<boolean>('open', { default: false });
const panel = ref<HTMLElement | null>(null);
const { trapTab } = useDialogFocus(panel, open);
const foot = ref<HTMLElement | null>(null);
useDialogFoot(foot);

function onKey(e: KeyboardEvent) {
    if (e.key === 'Escape') {
        e.stopPropagation();
        open.value = false;
    } else trapTab(e);
}
</script>

<template>
    <Teleport to="body">
        <Transition enter-from-class="opacity-0" leave-to-class="opacity-0" enter-active-class="transition duration-200" leave-active-class="transition duration-150">
            <div v-if="open" class="ods-drawer-backdrop fixed inset-0 z-40" @mousedown.self="open = false">
                <aside ref="panel" role="dialog" aria-modal="true" :aria-label="title" tabindex="-1" class="ods-drawer" :class="{ 'ods-drawer--wide': wide }" @keydown="onKey">
                    <header>
                        <h2 class="ods-drawer-title">{{ title }}</h2>
                        <button type="button" class="ods-icon-button" aria-label="Fechar" @click="open = false"><X :size="24" /></button>
                    </header>
                    <div class="ods-drawer-body"><slot /></div>
                    <!-- Celular: botões empilhados na largura toda, a ação principal (a última) em cima. -->
                    <footer v-if="$slots.footer" ref="foot"><slot name="footer" /></footer>
                </aside>
            </div>
        </Transition>
    </Teleport>
</template>
