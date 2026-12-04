<script lang="ts">
import type { Component } from 'vue';
import { CircleAlert, CircleCheck, CircleMinus } from '@/icons';
import { relativeTime } from '@/lib/format';
import type { Tone } from '@/lib/tones';

export interface IntegrationState {
    /** Ligada no painel (credenciais do banco). */
    active: boolean;
    /** O .env deste servidor tem a configuração, que vale com ela desligada no painel. */
    env: boolean;
    last_test_ok: boolean | null;
    last_error: string | null;
    tested_at: string | null;
}
export interface IntegrationSituation {
    label: string;
    tone: Extract<Tone, 'success' | 'danger' | 'warning' | 'neutral'>;
    detail: string;
    icon: Component;
}

/**
 * Situação de uma integração, a mesma na lista e no detalhe de Integrações e na aba Conexão do WhatsApp: desligada (ou
 * "Via .env"), ativa com o último teste, com erro ou ainda sem teste.
 */
export function integrationSituation(s: IntegrationState): IntegrationSituation {
    if (!s.active) return s.env ? { label: 'Via .env', tone: 'neutral', detail: 'Desligada no painel; usando o .env', icon: CircleMinus } : { label: 'Desligada', tone: 'neutral', detail: 'Sem configuração ativa', icon: CircleMinus };
    if (s.last_test_ok) return { label: 'Ativa', tone: 'success', detail: `Testada ${relativeTime(s.tested_at)}`, icon: CircleCheck };
    if (s.last_test_ok === false) return { label: 'Com erro', tone: 'danger', detail: s.last_error || 'Falha no último teste', icon: CircleAlert };
    return { label: 'Não testada', tone: 'warning', detail: 'Ativa, mas ainda sem teste', icon: CircleMinus };
}
</script>

<script setup lang="ts">
import { computed } from 'vue';
import { formatDateTime } from '@/lib/format';
import { TONE_TEXT } from '@/lib/tones';

/**
 * Topo do cartão "Saúde da conexão" (Integrações e Conexão do WhatsApp): o ícone da situação de 20 na cor dela, a
 * situação, o detalhe e a data do último teste. O botão de testar e as explicações ficam embaixo, no próprio cartão.
 */
const props = defineProps<{ state: IntegrationState }>();
const s = computed(() => integrationSituation(props.state));
</script>

<template>
    <div class="flex items-start gap-3">
        <component :is="s.icon" :size="20" class="shrink-0" :class="TONE_TEXT[s.tone]" aria-hidden="true" />
        <div class="min-w-0">
            <p class="text-sm font-medium">{{ s.label }}</p>
            <p class="text-sm break-words text-on-surface-variant">{{ s.detail }}</p>
            <p v-if="state.tested_at" class="mt-1 text-xs text-on-surface-variant tabular-nums">{{ formatDateTime(state.tested_at) }}</p>
        </div>
    </div>
</template>
