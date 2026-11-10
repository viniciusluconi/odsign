<script setup lang="ts">
import UiFilterBar from '@/Components/ui/UiFilterBar.vue';
import UiDataTable from '@/Components/ui/UiDataTable.vue';
import { computed, ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { MoreVertical, Package, Plus } from '@lucide/vue';
import SuperadminLayout from '@/Layouts/SuperadminLayout.vue';
import StatCard from '@/Components/StatCard.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiIconAvatar from '@/Components/ui/UiIconAvatar.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiDrawer from '@/Components/ui/UiDrawer.vue';
import UiDropdown from '@/Components/ui/UiDropdown.vue';
import UiEmptyState from '@/Components/ui/UiEmptyState.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiSelect from '@/Components/ui/UiSelect.vue';
import UiSwitch from '@/Components/ui/UiSwitch.vue';
import ViewPills from '@/Components/Superadmin/ViewPills.vue';
import { useFeature } from '@/composables/useFeature';
import { money } from '@/lib/format';

interface P { id: number; name: string; price: string; monthly: number; cycle: string; max_users: number | null; max_envelopes_month: number | null; max_storage_mb: number | null; max_whatsapp_month: number | null; active: boolean; accounts_count: number; features: Record<string, boolean>; deleted: boolean }
const props = defineProps<{
    plans: P[];
    features: { key: string; name: string; default_enabled: boolean }[];
    view: string;
    counts: Record<string, number>;
    kpis: { active: number; accounts: number; without_plan: number; forecast: number; ticket: number };
}>();
const { has } = useFeature();
const drawer = ref(false);
const editing = ref<P | null>(null);
const form = useForm({ name: '', price: 0 as number | string, cycle: 'monthly', max_users: null as number | null, max_envelopes_month: null as number | null, max_storage_mb: null as number | null, max_whatsapp_month: 0 as number | null | '', active: true, features: {} as Record<string, string> });
function open(p?: P) {
    editing.value = p ?? null;
    form.defaults({
        name: p?.name ?? '', price: p ? Number(p.price) : 0, cycle: p?.cycle ?? 'monthly', max_users: p?.max_users ?? null, max_envelopes_month: p?.max_envelopes_month ?? null, max_storage_mb: p?.max_storage_mb ?? null,
        // Novo plano começa sem WhatsApp (0); vazio = ilimitado, como os demais limites.
        max_whatsapp_month: p ? p.max_whatsapp_month : 0, active: p?.active ?? true,
        features: Object.fromEntries(props.features.map((f) => [f.key, p && f.key in (p.features ?? {}) ? (p.features[f.key] ? 'on' : 'off') : 'inherit'])),
    });
    form.reset();
    form.clearErrors();
    drawer.value = true;
}
function submit() {
    const o = { preserveScroll: true, onSuccess: () => (drawer.value = false) };
    form.transform((d) => ({ ...d, max_whatsapp_month: d.max_whatsapp_month === '' ? null : d.max_whatsapp_month, features: Object.fromEntries(Object.entries(d.features).map(([k, v]) => [k, v === 'inherit' ? null : v === 'on'])) }));
    if (editing.value) form.put(route('superadmin.plans.update', editing.value.id), o);
    else form.post(route('superadmin.plans.store'), o);
}
/** Liga/desliga a venda do plano sem abrir a gaveta (funcionalidades ficam como estão). */
function toggleActive(p: P) {
    const { name, price, cycle, max_users, max_envelopes_month, max_storage_mb, max_whatsapp_month } = p;
    router.put(route('superadmin.plans.update', p.id), { name, price, cycle, max_users, max_envelopes_month, max_storage_mb, max_whatsapp_month, active: !p.active }, { preserveScroll: true });
}
const view = computed({ get: () => props.view, set: (v: string) => router.get(route('superadmin.plans.index'), v === 'all' ? {} : { view: v }, { preserveState: true, replace: true }) });
const views = computed(() => [
    { key: 'all', label: 'Todos', count: props.counts.all },
    { key: 'active', label: 'À venda', count: props.counts.active },
    { key: 'inactive', label: 'Fora de venda', count: props.counts.inactive },
    { key: 'deleted', label: 'Lixeira', count: props.counts.deleted },
]);
const menu = (p: P) =>
    p.deleted
        ? [{ label: 'Restaurar', action: () => router.post(route('superadmin.plans.restore', p.id), {}, { preserveScroll: true }) }]
        : [
              { label: 'Editar', action: () => open(p) },
              { label: 'Ver contas neste plano', hidden: !has('superadmin.accounts'), action: () => router.visit(route('superadmin.accounts.index', { plan: p.id })) },
              { label: p.active ? 'Tirar de venda' : 'Colocar à venda', action: () => toggleActive(p) },
              { divider: true, label: '' },
              { label: 'Excluir', danger: true, action: () => router.delete(route('superadmin.plans.destroy', p.id), { preserveScroll: true }) },
          ];
const lim = (v: number | null, unit = '') => (v === null ? '∞' : `${v.toLocaleString('pt-BR')}${unit}`);
const included = (p: P) => Object.entries(p.features ?? {}).filter(([, v]) => v).map(([k]) => props.features.find((f) => f.key === k)?.name ?? k);
const excluded = (p: P) => Object.entries(p.features ?? {}).filter(([, v]) => !v).map(([k]) => props.features.find((f) => f.key === k)?.name ?? k);
const FEATURE_OPTS = [
    { value: 'inherit', label: 'Padrão' },
    { value: 'on', label: 'Incluída' },
    { value: 'off', label: 'Não incluída' },
];
</script>

<template>
    <Head title="Planos" />
    <SuperadminLayout title="Planos">
        <template #actions><UiButton variant="primary" @click="open()"><Plus :size="16" />Novo plano</UiButton></template>

        <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <StatCard label="Planos à venda" :value="kpis.active" :detail="`${counts.all - kpis.active} fora de venda`" />
            <StatCard label="Contas com plano" :value="kpis.accounts" :detail="`${kpis.without_plan} conta(s) sem plano`" :href="has('superadmin.accounts') ? route('superadmin.accounts.index') : undefined" />
            <StatCard label="Receita prevista/mês" :value="money(kpis.forecast)" detail="preço de tabela × contas (anuais ÷ 12)" tone="accent" />
            <StatCard label="Ticket médio" :value="money(kpis.ticket)" detail="por conta com plano, ao mês" />
        </div>

        <UiFilterBar class="mb-4"><ViewPills v-model="view" :views="views" /></UiFilterBar>

        <UiDataTable>
            <table v-if="plans.length" class="ods-table">
                <thead><tr><th>Plano</th><th class="text-right">Preço</th><th>Limites</th><th>Funcionalidades</th><th class="text-right">Contas</th><th>Situação</th><th class="w-12"></th></tr></thead>
                <tbody>
                    <tr v-for="p in plans" :key="p.id" :class="{ 'opacity-60': p.deleted }">
                        <td>
                            <button type="button" class="flex items-center gap-3 text-left" :disabled="p.deleted" @click="open(p)">
                                <UiIconAvatar :icon="Package" :color-index="p.id" size="md" />
                                <span><span class="block font-medium hover:underline">{{ p.name }}</span><span class="block text-xs text-ink-700">{{ p.cycle === 'yearly' ? 'Anual' : 'Mensal' }}</span></span>
                            </button>
                        </td>
                        <td class="text-right whitespace-nowrap">
                            <span class="font-medium tabular-nums">{{ money(p.price) }}</span><span class="text-xs text-ink-700">/{{ p.cycle === 'yearly' ? 'ano' : 'mês' }}</span>
                            <span v-if="p.cycle === 'yearly'" class="block text-xs text-ink-500">≈ {{ money(p.monthly) }}/mês</span>
                        </td>
                        <td class="text-xs whitespace-nowrap text-ink-700">
                            <span class="block">{{ lim(p.max_users) }} usuário(s)</span>
                            <span class="block">{{ lim(p.max_envelopes_month) }} envelope(s)/mês</span>
                            <span class="block">{{ lim(p.max_storage_mb, ' MB') }} de armazenamento</span>
                            <span class="block">{{ p.max_whatsapp_month === 0 ? 'sem WhatsApp' : `${lim(p.max_whatsapp_month)} WhatsApp/mês` }}</span>
                        </td>
                        <td>
                            <div class="flex max-w-xs flex-wrap gap-1">
                                <UiBadge v-for="n in included(p)" :key="`i-${n}`" tone="success">{{ n }}</UiBadge>
                                <UiBadge v-for="n in excluded(p)" :key="`e-${n}`" tone="neutral"><s>{{ n }}</s></UiBadge>
                                <span v-if="!included(p).length && !excluded(p).length" class="text-xs text-ink-500">padrão global</span>
                            </div>
                        </td>
                        <td class="text-right tabular-nums">
                            <Link v-if="has('superadmin.accounts') && p.accounts_count" :href="route('superadmin.accounts.index', { plan: p.id })" class="hover:underline">{{ p.accounts_count }}</Link>
                            <span v-else>{{ p.accounts_count }}</span>
                        </td>
                        <td><UiBadge :tone="p.deleted ? 'neutral' : p.active ? 'success' : 'warning'">{{ p.deleted ? 'Excluído' : p.active ? 'À venda' : 'Fora de venda' }}</UiBadge></td>
                        <td><UiDropdown :items="menu(p)"><button type="button" class="rounded-sm p-2 hover:bg-ink-050" :aria-label="`Ações para ${p.name}`"><MoreVertical :size="20" /></button></UiDropdown></td>
                    </tr>
                </tbody>
            </table>
            <UiEmptyState v-else title="Nenhum plano aqui" :description="view === 'deleted' ? 'A lixeira está vazia.' : 'Crie planos com preço, ciclo, limites e funcionalidades.'">
                <UiButton v-if="view !== 'deleted'" variant="primary" @click="open()"><Plus :size="16" />Novo plano</UiButton>
            </UiEmptyState>
        </UiDataTable>
        <p class="mt-3 text-xs text-ink-700">Planos fora de venda continuam valendo para as contas que já os usam. Limites vazios = ilimitado.</p>

        <UiDrawer v-model:open="drawer" :title="editing ? `Editar plano · ${editing.name}` : 'Novo plano'" wide>
            <form id="p-form" class="space-y-5" @submit.prevent="submit">
                <UiInput v-model="form.name" label="Nome" required :error="form.errors.name" />
                <div class="grid grid-cols-2 gap-3"><UiInput v-model="form.price" type="number" step="0.01" min="0" label="Preço (R$)" required :error="form.errors.price" /><UiSelect v-model="form.cycle" label="Ciclo" :options="[{ value: 'monthly', label: 'Mensal' }, { value: 'yearly', label: 'Anual' }]" /></div>
                <fieldset>
                    <legend class="ods-label">Limites (vazio = ilimitado)</legend>
                    <div class="grid grid-cols-3 gap-2"><UiInput v-model.number="form.max_users" type="number" min="0" label="Usuários" size="sm" /><UiInput v-model.number="form.max_envelopes_month" type="number" min="0" label="Envelopes/mês" size="sm" /><UiInput v-model.number="form.max_storage_mb" type="number" min="0" label="Armaz. (MB)" size="sm" /></div>
                </fieldset>
                <fieldset class="rounded-sm border border-ink-100 p-3">
                    <legend class="ods-label px-1">Envios pelo WhatsApp</legend>
                    <div class="flex flex-wrap items-start gap-4">
                        <UiInput v-model.number="form.max_whatsapp_month" type="number" min="0" label="Mensagens por mês" size="sm" class="w-44" :error="form.errors.max_whatsapp_month" />
                        <p class="min-w-[220px] flex-1 pt-6 text-xs text-ink-700">0 = não incluído · vazio = ilimitado. Contam convites, lembretes, avisos de expiração e conclusão e o código do signatário, enviados pelo WhatsApp da plataforma. Confirmação do celular e recuperação de senha não contam.</p>
                    </div>
                </fieldset>
                <UiSwitch v-model="form.active" label="À venda" description="Disponível para novas assinaturas." />
                <fieldset class="border-t border-ink-100 pt-4">
                    <legend class="ods-label">Funcionalidades incluídas</legend>
                    <ul class="divide-y divide-ink-100 rounded-sm border border-ink-100">
                        <li v-for="f in features" :key="f.key" class="flex items-center justify-between gap-3 px-3 py-2">
                            <span class="text-sm">{{ f.name }}<span v-if="form.features[f.key] === 'inherit'" class="ml-1 text-xs text-ink-500">({{ f.default_enabled ? 'ligada' : 'desligada' }} no global)</span></span>
                            <div class="flex shrink-0 rounded-sm bg-ink-050 p-0.5" role="radiogroup" :aria-label="f.name">
                                <button
                                    v-for="o in FEATURE_OPTS"
                                    :key="o.value"
                                    type="button"
                                    role="radio"
                                    :aria-checked="form.features[f.key] === o.value"
                                    class="rounded-sm px-2.5 py-1 text-xs"
                                    :class="form.features[f.key] === o.value ? 'bg-white font-medium text-ink-900' : 'text-ink-700 hover:text-ink-900'"
                                    @click="form.features[f.key] = o.value"
                                >
                                    {{ o.label }}
                                </button>
                            </div>
                        </li>
                    </ul>
                </fieldset>
            </form>
            <template #footer><UiButton variant="ghost" @click="drawer = false">Cancelar</UiButton><UiButton variant="primary" type="submit" form="p-form" :loading="form.processing">Salvar</UiButton></template>
        </UiDrawer>
    </SuperadminLayout>
</template>
