<script setup lang="ts">
import { computed, useAttrs, useId } from 'vue';
import UiField, { fieldDescription } from './UiField.vue';
import { formatPhone, maskPhoneInput } from '@/lib/phone';

/**
 * Celular com máscara brasileira ((11) 99234-5678) e o código +55 ao lado. Para outro país, comece com "+".
 * O v-model guarda o texto digitado; o backend normaliza para dígitos com o código do país. Sem `id`, um é gerado, para o
 * rótulo, a ajuda e o erro ficarem ligados ao campo.
 */
defineOptions({ inheritAttrs: false });
const props = withDefaults(defineProps<{ label?: string; error?: string | null; help?: string; required?: boolean; id?: string; size?: 'sm' | 'md' }>(), { size: 'md' });
const model = defineModel<string | null>();
const attrs = useAttrs();
const uid = useId();
const fieldId = computed(() => props.id ?? `campo-${uid}`);
const describedBy = computed(() => fieldDescription(fieldId.value, props.error, props.help, attrs['aria-describedby']));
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
</script>

<template>
    <UiField :label="label" :error="error" :help="help" :required="required" :for="fieldId">
        <div class="flex gap-2">
            <span
                v-if="!international"
                v-tooltip="'Brasil (+55). Para outro país, comece com +'"
                class="flex shrink-0 items-center rounded-md border border-ink-100 bg-ink-050 px-2.5 text-sm text-ink-700 tabular-nums"
                :class="size === 'sm' ? 'h-8' : 'h-10'"
                aria-hidden="true"
                >+55</span
            >
            <input
                :id="fieldId"
                v-model="value"
                v-bind="$attrs"
                type="tel"
                inputmode="tel"
                autocomplete="tel"
                placeholder="(11) 99234-5678"
                :required="required"
                :aria-invalid="error ? true : undefined"
                :aria-describedby="describedBy"
                class="w-full min-w-0 rounded-md border bg-white px-3 text-ink-900 tabular-nums placeholder:text-ink-500"
                :class="[error ? 'border-danger-600' : 'border-ink-500', size === 'sm' ? 'h-8 text-sm' : 'h-10']"
            />
        </div>
    </UiField>
</template>
