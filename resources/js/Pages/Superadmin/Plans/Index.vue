<script setup lang="ts">
import UiFilterBar from '@/Components/ui/UiFilterBar.vue';
import UiDataTable from '@/Components/ui/UiDataTable.vue';
import { computed, ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { MoreVertical, Package, Plus } from '@/icons';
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
import UiTextarea from '@/Components/ui/UiTextarea.vue';
import ViewPills from '@/Components/Superadmin/ViewPills.vue';
import PageTabs from '@/Components/Superadmin/PageTabs.vue';
import { planTabs } from '@/Components/Superadmin/planTabs';
import { useFeature } from '@/composables/useFeature';
import { money } from '@/lib/format';

interface P {
    id: number;
    name: string;
    price: string;
    monthly: number;
    effective: number;
    discount_pct: number;
    trial_days: number;
    // Plano gratuito de entrada: por quantos dias vale para a conta (null nos pagos e no Interno).
    free_days: number | null;
    cycle: string;
    max_users: number | null;
    max_envelopes_month: number | null;
    max_whatsapp_month: number | null;
    max_sms_month: number | null;
    active: boolean;
    accounts_count: number;
    features: Record<string, boolean>;
    deleted: boolean;
    is_public: boolean;
    purchasable: boolean;
    sort_order: number;
    badge: string | null;
    description: string | null;
    benefits: string[] | null;
    cta_label: string | null;
    monthly_plan_id: number | null;
}
const props = defineProps<{
    plans: P[];
    // base: em todos os planos (FeatureManager::BASE), fora dos ajustes por plano.
    features: { key: string; name: string; default_enabled: boolean; base: boolean }[];
    monthlyPlans: { id: number; name: string; price: string }[];
    siteUrl: string | null;
    view: string;
    counts: Record<string, number>;
    kpis: { active: number; accounts: number; without_plan: number; forecast: number; ticket: number };
}>();
const { has } = useFeature();
const drawer = ref(false);
const editing = ref<P | null>(null);
const form = useForm({
    name: '',
    price: 0 as number | string,
    // Desconto em % sobre o preço e dias de teste grátis (0 = sem teste).
    discount_pct: 0 as number | string,
    trial_days: 0 as number | string,
    cycle: 'monthly',
    max_users: null as number | null,
    max_envelopes_month: null as number | null,
    max_whatsapp_month: 0 as number | null | '',
    max_sms_month: 0 as number | null | '',
    active: true,
    features: {} as Record<string, string>,
    // Site e contratação
    is_public: false,
    purchasable: true,
    sort_order: 0 as number | string,
    badge: '',
    description: '',
    benefits: '',
    cta_label: '',
    monthly_plan_id: '' as number | string,
});
const BADGES = ['Mais popular', 'Melhor custo-benefício', 'Recomendado'];
function open(p?: P) {
    editing.value = p ?? null;
    form.defaults({
        name: p?.name ?? '', price: p ? Number(p.price) : 0, discount_pct: p?.discount_pct ?? 0, trial_days: p && Number(p.price) <= 0 ? p.trial_days || 30 : (p?.trial_days ?? 0), cycle: p?.cycle ?? 'monthly', max_users: p?.max_users ?? null, max_envelopes_month: p?.max_envelopes_month ?? null,
        // Novo plano começa sem WhatsApp e sem SMS (0); vazio = ilimitado, como os demais limites.
        max_whatsapp_month: p ? p.max_whatsapp_month : 0, max_sms_month: p ? p.max_sms_month : 0, active: p?.active ?? true,
        features: Object.fromEntries(planFeatures.value.map((f) => [f.key, p && f.key in (p.features ?? {}) ? (p.features[f.key] ? 'on' : 'off') : 'inherit'])),
        is_public: p?.is_public ?? false,
        purchasable: p?.purchasable ?? true,
        sort_order: p?.sort_order ?? 0,
        badge: p?.badge ?? '',
        description: p?.description ?? '',
        benefits: (p?.benefits ?? []).join('\n'),
        cta_label: p?.cta_label ?? '',
        monthly_plan_id: p?.monthly_plan_id ?? '',
    });
    form.reset();
    form.clearErrors();
    drawer.value = true;
}
function submit() {
    const o = { preserveScroll: true, onSuccess: () => (drawer.value = false) };
    form.transform((d) => ({
        ...d,
        // Plano gratuito não tem desconto; nele, os dias são a duração (padrão 30).
        discount_pct: Number(d.price) > 0 ? Number(d.discount_pct) || 0 : 0,
        trial_days: Number(d.price) > 0 ? Number(d.trial_days) || 0 : Number(d.trial_days) || 30,
        max_whatsapp_month: d.max_whatsapp_month === '' ? null : d.max_whatsapp_month,
        max_sms_month: d.max_sms_month === '' ? null : d.max_sms_month,
        features: Object.fromEntries(Object.entries(d.features).map(([k, v]) => [k, v === 'inherit' ? null : v === 'on'])),
        sort_order: d.sort_order === '' ? 0 : Number(d.sort_order),
        badge: d.badge.trim() || null,
        description: d.description.trim() || null,
        cta_label: d.cta_label.trim() || null,
        benefits: d.benefits.split('\n').map((l) => l.trim()).filter(Boolean),
        monthly_plan_id: d.cycle === 'yearly' && d.monthly_plan_id !== '' ? Number(d.monthly_plan_id) : null,
    }));
    if (editing.value) form.put(route('superadmin.plans.update', editing.value.id), o);
    else form.post(route('superadmin.plans.store'), o);
}
/** Liga/desliga a venda do plano sem abrir a gaveta (funcionalidades ficam como estão). */
function toggleActive(p: P) {
    const { name, price, cycle, max_users, max_envelopes_month, max_whatsapp_month, max_sms_month } = p;
    router.put(route('superadmin.plans.update', p.id), { name, price, cycle, max_users, max_envelopes_month, max_whatsapp_month, max_sms_month, active: !p.active }, { preserveScroll: true });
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
/** Preço com o desconto, como no servidor (Plan::effectivePrice): desconto arredondado em centavos. */
const discounted = computed(() => {
    const price = Number(form.price) || 0;
    const pct = Math.min(99, Math.max(0, Math.trunc(Number(form.discount_pct) || 0)));
    return Math.round((price - Math.round(price * pct) / 100) * 100) / 100;
});
const paid = computed(() => Number(form.price) > 0);
const per = (cycle: string) => (cycle === 'yearly' ? 'ano' : 'mês');
const days = (n: number) => (n === 1 ? '1 dia' : `${n} dias`);
const lim = (v: number | null, unit = '') => (v === null ? '∞' : `${v.toLocaleString('pt-BR')}${unit}`);
const included = (p: P) => Object.entries(p.features ?? {}).filter(([, v]) => v).map(([k]) => props.features.find((f) => f.key === k)?.name ?? k);
const excluded = (p: P) => Object.entries(p.features ?? {}).filter(([, v]) => !v).map(([k]) => props.features.find((f) => f.key === k)?.name ?? k);
// Ajustáveis por plano; as de base (envio, contatos, autenticação por documento e selfie, formas de entrar) valem em todos.
const planFeatures = computed(() => props.features.filter((f) => !f.base));
const baseFeatures = computed(() => props.features.filter((f) => f.base).map((f) => f.name));
const FEATURE_OPTS = [
    { value: 'inherit', label: 'Padrão' },
    { value: 'on', label: 'Incluída' },
    { value: 'off', label: 'Não incluída' },
];
</script>

<template>
    <Head title="Planos" />
    <SuperadminLayout title="Planos">
        <template #actions><UiButton variant="primary" @click="open()"><Plus :size="20" />Novo plano</UiButton></template>

        <PageTabs model-value="plans" :tabs="planTabs()" label="Planos" />

        <div class="mb-6 grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4">
            <StatCard label="Planos à venda" :value="kpis.active" :detail="`${counts.all - kpis.active} fora de venda`" />
            <StatCard label="Contas com plano" :value="kpis.accounts" :detail="`${kpis.without_plan} conta(s) sem plano`" :href="has('superadmin.accounts') ? route('superadmin.accounts.index') : undefined" />
            <StatCard label="Receita prevista/mês" :value="money(kpis.forecast)" detail="preço de tabela × contas (anuais ÷ 12)" tone="accent" />
            <StatCard label="Ticket médio" :value="money(kpis.ticket)" detail="por conta com plano, ao mês" />
        </div>

        <UiFilterBar class="mb-4"><ViewPills v-model="view" :views="views" /></UiFilterBar>

        <UiDataTable>
            <table v-if="plans.length" class="ods-table">
                <thead><tr><th>Plano</th><th class="text-right">Preço</th><th class="hidden lg:table-cell">Limites</th><th class="hidden lg:table-cell">Funcionalidades</th><th class="text-right hidden md:table-cell">Contas</th><th class="hidden sm:table-cell">Situação</th><th class="w-12"></th></tr></thead>
                <tbody>
                    <tr v-for="p in plans" :key="p.id" :class="{ 'opacity-60': p.deleted }">
                        <td>
                            <button type="button" class="flex items-center gap-3 text-left" :disabled="p.deleted" @click="open(p)">
                                <UiIconAvatar :icon="Package" :color-index="p.id" size="md" />
                                <span><span class="block font-medium hover:underline">{{ p.name }}</span><span class="block text-xs text-ink-700">{{ p.cycle === 'yearly' ? 'Anual' : 'Mensal' }}</span></span>
                            </button>
                        </td>
                        <td class="text-right whitespace-nowrap">
                            <span class="font-medium tabular-nums">{{ money(p.discount_pct ? p.effective : p.price) }}</span><span class="text-xs text-ink-700">/{{ per(p.cycle) }}</span>
                            <span v-if="p.discount_pct" class="block text-xs text-ink-500 tabular-nums"><s>{{ money(p.price) }}</s> · −{{ p.discount_pct }}%</span>
                            <span v-if="p.cycle === 'yearly'" class="block text-xs text-ink-500">≈ {{ money(p.monthly) }}/mês</span>
                        </td>
                        <td class="text-xs whitespace-nowrap text-ink-700 hidden lg:table-cell">
                            <span class="block">{{ lim(p.max_users) }} usuário(s)</span>
                            <span class="block">{{ lim(p.max_envelopes_month) }} envelope(s)/mês</span>
                            <span class="block">{{ p.max_whatsapp_month === 0 ? 'sem WhatsApp' : `${lim(p.max_whatsapp_month)} WhatsApp/mês` }}</span>
                            <span class="block">{{ p.max_sms_month === 0 ? 'sem SMS' : `${lim(p.max_sms_month)} SMS/mês` }}</span>
                        </td>
                        <td class="hidden lg:table-cell">
                            <div class="flex max-w-xs flex-wrap gap-1">
                                <UiBadge v-for="n in included(p)" :key="`i-${n}`" tone="success">{{ n }}</UiBadge>
                                <UiBadge v-for="n in excluded(p)" :key="`e-${n}`" tone="neutral"><s>{{ n }}</s></UiBadge>
                                <span v-if="!included(p).length && !excluded(p).length" class="text-xs text-ink-500">padrão global</span>
                            </div>
                        </td>
                        <td class="text-right tabular-nums hidden md:table-cell">
                            <Link v-if="has('superadmin.accounts') && p.accounts_count" :href="route('superadmin.accounts.index', { plan: p.id })" class="hover:underline">{{ p.accounts_count }}</Link>
                            <span v-else>{{ p.accounts_count }}</span>
                        </td>
                        <td class="hidden sm:table-cell">
                            <div class="flex flex-col items-start gap-1">
                                <UiBadge :tone="p.deleted ? 'neutral' : p.active ? 'success' : 'warning'">{{ p.deleted ? 'Excluído' : p.active ? 'À venda' : 'Fora de venda' }}</UiBadge>
                                <UiBadge v-if="!p.deleted && p.active && p.is_public" tone="info">No site{{ p.badge ? ` · ${p.badge}` : '' }}</UiBadge>
                                <UiBadge v-if="!p.deleted && p.discount_pct" tone="success">{{ p.discount_pct }}% de desconto</UiBadge>
                                <UiBadge v-if="!p.deleted && p.free_days" tone="neutral">Grátis por {{ days(p.free_days) }}</UiBadge>
                                <UiBadge v-else-if="!p.deleted && p.trial_days && Number(p.price) > 0" tone="neutral">Teste de {{ days(p.trial_days) }}</UiBadge>
                            </div>
                        </td>
                        <td><UiDropdown :items="menu(p)"><button type="button" class="rounded-sm p-2 hover:bg-ink-050" :aria-label="`Ações para ${p.name}`"><MoreVertical :size="24" /></button></UiDropdown></td>
                    </tr>
                </tbody>
            </table>
            <UiEmptyState v-else title="Nenhum plano aqui" :description="view === 'deleted' ? 'A lixeira está vazia.' : 'Crie planos com preço, ciclo, limites e funcionalidades.'">
                <UiButton v-if="view !== 'deleted'" variant="primary" @click="open()"><Plus :size="20" />Novo plano</UiButton>
            </UiEmptyState>
        </UiDataTable>
        <p class="mt-3 text-xs text-ink-700">Planos fora de venda continuam valendo para as contas que já os usam. Limites vazios = ilimitado.</p>

        <UiDrawer v-model:open="drawer" :title="editing ? `Editar plano · ${editing.name}` : 'Novo plano'" wide>
            <form id="p-form" class="space-y-5" @submit.prevent="submit">
                <UiInput v-model="form.name" label="Nome" required :error="form.errors.name" />
                <div class="grid grid-cols-2 gap-3"><UiInput v-model="form.price" type="number" step="0.01" min="0" label="Preço (R$)" required :error="form.errors.price" /><UiSelect v-model="form.cycle" label="Ciclo" :options="[{ value: 'monthly', label: 'Mensal' }, { value: 'yearly', label: 'Anual' }]" /></div>
                <p v-if="!paid" class="text-xs text-ink-700">
                    Plano gratuito é o de entrada do cadastro (Experimente grátis): vale os dias abaixo, só no cadastro e uma vez por conta. No fim, sem um plano pago, a conta é
                    suspensa e só volta contratando outro plano. O plano Interno, da operação, e as contas com cortesia ficam de fora.
                </p>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div>
                        <UiInput id="plan-discount" v-model="form.discount_pct" type="number" step="1" min="0" max="99" label="Desconto (%)" :disabled="!paid" :error="form.errors.discount_pct" />
                        <p class="mt-1 text-xs text-ink-700">
                            <template v-if="!paid">Plano gratuito não tem desconto.</template>
                            <template v-else-if="Number(form.discount_pct) > 0"><b class="font-medium text-ink-900 tabular-nums">{{ money(discounted) }}</b>/{{ per(form.cycle) }} com desconto, em todas as renovações. Mudar depois não altera quem já assina.</template>
                            <template v-else>0 = sem desconto. Vale para quem contratar enquanto ele estiver no plano, em todas as renovações.</template>
                        </p>
                    </div>
                    <div>
                        <UiInput id="plan-trial" v-model="form.trial_days" type="number" step="1" :min="paid ? 0 : 1" max="365" :label="paid ? 'Teste grátis (dias)' : 'Duração (dias)'" :error="form.errors.trial_days" />
                        <p class="mt-1 text-xs text-ink-700">
                            <template v-if="!paid">Por quantos dias o plano gratuito vale para a conta, contando o dia do cadastro.</template>
                            <template v-else>0 = o plano não oferece teste. Sem cartão e um por conta: no fim, sem assinatura, a conta volta ao gratuito (se os dias grátis dela ainda valerem) ou é suspensa até contratar.</template>
                        </p>
                    </div>
                </div>
                <fieldset>
                    <legend class="ods-label">Limites (vazio = ilimitado)</legend>
                    <div class="grid grid-cols-2 gap-2"><UiInput v-model.number="form.max_users" type="number" min="0" label="Usuários" size="sm" /><UiInput v-model.number="form.max_envelopes_month" type="number" min="0" label="Envelopes/mês" size="sm" /></div>
                    <p class="mt-1 text-xs text-ink-700">Armazenamento é ilimitado em todos os planos.</p>
                </fieldset>
                <fieldset class="rounded-sm border border-ink-100 p-3">
                    <legend class="ods-label px-1">Envios pelo WhatsApp</legend>
                    <div class="flex flex-wrap items-start gap-4">
                        <UiInput v-model.number="form.max_whatsapp_month" type="number" min="0" label="Mensagens por mês" size="sm" class="w-44" :error="form.errors.max_whatsapp_month" />
                        <p class="min-w-[220px] flex-1 pt-6 text-xs text-ink-700">0 = não incluído · vazio = ilimitado. Contam convites, lembretes, avisos de expiração e conclusão e o código do signatário, enviados pelo WhatsApp da plataforma. Confirmação do celular e recuperação de senha não contam.</p>
                    </div>
                </fieldset>
                <fieldset class="rounded-sm border border-ink-100 p-3">
                    <legend class="ods-label px-1">Envios por SMS</legend>
                    <div class="flex flex-wrap items-start gap-4">
                        <UiInput v-model.number="form.max_sms_month" type="number" min="0" label="SMS por mês" size="sm" class="w-44" :error="form.errors.max_sms_month" />
                        <p class="min-w-[220px] flex-1 pt-6 text-xs text-ink-700">0 = não incluído (esconde a forma de envio SMS) · vazio = ilimitado. Contam convites, lembretes e avisos de envelope e o código do signatário por SMS. Código do cadastro, confirmação do celular, recuperação de senha e lembretes de cobrança não contam.</p>
                    </div>
                </fieldset>
                <UiSwitch v-model="form.active" label="À venda" description="Disponível para novas assinaturas." />
                <fieldset class="space-y-4 border-t border-ink-100 pt-4">
                    <legend class="ods-label">Site e contratação</legend>
                    <p class="text-xs text-ink-700">
                        Controla o cartão deste plano em odsign.com.br/planos e em Configurações › Plano e cobrança do app. Preço, limites e funcionalidades vêm dos campos acima; a economia do anual é calculada pelos preços.
                        <a v-if="siteUrl" :href="siteUrl" target="_blank" rel="noopener" class="text-accent-600 hover:underline">Ver no site</a>
                    </p>
                    <UiSwitch v-model="form.is_public" label="Exibir no site" description="Aparece na página de planos e no app (só planos à venda)." />
                    <UiSwitch v-model="form.purchasable" label="Contratação online" description="Desligado, o botão leva para o contato com a equipe." />
                    <UiSelect
                        v-if="form.cycle === 'yearly'"
                        v-model="form.monthly_plan_id"
                        label="Mesmo plano no ciclo mensal"
                        :options="[{ value: '', label: 'Nenhum (só anual)' }, ...monthlyPlans.filter((m) => m.id !== editing?.id).map((m) => ({ value: m.id, label: `${m.name} · ${money(m.price)}/mês` }))]"
                        :error="form.errors.monthly_plan_id"
                        help="Mensal e anual viram um cartão só, com o seletor Anual/Mensal. Os textos abaixo valem do plano mensal."
                    />
                    <div class="grid grid-cols-2 gap-3">
                        <UiInput v-model="form.sort_order" type="number" min="0" label="Ordem" size="sm" help="Menor aparece primeiro." :error="form.errors.sort_order" />
                        <div>
                            <UiInput v-model="form.badge" label="Selo" size="sm" maxlength="40" list="plan-badges" placeholder="Ex.: Mais popular" :error="form.errors.badge" />
                            <datalist id="plan-badges"><option v-for="b in BADGES" :key="b" :value="b" /></datalist>
                        </div>
                    </div>
                    <UiInput v-model="form.description" label="Para quem é" maxlength="200" placeholder="Ex.: Para escritórios e pequenas empresas com equipe." :error="form.errors.description" />
                    <UiTextarea v-model="form.benefits" label="Destaques extras (um por linha)" :rows="3" placeholder="Ex.: Suporte por e-mail" help="Limites e funcionalidades já entram automaticamente no cartão; o que vale em todos os planos fica em “Incluído em todos os planos”." :error="form.errors.benefits" />
                    <UiInput v-model="form.cta_label" label="Texto do botão" maxlength="40" placeholder="Padrão: Assinar agora (ou Começar grátis)" :error="form.errors.cta_label" />
                </fieldset>
                <fieldset class="border-t border-ink-100 pt-4">
                    <legend class="ods-label">Funcionalidades incluídas</legend>
                    <ul class="divide-y divide-ink-100 rounded-sm border border-ink-100">
                        <li v-for="f in planFeatures" :key="f.key" class="flex items-center justify-between gap-3 px-3 py-2">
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
                    <p v-if="baseFeatures.length" class="ods-help mt-2">Em todos os planos, sem ajuste por plano: {{ baseFeatures.join(', ') }}.</p>
                </fieldset>
            </form>
            <template #footer><UiButton variant="ghost" @click="drawer = false">Cancelar</UiButton><UiButton variant="primary" type="submit" form="p-form" :loading="form.processing">Salvar</UiButton></template>
        </UiDrawer>
    </SuperadminLayout>
</template>
