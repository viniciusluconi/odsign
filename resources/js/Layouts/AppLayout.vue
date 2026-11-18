<script setup lang="ts">
import { computed, ref, watch, type Component } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import {
    BarChart3,
    ChevronDown,
    FolderPlus,
    House,
    LayoutTemplate,
    Lock,
    Mail,
    Menu,
    MessageCircle,
    PanelLeftClose,
    PanelLeftOpen,
    Search,
    Settings,
    ShieldCheck,
    UserRound,
    X,
} from '@/icons';
import AppLogo from '@/Components/AppLogo.vue';
import UiToaster from '@/Components/ui/UiToaster.vue';
import UserMenu from '@/Components/UserMenu.vue';
import GlobalSearch from '@/Components/GlobalSearch.vue';
import NotificationBell from '@/Components/Notifications/NotificationBell.vue';
import HelpFab from '@/Components/Support/HelpFab.vue';
import HelpPanel from '@/Components/Support/HelpPanel.vue';
import { support, toggleSupport } from '@/lib/support';
import UiModal from '@/Components/ui/UiModal.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCollapse from '@/Components/ui/UiCollapse.vue';
import UiSkipLink from '@/Components/ui/UiSkipLink.vue';
import { toast } from '@/lib/toast';
import { useFeature } from '@/composables/useFeature';
import { useMobileNav } from '@/composables/useMobileNav';
import { useSidebarToggle } from '@/composables/useSidebar';
import { formatTime } from '@/lib/format';

interface NavChild {
    key: string;
    label: string;
    href: string;
    active: boolean;
    count?: number;
}
interface NavItem {
    key: string;
    label: string;
    icon: Component;
    /** Link do item ou, nos grupos, da primeira página (menu recolhido). */
    href?: string;
    active: boolean;
    children?: NavChild[];
    hidden?: boolean;
    /** Contador ao lado do nome (Envelopes: aguardando você). */
    count?: number;
    /** Fora do plano da conta: o nome do plano mais barato que tem o recurso (o item aparece com cadeado). */
    locked?: string | null;
}

const page = usePage();
const user = computed(() => page.props.auth.user);
const imp = computed(() => page.props.auth.impersonating);
const { has, locked } = useFeature();
const pathname = computed(() => page.url.split('?')[0]);
const query = computed(() => new URLSearchParams(page.url.split('?')[1] ?? ''));
const isRoute = (r: string) => pathname.value === new URL(route(r)).pathname;

// Contadores do menu (aguardando você e rascunhos), em todas as páginas.
const counts = computed(() => page.props.envelopeCounts);
const folders = computed(() => page.props.nav?.folders ?? []);
const admin = computed(() => user.value?.role === 'admin');

const items = computed<NavItem[]>(() => {
    const onEnvelopes = isRoute('envelopes.index');
    const folder = query.value.get('folder') ?? 'all';
    // As situações (aguardando você, rascunhos, em curso...) ficam em abas no topo da lista; no menu, só as pastas.
    const folderItems: NavChild[] = has('folders')
        ? [
              { key: 'all', label: 'Todos os envelopes', href: route('envelopes.index'), active: onEnvelopes && !folder.startsWith('f') },
              ...folders.value.map((f) => ({ key: `f${f.id}`, label: f.name, href: route('envelopes.index', { folder: `f${f.id}` }), active: onEnvelopes && folder === `f${f.id}` })),
          ]
        : [];
    const settings = (r: string, label: string): NavChild => ({ key: r, label, href: route(r), active: isRoute(r) });
    const lock = (key: string) => (has(key) ? null : locked(key));

    return (
        [
            { key: 'home', label: 'Início', icon: House, href: route('home'), active: pathname.value === '/' },
            {
                key: 'envelopes',
                label: 'Envelopes',
                icon: Mail,
                href: route('envelopes.index'),
                active: pathname.value.startsWith('/envelopes') && !pathname.value.endsWith('/envio-em-massa'),
                count: counts.value?.action || undefined,
                children: folderItems.length ? folderItems : undefined,
            },
            {
                key: 'templates',
                label: 'Modelos',
                icon: LayoutTemplate,
                href: route('templates.index'),
                active: pathname.value.startsWith('/modelos') || pathname.value.startsWith('/envios-em-massa') || pathname.value.endsWith('/envio-em-massa'),
                hidden: !has('templates') && !lock('templates'),
                locked: lock('templates'),
            },
            { key: 'contacts', label: 'Contatos', icon: UserRound, href: route('contacts.index'), active: pathname.value.startsWith('/contatos'), hidden: !has('contacts') || !user.value?.account },
            { key: 'reports', label: 'Relatórios', icon: BarChart3, href: route('reports.index'), active: pathname.value.startsWith('/relatorios'), hidden: !has('reports') && !lock('reports'), locked: lock('reports') },
            {
                key: 'settings',
                label: 'Configurações',
                icon: Settings,
                href: route('settings.profile'),
                active: pathname.value.startsWith('/configuracoes'),
                // Primeiro as páginas de cada um; depois as da conta inteira, só para os administradores (sem títulos de bloco).
                children: [
                    settings('settings.profile', 'Perfil e assinatura'),
                    settings('settings.notifications', 'Notificações'),
                    ...(admin.value ? [settings('settings.account', 'Dados da empresa'), settings('settings.users', 'Usuários'), settings('settings.plan', 'Plano e cobrança'), settings('settings.api', 'API')] : []),
                ],
            },
        ] as NavItem[]
    ).filter((i) => !i.hidden);
});

/** Recurso fora do plano: o administrador vai a Plano e cobrança; os outros, um aviso de quem pode contratar. */
function openLocked(i: NavItem) {
    if (admin.value) router.visit(route('settings.plan'));
    else toast(`${i.label} fazem parte do plano ${i.locked}. Fale com o administrador da conta.`, 'info');
}

// Apenas um item expansível aberto por vez; começa no grupo da página atual.
const expanded = ref<string | null>(items.value.find((i) => i.children && i.active)?.key ?? null);
const toggle = (key: string) => (expanded.value = expanded.value === key ? null : key);

// Celular: o menu abre em tela cheia abaixo do cabeçalho (useMobileNav mede a linha de baixo dele ao abrir).
// O foco entra no menu ao abrir, e o resto da página fica `inert` enquanto ele está aberto (o cabeçalho segue no Tab).
const headerEl = ref<HTMLElement | null>(null);
const menuEl = ref<HTMLElement | null>(null);
const { open: mobileOpen, top: navTop } = useMobileNav(headerEl, menuEl);
// Computador: menu recolhido só com os ícones (a escolha fica no navegador); os grupos levam à primeira página. O botão de
// recolher fica no topo do menu aberto e o de expandir, recolhido, no cabeçalho antes da busca (useSidebarToggle).
const { mini, collapseButton, expandButton, toggleMenu } = useSidebarToggle();
// Ajuda (botão flutuante com o chat do atendimento e a central de ajuda): null para Superadmin e no "acessar como".
const help = computed(() => page.props.support);
// Celular: a busca global abre numa linha abaixo do cabeçalho (o campo não cabe ao lado do logotipo).
const searchOpen = ref(false);
// O menu e a busca do celular abrem abaixo do cabeçalho: um fecha o outro.
watch(mobileOpen, (v) => v && (searchOpen.value = false));
watch(searchOpen, (v) => v && (mobileOpen.value = false));

// Aviso de aceite (uma vez): "Quero receber" liga WhatsApp e e-mail; "Agora não" não pergunta de novo.
const prompting = ref(false);
function answerPrompt(accept: boolean) {
    router.post(route('settings.communications.prompt'), { accept }, { preserveScroll: true, onStart: () => (prompting.value = true), onFinish: () => (prompting.value = false) });
}
watch(
    () => page.url,
    () => (searchOpen.value = false),
);

const folderModal = ref(false);
const folderName = ref('');
function createFolder() {
    router.post(route('folders.store'), { name: folderName.value }, { onSuccess: () => ((folderModal.value = false), (folderName.value = '')) });
}

const menu = computed(() => [
    { label: 'Meu perfil', action: () => router.visit(route('settings.profile')) },
    { label: 'Dados da empresa', action: () => router.visit(route('settings.account')), hidden: user.value?.role !== 'admin' },
    { divider: true, label: '' },
    { label: 'Sair', action: () => router.post(route('logout')) },
]);
</script>

<template>
    <div class="flex min-h-screen">
        <UiSkipLink />
        <!-- Celular: tela cheia abaixo do cabeçalho (z-20, o cabeçalho é z-30). A caixa de fora corta o painel na linha de baixo
             do cabeçalho; o painel desce de trás dele com fade ao abrir e sobe ao fechar. Computador: o menu lateral de sempre. -->
        <aside
            id="menu-principal"
            ref="menuEl"
            class="fixed inset-x-0 top-(--nav-top) bottom-0 z-20 shrink-0 overflow-hidden transition-[visibility] duration-300 motion-reduce:transition-none lg:sticky lg:inset-auto lg:top-0 lg:z-auto lg:h-screen lg:overflow-visible lg:border-r lg:border-ink-100 lg:transition-[width] lg:duration-200"
            :class="[mobileOpen ? '' : 'max-lg:pointer-events-none max-lg:invisible', mini ? 'lg:w-[4.5rem]' : 'lg:w-64']"
            :style="{ '--nav-top': `${navTop}px` }"
        >
            <div
                class="flex h-full flex-col bg-white transition-[translate,opacity] duration-300 motion-reduce:transition-none lg:translate-y-0 lg:opacity-100 lg:transition-none"
                :class="mobileOpen ? 'translate-y-0 opacity-100 ease-out' : '-translate-y-full opacity-0 ease-in'"
            >
                <!-- Versão vertical em cor da marca, do tamanho da do Superadmin (120 px de largura); recolhido, só o símbolo. No
                     celular não aparece: o cabeçalho, logo acima, já mostra a marca. -->
                <div v-if="mini" class="hidden h-16 shrink-0 items-center justify-center px-3 lg:flex">
                    <Link :href="route('home')" aria-label="Início"><AppLogo name="" size="lg" /></Link>
                </div>
                <div v-else class="relative hidden shrink-0 justify-center px-5 pt-5 pb-3 lg:flex">
                    <Link :href="route('home')"><AppLogo vertical :name="page.props.app.name" size="lg" /></Link>
                    <!-- Recolhe o menu para só os ícones: alinhado ao meio do cabeçalho ao lado e a 20 px da borda, como no
                         Superadmin; sem fundo no hover, o ícone escurece. Recolhido, o de expandir fica no cabeçalho, antes da busca. -->
                    <button
                        ref="collapseButton"
                        type="button"
                        class="absolute top-3 right-3 rounded-sm p-2 text-ink-700 transition-colors hover:text-ink-900"
                        aria-label="Recolher o menu"
                        aria-controls="menu-principal"
                        aria-expanded="true"
                        v-tooltip.right="'Recolher o menu'"
                        @click="toggleMenu"
                    >
                        <PanelLeftClose :size="24" />
                    </button>
                </div>
                <!-- No computador, só 8 px no fim da lista: com o logotipo vertical, o menu cabe sem rolar numa tela de 694 px de
                     altura (1534 × 694, Windows a 125%) mesmo com Configurações aberto e o link do Superadmin no rodapé. -->
                <nav class="flex-1 space-y-0.5 overflow-y-auto overscroll-contain px-3 pt-3 pb-4 lg:pt-0 lg:pb-2" aria-label="Principal">
                    <template v-for="i in items" :key="i.key">
                        <!-- Fora do plano: o item aparece com cadeado e leva a Plano e cobrança (administrador) ou explica. -->
                        <button
                            v-if="i.locked"
                            type="button"
                            class="flex items-center rounded-sm text-sm font-medium text-ink-700 transition-colors hover:bg-ink-050 hover:text-ink-900"
                            :class="mini ? 'mx-auto h-10 w-10 justify-center' : 'w-full gap-3 px-3 py-2.5 text-left'"
                            :aria-label="`${i.label} (no plano ${i.locked})`"
                            v-tooltip.right="`No plano ${i.locked}`"
                            @click="openLocked(i)"
                        >
                            <component :is="i.icon" :size="20" class="shrink-0" />
                            <template v-if="!mini"><span class="flex-1">{{ i.label }}</span><Lock :size="16" class="shrink-0 text-ink-500" aria-hidden="true" /></template>
                        </button>
                        <!-- Recolhido: só o ícone (com a dica à direita); o grupo leva à primeira página dele. -->
                        <Link
                            v-else-if="mini"
                            :href="i.href!"
                            class="relative mx-auto flex h-10 w-10 items-center justify-center rounded-sm transition-colors"
                            :class="i.active ? 'bg-accent-100 text-accent-600' : 'text-ink-700 hover:bg-ink-050 hover:text-ink-900'"
                            :aria-label="i.count ? `${i.label} (${i.count} aguardando você)` : i.label"
                            :aria-current="i.active ? 'page' : undefined"
                            v-tooltip.right="i.label"
                            ><component :is="i.icon" :size="20" class="shrink-0" /><span v-if="i.count" class="absolute top-1.5 right-1.5 h-2 w-2 rounded-full bg-accent-600" aria-hidden="true"
                        /></Link>
                        <Link
                            v-else-if="!i.children"
                            :href="i.href!"
                            class="flex items-center gap-3 rounded-sm px-3 py-2.5 text-sm transition-colors"
                            :class="i.active ? 'bg-accent-100 font-semibold text-ink-900' : 'font-medium text-ink-700 hover:bg-ink-050 hover:text-ink-900'"
                            :aria-current="i.active ? 'page' : undefined"
                            ><component :is="i.icon" :size="20" class="shrink-0" :class="{ 'text-accent-600': i.active }" /><span class="flex-1">{{ i.label }}</span
                            ><span v-if="i.count" class="rounded-full bg-accent-100 px-2 text-xs font-semibold text-accent-600" v-tooltip.right="'Aguardando você'"
                                >{{ i.count }}<span class="sr-only"> aguardando você</span></span
                            ></Link
                        >
                        <div v-else>
                            <button
                                type="button"
                                class="flex w-full items-center gap-3 rounded-sm px-3 py-2.5 text-left text-sm transition-colors"
                                :class="i.active ? 'font-semibold text-ink-900' : 'font-medium text-ink-700 hover:bg-ink-050 hover:text-ink-900'"
                                :aria-expanded="expanded === i.key"
                                :aria-controls="`nav-${i.key}`"
                                @click="toggle(i.key)"
                            >
                                <component :is="i.icon" :size="20" class="shrink-0" :class="{ 'text-accent-600': i.active }" />
                                <span class="flex-1">{{ i.label }}</span>
                                <span v-if="i.count" class="rounded-full bg-accent-100 px-2 text-xs font-semibold text-accent-600" v-tooltip.right="'Aguardando você'">{{ i.count }}<span class="sr-only"> aguardando você</span></span>
                                <ChevronDown :size="16" class="transition-transform duration-200" :class="{ 'rotate-180': expanded === i.key }" />
                            </button>
                            <UiCollapse :id="`nav-${i.key}`" :open="expanded === i.key">
                                <div class="mt-0.5 ml-[21px] space-y-0.5 border-l border-ink-100 pb-1 pl-2">
                                    <Link
                                        v-for="c in i.children"
                                        :key="c.key"
                                        :href="c.href"
                                        class="flex items-center gap-2.5 rounded-sm px-3 py-2 text-sm transition-colors"
                                        :class="c.active ? 'bg-accent-100 font-semibold text-ink-900' : 'font-medium text-ink-700 hover:bg-ink-050 hover:text-ink-900'"
                                        :aria-current="c.active ? 'page' : undefined"
                                    >
                                        <span class="min-w-0 flex-1 truncate">{{ c.label }}</span>
                                        <span v-if="c.count" class="rounded-full bg-accent-100 px-2 text-xs font-semibold text-accent-600">{{ c.count }}</span>
                                    </Link>
                                    <!-- Ação, não pasta: ícone de adicionar, cor de link (ultramar) e um respiro acima da lista de pastas;
                                         sem fundo no hover, o texto e o ícone escurecem (nanquim). -->
                                    <button
                                        v-if="i.key === 'envelopes' && has('folders')"
                                        type="button"
                                        class="mt-1 flex w-full items-center gap-2 rounded-sm px-3 py-2 text-left text-sm font-medium text-accent-600 transition-colors hover:text-accent-700"
                                        @click="folderModal = true"
                                    >
                                        <FolderPlus :size="18" aria-hidden="true" />Nova pasta
                                    </button>
                                </div>
                            </UiCollapse>
                        </div>
                    </template>
                </nav>
                <div v-if="user?.is_superadmin && !imp" class="shrink-0 border-t border-ink-100 p-3">
                    <Link
                        :href="route(has('superadmin.system') ? 'superadmin.system.dashboard' : 'superadmin.dashboard')"
                        class="flex items-center gap-3 rounded-sm text-sm font-medium text-brand-900 hover:bg-ink-050"
                        :class="mini ? 'mx-auto h-10 w-10 justify-center' : 'px-3 py-2.5'"
                        :aria-label="mini ? 'Superadmin' : undefined"
                        v-tooltip.right="mini ? 'Superadmin' : null"
                        ><ShieldCheck :size="20" class="shrink-0" /><template v-if="!mini">Superadmin</template></Link
                    >
                </div>
            </div>
        </aside>

        <div class="flex min-w-0 flex-1 flex-col">
            <div v-if="imp" class="flex flex-wrap items-center justify-center gap-x-4 gap-y-1 bg-warning-100 px-4 py-2 text-center text-sm">
                <span>Você está acessando como <b>{{ user?.name }}</b> ({{ user?.email }})<template v-if="imp.since"> desde {{ formatTime(imp.since) }}; termina sozinho às {{ formatTime(imp.until ?? imp.since) }}</template>.</span>
                <button type="button" class="font-semibold text-accent-600 underline" @click="router.post(route('impersonate.stop'))">Voltar ao Superadmin</button>
            </div>
            <header ref="headerEl" class="sticky top-0 z-30 flex h-16 items-center gap-3 border-b border-ink-100 bg-white px-4">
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
                <Link :href="route('home')" class="shrink-0 lg:hidden"><AppLogo :name="page.props.app.name" size="lg" /></Link>
                <!-- Computador com o menu recolhido: o botão de expandir fica aqui, antes da busca (aberto, no topo do menu). O
                     -m-2 p-2 mantém a área de toque de 40 px com o ícone no recuo do cabeçalho e a busca a 12 px dele; sem
                     fundo no hover, o ícone escurece. -->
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
                <GlobalSearch v-if="user" class="hidden sm:block" />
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
                <GlobalSearch class="!w-full" autofocus />
            </div>
            <div v-if="user?.marketing_prompt" class="flex flex-wrap items-center gap-x-4 gap-y-2 border-b border-ink-100 bg-accent-100 px-4 py-2.5 text-sm" :inert="mobileOpen">
                <span class="flex min-w-0 flex-[1_1_320px] items-start gap-2">
                    <MessageCircle :size="20" class="shrink-0 text-accent-600" />
                    <span>Quer receber dicas, novidades e ofertas do {{ page.props.app.name }} pelo WhatsApp e por e-mail? Você pode cancelar quando quiser.</span>
                </span>
                <span class="flex shrink-0 gap-2">
                    <UiButton size="sm" variant="primary" :loading="prompting" @click="answerPrompt(true)">Quero receber</UiButton>
                    <UiButton size="sm" variant="ghost" :disabled="prompting" @click="answerPrompt(false)">Agora não</UiButton>
                </span>
            </div>
            <!-- tabindex -1: o "Pular para o conteúdo" leva o foco para cá. Com o menu do celular aberto por cima, o conteúdo e o
                 rodapé ficam inert (fora do Tab e do leitor de tela). -->
            <main id="conteudo" tabindex="-1" class="flex-1" :inert="mobileOpen"><slot /></main>
            <!-- Com a Ajuda, folga à direita para o botão flutuante não cobrir o texto. -->
            <footer
                class="flex min-h-12 flex-wrap items-center justify-between gap-x-4 gap-y-1 border-t border-ink-100 py-2 pl-4 text-[10px] text-ink-700 sm:pl-6"
                :class="help ? 'pr-20 sm:pr-24' : 'pr-4 sm:pr-6'"
                :inert="mobileOpen"
            >
                <span>{{ page.props.app.name }} v{{ page.props.app.version }}</span>
                <a href="/verificar" class="hover:underline">Verificar autenticidade</a>
            </footer>
        </div>

        <UiModal v-model:open="folderModal" title="Nova pasta" size="sm">
            <form id="nav-folder-form" @submit.prevent="createFolder"><UiInput v-model="folderName" label="Nome da pasta" required maxlength="80" autofocus /></form>
            <template #footer>
                <UiButton variant="ghost" @click="folderModal = false">Cancelar</UiButton>
                <UiButton variant="primary" type="submit" form="nav-folder-form" :disabled="!folderName">Criar</UiButton>
            </template>
        </UiModal>
        <HelpPanel v-if="user && help" />
        <HelpFab v-if="user && help" :open="support.open" :unread="support.unread" controls="painel-ajuda" @toggle="toggleSupport()" />
        <UiToaster />
    </div>
</template>
