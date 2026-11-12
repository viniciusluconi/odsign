<script setup lang="ts">
// Pílula da identidade visual v2 (raio 999, 12 px em 700, 4 × 10). selo: Concluído; rascunho: Rascunho e Anulado;
// accent: em curso. As cores de feedback (success/danger/warning/info) seguem os tons de antes.
withDefaults(defineProps<{ tone?: 'neutral' | 'success' | 'danger' | 'warning' | 'info' | 'accent' | 'selo' | 'rascunho' }>(), { tone: 'neutral' });
</script>

<template>
    <span
        class="inline-flex items-center gap-1 rounded-full px-2.5 py-1 text-xs font-bold"
        :class="{
            neutral: 'bg-ink-050 text-ink-900',
            success: 'bg-success-100 text-success-600',
            danger: 'bg-danger-100 text-danger-600',
            warning: 'bg-warning-100 text-warning-600',
            info: 'bg-info-100 text-info-600',
            accent: 'bg-accent-100 text-accent-600',
            selo: 'bg-selo text-white',
            rascunho: 'bg-rascunho text-ink-700',
        }[tone]"
        ><slot
    /></span>
</template>
