<script setup lang="ts">
import { computed } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import { LayoutDashboard, Building2, Users, Package, Receipt, ToggleRight, Plug, Server, ArrowLeft, History } from '@lucide/vue';
import AppLogo from '@/Components/AppLogo.vue';
import UiToaster from '@/Components/ui/UiToaster.vue';
import { useFeature } from '@/composables/useFeature';

defineProps<{ title: string }>();
const page = usePage();
const { has } = useFeature();
const items = computed(() =>
    [
        { label: 'Painel', route: 'superadmin.dashboard', prefix: '/superadmin', exact: true, icon: LayoutDashboard },
        { label: 'Contas', route: 'superadmin.accounts.index', prefix: '/superadmin/contas', icon: Building2, key: 'superadmin.accounts' },
        { label: 'Usuários', route: 'superadmin.users.index', prefix: '/superadmin/usuarios', icon: Users, key: 'superadmin.users' },
        { label: 'Planos', route: 'superadmin.plans.index', prefix: '/superadmin/planos', icon: Package, key: 'superadmin.plans' },
        { label: 'Cobranças', route: 'superadmin.billing.index', prefix: '/superadmin/cobrancas', icon: Receipt, key: 'superadmin.billing' },
        { label: 'Funcionalidades', route: 'superadmin.features.index', prefix: '/superadmin/funcionalidades', icon: ToggleRight },
        { label: 'Integrações', route: 'superadmin.integrations.index', prefix: '/superadmin/integracoes', icon: Plug, key: 'superadmin.integrations' },
        { label: 'Sistema', route: 'superadmin.system.index', prefix: '/superadmin/sistema', icon: Server, key: 'superadmin.system' },
    ].filter((i) => !i.key || has(i.key)),
);
const isActive = (i: { prefix: string; exact?: boolean }) => (i.exact ? page.url.split('?')[0] === i.prefix : page.url.startsWith(i.prefix));
</script>

<template>
    <div class="flex min-h-screen">
        <aside class="sticky top-0 flex h-screen w-64 shrink-0 flex-col bg-brand-950 text-white">
            <div class="flex h-16 items-center px-5"><AppLogo dark :name="page.props.app.name" /></div>
            <p class="px-5 pb-2 text-xs font-semibold tracking-wider text-white/50 uppercase">Superadmin</p>
            <nav class="flex-1 space-y-0.5 px-2" aria-label="Superadmin">
                <Link
                    v-for="i in items"
                    :key="i.route"
                    :href="route(i.route)"
                    class="flex items-center gap-3 rounded-sm px-3 py-2.5 text-sm transition-colors"
                    :class="isActive(i) ? 'bg-white/15 font-semibold' : 'text-white/80 hover:bg-white/10'"
                    ><component :is="i.icon" :size="18" />{{ i.label }}</Link
                >
                <Link :href="route('superadmin.activity')" class="flex items-center gap-3 rounded-sm px-3 py-2.5 text-sm text-white/60 hover:bg-white/10" :class="{ 'bg-white/15 text-white': page.url.startsWith('/superadmin/atividades') }"><History :size="18" />Log de atividades</Link>
            </nav>
            <button type="button" class="m-3 flex items-center gap-2 rounded-sm px-3 py-2 text-sm text-white/80 hover:bg-white/10" @click="router.visit(route('home'))"><ArrowLeft :size="18" />Voltar ao app</button>
        </aside>
        <div class="flex min-w-0 flex-1 flex-col bg-surface-muted">
            <header class="flex h-16 items-center justify-between border-b border-ink-100 bg-white px-8">
                <h1 class="text-xl font-medium">{{ title }}</h1>
                <div class="flex items-center gap-3"><slot name="actions" /><span class="text-sm text-ink-700">{{ page.props.auth.user?.name }}</span></div>
            </header>
            <main class="flex-1 p-8"><slot /></main>
        </div>
        <UiToaster />
    </div>
</template>
