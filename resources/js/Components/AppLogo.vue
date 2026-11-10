<script setup lang="ts">
withDefaults(defineProps<{ dark?: boolean; name?: string }>(), { name: 'OdSign' });
</script>

<template>
    <span class="inline-flex items-center gap-2 font-semibold" :class="dark ? 'text-white' : 'text-ink-900'">
        <svg width="28" height="28" viewBox="0 0 32 32" aria-hidden="true"><rect width="32" height="32" rx="7" :fill="dark ? '#4C00FB' : '#260559'" /><path d="M8 21c3-1 4-9 7-9s1 7 4 7 3-4 5-4" fill="none" stroke="#fff" stroke-width="2.4" stroke-linecap="round" /><circle cx="24" cy="10" r="2.4" :fill="dark ? '#fff' : '#4C00FB'" /></svg>
        <span class="text-lg tracking-tight">{{ name }}</span>
    </span>
</template>
