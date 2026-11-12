<script setup lang="ts">
defineProps<{ tabs: { key: string; label: string; count?: number }[] }>();
const model = defineModel<string>();
</script>

<template>
    <div role="tablist" class="scrollbar-none relative flex gap-6 overflow-x-auto border-b border-ink-100">
        <button
            v-for="t in tabs"
            :key="t.key"
            role="tab"
            type="button"
            :aria-selected="model === t.key"
            class="-mb-px shrink-0 border-b-3 px-1 pb-3 text-sm font-medium whitespace-nowrap transition-colors"
            :class="model === t.key ? 'border-brand-900 text-ink-900' : 'border-transparent text-ink-700 hover:text-ink-900'"
            @click="model = t.key"
        >
            {{ t.label }}<span v-if="t.count !== undefined"> ({{ t.count }})</span>
        </button>
    </div>
</template>
