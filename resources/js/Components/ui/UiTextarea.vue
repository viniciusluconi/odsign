<script setup lang="ts">
import UiField from './UiField.vue';

defineOptions({ inheritAttrs: false });
defineProps<{ label?: string; error?: string | null; help?: string; required?: boolean; id?: string; counter?: number; rows?: number }>();
const model = defineModel<string | null>();
</script>

<template>
    <UiField :label="label" :error="error" :help="help" :required="required" :for="id">
        <textarea
            :id="id"
            v-model="model"
            v-bind="$attrs"
            :rows="rows ?? 4"
            class="w-full rounded-sm border bg-white px-3 py-2 text-ink-900 placeholder:text-ink-500 focus:border-accent-600 focus:outline-none focus:ring-2 focus:ring-accent-100"
            :class="error ? 'border-danger-600' : 'border-ink-500'"
        />
        <p v-if="counter" class="ods-help text-right">{{ (model ?? '').length }}/{{ counter }}</p>
    </UiField>
</template>
