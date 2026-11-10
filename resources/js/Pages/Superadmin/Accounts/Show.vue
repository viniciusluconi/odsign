<script setup lang="ts">
import { reactive } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { ArrowLeft } from '@lucide/vue';
import SuperadminLayout from '@/Layouts/SuperadminLayout.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiSelect from '@/Components/ui/UiSelect.vue';
import { money, formatDate } from '@/lib/format';

const props = defineProps<{
    account: { id: number; name: string; document: string | null; email: string | null; status: string; plan: string | null; plan_id: number | null; custom_limits: Record<string, number | null>; deleted: boolean; subscription: { status: string; value: number; next_due_date: string | null } | null };
    usage: { users: number; max_users: number | null; envelopes_month: number; max_envelopes_month: number | null; storage_mb: number; max_storage_mb: number | null };
    users: { id: number; name: string; email: string; role: string; status: string; is_superadmin: boolean; last_login_at: string | null; deleted_at: string | null }[];
    payments: { id: number; value: number; due_date: string; status: string }[];
    features: { key: string; name: string; override: boolean | null; effective: boolean }[];
    plans: { id: number; name: string }[];
}>();
const feats = reactive<Record<string, string>>(Object.fromEntries(props.features.map((f) => [f.key, f.override === null ? 'inherit' : f.override ? 'on' : 'off'])));
function saveFeatures() {
    router.put(route('superadmin.accounts.update', props.account.id), { name: props.account.name, document: props.account.document, email: props.account.email, plan_id: props.account.plan_id, custom_limits: props.account.custom_limits, features: Object.fromEntries(Object.entries(feats).map(([k, v]) => [k, v === 'inherit' ? null : v === 'on'])) } as Record<string, any>, { preserveScroll: true });
}
function changePlan(planId?: string | number | null) {
    router.put(route('superadmin.accounts.update', props.account.id), { name: props.account.name, document: props.account.document, email: props.account.email, plan_id: planId, custom_limits: props.account.custom_limits } as Record<string, any>, { preserveScroll: true });
}
const pct = (v: number, m: number | null) => (m ? Math.min(100, Math.round((v / m) * 100)) : 0);
</script>

<template>
    <Head :title="account.name" />
    <SuperadminLayout :title="account.name">
        <template #actions>
            <UiButton variant="secondary" @click="router.post(route('superadmin.accounts.status', account.id), {}, { preserveScroll: true })">{{ account.status === 'active' ? 'Suspender' : 'Reativar' }}</UiButton>
        </template>
        <Link :href="route('superadmin.accounts.index')" class="mb-4 inline-flex items-center gap-1 text-sm text-ink-700 hover:text-ink-900"><ArrowLeft :size="16" />Contas</Link>
        <div class="grid gap-6 lg:grid-cols-3">
            <UiCard title="Conta">
                <dl class="space-y-2 text-sm">
                    <div><dt class="inline font-medium">Situação: </dt><dd class="inline"><UiBadge :tone="account.status === 'active' ? 'success' : 'danger'">{{ account.status === 'active' ? 'Ativa' : 'Suspensa' }}</UiBadge></dd></div>
                    <div><dt class="inline font-medium">E-mail: </dt><dd class="inline">{{ account.email ?? '—' }}</dd></div>
                    <div><dt class="inline font-medium">CPF/CNPJ: </dt><dd class="inline">{{ account.document ?? '—' }}</dd></div>
                    <div v-if="account.subscription"><dt class="inline font-medium">Assinatura: </dt><dd class="inline">{{ account.subscription.status }} · {{ money(account.subscription.value) }} · vence {{ account.subscription.next_due_date ?? '—' }}</dd></div>
                </dl>
                <UiSelect class="mt-4" label="Plano" :model-value="account.plan_id" placeholder="Sem plano" :options="plans.map((p) => ({ value: p.id, label: p.name }))" @update:model-value="changePlan" />
            </UiCard>
            <UiCard title="Consumo">
                <div v-for="u in [{ l: 'Usuários', v: usage.users, m: usage.max_users }, { l: 'Envelopes no mês', v: usage.envelopes_month, m: usage.max_envelopes_month }, { l: 'Armazenamento (MB)', v: usage.storage_mb, m: usage.max_storage_mb }]" :key="u.l" class="mb-4">
                    <div class="flex justify-between text-sm"><span>{{ u.l }}</span><span>{{ u.v }} / {{ u.m ?? '∞' }}</span></div>
                    <div class="mt-1 h-2 overflow-hidden rounded-full bg-ink-100"><div class="h-full" :class="pct(u.v, u.m) >= 90 ? 'bg-danger-600' : 'bg-accent-600'" :style="{ width: `${pct(u.v, u.m)}%` }" /></div>
                </div>
            </UiCard>
            <UiCard title="Cobranças recentes">
                <ul class="space-y-2 text-sm"><li v-for="p in payments" :key="p.id" class="flex justify-between"><span>{{ p.due_date }}</span><span>{{ money(p.value) }}</span><UiBadge :tone="p.status === 'received' ? 'success' : p.status === 'overdue' ? 'danger' : 'neutral'">{{ p.status }}</UiBadge></li></ul>
                <p v-if="!payments.length" class="text-sm text-ink-700">Nenhuma cobrança.</p>
            </UiCard>
        </div>
        <UiCard title="Funcionalidades da conta" class="mt-6">
            <p class="mb-3 text-sm text-ink-700">Herdar = usa o plano/padrão global. Ajustes de usuário individual ficam em Funcionalidades.</p>
            <div class="grid gap-3 md:grid-cols-2">
                <div v-for="f in features" :key="f.key" class="flex items-center justify-between gap-3 rounded-sm border border-ink-100 px-3 py-2">
                    <span class="text-sm">{{ f.name }} <UiBadge :tone="f.effective ? 'success' : 'neutral'">{{ f.effective ? 'ligada' : 'desligada' }}</UiBadge></span>
                    <select v-model="feats[f.key]" class="h-8 rounded-sm border border-ink-500 px-2 text-sm" :aria-label="f.name"><option value="inherit">Herdar</option><option value="on">Ligar</option><option value="off">Desligar</option></select>
                </div>
            </div>
            <UiButton class="mt-4" variant="primary" @click="saveFeatures">Salvar funcionalidades</UiButton>
        </UiCard>
        <UiCard title="Usuários" class="mt-6" :padded="false">
            <table class="ods-table">
                <thead><tr><th>Nome</th><th>Papel</th><th>Situação</th><th>Último acesso</th><th></th></tr></thead>
                <tbody>
                    <tr v-for="u in users" :key="u.id">
                        <td>{{ u.name }} <UiBadge v-if="u.is_superadmin" tone="accent">Superadmin</UiBadge><br /><span class="text-xs text-ink-700">{{ u.email }}</span></td>
                        <td>{{ u.role }}</td>
                        <td><UiBadge :tone="u.deleted_at ? 'neutral' : u.status === 'active' ? 'success' : 'danger'">{{ u.deleted_at ? 'Excluído' : u.status === 'active' ? 'Ativo' : 'Bloqueado' }}</UiBadge></td>
                        <td>{{ formatDate(u.last_login_at) }}</td>
                        <td class="text-right"><UiButton v-if="!u.deleted_at && u.status === 'active'" size="sm" variant="secondary" @click="router.post(route('superadmin.impersonate', u.id))">Acessar como</UiButton></td>
                    </tr>
                </tbody>
            </table>
        </UiCard>
    </SuperadminLayout>
</template>
