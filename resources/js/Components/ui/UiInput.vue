<script setup lang="ts">
import { computed, useAttrs, useId } from 'vue';
import UiField, { fieldDescription } from './UiField.vue';

/**
 * Campo de texto de uma linha, na altura do `--control-md` (48 px no app e no Superadmin, 42 nas páginas públicas;
 * `size="sm"`, o `--control-sm`, 36 ou 34 px, nos filtros e quadros densos; 44 px na tela de toque). `label`, `help`,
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
// Com `counter`, o limite também vai para a descrição do campo ("Até 80 caracteres."): a contagem "12/80" é só visual.
const describedBy = computed(() => [fieldDescription(fieldId.value, props.error, props.help, attrs['aria-describedby']), props.counter ? `${fieldId.value}-limite` : null].filter(Boolean).join(' ') || undefined);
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
            class="ods-field w-full border bg-surface px-3 text-ink-900 disabled:opacity-50"
            :class="[error ? 'border-danger-600' : 'border-control-edge', { 'ods-field--sm': size === 'sm' }]"
        />
        <p v-if="counter" class="ods-help mt-1 text-right tabular-nums"><span aria-hidden="true">{{ String(model ?? '').length }}/{{ counter }}</span><span :id="`${fieldId}-limite`" class="sr-only">Até {{ counter }} caracteres.</span></p>
    </UiField>
</template>
