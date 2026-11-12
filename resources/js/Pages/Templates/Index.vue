<script setup lang="ts">
import UiDataTable from '@/Components/ui/UiDataTable.vue';
import UiFilterBar from '@/Components/ui/UiFilterBar.vue';
import UiPageHeader from '@/Components/ui/UiPageHeader.vue';
import { ref, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { MoreVertical, LayoutTemplate } from '@lucide/vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import UiSearchInput from '@/Components/ui/UiSearchInput.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiDropdown from '@/Components/ui/UiDropdown.vue';
import UiEmptyState from '@/Components/ui/UiEmptyState.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiAvatar from '@/Components/ui/UiAvatar.vue';
import { formatDate } from '@/lib/format';
import type { Paginated } from '@/types';

interface Tpl { id: string; name: string; description: string | null; owner: string | null; owner_id: number | null; owner_avatar_url: string | null; roles: string[]; documents: number; uses: number; created_at: string; updated_at: string; deleted: boolean }
const props = defineProps<{ templates: Paginated<Tpl>; filters: { view: string; q: string; sort: string; dir: string } }>();
const q = ref(props.filters.q);
const apply = (p: Record<string, unknown>) => router.get(route('templates.index'), { ...props.filters, ...p } as Record<string, any>, { preserveState: true, replace: true });
let t: ReturnType<typeof setTimeout> | undefined;
watch(q, (v) => {
    clearTimeout(t);
    t = setTimeout(() => apply({ q: v, page: 1 }), 350);
});
const views = [
    { key: 'all', label: 'Todos os modelos' },
    { key: 'mine', label: 'Meus modelos' },
    { key: 'deleted', label: 'Eliminados' },
];
const menu = (tpl: Tpl) =>
    tpl.deleted
        ? [{ label: 'Restaurar', action: () => router.post(route('templates.restore', tpl.id)) }]
        : [
              { label: 'Editar', action: () => router.visit(route('envelopes.prepare', tpl.id)) },
              { label: 'Copiar', action: () => router.post(route('templates.duplicate', tpl.id)) },
              { label: 'Eliminar', action: () => router.delete(route('templates.destroy', tpl.id)), danger: true },
          ];
</script>

<template>
    <Head title="Modelos" />
    <AppLayout>
        <div class="flex min-h-[calc(100vh-112px)]">
            <section class="min-w-0 flex-1 px-4 py-6 sm:px-8 lg:px-12 lg:py-8">
                <UiPageHeader :title="views.find((v) => v.key === filters.view)?.label ?? 'Modelos'">
                    <UiButton variant="primary" @click="router.post(route('templates.store'))">Criar modelo</UiButton>
                </UiPageHeader>
                <UiFilterBar class="mt-6"><UiSearchInput v-model="q" class="w-full sm:w-72" placeholder="Pesquisar modelos" /></UiFilterBar>
                <UiDataTable :meta="templates.meta" @page="(n) => apply({ page: n })">
                <table v-if="templates.data.length" class="ods-table">
                    <thead><tr><th>Nome</th><th class="hidden md:table-cell">Funções</th><th class="hidden lg:table-cell">Proprietário</th><th class="hidden lg:table-cell">Usos</th><th class="hidden md:table-cell">Última alteração</th><th class="sm:w-40"><span class="sr-only">Ações</span></th></tr></thead>
                    <tbody>
                        <tr v-for="tpl in templates.data" :key="tpl.id">
                            <td>
                                <p class="text-base">{{ tpl.name }}</p>
                                <p v-if="tpl.description" class="text-xs text-ink-700">{{ tpl.description }}</p>
                                <div v-if="tpl.roles.length" class="mt-1.5 flex flex-wrap gap-1 md:hidden"><UiBadge v-for="r in tpl.roles" :key="r">{{ r }}</UiBadge></div>
                            </td>
                            <td class="hidden md:table-cell"><div class="flex flex-wrap gap-1"><UiBadge v-for="r in tpl.roles" :key="r">{{ r }}</UiBadge></div></td>
                            <td class="hidden lg:table-cell">
                                <span v-if="tpl.owner" class="flex items-center gap-3"><UiAvatar :name="tpl.owner" :src="tpl.owner_avatar_url" :color-index="tpl.owner_id ?? 0" size="md" />{{ tpl.owner }}</span>
                            </td>
                            <td class="hidden lg:table-cell">{{ tpl.uses }}</td>
                            <td class="hidden md:table-cell">{{ formatDate(tpl.updated_at) }}</td>
                            <td>
                                <div class="flex justify-end gap-2">
                                    <UiButton v-if="!tpl.deleted" variant="secondary" :disabled="!tpl.documents" @click="router.post(route('templates.use', tpl.id))">Utilizar</UiButton>
                                    <UiDropdown :items="menu(tpl)"><button type="button" class="rounded-sm p-2 hover:bg-ink-050" :aria-label="`Mais ações - ${tpl.name}`"><MoreVertical :size="20" /></button></UiDropdown>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
                <UiEmptyState v-else title="Nenhum modelo" description="Modelos guardam documentos, funções e as formas de envio e de autenticação para reutilizar em novos envios.">
                    <template #icon><LayoutTemplate :size="26" /></template>
                    <UiButton variant="primary" @click="router.post(route('templates.store'))">Criar modelo</UiButton>
                </UiEmptyState>
                </UiDataTable>
            </section>
        </div>
    </AppLayout>
</template>
