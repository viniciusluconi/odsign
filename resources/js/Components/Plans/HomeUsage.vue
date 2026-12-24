<script setup lang="ts">
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { BarChart3, Lock } from '@/icons';
import UiProgress from '@/Components/ui/UiProgress.vue';
import { money } from '@/lib/format';
import { usageTone } from '@/lib/tones';

/**
 * Uso e consumo do plano, ao lado do envio no Início (administrador): quantos envelopes saíram no mês e, embaixo, quanto isso
 * custa até agora (Pague pelo uso e excedente) ou a barra do limite do plano. Abre Plano e cobrança. Para quem não é administrador, um cadeado no lugar dos números, que nem vêm do servidor.
 */
export interface HomeUsage {
    /** Envelopes do mês; os excedentes vêm à parte. */
    sent: number;
    overage: number;
    /** Limite do plano; null: sem limite ou cobrado por envelope. 0: envios parados. */
    limit: number | null;
    /** Quanto o mês custa até agora; null: a conta não paga por envelope. */
    amount: number | null;
    /** Envelopes grátis já descontados do valor. */
    free: number;
}
const props = defineProps<{ usage: HomeUsage | { locked: true } }>();
const open = computed(() => ('locked' in props.usage ? null : props.usage));
const n = (v: number) => v.toLocaleString('pt-BR');
const title = computed(() => {
    if (!open.value) return '';
    const { sent, limit } = open.value;
    return limit ? `${n(sent)} de ${n(limit)} neste mês` : `${n(sent)} ${sent === 1 ? 'envelope' : 'envelopes'} neste mês`;
});
const percent = computed(() => (open.value?.limit ? Math.min(100, (open.value.sent / open.value.limit) * 100) : null));
const detail = computed(() => {
    if (!open.value) return 'Só o administrador vê';
    const { amount, overage, free, limit } = open.value;
    const parts = [
        limit === 0 ? 'Envios parados' : null,
        overage ? `${n(overage)} ${overage === 1 ? 'excedente' : 'excedentes'}` : null,
        amount !== null ? `${money(amount)} até agora` : null,
        free ? `${n(free)} grátis` : null,
    ].filter(Boolean);
    return parts.length ? parts.join(' · ') : limit === null ? 'Envelopes sem limite' : null;
});
</script>

<template>
    <component :is="open ? Link : 'div'" :href="open ? route('settings.plan') : undefined" class="ods-home-usage">
        <span class="ods-dropzone-icon" aria-hidden="true"><BarChart3 :size="24" /></span>
        <span class="ods-home-usage-body">
            <span class="ods-home-usage-label">Uso e consumo do plano</span>
            <span v-if="open" class="ods-home-usage-title">{{ title }}</span>
            <span v-else class="ods-home-usage-title ods-home-usage-title--locked"><Lock :size="20" aria-hidden="true" /><span aria-hidden="true">•••</span><span class="sr-only">Números bloqueados</span></span>
            <UiProgress v-if="percent !== null" class="mt-1" :value="percent" :tone="usageTone(percent)" />
            <span v-if="detail" class="ods-home-usage-detail">{{ detail }}</span>
        </span>
    </component>
</template>
