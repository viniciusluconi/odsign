<script setup lang="ts">
import { onBeforeUnmount, ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { ChevronRight, LayoutTemplate, Send } from '@/icons';
import AppLayout from '@/Layouts/AppLayout.vue';
import UiPageHeader from '@/Components/ui/UiPageHeader.vue';
import UiDataTable from '@/Components/ui/UiDataTable.vue';
import UiEmptyState from '@/Components/ui/UiEmptyState.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiAvatar from '@/Components/ui/UiAvatar.vue';
import UiModal from '@/Components/ui/UiModal.vue';
import UiSearchInput from '@/Components/ui/UiSearchInput.vue';
import UiDateCell from '@/Components/ui/UiDateCell.vue';
import UiSearchError from '@/Components/ui/UiSearchError.vue';
import UiSpinner from '@/Components/ui/UiSpinner.vue';
import BatchStatus from '@/Components/Batches/BatchStatus.vue';
import PlanLock from '@/Components/Plans/PlanLock.vue';
import { useFeature } from '@/composables/useFeature';
import { formatDate } from '@/lib/format';
import { http } from '@/lib/http';
import type { Paginated } from '@/types';
import type { BatchRow } from '@/Components/Batches/types';

/** Novo envio em massa: a janela pede os modelos com documento ao abrir, e a cada pesquisa, e segue para o envio do escolhido. */
defineProps<{ batches: Paginated<BatchRow>; canCreate: boolean }>();
// Sem o envio em massa no plano, os envios já feitos seguem aqui (acompanhar, cancelar e anular); só o novo pede o plano.
const { has } = useFeature();

const choosing = ref(false);
const q = ref('');
const found = ref<{ items: { id: string; name: string }[]; more: boolean } | null>(null);
const failed = ref(false);
/** Mais modelos do que cabem à vista: com eles, a janela tem a pesquisa. */
const searchable = ref(false);
let ticket = 0;
let typing: ReturnType<typeof setTimeout> | undefined;
async function load() {
    const mine = ++ticket;
    failed.value = false;
    try {
        const res = await http<{ items: { id: string; name: string }[]; more: boolean }>(route('batches.templates', { q: q.value.trim() }));
        if (mine !== ticket) return;
        found.value = res;
        if (!q.value.trim()) searchable.value = res.items.length > 6;
    } catch {
        if (mine === ticket) failed.value = true;
    }
}
function choose() {
    q.value = '';
    found.value = null;
    choosing.value = true;
    void load();
}
watch(q, () => {
    clearTimeout(typing);
    if (choosing.value) typing = setTimeout(load, 250);
});
onBeforeUnmount(() => clearTimeout(typing));
</script>

<template>
    <Head title="Envios em massa" />
    <AppLayout>
        <section class="ods-page">
            <UiPageHeader title="Envios em massa" :description="batches.data.length ? 'Um modelo enviado para muitas pessoas a partir de uma planilha: cada linha vira um envelope.' : undefined">
                <UiButton v-if="canCreate" variant="primary" @click="choose">Novo envio em massa</UiButton>
                <PlanLock v-else-if="!has('bulk_send')" feature="bulk_send" label="Envios em massa" />
            </UiPageHeader>
            <UiDataTable :meta="batches.data.length || batches.meta.current_page > 1 ? batches.meta : null" @page="(n) => router.get(route('batches.index'), { page: n }, { preserveState: true })">
                <table v-if="batches.data.length" class="ods-table">
                    <thead>
                        <tr><th class="max-md:pr-6 max-sm:pr-4">Envio</th><th class="hidden md:table-cell">Situação</th><th class="hidden lg:table-cell">Quem enviou</th><th class="hidden md:table-cell">Enviados</th><th class="hidden md:table-cell">Data</th></tr>
                    </thead>
                    <tbody>
                        <tr v-for="b in batches.data" :key="b.id">
                            <td class="w-full max-w-0 max-md:pr-6 max-sm:pr-4">
                                <Link :href="route('batches.show', b.id)" class="ods-row-link block truncate text-sm font-medium" v-tooltip.truncated="b.name">{{ b.name }}</Link>
                                <p class="mt-1 flex flex-wrap items-center gap-2 text-xs text-on-surface-variant md:hidden">
                                    <BatchStatus :batch="b" /><span>{{ b.sent }} de {{ b.total }}</span><span>{{ formatDate(b.created_at) }}</span>
                                </p>
                            </td>
                            <td class="hidden whitespace-nowrap md:table-cell"><BatchStatus :batch="b" /></td>
                            <td class="hidden max-w-44 lg:table-cell xl:max-w-56">
                                <span v-if="b.user" class="flex items-center gap-3"><UiAvatar :name="b.user" :src="b.user_avatar_url" :color-index="b.user_id ?? 0" size="md" /><span v-tooltip.truncated="b.user" class="truncate">{{ b.user }}</span></span>
                            </td>
                            <td class="hidden whitespace-nowrap md:table-cell">{{ b.sent }} de {{ b.total }}<span v-if="b.failed" class="block text-xs text-danger-600">{{ b.failed }} com erro</span></td>
                            <td class="hidden whitespace-nowrap md:table-cell"><UiDateCell :value="b.created_at" /></td>
                        </tr>
                    </tbody>
                </table>
                <UiEmptyState v-else title="Nenhum envio em massa" description="Envie um modelo para muitas pessoas de uma vez, a partir de uma planilha: cada linha vira um envelope.">
                    <template #icon><Send :size="48" /></template>
                    <UiButton v-if="canCreate" variant="primary" @click="choose">Novo envio em massa</UiButton>
                </UiEmptyState>
            </UiDataTable>
        </section>

        <!-- Escolher o modelo: um clique segue para o envio em massa dele (planilha, conferência e envio). -->
        <UiModal v-model:open="choosing" title="Novo envio em massa" size="sm">
            <p v-if="!found && !failed" class="py-6 text-center"><UiSpinner label="Carregando os modelos" /></p>
            <template v-else-if="failed || searchable || found?.items.length">
                <p class="text-sm text-on-surface-variant">Escolha o modelo. Cada linha da planilha vira um envelope com os documentos e as funções dele.</p>
                <UiSearchInput v-if="searchable" v-model="q" class="mt-4 w-full" placeholder="Pesquisar modelos" />
                <UiSearchError v-if="failed" class="-mx-4 mt-3" @retry="load" />
                <div v-else-if="found" class="ods-list--bleed mt-3">
                    <Link
                        v-for="t in found.items"
                        :key="t.id"
                        :href="route('batches.create', t.id)"
                        class="ods-list-item"
                        @click="choosing = false"
                    >
                        <LayoutTemplate :size="20" aria-hidden="true" />
                        <span class="ods-list-text">{{ t.name }}</span>
                        <ChevronRight :size="20" aria-hidden="true" />
                    </Link>
                    <p v-if="!found.items.length" class="px-6 py-2 text-sm text-on-surface-variant">Nenhum modelo encontrado.</p>
                    <p v-else-if="found.more" class="px-6 py-2 text-xs text-on-surface-variant">Há mais modelos: pesquise pelo nome.</p>
                </div>
            </template>
            <template v-else>
                <p class="text-sm text-on-surface-variant">Nenhum modelo com documento para enviar. Crie um modelo, adicione os documentos e volte aqui.</p>
                <UiButton class="mt-4" variant="secondary" :href="route('templates.index')">Abrir Modelos</UiButton>
            </template>
        </UiModal>
    </AppLayout>
</template>
