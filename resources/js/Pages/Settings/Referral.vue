<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import SettingsLayout from '@/Layouts/SettingsLayout.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import UiCopyField from '@/Components/ui/UiCopyField.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import StatCard from '@/Components/StatCard.vue';
import { formatDate, money } from '@/lib/format';

/**
 * Indique e ganhe (administradores; funcionalidade `referral`, App\Services\Billing\Referrals): o link de indicação da
 * conta para copiar, quantos se cadastraram e pagaram e as recompensas. Regra de 02/12/2026: quando quem se cadastrou pelo
 * link faz o primeiro pagamento de um plano pago, as duas contas ganham 1 mês grátis, na próxima mensalidade (no plano
 * anual, o valor de um mês sai da próxima anuidade). Quem indica no plano gratuito ganha quando assinar um plano pago.
 */
interface Reward {
    id: number;
    role: 'referrer' | 'referred';
    status: 'pending' | 'applied' | 'revoked';
    created_at: string | null;
    due_date: string | null;
    amount: number | null;
}
defineProps<{ link: string; code: string; signups: number; paid: number; earned: number; paidPlan: boolean; rewards: Reward[] }>();

const roleLabel = (r: Reward) => (r.role === 'referrer' ? 'Por indicar uma empresa' : 'Por chegar com uma indicação');
const STATUS: Record<Reward['status'], { label: string; tone: 'info' | 'success' | 'neutral' }> = {
    pending: { label: 'Aguardando a próxima mensalidade', tone: 'info' },
    applied: { label: 'Usada', tone: 'success' },
    revoked: { label: 'Cancelada', tone: 'neutral' },
};
function detail(r: Reward): string {
    if (r.status === 'applied') return `Mensalidade de ${formatDate(r.due_date)}${r.amount ? ` (${money(r.amount)})` : ''} grátis.`;
    if (r.status === 'revoked') return 'O primeiro pagamento da empresa indicada foi estornado.';
    return 'Vale na próxima mensalidade de um plano pago.';
}
</script>

<template>
    <Head title="Indique e ganhe" />
    <SettingsLayout title="Indique e ganhe" description="Indique o ODSign a outras empresas. Quando uma delas fizer o primeiro pagamento de um plano pago, as duas ganham 1 mês grátis.">
        <div class="grid grid-cols-1 gap-6">
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                <StatCard label="Cadastros pelo link" :value="signups" />
                <StatCard label="Fizeram o primeiro pagamento" :value="paid" />
                <StatCard label="Meses grátis ganhos" :value="earned" tone="accent" />
            </div>

            <UiCard title="Seu link de indicação" description="Envie o link a quem pode usar o ODSign. A empresa precisa se cadastrar por ele.">
                <UiCopyField :value="link" what="Link" openable />
                <p class="mt-3 text-sm text-on-surface-variant">
                    Código: <b class="font-semibold text-accent-600 tabular-nums">{{ code }}</b>
                </p>
                <div v-if="!paidPlan" class="mt-5 flex flex-wrap items-center justify-between gap-x-4 gap-y-1 border-t border-outline-variant pt-4 text-sm">
                    <span class="text-on-surface-variant">O mês grátis vale na próxima mensalidade de um plano pago.</span>
                    <UiButton variant="link" :href="route('settings.plan')">Ver planos</UiButton>
                </div>
            </UiCard>

            <UiCard title="Seus meses grátis" :padded="rewards.length === 0">
                <p v-if="!rewards.length" class="text-sm text-on-surface-variant">Nenhum mês grátis ainda. Ele aparece aqui quando uma empresa indicada fizer o primeiro pagamento.</p>
                <ul v-else class="divide-y divide-outline-variant">
                    <li v-for="r in rewards" :key="r.id" class="flex min-h-14 flex-col justify-center gap-1 px-4 py-3 sm:flex-row sm:items-center sm:justify-between sm:px-6">
                        <div class="min-w-0">
                            <p class="text-sm font-medium text-on-surface">{{ roleLabel(r) }}</p>
                            <p class="text-sm text-on-surface-variant">{{ detail(r) }} Ganho em {{ formatDate(r.created_at, false) }}.</p>
                        </div>
                        <UiBadge :tone="STATUS[r.status].tone" class="shrink-0 self-start sm:self-center">{{ STATUS[r.status].label }}</UiBadge>
                    </li>
                </ul>
            </UiCard>
        </div>
    </SettingsLayout>
</template>
