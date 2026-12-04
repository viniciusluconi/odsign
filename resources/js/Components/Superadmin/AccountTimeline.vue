<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Headset, Receipt } from '@/icons';
import UiAvatar from '@/Components/ui/UiAvatar.vue';
import UiIconAvatar from '@/Components/ui/UiIconAvatar.vue';
import { formatDate, relativeTime } from '@/lib/format';
import { TONE_DOT } from '@/lib/tones';
import ActivitySentence from './ActivitySentence.vue';
import { actionTone } from './activityLabels';
import type { ActivityItem } from './types';

/** Item da linha do tempo da conta: um registro do log, uma cobrança ou uma conversa de atendimento. */
export type TimelineItem =
    | ({ kind: 'log'; id: string; at: string | null } & Omit<ActivityItem, 'id'>)
    | { kind: 'payment' | 'conversation'; id: string; at: string | null; title: string; detail: string | null; tone: 'success' | 'danger' | 'warning' | 'neutral'; url?: string | null };

/**
 * Linha do tempo única da conta (log, cobranças e conversas), do mais novo para o mais antigo. A bolinha do registro do
 * log tem a cor da ação (`actionTone`, a mesma do Log de atividades e da aba Atividade do usuário).
 */
defineProps<{ items: TimelineItem[]; empty?: string }>();
</script>

<template>
    <ol v-if="items.length" class="relative space-y-4 border-l border-outline-variant pl-5">
        <li v-for="i in items" :key="i.id" class="relative flex items-start gap-3">
            <template v-if="i.kind === 'log'">
                <span class="absolute top-4 -left-[25px] h-2.5 w-2.5 rounded-full ring-4 ring-surface" :class="TONE_DOT[actionTone(i.action)]" aria-hidden="true" />
                <UiAvatar :name="i.user" :src="i.avatar_url" :color-index="i.user_id ?? 0" size="md" />
                <div class="min-w-0 flex-1">
                    <ActivitySentence :user="i.user" :action="i.action" :target-type="i.target_type" :description="i.description" :impersonated="i.impersonated" />
                    <p class="mt-0.5 text-xs text-on-surface-variant" v-tooltip="formatDate(i.at)">{{ relativeTime(i.at) }}</p>
                </div>
            </template>
            <template v-else>
                <span class="absolute top-4 -left-[25px] h-2.5 w-2.5 rounded-full ring-4 ring-surface" :class="TONE_DOT[i.tone]" aria-hidden="true" />
                <UiIconAvatar :icon="i.kind === 'payment' ? Receipt : Headset" tone="neutral" />
                <div class="min-w-0 flex-1">
                    <p class="text-sm break-words">
                        <Link v-if="i.url" :href="i.url" class="font-medium hover:underline">{{ i.title }}</Link><span v-else class="font-medium">{{ i.title }}</span>
                    </p>
                    <p class="mt-0.5 text-xs text-on-surface-variant"><span v-tooltip="formatDate(i.at)">{{ relativeTime(i.at) }}</span><template v-if="i.detail"> · {{ i.detail }}</template></p>
                </div>
            </template>
        </li>
    </ol>
    <p v-else class="text-sm text-on-surface-variant">{{ empty ?? 'Nada registrado ainda.' }}</p>
</template>
