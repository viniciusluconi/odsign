<script setup lang="ts">
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import AppLayout from './AppLayout.vue';
import { useFeature } from '@/composables/useFeature';

defineProps<{ title: string }>();
const page = usePage();
const { has } = useFeature();
const isActive = (r: string) => page.url.split('?')[0] === new URL(route(r)).pathname;
const admin = computed(() => page.props.auth.user?.role === 'admin');
const items = computed(() =>
    [
        { label: 'Perfil e assinatura', route: 'settings.profile', show: true },
        { label: 'Conta', route: 'settings.account', show: admin.value },
        { label: 'Usuários', route: 'settings.users', show: admin.value },
        { label: 'Webhooks', route: 'settings.webhooks', show: admin.value && has('webhooks') },
    ].filter((i) => i.show),
);
</script>

<template>
    <AppLayout>
        <div class="flex min-h-[calc(100vh-112px)]">
            <aside class="w-[280px] shrink-0 border-r border-ink-100 bg-white py-5">
                <p class="px-5 pb-2 text-xs font-semibold tracking-wide text-ink-700 uppercase">Configurações</p>
                <Link
                    v-for="i in items"
                    :key="i.route"
                    :href="route(i.route)"
                    class="block border-l-4 py-[11px] pl-5 text-sm"
                    :class="isActive(i.route) ? 'border-brand-900 bg-ink-050 font-semibold' : 'border-transparent hover:bg-ink-050'"
                    >{{ i.label }}</Link
                >
            </aside>
            <section class="min-w-0 flex-1 px-12 py-8">
                <h1 class="mb-6 text-[32px] leading-10 font-normal">{{ title }}</h1>
                <slot />
            </section>
        </div>
    </AppLayout>
</template>
