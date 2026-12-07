<script setup lang="ts">
import UiButton from './UiButton.vue';
import UiResendButton from './UiResendButton.vue';
import UiTooltip from './UiTooltip.vue';
import { codeHint } from '@/lib/validation';

/**
 * Confirmar um código de 6 dígitos, logo abaixo do UiCodeInput e dentro do <form>: o botão preenchido na largura toda,
 * desabilitado até os dígitos estarem completos, com a dica `codeHint` no UiTooltip ("Digite os 6 dígitos do código."),
 * e embaixo o UiResendButton, com o link ao lado dele no slot `aside` ("Entrar com a senha", "Usar outro número",
 * "Usar outro e-mail"...). O rótulo do botão vai no slot padrão. Usado no login por SMS, na recuperação de senha pelo
 * celular, na confirmação do celular, no cadastro, na confirmação do Google e no código pelo celular da assinatura (o
 * código na hora de assinar fica numa janela, com o botão no rodapé dela).
 */
withDefaults(
    defineProps<{ code: string; wait: number; loading?: boolean; sending?: boolean; variant?: 'primary' | 'secondary'; size?: 'md' | 'lg'; length?: number }>(),
    { variant: 'primary', size: 'md', length: 6 },
);
const emit = defineEmits<{ resend: [] }>();
</script>

<template>
    <UiTooltip class="w-full" :text="codeHint(code, length)">
        <UiButton type="submit" :variant="variant" :size="size" block :loading="loading" :disabled="code.length !== length"><slot /></UiButton>
    </UiTooltip>
    <div class="flex flex-wrap items-center justify-between gap-x-4">
        <UiResendButton :wait="wait" :sending="sending" @resend="emit('resend')" />
        <slot name="aside" />
    </div>
</template>
