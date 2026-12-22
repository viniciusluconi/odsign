<script setup lang="ts">
import { computed } from 'vue';
import { CircleAlert, CircleCheck, CircleMinus, Clock } from '@/icons';
import UiBadge from '@/Components/ui/UiBadge.vue';
import { formatCnpj } from '@/lib/cnpj';
import { formatDateTime } from '@/lib/format';
import { TONE_TEXT } from '@/lib/tones';
import type { EnvelopeProofInfo } from '@/types';

/**
 * Estado real de uma prova (carimbo do tempo ou selo ICP-Brasil), com horários e o motivo da falha quando houver: uma linha
 * de lista (`<li>`, dentro de uma `<ul>`), com o ícone da situação na frente, o selo da situação ao lado do título e os
 * detalhes e o slot embaixo dele.
 */
const props = defineProps<{ kind: 'timestamp' | 'seal'; proof: EnvelopeProofInfo | null; showReason?: boolean; compact?: boolean; /** Fuso das horas, quando não é o de Brasília. */ tz?: string }>();

// O nome da autoridade (FreeTSA ou DigiCert) só aparece no carimbo já emitido.
const titles = computed(() => ({ timestamp: `Carimbo do tempo independente${props.proof?.provider ? ` — ${props.proof.provider}` : ''} (RFC 3161)`, seal: 'Selo eletrônico ICP-Brasil do ODSign' }));
const TEXTS = {
    timestamp: 'A autoridade de carimbo atesta que esta versão do documento já existia na data e hora indicadas. O horário de aceite de cada participante consta na trilha do envelope.',
    seal: 'Este selo identifica a empresa que emitiu o comprovante e permite verificar sua integridade. O SHA-256 vincula o comprovante à versão final do contrato.',
};

const state = computed(() => {
    const p = props.proof;
    if (!p) return { tone: 'neutral' as const, label: 'Não aplicado', icon: CircleMinus };
    if (p.issued) return { tone: 'success' as const, label: props.kind === 'timestamp' ? 'Emitido e verificado' : 'Selado e verificado', icon: CircleCheck };
    if (p.status === 'failed') return { tone: 'danger' as const, label: 'Falhou', icon: CircleAlert };
    return { tone: 'warning' as const, label: 'Pendente', icon: Clock };
});
const attemptsText = computed(() => {
    const n = props.proof?.attempts ?? 0;
    return `${n} ${n === 1 ? 'tentativa' : 'tentativas'}`;
});
</script>

<template>
    <li class="ods-list-item ods-list-item--top">
        <component :is="state.icon" :size="20" :class="TONE_TEXT[state.tone]" aria-hidden="true" />
        <div class="ods-list-text">
            <div class="flex min-h-6 flex-wrap items-center justify-between gap-x-3 gap-y-1">
                <p class="min-w-[10rem] flex-1 font-medium">{{ titles[kind] }}</p>
                <UiBadge :tone="state.tone" class="shrink-0">{{ state.label }}</UiBadge>
            </div>
            <template v-if="proof?.issued">
                <p class="mt-1 text-on-surface-variant">{{ TEXTS[kind] }}</p>
                <dl class="mt-2 grid gap-x-6 gap-y-1 text-sm" :class="{ 'sm:grid-cols-2': !compact }">
                    <template v-if="kind === 'timestamp'">
                        <div><dt class="inline text-on-surface-variant">Emitido pela {{ proof.provider }} em </dt><dd class="inline font-medium">{{ formatDateTime(proof.issued_at, tz) }}</dd></div>
                        <div><dt class="inline text-on-surface-variant">Série: </dt><dd class="inline font-medium break-all">{{ proof.serial?.toUpperCase() }}</dd></div>
                        <div class="text-xs text-on-surface-variant" :class="{ 'sm:col-span-2': !compact }">Autoridade independente da ICP-Brasil. Data e hora (genTime) informadas por ela na emissão.</div>
                    </template>
                    <template v-else>
                        <div><dt class="inline text-on-surface-variant">Emitente: </dt><dd class="inline font-medium">{{ proof.authority }}</dd></div>
                        <div><dt class="inline text-on-surface-variant">CNPJ: </dt><dd class="inline">{{ formatCnpj(proof.cnpj) }}</dd></div>
                        <div><dt class="inline text-on-surface-variant">Selado em </dt><dd class="inline">{{ formatDateTime(proof.issued_at, tz) }}</dd></div>
                        <div><dt class="inline text-on-surface-variant">AC emissora: </dt><dd class="inline">{{ proof.issuer_name }}</dd></div>
                        <div v-if="proof.policy" class="text-xs text-on-surface-variant" :class="{ 'sm:col-span-2': !compact }">Assinatura PAdES · {{ proof.policy }}</div>
                    </template>
                </dl>
                <p v-if="proof.development" class="mt-2 text-xs font-medium text-warning-600">Credencial de desenvolvimento (fictícia): sem validade jurídica.</p>
            </template>
            <p v-else-if="!proof" class="mt-1 text-sm text-on-surface-variant">A integração não estava ativa quando o envelope foi concluído.</p>
            <div v-else class="mt-1 space-y-1 text-sm text-on-surface-variant">
                <p v-if="proof.status === 'pending'">
                    Aguardando emissão{{ proof.next_attempt_at ? ` · nova tentativa em ${formatDateTime(proof.next_attempt_at, tz)}` : '' }}.
                    <template v-if="kind === 'timestamp'"> O envelope já está concluído; a hora do carimbo será a da emissão.</template>
                </p>
                <p v-if="showReason && proof.last_error" class="text-danger-600">Motivo: {{ proof.last_error }}</p>
                <p v-if="showReason && proof.attempts" class="text-xs">{{ attemptsText }}{{ proof.last_attempt_at ? ` · última em ${formatDateTime(proof.last_attempt_at)}` : '' }}</p>
            </div>
            <slot />
        </div>
    </li>
</template>
