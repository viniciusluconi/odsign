<script setup lang="ts">
import { computed } from 'vue';
import { Clock, Package, TriangleAlert } from '@/icons';
import UiButton from '@/Components/ui/UiButton.vue';
import { formatDate, money } from '@/lib/format';
import { envelopes, invoiceNote, monthName, usedText, type UsageBanner } from './usage';

/** Faixa do Início para quem paga por envelope: a fatura que fecha em até 3 dias, a pronta, a recusada ou um plano mais barato. */
const props = defineProps<{ banner: UsageBanner }>();
const view = computed(() => {
    const b = props.banner;
    if (b.kind === 'closing') {
        const small = b.usage.amount + b.carried < b.minimum;
        return {
            icon: Clock,
            tone: 'primary',
            title: `Sua fatura de ${monthName(b.month)} fecha em ${formatDate(b.closes_on)}`,
            chip: b.days === 1 ? 'falta 1 dia' : `faltam ${b.days} dias`,
            text: `${usedText(b.usage.envelopes, b.usage.extras)} até agora, ${money(b.usage.amount)}. ${small ? `Abaixo de ${money(b.minimum)}, o valor passa para o mês seguinte.` : b.card ? `A cobrança sai no cartão ${b.card} no mesmo dia.` : 'Cadastre um cartão para pagar.'}`,
            action: 'Ver o uso',
        };
    }
    if (b.kind === 'cheaper')
        return {
            icon: Package,
            tone: 'primary',
            title: `O plano ${b.plan} sairia mais barato neste mês`,
            chip: null,
            text: `Com ${envelopes(b.envelopes)}, você paga ${money(b.cost)}; no ${b.plan}, seriam ${money(b.price)} por mês.`,
            action: 'Ver planos',
        };
    const declined = b.kind === 'declined';
    return {
        icon: declined ? TriangleAlert : Package,
        tone: declined ? 'warning' : 'primary',
        title: declined ? `Falta pagar a fatura de ${monthName(b.month)}, de ${money(b.total)}` : `Sua fatura de ${monthName(b.month)} está pronta: ${money(b.total)}`,
        chip: null,
        text: `${invoiceNote(b, b.card)}${declined ? ' Você pode trocar o cartão ou pagar com Pix.' : ''}`,
        action: declined ? 'Pagar agora' : 'Ver a fatura',
    };
});
</script>

<template>
    <section class="ods-plan-banner" :data-tone="view.tone" aria-labelledby="fatura-uso">
        <span class="ods-plan-banner-icon" aria-hidden="true"><component :is="view.icon" :size="24" /></span>
        <div class="ods-plan-banner-body">
            <p id="fatura-uso" class="ods-plan-banner-title">
                <span>{{ view.title }}</span>
                <span v-if="view.chip" class="ods-plan-banner-chip">{{ view.chip }}</span>
            </p>
            <p class="text-sm">{{ view.text }}</p>
        </div>
        <UiButton variant="primary" class="ods-plan-banner-action" :href="route('settings.plan')">{{ view.action }}</UiButton>
    </section>
</template>
