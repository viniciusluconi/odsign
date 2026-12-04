<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import { ArrowLeft, Bell, Building2, ChevronDown, CreditCard, History, Menu, PanelLeftClose, PanelLeftOpen, PenLine, Power, Search, Settings, ShieldCheck, UserRound, X } from '@/icons';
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

const props = defineProps<{ superadmin?: boolean; home: string }>();
const page = usePage();
const user = computed(() => page.props.auth.user);
const { has } = useFeature();
const { desktop, mini, toggle } = useSidebar();
const header = ref<HTMLElement | null>(null);
const rail = ref<HTMLElement | null>(null);
const { open: mobileOpen, top: navTop } = useMobileNav(header, rail);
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
// Superadmin no menu do perfil (01/12/2026; antes no rodapé do menu lateral): só para o superadmin, fora do "acessar como".
const superadminItem = { label: 'Superadmin', icon: ShieldCheck, action: () => router.visit(route(has('superadmin.system') ? 'superadmin.system.dashboard' : 'superadmin.dashboard')) };
const isAccountAdmin = computed(() => user.value?.role === 'admin' && !!user.value.account);
const settingsUrl = computed(() => props.superadmin && has('superadmin.system') ? route('superadmin.settings.general') : route('settings.profile'));
// Menu do avatar (28/11/2026): Meu perfil, Assinatura, Segurança, Dados da empresa, Notificações e Plano e cobrança, na
// ordem das Configurações; os da empresa só para o administrador da conta e, no Superadmin, o Voltar ao app no fim.
const menu = computed(() => [
    profileItem,
    go('Assinatura', PenLine, 'settings.signature'),
    go('Segurança', ShieldCheck, 'settings.security'),
    ...(!props.superadmin && isAccountAdmin.value ? [accountItem] : []),
    go('Notificações', Bell, 'settings.notifications'),
    ...(!props.superadmin && isAccountAdmin.value ? [planItem] : []),
    ...(props.superadmin ? [backItem] : []),
    ...(!props.superadmin && user.value?.is_superadmin && !page.props.auth.impersonating ? [superadminItem] : []),
    { divider: true, label: '' },
    { label: 'Sair', icon: Power, action: () => router.post(route('logout')) },
]);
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

const { dark, scale } = useWorkspaceAppearance();
const toggleIcon = computed(() => desktop.value ? (mini.value ? PanelLeftOpen : PanelLeftClose) : mobileOpen.value ? X : Menu);
const menuLabel = computed(() => desktop.value ? (mini.value ? 'Expandir o menu' : 'Recolher o menu') : mobileOpen.value ? 'Fechar menu' : 'Abrir menu');
function toggleNav() {
    if (desktop.value) toggle();
    else mobileOpen.value = !mobileOpen.value;
}
</script>

<template>
    <!-- Layout "inset" do Sidebar do preset shadcn-vue (01/12/2026): no computador, o menu lateral na altura toda, com o
         logotipo no topo, e o conteúdo num painel arredondado com o cabeçalho dentro; no celular, o cabeçalho no topo e o
         menu abrindo abaixo dele, como antes. -->
    <div class="ods-workspace" :class="{ 'ods-workspace--mini': mini }">
        <UiSkipLink v-if="!mobileOpen" />
        <slot name="notice" />
        <div class="ods-shell">
            <aside id="menu-principal" ref="rail" class="ods-rail" :data-open="mobileOpen" :style="{ '--nav-top': navTop + 'px' }">
                <div v-if="desktop" class="ods-rail-brand">
                    <Link :href="home" class="ods-workspace-logo" :aria-label="superadmin ? 'Início do Superadmin' : 'Início'">
                        <AppLogo :superadmin="superadmin" :dark="dark && !superadmin" :name="mini ? '' : page.props.app.name" />
                    </Link>
                </div>
                <!-- Topo do menu lateral: a ação principal da área (no app, "Enviar documento"; 01/12/2026). -->
                <slot name="rail-top" :mini="mini" />
                <slot name="navigation" :mini="mini" />
                <slot name="rail-footer" :mini="mini" />
                <!-- Bloco da empresa (ou do Superadmin) no rodapé do menu lateral (01/12/2026); o menu abre para cima. -->
                <div v-if="user" class="ods-rail-account">
                    <UiDropdown v-if="user" align="left" match-width :label="superadmin ? 'Área administrativa' : 'Minha conta'" :items="accountMenu" class="ods-account-menu block!">
                        <template #default="{ open }">
                            <button type="button" class="ods-account-switch" :aria-expanded="open" :aria-label="mini ? contextTitle : undefined" v-tooltip.right="mini ? contextTitle : null">
                                <span class="ods-account-icon"><component :is="superadmin ? ShieldCheck : Building2" :size="16" /></span>
                                <span v-if="!mini" class="min-w-0 flex-1 text-left"><strong class="block truncate">{{ contextTitle }}</strong><span class="block truncate">{{ contextDetail }}</span></span>
                                <ChevronDown v-if="!mini" :size="16" :class="{ 'rotate-180': open }" />
                            </button>
                        </template>
                    </UiDropdown>
                </div>
                <WorkspaceAppearance v-if="mobileOpen" v-model:dark="dark" v-model:scale="scale" class="ods-rail-appearance" />
            </aside>
            <div class="ods-inset">
                <header ref="header" class="ods-workspace-header">
                    <div class="ods-workspace-bar">
                        <button type="button" class="ods-menu-toggle" :aria-label="menuLabel" :aria-expanded="desktop ? !mini : mobileOpen" aria-controls="menu-principal" data-mobile-nav-toggle v-tooltip.bottom="menuLabel" @click="toggleNav">
                            <component :is="toggleIcon" :size="20" aria-hidden="true" />
                        </button>
                        <Link v-if="!desktop" :href="home" class="ods-workspace-logo" :aria-label="superadmin ? 'Início do Superadmin' : 'Início'">
                            <AppLogo :superadmin="superadmin" :dark="dark && !superadmin" :name="page.props.app.name" />
                        </Link>
                        <span v-else class="ods-bar-separator" aria-hidden="true" />
                        <div v-if="user" class="ods-toolbar">
                            <div id="busca-workspace" class="ods-toolbar-search" :data-open="searchOpen" @keydown.esc="closeSearch">
                                <component :is="superadmin ? SuperadminSearch : GlobalSearch" @shortcut="searchOpen = true" />
                            </div>
                            <button v-if="!desktop" ref="searchToggle" type="button" class="ods-tool" :aria-label="searchOpen ? 'Fechar a pesquisa' : 'Pesquisar'" aria-controls="busca-workspace" :aria-expanded="searchOpen" @click="searchOpen = !searchOpen">
                                <component :is="searchOpen ? X : Search" :size="20" />
                            </button>
                            <WorkspaceAppearance v-if="desktop" v-model:dark="dark" v-model:scale="scale" />
                            <!-- Atividades no cabeçalho do Superadmin (03/12/2026, como no Orvya): fora do menu e de Configurações. -->
                            <Link v-if="superadmin" :href="route('superadmin.activity')" class="ods-tool" aria-label="Atividades" v-tooltip.bottom="'Atividades'"><History :size="20" /></Link>
                            <Link :href="settingsUrl" class="ods-tool hidden! lg:inline-flex!" aria-label="Configurações" v-tooltip.bottom="'Configurações'"><Settings :size="20" /></Link>
                            <NotificationBell />
                            <UserMenu :user="user" :items="menu" />
                        </div>
                    </div>
                </header>
                <!-- No computador, a área que rola (o painel fica parado, com o cabeçalho e as bordas à vista); scroll-region: o
                     Inertia guarda e restaura a posição dela ao navegar. -->
                <div class="ods-workspace-body" scroll-region :inert="mobileOpen">
                    <slot name="banner" />
                    <main id="conteudo" tabindex="-1" class="min-w-0 flex-1"><slot /></main>
                    <slot name="footer" />
                </div>
            </div>
        </div>
        <!-- Com o menu do celular aberto, o botão da Ajuda fica atrás dele: fora do Tab e do leitor de tela, como o
             conteúdo (a Ajuda fecha quando o menu abre; janelas e o painel da Ajuda vão para o <body>). -->
        <div :inert="mobileOpen"><slot name="overlays" /></div>
        <UiToaster />
    </div>
</template>
