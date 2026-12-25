<script setup lang="ts">
import { computed, useAttrs, useId, useTemplateRef } from 'vue';
import UiField, { fieldDescription } from './UiField.vue';
import { useAutofocus } from '@/composables/useAutofocus';

/**
 * Campo de texto de uma linha, o campo do Firebase: caixa de 36 px, raio 4, contorno de 1 px que vira 2 px no primary com
 * o foco e no destructive com o erro (`size="sm"`, 32 px, nos filtros e quadros densos; 44 px na tela de toque). `label`, `help`,
 * `error` e `required` pela moldura do UiField; sem `id`, um é gerado, para o rótulo e a ajuda ficarem ligados ao campo.
 * `counter`: o limite de caracteres, contado embaixo à direita. `prefix`: o começo fixo do valor, dentro da caixa e encostado no texto
 * ("ods.li/"), que não faz parte do v-model. Os outros atributos (type, autocomplete, maxlength, placeholder...) vão para o <input>.
 */
defineOptions({ inheritAttrs: false });
const props = withDefaults(defineProps<{ label?: string; error?: string | null; help?: string; required?: boolean; id?: string; size?: 'sm' | 'md'; counter?: number; prefix?: string }>(), { size: 'md' });
const model = defineModel<string | number | null>();
const attrs = useAttrs();
const uid = useId();
const fieldId = computed(() => props.id ?? `campo-${uid}`);
// Com `counter`, o limite também vai para a descrição do campo ("Até 80 caracteres."): a contagem "12/80" é só visual.
const describedBy = computed(() => [fieldDescription(fieldId.value, props.error, props.help, attrs['aria-describedby']), props.counter ? `${fieldId.value}-limite` : null, props.prefix ? `${fieldId.value}-prefixo` : null].filter(Boolean).join(' ') || undefined);
const input = useTemplateRef<HTMLInputElement>('input');
useAutofocus(input);
</script>

<template>
    <UiField :label="label" :error="error" :help="help" :required="required" :for="fieldId">
        <!-- Com o começo fixo, a caixa é a moldura dos dois, e o clique nele leva ao campo. -->
        <div v-if="prefix" class="ods-field ods-field--affixed w-full" :class="{ 'ods-field--sm': size === 'sm' }" :data-invalid="error ? 'true' : undefined" :aria-disabled="$attrs.disabled ? 'true' : undefined">
            <span class="ods-field-affix" aria-hidden="true" @mousedown.prevent="input?.focus()">{{ prefix }}</span>
            <input :id="fieldId" ref="input" v-model="model" v-bind="$attrs" :required="required" :aria-invalid="error ? true : undefined" :aria-describedby="describedBy" />
            <span :id="`${fieldId}-prefixo`" class="sr-only">Começa com {{ prefix }}</span>
        </div>
        <input
            v-else
            :id="fieldId"
            ref="input"
            v-model="model"
            v-bind="$attrs"
            :required="required"
            :aria-invalid="error ? true : undefined"
            :aria-describedby="describedBy"
            class="ods-field w-full"
            :class="{ 'ods-field--sm': size === 'sm' }"
        />
        <p v-if="counter" class="ods-help text-right tabular-nums"><span aria-hidden="true">{{ String(model ?? '').length }}/{{ counter }}</span><span :id="`${fieldId}-limite`" class="sr-only">Até {{ counter }} caracteres.</span></p>
    </UiField>
</template>
