<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import { ArrowDropDown, ArrowLeft, Bell, Building2, ChevronLeft, ChevronRight, CircleHelp, CreditCard, History, Menu, MessageCircle, PenLine, Power, Search, Settings, ShieldCheck, UserRound, X } from '@/icons';
import AppLogo from '@/Components/AppLogo.vue';
import GlobalSearch from '@/Components/GlobalSearch.vue';
import SuperadminSearch from '@/Components/Superadmin/SuperadminSearch.vue';
import NotificationBell from '@/Components/Notifications/NotificationBell.vue';
import UserMenu from '@/Components/UserMenu.vue';
import WorkspaceAppearance from '@/Components/WorkspaceAppearance.vue';
import UiDropdown from '@/Components/ui/UiDropdown.vue';
import UiSkipLink from '@/Components/ui/UiSkipLink.vue';
import UiToaster from '@/Components/ui/UiToaster.vue';
import { useFeature } from '@/composables/useFeature';
import { useMobileNav } from '@/composables/useMobileNav';
import { useWorkspaceAppearance } from '@/composables/useWorkspaceAppearance';
import { useSidebar } from '@/composables/useSidebar';
import { chatOpen, closeSupportChat, openSupportChat } from '@/lib/supportChat';

const props = defineProps<{ superadmin?: boolean; home: string }>();
const page = usePage();
const user = computed(() => page.props.auth.user);
const { has } = useFeature();
const { desktop, mini, toggle } = useSidebar();
const header = ref<HTMLElement | null>(null);
const rail = ref<HTMLElement | null>(null);
const { open: mobileOpen } = useMobileNav(header, rail);
const searchOpen = ref(false);
watch(mobileOpen, (open) => { if (open) searchOpen.value = false; });
const searchToggle = ref<HTMLButtonElement | null>(null);
watch(searchOpen, async (open) => {
    if (!open) return;
    mobileOpen.value = false;
    await nextTick();
    header.value?.querySelector<HTMLInputElement>('#busca-workspace input')?.focus();
});
function closeSearch() {
    if (desktop.value || !searchOpen.value) return;
    searchOpen.value = false;
    searchToggle.value?.focus();
}
watch(() => page.url, () => { searchOpen.value = false; });

const profile = () => router.visit(route('settings.profile'));
const profileItem = { label: 'Meu perfil', icon: UserRound, action: profile };
const accountItem = { label: 'Dados da empresa', icon: Building2, action: () => router.visit(route('settings.account')) };
const planItem = { label: 'Plano e cobrança', icon: CreditCard, action: () => router.visit(route('settings.plan')) };
const go = (label: string, icon: typeof UserRound, name: string) => ({ label, icon, action: () => router.visit(route(name)) });
const backItem = { label: 'Voltar ao app', icon: ArrowLeft, action: () => router.visit(route('home')) };
// Superadmin no menu do perfil: só para o superadmin, fora do "acessar como".
const superadminItem = { label: 'Superadmin', icon: ShieldCheck, action: () => router.visit(route(has('superadmin.system') ? 'superadmin.system.dashboard' : 'superadmin.dashboard')) };
const isAccountAdmin = computed(() => user.value?.role === 'admin' && !!user.value.account);
const settingsUrl = computed(() => props.superadmin && has('superadmin.system') ? route('superadmin.settings.general') : route('settings.profile'));
const { dark, scale } = useWorkspaceAppearance();
// Ajuda (08/12/2026): a central e, com o Chatwoot ligado, o chat com a equipe, que só carrega ao abrir.
const chat = computed(() => page.props.help?.chat ?? null);
const chatButton = ref<HTMLButtonElement | null>(null);
const chatLoading = ref(false);
async function openChat() {
    if (!chat.value || !user.value || chatLoading.value) return;
    chatLoading.value = true;
    await openSupportChat(chat.value, user.value.id, dark.value);
    chatLoading.value = false;
}
watch(chatOpen, async (open) => {
    if (open) return;
    await nextTick();
    // Fechado por outro painel (a folha das notificações), o foco já está nele.
    if (['BODY', 'IFRAME'].includes(document.activeElement?.tagName ?? 'BODY')) chatButton.value?.focus({ preventScroll: true });
});
const help = computed(() => {
    const url = page.props.help?.url;
    return [
        ...(url ? [{ label: 'Central de ajuda', icon: CircleHelp, action: () => window.open(url, '_blank', 'noopener') }] : []),
        ...(chat.value ? [{ label: 'Falar com a equipe', icon: MessageCircle, action: openChat }] : []),
    ];
});
// Menu do avatar: Meu perfil, Assinatura, Segurança, Dados da empresa, Notificações e Plano e cobrança, na ordem das
// Configurações; os da empresa só para o administrador da conta e, no Superadmin, o Voltar ao app no fim.
const menu = computed(() => [
    profileItem,
    go('Assinatura', PenLine, 'settings.signature'),
    go('Segurança', ShieldCheck, 'settings.security'),
    ...(!props.superadmin && isAccountAdmin.value ? [accountItem] : []),
    go('Notificações', Bell, 'settings.notifications'),
    ...(!props.superadmin && isAccountAdmin.value ? [planItem] : []),
    ...(props.superadmin ? [backItem] : []),
    ...(!props.superadmin && user.value?.is_superadmin && !page.props.auth.impersonating ? [superadminItem] : []),
    // No celular, a ajuda fica aqui; no computador, no botão da barra superior.
    ...(!desktop.value && help.value.length ? [{ divider: true, label: '' }, ...help.value] : []),
    { divider: true, label: '' },
    { label: 'Sair', icon: Power, action: () => router.post(route('logout')) },
]);
// Seletor da conta na barra superior (como o seletor do projeto do console do Firebase).
const accountMenu = computed(() => {
    if (props.superadmin) return [
        ...(has('superadmin.system') ? [{ label: 'Configurações', icon: Settings, action: () => router.visit(settingsUrl.value) }] : []),
        backItem,
    ];
    if (isAccountAdmin.value) return [accountItem, planItem];
    return [profileItem];
});
const contextTitle = computed(() => props.superadmin ? 'Superadmin' : user.value?.account?.name || user.value?.name || page.props.app.name);
const contextDetail = computed(() => props.superadmin ? 'Administração da plataforma' : user.value && { admin: 'Administrador', viewer: 'Visualizador', sender: 'Remetente' }[user.value.role]);

const collapseLabel = computed(() => mini.value ? 'Expandir o menu' : 'Recolher o menu');
</script>

<template>
    <!-- Layout do console do Firebase (Material 3, 04/12/2026): menu lateral fixo à esquerda (superfície), com o recolher
         no pé, e o conteúdo no canvas com a barra superior (seletor da conta, busca e, à direita, as ferramentas: no
         computador, Atividades no Superadmin, a ajuda, Configurações, a aparência, as notificações e o perfil). A folha das
         notificações (NotificationBell) entra na #area-conteudo, à direita do conteúdo. Abaixo de 1024 px, barra superior
         com o botão Menu, a busca pelo ícone, o sino e o perfil, e o menu como gaveta modal com a aparência no pé. -->
    <div class="ods-workspace" :class="{ 'ods-workspace--mini': mini, 'ods-workspace--superadmin': superadmin }">
        <UiSkipLink v-if="!mobileOpen" />
        <slot name="notice" />
        <div class="ods-shell">
            <div v-if="mobileOpen" class="ods-nav-scrim" aria-hidden="true" @click="mobileOpen = false" />
            <aside id="menu-principal" ref="rail" class="ods-nav" :data-open="mobileOpen" :aria-label="superadmin ? 'Menu do Superadmin' : 'Menu'">
                <div class="ods-nav-brand">
                    <Link :href="home" class="ods-nav-logo" :aria-label="superadmin ? 'Início do Superadmin' : 'Início'">
                        <AppLogo :superadmin="superadmin" :dark="dark" :name="mini ? '' : page.props.app.name" />
                    </Link>
                    <button v-if="!desktop" type="button" class="ods-icon-button" aria-label="Fechar menu" @click="mobileOpen = false"><X :size="24" /></button>
                </div>
                <!-- Topo do menu lateral: a ação principal da área (no app, "Enviar documento"). -->
                <slot name="rail-top" :mini="mini" />
                <slot name="navigation" :mini="mini" />
                <slot name="rail-footer" :mini="mini" />
                <div v-if="!desktop" class="ods-nav-appearance">
                    <WorkspaceAppearance v-model:dark="dark" v-model:scale="scale" />
                </div>
                <div v-if="desktop" class="ods-nav-collapse">
                    <button type="button" class="ods-icon-button" :aria-label="collapseLabel" aria-controls="menu-principal" v-tooltip.right="collapseLabel" @click="toggle">
                        <component :is="mini ? ChevronRight : ChevronLeft" :size="24" aria-hidden="true" />
                    </button>
                </div>
            </aside>
            <div class="ods-main" :inert="mobileOpen">
                <header ref="header" class="ods-topbar">
                    <button v-if="!desktop" type="button" class="ods-icon-button" aria-label="Abrir menu" :aria-expanded="mobileOpen" aria-controls="menu-principal" data-mobile-nav-toggle @click="mobileOpen = true">
                        <Menu :size="24" aria-hidden="true" />
                    </button>
                    <Link v-if="!desktop" :href="home" class="ods-topbar-logo" :aria-label="superadmin ? 'Início do Superadmin' : 'Início'">
                        <AppLogo :superadmin="superadmin" :dark="dark" name="" />
                    </Link>
                    <UiDropdown v-if="user" align="left" :label="superadmin ? 'Área administrativa' : 'Minha conta'" :items="accountMenu" class="ods-context">
                        <template #default="{ open }">
                            <button type="button" class="ods-context-trigger" :aria-expanded="open" :aria-label="`${contextTitle}${contextDetail ? ', ' + contextDetail : ''}`">
                                <span class="truncate">{{ contextTitle }}</span>
                                <ArrowDropDown :size="24" aria-hidden="true" />
                            </button>
                        </template>
                    </UiDropdown>
                    <div v-if="user" id="busca-workspace" class="ods-topbar-search" :data-open="searchOpen" @keydown.esc="closeSearch">
                        <component :is="superadmin ? SuperadminSearch : GlobalSearch" @shortcut="searchOpen = true" />
                    </div>
                    <div v-if="user" class="ods-topbar-actions" role="group" aria-label="Ferramentas">
                        <template v-if="desktop">
                            <Link v-if="superadmin" :href="route('superadmin.activity')" class="ods-icon-button" aria-label="Atividades" v-tooltip.bottom="'Atividades'"><History :size="24" /></Link>
                            <UiDropdown v-if="help.length" :items="help" label="Ajuda">
                                <button type="button" class="ods-icon-button" aria-label="Ajuda" v-tooltip.bottom="'Ajuda'"><CircleHelp :size="24" /></button>
                            </UiDropdown>
                            <Link :href="settingsUrl" class="ods-icon-button" aria-label="Configurações" v-tooltip.bottom="'Configurações'"><Settings :size="24" /></Link>
                            <WorkspaceAppearance v-model:dark="dark" v-model:scale="scale" compact />
                        </template>
                        <button v-else ref="searchToggle" type="button" class="ods-icon-button" :aria-label="searchOpen ? 'Fechar a pesquisa' : 'Pesquisar'" aria-controls="busca-workspace" :aria-expanded="searchOpen" @click="searchOpen = !searchOpen">
                            <component :is="searchOpen ? X : Search" :size="24" />
                        </button>
                        <NotificationBell />
                        <UserMenu :user="user" :items="menu" />
                    </div>
                </header>
                <div id="area-conteudo" class="ods-content">
                    <div class="ods-workspace-body">
                        <main id="conteudo" tabindex="-1" class="min-w-0 flex-1"><slot /></main>
                        <slot name="footer" />
                    </div>
                </div>
            </div>
        </div>
        <!-- Com o menu do celular aberto, o que flutua fica atrás dele: fora do Tab e do leitor de tela. -->
        <div :inert="mobileOpen">
            <button v-if="chat" ref="chatButton" type="button" class="ods-chat-fab" :class="{ 'ods-chat-fab--open': chatOpen }" :aria-label="chatOpen ? 'Fechar o chat' : 'Falar com a equipe'" :aria-busy="chatLoading" v-tooltip.left="chatOpen ? 'Fechar o chat' : 'Falar com a equipe'" @click="chatOpen ? closeSupportChat() : openChat()">
                <!-- O balão do botão do Chatwoot (bubbleSVG do SDK), e não um ícone do app: os dois precisam ser iguais. -->
                <svg viewBox="0 0 240 240" fill="none" aria-hidden="true"><path fill="currentColor" d="M240.808 240.808H122.123C56.6994 240.808 3.45695 187.562 3.45695 122.122C3.45695 56.7031 56.6994 3.45697 122.124 3.45697C187.566 3.45697 240.808 56.7031 240.808 122.122V240.808Z" /></svg>
            </button>
            <slot name="overlays" />
        </div>
        <UiToaster />
    </div>
</template>
