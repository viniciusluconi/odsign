<script setup lang="ts">
import UiField from './UiField.vue';

defineOptions({ inheritAttrs: false });
withDefaults(defineProps<{ label?: string; error?: string | null; help?: string; required?: boolean; id?: string; size?: 'sm' | 'md'; counter?: number }>(), { size: 'md' });
const model = defineModel<string | number | null>();
</script>

<template>
    <UiField :label="label" :error="error" :help="help" :required="required" :for="id">
        <input
            :id="id"
            v-model="model"
            v-bind="$attrs"
            :required="required"
            :aria-invalid="!!error"
            class="w-full rounded-sm border bg-white px-3 text-ink-900 placeholder:text-ink-500 focus:border-accent-600 focus:outline-none focus:ring-2 focus:ring-accent-100"
            :class="[error ? 'border-danger-600' : 'border-ink-500', size === 'sm' ? 'h-8 text-sm' : 'h-10']"
        />
        <p v-if="counter" class="ods-help mt-1 text-right">{{ String(model ?? '').length }}/{{ counter }}</p>
    </UiField>
</template>
