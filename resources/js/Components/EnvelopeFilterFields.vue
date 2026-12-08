<script setup lang="ts">
import { computed } from 'vue';
import EnvelopePeriodFilter, { type EnvelopePeriod } from './EnvelopePeriodFilter.vue';
import UiFilterMenu from './ui/UiFilterMenu.vue';
import UiSearchInput from './ui/UiSearchInput.vue';

export interface EnvelopeCriteria { q: string; period: EnvelopePeriod; status: string[]; sender: string; category: string }
const props = defineProps<{ advanced?: boolean; senderDefault: string; showSender: boolean; categories?: string[]; periodError?: string }>();
const draft = defineModel<EnvelopeCriteria>({ required: true });
const statusOptions = [
    { value: 'inprogress', label: 'Em curso' }, { value: 'completed', label: 'Concluído' }, { value: 'declined', label: 'Recusado' },
    { value: 'voided', label: 'Anulado' }, { value: 'expired', label: 'Expirado' }, { value: 'created', label: 'Rascunho' },
];
const categoryOptions = computed(() => [{ value: '', label: 'Todas' }, ...(props.categories ?? []).map((c) => ({ value: c, label: c }))]);
</script>

<template>
    <UiSearchInput v-model="draft.q" caption="Pesquisa" placeholder="Pesquisar envelopes" />
    <EnvelopePeriodFilter v-model="draft.period" :fallback="draft.q.trim() ? 'all' : '6m'" :error="periodError" />
    <UiFilterMenu label="Situação" multiple placeholder="Todas" :model-value="draft.status" :options="statusOptions"
        @update:model-value="draft.status = Array.isArray($event) ? $event.map(String) : []" />
    <UiFilterMenu v-if="advanced && showSender" label="Remetente" :default-value="senderDefault" :model-value="draft.sender || senderDefault"
        :options="[{ value: 'me', label: 'Enviados por mim' }, { value: 'all', label: 'Todos os remetentes' }]" @update:model-value="draft.sender = String($event || '')" />
    <UiFilterMenu v-if="advanced && categories?.length" label="Categoria" :model-value="draft.category" :options="categoryOptions" @update:model-value="draft.category = String($event || '')" />
</template>
