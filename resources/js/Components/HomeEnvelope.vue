<script lang="ts">
import type { EnvelopeRow } from '@/types';

/** Linha das listas do Início (HomeController::row): a da lista de envelopes, com o prazo e quem dá para lembrar daqui. */
export type HomeRow = EnvelopeRow & {
    can_manage: boolean;
    sent_at: string | null;
    /** Dias até o prazo, só nos últimos 7 (0: hoje). */
    expires_in: number | null;
    /** A pessoa a lembrar, quando só ela falta agora e quem vê pode lembrar. */
    remind: number | null;
    /** O nome de quem não recebeu o convite. */
    undelivered: string | null;
};
</script>

<script setup lang="ts">
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { Ban, CircleX, Clock, FileCheck, Pencil, PenLine, TriangleAlert } from '@/icons';
import UiBadge from '@/Components/ui/UiBadge.vue';
import { relativeTime } from '@/lib/format';

/**
 * Envelope nas listas do Início, no cartão de destaque dos números de Relatórios (`.ods-feature-card`): o ícone de 24 num
 * círculo de 44, na cor do selo, o assunto e uma linha com o que importa em cada lista. O cartão inteiro abre o envelope, e a ação vem no slot. O
 * selo diz o que pede atenção (convite que não chegou, prazo no fim, correção parada) ou, em Últimos envelopes, a situação.
 */
const props = defineProps<{ envelope: HomeRow; kind: 'task' | 'attention' | 'progress' | 'recent' }>();
const me = computed(() => usePage().props.auth.user?.id);

const from = computed(() => (props.envelope.sender && (props.kind === 'task' || props.envelope.sender_id !== me.value) ? `De ${props.envelope.sender}` : null));
const waiting = computed(() => {
    const names = props.envelope.waiting_names ?? [];
    if (props.envelope.waiting_for === 'me' && props.envelope.status !== 'correct') return 'Aguardando você';
    if (!names.length) return null;
    return names.length === 1 ? `Falta ${names[0]}` : `Falta ${names[0]} e mais ${names.length - 1}`;
});
const signed = computed(() => ((props.envelope.total_count ?? 0) > 1 ? `${props.envelope.signed_count ?? 0} de ${props.envelope.total_count}` : null));
/** O que mais importa vem antes: numa coluna estreita, o que se corta é o fim da linha. */
const detail = computed(() => {
    const e = props.envelope;
    if (props.kind === 'task') return [from.value, relativeTime(e.updated_at)];
    if (props.kind === 'recent') return [relativeTime(e.updated_at), e.recipients ? `Para ${e.recipients}` : null, from.value];
    if (e.undelivered) return [`O convite de ${e.undelivered} não chegou`];
    return [e.status === 'correct' ? null : signed.value, waiting.value, e.sent_at ? `enviado ${relativeTime(e.sent_at)}` : null, from.value];
});
const sentence = computed(() => detail.value.filter(Boolean).join(' · ').replace(/^./, (c) => c.toUpperCase()));
const ICONS: Record<string, typeof Clock> = { completed: FileCheck, declined: CircleX, expired: Clock, voided: Ban, correct: Pencil };
const icon = computed(() => (props.kind === 'task' ? PenLine : props.envelope.undelivered ? TriangleAlert : (ICONS[props.envelope.status] ?? Clock)));
// Em curso e em correção, o selo fica no neutro: o do primary tem a mesma cor do cartão.
const TONES: Record<string, 'selo' | 'danger' | 'warning'> = { completed: 'selo', declined: 'danger', expired: 'warning', voided: 'danger' };
const badge = computed(() => {
    const e = props.envelope;
    if (e.undelivered) return { tone: 'danger' as const, text: 'Não entregue' };
    if (e.expires_in !== null) return { tone: 'warning' as const, text: e.expires_in === 0 ? 'Expira hoje' : e.expires_in === 1 ? 'Expira amanhã' : `Expira em ${e.expires_in} dias` };
    if (props.kind === 'recent' || e.status === 'correct') return { tone: TONES[e.status] ?? ('rascunho' as const), text: e.status_label };
    return null;
});
</script>

<template>
    <li class="ods-home-envelope">
        <div class="ods-feature-card">
            <span class="ods-home-envelope-icon" :class="badge && `ods-tone-${badge.tone}`" aria-hidden="true"><component :is="icon" :size="24" /></span>
            <!-- Com um botão, na coluna estreita e no celular, o selo e ele vão para baixo do texto. -->
            <div class="ods-home-envelope-body" :data-action="!!$slots.default || undefined">
                <div class="ods-list-text">
                    <Link :href="route('envelopes.show', envelope.id)" class="ods-home-envelope-link ods-feature-card-title line-clamp-2">{{ envelope.subject }}</Link>
                    <p class="ods-feature-card-text line-clamp-2">{{ sentence }}</p>
                </div>
                <div v-if="badge || $slots.default" class="ods-home-envelope-end">
                    <UiBadge v-if="badge" :tone="badge.tone" class="whitespace-nowrap">{{ badge.text }}</UiBadge>
                    <slot />
                </div>
            </div>
        </div>
    </li>
</template>
