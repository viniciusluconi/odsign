<script setup lang="ts">
defineProps<{ tabs: { key: string; label: string; count?: number }[] }>();
const model = defineModel<string>();
</script>

<template>
    <div role="tablist" class="flex gap-6 border-b border-ink-100">
        <button
            v-for="t in tabs"
            :key="t.key"
            role="tab"
            type="button"
            :aria-selected="model === t.key"
            class="-mb-px border-b-3 px-1 pb-3 text-sm font-medium transition-colors"
            :class="model === t.key ? 'border-brand-900 text-ink-900' : 'border-transparent text-ink-700 hover:text-ink-900'"
            @click="model = t.key"
        >
            {{ t.label }}<span v-if="t.count !== undefined"> ({{ t.count }})</span>
        </button>
    </div>
</template>
