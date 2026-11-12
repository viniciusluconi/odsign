<script setup lang="ts">
import UiDataTable from '@/Components/ui/UiDataTable.vue';
import UiFilterBar from '@/Components/ui/UiFilterBar.vue';
import UiFilterMenu from '@/Components/ui/UiFilterMenu.vue';
import UiPageHeader from '@/Components/ui/UiPageHeader.vue';
import UiSortHeader from '@/Components/ui/UiSortHeader.vue';
import { computed, ref, watch } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { MoreVertical } from '@lucide/vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import UiSearchInput from '@/Components/ui/UiSearchInput.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiDrawer from '@/Components/ui/UiDrawer.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiCheckbox from '@/Components/ui/UiCheckbox.vue';
import UiDropdown from '@/Components/ui/UiDropdown.vue';
import UiEmptyState from '@/Components/ui/UiEmptyState.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import type { Paginated } from '@/types';

interface Contact { id: number; name: string; email: string; company: string | null; shared: boolean; deleted_at: string | null; can_edit: boolean }
const props = defineProps<{ contacts: Paginated<Contact>; filters: { q: string; view: string; sort: string; dir: 'asc' | 'desc' }; isAdmin: boolean }>();
const q = ref(props.filters.q);
const drawer = ref(false);
const editing = ref<Contact | null>(null);
const form = useForm({ name: '', email: '', company: '', shared: false });
const apply = (p: Record<string, unknown>) => router.get(route('contacts.index'), { ...props.filters, ...p } as Record<string, any>, { preserveState: true, replace: true });
let t: ReturnType<typeof setTimeout> | undefined;
watch(q, (v) => {
    clearTimeout(t);
    t = setTimeout(() => apply({ q: v }), 350);
});
// ---------------------------------------------------------------- ordenação (A–Z / Z–A) e seleção em lote
function sortBy(col: string) {
    apply({ sort: col, dir: props.filters.sort === col && props.filters.dir === 'asc' ? 'desc' : 'asc', page: 1 });
}
const dirOf = (col: string) => (props.filters.sort === col ? props.filters.dir : null);
const selectable = computed(() => props.contacts.data.filter((c) => c.can_edit).map((c) => c.id));
const selected = ref<number[]>([]);
watch(
    () => props.contacts.data,
    () => (selected.value = selected.value.filter((id) => selectable.value.includes(id))),
);
const allChecked = computed({
    get: () => !!selectable.value.length && selectable.value.every((id) => selected.value.includes(id)),
    set: (v: boolean) => (selected.value = v ? [...selectable.value] : []),
});
const someChecked = computed(() => !!selected.value.length && !allChecked.value);
const bulking = ref(false);
function bulk(action: 'delete' | 'restore' | 'share' | 'unshare') {
    router.post(route('contacts.bulk'), { action, ids: selected.value }, {
        preserveScroll: true,
        onStart: () => (bulking.value = true),
        onSuccess: () => (selected.value = []),
        onFinish: () => (bulking.value = false),
    });
}
function open(c?: Contact) {
    editing.value = c ?? null;
    form.defaults({ name: c?.name ?? '', email: c?.email ?? '', company: c?.company ?? '', shared: c?.shared ?? false });
    form.reset();
    form.clearErrors();
    drawer.value = true;
}
function submit() {
    const opts = { onSuccess: () => (drawer.value = false), preserveScroll: true };
    if (editing.value) form.put(route('contacts.update', editing.value.id), opts);
    else form.post(route('contacts.store'), opts);
}
</script>

<template>
    <Head title="Contatos" />
    <AppLayout>
        <div class="px-4 py-6 sm:px-8 lg:px-12 lg:py-8">
            <UiPageHeader title="Contatos">
                <UiButton variant="primary" @click="open()">Adicionar contato</UiButton>
            </UiPageHeader>
            <UiFilterBar class="mt-6">
                <UiSearchInput v-model="q" class="w-full sm:w-72" placeholder="Pesquisar contatos" />
                <UiFilterMenu label="Exibir" :model-value="filters.view === 'deleted' ? 'deleted' : 'all'" :options="[{ value: 'all', label: 'Ativos' }, { value: 'deleted', label: 'Eliminados' }]" @update:model-value="(v) => apply({ view: v })" />
            </UiFilterBar>
            <div v-if="selected.length" class="mt-4 flex flex-wrap items-center gap-3 rounded-sm bg-accent-100 px-4 py-2 text-sm">
                <span class="font-semibold">{{ selected.length }} selecionado(s)</span>
                <UiButton v-if="filters.view === 'deleted'" size="sm" variant="secondary" :disabled="bulking" @click="bulk('restore')">Restaurar</UiButton>
                <template v-else>
                    <UiButton size="sm" variant="secondary" :disabled="bulking" @click="bulk('share')">Compartilhar com a conta</UiButton>
                    <UiButton size="sm" variant="secondary" :disabled="bulking" @click="bulk('unshare')">Tornar pessoal</UiButton>
                    <UiButton size="sm" variant="secondary" :disabled="bulking" @click="bulk('delete')">Eliminar</UiButton>
                </template>
                <button type="button" class="ml-auto text-accent-600 hover:underline" @click="selected = []">Limpar seleção</button>
            </div>
            <UiDataTable :meta="contacts.meta" @page="(n) => apply({ page: n })">
            <table v-if="contacts.data.length" class="ods-table">
                <thead>
                    <tr>
                        <th class="w-10"><UiCheckbox v-model="allChecked" :indeterminate="someChecked" :disabled="!selectable.length" aria-label="Selecionar todos" /></th>
                        <UiSortHeader label="Nome" :direction="dirOf('name')" @sort="sortBy('name')" />
                        <UiSortHeader label="E-mail" class="hidden md:table-cell" :direction="dirOf('email')" @sort="sortBy('email')" />
                        <UiSortHeader label="Empresa" class="hidden lg:table-cell" :direction="dirOf('company')" @sort="sortBy('company')" />
                        <UiSortHeader label="Tipo" class="hidden sm:table-cell" :direction="dirOf('shared')" @sort="sortBy('shared')" />
                        <th class="w-12"><span class="sr-only">Ações</span></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="c in contacts.data" :key="c.id" :class="{ 'bg-accent-100/40': selected.includes(c.id) }">
                        <td>
                            <input v-if="c.can_edit" v-model="selected" type="checkbox" :value="c.id" class="h-4 w-4 accent-accent-600" :aria-label="`Selecionar ${c.name}`" />
                            <span v-else class="sr-only">Contato de outra pessoa</span>
                        </td>
                        <td class="max-w-0 md:max-w-none">
                            <span class="block truncate">{{ c.name }}</span>
                            <!-- Celular: e-mail e tipo abaixo do nome (as colunas ficam escondidas). -->
                            <span class="block truncate text-xs text-ink-700 md:hidden">{{ c.email }}</span>
                            <UiBadge class="mt-1 sm:hidden" :tone="c.shared ? 'info' : 'neutral'">{{ c.shared ? 'Compartilhado' : 'Pessoal' }}</UiBadge>
                        </td>
                        <td class="hidden md:table-cell">{{ c.email }}</td>
                        <td class="hidden lg:table-cell">{{ c.company ?? '—' }}</td>
                        <td class="hidden sm:table-cell"><UiBadge :tone="c.shared ? 'info' : 'neutral'">{{ c.shared ? 'Compartilhado' : 'Pessoal' }}</UiBadge></td>
                        <td>
                            <UiDropdown
                                v-if="c.can_edit"
                                :items="c.deleted_at ? [{ label: 'Restaurar', action: () => router.post(route('contacts.restore', c.id)) }] : [{ label: 'Editar', action: () => open(c) }, { label: 'Eliminar', danger: true, action: () => router.delete(route('contacts.destroy', c.id), { preserveScroll: true }) }]"
                            >
                                <button type="button" class="rounded-sm p-2 hover:bg-ink-050" :aria-label="`Ações para ${c.name}`"><MoreVertical :size="20" /></button>
                            </UiDropdown>
                        </td>
                    </tr>
                </tbody>
            </table>
            <UiEmptyState v-else title="Nenhum contato" description="Contatos agilizam o preenchimento de destinatários." />
            </UiDataTable>
        </div>
        <UiDrawer v-model:open="drawer" :title="editing ? 'Editar contato' : 'Adicionar contato'">
            <form id="contact-form" class="space-y-4" @submit.prevent="submit">
                <UiInput v-model="form.name" label="Nome" required :error="form.errors.name" />
                <UiInput v-model="form.email" label="E-mail" type="email" required :error="form.errors.email" />
                <UiInput v-model="form.company" label="Empresa" :error="form.errors.company" />
                <UiCheckbox v-model="form.shared" label="Compartilhar com a conta" description="Todos os usuários da conta poderão usar este contato." />
            </form>
            <template #footer>
                <UiButton variant="ghost" @click="drawer = false">Cancelar</UiButton>
                <UiButton variant="primary" type="submit" form="contact-form" :loading="form.processing">Salvar</UiButton>
            </template>
        </UiDrawer>
    </AppLayout>
</template>
