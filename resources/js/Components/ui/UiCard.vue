<script setup lang="ts">
// Props booleanas ausentes viram `false` no Vue — por isso o padrão explícito `padded: true`.
withDefaults(defineProps<{ title?: string; padded?: boolean }>(), { padded: true });
</script>

<template>
    <section class="rounded-lg border border-ink-100 bg-white">
        <header v-if="title || $slots.actions" class="flex flex-wrap items-center justify-between gap-2 border-b border-ink-100 px-4 py-3 sm:px-5">
            <h3 class="min-w-0 text-sm font-semibold tracking-wide break-words uppercase">{{ title }}</h3>
            <slot name="actions" />
        </header>
        <div :class="padded ? 'p-4 sm:p-5' : ''"><slot /></div>
    </section>
</template>
