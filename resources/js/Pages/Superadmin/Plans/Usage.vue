<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { Plus } from '@/icons';
import SuperadminLayout from '@/Layouts/SuperadminLayout.vue';
import ConfirmDialog from '@/Components/ConfirmDialog.vue';
import UiAlert from '@/Components/ui/UiAlert.vue';
import SaveActions from '@/Components/Superadmin/SaveActions.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiDrawer from '@/Components/ui/UiDrawer.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import PageTabs from '@/Components/ui/UiPageTabs.vue';
import UiRowMenu from '@/Components/ui/UiRowMenu.vue';
import UiSelect from '@/Components/ui/UiSelect.vue';
import { planTabs } from '@/Components/Superadmin/planTabs';
import { useConfirm } from '@/composables/useConfirm';
import { formatDate, money } from '@/lib/format';

/** Superadmin › Planos › Pague pelo uso: preços por faixa, envelopes grátis, excedente e links curtos, a partir de um dia 1º (UsagePriceController). */
interface Tier {
    up_to: number | null;
    price: number;
}
interface Price {
    id: number;
    starts_on: string;
    free_envelopes: number;
    free_months: number;
    tiers: Tier[];
    overage_price: number;
    minimum: number;
    link_price: number;
    custom_link_price: number;
    status: 'current' | 'scheduled' | 'past';
    editable: boolean;
    examples: { envelopes: number; total: number }[];
}
const props = defineProps<{ prices: Price[]; inUse: boolean; firstMonth: string; noticeDays: number; maxTiers: number; newAccountCap: number; newAccountLinkCap: number }>();
const cap = useForm({ cap: props.newAccountCap, link_cap: props.newAccountLinkCap });
const saveCap = () => cap.put(route('superadmin.usage-prices.cap'), { preserveScroll: true, onSuccess: () => cap.defaults() });

const STATUS = {
    current: { label: 'Em vigor', tone: 'success' as const },
    scheduled: { label: 'Agendada', tone: 'info' as const },
    past: { label: 'Encerrada', tone: 'neutral' as const },
};
const drawer = ref(false);
const editing = ref<Price | null>(null);
const form = useForm({
    starts_on: '',
    free_envelopes: 0 as number | string,
    free_months: 0 as number | string,
    overage_price: '' as number | string,
    minimum: '' as number | string,
    link_price: '' as number | string,
    custom_link_price: '' as number | string,
    tiers: [] as { up_to: number | string | null; price: number | string }[],
});
/** Os próximos 12 dias 1º, a partir do primeiro permitido. */
const months = computed(() => {
    const [year, month] = props.firstMonth.split('-').map(Number);
    const options = Array.from({ length: 12 }, (_, i) => {
        const value = new Date(Date.UTC(year, month - 1 + i, 1)).toISOString().slice(0, 10);
        return { value, label: formatDate(value, false) };
    });
    const own = editing.value?.starts_on;
    return own && !options.some((o) => o.value === own) ? [{ value: own, label: formatDate(own, false) }, ...options] : options;
});
/** Tabela nova começa com os valores da mais recente: a pessoa muda só o que precisa. */
function open(price?: Price) {
    editing.value = price ?? null;
    const base = price ?? props.prices[0];
    const taken = new Set(props.prices.map((p) => p.starts_on));
    form.defaults({
        starts_on: price?.starts_on ?? months.value.find((m) => !taken.has(m.value))?.value ?? props.firstMonth,
        free_envelopes: base.free_envelopes,
        free_months: base.free_months,
        overage_price: base.overage_price.toFixed(2),
        minimum: base.minimum.toFixed(2),
        link_price: base.link_price.toFixed(2),
        custom_link_price: base.custom_link_price.toFixed(2),
        tiers: base.tiers.map((t) => ({ up_to: t.up_to, price: t.price.toFixed(2) })),
    });
    form.reset();
    form.clearErrors();
    drawer.value = true;
}
/** A faixa nova entra antes da última, que não tem fim. */
function addTier() {
    const last = form.tiers.length - 1;
    form.tiers.splice(last, 0, { up_to: startOf(last) + 9, price: form.tiers[last].price });
}
const removeTier = (i: number) => form.tiers.splice(i, 1);
const startOf = (i: number) => (i === 0 ? 1 : Number(form.tiers[i - 1].up_to || 0) + 1);
const tierError = (i: number, field: 'up_to' | 'price') => (form.errors as Record<string, string>)[`tiers.${i}.${field}`];
function submit() {
    const options = { preserveScroll: true, onSuccess: () => (drawer.value = false) };
    form.transform((d) => ({ ...d, tiers: d.tiers.map((t, i) => ({ up_to: i === d.tiers.length - 1 ? null : t.up_to, price: t.price })) }));
    if (editing.value) form.put(route('superadmin.usage-prices.update', editing.value.id), options);
    else form.post(route('superadmin.usage-prices.store'), options);
}
const { request: confirmRequest, ask } = useConfirm();
function remove(price: Price) {
    ask({
        title: 'Excluir esta tabela de preços?',
        details: [{ label: 'Início', value: formatDate(price.starts_on, false) }],
        body: ['Continuam valendo os preços da tabela anterior.', 'Não dá para desfazer.'],
        confirm: 'Excluir',
        danger: true,
        run: (close) => router.delete(route('superadmin.usage-prices.destroy', price.id), { preserveScroll: true, onFinish: close }),
    });
}
const menu = (p: Price) => [
    { label: 'Editar', action: () => open(p) },
    { label: 'Excluir', danger: true, hidden: p.status !== 'scheduled', action: () => remove(p) },
];
const range = (tiers: Tier[], i: number) => {
    const from = i === 0 ? 1 : (tiers[i - 1].up_to ?? 0) + 1;
    return tiers[i].up_to === null ? `Do ${from}º em diante` : `Do ${from}º ao ${tiers[i].up_to}º`;
};
const free = (p: Price) => (p.free_envelopes && p.free_months ? `${p.free_envelopes} grátis por mês nos primeiros ${p.free_months} meses da conta` : 'Sem envelopes grátis');
</script>

<template>
    <Head title="Pague pelo uso" />
    <SuperadminLayout title="Planos">
        <template #actions><UiButton variant="primary" @click="open()"><Plus :size="18" />Nova tabela</UiButton></template>

        <PageTabs model-value="usage" :tabs="planTabs()" label="Planos" />

        <p class="mb-4 max-w-3xl text-sm text-on-surface-variant">
            Os preços do plano Pague pelo uso, com os links curtos, e do excedente dos planos com mensalidade. Mudam sempre num dia 1º, e uma fatura já fechada nunca muda.<template v-if="inUse"> Há clientes usando: aumento de preço pede {{ noticeDays }} dias de aviso, e o e-mail aos administradores sai quando você salva a tabela.</template>
        </p>

        <ul class="grid grid-cols-1 gap-4 md:grid-cols-2 2xl:grid-cols-3">
            <li v-for="p in prices" :key="p.id" class="ods-panel flex flex-col gap-4 p-6">
                <div class="flex items-start gap-3">
                    <div class="min-w-0 flex-1">
                        <h2 class="font-medium">A partir de {{ formatDate(p.starts_on, false) }}</h2>
                        <UiBadge class="mt-1" :tone="STATUS[p.status].tone">{{ STATUS[p.status].label }}</UiBadge>
                    </div>
                    <UiRowMenu v-if="p.editable" :items="menu(p)" :label="`Ações para a tabela de ${formatDate(p.starts_on, false)}`" />
                </div>
                <dl class="space-y-1 text-sm">
                    <div v-for="(t, i) in p.tiers" :key="i" class="flex justify-between gap-4">
                        <dt class="text-on-surface-variant">{{ range(p.tiers, i) }}</dt>
                        <dd class="font-medium">{{ money(t.price) }}</dd>
                    </div>
                    <div class="flex justify-between gap-4 border-t border-outline-variant pt-2">
                        <dt class="text-on-surface-variant">Excedente, por envelope</dt>
                        <dd class="font-medium">{{ money(p.overage_price) }}</dd>
                    </div>
                    <div class="flex justify-between gap-4 border-t border-outline-variant pt-2">
                        <dt class="text-on-surface-variant">Link curto criado</dt>
                        <dd class="font-medium">{{ money(p.link_price) }}</dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-on-surface-variant">Final personalizado, por mês</dt>
                        <dd class="font-medium">{{ money(p.custom_link_price) }}</dd>
                    </div>
                </dl>
                <div class="mt-auto space-y-1 border-t border-outline-variant pt-3 text-xs text-on-surface-variant">
                    <p>{{ free(p) }}</p>
                    <p>Fatura abaixo de {{ money(p.minimum) }} acumula para o mês seguinte</p>
                    <p>Sem os grátis: {{ p.examples.map((e) => `${e.envelopes} = ${money(e.total)}`).join(' · ') }}</p>
                </div>
            </li>
        </ul>

        <form class="mt-6 max-w-3xl" @submit.prevent="saveCap">
            <UiCard title="Contas novas" description="Quanto uma conta usa por mês até pagar a primeira fatura: os envelopes, no Pague pelo uso e, à parte, no excedente, e os links curtos do Pague pelo uso. O cliente vê estes limites. Para uma conta só, use os limites próprios dela.">
                <div class="grid grid-cols-1 gap-x-4 gap-y-6 sm:grid-cols-2">
                    <UiInput id="usage-cap" v-model.number="cap.cap" type="number" min="1" label="Envelopes por mês" :error="cap.errors.cap" />
                    <UiInput id="usage-link-cap" v-model.number="cap.link_cap" type="number" min="1" label="Links curtos por mês" :error="cap.errors.link_cap" />
                </div>
                <template #footer><SaveActions :dirty="cap.isDirty" :processing="cap.processing" submit /></template>
            </UiCard>
        </form>

        <UiDrawer v-model:open="drawer" :title="editing ? 'Editar tabela de preços' : 'Nova tabela de preços'" wide>
            <form id="usage-form" class="space-y-6" @submit.prevent="submit">
                <UiSelect id="usage-start" v-model="form.starts_on" label="Vale a partir de" :options="months" :error="form.errors.starts_on" />
                <section class="space-y-6 border-t border-outline-variant pt-6" aria-labelledby="usage-sec-tiers">
                    <div>
                        <h3 id="usage-sec-tiers" class="ods-section-title">Preço por envelope</h3>
                        <p class="text-sm text-on-surface-variant">Cada envelope paga o preço da faixa em que cai. Os grátis não ocupam lugar nas faixas.</p>
                    </div>
                    <div v-for="(t, i) in form.tiers" :key="i" class="grid grid-cols-1 items-start gap-x-4 gap-y-6 sm:grid-cols-[1fr_1fr_auto]">
                        <UiInput v-if="i < form.tiers.length - 1" :id="`usage-to-${i}`" v-model="t.up_to" type="number" :min="startOf(i)" :label="`Do ${startOf(i)}º até o`" :error="tierError(i, 'up_to')" />
                        <p v-else class="self-center text-sm">Do {{ startOf(i) }}º em diante</p>
                        <UiInput :id="`usage-price-${i}`" v-model="t.price" type="number" step="0.01" min="0.01" label="Preço (R$)" :error="tierError(i, 'price')" />
                        <UiButton v-if="i < form.tiers.length - 1" variant="ghost" @click="removeTier(i)">Excluir<span class="sr-only"> a faixa {{ i + 1 }}</span></UiButton>
                    </div>
                    <UiButton v-if="form.tiers.length < maxTiers" variant="secondary" @click="addTier"><Plus :size="18" />Nova faixa</UiButton>
                    <UiAlert v-if="form.errors.tiers" tone="danger">{{ form.errors.tiers }}</UiAlert>
                </section>
                <section class="space-y-6 border-t border-outline-variant pt-6" aria-labelledby="usage-sec-rest">
                    <h3 id="usage-sec-rest" class="ods-section-title">Grátis, excedente e mínimo</h3>
                    <div class="grid grid-cols-1 gap-x-4 gap-y-6 sm:grid-cols-2">
                        <UiInput id="usage-free" v-model="form.free_envelopes" type="number" min="0" label="Envelopes grátis por mês" :error="form.errors.free_envelopes" />
                        <UiInput id="usage-free-months" v-model="form.free_months" type="number" min="0" label="Por quantos meses" help="Contados do cadastro da conta." :error="form.errors.free_months" />
                        <UiInput id="usage-overage" v-model="form.overage_price" type="number" step="0.01" min="0.01" label="Excedente, por envelope (R$)" :error="form.errors.overage_price" />
                        <UiInput id="usage-minimum" v-model="form.minimum" type="number" step="0.01" min="5" label="Fatura mínima (R$)" help="Abaixo dela, o valor vai para o mês seguinte." :error="form.errors.minimum" />
                    </div>
                </section>
                <section class="space-y-6 border-t border-outline-variant pt-6" aria-labelledby="usage-sec-links">
                    <div>
                        <h3 id="usage-sec-links" class="ods-section-title">Links curtos</h3>
                        <p class="text-sm text-on-surface-variant">Só no Pague pelo uso, na mesma fatura. O final personalizado não paga também o preço do link.</p>
                    </div>
                    <div class="grid grid-cols-1 gap-x-4 gap-y-6 sm:grid-cols-2">
                        <UiInput id="usage-link" v-model="form.link_price" type="number" step="0.01" min="0.01" label="Link curto criado (R$)" :error="form.errors.link_price" />
                        <UiInput id="usage-custom-link" v-model="form.custom_link_price" type="number" step="0.01" min="0.01" label="Final personalizado, por mês (R$)" :error="form.errors.custom_link_price" />
                    </div>
                </section>
            </form>
            <template #footer><UiButton variant="ghost" @click="drawer = false">Cancelar</UiButton><UiButton variant="primary" type="submit" form="usage-form" :loading="form.processing">Salvar</UiButton></template>
        </UiDrawer>
        <ConfirmDialog v-model:request="confirmRequest" />
    </SuperadminLayout>
</template>
