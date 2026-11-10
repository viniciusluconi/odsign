<script setup lang="ts">
import { ref, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { Search, MoreVertical, LayoutTemplate } from '@lucide/vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiDropdown from '@/Components/ui/UiDropdown.vue';
import UiPagination from '@/Components/ui/UiPagination.vue';
import UiEmptyState from '@/Components/ui/UiEmptyState.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import { formatDate } from '@/lib/format';
import type { Paginated } from '@/types';

interface Tpl { id: string; name: string; description: string | null; owner: string | null; roles: string[]; documents: number; uses: number; created_at: string; updated_at: string; deleted: boolean }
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
            <aside class="w-[280px] shrink-0 border-r border-ink-100 bg-white py-5">
                <div class="px-5 pb-4"><UiButton variant="primary" block @click="router.post(route('templates.store'))">Criar modelo</UiButton></div>
                <button
                    v-for="v in views"
                    :key="v.key"
                    type="button"
                    class="flex w-full border-l-4 py-[11px] pl-5 text-left text-sm"
                    :class="filters.view === v.key ? 'border-brand-900 bg-ink-050 font-semibold' : 'border-transparent hover:bg-ink-050'"
                    @click="apply({ view: v.key, page: 1 })"
                    >{{ v.label }}</button
                >
            </aside>
            <section class="min-w-0 flex-1 px-12 py-8">
                <h1 class="text-[32px] leading-10 font-normal">{{ views.find((v) => v.key === filters.view)?.label }}</h1>
                <label class="relative mt-6 block w-80">
                    <Search :size="18" class="absolute top-1/2 left-3 -translate-y-1/2 text-ink-700" />
                    <input v-model="q" type="search" placeholder="Pesquisar modelos" aria-label="Pesquisar modelos" class="h-10 w-full rounded-sm border border-ink-500 pr-3 pl-10" />
                </label>
                <table v-if="templates.data.length" class="ods-table mt-4">
                    <thead><tr><th>Nome</th><th>Funções</th><th>Proprietário</th><th>Usos</th><th>Última alteração</th><th class="w-40"></th></tr></thead>
                    <tbody>
                        <tr v-for="tpl in templates.data" :key="tpl.id">
                            <td><p class="text-base">{{ tpl.name }}</p><p v-if="tpl.description" class="text-xs text-ink-700">{{ tpl.description }}</p></td>
                            <td><div class="flex flex-wrap gap-1"><UiBadge v-for="r in tpl.roles" :key="r">{{ r }}</UiBadge></div></td>
                            <td>{{ tpl.owner }}</td>
                            <td>{{ tpl.uses }}</td>
                            <td>{{ formatDate(tpl.updated_at) }}</td>
                            <td>
                                <div class="flex justify-end gap-2">
                                    <UiButton v-if="!tpl.deleted" variant="secondary" :disabled="!tpl.documents" @click="router.post(route('templates.use', tpl.id))">Utilizar</UiButton>
                                    <UiDropdown :items="menu(tpl)"><button type="button" class="rounded-sm p-2 hover:bg-ink-050" :aria-label="`Mais ações - ${tpl.name}`"><MoreVertical :size="20" /></button></UiDropdown>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
                <UiEmptyState v-else title="Nenhum modelo" description="Modelos guardam documentos, funções e campos para reutilizar em novos envios.">
                    <template #icon><LayoutTemplate :size="26" /></template>
                    <UiButton variant="primary" @click="router.post(route('templates.store'))">Criar modelo</UiButton>
                </UiEmptyState>
                <UiPagination :meta="templates.meta" @page="(n) => apply({ page: n })" />
            </section>
        </div>
    </AppLayout>
</template>
