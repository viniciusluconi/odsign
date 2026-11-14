<script setup lang="ts">
import { computed } from 'vue';
import { ChevronDown } from '@/icons';
import { badgeLabel } from '@/lib/format';

/**
 * Botão flutuante da Ajuda, no canto inferior direito (48 px, ultramar, com o símbolo oficial do ODSign em Luz, a
 * versão negativa de public/brand), o mesmo no app (com HelpPanel) e no site e na central de ajuda (com SiteChat):
 * abre a janela do atendimento logo acima dele e, aberto, vira a seta para baixo que minimiza (evento toggle; a conversa
 * continua onde estava). O contador mostra as respostas que a pessoa ainda não viu. No celular a janela ocupa a tela e
 * o botão some. Fica numa camada baixa (z-10): o painel do sino (z-20), a gaveta do menu e as janelas passam por cima.
 * Ao passar o mouse, o próprio ultramar um pouco mais escuro (o nanquim dos botões de destaque sumiria nos fundos escuros
 * do site). Animações em css/chat.css: fechado, pulsa de leve a cada 3 s; cresce ao passar o mouse e encolhe ao clicar; o
 * símbolo e a seta trocam girando.
 */
const props = withDefaults(defineProps<{ open: boolean; controls: string; unread?: number }>(), { unread: 0 });
defineEmits<{ toggle: [] }>();
const label = computed(() => {
    if (props.open) return 'Minimizar a Ajuda';
    return props.unread ? `Ajuda, ${props.unread === 1 ? '1 mensagem nova' : `${props.unread} mensagens novas`}` : 'Ajuda';
});
</script>

<template>
    <button
        type="button"
        class="chat-fab fixed right-4 bottom-4 z-10 flex h-12 w-12 items-center justify-center rounded-full bg-accent-600 text-white shadow-menu hover:bg-accent-600/90 sm:right-6 sm:bottom-6"
        :class="{ 'max-sm:hidden': open, 'chat-fab-pulse': !open }"
        :aria-label="label"
        :aria-expanded="open"
        aria-haspopup="dialog"
        :aria-controls="controls"
        data-help-trigger
        v-tooltip="open ? 'Minimizar' : 'Ajuda'"
        @click="$emit('toggle')"
    >
        <Transition
            mode="out-in"
            enter-from-class="scale-50 -rotate-90 opacity-0"
            leave-to-class="scale-50 rotate-90 opacity-0"
            enter-active-class="transition duration-200 ease-out motion-reduce:transition-none"
            leave-active-class="transition duration-100 ease-in motion-reduce:transition-none"
        >
            <ChevronDown v-if="open" key="minimizar" :size="24" />
            <img v-else key="abrir" src="/brand/odsign-simbolo-luz.svg" alt="" width="28" height="28" class="size-7" />
        </Transition>
        <span
            v-if="unread && !open"
            class="absolute -top-1 -right-1 flex h-5 min-w-5 items-center justify-center rounded-full bg-brand-900 px-1 text-[11px] leading-none font-semibold text-white ring-2 ring-white"
            aria-hidden="true"
            >{{ badgeLabel(unread) }}</span
        >
    </button>
</template>
