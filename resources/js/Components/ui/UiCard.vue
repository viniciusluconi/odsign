<script setup lang="ts">
// Props booleanas ausentes viram `false` no Vue — por isso o padrão explícito `padded: true`.
withDefaults(defineProps<{ title?: string; padded?: boolean }>(), { padded: true });
</script>

<template>
    <section class="rounded-lg border border-ink-100 bg-white">
        <header v-if="title || $slots.actions" class="flex items-center justify-between border-b border-ink-100 px-5 py-3">
            <h3 class="text-sm font-semibold tracking-wide uppercase">{{ title }}</h3>
            <slot name="actions" />
        </header>
        <div :class="padded ? 'p-5' : ''"><slot /></div>
    </section>
</template>
