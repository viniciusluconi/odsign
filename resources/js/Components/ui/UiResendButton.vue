<script setup lang="ts">
import { computed } from 'vue';
import UiButton from './UiButton.vue';

/**
 * Reenviar o código, como botão de texto do Material 3 logo abaixo do campo do código: "Reenviar código em 0:30"
 * (desabilitado) enquanto `wait` > 0, "Enviando…" com `sending` e "Reenviar código" (ou "Enviar código", com `sent`
 * falso) quando pode. 44 px de altura para o toque no celular; use `useCountdown` para o `wait` (em segundos).
 */
const props = withDefaults(defineProps<{ wait: number; sending?: boolean; sent?: boolean }>(), { sent: true });
const emit = defineEmits<{ resend: [] }>();
/** A contagem em minutos e segundos (0:30, 1:05). */
const clock = computed(() => `${Math.floor(props.wait / 60)}:${String(props.wait % 60).padStart(2, '0')}`);
</script>

<template>
    <UiButton variant="ghost" class="-ml-3 min-h-11 tabular-nums" :disabled="wait > 0 || sending" @click="emit('resend')">
        {{ sending ? 'Enviando…' : wait > 0 ? `Reenviar código em ${clock}` : sent ? 'Reenviar código' : 'Enviar código' }}
    </UiButton>
</template>
