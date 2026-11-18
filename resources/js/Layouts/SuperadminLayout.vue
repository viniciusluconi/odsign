<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import { LayoutDashboard, Building2, Package, Receipt, ToggleRight, Plug, ArrowLeft, History, ShieldCheck, Settings, Headset, Menu, PanelLeftClose, PanelLeftOpen, Search, SearchCheck, X } from '@/icons';
import AppLogo from '@/Components/AppLogo.vue';
import UiPageHeader from '@/Components/ui/UiPageHeader.vue';
import UiBackLink from '@/Components/ui/UiBackLink.vue';
import UiToaster from '@/Components/ui/UiToaster.vue';
import UiSkipLink from '@/Components/ui/UiSkipLink.vue';
import UserMenu from '@/Components/UserMenu.vue';
import NotificationBell from '@/Components/Notifications/NotificationBell.vue';
import SuperadminSearch from '@/Components/Superadmin/SuperadminSearch.vue';
import { useFeature } from '@/composables/useFeature';
import { useMobileNav } from '@/composables/useMobileNav';
import { useSidebarToggle } from '@/composables/useSidebar';
import { withSupportWaiting } from '@/Components/Superadmin/supportNav';

/** `title`: o título da página. `back`: link de voltar acima do título nas páginas de detalhe (ex.: uma conta), que
 * então mostram o próprio cabeçalho; com ele, o título da seção (ex.: Clientes) não aparece em cima. Com `action`, o
 * link volta sem nova visita (detalhe na mesma página, como uma integração: a aba muda e o Voltar do navegador também
 * funciona, pelo useTabUrl com push). */
defineProps<{ title: string; back?: { href: string; label: string; action?: () => void } }>();
const page = usePage();
const user = computed(() => page.props.auth.user);
const menu = [
    { label: 'Meu perfil', action: () => router.visit(route('settings.profile')) },
    { label: 'Voltar ao app', action: () => router.visit(route('home')) },
    { divider: true, label: '' },
    { label: 'Sair', action: () => router.post(route('logout')) },
];
const { has } = useFeature();
// Início do Superadmin (logotipos): o Dashboard com o módulo Sistema; sem ele, o painel Hoje (fora do menu).
const home = computed(() => route(has('superadmin.system') ? 'superadmin.system.dashboard' : 'superadmin.dashboard'));
// Celular e tablet: menu lateral recolhível, aberto pelo botão do cabeçalho.
// Celular: o menu abre em tela cheia abaixo do cabeçalho (useMobileNav mede a linha de baixo dele ao abrir).
// O foco entra no menu ao abrir, e o conteúdo fica `inert` enquanto ele está aberto (o cabeçalho segue no Tab).
const headerEl = ref<HTMLElement | null>(null);
const menuEl = ref<HTMLElement | null>(null);
const { open: mobileOpen, top: navTop } = useMobileNav(headerEl, menuEl);
// Computador: menu recolhido só com os ícones, a mesma escolha do app (fica no navegador); o botão de recolher fica no topo
// do menu aberto e o de expandir, recolhido, no cabeçalho antes da busca (useSidebarToggle).
const { mini, collapseButton, expandButton, toggleMenu } = useSidebarToggle();
interface NavItem { label: string; route: string; prefix: string | string[]; icon: unknown; show?: boolean }
// Lista única, sem divisórias nem títulos (aberto ou recolhido), como no app (decisão de 17/11/2026). "Clientes" une
// contas e usuários (abas). "Atendimento" é o Chat dos três canais (WhatsApp, app e site), com o módulo próprio
// (superadmin.support) e o número de conversas aguardando. "Revisões de IA" junta todas as revisões pela IA (interface,
// funcionalidades, módulos, integrações, fila e histórico) e, como a revisão altera o código local, exige o módulo Sistema.
// "Dashboard" é a antiga aba Configurações › Sistema (uso da VPS, saúde, versões, jobs e provas; módulo Sistema), no lugar
// do antigo item Hoje. WhatsApp e SMS não têm item próprio: abrem pelos atalhos de Integrações, que fica aceso neles.
const items = computed(() => {
    const all: NavItem[] = [
        { label: 'Dashboard', route: 'superadmin.system.dashboard', prefix: '/superadmin/dashboard', icon: LayoutDashboard, show: has('superadmin.system') },
        { label: 'Clientes', route: has('superadmin.accounts') ? 'superadmin.accounts.index' : 'superadmin.users.index', prefix: ['/superadmin/contas', '/superadmin/usuarios'], icon: Building2, show: has('superadmin.accounts') || has('superadmin.users') },
        { label: 'Atendimento', route: 'superadmin.support.index', prefix: '/superadmin/atendimento', icon: withSupportWaiting(Headset), show: has('superadmin.support') },
        { label: 'Planos', route: 'superadmin.plans.index', prefix: '/superadmin/planos', icon: Package, show: has('superadmin.plans') },
        // Cobranças inclui a Origem dos clientes (o funil por campanha, aba de Cobranças): o menu segue cabendo sem rolar.
        { label: 'Cobranças', route: 'superadmin.billing.index', prefix: ['/superadmin/cobrancas', '/superadmin/origem'], icon: Receipt, show: has('superadmin.billing') },
        { label: 'Funcionalidades', route: 'superadmin.features.index', prefix: '/superadmin/funcionalidades', icon: ToggleRight },
        { label: 'Integrações', route: 'superadmin.integrations.index', prefix: ['/superadmin/integracoes', '/superadmin/whatsapp', '/superadmin/sms'], icon: Plug, show: has('superadmin.integrations') },
        { label: 'Revisões de IA', route: 'superadmin.reviews.index', prefix: '/superadmin/revisoes', icon: SearchCheck, show: has('superadmin.system') },
        { label: 'Equipe Superadmin', route: 'superadmin.team.index', prefix: '/superadmin/equipe', icon: ShieldCheck, show: has('superadmin.team') },
        { label: 'Log de atividades', route: 'superadmin.activity', prefix: '/superadmin/atividades', icon: History },
        { label: 'Configurações', route: 'superadmin.settings.general', prefix: '/superadmin/configuracoes', icon: Settings, show: has('superadmin.system') },
    ];
    return all.filter((i) => i.show !== false);
});
// Celular: a busca global abre numa linha abaixo do cabeçalho (o campo não cabe ao lado do logotipo); o menu e a busca
// abrem no mesmo lugar, um fecha o outro.
const searchOpen = ref(false);
watch(mobileOpen, (v) => v && (searchOpen.value = false));
watch(searchOpen, (v) => v && (mobileOpen.value = false));
watch(
    () => page.url,
    () => (searchOpen.value = false),
);
const path = computed(() => page.url.split('?')[0]);
const isActive = (i: NavItem) => ([] as string[]).concat(i.prefix).some((p) => path.value.startsWith(p));
</script>

<template>
    <div class="flex min-h-screen">
        <UiSkipLink />
        <!-- Celular: tela cheia abaixo do cabeçalho (z-20, o cabeçalho é z-30). A caixa de fora corta o painel na linha de baixo
             do cabeçalho; o painel desce de trás dele com fade ao abrir e sobe ao fechar. Computador: a barra lateral de sempre. -->
        <aside
            id="menu-principal"
            ref="menuEl"
            class="fixed inset-x-0 top-(--nav-top) bottom-0 z-20 shrink-0 overflow-hidden transition-[visibility] duration-300 motion-reduce:transition-none lg:sticky lg:inset-auto lg:top-0 lg:z-auto lg:h-screen lg:overflow-visible lg:transition-[width] lg:duration-200"
            :class="[mobileOpen ? '' : 'max-lg:pointer-events-none max-lg:invisible', mini ? 'lg:w-[4.5rem]' : 'lg:w-64']"
            :style="{ '--nav-top': `${navTop}px` }"
        >
            <div
                class="flex h-full flex-col bg-brand-950 text-white transition-[translate,opacity] duration-300 motion-reduce:transition-none lg:translate-y-0 lg:opacity-100 lg:transition-none"
                :class="mobileOpen ? 'translate-y-0 opacity-100 ease-out' : '-translate-y-full opacity-0 ease-in'"
            >
                <!-- Barra lateral escura: versão vertical negativa da marca do Superadmin (identidade visual v2); recolhida, só o
                     símbolo em Luz. No celular não aparece: o cabeçalho, logo acima, já mostra a marca. -->
                <div v-if="mini" class="hidden h-16 shrink-0 items-center justify-center lg:flex">
                    <Link :href="home" aria-label="Painel do Superadmin" v-tooltip.right="'Superadmin'"><AppLogo dark name="" size="lg" /></Link>
                </div>
                <div v-else class="relative hidden shrink-0 justify-center px-5 pt-5 pb-3 lg:flex">
                    <Link :href="home"><AppLogo dark superadmin :name="page.props.app.name" /></Link>
                    <!-- Recolhe o menu para só os ícones: alinhado ao meio do cabeçalho ao lado e a 20 px da borda, como no app;
                         sem fundo no hover, o ícone clareia. -->
                    <button
                        ref="collapseButton"
                        type="button"
                        class="absolute top-3 right-3 rounded-sm p-2 text-white/70 transition-colors hover:text-white"
                        aria-label="Recolher o menu"
                        aria-controls="menu-principal"
                        aria-expanded="true"
                        v-tooltip.right="'Recolher o menu'"
                        @click="toggleMenu"
                    >
                        <PanelLeftClose :size="24" />
                    </button>
                </div>
                <!-- Aberto, itens sem espaço entre eles e de 32 px no computador (36 px no celular), para os itens caberem sem
                     rolar numa tela de 694 px de altura (1534 × 694, Windows a 125%) com o logotipo vertical; recolhido, os
                     quadrados de 40 px mantêm o respiro. -->
                <nav class="flex-1 overflow-y-auto overscroll-contain px-2 pt-3 lg:pt-0" :class="{ 'space-y-0.5': mini }" aria-label="Superadmin">
                    <Link
                        v-for="i in items"
                        :key="i.route"
                        :href="route(i.route)"
                        class="flex items-center gap-3 rounded-sm text-sm transition-colors"
                        :class="[isActive(i) ? 'bg-white/10 font-semibold text-accent-300' : 'font-medium text-white/80 hover:bg-white/10', mini ? 'mx-auto h-10 w-10 justify-center' : 'px-3 py-2 lg:py-1.5']"
                        :aria-current="isActive(i) ? 'page' : undefined"
                        v-tooltip.right="mini ? i.label : null"
                        ><!-- Recolhido, o nome fica só para o leitor de tela (sr-only, no lugar do aria-label, que escondia o número de
                             conversas aguardando do Atendimento). --><component :is="i.icon" :size="20" class="shrink-0" /><span :class="{ 'sr-only': mini }">{{ i.label }}</span></Link
                    >
                </nav>
                <div class="shrink-0 p-3" :class="{ 'pb-1': !mini }">
                    <!-- Navegação: link (abre em outra aba, o leitor de tela diz "link"), no lugar do botão com router.visit. -->
                    <Link
                        :href="route('home')"
                        class="flex items-center gap-3 rounded-sm text-sm font-medium text-white/80 hover:bg-white/10"
                        :class="mini ? 'mx-auto h-10 w-10 justify-center' : 'w-full px-3 py-2'"
                        v-tooltip.right="mini ? 'Voltar ao app' : null"
                    >
                        <ArrowLeft :size="20" class="shrink-0" /><span :class="{ 'sr-only': mini }">Voltar ao app</span>
                    </Link>
                </div>
                <!-- 11 px em branco a 60% sobre o nanquim (o de 40% ficava abaixo do contraste de 4,5:1 do texto pequeno). -->
                <p v-if="!mini" class="px-6 pb-2 text-[11px] text-white/60">Versão {{ page.props.app.version }}</p>
            </div>
        </aside>
        <div class="flex min-w-0 flex-1 flex-col bg-white">
            <!-- Recuo lateral igual ao do conteúdo (px-4 · sm:px-8 · lg:px-12): o botão de expandir e a busca alinham com o título. -->
            <header ref="headerEl" class="sticky top-0 z-30 flex h-16 items-center gap-3 border-b border-ink-100 bg-white px-4 sm:px-8 lg:relative lg:px-12">
                <button
                    type="button"
                    class="rounded-sm p-2 text-ink-700 hover:bg-ink-050 lg:hidden"
                    :aria-label="mobileOpen ? 'Fechar menu' : 'Abrir menu'"
                    :aria-expanded="mobileOpen"
                    aria-controls="menu-principal"
                    data-mobile-nav-toggle
                    @click="mobileOpen = !mobileOpen"
                >
                    <component :is="mobileOpen ? X : Menu" :size="24" />
                </button>
                <!-- Barra superior clara no celular (a lateral fica recolhida): horizontal em cor. A versão com o selo
                     SUPERADMIN pede 32 px de altura (≈ 270 px) e não cabe ao lado do menu, do sino e do avatar em 390 px. -->
                <Link :href="home" class="shrink-0 lg:hidden" aria-label="Superadmin"><AppLogo :name="page.props.app.name" /></Link>
                <!-- Computador com o menu recolhido: o botão de expandir fica aqui, antes da busca (aberto, no topo do menu). O
                     -m-2 p-2 mantém a área de toque de 40 px com o ícone no recuo do cabeçalho (alinhado ao conteúdo) e a
                     busca a 12 px dele; sem fundo no hover, o ícone escurece. -->
                <button
                    v-if="mini"
                    ref="expandButton"
                    type="button"
                    class="-m-2 shrink-0 rounded-sm p-2 text-ink-700 transition-colors hover:text-ink-900"
                    aria-label="Expandir o menu"
                    aria-controls="menu-principal"
                    aria-expanded="false"
                    v-tooltip.bottom="'Expandir o menu'"
                    @click="toggleMenu"
                >
                    <PanelLeftOpen :size="24" />
                </button>
                <SuperadminSearch v-if="user" class="hidden sm:block" />
                <div class="ml-auto flex items-center gap-2">
                    <button
                        v-if="user"
                        type="button"
                        class="rounded-sm p-2 text-ink-700 hover:bg-ink-050 sm:hidden"
                        :aria-label="searchOpen ? 'Fechar a pesquisa' : 'Pesquisar'"
                        :aria-expanded="searchOpen"
                        aria-controls="busca-celular"
                        @click="searchOpen = !searchOpen"
                    >
                        <component :is="searchOpen ? X : Search" :size="24" />
                    </button>
                    <NotificationBell v-if="user" />
                    <UserMenu v-if="user" :user="user" :items="menu" />
                </div>
            </header>
            <div v-if="user && searchOpen" id="busca-celular" class="sticky top-16 z-30 border-b border-ink-100 bg-white px-4 py-2 sm:hidden">
                <SuperadminSearch class="!w-full" autofocus />
            </div>
            <!-- Espaçamento de página do design system (o mesmo do app): px-4 py-6 · sm:px-8 · lg:px-12 lg:py-8. tabindex -1: alvo
                 do "Pular para o conteúdo"; inert com o menu do celular aberto por cima. -->
            <main id="conteudo" tabindex="-1" class="min-w-0 flex-1 px-4 py-6 sm:px-8 lg:px-12 lg:py-8" :inert="mobileOpen">
                <!-- Título e botões da página no conteúdo, como no app (o cabeçalho fica com o sino e o menu do usuário). -->
                <UiBackLink v-if="back" :href="back.href" :label="back.label" :action="back.action" />
                <UiPageHeader v-else :title="title" class="mb-6"><slot name="actions" /></UiPageHeader>
                <slot />
            </main>
        </div>
        <UiToaster />
    </div>
</template>
