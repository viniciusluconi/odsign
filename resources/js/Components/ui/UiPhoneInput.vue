<script setup lang="ts">
import { computed } from 'vue';
import UiField from './UiField.vue';
import { formatPhone, maskPhoneInput } from '@/lib/phone';

/**
 * Celular com máscara brasileira ((11) 99234-5678) e o código +55 ao lado. Para outro país, comece com "+".
 * O v-model guarda o texto digitado; o backend normaliza para dígitos com o código do país.
 */
defineOptions({ inheritAttrs: false });
withDefaults(defineProps<{ label?: string; error?: string | null; help?: string; required?: boolean; id?: string; size?: 'sm' | 'md' }>(), { size: 'md' });
const model = defineModel<string | null>();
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
    <UiField :label="label" :error="error" :help="help" :required="required" :for="id">
        <div class="flex gap-2">
            <span
                v-if="!international"
                class="flex shrink-0 items-center rounded-sm border border-ink-100 bg-ink-050 px-2.5 text-sm text-ink-700"
                :class="size === 'sm' ? 'h-8' : 'h-10'"
                v-tooltip="'Brasil (+55). Para outro país, comece com +'"
                aria-hidden="true"
                >+55</span
            >
            <input
                :id="id"
                v-model="value"
                v-bind="$attrs"
                type="tel"
                inputmode="tel"
                autocomplete="tel"
                placeholder="(11) 99234-5678"
                :required="required"
                :aria-invalid="!!error"
                class="w-full min-w-0 rounded-sm border bg-white px-3 text-ink-900 placeholder:text-ink-500"
                :class="[error ? 'border-danger-600' : 'border-ink-500', size === 'sm' ? 'h-8 text-sm' : 'h-10']"
            />
        </div>
    </UiField>
</template>
