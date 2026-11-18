<script setup lang="ts">
/**
 * Reenviar o código, como link de texto ao lado do campo do código: "Reenviar em 42 s" (desabilitado) enquanto `wait` >
 * 0, "Enviando…" com `sending` e "Reenviar código" (ou "Enviar código", com `sent` falso) quando pode. Com 44 px de altura
 * para o toque no celular; use `useCountdown` para o `wait`.
 */
withDefaults(defineProps<{ wait: number; sending?: boolean; sent?: boolean }>(), { sent: true });
const emit = defineEmits<{ resend: [] }>();
</script>

<template>
    <button type="button" class="inline-flex min-h-11 items-center text-sm text-accent-600 tabular-nums hover:underline disabled:text-ink-500 disabled:no-underline" :disabled="wait > 0 || sending" @click="emit('resend')">
        {{ sending ? 'Enviando…' : wait > 0 ? `Reenviar em ${wait} s` : sent ? 'Reenviar código' : 'Enviar código' }}
    </button>
</template>
