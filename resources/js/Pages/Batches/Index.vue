<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Send } from '@/icons';
import AppLayout from '@/Layouts/AppLayout.vue';
import UiPageHeader from '@/Components/ui/UiPageHeader.vue';
import UiDataTable from '@/Components/ui/UiDataTable.vue';
import UiEmptyState from '@/Components/ui/UiEmptyState.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiAvatar from '@/Components/ui/UiAvatar.vue';
import BatchStatus from '@/Components/Batches/BatchStatus.vue';
import { formatDate } from '@/lib/format';
import type { Paginated } from '@/types';
import type { BatchRow } from '@/Components/Batches/types';

defineProps<{ batches: Paginated<BatchRow> }>();
const time = (iso: string | null) => formatDate(iso).split('| ')[1] ?? '';
</script>

<template>
    <Head title="Envios em massa" />
    <AppLayout>
        <section class="px-4 py-6 sm:px-8 lg:px-12 lg:py-8">
            <!-- Sem envios, o estado vazio explica e tem o botão (o cabeçalho fica só com o título, sem repetir). -->
            <UiPageHeader title="Envios em massa">
                <UiButton v-if="batches.data.length" variant="secondary" :href="route('templates.index')">Escolher um modelo</UiButton>
            </UiPageHeader>
            <p v-if="batches.data.length" class="mt-2 max-w-3xl text-sm text-ink-700">Um modelo enviado para muitas pessoas a partir de uma planilha: cada linha vira um envelope. Para começar, abra Modelos e escolha Enviar em massa no menu do modelo.</p>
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
                <UiEmptyState v-else title="Nenhum envio em massa" description="Envie um modelo para muitas pessoas de uma vez, a partir de uma planilha: cada linha vira um envelope. Escolha o modelo e, no menu dele, Enviar em massa.">
                    <template #icon><Send :size="28" /></template>
                    <UiButton variant="primary" :href="route('templates.index')">Escolher um modelo</UiButton>
                </UiEmptyState>
            </UiDataTable>
        </section>
    </AppLayout>
</template>
