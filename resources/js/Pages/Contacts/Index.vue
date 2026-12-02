<script setup lang="ts">
import UiBulkBar from '@/Components/ui/UiBulkBar.vue';
import UiDataTable from '@/Components/ui/UiDataTable.vue';
import UiFilterBar from '@/Components/ui/UiFilterBar.vue';
import UiPageHeader from '@/Components/ui/UiPageHeader.vue';
import UiPageTabs from '@/Components/ui/UiPageTabs.vue';
import UiSortHeader from '@/Components/ui/UiSortHeader.vue';
import { computed, ref, watch } from 'vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { RotateCcw, Trash2, UserRound } from '@/icons';
import AppLayout from '@/Layouts/AppLayout.vue';
import UiSearchInput from '@/Components/ui/UiSearchInput.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiDrawer from '@/Components/ui/UiDrawer.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiPhoneInput from '@/Components/ui/UiPhoneInput.vue';
import UiCheckbox from '@/Components/ui/UiCheckbox.vue';
import type { MenuItem } from '@/Components/ui/UiDropdown.vue';
import UiRowMenu from '@/Components/ui/UiRowMenu.vue';
import UiEmptyState from '@/Components/ui/UiEmptyState.vue';
import UiAvatar from '@/Components/ui/UiAvatar.vue';
import { formatPhone, phoneFieldValue } from '@/lib/phone';
import { maskTaxId } from '@/lib/taxId';
import { useFeature } from '@/composables/useFeature';
import { useBusyAction } from '@/composables/useBusyAction';
import type { Paginated } from '@/types';

/**
 * Contato da agenda da conta: todos os usuários da conta veem, usam e editam. Celular em dígitos com o DDI; CPF ou CNPJ
 * já formatado (também chega sozinho quando a pessoa o digita ao assinar um envelope enviado a ela). No menu de cada
 * contato, os atalhos Enviar documento (envelope novo com ele como primeiro destinatário) e Ver envelopes.
 */
interface Contact { id: number; name: string; email: string | null; phone: string | null; tax_id: string | null; company: string | null; deleted_at: string | null }
const props = defineProps<{ contacts: Paginated<Contact>; filters: { q: string; view: string; sort: string; dir: 'asc' | 'desc' } }>();
const q = ref(props.filters.q);
const drawer = ref(false);
const editing = ref<Contact | null>(null);
const form = useForm({ name: '', email: '', phone: '', tax_id: '', company: '' });
/** CPF ou CNPJ com a pontuação posta enquanto digita (o CNPJ alfanumérico tem letras). */
const taxId = computed({ get: () => form.tax_id, set: (v: string | number | null | undefined) => (form.tax_id = maskTaxId(String(v ?? ''), true)) });
const apply = (p: Record<string, unknown>) => router.get(route('contacts.index'), { ...props.filters, ...p } as Record<string, any>, { preserveState: true, replace: true });
/** Todos · Lixeira em abas no topo, como em Envelopes e Modelos (o link mantém a pesquisa digitada). */
const views = computed(() =>
    [
        { key: 'all', icon: UserRound, label: 'Todos' },
        { key: 'deleted', icon: Trash2, label: 'Lixeira' },
    ].map((v) => ({ ...v, href: route('contacts.index', { ...(v.key === 'deleted' ? { view: 'deleted' } : {}), ...(props.filters.q ? { q: props.filters.q } : {}) }) })),
);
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
const selectable = computed(() => props.contacts.data.map((c) => c.id));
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
function bulk(action: 'delete' | 'restore') {
    router.post(route('contacts.bulk'), { action, ids: selected.value }, {
        preserveScroll: true,
        onStart: () => (bulking.value = true),
        onSuccess: () => (selected.value = []),
        onFinish: () => (bulking.value = false),
    });
}
function open(c?: Contact) {
    editing.value = c ?? null;
    form.defaults({ name: c?.name ?? '', email: c?.email ?? '', phone: phoneFieldValue(c?.phone), tax_id: c?.tax_id ?? '', company: c?.company ?? '' });
    form.reset();
    form.clearErrors();
    drawer.value = true;
}
function submit() {
    const opts = { onSuccess: () => (drawer.value = false), preserveScroll: true };
    if (editing.value) form.put(route('contacts.update', editing.value.id), opts);
    else form.post(route('contacts.store'), opts);
}
const selectedText = computed(() => (selected.value.length === 1 ? '1 contato selecionado' : `${selected.value.length} contatos selecionados`));
const { has } = useFeature();
const user = usePage().props.auth.user;
/** Enviar documento: para quem envia envelopes (a mesma regra do botão Enviar documento do menu lateral). */
const canSend = has('envelopes.send') && user?.role !== 'viewer';
/** Envelope novo já com o contato como primeiro destinatário (ligado à agenda), aberto em Preparar. */
const { run } = useBusyAction();
const sendTo = (c: Contact) => run('send', route('envelopes.store'), { contact_id: c.id });
/** Envelopes do contato: a busca da lista pelo e-mail (sem e-mail, pelo nome), em qualquer data. */
const envelopesOf = (c: Contact) => router.visit(route('envelopes.index', { q: c.email || c.name, date: 'all' }));
const menu = (c: Contact): MenuItem[] =>
    c.deleted_at
        ? [{ label: 'Restaurar', action: () => router.post(route('contacts.restore', c.id), {}, { preserveScroll: true }) }]
        : [
              { label: 'Enviar documento', hidden: !canSend, action: () => sendTo(c) },
              { label: 'Ver envelopes', action: () => envelopesOf(c) },
              { label: 'Editar', action: () => open(c) },
              { divider: true, label: '' },
              { label: 'Excluir', danger: true, action: () => router.delete(route('contacts.destroy', c.id), { preserveScroll: true }) },
          ];
/** Lista vazia: o texto muda com a busca e com a visão (lixeira); sem nada, o botão para cadastrar o primeiro. */
const empty = computed(() => {
    if (props.filters.q) return { title: 'Nenhum contato encontrado', description: 'Tente outro nome, e-mail, celular, CPF, CNPJ ou empresa.', add: false };
    if (props.filters.view === 'deleted') return { title: 'A lixeira está vazia', description: 'Os contatos excluídos ficam aqui e podem ser restaurados.', add: false };
    return { title: 'Nenhum contato', description: 'Contatos agilizam o preenchimento de destinatários e são de todos os usuários da conta.', add: true };
});
</script>

<template>
    <Head title="Contatos" />
    <AppLayout>
        <div class="ods-page">
            <UiPageHeader title="Contatos">
                <UiButton variant="primary" @click="open()">Adicionar contato</UiButton>
            </UiPageHeader>
            <UiPageTabs class="mt-6" :tabs="views" :model-value="filters.view === 'deleted' ? 'deleted' : 'all'" label="Visões dos contatos" />
            <UiFilterBar class="mt-4">
                <UiSearchInput caption="Pesquisa" v-model="q" class="w-full sm:w-72" placeholder="Pesquisar contatos" />
            </UiFilterBar>
            <UiBulkBar v-if="selected.length" :label="selectedText" @clear="selected = []">
                <UiButton v-if="filters.view === 'deleted'" size="sm" variant="secondary" :disabled="bulking" @click="bulk('restore')"><RotateCcw :size="18" />Restaurar</UiButton>
                <UiButton v-else size="sm" variant="secondary-danger" :disabled="bulking" @click="bulk('delete')"><Trash2 :size="18" />Excluir</UiButton>
            </UiBulkBar>
            <UiDataTable :meta="contacts.data.length || contacts.meta.current_page > 1 ? contacts.meta : null" @page="(n) => apply({ page: n })">
                <table v-if="contacts.data.length" class="ods-table">
                    <thead>
                        <tr>
                            <th class="w-10"><UiCheckbox v-model="allChecked" :indeterminate="someChecked" :disabled="!selectable.length" aria-label="Selecionar todos" /></th>
                            <UiSortHeader label="Nome" :direction="dirOf('name')" @sort="sortBy('name')" />
                            <UiSortHeader label="E-mail" class="hidden md:table-cell" :direction="dirOf('email')" @sort="sortBy('email')" />
                            <UiSortHeader label="Celular" class="hidden xl:table-cell" :direction="dirOf('phone')" @sort="sortBy('phone')" />
                            <th class="hidden min-[1400px]:table-cell">CPF ou CNPJ</th>
                            <UiSortHeader label="Empresa" class="hidden xl:table-cell" :direction="dirOf('company')" @sort="sortBy('company')" />
                            <th class="w-12"><span class="sr-only">Ações</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="c in contacts.data" :key="c.id" :class="{ 'bg-accent-100/40': selected.includes(c.id) }">
                            <td><UiCheckbox v-model="selected" :value="c.id" :aria-label="`Selecionar ${c.name}`" /></td>
                            <td class="w-full max-w-0 md:w-auto md:max-w-none">
                                <div class="flex min-w-0 items-center gap-3">
                                    <UiAvatar :name="c.name" :color-index="c.id" size="md" />
                                    <div class="min-w-0">
                                        <!-- O nome abre o cadastro para editar (na lixeira: só Restaurar, no menu). -->
                                        <button v-if="!c.deleted_at" type="button" class="block max-w-full truncate text-left hover:underline" @click="open(c)">{{ c.name }}</button>
                                        <span v-else class="block truncate">{{ c.name }}</span>
                                        <!-- Celular e tablet: e-mail e celular abaixo do nome, um por linha (as colunas ficam escondidas; com o avatar, a tabela só mostra todas as colunas na tela larga). -->
                                        <span v-if="c.email" class="block truncate text-xs text-ink-700 md:hidden">{{ c.email }}</span>
                                        <span v-if="c.phone" class="block truncate text-xs text-ink-700 tabular-nums xl:hidden">{{ formatPhone(c.phone) }}</span>
                                    </div>
                                </div>
                            </td>
                            <td class="hidden md:table-cell">{{ c.email ?? '—' }}</td>
                            <td class="hidden whitespace-nowrap xl:table-cell">{{ c.phone ? formatPhone(c.phone) : '—' }}</td>
                            <td class="hidden whitespace-nowrap min-[1400px]:table-cell">{{ c.tax_id ?? '—' }}</td>
                            <td class="hidden xl:table-cell">{{ c.company ?? '—' }}</td>
                            <td>
                                <UiRowMenu :items="menu(c)" :label="`Ações para ${c.name}`" />
                            </td>
                        </tr>
                    </tbody>
                </table>
                <UiEmptyState v-else :title="empty.title" :description="empty.description">
                    <template #icon><UserRound :size="28" /></template>
                    <UiButton v-if="filters.q" variant="secondary" @click="q = ''">Limpar pesquisa</UiButton>
                    <UiButton v-else-if="empty.add" variant="primary" @click="open()">Adicionar contato</UiButton>
                </UiEmptyState>
            </UiDataTable>
        </div>
        <UiDrawer v-model:open="drawer" :title="editing ? 'Editar contato' : 'Adicionar contato'">
            <form id="contact-form" class="space-y-4" @submit.prevent="submit">
                <UiInput id="contact-name" v-model="form.name" label="Nome" required maxlength="150" :error="form.errors.name" />
                <UiInput id="contact-email" v-model="form.email" label="E-mail" type="email" maxlength="190" :error="form.errors.email" />
                <UiPhoneInput id="contact-phone" v-model="form.phone" label="Celular" :error="form.errors.phone" help="Com DDD. Usado no envio por WhatsApp ou SMS." />
                <UiInput
                    id="contact-tax-id"
                    v-model="taxId"
                    label="CPF ou CNPJ"
                    maxlength="18"
                    autocomplete="off"
                    spellcheck="false"
                    placeholder="000.000.000-00"
                    :error="form.errors.tax_id"
                    help="Preenchido sozinho quando a pessoa informa o número ao assinar."
                />
                <UiInput id="contact-company" v-model="form.company" label="Empresa" maxlength="150" :error="form.errors.company" />
                <p class="text-xs text-ink-700">O contato fica disponível para todos os usuários da conta.</p>
            </form>
            <template #footer>
                <UiButton variant="ghost" @click="drawer = false">Cancelar</UiButton>
                <UiButton variant="primary" type="submit" form="contact-form" :loading="form.processing">Salvar</UiButton>
            </template>
        </UiDrawer>
    </AppLayout>
</template>
