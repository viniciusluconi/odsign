<script setup lang="ts">
import UiFilterBar from '@/Components/ui/UiFilterBar.vue';
import { computed, ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Package, Plus } from '@/icons';
import SuperadminLayout from '@/Layouts/SuperadminLayout.vue';
import StatCard from '@/Components/StatCard.vue';
import StatGrid from '@/Components/Superadmin/StatGrid.vue';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiIconAvatar from '@/Components/ui/UiIconAvatar.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiDrawer from '@/Components/ui/UiDrawer.vue';
import UiRowMenu from '@/Components/ui/UiRowMenu.vue';
import UiEmptyState from '@/Components/ui/UiEmptyState.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiSegmented from '@/Components/ui/UiSegmented.vue';
import UiSelect from '@/Components/ui/UiSelect.vue';
import UiSwitch from '@/Components/ui/UiSwitch.vue';
import UiTextarea from '@/Components/ui/UiTextarea.vue';
import ViewPills from '@/Components/Superadmin/ViewPills.vue';
import PageTabs from '@/Components/ui/UiPageTabs.vue';
import { planTabs } from '@/Components/Superadmin/planTabs';
import { useFeature } from '@/composables/useFeature';
import { useConfirm } from '@/composables/useConfirm';
import ConfirmDialog from '@/Components/ConfirmDialog.vue';
import { money } from '@/lib/format';

type LimitKey = 'max_users' | 'max_envelopes_month' | 'max_whatsapp_month' | 'max_sms_month' | 'max_short_links_month' | 'max_custom_links';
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
    // O Pague pelo uso: sem mensalidade nem limites do plano; os preços ficam na aba dele.
    usage_based: boolean;
    // O Interno, da operação: só consulta.
    protected: boolean;
    cycle: string;
    max_users: number | null;
    max_envelopes_month: number | null;
    max_whatsapp_month: number | null;
    max_sms_month: number | null;
    max_short_links_month: number | null;
    max_custom_links: number | null;
    active: boolean;
    accounts_count: number;
    // Quantas contas cada limite alcança (fora as com limite próprio) e quantas delas já pagam; null sem contas.
    reach: Record<LimitKey, { accounts: number; paying: number }> | null;
    features: Record<string, boolean>;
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
    featureRows: { key: string; name: string; default_enabled: boolean; base: boolean }[];
    monthlyPlans: { id: number; name: string; price: string }[];
    siteUrl: string | null;
    view: string;
    counts: Record<string, number>;
    kpis: { active: number; accounts: number; without_plan: number; forecast: number; ticket: number };
    signup: { plan_id: number | null; default_plan: string | null; plans: { id: number; name: string; price: string; cycle: string }[] };
}>();
const { has } = useFeature();
// Plano das novas contas do cadastro público (Experimente grátis): salva ao escolher.
const signupOptions = computed(() => [
    { value: null, label: `Padrão: plano gratuito à venda${props.signup.default_plan && !props.signup.plan_id ? ` (${props.signup.default_plan})` : ''}` },
    ...props.signup.plans.map((p) => ({ value: p.id, label: `${p.name} · ${Number(p.price) ? `${money(p.price)}/${p.cycle === 'yearly' ? 'ano' : 'mês'}` : 'grátis'}` })),
]);
const saveSignupPlan = (id: string | number | null | undefined) => router.put(route('superadmin.plans.signup'), { plan_id: id ?? null }, { preserveScroll: true, preserveState: true });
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
    max_short_links_month: 0 as number | null | '',
    max_custom_links: 0 as number | null | '',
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
        // Novo plano começa sem WhatsApp, sem SMS e sem links curtos (0); vazio = ilimitado, como os demais limites.
        max_whatsapp_month: p ? p.max_whatsapp_month : 0, max_sms_month: p ? p.max_sms_month : 0, max_short_links_month: p ? p.max_short_links_month : 0, max_custom_links: p ? p.max_custom_links : 0, active: p?.active ?? true,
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
// Limite mudado com contas no plano: diz quantas mudam, antes de salvar. O menor, para quem já paga, só vale na renovação.
const LIMIT_KEYS: LimitKey[] = ['max_users', 'max_envelopes_month', 'max_whatsapp_month', 'max_sms_month', 'max_short_links_month', 'max_custom_links'];
const limitImpact = computed(() => {
    const p = editing.value;
    if (!p?.reach) return null;
    const value = (v: unknown) => (v === '' || v === null || v === undefined ? Infinity : Number(v));
    const changed = LIMIT_KEYS.filter((k) => value(form[k]) !== value(p[k]));
    if (!changed.length) return null;
    const lower = changed.filter((k) => value(form[k]) < value(p[k]));
    return { accounts: Math.max(...changed.map((k) => p.reach![k].accounts)), later: lower.length ? Math.max(...lower.map((k) => p.reach![k].paying)) : 0 };
});
function submit() {
    const o = { preserveScroll: true, onSuccess: () => (drawer.value = false) };
    form.transform((d) => ({
        ...d,
        // Plano gratuito não tem desconto; nele, os dias são a duração (padrão 30).
        discount_pct: Number(d.price) > 0 ? Number(d.discount_pct) || 0 : 0,
        trial_days: Number(d.price) > 0 ? Number(d.trial_days) || 0 : Number(d.trial_days) || 30,
        max_whatsapp_month: d.max_whatsapp_month === '' ? null : d.max_whatsapp_month,
        max_sms_month: d.max_sms_month === '' ? null : d.max_sms_month,
        max_short_links_month: d.max_short_links_month === '' ? null : d.max_short_links_month,
        max_custom_links: d.max_custom_links === '' ? null : d.max_custom_links,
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
    const { name, price, cycle, max_users, max_envelopes_month, max_whatsapp_month, max_sms_month, max_short_links_month, max_custom_links } = p;
    router.put(route('superadmin.plans.update', p.id), { name, price, cycle, max_users, max_envelopes_month, max_whatsapp_month, max_sms_month, max_short_links_month, max_custom_links, active: !p.active }, { preserveScroll: true });
}
const view = computed({ get: () => props.view, set: (v: string) => router.get(route('superadmin.plans.index'), v === 'all' ? {} : { view: v }, { preserveState: true, replace: true }) });
const views = computed(() => [
    { key: 'all', label: 'Todos', count: props.counts.all },
    { key: 'active', label: 'À venda', count: props.counts.active },
    { key: 'inactive', label: 'Fora de venda', count: props.counts.inactive },
]);
/** Excluir é definitivo: confirma antes. O servidor recusa (com o motivo) plano com contas, o Interno e o do cadastro. */
const { request: confirmRequest, ask } = useConfirm();
function remove(p: P) {
    ask({
        title: `Excluir o plano ${p.name}?`,
        details: [{ label: 'Plano', value: p.name }],
        body: ['O plano sai de vez do catálogo e do site.', 'Não dá para desfazer.'],
        confirm: 'Excluir',
        danger: true,
        run: (close) => router.delete(route('superadmin.plans.destroy', p.id), { preserveScroll: true, onFinish: close }),
    });
}
/** O Interno, da operação, é só para consulta (PlanController::update). */
const menu = (p: P) => [
    { label: 'Editar', hidden: p.protected, action: () => open(p) },
    { label: 'Ver contas neste plano', hidden: !has('superadmin.accounts'), action: () => router.visit(route('superadmin.accounts.index', { plan: p.id })) },
    { label: p.active ? 'Tirar de venda' : 'Colocar à venda', hidden: p.protected, action: () => toggleActive(p) },
    { divider: true, label: '', hidden: p.protected },
    { label: 'Excluir', danger: true, hidden: p.protected || p.usage_based, action: () => remove(p) },
];
/** Preço com o desconto, como no servidor (Plan::effectivePrice): desconto arredondado em centavos. */
const discounted = computed(() => {
    const price = Number(form.price) || 0;
    const pct = Math.min(99, Math.max(0, Math.trunc(Number(form.discount_pct) || 0)));
    return Math.round((price - Math.round(price * pct) / 100) * 100) / 100;
});
const paid = computed(() => Number(form.price) > 0);
const per = (cycle: string) => (cycle === 'yearly' ? 'ano' : 'mês');
/** Dias em texto; anos inteiros em anos ("1 ano", como no plano gratuito). */
const days = (n: number) => (n >= 365 && n % 365 === 0 ? (n === 365 ? '1 ano' : `${n / 365} anos`) : n === 1 ? '1 dia' : `${n} dias`);
const count = (n: number, one: string, many: string) => `${n.toLocaleString('pt-BR')} ${n === 1 ? one : many}`;
/** Limites do plano em texto (vazio = ilimitado; 0 em WhatsApp, SMS e links curtos = não incluído). */
const limits = (p: P) => [
    p.max_users === null ? 'Usuários ilimitados' : count(p.max_users, 'usuário', 'usuários'),
    p.max_envelopes_month === null ? 'Envelopes ilimitados' : `${count(p.max_envelopes_month, 'envelope', 'envelopes')}/mês`,
    p.max_whatsapp_month === null ? 'WhatsApp ilimitado' : p.max_whatsapp_month === 0 ? 'Sem WhatsApp' : `${p.max_whatsapp_month.toLocaleString('pt-BR')} WhatsApp/mês`,
    p.max_sms_month === null ? 'SMS ilimitado' : p.max_sms_month === 0 ? 'Sem SMS' : `${p.max_sms_month.toLocaleString('pt-BR')} SMS/mês`,
    // Os links curtos numa linha só: os do mês e, à parte, os finais escolhidos pela conta.
    [
        p.max_short_links_month === null ? 'Links curtos ilimitados' : p.max_short_links_month === 0 ? 'Sem links curtos' : `${count(p.max_short_links_month, 'link curto', 'links curtos')}/mês`,
        p.max_custom_links === null ? 'finais ilimitados' : p.max_custom_links ? count(p.max_custom_links, 'final personalizado', 'finais personalizados') : null,
    ].filter(Boolean).join(' e '),
];
const included = (p: P) => Object.entries(p.features ?? {}).filter(([, v]) => v).map(([k]) => props.featureRows.find((f) => f.key === k)?.name ?? k);
const excluded = (p: P) => Object.entries(p.features ?? {}).filter(([, v]) => !v).map(([k]) => props.featureRows.find((f) => f.key === k)?.name ?? k);
const situation = (p: P) => (p.active ? { label: 'À venda', tone: 'success' as const } : { label: 'Fora de venda', tone: 'warning' as const });
/** Textos do cartão só com "Exibir no site" (ou com erro num deles, para o erro não ficar escondido). */
const showSite = computed(() => form.is_public || !!(form.errors.monthly_plan_id || form.errors.sort_order || form.errors.badge || form.errors.description || form.errors.benefits || form.errors.cta_label || form.errors.purchasable));
/** Embaixo da situação: "No site", com o selo do cartão, quando o plano à venda aparece na página de planos. */
const siteNote = (p: P) => (p.active && p.is_public ? ['No site', p.badge].filter(Boolean).join(' · ') : '');
// Ajustáveis por plano; as de base (envio, contatos, autenticação por documento e selfie, formas de entrar) valem em todos.
const planFeatures = computed(() => props.featureRows.filter((f) => !f.base));
const baseFeatures = computed(() => props.featureRows.filter((f) => f.base).map((f) => f.name));
const FEATURE_OPTS = [
    { value: 'inherit', label: 'Padrão' },
    { value: 'on', label: 'Incluída' },
    { value: 'off', label: 'Não incluída' },
];
</script>

<template>
    <Head title="Planos" />
    <SuperadminLayout title="Planos">
        <template #actions><UiButton variant="primary" @click="open()"><Plus :size="18" />Novo plano</UiButton></template>

        <PageTabs model-value="plans" :tabs="planTabs()" label="Planos" />

        <StatGrid>
            <StatCard label="Planos à venda" :value="kpis.active" :detail="`${(counts.all - kpis.active).toLocaleString('pt-BR')} fora de venda`" />
            <StatCard label="Contas com plano" :value="kpis.accounts" :detail="`${count(kpis.without_plan, 'conta', 'contas')} sem plano`" :href="has('superadmin.accounts') ? route('superadmin.accounts.index') : undefined" />
            <StatCard label="Receita prevista" :value="money(kpis.forecast)" detail="por mês, preço de tabela (anuais ÷ 12)" />
            <StatCard label="Ticket médio" :value="money(kpis.ticket)" detail="por conta com plano, ao mês" />
        </StatGrid>

        <!-- Plano em que começam as contas criadas pelo cadastro público (antes em Configurações gerais). -->
        <div class="mb-6 flex flex-wrap items-center gap-x-4 gap-y-3 ods-panel px-4 py-3 sm:px-6">
            <div class="min-w-[12rem] flex-1">
                <p class="text-sm font-medium">Plano das novas contas do cadastro</p>
                <p class="text-xs text-on-surface-variant">Quem se cadastra pelo Experimente grátis começa neste plano. Só planos à venda.</p>
            </div>
            <UiSelect class="w-full sm:w-80" :model-value="signup.plan_id" aria-label="Plano das novas contas do cadastro" :options="signupOptions" @update:model-value="saveSignupPlan" />
        </div>

        <UiFilterBar><ViewPills v-model="view" :views="views" /></UiFilterBar>

        <!-- Planos em cartões de preço (01/12/2026; antes uma tabela): nome, ciclo e ações no topo; o preço em destaque; os
             limites e as funcionalidades; no pé, a situação, a nota do site e as contas no plano. -->
        <ul v-if="plans.length" class="mt-4 grid grid-cols-1 gap-4 md:grid-cols-2 2xl:grid-cols-3">
            <li v-for="p in plans" :key="p.id" class="ods-panel relative flex flex-col gap-4 p-6">
                <div class="flex items-start gap-3">
                    <UiIconAvatar :icon="Package" :color-index="p.id" size="md" />
                    <div class="min-w-0 flex-1">
                        <button type="button" class="block max-w-full truncate text-left font-medium after:absolute after:inset-0 after:rounded-[inherit] enabled:hover:underline" :disabled="p.protected" @click="open(p)">{{ p.name }}</button>
                        <p class="text-xs text-on-surface-variant">{{ p.cycle === 'yearly' ? 'Anual' : 'Mensal' }}</p>
                    </div>
                    <div v-if="menu(p).some((i) => !i.hidden)" class="relative z-10 -mt-1 -mr-1"><UiRowMenu :items="menu(p)" :label="`Ações para ${p.name}`" /></div>
                </div>
                <div>
                    <template v-if="p.usage_based">
                        <p class="text-2xl font-semibold">Por envelope</p>
                        <p class="text-xs text-on-surface-variant">preços na aba Pague pelo uso</p>
                    </template>
                    <template v-else-if="p.free_days">
                        <p class="text-2xl font-semibold">Grátis</p>
                        <p class="text-xs text-on-surface-variant">por {{ days(p.free_days) }}</p>
                    </template>
                    <template v-else>
                        <p><span class="text-2xl font-semibold">{{ money(p.discount_pct ? p.effective : p.price) }}</span><span class="text-sm text-on-surface-variant">/{{ per(p.cycle) }}</span></p>
                        <p v-if="p.discount_pct" class="text-xs text-on-surface-variant"><s>{{ money(p.price) }}</s> · −{{ p.discount_pct }}%</p>
                        <p v-if="p.cycle === 'yearly'" class="text-xs text-on-surface-variant">≈ {{ money(p.monthly) }}/mês</p>
                        <p v-if="p.trial_days && Number(p.price) > 0" class="text-xs text-on-surface-variant">teste grátis de {{ days(p.trial_days) }}</p>
                    </template>
                </div>
                <div class="space-y-2 text-xs text-on-surface-variant">
                    <ul class="space-y-0.5">
                        <li v-for="l in limits(p)" :key="l">{{ l }}</li>
                    </ul>
                    <p v-if="included(p).length"><span class="text-on-surface-variant">Inclui:</span> {{ included(p).join(', ') }}</p>
                    <p v-if="excluded(p).length"><span class="text-on-surface-variant">Sem:</span> {{ excluded(p).join(', ') }}</p>
                    <p v-if="!included(p).length && !excluded(p).length" class="text-on-surface-variant">Funcionalidades padrão</p>
                </div>
                <div class="mt-auto flex flex-wrap items-center gap-x-2 gap-y-1 border-t border-outline-variant pt-3 text-xs text-on-surface-variant">
                    <UiBadge :tone="situation(p).tone">{{ situation(p).label }}</UiBadge>
                    <span v-if="siteNote(p)">{{ siteNote(p) }}</span>
                    <Link v-if="has('superadmin.accounts') && p.accounts_count" :href="route('superadmin.accounts.index', { plan: p.id })" class="relative z-10 ml-auto hover:underline">{{ count(p.accounts_count, 'conta', 'contas') }}</Link>
                    <span v-else class="ml-auto">{{ count(p.accounts_count, 'conta', 'contas') }}</span>
                </div>
            </li>
        </ul>
        <div v-else class="ods-panel mt-4">
            <UiEmptyState title="Nenhum plano aqui" description="Crie planos com preço, ciclo, limites e funcionalidades.">
                <UiButton variant="primary" @click="open()"><Plus :size="18" />Novo plano</UiButton>
            </UiEmptyState>
        </div>
        <p v-if="plans.length" class="mt-3 text-xs text-on-surface-variant">Planos fora de venda continuam valendo para as contas que já os usam.</p>

        <!-- Cadastro do plano em quatro seções: preço, limites, funcionalidades e venda/site (os textos do cartão só com "Exibir no site"). -->
        <UiDrawer v-model:open="drawer" :title="editing ? `Editar plano · ${editing.name}` : 'Novo plano'" wide>
            <form id="p-form" class="space-y-6" @submit.prevent="submit">
                <section v-if="editing?.usage_based" class="space-y-6">
                    <UiInput id="plan-name" v-model="form.name" label="Nome" required :error="form.errors.name" />
                    <p class="text-sm text-on-surface-variant">Sem mensalidade nem limites do plano: a conta paga pelos envelopes do mês. Os preços ficam na aba Pague pelo uso.</p>
                </section>
                <section v-if="!editing?.usage_based" class="space-y-6" aria-labelledby="plan-sec-price">
                    <h3 id="plan-sec-price" class="ods-section-title">Preço</h3>
                    <UiInput id="plan-name" v-model="form.name" label="Nome" required :error="form.errors.name" />
                    <div class="grid grid-cols-1 gap-x-4 gap-y-6 sm:grid-cols-2">
                        <UiInput id="plan-price" v-model="form.price" type="number" step="0.01" min="0" label="Preço (R$)" required :error="form.errors.price" />
                        <UiSelect id="plan-cycle" v-model="form.cycle" label="Ciclo" :options="[{ value: 'monthly', label: 'Mensal' }, { value: 'yearly', label: 'Anual' }]" :error="form.errors.cycle" />
                    </div>
                    <div class="grid grid-cols-1 gap-x-4 gap-y-6 sm:grid-cols-2">
                        <div>
                            <UiInput id="plan-discount" v-model="form.discount_pct" type="number" step="1" min="0" max="99" label="Desconto (%)" :disabled="!paid" :error="form.errors.discount_pct" />
                            <p v-if="!form.errors.discount_pct" class="ods-help mt-1">
                                <template v-if="!paid">Plano gratuito não tem desconto.</template>
                                <template v-else-if="Number(form.discount_pct) > 0"><b class="font-medium text-on-surface">{{ money(discounted) }}</b>/{{ per(form.cycle) }} com desconto, em todas as renovações. Mudar depois não altera quem já assina.</template>
                                <template v-else>0 = sem desconto. Vale para quem contratar enquanto ele estiver no plano, em todas as renovações.</template>
                            </p>
                        </div>
                        <div>
                            <UiInput id="plan-trial" v-model="form.trial_days" type="number" step="1" :min="paid ? 0 : 1" max="365" :label="paid ? 'Teste grátis (dias)' : 'Duração (dias)'" :error="form.errors.trial_days" />
                            <p v-if="!form.errors.trial_days" class="ods-help mt-1">
                                <template v-if="!paid">Por quantos dias o plano gratuito vale para a conta, contando o dia do cadastro.</template>
                                <template v-else>0 = sem teste. Sem cartão e um por conta: no fim, sem assinatura, a conta volta ao gratuito (se os dias grátis dela ainda valerem) ou para de enviar envelopes até contratar.</template>
                            </p>
                        </div>
                    </div>
                    <p v-if="!paid" class="ods-detail-summary text-xs text-on-surface-variant">
                        Plano gratuito é o de entrada do cadastro (Experimente grátis): vale os dias acima, só no cadastro e uma vez por conta. No fim, sem um plano pago, a conta para de enviar envelopes até contratar outro plano. O
                        plano Interno, da operação, e as contas com cortesia ficam de fora.
                    </p>
                </section>

                <section v-if="!editing?.usage_based" class="space-y-6 border-t border-outline-variant pt-6" aria-labelledby="plan-sec-limits">
                    <div>
                        <h3 id="plan-sec-limits" class="ods-section-title">Limites</h3>
                        <p class="text-sm text-on-surface-variant">Em branco, ilimitado. O armazenamento é ilimitado em todos os planos.</p>
                    </div>
                    <div class="grid grid-cols-1 gap-x-4 gap-y-6 sm:grid-cols-2">
                        <UiInput id="plan-users" v-model.number="form.max_users" type="number" min="0" label="Usuários" placeholder="Ilimitado" :error="form.errors.max_users" />
                        <UiInput id="plan-envelopes" v-model.number="form.max_envelopes_month" type="number" min="0" label="Envelopes por mês" placeholder="Ilimitado" :error="form.errors.max_envelopes_month" />
                        <UiInput id="plan-whatsapp" v-model.number="form.max_whatsapp_month" type="number" min="0" label="WhatsApp por mês" placeholder="Ilimitado" help="0 = não incluído." :error="form.errors.max_whatsapp_month" />
                        <UiInput id="plan-sms" v-model.number="form.max_sms_month" type="number" min="0" label="SMS por mês" placeholder="Ilimitado" help="0 = não incluído (a forma de envio SMS some)." :error="form.errors.max_sms_month" />
                        <UiInput id="plan-links" v-model.number="form.max_short_links_month" type="number" min="0" label="Links curtos por mês" placeholder="Ilimitado" help="0 = não incluído. Excluir um link não devolve o do mês." :error="form.errors.max_short_links_month" />
                        <UiInput id="plan-endings" v-model.number="form.max_custom_links" type="number" min="0" label="Finais personalizados" placeholder="Ilimitado" help="Quantos a conta tem ao mesmo tempo, além dos do mês. 0 = não incluído." :error="form.errors.max_custom_links" />
                    </div>
                    <UiAlert v-if="limitImpact" :tone="limitImpact.accounts ? 'warning' : 'info'">
                        <template v-if="!limitImpact.accounts">Nenhuma conta muda: as deste plano têm limite próprio.</template>
                        <template v-else>
                            Muda para <b>{{ count(limitImpact.accounts, 'conta', 'contas') }}</b>, ao salvar.<template v-if="limitImpact.later"> O limite menor, para {{ limitImpact.later === 1 ? 'a que já paga' : `as ${limitImpact.later.toLocaleString('pt-BR')} que já pagam` }}, só vale na renovação de cada uma.</template>
                        </template>
                    </UiAlert>
                    <p class="ods-help">
                        No WhatsApp e no SMS da plataforma contam convites, lembretes, avisos de envelope e o código de quem assina. Não contam a confirmação do celular, a recuperação de senha e os
                        lembretes de cobrança.
                    </p>
                </section>

                <section class="space-y-3 border-t border-outline-variant pt-6" aria-labelledby="plan-sec-features">
                    <div>
                        <h3 id="plan-sec-features" class="ods-section-title">Funcionalidades</h3>
                        <p class="text-sm text-on-surface-variant">Padrão segue o ajuste global de cada funcionalidade.</p>
                    </div>
                    <ul class="ods-panel divide-y divide-outline-variant">
                        <li v-for="f in planFeatures" :key="f.key" class="ods-list-item flex-wrap gap-y-2">
                            <span class="ods-list-text min-w-[10rem]">{{ f.name }}<span v-if="form.features[f.key] === 'inherit'" class="ods-list-detail">{{ f.default_enabled ? 'Ligada' : 'Desligada' }} no global</span></span>
                            <UiSegmented v-model="form.features[f.key]" size="sm" :options="FEATURE_OPTS" :label="f.name" />
                        </li>
                    </ul>
                    <p v-if="baseFeatures.length" class="ods-help">Em todos os planos, sem ajuste por plano: {{ baseFeatures.join(', ') }}.</p>
                </section>

                <section class="space-y-6 border-t border-outline-variant pt-6" aria-labelledby="plan-sec-site">
                    <div>
                        <h3 id="plan-sec-site" class="ods-section-title">Venda e site</h3>
                        <p class="text-sm text-on-surface-variant">
                            O cartão do plano em odsign.com.br/planos e em Configurações › Plano e cobrança do app. Preço, limites e funcionalidades entram sozinhos; a economia do anual sai dos preços.
                            <a v-if="siteUrl" :href="siteUrl" target="_blank" rel="noopener" class="text-accent-600 hover:underline">Ver no site</a>
                        </p>
                    </div>
                    <UiSwitch v-model="form.active" label="À venda" description="Disponível para novas assinaturas. Fora de venda, continua valendo para quem já usa." />
                    <UiSwitch v-model="form.is_public" label="Exibir no site" description="Aparece na página de planos e no app (só planos à venda)." />
                    <template v-if="showSite">
                        <UiSwitch v-model="form.purchasable" label="Contratação online" description="Desligado, o botão leva para o contato com a equipe." />
                        <UiSelect
                            v-if="form.cycle === 'yearly'"
                            id="plan-monthly"
                            v-model="form.monthly_plan_id"
                            label="Mesmo plano no ciclo mensal"
                            :options="[{ value: '', label: 'Nenhum (só anual)' }, ...monthlyPlans.filter((m) => m.id !== editing?.id).map((m) => ({ value: m.id, label: `${m.name} · ${money(m.price)}/mês` }))]"
                            :error="form.errors.monthly_plan_id"
                            help="Mensal e anual viram um cartão só, com o seletor Anual/Mensal. Os textos abaixo valem do plano mensal."
                        />
                        <div class="grid grid-cols-1 gap-x-4 gap-y-6 sm:grid-cols-2">
                            <UiInput id="plan-order" v-model="form.sort_order" type="number" min="0" label="Ordem" help="Menor aparece primeiro." :error="form.errors.sort_order" />
                            <div>
                                <UiInput id="plan-badge" v-model="form.badge" label="Selo" maxlength="40" list="plan-badges" placeholder="Ex.: Mais popular" :error="form.errors.badge" />
                                <datalist id="plan-badges"><option v-for="b in BADGES" :key="b" :value="b" /></datalist>
                            </div>
                        </div>
                        <UiInput id="plan-description" v-model="form.description" label="Para quem é" maxlength="200" placeholder="Ex.: Para escritórios e pequenas empresas com equipe." :error="form.errors.description" />
                        <UiTextarea id="plan-benefits" v-model="form.benefits" label="Destaques extras (um por linha)" :rows="3" placeholder="Ex.: Suporte por e-mail" help="Limites e funcionalidades já entram no cartão; o que vale em todos os planos fica em “Incluído em todos os planos”." :error="form.errors.benefits" />
                        <UiInput id="plan-cta" v-model="form.cta_label" label="Texto do botão" maxlength="40" placeholder="Padrão: Assinar agora (ou Começar grátis)" :error="form.errors.cta_label" />
                    </template>
                </section>
            </form>
            <template #footer><UiButton variant="ghost" @click="drawer = false">Cancelar</UiButton><UiButton variant="primary" type="submit" form="p-form" :loading="form.processing">{{ editing ? 'Salvar' : 'Criar plano' }}</UiButton></template>
        </UiDrawer>
        <ConfirmDialog v-model:request="confirmRequest" />
    </SuperadminLayout>
</template>
