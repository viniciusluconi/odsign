<script setup lang="ts">
import { computed } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import { CircleHelp, ShieldCheck } from '@lucide/vue';
import AppLogo from '@/Components/AppLogo.vue';
import UiToaster from '@/Components/ui/UiToaster.vue';
import UiDropdown from '@/Components/ui/UiDropdown.vue';
import { useFeature } from '@/composables/useFeature';

const page = usePage();
const user = computed(() => page.props.auth.user);
const imp = computed(() => page.props.auth.impersonating);
const { has } = useFeature();
const path = computed(() => page.url);

const tabs = computed(() =>
    [
        { label: 'Início', href: route('home'), active: path.value === '/' },
        { label: 'Envelopes', href: route('envelopes.index'), active: path.value.startsWith('/envelopes') },
        { label: 'Modelos', href: route('templates.index'), active: path.value.startsWith('/modelos'), hidden: !has('templates') },
        { label: 'Relatórios', href: route('reports.index'), active: path.value.startsWith('/relatorios'), hidden: !has('reports') },
        { label: 'Contatos', href: route('contacts.index'), active: path.value.startsWith('/contatos'), hidden: !has('contacts') },
        { label: 'Configurações', href: route('settings.profile'), active: path.value.startsWith('/configuracoes') },
    ].filter((t) => !t.hidden),
);

const menu = computed(() => [
    { label: 'Meu perfil', action: () => router.visit(route('settings.profile')) },
    { label: 'Configurações da conta', action: () => router.visit(route('settings.account')), hidden: user.value?.role !== 'admin' },
    { label: 'Superadmin', action: () => router.visit(route('superadmin.dashboard')), hidden: !user.value?.is_superadmin || !!imp.value },
    { divider: true, label: '' },
    { label: 'Sair', action: () => router.post(route('logout')) },
]);
</script>

<template>
    <div class="flex min-h-screen flex-col">
        <div v-if="imp" class="flex items-center justify-center gap-4 bg-warning-100 px-4 py-2 text-sm">
            <span>Você está acessando como <b>{{ user?.name }}</b> ({{ user?.email }}).</span>
            <button type="button" class="font-semibold text-accent-600 underline" @click="router.post(route('impersonate.stop'))">Voltar ao Superadmin</button>
        </div>
        <header class="sticky top-0 z-30 flex h-16 items-center border-b border-ink-100 bg-white px-4">
            <Link :href="route('home')" class="mr-6"><AppLogo :name="page.props.app.name" /></Link>
            <nav class="flex h-full overflow-x-auto" aria-label="Principal">
                <Link
                    v-for="t in tabs"
                    :key="t.label"
                    :href="t.href"
                    class="relative flex h-full items-center px-5 font-semibold whitespace-nowrap transition-colors duration-200"
                    :class="t.active ? 'text-ink-900 after:absolute after:inset-x-3 after:bottom-0 after:h-1 after:bg-brand-900' : 'text-ink-700 hover:text-ink-900'"
                    :aria-current="t.active ? 'page' : undefined"
                    >{{ t.label }}</Link
                >
            </nav>
            <div class="ml-auto flex items-center gap-2">
                <Link v-if="user?.is_superadmin && !imp" :href="route('superadmin.dashboard')" class="hidden items-center gap-1 rounded-sm px-3 py-1.5 text-sm font-medium text-brand-900 hover:bg-ink-050 md:flex"><ShieldCheck :size="18" />Superadmin</Link>
                <a href="/verificar" class="rounded-sm p-2 text-ink-700 hover:bg-ink-050" title="Verificar documento"><CircleHelp :size="22" /></a>
                <UiDropdown :items="menu" label="Perfil">
                    <button type="button" class="flex h-10 w-10 items-center justify-center rounded-full bg-[#CAF4FC] text-sm font-semibold" :aria-label="`Perfil de ${user?.name}`">{{ user?.initials }}</button>
                </UiDropdown>
            </div>
        </header>
        <main id="conteudo" class="flex-1"><slot /></main>
        <footer class="flex h-12 items-center gap-4 border-t border-ink-100 px-6 text-[10px] text-ink-700">
            <span>{{ page.props.app.name }} · {{ user?.account?.name }}</span>
            <a href="/verificar" class="hover:underline">Verificar autenticidade</a>
            <span class="ml-auto">Assinatura eletrônica conforme Lei 14.063/2020 e MP 2.200-2/2001</span>
        </footer>
        <UiToaster />
    </div>
</template>
