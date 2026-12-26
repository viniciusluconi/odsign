<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { Copy, Link2 } from '@/icons';
import AppLayout from '@/Layouts/AppLayout.vue';
import ConfirmDialog from '@/Components/ConfirmDialog.vue';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import UiCheckbox from '@/Components/ui/UiCheckbox.vue';
import UiCopyField from '@/Components/ui/UiCopyField.vue';
import UiDataTable from '@/Components/ui/UiDataTable.vue';
import UiDateCell from '@/Components/ui/UiDateCell.vue';
import type { MenuItem } from '@/Components/ui/UiDropdown.vue';
import UiEmptyState from '@/Components/ui/UiEmptyState.vue';
import UiFilterBar from '@/Components/ui/UiFilterBar.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiModal from '@/Components/ui/UiModal.vue';
import UiPageHeader from '@/Components/ui/UiPageHeader.vue';
import UiRowMenu from '@/Components/ui/UiRowMenu.vue';
import UiSearchInput from '@/Components/ui/UiSearchInput.vue';
import { useConfirm } from '@/composables/useConfirm';
import { useRemoteSearch } from '@/composables/useRemoteSearch';
import { copyText } from '@/lib/clipboard';
import { money } from '@/lib/format';
import { http } from '@/lib/http';
import type { Paginated } from '@/types';

/**
 * Links curtos (25/12/2026; docs/modulos/links-curtos.md): o endereço que a pessoa cola vira ods.li/{código}, com o final sorteado ou, marcando a
 * opção, escolhido por ela (final personalizado). O plano dá um limite de links por mês e, à parte, os finais por vez; no Pague pelo uso,
 * cada link e cada mês de um final são cobrados, e o final só nasce depois de a pessoa confirmar o preço. A conta toda vê a lista; troca o
 * destino (só do final personalizado) e exclui quem criou ou o administrador.
 */
interface ShortUrl {
    id: number;
    link: string;
    /** O link sem o https, como as pessoas o leem. */
    label: string;
    url: string;
    custom: boolean;
    by: string | null;
    created_at: string | null;
    situation: 'active' | 'paused' | 'blocked';
    manages: boolean;
}
interface Count { used: number; limit: number | null }
const props = defineProps<{
    domain: string;
    links: Paginated<ShortUrl>;
    filters: { q: string };
    standing: { links: Count; custom: Count; prices: { link: number; custom: number } | null; cap: number | null };
    canCreate: boolean;
    /** Por que não dá para criar agora: com o final sorteado (link) e com o escolhido (custom). */
    refusal: { link: string | null; custom: string | null };
    created: string | null;
}>();

const admin = computed(() => usePage().props.auth.user?.role === 'admin');
const n = (value: number, one: string, many: string) => `${value.toLocaleString('pt-BR')} ${value === 1 ? one : many}`;

// ---------------------------------------------------------------- criar
const form = useForm<{ url: string; ending: string; price: number | null }>({ url: '', ending: '', price: null });
/** Escolher o final: já vem marcado quando os links do mês acabaram e ainda resta um final personalizado. */
const choosing = ref(!!props.refusal.link && !props.refusal.custom);
const closed = computed(() => !!props.refusal.link && !!props.refusal.custom);
/** O final digitado está livre? Confere enquanto a pessoa digita, a partir da terceira letra. */
const typed = computed(() => (choosing.value && form.ending.trim().length >= 3 ? form.ending : ''));
const { results: check, loading: checking } = useRemoteSearch(typed, (ending) => http<{ ending: string | null; problem: string | null }>(`${route('links.ending')}?ending=${encodeURIComponent(ending)}`));
const endingHelp = computed(() => {
    if (checking.value) return 'Conferindo…';
    if (check.value?.ending) return `${props.domain}/${check.value.ending} está disponível.`;
    return 'Letras, números e hífen, de 3 a 40.';
});
const customNote = computed(() => {
    if (props.refusal.custom) return props.refusal.custom;
    const { prices, custom } = props.standing;
    if (prices) return `${money(prices.custom)} por mês, na fatura, até você excluir o link.`;
    return custom.limit === null ? '' : `O seu plano inclui ${n(custom.limit, 'final personalizado', 'finais personalizados')} por vez, além dos links do mês.`;
});
function send(done?: () => void) {
    form.transform((d) => ({ url: d.url, ending: choosing.value ? d.ending : '', price: choosing.value ? (props.standing.prices?.custom ?? null) : null })).post(route('links.store'), {
        preserveScroll: true,
        onSuccess: () => {
            // Uma falha do servidor volta para cá só com o aviso: o que a pessoa digitou fica, para ela tentar de novo.
            if (!props.created) return;
            form.reset();
            choosing.value = !!props.refusal.link && !props.refusal.custom;
        },
        onFinish: done,
    });
}
function submit() {
    const prices = props.standing.prices;
    if (!choosing.value || !prices || !form.ending.trim()) return send();
    ask({
        title: 'Criar o final personalizado?',
        details: [
            { label: 'Link', value: `${props.domain}/${check.value?.ending ?? form.ending.trim()}` },
            { label: 'Preço', value: `${money(prices.custom)} por mês` },
        ],
        body: 'O mês inteiro entra na fatura do dia 1º, e a cobrança se repete todo mês até você excluir o link.',
        confirm: 'Criar',
        run: send,
    });
}
/** O que a conta já criou, e quanto falta ou quanto custa. */
const summary = computed(() => {
    const { links, custom, prices, cap } = props.standing;
    if (prices) {
        return [
            `${n(links.used, 'link curto', 'links curtos')} neste mês, ${money(prices.link)} cada.`,
            custom.used ? `${n(custom.used, 'final personalizado', 'finais personalizados')}, ${money(prices.custom)} por mês cada.` : null,
            cap !== null ? `Até a primeira fatura paga, são no máximo ${n(cap, 'link', 'links')} por mês.` : null,
        ];
    }
    return [
        links.limit === null ? `${n(links.used, 'link curto', 'links curtos')} neste mês.` : `${links.used.toLocaleString('pt-BR')} de ${n(links.limit, 'link curto', 'links curtos')} neste mês.`,
        // Sem limite ou fora do plano (0), não há conta a mostrar: a opção acima já diz qual dos dois.
        custom.limit ? `${custom.used.toLocaleString('pt-BR')} de ${n(custom.limit, 'final personalizado', 'finais personalizados')}.` : null,
    ];
});

// ---------------------------------------------------------------- lista
const q = ref(props.filters.q);
const apply = (p: Record<string, unknown>) => router.get(route('links.index'), { ...props.filters, ...p } as Record<string, any>, { preserveState: true, replace: true });
let t: ReturnType<typeof setTimeout> | undefined;
watch(q, (v) => {
    clearTimeout(t);
    t = setTimeout(() => apply({ q: v }), 350);
});
const SITUATIONS = { paused: { label: 'Pausado', tone: 'warning' }, blocked: { label: 'Bloqueado', tone: 'danger' } } as const;
const hasPaused = computed(() => props.links.data.some((l) => l.situation === 'paused'));
const pausedNote = computed(() => {
    const { prices, custom } = props.standing;
    if (prices) return 'Os finais personalizados pausados não abrem nem são cobrados até a conta regularizar o pagamento.';
    if (!custom.limit) return 'O seu plano não inclui final personalizado. Os que a conta já tinha ficam pausados e voltam a abrir num plano que inclua.';
    return `O seu plano inclui ${n(custom.limit, 'final personalizado', 'finais personalizados')} por vez. Os mais antigos continuam abrindo, e os outros ficam pausados.`;
});

const { request: confirmRequest, ask } = useConfirm();
function remove(l: ShortUrl) {
    ask({
        title: 'Excluir o link curto?',
        details: [
            { label: 'Link', value: l.label },
            { label: 'Destino', value: l.url.length > 80 ? `${l.url.slice(0, 80)}…` : l.url },
        ],
        body: [
            'Ele deixa de abrir na hora. Não dá para desfazer.',
            l.custom && props.standing.prices ? 'O mês atual continua na fatura, e a cobrança para a partir do próximo.' : l.custom ? '' : props.standing.prices ? '' : 'Excluir não devolve o link ao limite do mês.',
        ],
        confirm: 'Excluir',
        danger: true,
        run: (close) => router.delete(route('links.destroy', l.id), { preserveScroll: true, onFinish: close }),
    });
}

const editing = ref<ShortUrl | null>(null);
const editOpen = computed({ get: () => !!editing.value, set: (v) => !v && !target.processing && (editing.value = null) });
const target = useForm({ url: '' });
function edit(l: ShortUrl) {
    target.defaults({ url: l.url });
    target.reset();
    target.clearErrors();
    editing.value = l;
}
const saveTarget = () => editing.value && target.put(route('links.update', editing.value.id), { preserveScroll: true, onSuccess: () => (editing.value = null) });
const menu = (l: ShortUrl): MenuItem[] => [
    { label: 'Copiar', action: () => copyText(l.link, 'Link') },
    { label: 'Trocar destino', hidden: !l.custom || !l.manages || !props.canCreate || l.situation === 'blocked', action: () => edit(l) },
    { divider: true, label: '', hidden: !l.manages },
    { label: 'Excluir', danger: true, hidden: !l.manages, action: () => remove(l) },
];
const empty = computed(() =>
    props.filters.q
        ? { title: 'Nenhum link encontrado', description: 'Tente outra parte do link ou do destino.' }
        : { title: 'Nenhum link curto', description: 'Os links que a conta criar aparecem aqui, para copiar de novo ou excluir.' },
);
</script>

<template>
    <Head title="Links curtos" />
    <AppLayout>
        <div class="ods-page">
            <UiPageHeader title="Links curtos" :description="`Encurte qualquer endereço com o ${domain}. Quem abre o link vai direto para o destino.`" />

            <UiCard v-if="canCreate" class="mb-6">
                <UiAlert v-if="closed" tone="warning" class="mb-6">
                    {{ refusal.link }}
                    <template v-if="admin" #action><UiButton variant="ghost" :href="route('settings.plan')">Ver planos</UiButton></template>
                </UiAlert>
                <UiAlert v-else-if="refusal.link" class="mb-6">{{ refusal.link }} Ainda dá para criar um com final personalizado.</UiAlert>
                <form @submit.prevent="submit">
                    <div class="flex flex-col gap-4 sm:flex-row sm:items-start">
                        <div class="min-w-0 flex-1">
                            <UiInput
                                v-model="form.url"
                                label="Endereço"
                                required
                                inputmode="url"
                                autocomplete="off"
                                autocapitalize="none"
                                spellcheck="false"
                                placeholder="Cole aqui o endereço"
                                :disabled="closed"
                                :error="form.errors.url"
                            />
                        </div>
                        <!-- Na altura do campo, abaixo do rótulo; no celular, na largura toda. -->
                        <UiButton type="submit" variant="primary" class="max-sm:w-full sm:mt-[1.625rem]" :loading="form.processing" :disabled="closed">Gerar link curto</UiButton>
                    </div>
                    <div class="mt-4">
                        <UiCheckbox v-model="choosing" label="Escolher o final do link" :description="customNote" :disabled="closed || !!refusal.custom || !!refusal.link" />
                    </div>
                    <div v-if="choosing && !closed" class="mt-4 max-w-md">
                        <UiInput
                            v-model="form.ending"
                            label="Final do link"
                            required
                            maxlength="60"
                            autocomplete="off"
                            autocapitalize="none"
                            spellcheck="false"
                            :prefix="`${domain}/`"
                            :error="form.errors.ending ?? check?.problem"
                            :help="endingHelp"
                        />
                    </div>
                </form>
                <div v-if="created" class="mt-6">
                    <UiCopyField label="Link pronto" :value="created" what="Link" openable />
                </div>
                <p class="mt-6 border-t border-outline-variant pt-4 text-sm text-on-surface-variant">{{ summary.filter(Boolean).join(' ') }}</p>
            </UiCard>

            <UiAlert v-if="hasPaused" tone="warning" class="mb-6">
                {{ pausedNote }}
                <template v-if="admin" #action><UiButton variant="ghost" :href="route('settings.plan')">Ver Plano e cobrança</UiButton></template>
            </UiAlert>
            <UiFilterBar>
                <UiSearchInput v-model="q" caption="Pesquisa" placeholder="Pesquisar links" />
            </UiFilterBar>
            <UiDataTable :meta="links.data.length || links.meta.current_page > 1 ? links.meta : null" @page="(p) => apply({ page: p })">
                <table v-if="links.data.length" class="ods-table">
                    <thead>
                        <tr>
                            <th>Link</th>
                            <th class="hidden md:table-cell">Destino</th>
                            <th class="hidden xl:table-cell">Criado por</th>
                            <th class="hidden sm:table-cell">Criado em</th>
                            <th class="w-12"><span class="sr-only">Ações</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="l in links.data" :key="l.id">
                            <!-- No celular, o link fica com o espaço que sobra, e o destino vai embaixo dele; na tela larga, o destino é a coluna que cresce. -->
                            <td class="max-md:w-full max-md:max-w-0">
                                <div class="flex min-w-0 items-center gap-1">
                                    <a v-tooltip.truncated="l.label" :href="l.link" target="_blank" rel="noopener" class="ods-row-link block min-w-0 truncate md:max-w-72">{{ l.label }}</a>
                                    <UiButton v-tooltip="'Copiar'" size="sm" variant="ghost" icon :aria-label="`Copiar ${l.label}`" @click="copyText(l.link, 'Link')"><Copy :size="20" /></UiButton>
                                    <UiBadge v-if="l.situation !== 'active'" :tone="SITUATIONS[l.situation].tone">{{ SITUATIONS[l.situation].label }}</UiBadge>
                                </div>
                                <span class="block truncate text-xs text-on-surface-variant md:hidden">{{ l.url }}</span>
                            </td>
                            <td class="hidden w-full max-w-0 md:table-cell"><span v-tooltip.truncated="l.url" class="block truncate">{{ l.url }}</span></td>
                            <td class="hidden max-w-48 xl:table-cell"><span v-tooltip.truncated="l.by ?? ''" class="block truncate">{{ l.by ?? '—' }}</span></td>
                            <td class="hidden whitespace-nowrap sm:table-cell"><UiDateCell :value="l.created_at" /></td>
                            <td><UiRowMenu :items="menu(l)" :label="`Ações para ${l.label}`" /></td>
                        </tr>
                    </tbody>
                </table>
                <UiEmptyState v-else :title="empty.title" :description="empty.description">
                    <template #icon><Link2 :size="48" /></template>
                    <UiButton v-if="filters.q" variant="secondary" @click="q = ''">Limpar pesquisa</UiButton>
                </UiEmptyState>
            </UiDataTable>
        </div>
        <UiModal v-model:open="editOpen" title="Trocar destino" size="sm" :dismissible="!target.processing">
            <form id="link-target" class="space-y-4" @submit.prevent="saveTarget">
                <p class="ods-modal-text">Quem abrir {{ editing?.label }} passa a ir para o novo endereço na hora.</p>
                <UiInput v-model="target.url" label="Endereço" required inputmode="url" autocomplete="off" autocapitalize="none" spellcheck="false" :error="target.errors.url" />
            </form>
            <template #footer>
                <UiButton variant="ghost" :disabled="target.processing" @click="editOpen = false">Cancelar</UiButton>
                <UiButton variant="primary" type="submit" form="link-target" :loading="target.processing">Salvar</UiButton>
            </template>
        </UiModal>
        <ConfirmDialog v-model:request="confirmRequest" />
    </AppLayout>
</template>
