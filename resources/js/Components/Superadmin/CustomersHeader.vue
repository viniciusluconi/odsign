<script setup lang="ts">
import { computed } from 'vue';
import { Building2, Users } from '@lucide/vue';
import StatCard from '@/Components/StatCard.vue';
import PageTabs from './PageTabs.vue';
import type { CustomerCan, CustomerKpis } from './types';

/** Topo comum de Clientes: indicadores da base e abas Contas | Usuários (cada aba é uma rota). */
const props = defineProps<{ kpis: CustomerKpis; can: CustomerCan; tab: 'accounts' | 'users' }>();
const tabs = computed(() =>
    [
        { key: 'accounts', label: 'Contas', icon: Building2, href: route('superadmin.accounts.index'), count: props.kpis.accounts_active + props.kpis.accounts_suspended, show: props.can.accounts },
        { key: 'users', label: 'Usuários', icon: Users, href: route('superadmin.users.index'), count: props.kpis.users, show: props.can.users },
    ].filter((t) => t.show)
        .map(({ show: _show, ...t }) => t),
);
const pct = (a: number, b: number) => (b ? Math.round((a / b) * 100) : 0);
</script>

<template>
    <div class="mb-6 grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4">
        <StatCard label="Contas ativas" :value="kpis.accounts_active" :detail="`${kpis.accounts_suspended} suspensa(s) · ${kpis.accounts_new} nova(s) em 30 dias`" :href="can.accounts ? route('superadmin.accounts.index', { view: 'active' }) : undefined" />
        <StatCard label="Usuários clientes" :value="kpis.users" :detail="`${kpis.users_blocked} bloqueado(s)`" :href="can.users ? route('superadmin.users.index') : undefined" />
        <StatCard label="Ativos em 7 dias" :value="kpis.users_active_7d" :detail="`${pct(kpis.users_active_7d, kpis.users)}% da base de usuários`" tone="accent" :href="can.users ? route('superadmin.users.index', { sort: 'login' }) : undefined" />
        <StatCard label="Envelopes no mês" :value="kpis.envelopes_month" detail="enviados por todas as contas" />
    </div>
    <PageTabs :model-value="tab" :tabs="tabs" label="Clientes" />
</template>
