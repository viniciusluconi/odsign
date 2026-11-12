<script setup lang="ts">
import { computed, ref, watch, type Component } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import {
    BarChart3,
    ChevronDown,
    Contact,
    FileSearch,
    FolderPlus,
    House,
    LayoutTemplate,
    Mail,
    Menu,
    MessageCircle,
    Search,
    Settings,
    ShieldCheck,
    X,
} from '@/icons';
import AppLogo from '@/Components/AppLogo.vue';
import UiToaster from '@/Components/ui/UiToaster.vue';
import UserMenu from '@/Components/UserMenu.vue';
import GlobalSearch from '@/Components/GlobalSearch.vue';
import NotificationBell from '@/Components/Notifications/NotificationBell.vue';
import UiModal from '@/Components/ui/UiModal.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCollapse from '@/Components/ui/UiCollapse.vue';
import { useFeature } from '@/composables/useFeature';
import { useMobileNav } from '@/composables/useMobileNav';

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
    href?: string;
    active: boolean;
    children?: NavChild[];
    hidden?: boolean;
}

const page = usePage();
const user = computed(() => page.props.auth.user);
const imp = computed(() => page.props.auth.impersonating);
const { has } = useFeature();
const pathname = computed(() => page.url.split('?')[0]);
const query = computed(() => new URLSearchParams(page.url.split('?')[1] ?? ''));
const isRoute = (r: string) => pathname.value === new URL(route(r)).pathname;

// Contadores só existem na listagem de envelopes; nas demais páginas ficam ocultos.
const counts = computed(() => page.props.counts as { drafts?: number; action?: number } | undefined);
const folders = computed(() => page.props.nav?.folders ?? []);
const admin = computed(() => user.value?.role === 'admin');

const items = computed<NavItem[]>(() => {
    const onEnvelopes = isRoute('envelopes.index');
    const folder = query.value.get('folder') ?? 'all';
    const envFolder = (key: string, label: string, count?: number): NavChild => ({
        key,
        label,
        count,
        href: route('envelopes.index', key === 'all' ? {} : { folder: key }),
        active: onEnvelopes && folder === key,
    });

    const onTemplates = isRoute('templates.index');
    const view = query.value.get('view') ?? 'all';
    const tplView = (key: string, label: string): NavChild => ({
        key,
        label,
        href: route('templates.index', key === 'all' ? {} : { view: key }),
        active: onTemplates && view === key,
    });

    const settings = (r: string, label: string): NavChild => ({ key: r, label, href: route(r), active: isRoute(r) });

    return (
        [
            { key: 'home', label: 'Início', icon: House, href: route('home'), active: pathname.value === '/' },
            {
                key: 'envelopes',
                label: 'Envelopes',
                icon: Mail,
                active: pathname.value.startsWith('/envelopes'),
                children: [
                    envFolder('all', 'Todos os envelopes'),
                    envFolder('action', 'Ação necessária', counts.value?.action),
                    envFolder('drafts', 'Rascunhos', counts.value?.drafts),
                    envFolder('inprogress', 'Em curso'),
                    envFolder('completed', 'Concluídos'),
                    envFolder('expiring', 'Expiram em breve'),
                    envFolder('deleted', 'Eliminados'),
                    ...(has('folders') ? folders.value.map((f) => envFolder(`f${f.id}`, f.name)) : []),
                ],
            },
            {
                key: 'templates',
                label: 'Modelos',
                icon: LayoutTemplate,
                active: pathname.value.startsWith('/modelos'),
                hidden: !has('templates'),
                children: [tplView('all', 'Todos os modelos'), tplView('mine', 'Meus modelos'), tplView('deleted', 'Eliminados')],
            },
            { key: 'reports', label: 'Relatórios', icon: BarChart3, href: route('reports.index'), active: pathname.value.startsWith('/relatorios'), hidden: !has('reports') },
            { key: 'contacts', label: 'Contatos', icon: Contact, href: route('contacts.index'), active: pathname.value.startsWith('/contatos'), hidden: !has('contacts') },
            {
                key: 'settings',
                label: 'Configurações',
                icon: Settings,
                active: pathname.value.startsWith('/configuracoes'),
                children: [
                    settings('settings.profile', 'Perfil e assinatura'),
                    settings('settings.notifications', 'Notificações'),
                    // API: tokens de acesso e, com a funcionalidade no plano, webhooks (abas da mesma página).
                    ...(admin.value ? [settings('settings.account', 'Conta'), settings('settings.plan', 'Plano e cobrança'), settings('settings.users', 'Usuários'), settings('settings.api', 'API')] : []),
                ],
            },
        ] as NavItem[]
    ).filter((i) => !i.hidden);
});

// Apenas um item expansível aberto por vez; começa no grupo da página atual.
const expanded = ref<string | null>(items.value.find((i) => i.children && i.active)?.key ?? null);
const toggle = (key: string) => (expanded.value = expanded.value === key ? null : key);

const mobileOpen = useMobileNav();
// Celular: a busca global abre numa linha abaixo do cabeçalho (o campo não cabe ao lado do logotipo).
const searchOpen = ref(false);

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
    { label: 'Configurações da conta', action: () => router.visit(route('settings.account')), hidden: user.value?.role !== 'admin' },
    { label: 'Superadmin', action: () => router.visit(route('superadmin.dashboard')), hidden: !user.value?.is_superadmin || !!imp.value },
    { divider: true, label: '' },
    { label: 'Sair', action: () => router.post(route('logout')) },
]);
</script>

<template>
    <div class="flex min-h-screen">
        <div v-if="mobileOpen" class="fixed inset-0 z-40 bg-brand-950/40 lg:hidden" aria-hidden="true" @click="mobileOpen = false" />
        <aside
            class="fixed inset-y-0 left-0 z-50 flex w-64 shrink-0 flex-col border-r border-ink-100 bg-white transition-transform duration-200 lg:sticky lg:top-0 lg:z-auto lg:h-screen lg:translate-x-0"
            :class="mobileOpen ? 'translate-x-0' : '-translate-x-full'"
        >
            <div class="flex h-16 shrink-0 items-center justify-between px-5">
                <Link :href="route('home')"><AppLogo :name="page.props.app.name" size="lg" /></Link>
                <button type="button" class="-mr-2 rounded-sm p-2 text-ink-700 hover:bg-ink-050 lg:hidden" aria-label="Fechar menu" @click="mobileOpen = false"><X :size="24" /></button>
            </div>
            <nav class="flex-1 space-y-0.5 overflow-y-auto px-3 pb-4" aria-label="Principal">
                <template v-for="i in items" :key="i.key">
                    <Link
                        v-if="!i.children"
                        :href="i.href!"
                        class="flex items-center gap-3 rounded-sm px-3 py-2.5 text-sm transition-colors"
                        :class="i.active ? 'bg-accent-100 font-semibold text-ink-900' : 'font-medium text-ink-700 hover:bg-ink-050 hover:text-ink-900'"
                        :aria-current="i.active ? 'page' : undefined"
                        ><component :is="i.icon" :size="20" :filled="i.active" class="shrink-0" :class="{ 'text-accent-600': i.active }" />{{ i.label }}</Link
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
                            <component :is="i.icon" :size="20" :filled="i.active" class="shrink-0" :class="{ 'text-accent-600': i.active }" />
                            <span class="flex-1">{{ i.label }}</span>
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
                                <!-- Ação, não pasta: ícone de adicionar, cor de link (ultramar) e um respiro acima da lista de pastas. -->
                                <button
                                    v-if="i.key === 'envelopes' && has('folders')"
                                    type="button"
                                    class="mt-1 flex w-full items-center gap-2 rounded-sm px-3 py-2 text-left text-sm font-medium text-accent-600 hover:bg-ink-050"
                                    @click="folderModal = true"
                                >
                                    <FolderPlus :size="18" aria-hidden="true" />Nova pasta
                                </button>
                            </div>
                        </UiCollapse>
                    </div>
                </template>
            </nav>
            <div class="shrink-0 space-y-0.5 border-t border-ink-100 p-3">
                <Link v-if="user?.is_superadmin && !imp" :href="route('superadmin.dashboard')" class="flex items-center gap-3 rounded-sm px-3 py-2.5 text-sm font-medium text-brand-900 hover:bg-ink-050"><ShieldCheck :size="20" class="shrink-0" />Superadmin</Link>
                <a href="/verificar" class="flex items-center gap-3 rounded-sm px-3 py-2.5 text-sm font-medium text-ink-700 hover:bg-ink-050 hover:text-ink-900"><FileSearch :size="20" class="shrink-0" />Verificar documento</a>
            </div>
        </aside>

        <div class="flex min-w-0 flex-1 flex-col">
            <div v-if="imp" class="flex flex-wrap items-center justify-center gap-x-4 gap-y-1 bg-warning-100 px-4 py-2 text-center text-sm">
                <span>Você está acessando como <b>{{ user?.name }}</b> ({{ user?.email }}).</span>
                <button type="button" class="font-semibold text-accent-600 underline" @click="router.post(route('impersonate.stop'))">Voltar ao Superadmin</button>
            </div>
            <header class="sticky top-0 z-30 flex h-16 items-center gap-3 border-b border-ink-100 bg-white px-4">
                <button type="button" class="rounded-sm p-2 text-ink-700 hover:bg-ink-050 lg:hidden" aria-label="Abrir menu" :aria-expanded="mobileOpen" @click="mobileOpen = true"><Menu :size="24" /></button>
                <Link :href="route('home')" class="shrink-0 lg:hidden"><AppLogo :name="page.props.app.name" size="lg" /></Link>
                <GlobalSearch v-if="user" class="hidden sm:block" />
                <div class="ml-auto flex items-center gap-2">
                    <button v-if="user" type="button" class="rounded-sm p-2 text-ink-700 hover:bg-ink-050 sm:hidden" aria-label="Pesquisar" :aria-expanded="searchOpen" @click="searchOpen = !searchOpen">
                        <component :is="searchOpen ? X : Search" :size="24" />
                    </button>
                    <NotificationBell v-if="user" />
                    <UserMenu v-if="user" :user="user" :items="menu" />
                </div>
            </header>
            <div v-if="user && searchOpen" class="sticky top-16 z-30 border-b border-ink-100 bg-white px-4 py-2 sm:hidden">
                <GlobalSearch class="!w-full" autofocus />
            </div>
            <div v-if="user?.marketing_prompt" class="flex flex-wrap items-center gap-x-4 gap-y-2 border-b border-ink-100 bg-accent-100 px-4 py-2.5 text-sm">
                <span class="flex min-w-0 flex-[1_1_320px] items-start gap-2">
                    <MessageCircle :size="20" class="shrink-0 text-accent-600" />
                    <span>Quer receber dicas, novidades e ofertas do {{ page.props.app.name }} pelo WhatsApp e por e-mail? Você pode cancelar quando quiser.</span>
                </span>
                <span class="flex shrink-0 gap-2">
                    <UiButton size="sm" variant="primary" :loading="prompting" @click="answerPrompt(true)">Quero receber</UiButton>
                    <UiButton size="sm" variant="ghost" :disabled="prompting" @click="answerPrompt(false)">Agora não</UiButton>
                </span>
            </div>
            <main id="conteudo" class="flex-1"><slot /></main>
            <footer class="flex min-h-12 flex-wrap items-center gap-x-4 gap-y-1 border-t border-ink-100 px-4 py-2 text-[10px] text-ink-700 sm:px-6">
                <span>{{ page.props.app.name }} v{{ page.props.app.version }} · {{ user?.account?.name }}</span>
                <a href="/verificar" class="hover:underline">Verificar autenticidade</a>
                <span class="w-full sm:ml-auto sm:w-auto">Assinatura eletrônica conforme Lei 14.063/2020 e MP 2.200-2/2001</span>
            </footer>
        </div>

        <UiModal v-model:open="folderModal" title="Nova pasta" size="sm">
            <form id="nav-folder-form" @submit.prevent="createFolder"><UiInput v-model="folderName" label="Nome da pasta" required maxlength="80" autofocus /></form>
            <template #footer>
                <UiButton variant="ghost" @click="folderModal = false">Cancelar</UiButton>
                <UiButton variant="primary" type="submit" form="nav-folder-form" :disabled="!folderName">Criar</UiButton>
            </template>
        </UiModal>
        <UiToaster />
    </div>
</template>
