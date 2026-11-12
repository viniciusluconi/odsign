<script setup lang="ts">
import { computed } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import { LayoutDashboard, Building2, Package, Receipt, ToggleRight, Plug, ArrowLeft, History, ShieldCheck, Settings, MessageCircle, MessageSquareText, Menu, X } from '@/icons';
import AppLogo from '@/Components/AppLogo.vue';
import UiPageHeader from '@/Components/ui/UiPageHeader.vue';
import UiToaster from '@/Components/ui/UiToaster.vue';
import UserMenu from '@/Components/UserMenu.vue';
import NotificationBell from '@/Components/Notifications/NotificationBell.vue';
import { useFeature } from '@/composables/useFeature';
import { useMobileNav } from '@/composables/useMobileNav';

defineProps<{ title: string }>();
const page = usePage();
const user = computed(() => page.props.auth.user);
const menu = [
    { label: 'Meu perfil', action: () => router.visit(route('settings.profile')) },
    { label: 'Voltar ao app', action: () => router.visit(route('home')) },
    { divider: true, label: '' },
    { label: 'Sair', action: () => router.post(route('logout')) },
];
const { has } = useFeature();
// Celular e tablet: menu lateral recolhível, aberto pelo botão do cabeçalho.
const mobileOpen = useMobileNav();
interface NavItem { label: string; route: string; prefix: string | string[]; exact?: boolean; icon: unknown; show?: boolean }
// Grupos sem título nem espaçamento entre si. "Contas e usuários" une as duas telas (abas).
const groups = computed(() =>
    [
        { items: [{ label: 'Painel', route: 'superadmin.dashboard', prefix: '/superadmin', exact: true, icon: LayoutDashboard }] },
        {
            items: [
                { label: 'Contas e usuários', route: has('superadmin.accounts') ? 'superadmin.accounts.index' : 'superadmin.users.index', prefix: ['/superadmin/contas', '/superadmin/usuarios'], icon: Building2, show: has('superadmin.accounts') || has('superadmin.users') },
            ],
        },
        {
            items: [
                { label: 'Planos', route: 'superadmin.plans.index', prefix: '/superadmin/planos', icon: Package, show: has('superadmin.plans') },
                { label: 'Cobranças', route: 'superadmin.billing.index', prefix: '/superadmin/cobrancas', icon: Receipt, show: has('superadmin.billing') },
            ],
        },
        {
            items: [
                { label: 'Funcionalidades', route: 'superadmin.features.index', prefix: '/superadmin/funcionalidades', icon: ToggleRight },
                { label: 'Integrações', route: 'superadmin.integrations.index', prefix: '/superadmin/integracoes', icon: Plug, show: has('superadmin.integrations') },
                { label: 'WhatsApp', route: 'superadmin.whatsapp.index', prefix: '/superadmin/whatsapp', icon: MessageCircle, show: has('superadmin.integrations') },
                { label: 'SMS', route: 'superadmin.sms.index', prefix: '/superadmin/sms', icon: MessageSquareText, show: has('superadmin.integrations') },
            ],
        },
        {
            items: [
                { label: 'Equipe Superadmin', route: 'superadmin.team.index', prefix: '/superadmin/equipe', icon: ShieldCheck, show: has('superadmin.team') },
                { label: 'Log de atividades', route: 'superadmin.activity', prefix: '/superadmin/atividades', icon: History },
            ],
        },
        { items: [{ label: 'Configurações', route: 'superadmin.settings.general', prefix: '/superadmin/configuracoes', icon: Settings, show: has('superadmin.system') }] },
    ]
        .map((g) => ({ ...g, items: (g.items as NavItem[]).filter((i) => i.show !== false) }))
        .filter((g) => g.items.length),
);
const path = computed(() => page.url.split('?')[0]);
const isActive = (i: NavItem) => (i.exact ? path.value === i.prefix : ([] as string[]).concat(i.prefix).some((p) => path.value.startsWith(p)));
</script>

<template>
    <div class="flex min-h-screen">
        <div v-if="mobileOpen" class="fixed inset-0 z-40 bg-brand-950/40 lg:hidden" aria-hidden="true" @click="mobileOpen = false" />
        <aside
            class="fixed inset-y-0 left-0 z-50 flex w-64 shrink-0 flex-col bg-brand-950 text-white transition-transform duration-200 lg:sticky lg:top-0 lg:z-auto lg:h-screen lg:translate-x-0"
            :class="mobileOpen ? 'translate-x-0' : '-translate-x-full'"
        >
            <!-- Barra lateral escura: versão vertical negativa da marca do Superadmin (identidade visual v2). -->
            <div class="relative flex shrink-0 justify-center px-5 pt-7 pb-6">
                <Link :href="route('superadmin.dashboard')"><AppLogo dark superadmin :name="page.props.app.name" /></Link>
                <button type="button" class="absolute top-3 right-3 rounded-sm p-2 text-white/80 hover:bg-white/10 lg:hidden" aria-label="Fechar menu" @click="mobileOpen = false"><X :size="24" /></button>
            </div>
            <nav class="flex-1 space-y-0.5 overflow-y-auto px-2" aria-label="Superadmin">
                <div v-for="(g, gi) in groups" :key="gi">
                    <div class="space-y-0.5">
                        <Link
                            v-for="i in g.items"
                            :key="i.route"
                            :href="route(i.route)"
                            class="flex items-center gap-3 rounded-sm px-3 py-2.5 text-sm transition-colors"
                            :class="isActive(i) ? 'bg-white/10 font-semibold text-accent-300' : 'font-medium text-white/80 hover:bg-white/10'"
                            :aria-current="isActive(i) ? 'page' : undefined"
                            ><component :is="i.icon" :size="20" :filled="isActive(i)" class="shrink-0" />{{ i.label }}</Link
                        >
                    </div>
                </div>
            </nav>
            <button type="button" class="m-3 flex items-center gap-3 rounded-sm px-3 py-2 text-sm font-medium text-white/80 hover:bg-white/10" @click="router.visit(route('home'))"><ArrowLeft :size="20" class="shrink-0" />Voltar ao app</button>
            <p class="px-6 pb-3 text-[11px] text-white/40">Versão {{ page.props.app.version }}</p>
        </aside>
        <div class="flex min-w-0 flex-1 flex-col bg-white">
            <header class="sticky top-0 z-30 flex h-16 items-center gap-3 border-b border-ink-100 bg-white px-4 lg:static lg:px-8">
                <button type="button" class="rounded-sm p-2 text-ink-700 hover:bg-ink-050 lg:hidden" aria-label="Abrir menu" :aria-expanded="mobileOpen" @click="mobileOpen = true"><Menu :size="24" /></button>
                <!-- Barra superior clara no celular (a lateral fica recolhida): horizontal em cor. A versão com o selo
                     SUPERADMIN pede 32 px de altura (≈ 270 px) e não cabe ao lado do menu, do sino e do avatar em 390 px. -->
                <Link :href="route('superadmin.dashboard')" class="shrink-0 lg:hidden" aria-label="Superadmin"><AppLogo :name="page.props.app.name" /></Link>
                <div class="ml-auto flex items-center gap-2">
                    <NotificationBell v-if="user" />
                    <UserMenu v-if="user" :user="user" :items="menu" />
                </div>
            </header>
            <main class="min-w-0 flex-1 px-4 py-6 sm:px-6 lg:p-8">
                <!-- Título e botões da página no conteúdo, como no app (o cabeçalho fica com o sino e o menu do usuário). -->
                <UiPageHeader :title="title" class="mb-6"><slot name="actions" /></UiPageHeader>
                <slot />
            </main>
        </div>
        <UiToaster />
    </div>
</template>
