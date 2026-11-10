<script setup lang="ts">
defineProps<{ label?: string; error?: string | null; help?: string; required?: boolean; for?: string }>();
</script>

<template>
    <div>
        <label v-if="label" class="ods-label" :for="$props.for">{{ label }}<span v-if="required" class="text-danger-600"> *</span></label>
        <slot />
        <p v-if="error" class="ods-error">{{ error }}</p>
        <p v-else-if="help" class="ods-help mt-1">{{ help }}</p>
    </div>
</template>
