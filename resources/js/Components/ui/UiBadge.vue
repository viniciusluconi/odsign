<script setup lang="ts">
/**
 * Pílula de situação da identidade visual v2 (raio 999, 12 px em 400, 4 × 10), só com o texto: sem ícone (28/11/2026). `tone`: selo (Concluído, texto branco), rascunho (Rascunho e Anulado), accent (em curso, névoa com ultramar),
 * neutral e as cores de feedback (success, danger, warning, info), que seguem os tons de antes. Situação de envelope:
 * use o UiStatus, que já escolhe o tom.
 */
withDefaults(defineProps<{ tone?: 'neutral' | 'success' | 'danger' | 'warning' | 'info' | 'accent' | 'selo' | 'rascunho' }>(), { tone: 'neutral' });
</script>

<template>
    <span
        class="inline-flex items-center gap-1 rounded-full px-2.5 py-1 text-xs leading-4 font-medium"
        :class="{
            neutral: 'bg-ink-050 text-ink-900',
            success: 'bg-success-100 text-success-ink',
            danger: 'bg-danger-100 text-danger-ink',
            warning: 'bg-warning-100 text-warning-ink',
            info: 'bg-info-100 text-info-600',
            accent: 'bg-accent-100 text-accent-600',
            selo: 'bg-selo text-white',
            rascunho: 'bg-rascunho text-ink-700',
        }[tone]"
        ><slot
    /></span>
</template>
