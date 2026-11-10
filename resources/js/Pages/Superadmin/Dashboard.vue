<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { CircleCheck, CircleAlert, CircleMinus } from '@lucide/vue';
import SuperadminLayout from '@/Layouts/SuperadminLayout.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import { money, formatDate } from '@/lib/format';

interface Check { ok: boolean | null; error?: string | null; driver?: string; disk?: string; pending?: number | null; failed?: number | null }
defineProps<{
    stats: { accounts_active: number; accounts_suspended: number; users: number; mrr: number; overdue_count: number; overdue_value: number; envelopes_month: number };
    integrations: { type: string; active: boolean; ok: boolean | null; last_error: string | null; tested_at: string | null }[];
    system: Record<string, Check>;
    activity: { id: number; user: string; action: string; target: string; created_at: string }[];
}>();
const names: Record<string, string> = { asaas: 'Asaas', s3: 'Armazenamento S3', mail: 'E-mail', webhooks: 'Webhooks', database: 'Banco de dados', cache: 'Cache', redis: 'Redis', storage: 'Armazenamento', queue: 'Filas' };
</script>

<template>
    <Head title="Superadmin" />
    <SuperadminLayout title="Painel">
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <Link :href="route('superadmin.accounts.index', { view: 'active' })" class="rounded-lg border border-ink-100 bg-white p-5 hover:border-ink-300"><p class="text-sm text-ink-700">Contas ativas</p><p class="mt-1 text-3xl font-semibold">{{ stats.accounts_active }}</p><p class="text-xs text-ink-700">{{ stats.accounts_suspended }} suspensa(s)</p></Link>
            <Link :href="route('superadmin.users.index')" class="rounded-lg border border-ink-100 bg-white p-5 hover:border-ink-300"><p class="text-sm text-ink-700">Usuários</p><p class="mt-1 text-3xl font-semibold">{{ stats.users }}</p><p class="text-xs text-ink-700">{{ stats.envelopes_month }} envelope(s) enviados no mês</p></Link>
            <Link :href="route('superadmin.billing.index', { tab: 'subscriptions' })" class="rounded-lg border border-ink-100 bg-white p-5 hover:border-ink-300"><p class="text-sm text-ink-700">Receita mensal recorrente</p><p class="mt-1 text-3xl font-semibold">{{ money(stats.mrr) }}</p></Link>
            <Link :href="route('superadmin.billing.index', { status: 'overdue' })" class="rounded-lg border border-ink-100 bg-white p-5 hover:border-ink-300"><p class="text-sm text-ink-700">Cobranças vencidas</p><p class="mt-1 text-3xl font-semibold" :class="{ 'text-danger-600': stats.overdue_count }">{{ stats.overdue_count }}</p><p class="text-xs text-ink-700">{{ money(stats.overdue_value) }}</p></Link>
        </div>
        <div class="mt-6 grid gap-6 lg:grid-cols-2">
            <UiCard title="Integrações">
                <ul class="space-y-3">
                    <li v-for="i in integrations" :key="i.type" class="flex items-start gap-3">
                        <CircleCheck v-if="i.active && i.ok" :size="20" class="text-success-600" /><CircleAlert v-else-if="i.active && i.ok === false" :size="20" class="text-danger-600" /><CircleMinus v-else :size="20" class="text-ink-500" />
                        <div class="text-sm"><p class="font-medium">{{ names[i.type] }}</p><p class="text-ink-700">{{ !i.active ? 'Desligada (usa .env, se configurado)' : i.ok ? `Testada em ${formatDate(i.tested_at)}` : i.last_error || 'Ainda não testada' }}</p></div>
                    </li>
                </ul>
            </UiCard>
            <UiCard title="Sistema">
                <ul class="space-y-3">
                    <li v-for="(c, k) in system" :key="k" class="flex items-start gap-3">
                        <CircleCheck v-if="c.ok" :size="20" class="text-success-600" /><CircleAlert v-else-if="c.ok === false" :size="20" class="text-danger-600" /><CircleMinus v-else :size="20" class="text-ink-500" />
                        <div class="text-sm"><p class="font-medium">{{ names[k] }} <span class="text-ink-700">{{ c.driver ?? c.disk ?? '' }}</span></p><p v-if="c.error" class="text-ink-700">{{ c.error }}</p><p v-if="k === 'queue'" class="text-ink-700">{{ c.pending ?? 0 }} pendente(s) · {{ c.failed ?? 0 }} falho(s)</p></div>
                    </li>
                </ul>
            </UiCard>
        </div>
        <UiCard title="Atividade recente" class="mt-6" :padded="false">
            <template #actions><Link :href="route('superadmin.activity')" class="text-sm text-info-600 hover:underline">Ver tudo</Link></template>
            <table class="ods-table"><tbody><tr v-for="a in activity" :key="a.id"><td class="w-48 whitespace-nowrap">{{ formatDate(a.created_at) }}</td><td class="w-48">{{ a.user }}</td><td>{{ a.action }}</td><td>{{ a.target }}</td></tr></tbody></table>
        </UiCard>
    </SuperadminLayout>
</template>
