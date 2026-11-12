<script setup lang="ts">
import { reactive } from 'vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiSelect from '@/Components/ui/UiSelect.vue';
import type { FeatureRow } from './types';

/** Grade Herdar / Ligar / Desligar para as funcionalidades do app. */
const props = defineProps<{ features: FeatureRow[]; hint: string }>();
const emit = defineEmits<{ save: [values: Record<string, 'inherit' | 'on' | 'off'>] }>();
const values = reactive<Record<string, 'inherit' | 'on' | 'off'>>(Object.fromEntries(props.features.map((f) => [f.key, f.override === null ? 'inherit' : f.override ? 'on' : 'off'])));
</script>

<template>
    <p class="mb-4 text-sm text-ink-700">{{ hint }}</p>
    <div class="grid grid-cols-1 gap-3 md:grid-cols-2">
        <div v-for="f in features" :key="f.key" class="flex items-center justify-between gap-3 rounded-sm border border-ink-100 px-3 py-2" :class="{ 'border-accent-600/40 bg-accent-100/30': values[f.key] !== 'inherit' }">
            <span class="text-sm">{{ f.name }} <UiBadge :tone="f.effective ? 'success' : 'neutral'">{{ f.effective ? 'ligada' : 'desligada' }}</UiBadge></span>
            <UiSelect v-model="values[f.key]" class="w-32 shrink-0" size="sm" :aria-label="f.name" :options="[{ value: 'inherit', label: 'Herdar' }, { value: 'on', label: 'Ligar' }, { value: 'off', label: 'Desligar' }]" />
        </div>
    </div>
    <UiButton class="mt-4" variant="primary" @click="emit('save', { ...values })">Salvar funcionalidades</UiButton>
</template>
