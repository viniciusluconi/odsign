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
import UiAvatar from '@/Components/ui/UiAvatar.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import { relativeTime } from '@/lib/format';

/**
 * Envelope nas listas do Início: o avatar de quem enviou, o assunto, que abre o envelope, e uma linha com o que importa em cada
 * lista. O selo só aparece com o que pede atenção (convite que não chegou, prazo no fim) ou, em Últimos envelopes, com a
 * situação. A ação da linha vem no slot.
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
const detail = computed(() => {
    const e = props.envelope;
    if (props.kind === 'task') return [from.value, relativeTime(e.updated_at)];
    if (props.kind === 'recent') return [from.value, e.recipients ? `Para ${e.recipients}` : null, relativeTime(e.updated_at)];
    if (e.undelivered) return [`O convite de ${e.undelivered} não chegou`];
    return [from.value, e.status === 'correct' ? null : signed.value, waiting.value, e.sent_at ? `enviado ${relativeTime(e.sent_at)}` : null];
});
const sentence = computed(() => detail.value.filter(Boolean).join(' · ').replace(/^./, (c) => c.toUpperCase()));
const TONES: Record<string, 'selo' | 'danger' | 'warning' | 'rascunho' | 'accent'> = { completed: 'selo', declined: 'danger', expired: 'warning', voided: 'rascunho' };
const badge = computed(() => {
    const e = props.envelope;
    if (e.undelivered) return { tone: 'danger' as const, text: 'Não entregue' };
    if (e.expires_in !== null) return { tone: 'warning' as const, text: e.expires_in === 0 ? 'Expira hoje' : e.expires_in === 1 ? 'Expira amanhã' : `Expira em ${e.expires_in} dias` };
    if (props.kind === 'recent' || e.status === 'correct') return { tone: TONES[e.status] ?? ('accent' as const), text: e.status_label };
    return null;
});
</script>

<template>
    <li class="ods-list-item py-3 max-sm:items-start">
        <UiAvatar :name="envelope.sender" :src="envelope.sender_avatar_url" :color-index="envelope.sender_id" size="md" />
        <!-- No celular, o selo e a ação vão para baixo do texto, na mesma coluna dele. -->
        <div class="flex min-w-0 flex-1 flex-col gap-2 sm:flex-row sm:items-center sm:gap-4">
            <div class="ods-list-text">
                <Link :href="route('envelopes.show', envelope.id)" class="ods-row-link line-clamp-2 font-medium">{{ envelope.subject }}</Link>
                <p class="ods-list-detail line-clamp-2">{{ sentence }}</p>
            </div>
            <div v-if="badge || $slots.default" class="flex shrink-0 flex-wrap items-center gap-x-4 gap-y-2">
                <UiBadge v-if="badge" :tone="badge.tone" class="whitespace-nowrap">{{ badge.text }}</UiBadge>
                <div v-if="$slots.default" class="flex justify-end sm:min-w-28"><slot /></div>
            </div>
        </div>
    </li>
</template>
