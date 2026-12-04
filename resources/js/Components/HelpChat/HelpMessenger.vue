<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { ChevronDown, CircleHelp, House, MessageCircle, MessagesSquare, X } from '@/icons';
import { closeMessenger, go, helpChat, loadHome, openMessenger, type HelpView } from './helpChatStore';
import HelpHome from './HelpHome.vue';
import HelpMessages from './HelpMessages.vue';
import HelpCenterView from './HelpCenterView.vue';
import HelpConversation from './HelpConversation.vue';
import HelpArticleView from './HelpArticleView.vue';

/**
 * Chat de ajuda do app web, no formato dos mensageiros de atendimento: o FAB do Material 3 no canto inferior direito abre a
 * janela com Início, Mensagens e Ajuda (central); a conversa com o assistente de IA (e a equipe) abre por cima. No
 * celular a janela ocupa a tela toda. Esc fecha.
 */
const page = usePage();
const unread = computed(() => {
    const fromHome = helpChat.home?.conversations.reduce((n, c) => n + (c.unread || 0), 0);
    return fromHome ?? (page.props.help_chat?.unread ?? 0);
});

const tabs: { view: HelpView; label: string; icon: typeof House }[] = [
    { view: 'home', label: 'Início', icon: House },
    { view: 'messages', label: 'Mensagens', icon: MessagesSquare },
    { view: 'help', label: 'Ajuda', icon: CircleHelp },
];
const tabbed = computed(() => ['home', 'messages', 'help'].includes(helpChat.view));

function toggle() {
    if (helpChat.open) closeMessenger();
    else openMessenger(helpChat.view);
}
function onKey(e: KeyboardEvent) {
    if (e.key === 'Escape' && helpChat.open) closeMessenger();
}
onMounted(() => window.addEventListener('keydown', onKey));
onBeforeUnmount(() => window.removeEventListener('keydown', onKey));
// Contador do botão atualizado ao trocar de página (o sino também avisa a resposta da equipe).
watch(() => page.props.help_chat, () => {
    if (helpChat.open && helpChat.view !== 'conversation') void loadHome();
});
</script>

<template>
    <div class="help-messenger">
        <Transition
            enter-active-class="transition duration-200 ease-out"
            enter-from-class="translate-y-3 scale-95 opacity-0"
            leave-active-class="transition duration-150 ease-in"
            leave-to-class="translate-y-3 scale-95 opacity-0"
        >
            <section
                v-if="helpChat.open"
                role="dialog"
                aria-label="Ajuda do ODSign"
                class="fixed inset-0 z-[70] flex flex-col overflow-hidden bg-surface text-on-surface sm:inset-auto sm:right-5 sm:bottom-24 sm:h-[min(704px,calc(100dvh-120px))] sm:w-[400px] sm:origin-bottom-right sm:rounded-2xl sm:shadow-lg"
            >
                <div class="relative min-h-0 flex-1">
                    <HelpHome v-if="helpChat.view === 'home'" />
                    <HelpMessages v-else-if="helpChat.view === 'messages'" />
                    <HelpCenterView v-else-if="helpChat.view === 'help'" />
                    <HelpConversation v-else-if="helpChat.view === 'conversation'" />
                    <HelpArticleView v-else-if="helpChat.view === 'article'" />
                    <button
                        type="button"
                        class="absolute top-3.5 right-3 z-10 grid size-9 place-items-center rounded-full sm:hidden"
                        :class="helpChat.view === 'home' ? 'text-primary-foreground hover:bg-primary-foreground/15' : 'text-on-surface-variant hover:bg-surface-container-high'"
                        aria-label="Fechar a ajuda"
                        @click="closeMessenger"
                    >
                        <X :size="20" />
                    </button>
                </div>
                <nav v-if="tabbed" class="grid shrink-0 grid-cols-3 border-t border-outline-variant bg-surface pb-[env(safe-area-inset-bottom)]" aria-label="Seções da ajuda">
                    <button
                        v-for="t in tabs"
                        :key="t.view"
                        type="button"
                        class="group relative flex flex-col items-center gap-1 pt-3 pb-4 text-xs font-semibold"
                        :class="helpChat.view === t.view ? 'text-on-surface' : 'text-on-surface-variant hover:text-on-surface'"
                        :aria-current="helpChat.view === t.view ? 'page' : undefined"
                        @click="go(t.view)"
                    >
                        <span
                            class="grid h-8 w-16 place-items-center rounded-full transition-colors"
                            :class="helpChat.view === t.view ? 'bg-primary-container text-on-primary-container' : 'group-hover:bg-surface-container-high'"
                            ><component :is="t.icon" :size="24"
                        /></span>
                        <span>{{ t.label }}</span>
                        <span
                            v-if="t.view === 'messages' && unread > 0"
                            class="absolute top-2 left-1/2 ml-2 min-w-4 rounded-full bg-danger-600 px-1 text-center text-xs leading-4 font-bold text-branco"
                            >{{ unread > 9 ? '9+' : unread }}</span
                        >
                    </button>
                </nav>
            </section>
        </Transition>

        <button
            type="button"
            class="fixed right-5 bottom-5 z-[70] grid size-14 place-items-center rounded-2xl bg-primary text-primary-foreground shadow-lg transition-colors hover:bg-primary/90"
            :class="helpChat.open ? 'max-sm:hidden' : ''"
            :aria-label="helpChat.open ? 'Fechar a ajuda' : 'Abrir a ajuda'"
            :aria-expanded="helpChat.open"
            @click="toggle"
        >
            <Transition
                mode="out-in"
                enter-active-class="transition duration-150"
                enter-from-class="rotate-[-30deg] opacity-0"
                leave-active-class="transition duration-100"
                leave-to-class="rotate-[30deg] opacity-0"
            >
                <ChevronDown v-if="helpChat.open" key="close" :size="28" />
                <MessageCircle v-else key="open" :size="28" />
            </Transition>
            <span
                v-if="!helpChat.open && unread > 0"
                class="absolute -top-1 -right-1 grid min-w-5 place-items-center rounded-full bg-danger-600 px-1 text-xs leading-5 font-bold text-branco"
                :aria-label="`${unread} mensagem(ns) nova(s)`"
                >{{ unread > 9 ? '9+' : unread }}</span
            >
        </button>
    </div>
</template>
