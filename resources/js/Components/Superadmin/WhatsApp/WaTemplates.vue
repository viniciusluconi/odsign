<script setup lang="ts">
import UiFilterBar from '@/Components/ui/UiFilterBar.vue';
import UiDataTable from '@/Components/ui/UiDataTable.vue';
import { computed, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { KeyRound, MessageSquareText, MoreVertical, Plus, Sparkles } from '@/icons';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiDrawer from '@/Components/ui/UiDrawer.vue';
import UiDropdown from '@/Components/ui/UiDropdown.vue';
import UiEmptyState from '@/Components/ui/UiEmptyState.vue';
import UiIconAvatar from '@/Components/ui/UiIconAvatar.vue';
import UiModal from '@/Components/ui/UiModal.vue';
import UiTooltip from '@/Components/ui/UiTooltip.vue';
import SearchInput from '@/Components/Superadmin/SearchInput.vue';
import ViewPills from '@/Components/Superadmin/ViewPills.vue';
import { formatDate, relativeTime } from '@/lib/format';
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
const removing = ref<WaTemplate | null>(null);
const removeOpen = computed({ get: () => !!removing.value, set: (v) => !v && (removing.value = null) });
const busy = ref(false);
function remove() {
    if (!removing.value) return;
    router.delete(route('superadmin.whatsapp.templates.destroy', removing.value.id), {
        preserveScroll: true,
        onStart: () => (busy.value = true),
        onFinish: () => ((busy.value = false), (removing.value = null), (viewing.value = null)),
    });
}
const editable = (t: WaTemplate) => !!t.form && ['APPROVED', 'REJECTED', 'PAUSED'].includes(t.status);
const menu = (t: WaTemplate) => [
    { label: 'Ver modelo', action: () => (viewing.value = t) },
    { label: 'Editar', hidden: !editable(t), action: () => emit('edit', t) },
    { label: 'Duplicar como novo', hidden: !t.form, action: () => emit('duplicate', t) },
    { divider: true, label: '' },
    { label: 'Excluir', danger: true, disabled: t.status === 'DISABLED', action: () => (removing.value = t) },
];
</script>

<template>
    <div>
        <UiFilterBar class="mb-4">
            <SearchInput v-model="q" placeholder="Nome ou texto" width="w-full sm:w-72" />
            <ViewPills v-model="view" :views="views" />
            <UiButton v-if="missingRecommended" class="sm:ml-auto" :disabled="!configured" @click="emit('recommended')"><Sparkles :size="20" />Criar recomendados ({{ missingRecommended }})</UiButton>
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
                                    <span class="block truncate text-xs text-ink-700">{{ t.language_label }} · {{ t.preview.body }}</span>
                                    <span class="block truncate text-xs text-ink-500 xl:hidden">{{ metaFull(t) }}</span>
                                    <span class="hidden truncate text-xs text-ink-500 xl:block 2xl:hidden">{{ metaWide(t) }}</span>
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
                        <td class="hidden 2xl:table-cell"><UiBadge v-if="t.quality" :tone="QUALITY[t.quality]?.tone ?? 'neutral'">{{ t.quality_label }}</UiBadge><span v-else class="text-xs text-ink-500">—</span></td>
                        <td class="hidden 2xl:table-cell">
                            <div class="flex max-w-[220px] flex-wrap gap-1">
                                <UiBadge v-for="a in t.used_by" :key="a" tone="accent">{{ actionLabel(a) }}</UiBadge>
                                <span v-if="!t.used_by.length" class="text-xs text-ink-500">—</span>
                            </div>
                        </td>
                        <td class="hidden whitespace-nowrap text-ink-700 xl:table-cell" v-tooltip="formatDate(t.updated_at)">{{ t.updated_at ? relativeTime(t.updated_at) : '—' }}</td>
                        <td><UiDropdown :items="menu(t)"><button type="button" class="rounded-sm p-2 hover:bg-ink-050" :aria-label="`Ações para ${t.name}`"><MoreVertical :size="24" /></button></UiDropdown></td>
                    </tr>
                </tbody>
            </table>
            <UiEmptyState v-else :title="live.length ? 'Nenhum modelo neste filtro' : 'Nenhum modelo ainda'" :description="live.length ? 'Troque o filtro ou a busca.' : 'Crie os modelos recomendados com um clique (a Meta aprova em minutos a algumas horas) ou crie o seu.'">
                <div v-if="!live.length" class="flex flex-wrap justify-center gap-2">
                    <UiButton variant="primary" :disabled="!configured" @click="emit('recommended')"><Sparkles :size="20" />Criar modelos recomendados</UiButton>
                    <UiButton :disabled="!configured" @click="emit('create')"><Plus :size="20" />Novo modelo</UiButton>
                </div>
            </UiEmptyState>
        </UiDataTable>
        <p class="mt-3 text-xs text-ink-700">Só modelos aprovados são enviados. A Meta avisa pelo webhook quando aprova, recusa, pausa ou muda a categoria de um modelo.</p>

        <UiDrawer v-model:open="viewOpen" :title="viewing?.name ?? 'Modelo'">
            <div v-if="viewing" class="space-y-5">
                <div class="flex flex-wrap items-center gap-2">
                    <UiBadge :tone="TEMPLATE_TONE[viewing.status] ?? 'neutral'">{{ viewing.status_label }}</UiBadge>
                    <UiBadge>{{ viewing.category_label }}</UiBadge>
                    <UiBadge v-if="viewing.quality" :tone="QUALITY[viewing.quality]?.tone ?? 'neutral'">Qualidade {{ viewing.quality_label?.toLowerCase() }}</UiBadge>
                    <span class="text-xs text-ink-700">{{ viewing.language_label }}</span>
                </div>
                <p v-if="viewing.rejected_reason" class="text-sm text-danger-600">Motivo da recusa: {{ viewing.rejected_reason }}</p>
                <p v-if="viewing.status_detail" class="text-sm text-ink-700">{{ viewing.status_detail }}</p>
                <WaPreview :preview="viewing.preview" :auth="viewing.category === 'AUTHENTICATION'" />
                <dl class="space-y-2 text-sm">
                    <div v-if="viewing.parameters.length"><dt class="text-xs text-ink-700">Parâmetros</dt><dd>{{ viewing.parameters.map((p) => p.label).join(', ') }}</dd></div>
                    <div><dt class="text-xs text-ink-700">Usado em</dt><dd>{{ viewing.used_by.length ? viewing.used_by.map(actionLabel).join(', ') : 'nenhuma ação' }}</dd></div>
                    <div v-if="viewing.meta_id"><dt class="text-xs text-ink-700">ID na Meta</dt><dd class="font-medium tabular-nums text-xs">{{ viewing.meta_id }}</dd></div>
                    <div><dt class="text-xs text-ink-700">Atualizado</dt><dd>{{ formatDate(viewing.updated_at) }}</dd></div>
                </dl>
                <p v-if="!viewing.form" class="text-xs text-ink-700">Este modelo usa recursos que o editor não monta (mídia, vários botões ou outro link): edite-o pelo WhatsApp Manager.</p>
            </div>
            <template v-if="viewing" #footer>
                <UiButton variant="secondary-danger" class="sm:mr-auto" :disabled="viewing.status === 'DISABLED'" @click="removing = viewing">Excluir</UiButton>
                <UiButton v-if="viewing.form" @click="emit('duplicate', viewing)">Duplicar</UiButton>
                <UiButton v-if="editable(viewing)" variant="primary" @click="emit('edit', viewing)">Editar</UiButton>
            </template>
        </UiDrawer>

        <UiModal v-model:open="removeOpen" :title="`Excluir ${removing?.name ?? ''}?`" size="sm">
            <div class="space-y-2 text-sm">
                <p>O modelo é excluído na Meta neste idioma e as ações que o usam deixam de enviar pelo WhatsApp (o e-mail continua).</p>
                <p v-if="removing?.status === 'APPROVED'" class="text-warning-600">A Meta não deixa criar outro modelo com o mesmo nome por 30 dias.</p>
            </div>
            <template #footer>
                <UiButton variant="ghost" @click="removing = null">Cancelar</UiButton>
                <UiButton variant="danger" :loading="busy" @click="remove">Excluir modelo</UiButton>
            </template>
        </UiModal>
    </div>
</template>
