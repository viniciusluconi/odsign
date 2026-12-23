<script setup lang="ts">
import { computed, ref, useAttrs, useId } from 'vue';
import UiField, { fieldDescription } from './UiField.vue';

/**
 * Campo de texto longo.
 * O slot `action` põe um botão de ícone pequeno na linha do rótulo, à direita (UiField).
 * Sem `id`, um é gerado, para o rótulo, a ajuda e o erro ficarem ligados ao campo.
 */
defineOptions({ inheritAttrs: false });
const props = defineProps<{ label?: string; error?: string | null; help?: string; required?: boolean; id?: string; counter?: number; rows?: number }>();
const model = defineModel<string | null>();
const attrs = useAttrs();
const uid = useId();
const fieldId = computed(() => props.id ?? `campo-${uid}`);
// Com `counter`, o limite também vai para a descrição do campo ("Até 500 caracteres."): a contagem "12/500" é só visual.
const describedBy = computed(() => [fieldDescription(fieldId.value, props.error, props.help, attrs['aria-describedby']), props.counter ? `${fieldId.value}-limite` : null].filter(Boolean).join(' ') || undefined);
const el = ref<HTMLTextAreaElement | null>(null);

defineExpose({ focus: () => el.value?.focus(), el });
</script>

<template>
    <UiField :label="label" :error="error" :help="help" :required="required" :for="fieldId">
        <template v-if="$slots.action" #action><slot name="action" /></template>
        <textarea
            :id="fieldId"
            ref="el"
            v-model="model"
            v-bind="$attrs"
            :rows="rows ?? 4"
            :aria-required="required || undefined"
            :aria-invalid="error ? true : undefined"
            :aria-describedby="describedBy"
            class="ods-field block w-full"
        />
        <p v-if="counter" class="ods-help text-right tabular-nums"><span aria-hidden="true">{{ (model ?? '').length }}/{{ counter }}</span><span :id="`${fieldId}-limite`" class="sr-only">Até {{ counter }} caracteres.</span></p>
    </UiField>
</template>
