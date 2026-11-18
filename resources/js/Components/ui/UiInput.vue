<script setup lang="ts">
import { computed, useAttrs, useId } from 'vue';
import UiField, { fieldDescription } from './UiField.vue';

/**
 * Campo de texto de uma linha (raio 8, 40 px; `size="sm"`, 32 px, nos filtros e quadros densos). `label`, `help`,
 * `error` e `required` pela moldura do UiField; sem `id`, um é gerado, para o rótulo e a ajuda ficarem ligados ao campo.
 * `counter`: o limite de caracteres, contado embaixo à direita. Os outros atributos (type, autocomplete, maxlength,
 * placeholder...) vão para o <input>.
 */
defineOptions({ inheritAttrs: false });
const props = withDefaults(defineProps<{ label?: string; error?: string | null; help?: string; required?: boolean; id?: string; size?: 'sm' | 'md'; counter?: number }>(), { size: 'md' });
const model = defineModel<string | number | null>();
const attrs = useAttrs();
const uid = useId();
const fieldId = computed(() => props.id ?? `campo-${uid}`);
const describedBy = computed(() => fieldDescription(fieldId.value, props.error, props.help, attrs['aria-describedby']));
</script>

<template>
    <UiField :label="label" :error="error" :help="help" :required="required" :for="fieldId">
        <input
            :id="fieldId"
            v-model="model"
            v-bind="$attrs"
            :required="required"
            :aria-invalid="error ? true : undefined"
            :aria-describedby="describedBy"
            class="w-full rounded-md border bg-white px-3 text-ink-900 placeholder:text-ink-500 disabled:opacity-50"
            :class="[error ? 'border-danger-600' : 'border-ink-500', size === 'sm' ? 'h-8 text-sm' : 'h-10']"
        />
        <p v-if="counter" class="ods-help mt-1 text-right tabular-nums">{{ String(model ?? '').length }}/{{ counter }}</p>
    </UiField>
</template>
