<script setup lang="ts">
import { computed } from 'vue';
import { CircleAlert, CircleCheck, CircleMinus, Clock } from '@/icons';
import UiBadge from '@/Components/ui/UiBadge.vue';
import { formatCnpj } from '@/lib/cnpj';
import { formatDateTime } from '@/lib/format';
import { TONE_TEXT } from '@/lib/tones';
import type { EnvelopeProofInfo } from '@/types';

/**
 * Estado real de uma prova (carimbo do tempo ou selo ICP-Brasil), com horários e o motivo da falha quando houver. O ícone
 * da situação fica numa coluna própria e o resto (título, selo da situação, detalhes e o slot) alinhado ao título.
 */
const props = defineProps<{ kind: 'timestamp' | 'seal'; proof: EnvelopeProofInfo | null; showReason?: boolean; compact?: boolean }>();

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
    <div class="flex items-start gap-2 rounded-lg border border-outline-variant bg-surface p-3">
        <component :is="state.icon" :size="18" class="mt-px shrink-0" :class="TONE_TEXT[state.tone]" />
        <div class="min-w-0 flex-1">
            <div class="flex flex-wrap items-start justify-between gap-x-3 gap-y-1">
                <p class="min-w-[10rem] flex-1 text-sm font-medium">{{ titles[kind] }}</p>
                <UiBadge :tone="state.tone" class="shrink-0">{{ state.label }}</UiBadge>
            </div>
            <template v-if="proof?.issued">
                <p class="mt-2 text-sm text-on-surface-variant">{{ TEXTS[kind] }}</p>
                <dl class="mt-2 grid gap-x-6 gap-y-1 text-sm" :class="{ 'sm:grid-cols-2': !compact }">
                    <template v-if="kind === 'timestamp'">
                        <div><dt class="inline text-on-surface-variant">Emitido pela {{ proof.provider }} em </dt><dd class="inline font-medium tabular-nums">{{ formatDateTime(proof.issued_at) }}</dd></div>
                        <div><dt class="inline text-on-surface-variant">Série: </dt><dd class="inline text-xs font-medium break-all tabular-nums">{{ proof.serial?.toUpperCase() }}</dd></div>
                        <div class="text-xs text-on-surface-variant" :class="{ 'sm:col-span-2': !compact }">Autoridade independente da ICP-Brasil. Data e hora (genTime) informadas por ela na emissão.</div>
                    </template>
                    <template v-else>
                        <div><dt class="inline text-on-surface-variant">Emitente: </dt><dd class="inline font-medium">{{ proof.authority }}</dd></div>
                        <div><dt class="inline text-on-surface-variant">CNPJ: </dt><dd class="inline tabular-nums">{{ formatCnpj(proof.cnpj) }}</dd></div>
                        <div><dt class="inline text-on-surface-variant">Selado em </dt><dd class="inline tabular-nums">{{ formatDateTime(proof.issued_at) }}</dd></div>
                        <div><dt class="inline text-on-surface-variant">AC emissora: </dt><dd class="inline">{{ proof.issuer_name }}</dd></div>
                        <div v-if="proof.policy" class="text-xs text-on-surface-variant" :class="{ 'sm:col-span-2': !compact }">Assinatura PAdES · {{ proof.policy }}</div>
                    </template>
                </dl>
                <p v-if="proof.development" class="mt-2 text-xs font-medium text-warning-600">Credencial de desenvolvimento (fictícia): sem validade jurídica.</p>
            </template>
            <p v-else-if="!proof" class="mt-1 text-sm text-on-surface-variant">A integração não estava ativa quando o envelope foi concluído.</p>
            <div v-else class="mt-1 space-y-1 text-sm text-on-surface-variant">
                <p v-if="proof.status === 'pending'">
                    Aguardando emissão{{ proof.next_attempt_at ? ` · nova tentativa em ${formatDateTime(proof.next_attempt_at)}` : '' }}.
                    <template v-if="kind === 'timestamp'"> O envelope já está concluído; a hora do carimbo será a da emissão.</template>
                </p>
                <p v-if="showReason && proof.last_error" class="text-danger-600">Motivo: {{ proof.last_error }}</p>
                <p v-if="showReason && proof.attempts" class="text-xs">{{ attemptsText }}{{ proof.last_attempt_at ? ` · última em ${formatDateTime(proof.last_attempt_at)}` : '' }}</p>
            </div>
            <slot />
        </div>
    </div>
</template>
