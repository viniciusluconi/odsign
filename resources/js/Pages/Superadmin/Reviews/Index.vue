<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { CircleAlert, CircleCheck, History, Settings, Sparkles } from '@/icons';
import SuperadminLayout from '@/Layouts/SuperadminLayout.vue';
import StatCard from '@/Components/StatCard.vue';
import StatGrid from '@/Components/Superadmin/StatGrid.vue';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiChip from '@/Components/ui/UiChip.vue';
import UiFilterBar from '@/Components/ui/UiFilterBar.vue';
import UiTooltip from '@/Components/ui/UiTooltip.vue';
import ConfirmDialog from '@/Components/Superadmin/ConfirmDialog.vue';
import PageTabs from '@/Components/ui/UiPageTabs.vue';
import SearchInput from '@/Components/Superadmin/SearchInput.vue';
import ViewPills from '@/Components/Superadmin/ViewPills.vue';
import { useConfirm } from '@/Components/Superadmin/useConfirm';
import { useTabUrl } from '@/Components/Superadmin/useTabUrl';
import AiSettings from '@/Components/Superadmin/Reviews/AiSettings.vue';
import ReviewDrawer from '@/Components/Superadmin/Reviews/ReviewDrawer.vue';
import ReviewHistoryTable from '@/Components/Superadmin/Reviews/ReviewHistoryTable.vue';
import ReviewItemsTable from '@/Components/Superadmin/Reviews/ReviewItemsTable.vue';
import ReviewQueue from '@/Components/Superadmin/Reviews/ReviewQueue.vue';
import { CATEGORY_ICON, estimate, isIntact, needsAttention, type HistoryRow, type Paginated, type QueueEntry, type ReviewCategory, type ReviewItem, type ReviewSummary } from '@/Components/Superadmin/Reviews/reviews';
import { formatDateTime, relativeTime } from '@/lib/format';
import { toast } from '@/lib/toast';

/**
 * Superadmin › Revisões de IA: tudo o que a IA revisa, por categoria (Interface, Funcionalidades, Superadmin, Outros
 * módulos e Integrações), a revisão em andamento com a fila e o histórico. Uma revisão roda por vez; pedir outra a põe na
 * fila, e a revisão completa (ou "Revisar todos") põe a categoria inteira, na ordem da lista.
 */
const props = defineProps<{
    aiSettings: Record<'reviews' | 'support', { connection: string; model: string; effort?: string }>;
    modelCatalog: Record<'openai' | 'anthropic', Record<string, string>>;
    effortCatalog: Record<'openai' | 'anthropic', Record<string, string>>;
    categories: ReviewCategory[];
    items: ReviewItem[];
    reviews: Record<string, ReviewSummary>;
    queue: QueueEntry[];
    history: Paginated<HistoryRow>;
    historyFilter: { item: string | null; category: string | null };
    blockers: string[];
    averageMinutes: number;
    tab: string;
    open: { id: number; key: string } | null;
}>();

const tab = useTabUrl(props.tab, [...props.categories.map((c) => c.key), 'history', 'configuracoes'], props.categories[0]?.key ?? 'interface');
const q = ref('');
const view = ref('all');
function clearFilters() {
    q.value = '';
    view.value = 'all';
}
watch(tab, clearFilters);

const byKey = computed<Record<string, ReviewItem>>(() => Object.fromEntries(props.items.map((i) => [i.key, i])));
const categoryLabel = computed<Record<string, string>>(() => Object.fromEntries(props.categories.map((c) => [c.key, c.label])));
const active = computed<Record<string, QueueEntry>>(() => Object.fromEntries(props.queue.map((e) => [e.key, e])));
const running = computed(() => props.queue.find((e) => e.status === 'running') ?? null);
const waitingCount = computed(() => props.queue.filter((e) => e.status === 'queued').length);

// Relógio da página: intervalos que vencem e o "há 12 min" andam sem recarregar.
const now = ref(Date.now());
let clock: ReturnType<typeof setInterval> | undefined;
let poll: ReturnType<typeof setInterval> | undefined;
onMounted(() => (clock = setInterval(() => (now.value = Date.now()), 15000)));
onBeforeUnmount(() => (clearInterval(clock), clearInterval(poll)));
const reload = () => router.reload({ only: ['reviews', 'queue', 'history', 'blockers'] });
// Com revisão em andamento ou na fila, a página se atualiza sozinha (situação, fila e histórico).
watch(
    () => props.queue.length > 0,
    (busy) => {
        clearInterval(poll);
        if (busy) poll = setInterval(reload, 8000);
    },
    { immediate: true },
);

// ---------------------------------------------------------------- indicadores
const stats = computed(() => {
    const all = props.items.map((i) => props.reviews[i.key]).filter((r): r is ReviewSummary => !!r);
    const reviewed = all.filter((r) => r.last_review_iso).length;
    const ok = all.filter((r) => isIntact(r)).length;
    const minor = all.filter((r) => isIntact(r) && r.pending > 0).length;
    const attention = all.filter((r) => needsAttention(r)).length;
    const last = props.items
        .map((i) => ({ item: i, at: props.reviews[i.key]?.last_review_iso ?? null }))
        .filter((x) => x.at)
        .sort((a, b) => Date.parse(b.at!) - Date.parse(a.at!))[0];
    return { reviewed, ok, minor, attention, last };
});

// ---------------------------------------------------------------- abas, busca e filtros
const tabs = computed(() => [
    ...props.categories.map((c) => {
        const list = props.items.filter((i) => i.category === c.key);
        return { key: c.key, label: c.label, icon: CATEGORY_ICON[c.key], count: list.length, tone: list.some((i) => needsAttention(props.reviews[i.key])) ? ('danger' as const) : null };
    }),
    { key: 'configuracoes', label: 'Configurações', icon: Settings },
    { key: 'history', label: 'Histórico', icon: History, count: props.history.meta.total },
]);
const category = computed(() => props.categories.find((c) => c.key === tab.value) ?? null);
const inCategory = computed(() => props.items.filter((i) => i.category === tab.value));
const norm = (s: string | null | undefined) => (s ?? '').toLocaleLowerCase('pt-BR').normalize('NFD').replace(/[̀-ͯ]/g, '');
const VIEWS: Record<string, (i: ReviewItem) => boolean> = {
    all: () => true,
    attention: (i) => needsAttention(props.reviews[i.key]),
    never: (i) => !props.reviews[i.key] && !active.value[i.key],
    ok: (i) => isIntact(props.reviews[i.key]),
};
const views = computed(() => [
    { key: 'all', label: 'Todos', count: inCategory.value.length },
    { key: 'attention', label: 'Pedem atenção', count: inCategory.value.filter(VIEWS.attention).length },
    { key: 'never', label: 'Nunca revisados', count: inCategory.value.filter(VIEWS.never).length },
    { key: 'ok', label: 'Íntegros', count: inCategory.value.filter(VIEWS.ok).length },
]);
const rows = computed(() => {
    const term = norm(q.value.trim());
    return inCategory.value.filter((i) => (VIEWS[view.value] ?? VIEWS.all)(i)).filter((i) => !term || norm(i.name).includes(term) || i.key.includes(term) || norm(i.description).includes(term));
});
const filtered = computed(() => view.value !== 'all' || q.value.trim() !== '');

/** Por que o item não pode ser revisado agora (null = pode; com outra em andamento, vai para a fila). */
function blockedReason(item: ReviewItem): string | null {
    if (props.blockers.length) return 'Indisponível: veja o aviso dos pré-requisitos no topo da página.';
    const a = active.value[item.key];
    if (a?.status === 'running') return 'A revisão deste item está em andamento.';
    if (a) return `Já está na fila (posição ${a.position}).`;
    const r = props.reviews[item.key];
    if (r?.available_at && Date.parse(r.available_at) > now.value) return `Revisado há pouco: disponível a partir de ${r.available_at_label}.`;
    return null;
}
const available = computed(() => rows.value.filter((i) => !blockedReason(i)));
const complete = computed(() => tab.value === 'interface' && !filtered.value);
const bulkLabel = computed(() => (complete.value ? 'Revisão completa' : filtered.value ? `Revisar os da lista (${available.value.length})` : `Revisar todos (${available.value.length})`));
const bulkBlocked = computed(() => {
    if (props.blockers.length) return 'Indisponível: veja o aviso dos pré-requisitos no topo da página.';
    if (!available.value.length) return 'Nada a revisar agora: os itens da lista estão em andamento, na fila ou foram revisados há menos de 1 hora.';
    return null;
});

// ---------------------------------------------------------------- pedir revisão (um item ou a lista)
const { request: confirmRequest, ask } = useConfirm();
/** Itens da revisão em lote, na ordem, mostrados na confirmação. */
const confirmList = ref<ReviewItem[]>([]);
watch(confirmRequest, (r) => !r && (confirmList.value = []));
const onError = (errors: Record<string, string>) => toast(errors.review ?? errors.key ?? errors.keys ?? Object.values(errors)[0] ?? 'Não foi possível pedir a revisão.', 'error');
const NOTE: Record<string, string> = {
    interface: 'A IA não vê as telas: revisa pelo código, seguindo a identidade visual e o design system. Confira as telas no navegador depois.',
    integrations: 'O serviço externo não é chamado: os testes usam simulações.',
};

function askOne(item: ReviewItem) {
    const later = running.value ? `na fila, depois de ${waitingCount.value ? `${waitingCount.value + 1} revisões` : 'a atual'}` : 'agora';
    ask({
        title: `Revisar · ${item.name}`,
        details: [
            { label: 'Categoria', value: categoryLabel.value[item.category] ?? item.category },
            { label: 'Registro', value: item.doc },
            { label: 'Começa', value: later },
        ],
        body: [
            'A IA revisa direto no código local, na branch main: procura problemas, corrige o que encontrar, roda testes, lint, tipos e build e registra a integridade na documentação.',
            NOTE[item.category] ?? '',
            'As alterações ficam no código local para você conferir. A revisão pode levar de minutos a mais de uma hora e usa os créditos da API ou os limites da assinatura escolhida nas configurações de Revisões de IA.',
            running.value ? 'Uma revisão já está em andamento: esta entra na fila e começa sozinha quando chegar a vez.' : 'Depois de concluir, o item só pode ser revisado de novo após 1 hora.',
        ],
        confirm: running.value ? 'Colocar na fila' : 'Iniciar revisão',
        run: (done) =>
            router.post(
                route('superadmin.reviews.store'),
                { key: item.key },
                {
                    preserveScroll: true,
                    onSuccess: (page) => {
                        const entry = (page.props.queue as QueueEntry[] | undefined)?.find((e) => e.key === item.key);
                        if (entry) openReview(entry.id, item.key);
                    },
                    onError,
                    onFinish: done,
                },
            ),
    });
}

function askList() {
    const list = available.value;
    if (!list.length) return;
    const skipped = rows.value.length - list.length;
    confirmList.value = list;
    ask({
        title: complete.value ? 'Revisão completa da interface' : `Revisar ${list.length} ${list.length === 1 ? 'item' : 'itens'}`,
        details: [
            { label: 'Revisões', value: String(list.length) },
            { label: 'Estimativa', value: estimate(list.length, props.averageMinutes) },
            { label: 'Começa', value: running.value ? 'na fila, depois da atual' : 'a primeira agora' },
        ],
        body: [
            complete.value
                ? 'Passa por todas as áreas da interface, uma por vez, na ordem abaixo: primeiro os componentes (o kit que as outras passam a usar), depois as telas, com o Superadmin à frente, e por último celular e acessibilidade.'
                : 'Uma revisão por vez, na ordem abaixo: cada uma começa sozinha quando a anterior termina.',
            NOTE[tab.value] ?? '',
            'A IA trabalha direto no código local (branch main) e nada é commitado nem publicado. Você recebe um aviso no sino ao fim de cada revisão e pode tirar itens da fila a qualquer momento.',
            skipped ? `${skipped === 1 ? '1 item fica' : `${skipped} itens ficam`} de fora: em andamento, na fila ou revisado há menos de 1 hora.` : '',
        ],
        confirm: complete.value ? 'Iniciar revisão completa' : running.value ? 'Colocar na fila' : 'Iniciar revisões',
        run: (done) => router.post(route('superadmin.reviews.store'), { keys: list.map((i) => i.key) }, { preserveScroll: true, onError, onFinish: done }),
    });
}

// ---------------------------------------------------------------- fila
function cancelEntry(entry: QueueEntry) {
    router.post(route('superadmin.reviews.cancel', entry.id), {}, { preserveScroll: true, onError });
}
function clearQueue() {
    ask({
        title: 'Esvaziar a fila?',
        body: [`${waitingCount.value === 1 ? 'A revisão que espera sai' : `As ${waitingCount.value} revisões que esperam saem`} da fila. A que está em andamento continua.`],
        confirm: 'Esvaziar a fila',
        danger: true,
        run: (done) => router.delete(route('superadmin.reviews.queue.clear'), { preserveScroll: true, onError, onFinish: done }),
    });
}

// ---------------------------------------------------------------- gaveta e histórico
const drawer = ref<{ id: number; key: string } | null>(null);
const drawerOpen = computed({ get: () => !!drawer.value, set: (v) => !v && (drawer.value = null) });
const drawerItem = computed(() => (drawer.value ? (byKey.value[drawer.value.key] ?? null) : null));
const openReview = (id: number, key: string) => (drawer.value = { id, key });
function rerun(key: string) {
    drawer.value = null;
    const item = byKey.value[key];
    if (item) askOne(item);
}
function historyVisit(filter: { item?: string | null; category?: string | null; page?: number }) {
    const next = { ...props.historyFilter, ...filter };
    router.get(
        route('superadmin.reviews.index', { tab: 'history', item: next.item || undefined, categoria: next.category || undefined, page: filter.page && filter.page > 1 ? filter.page : undefined }),
        {},
        { preserveState: true, preserveScroll: true, replace: true, only: ['history', 'historyFilter'] },
    );
}
const historyCategory = computed({ get: () => props.historyFilter.category ?? 'all', set: (v) => historyVisit({ category: v === 'all' ? null : v, item: null }) });
const historyViews = computed(() => [{ key: 'all', label: 'Todas as categorias' }, ...props.categories.map((c) => ({ key: c.key, label: c.label }))]);
function showItemHistory(key: string) {
    drawer.value = null;
    tab.value = 'history';
    historyVisit({ item: key, category: null });
}

onMounted(() => {
    // ?revisao= (aviso do sino): abre a aba do item e a gaveta da revisão, e limpa o endereço.
    if (!props.open) return;
    const item = byKey.value[props.open.key];
    if (item && tab.value !== 'history') tab.value = item.category;
    openReview(props.open.id, props.open.key);
    const url = new URL(window.location.href);
    url.searchParams.delete('revisao');
    window.history.replaceState(window.history.state, '', url);
});
</script>

<template>
    <Head title="Revisões de IA" />
    <SuperadminLayout title="Revisões de IA">
        <!-- A ação da aba no cabeçalho da página, como em Cobranças e WhatsApp: só nas abas de categoria. -->
        <template v-if="category" #actions>
            <UiTooltip v-if="bulkBlocked" :text="bulkBlocked" class="max-sm:w-full">
                <UiButton :variant="complete ? 'primary' : 'secondary'" disabled class="max-sm:w-full"><Sparkles :size="20" />{{ bulkLabel }}</UiButton>
            </UiTooltip>
            <UiButton v-else :variant="complete ? 'primary' : 'secondary'" class="max-sm:w-full" @click="askList"><Sparkles :size="20" />{{ bulkLabel }}</UiButton>
        </template>

        <UiAlert v-if="blockers.length" tone="warning" title="Revisões indisponíveis" class="mb-6">
            <ul class="list-disc space-y-1 pl-4">
                <li v-for="b in blockers" :key="b">{{ b }}</li>
            </ul>
        </UiAlert>

        <StatGrid>
            <StatCard label="Itens revisados" :value="`${stats.reviewed} de ${items.length}`" :detail="stats.reviewed === items.length ? 'todos têm revisão concluída' : `${items.length - stats.reviewed} ainda sem revisão`" tone="accent" />
            <StatCard label="Íntegros" :value="stats.ok" :detail="stats.minor ? `na última revisão; ${stats.minor} com pendência baixa` : 'na última revisão'" :tone="stats.ok ? 'success' : undefined" :icon="stats.ok ? CircleCheck : undefined" />
            <StatCard label="Pedem atenção" :value="stats.attention" :detail="stats.attention ? 'não íntegros, com erro ou pendência alta ou média' : 'nenhum item com pendência alta ou média'" :tone="stats.attention ? 'danger' : 'success'" :icon="stats.attention ? CircleAlert : CircleCheck" />
            <StatCard label="Última revisão" :value="stats.last ? relativeTime(stats.last.at) : 'nunca'" :detail="stats.last ? `${stats.last.item.name}, em ${formatDateTime(stats.last.at)}` : 'peça a primeira abaixo'" />
        </StatGrid>

        <ReviewQueue
            v-if="queue.length"
            :queue="queue"
            :items="byKey"
            :categories="categoryLabel"
            :average-minutes="averageMinutes"
            :blocked="blockers.length > 0"
            :now="now"
            @open="(e) => openReview(e.id, e.key)"
            @cancel="cancelEntry"
            @clear="clearQueue"
        />

        <PageTabs v-model="tab" :tabs="tabs" label="Categorias de revisão" />

        <AiSettings v-if="tab === 'configuracoes'" :settings="aiSettings" :catalog="modelCatalog" :efforts="effortCatalog" />
        <template v-else-if="tab !== 'history'">
            <p v-if="category" class="-mt-1 mb-4 max-w-4xl text-sm text-ink-700">{{ category.description }}</p>
            <!-- Filtros e tabela num painel só, como nas outras listagens. -->
            <UiFilterBar :clearable="filtered" @clear="clearFilters">
                <SearchInput caption="Pesquisa" v-model="q" placeholder="Nome ou chave" width="w-full sm:w-72" />
                <ViewPills v-model="view" :views="views" />
            </UiFilterBar>
            <ReviewItemsTable :items="rows" :reviews="reviews" :active="active" :blocked-reason="blockedReason" :now="now" @review="askOne" @open="(id, item) => openReview(id, item.key)">
                <template v-if="filtered" #empty-action>
                    <UiButton @click="clearFilters">Limpar filtros</UiButton>
                </template>
            </ReviewItemsTable>
        </template>

        <template v-else>
            <UiFilterBar :clearable="!!(historyFilter.item || historyFilter.category)" @clear="historyVisit({ item: null, category: null })">
                <ViewPills v-model="historyCategory" :views="historyViews" label="Categoria" />
                <UiChip v-if="historyFilter.item" removable @remove="historyVisit({ item: null })">{{ byKey[historyFilter.item]?.name ?? historyFilter.item }}</UiChip>
            </UiFilterBar>
            <ReviewHistoryTable
                :history="history"
                :items="byKey"
                :categories="categoryLabel"
                :filtered="historyFilter.item ? (byKey[historyFilter.item]?.name ?? historyFilter.item) : null"
                @open="(r) => openReview(r.id, r.key)"
                @page="(n) => historyVisit({ page: n })"
            >
                <template v-if="historyFilter.item || historyFilter.category" #empty-action>
                    <UiButton @click="historyVisit({ item: null, category: null })">Limpar filtros</UiButton>
                </template>
            </ReviewHistoryTable>
        </template>

        <p class="mt-3 text-xs text-ink-700">Uma revisão roda por vez e as outras esperam na fila, na ordem do pedido. Depois de concluir, o item pode ser revisado de novo após 1 hora. Nada é commitado nem publicado: confira as alterações no git.</p>

        <ConfirmDialog v-model:request="confirmRequest">
            <ol v-if="confirmList.length" class="mt-4 max-h-56 space-y-1 overflow-y-auto rounded-canto bg-surface-muted px-4 py-3 text-sm">
                <li v-for="(i, n) in confirmList" :key="i.key" class="flex gap-2">
                    <span class="w-5 shrink-0 text-right text-ink-700 tabular-nums">{{ n + 1 }}.</span><span class="min-w-0">{{ i.name }}</span>
                </li>
            </ol>
        </ConfirmDialog>
        <ReviewDrawer
            v-model:open="drawerOpen"
            :review-id="drawer?.id ?? null"
            :name="drawerItem?.name ?? ''"
            :rerun-blocked="drawerItem ? blockedReason(drawerItem) : 'O item não está mais no catálogo de revisões.'"
            @changed="reload"
            @rerun="rerun"
            @history="showItemHistory"
        />
    </SuperadminLayout>
</template>
