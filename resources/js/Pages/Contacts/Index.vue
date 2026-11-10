<script setup lang="ts">
import { ref, watch } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { Search, MoreVertical } from '@lucide/vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiDrawer from '@/Components/ui/UiDrawer.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiCheckbox from '@/Components/ui/UiCheckbox.vue';
import UiDropdown from '@/Components/ui/UiDropdown.vue';
import UiPagination from '@/Components/ui/UiPagination.vue';
import UiEmptyState from '@/Components/ui/UiEmptyState.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import type { Paginated } from '@/types';

interface Contact { id: number; name: string; email: string; company: string | null; shared: boolean; deleted_at: string | null }
const props = defineProps<{ contacts: Paginated<Contact>; filters: { q: string; view: string } }>();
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
        <div class="mx-auto max-w-6xl px-8 py-8">
            <div class="flex items-center justify-between">
                <h1 class="text-[32px] leading-10 font-normal">Contatos</h1>
                <UiButton variant="primary" @click="open()">Adicionar contato</UiButton>
            </div>
            <div class="mt-6 flex items-center gap-4">
                <label class="relative w-80">
                    <Search :size="18" class="absolute top-1/2 left-3 -translate-y-1/2 text-ink-700" />
                    <input v-model="q" type="search" placeholder="Pesquisar contatos" aria-label="Pesquisar contatos" class="h-10 w-full rounded-sm border border-ink-500 pr-3 pl-10" />
                </label>
                <button type="button" class="text-sm text-info-600 hover:underline" @click="apply({ view: filters.view === 'deleted' ? 'all' : 'deleted' })">{{ filters.view === 'deleted' ? 'Ver ativos' : 'Ver eliminados' }}</button>
            </div>
            <table v-if="contacts.data.length" class="ods-table mt-4">
                <thead><tr><th>Nome</th><th>E-mail</th><th>Empresa</th><th>Tipo</th><th class="w-12"></th></tr></thead>
                <tbody>
                    <tr v-for="c in contacts.data" :key="c.id">
                        <td>{{ c.name }}</td>
                        <td>{{ c.email }}</td>
                        <td>{{ c.company ?? '—' }}</td>
                        <td><UiBadge :tone="c.shared ? 'info' : 'neutral'">{{ c.shared ? 'Compartilhado' : 'Pessoal' }}</UiBadge></td>
                        <td>
                            <UiDropdown
                                :items="c.deleted_at ? [{ label: 'Restaurar', action: () => router.post(route('contacts.restore', c.id)) }] : [{ label: 'Editar', action: () => open(c) }, { label: 'Eliminar', danger: true, action: () => router.delete(route('contacts.destroy', c.id), { preserveScroll: true }) }]"
                            >
                                <button type="button" class="rounded-sm p-2 hover:bg-ink-050" :aria-label="`Ações para ${c.name}`"><MoreVertical :size="20" /></button>
                            </UiDropdown>
                        </td>
                    </tr>
                </tbody>
            </table>
            <UiEmptyState v-else title="Nenhum contato" description="Contatos agilizam o preenchimento de destinatários." />
            <UiPagination :meta="contacts.meta" @page="(n) => apply({ page: n })" />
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
