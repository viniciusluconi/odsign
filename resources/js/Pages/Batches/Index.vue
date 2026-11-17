<script setup lang="ts">
import { computed, ref } from 'vue';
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
import BatchStatus from '@/Components/Batches/BatchStatus.vue';
import { formatDate } from '@/lib/format';
import type { Paginated } from '@/types';
import type { BatchRow } from '@/Components/Batches/types';

/** `templates`: os modelos da conta com documento, para o Novo envio em massa (a janela escolhe e segue para o envio dele). */
const props = defineProps<{ batches: Paginated<BatchRow>; templates: { id: string; name: string }[] }>();
const time = (iso: string | null) => formatDate(iso).split('| ')[1] ?? '';

const choosing = ref(false);
const q = ref('');
function choose() {
    q.value = '';
    choosing.value = true;
}
const shown = computed(() => {
    const s = q.value.trim().toLocaleLowerCase('pt-BR');
    return s ? props.templates.filter((t) => t.name.toLocaleLowerCase('pt-BR').includes(s)) : props.templates;
});
</script>

<template>
    <Head title="Envios em massa" />
    <AppLayout>
        <section class="px-4 py-6 sm:px-8 lg:px-12 lg:py-8">
            <UiPageHeader title="Envios em massa">
                <UiButton variant="primary" @click="choose">Novo envio em massa</UiButton>
            </UiPageHeader>
            <p v-if="batches.data.length" class="mt-2 max-w-3xl text-sm text-ink-700">Um modelo enviado para muitas pessoas a partir de uma planilha: cada linha vira um envelope.</p>
            <UiDataTable class="mt-6" :meta="batches.data.length || batches.meta.current_page > 1 ? batches.meta : null" @page="(n) => router.get(route('batches.index'), { page: n }, { preserveState: true })">
                <table v-if="batches.data.length" class="ods-table">
                    <thead>
                        <tr><th>Envio</th><th class="hidden md:table-cell">Situação</th><th class="hidden lg:table-cell">Quem enviou</th><th class="hidden md:table-cell">Enviados</th><th class="hidden md:table-cell">Data</th></tr>
                    </thead>
                    <tbody>
                        <tr v-for="b in batches.data" :key="b.id">
                            <td class="w-full max-w-0 md:w-auto md:max-w-none">
                                <Link :href="route('batches.show', b.id)" class="block truncate text-base hover:underline" v-tooltip.truncated="b.name">{{ b.name }}</Link>
                                <p class="mt-1 flex flex-wrap items-center gap-2 text-xs text-ink-700 md:hidden">
                                    <BatchStatus :batch="b" /><span class="tabular-nums">{{ b.sent }} de {{ b.total }}</span><span>{{ formatDate(b.created_at) }}</span>
                                </p>
                            </td>
                            <td class="hidden md:table-cell"><BatchStatus :batch="b" /></td>
                            <td class="hidden lg:table-cell">
                                <span v-if="b.user" class="flex items-center gap-3 whitespace-nowrap"><UiAvatar :name="b.user" :src="b.user_avatar_url" :color-index="b.user_id ?? 0" size="md" />{{ b.user }}</span>
                            </td>
                            <td class="hidden whitespace-nowrap md:table-cell tabular-nums">{{ b.sent }} de {{ b.total }}<span v-if="b.failed" class="block text-xs text-danger-600">{{ b.failed }} com erro</span></td>
                            <td class="hidden whitespace-nowrap md:table-cell">{{ formatDate(b.created_at, false) }}<br /><span class="text-xs text-ink-700">{{ time(b.created_at) }}</span></td>
                        </tr>
                    </tbody>
                </table>
                <UiEmptyState v-else title="Nenhum envio em massa" description="Envie um modelo para muitas pessoas de uma vez, a partir de uma planilha: cada linha vira um envelope.">
                    <template #icon><Send :size="28" /></template>
                    <UiButton variant="primary" @click="choose">Novo envio em massa</UiButton>
                </UiEmptyState>
            </UiDataTable>
        </section>

        <!-- Escolher o modelo: um clique segue para o envio em massa dele (planilha, conferência e envio). -->
        <UiModal v-model:open="choosing" title="Novo envio em massa" size="sm">
            <template v-if="templates.length">
                <p class="text-sm text-ink-700">Escolha o modelo. Cada linha da planilha vira um envelope com os documentos e as funções dele.</p>
                <UiSearchInput v-if="templates.length > 6" v-model="q" class="mt-4 w-full" placeholder="Pesquisar modelos" />
                <div class="mt-3 space-y-1">
                    <Link
                        v-for="t in shown"
                        :key="t.id"
                        :href="route('batches.create', t.id)"
                        class="flex w-full items-center gap-3 rounded-sm px-3 py-2.5 text-left hover:bg-ink-050"
                        @click="choosing = false"
                    >
                        <LayoutTemplate :size="20" class="shrink-0 text-ink-500" aria-hidden="true" />
                        <span class="min-w-0 flex-1 truncate">{{ t.name }}</span>
                        <ChevronRight :size="16" class="shrink-0 text-ink-500" aria-hidden="true" />
                    </Link>
                    <p v-if="!shown.length" class="px-3 py-2.5 text-sm text-ink-700">Nenhum modelo encontrado.</p>
                </div>
            </template>
            <template v-else>
                <p class="text-sm text-ink-700">Nenhum modelo com documento para enviar. Crie um modelo, adicione os documentos e volte aqui.</p>
                <UiButton class="mt-4" variant="secondary" :href="route('templates.index')">Abrir Modelos</UiButton>
            </template>
        </UiModal>
    </AppLayout>
</template>
