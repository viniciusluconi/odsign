<script setup lang="ts">
/**
 * Passos do Material 3 ("1 Configurar envelope — 2 Adicionar campos"), no FocusLayout: o círculo de 24 com o número
 * 12/16 500 e o rótulo, ligados pela linha de 1 px. As etapas já feitas viram link (com `href`) e ficam com o círculo no
 * primary; a atual também, com o rótulo em on-surface e aria-current="step"; as próximas em on-surface-variant.
 */
defineProps<{ steps: { label: string; href?: string }[]; current: number }>();
</script>

<template>
    <nav class="ods-stepper" aria-label="Etapas">
        <template v-for="(s, i) in steps" :key="i">
            <a v-if="s.href && i < current" :href="s.href" class="ods-step"><span class="ods-step-number" aria-hidden="true">{{ i + 1 }}</span>{{ s.label }}</a>
            <span v-else class="ods-step" :aria-current="i === current ? 'step' : undefined"><span class="ods-step-number" aria-hidden="true">{{ i + 1 }}</span>{{ s.label }}</span>
            <span v-if="i < steps.length - 1" class="ods-step-line" aria-hidden="true" />
        </template>
    </nav>
</template>
