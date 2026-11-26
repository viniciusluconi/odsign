<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import { ArrowLeft, ArrowRight, ArrowUp, Building2, ChevronRight, CreditCard, Menu, Power, RefreshCw, Search, Settings, ShieldCheck, UserRound, X } from '@/icons';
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
import { pageTitle, type Crumb } from '@/lib/pageTitle';

/**
 * Moldura do app e do Superadmin no Windows 11, como o Explorador de Arquivos: a barra de título (menu, marca, a aba da
 * página e as ferramentas), a barra de endereço (voltar, avançar, acima, atualizar, o caminho e a pesquisa), o painel de
 * navegação à esquerda e a área de conteúdo. `trail`: o caminho até a página (o ícone do primeiro trecho aparece no caminho,
 * o da seção mais funda na aba); o título
 * do UiPageHeader entra no fim quando é outro.
 */
const props = defineProps<{ superadmin?: boolean; home: string; trail?: Crumb[] }>();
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
const backItem = { label: 'Voltar ao app', icon: ArrowLeft, action: () => router.visit(route('home')) };
const isAccountAdmin = computed(() => user.value?.role === 'admin' && !!user.value.account);
const settingsUrl = computed(() => props.superadmin && has('superadmin.system') ? route('superadmin.settings.general') : route('settings.profile'));
const menu = computed(() => [
    profileItem,
    ...(props.superadmin ? [backItem] : isAccountAdmin.value ? [accountItem] : []),
    { divider: true, label: '' },
    { label: 'Sair', icon: Power, action: () => router.post(route('logout')) },
]);
const accountMenu = computed(() => {
    if (props.superadmin) return [
        ...(has('superadmin.system') ? [{ label: 'Configurações', icon: Settings, action: () => router.visit(settingsUrl.value) }] : []),
        backItem,
    ];
    if (isAccountAdmin.value) return [accountItem, { label: 'Plano e cobrança', icon: CreditCard, action: () => router.visit(route('settings.plan')) }];
    return [profileItem];
});
const contextTitle = computed(() => props.superadmin ? 'Superadmin' : user.value?.account?.name || user.value?.name || page.props.app.name);
const contextDetail = computed(() => props.superadmin ? 'Administração da plataforma' : user.value && { admin: 'Administrador', viewer: 'Visualizador', sender: 'Remetente' }[user.value.role]);

const { dark, scale } = useWorkspaceAppearance();
const menuLabel = computed(() => desktop.value ? (mini.value ? 'Expandir o menu' : 'Recolher o menu') : mobileOpen.value ? 'Fechar menu' : 'Abrir menu');
function toggleNav() {
    if (desktop.value) toggle();
    else mobileOpen.value = !mobileOpen.value;
}

// Caminho da barra de endereço: o do layout e, no fim, o título da página quando é outro.
const crumbs = computed<Crumb[]>(() => {
    const list = [...(props.trail ?? [])];
    const title = pageTitle.value;
    if (title && !list.some((c) => c.label === title)) list.push({ label: title });
    return list.length ? list : [{ label: contextTitle.value, href: props.home }];
});
const current = computed(() => crumbs.value[crumbs.value.length - 1]);
/** Ícone da aba: o da seção mais funda que tem um. */
const tabIcon = computed(() => [...crumbs.value].reverse().find((c) => c.icon)?.icon);
/** "Acima": o trecho anterior do caminho que tem endereço. */
const parent = computed(() => [...crumbs.value].slice(0, -1).reverse().find((c) => c.href)?.href ?? null);

// Voltar e avançar do navegador, como no Explorador (a Navigation API diz se há para onde ir; sem ela, ficam ativos).
interface NavigationLike { canGoBack: boolean; canGoForward: boolean }
const navigation = (window as unknown as { navigation?: NavigationLike }).navigation;
const canBack = ref(true);
const canForward = ref(true);
function readHistory() {
    canBack.value = navigation ? navigation.canGoBack : window.history.length > 1;
    canForward.value = navigation ? navigation.canGoForward : true;
}
watch(() => page.url, () => nextTick(readHistory));
onMounted(() => {
    readHistory();
    window.addEventListener('popstate', readHistory);
});
onBeforeUnmount(() => window.removeEventListener('popstate', readHistory));
const goBack = () => window.history.back();
const goForward = () => window.history.forward();
const refreshing = ref(false);
function refresh() {
    router.reload({ onStart: () => (refreshing.value = true), onFinish: () => (refreshing.value = false) });
}
</script>

<template>
    <div class="ods-workspace" :class="{ 'ods-workspace--mini': mini }">
        <UiSkipLink v-if="!mobileOpen" />
        <slot name="notice" />
        <header ref="header" class="ods-workspace-header">
            <div class="ods-titlebar">
                <button type="button" class="ods-menu-toggle" :aria-label="menuLabel" :aria-expanded="desktop ? !mini : mobileOpen" aria-controls="menu-principal" data-mobile-nav-toggle v-tooltip.bottom="menuLabel" @click="toggleNav">
                    <component :is="mobileOpen ? X : Menu" :size="20" aria-hidden="true" />
                </button>
                <Link :href="home" class="ods-workspace-logo" :aria-label="superadmin ? 'Início do Superadmin' : 'Início'">
                    <AppLogo :superadmin="superadmin" :name="page.props.app.name" />
                </Link>
                <!-- A aba da janela com a página aberta (só visual: o nome já está no caminho e no título). -->
                <div v-if="desktop" class="ods-titlebar-tab" aria-hidden="true">
                    <component :is="tabIcon" v-if="tabIcon" :size="16" />
                    <span>{{ current.label }}</span>
                </div>
                <div v-if="user" class="ods-toolbar">
                    <WorkspaceAppearance v-if="desktop" v-model:dark="dark" v-model:scale="scale" />
                    <Link :href="settingsUrl" class="ods-tool hidden! lg:inline-flex!" aria-label="Configurações" v-tooltip.bottom="'Configurações'"><Settings :size="20" /></Link>
                    <NotificationBell />
                    <UserMenu :user="user" :items="menu" />
                </div>
            </div>
            <div class="ods-addressbar">
                <div class="ods-nav-buttons">
                    <button type="button" class="ods-tool" aria-label="Voltar" :disabled="!canBack" v-tooltip.bottom="'Voltar'" @click="goBack"><ArrowLeft :size="16" /></button>
                    <button type="button" class="ods-tool" aria-label="Avançar" :disabled="!canForward" v-tooltip.bottom="'Avançar'" @click="goForward"><ArrowRight :size="16" /></button>
                    <Link v-if="parent" :href="parent" class="ods-tool" aria-label="Acima" v-tooltip.bottom="'Acima'"><ArrowUp :size="16" /></Link>
                    <button v-else type="button" class="ods-tool" aria-label="Acima" disabled><ArrowUp :size="16" /></button>
                    <button type="button" class="ods-tool" aria-label="Atualizar" :disabled="refreshing" v-tooltip.bottom="'Atualizar'" @click="refresh"><RefreshCw :size="16" :class="{ 'animate-spin': refreshing }" /></button>
                </div>
                <nav class="ods-breadcrumb" aria-label="Você está em">
                    <ol>
                        <li v-for="(c, i) in crumbs" :key="`${i}-${c.label}`">
                            <Link v-if="c.href && i < crumbs.length - 1" :href="c.href" class="ods-crumb"><component :is="c.icon" v-if="c.icon && !i" :size="16" /><span>{{ c.label }}</span></Link>
                            <span v-else class="ods-crumb" aria-current="page"><component :is="c.icon" v-if="c.icon && !i" :size="16" /><span>{{ c.label }}</span></span>
                        </li>
                    </ol>
                </nav>
                <template v-if="user">
                    <div id="busca-workspace" class="ods-toolbar-search" :data-open="searchOpen" @keydown.esc="closeSearch">
                        <component :is="superadmin ? SuperadminSearch : GlobalSearch" @shortcut="searchOpen = true" />
                    </div>
                    <button v-if="!desktop" ref="searchToggle" type="button" class="ods-tool ods-search-toggle" :aria-label="searchOpen ? 'Fechar a pesquisa' : 'Pesquisar'" aria-controls="busca-workspace" :aria-expanded="searchOpen" @click="searchOpen = !searchOpen">
                        <component :is="searchOpen ? X : Search" :size="20" />
                    </button>
                </template>
            </div>
        </header>
        <div class="ods-frame ods-workspace-grid">
            <aside id="menu-principal" ref="rail" class="ods-rail" :data-open="mobileOpen" :style="{ '--nav-top': navTop + 'px' }">
                <UiDropdown v-if="user" align="left" :label="superadmin ? 'Área administrativa' : 'Minha conta'" :items="accountMenu" class="ods-account-menu">
                    <template #default="{ open }">
                        <button type="button" class="ods-account-switch" :aria-expanded="open" :aria-label="contextTitle" v-tooltip.right="mini ? contextTitle : null">
                            <span class="ods-account-icon"><component :is="superadmin ? ShieldCheck : Building2" :size="20" /></span>
                            <span v-if="!mini" class="min-w-0 flex-1 text-left"><strong class="block truncate">{{ contextTitle }}</strong><span class="block truncate">{{ contextDetail }}</span></span>
                            <ChevronRight v-if="!mini" :size="16" class="shrink-0 transition-transform" :class="{ 'rotate-90': open }" />
                        </button>
                    </template>
                </UiDropdown>
                <slot name="navigation" :mini="mini" />
                <slot name="rail-footer" :mini="mini" />
                <WorkspaceAppearance v-if="mobileOpen" v-model:dark="dark" v-model:scale="scale" class="ods-rail-appearance" />
            </aside>
            <div class="ods-workspace-body" :inert="mobileOpen">
                <div class="ods-banner"><slot name="banner" /></div>
                <main id="conteudo" tabindex="-1" class="min-w-0 flex-1"><slot /></main>
                <slot name="footer" />
            </div>
        </div>
        <!-- Com o menu do celular aberto, o botão da Ajuda fica atrás dele: fora do Tab e do leitor de tela, como o
             conteúdo (a Ajuda fecha quando o menu abre; janelas e o painel da Ajuda vão para o <body>). -->
        <div :inert="mobileOpen"><slot name="overlays" /></div>
        <UiToaster />
    </div>
</template>
