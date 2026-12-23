<script setup lang="ts">
import { computed, ref, useAttrs, useId, useTemplateRef } from 'vue';
import UiField, { fieldDescription } from './UiField.vue';
import { useAutofocus } from '@/composables/useAutofocus';

/**
 * Campo do código de 6 dígitos (entrar por SMS, recuperar a senha, confirmar o celular, cadastro, confirmação do Google,
 * duas etapas e os códigos da assinatura), no desenho do Material 3: seis caixas de 48 × 56 com raio 8, o dígito em
 * 24/32 500, a caixa da vez com 2 px no primary e todas com 2 px no destructive no erro. Por baixo é um <input> só,
 * transparente por cima das caixas: só números, o teclado numérico do celular (`inputmode="numeric"`), o preenchimento
 * pelo SMS (`autocomplete="one-time-code"`) e colar o código preenche todas as caixas. `label`, `help`, `error` e `id`
 * como no UiInput (o rótulo e a descrição ficam ligados ao <input>); os outros atributos (autofocus, required, disabled)
 * vão para o <input>.
 */
defineOptions({ inheritAttrs: false });
const props = withDefaults(defineProps<{ label?: string; help?: string; error?: string | null; id?: string; length?: number }>(), { label: 'Código de 6 dígitos', length: 6 });
const code = defineModel<string>({ default: '' });
const attrs = useAttrs();
const uid = useId();
const fieldId = computed(() => props.id ?? `codigo-${uid}`);
const focused = ref(false);
const digits = computed(() => Array.from({ length: props.length }, (_, i) => code.value[i] ?? ''));
/** A caixa da vez: a próxima vazia ou, com o código completo, a última. */
const current = computed(() => Math.min(code.value.length, props.length - 1));
const disabled = computed(() => attrs.disabled !== undefined && attrs.disabled !== false);
useAutofocus(useTemplateRef<HTMLInputElement>('input'));

function onInput(e: Event) {
    const el = e.target as HTMLInputElement;
    const value = el.value.replace(/\D/g, '').slice(0, props.length);
    if (el.value !== value) el.value = value;
    code.value = value;
}
/** O cursor fica sempre no fim: apagar tira o último dígito e digitar preenche a próxima caixa. */
function toEnd(e: Event) {
    const el = e.target as HTMLInputElement;
    requestAnimationFrame(() => el.setSelectionRange(el.value.length, el.value.length));
}
</script>

<template>
    <UiField :label="label" :error="error" :help="help" :for="fieldId">
        <div class="ods-code" :data-invalid="error ? 'true' : undefined" :data-disabled="disabled ? 'true' : undefined">
            <span v-for="(d, i) in digits" :key="i" class="ods-code-box" :data-active="focused && i === current ? 'true' : undefined" aria-hidden="true">{{ d }}</span>
            <input
                :id="fieldId"
                ref="input"
                :value="code"
                type="text"
                inputmode="numeric"
                autocomplete="one-time-code"
                enterkeyhint="done"
                spellcheck="false"
                :maxlength="length"
                v-bind="$attrs"
                :aria-invalid="error ? true : undefined"
                :aria-describedby="fieldDescription(fieldId, error, help, attrs['aria-describedby'])"
                class="ods-code-input"
                @input="onInput"
                @focus="focused = true; toEnd($event)"
                @click="toEnd"
                @blur="focused = false"
            />
        </div>
    </UiField>
</template>
