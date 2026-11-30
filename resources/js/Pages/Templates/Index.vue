<script setup lang="ts">
import UiDataTable from '@/Components/ui/UiDataTable.vue';
import UiFilterBar from '@/Components/ui/UiFilterBar.vue';
import UiPageHeader from '@/Components/ui/UiPageHeader.vue';
import UiPageTabs from '@/Components/ui/UiPageTabs.vue';
import { computed, ref, watch } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { LayoutTemplate, Trash2, UserRound } from '@/icons';
import PlanLock from '@/Components/Plans/PlanLock.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import UiSearchInput from '@/Components/ui/UiSearchInput.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import type { MenuItem } from '@/Components/ui/UiDropdown.vue';
import UiRowMenu from '@/Components/ui/UiRowMenu.vue';
import UiEmptyState from '@/Components/ui/UiEmptyState.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiAvatar from '@/Components/ui/UiAvatar.vue';
import UiTooltip from '@/Components/ui/UiTooltip.vue';
import UiDateCell from '@/Components/ui/UiDateCell.vue';
import { useFeature } from '@/composables/useFeature';
import { useBusyAction } from '@/composables/useBusyAction';
import type { Paginated } from '@/types';

/**
 * Modelos: as visões Todos · Meus · Lixeira em abas no topo (?view= na URL) e o atalho para Envios em massa no
 * cabeçalho. Usar é a ação principal: o botão da linha e o próprio nome do modelo criam o envelope a partir dele; Editar,
 * Duplicar, Enviar em massa e Excluir ficam no menu ⋮.
 */
interface Tpl { id: string; name: string; description: string | null; owner: string | null; owner_id: number | null; owner_avatar_url: string | null; roles: string[]; documents: number; uses: number; created_at: string; updated_at: string; deleted: boolean }
const props = defineProps<{ templates: Paginated<Tpl>; filters: { view: string; q: string; sort: string; dir: string } }>();
const q = ref(props.filters.q);
const apply = (p: Record<string, unknown>) => router.get(route('templates.index'), { ...props.filters, ...p } as Record<string, any>, { preserveState: true, replace: true });
let t: ReturnType<typeof setTimeout> | undefined;
watch(q, (v) => {
    clearTimeout(t);
    t = setTimeout(() => apply({ q: v, page: 1 }), 350);
});
/** Visões em abas: o link mantém a pesquisa digitada. */
const views = computed(() =>
    [
        { key: 'all', icon: LayoutTemplate, label: 'Todos' },
        { key: 'mine', icon: UserRound, label: 'Meus' },
        { key: 'deleted', icon: Trash2, label: 'Lixeira' },
    ].map((v) => ({ ...v, href: route('templates.index', { ...(v.key === 'all' ? {} : { view: v.key }), ...(props.filters.q ? { q: props.filters.q } : {}) }) })),
);
const view = computed(() => (['mine', 'deleted'].includes(props.filters.view) ? props.filters.view : 'all'));
const { has } = useFeature();
const user = usePage().props.auth.user;
/** Usar, criar e duplicar: só quem envia (a mesma regra do servidor, portão send); o Visualizador só consulta. */
const canSend = has('envelopes.send') && user?.role !== 'viewer';
/** Envio em massa por planilha (um envelope por linha): funcionalidade do plano, para quem envia. */
const bulkOn = has('bulk_send') && canSend;
/** Editar, excluir e restaurar: quem criou o modelo e os administradores (a mesma regra do servidor). */
const canManage = (tpl: Tpl) => user?.role === 'admin' || tpl.owner_id === user?.id;
/** Criar, Usar e Restaurar: o carregamento no botão e um clique só (o duplo criava dois envelopes do mesmo modelo). */
const { busy, run } = useBusyAction();
const create = () => run('create', route('templates.store'));
const use = (tpl: Tpl) => run(tpl.id, route('templates.use', tpl.id));
// Na lixeira: só Restaurar, como botão na linha (sem o menu).
const menu = (tpl: Tpl): MenuItem[] => [
    ...(bulkOn && tpl.documents ? [{ label: 'Enviar em massa', action: () => router.visit(route('batches.create', tpl.id)) }] : []),
    { label: 'Editar', action: () => router.visit(route('envelopes.prepare', tpl.id)), hidden: !canManage(tpl) },
    { label: 'Duplicar', action: () => router.post(route('templates.duplicate', tpl.id)), hidden: !canSend },
    { divider: true, label: '', hidden: !canManage(tpl) },
    { label: 'Excluir', action: () => router.delete(route('templates.destroy', tpl.id)), danger: true, hidden: !canManage(tpl) },
];
/** Lista vazia: o texto muda com a busca e com a visão (meus modelos, lixeira). */
const empty = computed(() => {
    if (props.filters.q) return { title: 'Nenhum modelo encontrado', description: 'Tente outro termo de pesquisa.', create: false };
    if (view.value === 'deleted') return { title: 'A lixeira está vazia', description: 'Os modelos excluídos ficam aqui e podem ser restaurados.', create: false };
    if (view.value === 'mine') return { title: 'Você ainda não criou modelos', description: 'Modelos guardam documentos, funções e as formas de envio e de autenticação para reutilizar em novos envios.', create: true };
    return { title: 'Nenhum modelo', description: 'Modelos guardam documentos, funções e as formas de envio e de autenticação para reutilizar em novos envios.', create: true };
});
</script>

<template>
    <Head title="Modelos" />
    <AppLayout>
        <div class="flex">
            <section class="min-w-0 flex-1 ods-page">
                <UiPageHeader title="Modelos">
                    <UiButton v-if="bulkOn" variant="secondary" :href="route('batches.index')">Envios em massa</UiButton>
                    <PlanLock v-else-if="canSend" feature="bulk_send" label="Envios em massa" />
                    <UiButton v-if="canSend" variant="primary" :loading="busy === 'create'" @click="create">Criar modelo</UiButton>
                </UiPageHeader>
                <UiPageTabs class="mt-6" :tabs="views" :model-value="view" label="Visões dos modelos" />
                <UiFilterBar class="mt-4"><UiSearchInput caption="Pesquisa" v-model="q" class="w-full sm:w-72" placeholder="Pesquisar modelos" /></UiFilterBar>
                <UiDataTable :meta="templates.data.length || templates.meta.current_page > 1 ? templates.meta : null" @page="(n) => apply({ page: n })">
                    <table v-if="templates.data.length" class="ods-table">
                        <thead>
                            <tr>
                                <th>Nome</th>
                                <th class="hidden md:table-cell">Funções</th>
                                <th class="hidden xl:table-cell">Proprietário</th>
                                <th class="hidden xl:table-cell">Usos</th>
                                <th class="hidden lg:table-cell">Última alteração</th>
                                <th class="sm:w-40"><span class="sr-only">Ações</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="tpl in templates.data" :key="tpl.id">
                                <td class="w-full max-w-0">
                                    <!-- O nome usa o modelo (como o botão Usar). Sem documento, abre a edição para quem pode editá-lo. -->
                                    <button v-if="!tpl.deleted && canSend && tpl.documents" type="button" class="block max-w-full text-left text-base break-words hover:underline" @click="use(tpl)">{{ tpl.name }}</button>
                                    <Link v-else-if="!tpl.deleted && canManage(tpl)" :href="route('envelopes.prepare', tpl.id)" class="block text-base break-words hover:underline">{{ tpl.name }}</Link>
                                    <p v-else class="text-base break-words">{{ tpl.name }}</p>
                                    <p v-if="tpl.description" class="line-clamp-2 text-xs text-ink-700">{{ tpl.description }}</p>
                                    <div v-if="tpl.roles.length" class="mt-1.5 flex flex-wrap gap-1 md:hidden"><UiBadge v-for="r in tpl.roles" :key="r">{{ r }}</UiBadge></div>
                                </td>
                                <td class="hidden md:table-cell"><div class="flex flex-wrap gap-1"><UiBadge v-for="r in tpl.roles" :key="r" class="whitespace-nowrap">{{ r }}</UiBadge></div></td>
                                <td class="hidden xl:table-cell">
                                    <span v-if="tpl.owner" class="flex items-center gap-3 whitespace-nowrap"><UiAvatar :name="tpl.owner" :src="tpl.owner_avatar_url" :color-index="tpl.owner_id ?? 0" size="md" />{{ tpl.owner }}</span>
                                </td>
                                <td class="hidden xl:table-cell">{{ tpl.uses }}</td>
                                <td class="hidden whitespace-nowrap lg:table-cell"><UiDateCell :value="tpl.updated_at" /></td>
                                <td>
                                    <div class="flex items-center justify-end gap-2">
                                        <template v-if="tpl.deleted"><UiButton v-if="canManage(tpl)" variant="secondary" :loading="busy === tpl.id" @click="run(tpl.id, route('templates.restore', tpl.id))">Restaurar<span class="sr-only"> {{ tpl.name }}</span></UiButton></template>
                                        <template v-else>
                                            <UiTooltip v-if="canSend" :text="tpl.documents ? null : 'Adicione um documento ao modelo para usá-lo'">
                                                <UiButton variant="primary" :disabled="!tpl.documents" :loading="busy === tpl.id" @click="use(tpl)">Usar<span class="sr-only"> {{ tpl.name }}</span></UiButton>
                                            </UiTooltip>
                                            <UiRowMenu v-if="menu(tpl).some((i) => !i.hidden && !i.divider)" :items="menu(tpl)" :label="`Mais ações para ${tpl.name}`" />
                                        </template>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <UiEmptyState v-else :title="empty.title" :description="empty.description">
                        <template #icon><LayoutTemplate :size="28" /></template>
                        <UiButton v-if="filters.q" variant="secondary" @click="q = ''">Limpar pesquisa</UiButton>
                        <UiButton v-else-if="empty.create && canSend" variant="primary" :loading="busy === 'create'" @click="create">Criar modelo</UiButton>
                    </UiEmptyState>
                </UiDataTable>
            </section>
        </div>
    </AppLayout>
</template>
