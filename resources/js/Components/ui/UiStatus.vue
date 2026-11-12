<script setup lang="ts">
import { computed } from 'vue';
import { CircleCheck, Ban, CircleX, FilePen, Clock, CircleAlert } from '@/icons';

const props = defineProps<{ status: string; label: string; progress?: number; waitingFor?: string | null }>();
const inProgress = computed(() => ['sent', 'delivered', 'correct'].includes(props.status));
const icon = computed(() => ({ completed: CircleCheck, voided: Ban, declined: CircleX, created: FilePen, expired: Clock, correct: CircleAlert })[props.status] ?? Clock);
const color = computed(() => ({ completed: 'text-success-600', declined: 'text-danger-600', voided: 'text-ink-900', created: 'text-ink-700', expired: 'text-warning-600' })[props.status] ?? 'text-ink-700');
</script>

<template>
    <div v-if="inProgress && progress !== undefined" class="min-w-[180px]">
        <div class="mb-1 h-1 w-full overflow-hidden rounded-full bg-ink-100"><div class="h-full bg-accent-600" :style="{ width: `${Math.max(progress, 4)}%` }" /></div>
        <span class="text-sm">{{ waitingFor === 'me' ? 'É necessário assinar' : waitingFor ? `Aguardando ${waitingFor}` : label }}</span>
    </div>
    <span v-else class="inline-flex items-center gap-1.5 text-sm"><component :is="icon" :size="18" filled class="shrink-0" :class="color" />{{ label }}</span>
</template>
