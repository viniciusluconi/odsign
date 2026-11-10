<script setup lang="ts">
defineProps<{ options: { value: string | number; label: string; description?: string }[]; name: string; inline?: boolean }>();
const model = defineModel<string | number | null>();
</script>

<template>
    <div class="flex gap-4" :class="inline ? 'flex-row flex-wrap' : 'flex-col'" role="radiogroup">
        <label v-for="o in options" :key="o.value" class="inline-flex cursor-pointer items-start gap-2 text-sm">
            <input v-model="model" type="radio" :name="name" :value="o.value" class="mt-0.5 h-4 w-4 accent-accent-600" />
            <span>{{ o.label }}<span v-if="o.description" class="block text-xs text-ink-700">{{ o.description }}</span></span>
        </label>
    </div>
</template>
