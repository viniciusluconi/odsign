<script setup lang="ts">
/** `aria-label` vai para o botão do interruptor (sem texto visível, é o nome dele para o leitor de tela). */
defineProps<{ label?: string; description?: string; disabled?: boolean; ariaLabel?: string }>();
const model = defineModel<boolean>();
</script>

<template>
    <label class="inline-flex cursor-pointer items-center gap-3 text-sm" :class="{ 'cursor-not-allowed opacity-50': disabled }">
        <button
            type="button"
            role="switch"
            :aria-label="ariaLabel"
            :aria-checked="!!model"
            :disabled="disabled"
            class="relative h-5 w-9 shrink-0 rounded-full transition-colors duration-200"
            :class="model ? 'bg-accent-600' : 'bg-ink-300'"
            @click="model = !model"
        >
            <span class="absolute top-0.5 left-0.5 h-4 w-4 rounded-full bg-white shadow-sm transition-transform duration-200" :class="model ? 'translate-x-4' : ''" />
        </button>
        <span v-if="label || $slots.default">
            <slot>{{ label }}</slot>
            <span v-if="description" class="block text-xs text-ink-700">{{ description }}</span>
        </span>
    </label>
</template>
