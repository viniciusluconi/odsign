<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import UiTabs from '@/Components/ui/UiTabs.vue';
import ChatIdentity from './ChatIdentity.vue';
import ChatWindow from './ChatWindow.vue';
import SupportChat from './SupportChat.vue';
import HelpArticles from './HelpArticles.vue';
import { bindSupport, closeSupport, openSupport, setSupportMounted, support, type SupportTab } from '@/lib/support';

/**
 * Janela da Ajuda (ChatWindow, a mesma do chat do site): abre acima do botão flutuante (HelpFab), com as abas Conversar
 * (o chat com o atendimento, a mesma IA do WhatsApp) e Central de ajuda; com o chat, o título é quem responde
 * (ChatIdentity, como no site), e é só ali que se diz que é o assistente virtual. Não fecha ao navegar nem com um clique fora (a
 * pessoa segue as instruções na tela); fecha no X, no botão flutuante e no Esc, e abrir o sino fecha a Ajuda.
 * ?ajuda=1 no endereço (e-mail e aviso da resposta da equipe) abre na conversa.
 */
const page = usePage();
const chat = computed(() => !!page.props.support?.chat);
// O estado da Ajuda é de quem está logado (outra pessoa na mesma aba começa do zero) e segue o que ela pode usar.
watch(
    () => [page.props.auth.user?.id ?? null, chat.value, page.props.support?.unread ?? 0] as const,
    ([owner, on, unread]) => {
        bindSupport(owner, on);
        if (!support.open) support.unread = unread;
    },
    { immediate: true },
);
const docs = computed(() => !!page.props.support?.docs);
const tabs = computed(() => [...(chat.value ? [{ key: 'chat', label: 'Conversar' }] : []), ...(docs.value ? [{ key: 'docs', label: 'Central de ajuda' }] : [])]);
const tab = computed<SupportTab>({
    get: () => (chat.value ? support.tab : 'docs'),
    set: (t) => openSupport(t),
});

const win = ref<InstanceType<typeof ChatWindow> | null>(null);

/**
 * X ou Esc: fecha e, se o foco estava na janela, devolve ao botão flutuante (depois da renderização: no celular o botão
 * fica escondido enquanto a janela está aberta e ainda não recebe o foco no mesmo instante).
 */
async function close() {
    const el = win.value?.el;
    const inside = !!el && (el.contains(document.activeElement) || document.activeElement === document.body);
    closeSupport();
    if (!inside) return;
    await nextTick();
    document.querySelector<HTMLElement>('[data-help-trigger]')?.focus();
}

watch(
    () => support.open,
    async (open) => {
        // No celular o teclado não sobe sozinho ao abrir (a pessoa toca no campo para escrever).
        if (!open || window.matchMedia('(max-width: 639px)').matches) return;
        await nextTick();
        win.value?.el?.querySelector<HTMLElement>(tab.value === 'chat' ? 'textarea' : 'input[type="search"]')?.focus();
    },
);

onMounted(() => {
    setSupportMounted(true);
    // Link do e-mail ou do aviso da resposta da equipe: abre a conversa e limpa o endereço.
    const url = new URL(window.location.href);
    if (url.searchParams.get('ajuda') === '1') {
        url.searchParams.delete('ajuda');
        window.history.replaceState(window.history.state, '', url.pathname + url.search + url.hash);
        openSupport(chat.value ? 'chat' : 'docs');
    }
});
onBeforeUnmount(() => setSupportMounted(false));
</script>

<template>
    <ChatWindow ref="win" id="painel-ajuda" :open="support.open" title="Ajuda" @close="close">
        <!-- Com o chat, o título é quem responde (como no site); só com a central de ajuda, "Ajuda". -->
        <template v-if="chat" #title><ChatIdentity :brand="page.props.app.name" /></template>
        <UiTabs v-if="tabs.length > 1" v-model="tab" :tabs="tabs" label="Canais de ajuda" class="mx-4 mt-2 shrink-0" />
        <div role="tabpanel" :aria-label="tab === 'chat' ? 'Conversar' : 'Central de ajuda'" class="flex min-h-0 flex-1 flex-col">
            <SupportChat v-if="tab === 'chat' && chat" class="min-h-0 flex-1" />
            <HelpArticles v-else-if="docs" class="min-h-0 flex-1" />
        </div>
    </ChatWindow>
</template>
