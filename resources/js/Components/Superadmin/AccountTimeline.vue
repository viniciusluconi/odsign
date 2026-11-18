<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Headset, Receipt } from '@/icons';
import UiAvatar from '@/Components/ui/UiAvatar.vue';
import UiIconAvatar from '@/Components/ui/UiIconAvatar.vue';
import { formatDate, relativeTime } from '@/lib/format';
import { TONE_DOT } from '@/lib/tones';
import { TARGET_LABELS, actionLabel, hidesTarget } from './activityLabels';
import type { ActivityItem } from './types';

/** Item da linha do tempo da conta: um registro do log, uma cobrança ou uma conversa de atendimento. */
export type TimelineItem =
    | ({ kind: 'log'; id: string; at: string | null } & Omit<ActivityItem, 'id'>)
    | { kind: 'payment' | 'conversation'; id: string; at: string | null; title: string; detail: string | null; tone: 'success' | 'danger' | 'warning' | 'neutral'; url?: string | null };

/** Linha do tempo única da conta (log, cobranças e conversas), do mais novo para o mais antigo. */
defineProps<{ items: TimelineItem[]; empty?: string }>();
const logDot = (a: string) => TONE_DOT[a === 'deleted' ? 'danger' : a.startsWith('impersonate') ? 'warning' : a === 'created' ? 'success' : 'accent'];
</script>

<template>
    <ol v-if="items.length" class="relative space-y-4 border-l border-ink-100 pl-5">
        <li v-for="i in items" :key="i.id" class="relative flex items-start gap-3">
            <template v-if="i.kind === 'log'">
                <span class="absolute top-4 -left-[25px] h-2.5 w-2.5 rounded-full ring-4 ring-white" :class="logDot(i.action)" aria-hidden="true" />
                <UiAvatar :name="i.user" :src="i.avatar_url" :color-index="i.user_id ?? 0" size="md" />
                <div class="min-w-0 flex-1">
                    <p class="text-sm">
                        <b class="font-medium">{{ i.user }}</b>{{ ` ${actionLabel(i.action)}` }}<template v-if="i.target_type && !hidesTarget(i.action)">{{ ` ${TARGET_LABELS[i.target_type] ?? i.target_type}` }}</template
                        ><span v-if="i.description && !hidesTarget(i.action)" class="font-medium break-words">{{ ` ${i.description}` }}</span
                        ><span v-if="i.impersonated" class="ml-1.5 rounded-sm bg-warning-100 px-1.5 text-xs text-warning-600">via “acessar como”</span>
                    </p>
                    <p class="mt-0.5 text-xs text-ink-500" v-tooltip="formatDate(i.at)">{{ relativeTime(i.at) }}</p>
                </div>
            </template>
            <template v-else>
                <span class="absolute top-4 -left-[25px] h-2.5 w-2.5 rounded-full ring-4 ring-white" :class="TONE_DOT[i.tone]" aria-hidden="true" />
                <UiIconAvatar :icon="i.kind === 'payment' ? Receipt : Headset" tone="neutral" />
                <div class="min-w-0 flex-1">
                    <p class="text-sm break-words">
                        <Link v-if="i.url" :href="i.url" class="font-medium hover:underline">{{ i.title }}</Link><span v-else class="font-medium">{{ i.title }}</span>
                    </p>
                    <p class="mt-0.5 text-xs text-ink-500"><span v-tooltip="formatDate(i.at)">{{ relativeTime(i.at) }}</span><template v-if="i.detail"> · {{ i.detail }}</template></p>
                </div>
            </template>
        </li>
    </ol>
    <p v-else class="text-sm text-ink-700">{{ empty ?? 'Nada registrado ainda.' }}</p>
</template>
