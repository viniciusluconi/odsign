<script setup lang="ts">
import { computed, useAttrs, useId, useTemplateRef } from 'vue';
import UiField, { fieldDescription } from './UiField.vue';
import { useAutofocus } from '@/composables/useAutofocus';
import { formatPhone, maskPhoneInput } from '@/lib/phone';

/**
 * Celular com máscara brasileira ((11) 99234-5678) e o código +55 dentro da caixa, no prefixo do campo de texto do Material 3. Para outro país, comece com "+".
 * O v-model guarda o texto digitado; o backend normaliza para dígitos com o código do país. Sem `id`, um é gerado, para o
 * rótulo, a ajuda e o erro ficarem ligados ao campo.
 */
defineOptions({ inheritAttrs: false });
const props = withDefaults(defineProps<{ label?: string; error?: string | null; help?: string; required?: boolean; id?: string; size?: 'sm' | 'md' }>(), { size: 'md' });
const model = defineModel<string | null>();
const attrs = useAttrs();
const uid = useId();
const fieldId = computed(() => props.id ?? `campo-${uid}`);
// O "+55" é só visual (aria-hidden) e a dica dele só abre com o mouse: o mesmo texto vai, em sr-only, para a descrição do
// campo, para quem usa o leitor de tela saber o código do país e como digitar outro.
const countryHint = 'Brasil (+55). Para outro país, comece com +';
const describedBy = computed(() => [fieldDescription(fieldId.value, props.error, props.help, attrs['aria-describedby']), international.value ? null : `${fieldId.value}-pais`].filter(Boolean).join(' ') || undefined);
const value = computed({
    get: () => {
        const v = String(model.value ?? '');
        // Valor salvo no servidor (só dígitos com DDI): brasileiro vira máscara nacional, outro país vira +DDI...
        if (/^55\d{10,11}$/.test(v)) return maskPhoneInput(v);
        if (/^\d{12,15}$/.test(v)) return formatPhone(v);
        return v;
    },
    set: (v: string) => (model.value = maskPhoneInput(v)),
});
const international = computed(() => value.value.trim().startsWith('+'));
const input = useTemplateRef<HTMLInputElement>('input');
useAutofocus(input);
</script>

<template>
    <UiField :label="label" :error="error" :help="help" :required="required" :for="fieldId">
        <div class="relative">
            <input
                :id="fieldId"
                ref="input"
                v-model="value"
                v-bind="$attrs"
                type="tel"
                inputmode="tel"
                autocomplete="tel"
                placeholder="(11) 99234-5678"
                :required="required"
                :aria-invalid="error ? true : undefined"
                :aria-describedby="describedBy"
                class="ods-field w-full min-w-0"
                :class="{ 'ods-field--sm': size === 'sm', 'ods-field--prefixed': !international }"
            />
            <!-- O clique no +55 leva ao campo, como no resto da caixa. -->
            <span v-if="!international" v-tooltip="countryHint" class="ods-field-prefix" aria-hidden="true" @mousedown.prevent="input?.focus()">+55</span>
            <span v-if="!international" :id="`${fieldId}-pais`" class="sr-only">{{ countryHint }}</span>
        </div>
    </UiField>
</template>
