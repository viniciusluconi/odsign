<script setup lang="ts">
import { computed } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { Building2, CircleAlert, CircleCheck, Clock, Eye, ShieldCheck, UserRound } from '@/icons';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import { useFeature } from '@/composables/useFeature';
import { formatDate, formatDateTime, money, relativeTime } from '@/lib/format';
import type { WaChatSummary } from './types';

/**
 * Resumo da conta ao lado da conversa (WhatsAppChat::summary): quem é, o último acesso e o "Acessar como" (só leitura),
 * a conta com o plano e o uso de envelopes do mês (módulo Contas) e a cobrança vencida (módulo Cobranças). O servidor só
 * manda o que o módulo de quem vê permite; aqui cada bloco aparece quando veio.
 */
const props = defineProps<{ summary: WaChatSummary }>();
const { has } = useFeature();

const user = computed(() => props.summary.user);
const account = computed(() => props.summary.account);
const billing = computed(() => props.summary.billing);
const IDENTITY = { session: 'Logado no app', verified: 'Identidade confirmada pelo código no e-mail', hint: 'Cadastro com o mesmo celular, identidade não confirmada' } as const;
const envelopes = computed(() => account.value?.envelopes ?? null);
const pct = computed(() => (envelopes.value?.limit ? Math.min(100, Math.round((envelopes.value.used / envelopes.value.limit) * 100)) : 0));
const usageText = computed(() => {
    const e = envelopes.value;
    if (!e) return '';
    if (e.limit === null) return `${e.used.toLocaleString('pt-BR')} enviados, sem limite`;
    if (e.limit === 0) return 'Envio de envelopes não incluído no plano';
    return `${e.used.toLocaleString('pt-BR')} de ${e.limit.toLocaleString('pt-BR')} (${pct.value}%)`;
});
const overdueText = computed(() => {
    const b = billing.value;
    if (!b?.overdue_count) return '';
    const days = b.days === null ? '' : b.days === 0 ? ', venceu hoje' : b.days === 1 ? ', há 1 dia' : `, há ${b.days} dias`;
    return `${money(b.overdue_total)}${b.overdue_count > 1 ? ` em ${b.overdue_count} cobranças` : ''}${days}`;
});
const impersonate = () => router.post(route('superadmin.impersonate', user.value.id));
/** Situações que pedem atenção no atendimento (a conta deve, não envia ou foi excluída); o plano cancelado, um aviso. */
const PROBLEM = ['overdue', 'suspended', 'awaiting_plan', 'free_ended', 'deleted'];
const statusTone = computed(() => {
    const status = account.value?.status ?? '';
    return PROBLEM.includes(status) ? 'danger' : status === 'canceled' ? 'warning' : 'neutral';
});
</script>

<template>
    <div class="space-y-5 text-sm">
        <section>
            <h3 class="mb-2 font-sans text-xs font-medium text-ink-700">Pessoa</h3>
            <p class="flex items-start gap-2">
                <UserRound :size="18" class="mt-px shrink-0 text-ink-500" />
                <span class="min-w-0">
                    <Link v-if="has('superadmin.users')" :href="route('superadmin.users.show', user.id)" class="block truncate font-medium text-accent-600 hover:underline">{{ user.name }}</Link>
                    <span v-else class="block truncate font-medium">{{ user.name }}</span>
                    <span class="block truncate text-xs text-ink-700" v-tooltip.truncated="user.email">{{ user.email }}</span>
                </span>
            </p>
            <p class="mt-2 flex items-start gap-2 text-xs" :class="user.identity === 'hint' ? 'text-ink-700' : 'text-success-600'">
                <component :is="user.identity === 'hint' ? CircleAlert : ShieldCheck" :size="16" :filled="user.identity !== 'hint'" class="mt-px shrink-0" />{{ IDENTITY[user.identity] }}
            </p>
            <p class="mt-2 flex items-start gap-2 text-xs text-ink-700">
                <Clock :size="16" class="mt-px shrink-0" />
                <span v-if="user.last_login_at" v-tooltip="formatDateTime(user.last_login_at)">Último acesso {{ relativeTime(user.last_login_at) }}</span>
                <span v-else>Nunca acessou o app</span>
            </p>
            <UiButton v-if="user.can_impersonate" size="sm" class="mt-3 w-full" @click="impersonate"><Eye :size="18" />Acessar como</UiButton>
        </section>

        <section v-if="account" class="border-t border-ink-100 pt-4">
            <h3 class="mb-2 font-sans text-xs font-medium text-ink-700">Conta</h3>
            <p class="flex items-start gap-2">
                <Building2 :size="18" class="mt-px shrink-0 text-ink-500" />
                <span class="min-w-0 flex-1">
                    <span class="block truncate font-medium" v-tooltip.truncated="account.name">{{ account.name }}</span>
                    <span class="mt-1 flex flex-wrap items-center gap-1.5 text-xs text-ink-700">
                        <span>{{ account.plan ? `Plano ${account.plan}` : 'Sem plano' }}</span>
                        <UiBadge :tone="statusTone">{{ account.status_label }}</UiBadge>
                    </span>
                </span>
            </p>
            <div v-if="envelopes" class="mt-3">
                <p class="flex justify-between gap-3 text-xs"><span class="text-ink-700">Envelopes no mês</span><span class="font-medium tabular-nums">{{ usageText }}</span></p>
                <div v-if="envelopes.limit" class="mt-1.5 h-1.5 overflow-hidden rounded-full bg-ink-100" role="presentation">
                    <div class="h-full rounded-full" :class="pct >= 90 ? 'bg-danger-600' : pct >= 70 ? 'bg-warning-600' : 'bg-accent-600'" :style="{ width: `${pct}%` }" />
                </div>
            </div>
            <UiButton size="sm" variant="secondary" class="mt-3 w-full" :href="route('superadmin.accounts.show', account.id)"><Building2 :size="18" />Abrir conta</UiButton>
        </section>

        <section v-if="billing" class="border-t border-ink-100 pt-4">
            <h3 class="mb-2 font-sans text-xs font-medium text-ink-700">Cobrança</h3>
            <template v-if="billing.overdue_count">
                <p class="flex items-start gap-2 text-danger-600">
                    <CircleAlert :size="18" filled class="mt-px shrink-0" />
                    <span class="min-w-0"
                        ><span class="block font-medium">Cobrança vencida</span><span class="block text-xs">{{ overdueText }}</span
                        ><span v-if="billing.oldest_due" class="block text-xs text-ink-700">Vencimento {{ billing.overdue_count > 1 ? 'mais antigo ' : '' }}em {{ formatDate(billing.oldest_due) }}</span></span
                    >
                </p>
                <Link :href="route('superadmin.billing.index', { account: billing.account_id, status: 'overdue' })" class="mt-2 inline-block text-xs text-accent-600 hover:underline">Ver as cobranças vencidas</Link>
            </template>
            <p v-else class="flex items-center gap-2 text-ink-700"><CircleCheck :size="18" filled class="shrink-0 text-success-600" />Nenhuma cobrança vencida</p>
        </section>
    </div>
</template>
