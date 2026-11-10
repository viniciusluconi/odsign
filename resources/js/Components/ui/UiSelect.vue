<script setup lang="ts">
import UiField from './UiField.vue';

defineOptions({ inheritAttrs: false });
withDefaults(
    defineProps<{
        label?: string;
        error?: string | null;
        help?: string;
        required?: boolean;
        id?: string;
        size?: 'sm' | 'md';
        options: { value: string | number | null; label: string }[];
        placeholder?: string;
    }>(),
    { size: 'md' },
);
const model = defineModel<string | number | null>();
</script>

<template>
    <UiField :label="label" :error="error" :help="help" :required="required" :for="id">
        <select
            :id="id"
            v-model="model"
            v-bind="$attrs"
            class="w-full appearance-none rounded-sm border bg-white bg-[length:16px] bg-[right_12px_center] bg-no-repeat pr-10 pl-3 text-ink-900 focus:border-accent-600 focus:outline-none focus:ring-2 focus:ring-accent-100"
            :class="[error ? 'border-danger-600' : 'border-ink-500', size === 'sm' ? 'h-8 text-sm' : 'h-10']"
            style="background-image: url(&quot;data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 20 20' fill='%23130032'%3E%3Cpath d='M5.3 7.3 10 12l4.7-4.7 1 1L10 14 4.3 8.3z'/%3E%3C/svg%3E&quot;)"
        >
            <option v-if="placeholder" :value="null">{{ placeholder }}</option>
            <option v-for="o in options" :key="String(o.value)" :value="o.value">{{ o.label }}</option>
        </select>
    </UiField>
</template>
