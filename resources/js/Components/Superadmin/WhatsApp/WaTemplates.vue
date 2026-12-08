<script setup lang="ts">
import UiFilterBar from '@/Components/ui/UiFilterBar.vue';
import UiDataTable from '@/Components/ui/UiDataTable.vue';
import { computed, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { KeyRound, MessageSquareText, Plus, Sparkles } from '@/icons';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiDetail from '@/Components/ui/UiDetail.vue';
import UiDrawer from '@/Components/ui/UiDrawer.vue';
import UiRowMenu from '@/Components/ui/UiRowMenu.vue';
import UiEmptyState from '@/Components/ui/UiEmptyState.vue';
import UiIconAvatar from '@/Components/ui/UiIconAvatar.vue';
import UiTooltip from '@/Components/ui/UiTooltip.vue';
import ConfirmDialog from '@/Components/ConfirmDialog.vue';
import { useConfirm } from '@/composables/useConfirm';
import SearchInput from '@/Components/Superadmin/SearchInput.vue';
import ViewPills from '@/Components/Superadmin/ViewPills.vue';
import { formatDate, formatDateTime, relativeTime } from '@/lib/format';
import WaPreview from './WaPreview.vue';
import { QUALITY, TEMPLATE_TONE, type WaAction, type WaTemplate } from './types';

/** Lista de modelos com filtros por situação, busca, prévia, editar/duplicar e excluir. */
const props = defineProps<{ templates: WaTemplate[]; actions: WaAction[]; configured: boolean; missingRecommended: number }>();
const emit = defineEmits<{ create: []; edit: [t: WaTemplate]; duplicate: [t: WaTemplate]; recommended: [] }>();

const view = ref('all');
const q = ref('');
const GROUPS: Record<string, string[]> = { approved: ['APPROVED'], pending: ['PENDING', 'IN_APPEAL'], rejected: ['REJECTED'], paused: ['PAUSED', 'DISABLED', 'LIMIT_EXCEEDED', 'LOCKED', 'ARCHIVED'] };
const live = computed(() => props.templates.filter((t) => t.status !== 'DELETED'));
const count = (k: string) => live.value.filter((t) => GROUPS[k].includes(t.status)).length;
const views = computed(() => [
    { key: 'all', label: 'Todos', count: live.value.length },
    { key: 'approved', label: 'Aprovados', count: count('approved') },
    { key: 'pending', label: 'Em análise', count: count('pending') },
    { key: 'rejected', label: 'Rejeitados', count: count('rejected') },
    { key: 'paused', label: 'Pausados ou desativados', count: count('paused') },
]);
const rows = computed(() => {
    const term = q.value.trim().toLowerCase();
    return live.value.filter((t) => (view.value === 'all' || GROUPS[view.value].includes(t.status)) && (!term || t.name.includes(term) || t.preview.body.toLowerCase().includes(term)));
});
const actionLabel = (key: string) => props.actions.find((a) => a.key === key)?.label ?? key;
/** Sob o nome, o que as colunas escondidas mostrariam (categoria e atualização até o xl; qualidade e uso até o 2xl). */
const usedLabel = (t: WaTemplate) => (t.used_by.length ? `usado em ${t.used_by.length === 1 ? '1 ação' : `${t.used_by.length} ações`}` : 'sem ação');
const qualityLabel = (t: WaTemplate) => (t.quality && t.quality_label ? `qualidade ${t.quality_label.toLowerCase()}` : null);
const metaFull = (t: WaTemplate) => [t.category_label, qualityLabel(t), usedLabel(t), t.updated_at ? relativeTime(t.updated_at) : null].filter(Boolean).join(' · ');
const metaWide = (t: WaTemplate) => [qualityLabel(t), usedLabel(t)].filter(Boolean).join(' · ');

const viewing = ref<WaTemplate | null>(null);
const viewOpen = computed({ get: () => !!viewing.value, set: (v) => !v && (viewing.value = null) });
// Excluir na Meta não tem volta: confirma (ConfirmDialog) com o que deixa de sair.
const { request: confirmRequest, ask } = useConfirm();
function remove(t: WaTemplate) {
    ask({
        title: `Excluir ${t.name}?`,
        details: [
            { label: 'Idioma', value: t.language_label },
            { label: 'Usado em', value: t.used_by.length ? t.used_by.map(actionLabel).join(', ') : 'nenhuma ação' },
        ],
        body: [
            'O modelo é excluído na Meta neste idioma e as ações que o usam deixam de enviar pelo WhatsApp (o e-mail continua).',
            t.status === 'APPROVED' ? 'A Meta não deixa criar outro modelo com o mesmo nome por 30 dias.' : '',
        ],
        confirm: 'Excluir modelo',
        danger: true,
        run: (done) => router.delete(route('superadmin.whatsapp.templates.destroy', t.id), { preserveScroll: true, onFinish: () => (done(), (viewing.value = null)) }),
    });
}
/** Dica dos botões que dependem da conexão com a Meta. */
const NOT_CONNECTED = 'Conecte o WhatsApp na aba Conexão para criar modelos.';
const editable = (t: WaTemplate) => !!t.form && ['APPROVED', 'REJECTED', 'PAUSED'].includes(t.status);
const menu = (t: WaTemplate) => [
    { label: 'Ver modelo', action: () => (viewing.value = t) },
    { label: 'Editar', hidden: !editable(t), action: () => emit('edit', t) },
    { label: 'Duplicar', hidden: !t.form, action: () => emit('duplicate', t) },
    { divider: true, label: '' },
    { label: 'Excluir', danger: true, disabled: t.status === 'DISABLED', action: () => remove(t) },
];
</script>

<template>
    <div>
        <UiFilterBar>
            <SearchInput caption="Pesquisa" v-model="q" placeholder="Nome ou texto" />
            <ViewPills v-model="view" :views="views" />
            <div v-if="missingRecommended" class="ods-filter-actions">
                <UiTooltip :text="configured ? null : NOT_CONNECTED" class="max-sm:flex-1">
                    <UiButton :disabled="!configured" @click="emit('recommended')"><Sparkles :size="18" />Criar recomendados ({{ missingRecommended }})</UiButton>
                </UiTooltip>
            </div>
        </UiFilterBar>

        <UiDataTable>
            <table v-if="rows.length" class="ods-table">
                <thead><tr><th>Modelo</th><th class="hidden xl:table-cell">Categoria</th><th>Situação</th><th class="hidden 2xl:table-cell">Qualidade</th><th class="hidden 2xl:table-cell">Usado em</th><th class="hidden xl:table-cell">Atualizado</th><th class="w-12"><span class="sr-only">Ações</span></th></tr></thead>
                <tbody>
                    <tr v-for="t in rows" :key="t.id">
                        <td class="w-full max-w-0">
                            <button type="button" class="flex w-full items-center gap-3 text-left" @click="viewing = t">
                                <UiIconAvatar :icon="t.category === 'AUTHENTICATION' ? KeyRound : MessageSquareText" :color-index="t.id" size="md" />
                                <span class="min-w-0">
                                    <span class="block truncate font-medium hover:underline">{{ t.name }}</span>
                                    <span class="block truncate text-xs text-on-surface-variant">{{ t.language_label }} · {{ t.preview.body }}</span>
                                    <span class="block truncate text-xs text-on-surface-variant xl:hidden">{{ metaFull(t) }}</span>
                                    <span class="hidden truncate text-xs text-on-surface-variant xl:block 2xl:hidden">{{ metaWide(t) }}</span>
                                </span>
                            </button>
                        </td>
                        <td class="hidden xl:table-cell"><UiBadge :tone="t.category === 'MARKETING' ? 'warning' : 'neutral'">{{ t.category_label }}</UiBadge></td>
                        <td>
                            <UiTooltip v-if="t.rejected_reason || t.status_detail" :text="[t.rejected_reason, t.status_detail].filter(Boolean).join(' · ')">
                                <UiBadge :tone="TEMPLATE_TONE[t.status] ?? 'neutral'" class="whitespace-nowrap">{{ t.status_label }}</UiBadge>
                            </UiTooltip>
                            <UiBadge v-else :tone="TEMPLATE_TONE[t.status] ?? 'neutral'" class="whitespace-nowrap">{{ t.status_label }}</UiBadge>
                        </td>
                        <td class="hidden 2xl:table-cell"><UiBadge v-if="t.quality" :tone="QUALITY[t.quality]?.tone ?? 'neutral'">{{ t.quality_label }}</UiBadge><span v-else class="text-xs text-on-surface-variant">—</span></td>
                        <td class="hidden 2xl:table-cell">
                            <div class="flex max-w-[220px] flex-wrap gap-1">
                                <UiBadge v-for="a in t.used_by" :key="a" tone="accent">{{ actionLabel(a) }}</UiBadge>
                                <span v-if="!t.used_by.length" class="text-xs text-on-surface-variant">—</span>
                            </div>
                        </td>
                        <td class="hidden whitespace-nowrap text-on-surface-variant xl:table-cell" v-tooltip="formatDate(t.updated_at)">{{ t.updated_at ? relativeTime(t.updated_at) : '—' }}</td>
                        <td><UiRowMenu :items="menu(t)" :label="`Ações para ${t.name}`" /></td>
                    </tr>
                </tbody>
            </table>
            <UiEmptyState v-else :title="live.length ? 'Nenhum modelo neste filtro' : 'Nenhum modelo ainda'" :description="live.length ? 'Troque o filtro ou a busca.' : 'Crie os modelos recomendados com um clique (a Meta aprova em minutos a algumas horas) ou crie o seu.'">
                <div v-if="!live.length" class="flex flex-wrap justify-center gap-2">
                    <UiTooltip :text="configured ? null : NOT_CONNECTED">
                        <UiButton variant="primary" :disabled="!configured" @click="emit('recommended')"><Sparkles :size="18" />Criar modelos recomendados</UiButton>
                    </UiTooltip>
                    <UiTooltip :text="configured ? null : NOT_CONNECTED">
                        <UiButton :disabled="!configured" @click="emit('create')"><Plus :size="18" />Novo modelo</UiButton>
                    </UiTooltip>
                </div>
            </UiEmptyState>
        </UiDataTable>
        <p class="mt-3 text-xs text-on-surface-variant">Só modelos aprovados são enviados. A Meta avisa pelo webhook quando aprova, recusa, pausa ou muda a categoria de um modelo.</p>

        <UiDrawer v-model:open="viewOpen" :title="viewing?.name ?? 'Modelo'">
            <div v-if="viewing" class="space-y-5">
                <div class="flex flex-wrap items-center gap-2">
                    <UiBadge :tone="TEMPLATE_TONE[viewing.status] ?? 'neutral'">{{ viewing.status_label }}</UiBadge>
                    <UiBadge>{{ viewing.category_label }}</UiBadge>
                    <UiBadge v-if="viewing.quality" :tone="QUALITY[viewing.quality]?.tone ?? 'neutral'">Qualidade {{ viewing.quality_label?.toLowerCase() }}</UiBadge>
                    <span class="text-xs text-on-surface-variant">{{ viewing.language_label }}</span>
                </div>
                <p v-if="viewing.rejected_reason" class="text-sm text-danger-600">Motivo da recusa: {{ viewing.rejected_reason }}</p>
                <p v-if="viewing.status_detail" class="text-sm text-on-surface-variant">{{ viewing.status_detail }}</p>
                <WaPreview :preview="viewing.preview" :auth="viewing.category === 'AUTHENTICATION'" />
                <dl class="space-y-2 text-sm">
                    <UiDetail v-if="viewing.parameters.length" stacked label="Parâmetros" :value="viewing.parameters.map((p) => p.label).join(', ')" />
                    <UiDetail stacked label="Usado em" :value="viewing.used_by.length ? viewing.used_by.map(actionLabel).join(', ') : 'nenhuma ação'" />
                    <UiDetail v-if="viewing.meta_id" stacked label="ID na Meta"><span class="text-xs font-medium">{{ viewing.meta_id }}</span></UiDetail>
                    <UiDetail stacked label="Atualizado" :value="formatDateTime(viewing.updated_at)" />
                </dl>
                <p v-if="!viewing.form" class="text-xs text-on-surface-variant">Este modelo usa recursos que o editor não monta (mídia, vários botões ou outro link): edite-o pelo WhatsApp Manager.</p>
            </div>
            <template v-if="viewing" #footer>
                <UiButton variant="secondary-danger" class="sm:mr-auto" :disabled="viewing.status === 'DISABLED'" @click="remove(viewing)">Excluir</UiButton>
                <UiButton v-if="viewing.form" @click="emit('duplicate', viewing)">Duplicar</UiButton>
                <UiButton v-if="editable(viewing)" variant="primary" @click="emit('edit', viewing)">Editar</UiButton>
            </template>
        </UiDrawer>

        <ConfirmDialog v-model:request="confirmRequest" />
    </div>
</template>
