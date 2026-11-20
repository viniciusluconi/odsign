<script setup lang="ts">
defineProps<{ people: { role: string; name: string; contact: string }[] }>();
</script>

<template>
    <p v-for="(person, index) in people" :key="index" class="break-words text-sm md:truncate" v-tooltip.truncated="`${person.role}: ${person.name || '—'}${person.contact ? ` · ${person.contact}` : ''}`">
        <span class="text-ink-700">{{ person.role }}:</span> {{ person.name || '—' }}<span v-if="person.contact" class="text-ink-700"> · {{ person.contact }}</span>
    </p>
</template>
