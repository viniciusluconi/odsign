<script setup lang="ts">
import UiButton from './UiButton.vue';

/**
 * Reenviar o código, como link de texto ao lado do campo do código: "Reenviar em 42 s" (desabilitado, em grafite)
 * enquanto `wait` > 0, "Enviando…" com `sending` e "Reenviar código" (ou "Enviar código", com `sent` falso) quando pode.
 * É o link do kit (`UiButton variant="link"`, o mesmo dos links ao lado dele) com 44 px de altura para o toque no
 * celular; use `useCountdown` para o `wait`.
 */
withDefaults(defineProps<{ wait: number; sending?: boolean; sent?: boolean }>(), { sent: true });
const emit = defineEmits<{ resend: [] }>();
</script>

<template>
    <UiButton variant="link" class="min-h-11 tabular-nums disabled:text-ink-700 disabled:no-underline disabled:opacity-100" :disabled="wait > 0 || sending" @click="emit('resend')">
        {{ sending ? 'Enviando…' : wait > 0 ? `Reenviar em ${wait} s` : sent ? 'Reenviar código' : 'Enviar código' }}
    </UiButton>
</template>
