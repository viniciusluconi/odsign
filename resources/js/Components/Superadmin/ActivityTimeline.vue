<script setup lang="ts">
import UiAvatar from '@/Components/ui/UiAvatar.vue';
import { formatDate, relativeTime } from '@/lib/format';
import { TONE_DOT } from '@/lib/tones';
import ActivitySentence from './ActivitySentence.vue';
import { actionTone } from './activityLabels';
import type { ActivityItem } from './types';

/**
 * Linha do tempo de auditoria (activity_log) com rótulos legíveis, na aba Atividade do usuário. A bolinha de cada registro
 * tem a cor da ação (`actionTone`, a mesma da pílula do Log de atividades e da linha do tempo da conta).
 */
defineProps<{ items: ActivityItem[]; empty?: string }>();
</script>

<template>
    <ol v-if="items.length" class="relative space-y-4 border-l border-outline-variant pl-5">
        <li v-for="l in items" :key="l.id" class="relative flex items-start gap-3">
            <span class="absolute top-4 -left-[25px] h-2.5 w-2.5 rounded-full ring-4 ring-surface" :class="TONE_DOT[actionTone(l.action)]" aria-hidden="true" />
            <UiAvatar :name="l.user" :src="l.avatar_url" :color-index="l.user_id ?? 0" size="md" />
            <div class="min-w-0 flex-1">
                <ActivitySentence :user="l.user" :action="l.action" :target-type="l.target_type" :description="l.description" :impersonated="l.impersonated" />
                <p v-if="l.changes && l.action === 'updated'" class="mt-0.5 truncate font-mono text-xs text-on-surface-variant" v-tooltip="JSON.stringify(l.changes)">{{ Object.keys(l.changes).join(', ') }}</p>
                <p class="mt-0.5 text-xs text-on-surface-variant" v-tooltip="formatDate(l.created_at)">{{ relativeTime(l.created_at) }}<template v-if="l.ip"> · <span class="tabular-nums">{{ l.ip }}</span></template></p>
            </div>
        </li>
    </ol>
    <p v-else class="text-sm text-on-surface-variant">{{ empty ?? 'Nenhuma atividade registrada.' }}</p>
</template>
