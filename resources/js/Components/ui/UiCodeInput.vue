<script setup lang="ts">
import UiInput from './UiInput.vue';

/**
 * Campo do código de 6 dígitos (entrar por SMS, recuperar a senha, confirmar o celular, cadastro, confirmação do Google e
 * os códigos da assinatura): só números, o teclado numérico do celular, o preenchimento pelo SMS (`one-time-code`) e os
 * dígitos grandes e espaçados. `label`, `help`, `error` e `id` como no UiInput; os outros atributos (autofocus,
 * required) vão para o <input>.
 */
withDefaults(defineProps<{ label?: string; help?: string; error?: string | null; id?: string; length?: number }>(), { label: 'Código de 6 dígitos', length: 6 });
const code = defineModel<string>({ default: '' });
</script>

<template>
    <UiInput
        :id="id"
        :model-value="code"
        :label="label"
        :help="help"
        :error="error"
        inputmode="numeric"
        autocomplete="one-time-code"
        enterkeyhint="done"
        :maxlength="length"
        class="text-center text-2xl tracking-[0.5em] tabular-nums"
        @update:model-value="(v) => (code = String(v ?? '').replace(/\D/g, '').slice(0, length))"
    />
</template>
