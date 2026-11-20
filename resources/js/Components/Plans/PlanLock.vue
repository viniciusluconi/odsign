<script setup lang="ts">
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { Lock } from '@/icons';
import UiButton from '@/Components/ui/UiButton.vue';
import { useFeature } from '@/composables/useFeature';

const props = defineProps<{ feature: string; label: string }>();
const page = usePage();
const { locked } = useFeature();
const plan = computed(() => locked(props.feature));
</script>

<template>
    <UiButton v-if="plan && page.props.auth.user?.role === 'admin'" variant="secondary" :href="route('settings.plan')">
        <Lock :size="20" class="shrink-0" /><span class="break-words">{{ label }} · Plano {{ plan }}</span>
    </UiButton>
    <span v-else-if="plan" class="inline-flex items-center gap-2 text-sm text-ink-700">
        <Lock :size="18" class="shrink-0" /><span>{{ label }} · Plano {{ plan }}</span>
    </span>
</template>
