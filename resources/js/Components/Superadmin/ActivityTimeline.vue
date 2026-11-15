<script setup lang="ts">
import UiAvatar from '@/Components/ui/UiAvatar.vue';
import { formatDate, relativeTime } from '@/lib/format';
import { ACTION_LABELS as LABELS, TARGET_LABELS as TYPES } from './activityLabels';
import type { ActivityItem } from './types';

/** Linha do tempo de auditoria (activity_log) com rótulos legíveis. */
defineProps<{ items: ActivityItem[]; empty?: string }>();

const dot = (a: string) => (a === 'deleted' ? 'bg-danger-600' : a.startsWith('impersonate') ? 'bg-warning-600' : a === 'created' ? 'bg-success-600' : 'bg-accent-600');
</script>

<template>
    <ol v-if="items.length" class="relative space-y-4 border-l border-ink-100 pl-5">
        <li v-for="l in items" :key="l.id" class="relative flex items-start gap-3">
            <span class="absolute top-4 -left-[25px] h-2.5 w-2.5 rounded-full ring-4 ring-white" :class="dot(l.action)" aria-hidden="true" />
            <UiAvatar :name="l.user" :src="l.avatar_url" :color-index="l.user_id ?? 0" size="md" />
            <div class="min-w-0 flex-1">
                <!-- Espaços dentro das interpolações: o Vue descarta o espaço entre o fim de uma linha e o elemento seguinte ("envelopeContrato"). -->
                <p class="text-sm">
                    <b class="font-medium">{{ l.user }}</b>{{ ` ${LABELS[l.action] ?? l.action}` }}<template v-if="l.target_type && l.action !== 'login'">{{ ` ${TYPES[l.target_type] ?? l.target_type}` }}</template
                    ><span v-if="l.description && l.action !== 'login'" class="font-medium break-words">{{ ` ${l.description}` }}</span
                    ><span v-if="l.impersonated" class="ml-1.5 rounded-sm bg-warning-100 px-1.5 text-xs text-warning-600">via “acessar como”</span>
                </p>
                <p v-if="l.changes && l.action === 'updated'" class="mt-0.5 truncate font-mono text-xs text-ink-700" v-tooltip="JSON.stringify(l.changes)">{{ Object.keys(l.changes).join(', ') }}</p>
                <p class="mt-0.5 text-xs text-ink-500" v-tooltip="formatDate(l.created_at)">{{ relativeTime(l.created_at) }}<template v-if="l.ip"> · {{ l.ip }}</template></p>
            </div>
        </li>
    </ol>
    <p v-else class="text-sm text-ink-700">{{ empty ?? 'Nenhuma atividade registrada.' }}</p>
</template>
