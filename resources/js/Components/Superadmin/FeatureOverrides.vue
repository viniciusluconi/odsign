<script setup lang="ts">
import { computed, reactive } from 'vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiSelect from '@/Components/ui/UiSelect.vue';
import type { FeatureRow } from './types';

type Choice = 'inherit' | 'on' | 'off';

/**
 * Herdar / Ligar / Desligar para as funcionalidades do app (conta ou usuário): uma linha por funcionalidade, com o estado
 * em vigor embaixo do nome, e Salvar à direita, ativo só com alteração.
 */
const props = defineProps<{ features: FeatureRow[]; hint: string }>();
const emit = defineEmits<{ save: [values: Record<string, Choice>] }>();
const saved = computed<Record<string, Choice>>(() => Object.fromEntries(props.features.map((f) => [f.key, f.override === null ? 'inherit' : f.override ? 'on' : 'off'])));
const values = reactive<Record<string, Choice>>({ ...saved.value });
const dirty = computed(() => props.features.some((f) => values[f.key] !== saved.value[f.key]));
const OPTIONS = [
    { value: 'inherit', label: 'Herdar' },
    { value: 'on', label: 'Ligar' },
    { value: 'off', label: 'Desligar' },
];
</script>

<template>
    <p class="text-sm text-ink-700">{{ hint }}</p>
    <ul class="mt-2 grid grid-cols-1 gap-x-8 md:grid-cols-2">
        <li v-for="f in features" :key="f.key" class="flex min-h-[60px] items-center justify-between gap-3 border-b border-linha-tabela py-2.5">
            <div class="min-w-0">
                <p class="text-sm font-medium">{{ f.name }}</p>
                <p class="text-xs" :class="f.effective ? 'text-success-600' : 'text-ink-500'">{{ f.effective ? 'Ligada' : 'Desligada' }}<template v-if="saved[f.key] !== 'inherit'"> · ajuste próprio</template></p>
            </div>
            <div class="w-32 shrink-0"><UiSelect v-model="values[f.key]" size="sm" :aria-label="f.name" :options="OPTIONS" /></div>
        </li>
    </ul>
    <div class="mt-4 flex flex-col-reverse gap-2 sm:flex-row sm:items-center sm:justify-end sm:gap-3">
        <span v-if="dirty" class="text-sm text-ink-700">Há alterações não salvas.</span>
        <UiButton variant="primary" class="max-sm:w-full" :disabled="!dirty" @click="emit('save', { ...values })">Salvar funcionalidades</UiButton>
    </div>
</template>
