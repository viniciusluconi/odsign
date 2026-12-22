<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { BadgePercent, Plus } from '@/icons';
import SuperadminLayout from '@/Layouts/SuperadminLayout.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCheckbox from '@/Components/ui/UiCheckbox.vue';
import UiDataTable from '@/Components/ui/UiDataTable.vue';
import UiDateInput from '@/Components/ui/UiDateInput.vue';
import UiDrawer from '@/Components/ui/UiDrawer.vue';
import UiRowMenu from '@/Components/ui/UiRowMenu.vue';
import UiEmptyState from '@/Components/ui/UiEmptyState.vue';
import UiFilterBar from '@/Components/ui/UiFilterBar.vue';
import UiIconAvatar from '@/Components/ui/UiIconAvatar.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiSwitch from '@/Components/ui/UiSwitch.vue';
import PageTabs from '@/Components/ui/UiPageTabs.vue';
import CouponUsesDrawer from '@/Components/Superadmin/CouponUsesDrawer.vue';
import ViewPills from '@/Components/Superadmin/ViewPills.vue';
import { planTabs } from '@/Components/Superadmin/planTabs';
import { formatDate, formatDateTime, money } from '@/lib/format';
import { copyText } from '@/lib/clipboard';
import { useConfirm } from '@/composables/useConfirm';
import ConfirmDialog from '@/Components/ConfirmDialog.vue';

/**
 * Superadmin › Planos › Cupons: cupons de desconto da contratação online (a pessoa informa o código na página de
 * pagamento). Código e desconto não mudam depois de criar; o desconto incide sobre o preço já com o desconto do plano e
 * vale em todas as renovações enquanto plano e ciclo forem mantidos (App\Services\Billing\Coupons).
 */
type Status = 'active' | 'inactive' | 'scheduled' | 'expired' | 'exhausted';
interface Coupon {
    id: number;
    code: string;
    discount_pct: number;
    description: string | null;
    starts_at: string | null;
    ends_at: string | null;
    starts_at_local: string | null;
    ends_at_local: string | null;
    max_redemptions: number | null;
    plan_ids: number[];
    plan_names: string[];
    cycles: string[];
    active: boolean;
    // Usos confirmados (pagamentos) e pedidos aguardando pagamento que seguram vaga no limite.
    used: number;
    held: number;
    status: Status;
}
interface PlanOption {
    id: number;
    name: string;
    active: boolean;
    // Preço por ciclo já com o desconto do plano.
    prices: Partial<Record<'monthly' | 'yearly', number>>;
}
const props = defineProps<{ coupons: Coupon[]; plans: PlanOption[]; view: string; counts: Record<string, number>; maxPct: number; minCharge: number }>();

const STATUS: Record<Status, { label: string; tone: 'success' | 'neutral' | 'info' | 'warning' }> = {
    active: { label: 'Ativo', tone: 'success' },
    inactive: { label: 'Inativo', tone: 'neutral' },
    scheduled: { label: 'Agendado', tone: 'info' },
    expired: { label: 'Expirado', tone: 'warning' },
    exhausted: { label: 'Esgotado', tone: 'warning' },
};
const CYCLES = [
    { value: 'monthly', label: 'Mensal' },
    { value: 'yearly', label: 'Anual' },
] as const;

const view = computed({ get: () => props.view, set: (v: string) => router.get(route('superadmin.coupons.index'), v === 'all' ? {} : { view: v }, { preserveState: true, replace: true }) });
const views = computed(() => [
    { key: 'all', label: 'Todos', count: props.counts.all },
    { key: 'active', label: 'Ativos', count: props.counts.active },
    { key: 'inactive', label: 'Inativos', count: props.counts.inactive },
]);

const plansLabel = (c: Coupon) => (c.plan_ids.length ? c.plan_names.join(', ') || 'Planos excluídos' : 'Todos os planos');
const cyclesLabel = (c: Coupon) => (c.cycles.length === 1 ? (c.cycles[0] === 'yearly' ? 'Só no anual' : 'Só no mensal') : 'Mensal e anual');
const usesLabel = (c: Coupon) => (c.max_redemptions === null ? `${c.used}` : `${c.used} / ${c.max_redemptions}`);
/** "3 usos", "1 de 10 usos" (texto do celular, sem a coluna Usos). */
const usesText = (c: Coupon) => (c.max_redemptions === null ? `${c.used} ${c.used === 1 ? 'uso' : 'usos'}` : `${c.used} de ${c.max_redemptions} ${c.max_redemptions === 1 ? 'uso' : 'usos'}`);
const until = (c: Coupon) => (c.ends_at ? `até ${formatDate(c.ends_at, false)}` : 'sem prazo');

// ---- Gaveta: novo ou editar ----
const drawer = ref(false);
const editing = ref<Coupon | null>(null);
const form = useForm({
    code: '',
    discount_pct: '' as number | string,
    description: '',
    starts_at: '',
    ends_at: '',
    max_redemptions: '' as number | string,
    plan_ids: [] as number[],
    cycles: [] as string[],
    active: true,
});
function open(c?: Coupon) {
    editing.value = c ?? null;
    form.defaults({
        code: c?.code ?? '',
        discount_pct: c?.discount_pct ?? '',
        description: c?.description ?? '',
        starts_at: c?.starts_at_local ?? '',
        ends_at: c?.ends_at_local ?? '',
        max_redemptions: c?.max_redemptions ?? '',
        plan_ids: [...(c?.plan_ids ?? [])],
        cycles: [...(c?.cycles ?? [])],
        active: c?.active ?? true,
    });
    form.reset();
    form.clearErrors();
    drawer.value = true;
}
/** A validade em dois campos, a data e a hora, sobre o valor do formulário ("aaaa-mm-ddThh:mm"); sem a hora, o dia inteiro. */
function validity(key: 'starts_at' | 'ends_at', whole: string) {
    const part = (i: number) => form[key].split('T')[i] ?? '';
    return {
        date: computed({ get: () => part(0), set: (v: string | null | undefined) => (form[key] = v ? `${v}T${part(1) || whole}` : '') }),
        time: computed({ get: () => part(1), set: (v: string | number | null | undefined) => (form[key] = part(0) ? `${part(0)}T${v || whole}` : '') }),
    };
}
const { date: startDate, time: startTime } = validity('starts_at', '00:00');
const { date: endDate, time: endTime } = validity('ends_at', '23:59');
/** Código como o servidor guarda: maiúsculas, sem espaços. */
const onCode = (v: string | number | null | undefined) => (form.code = String(v ?? '').toUpperCase().replace(/\s+/g, ''));
function toggle<T>(list: T[], value: T, on: boolean) {
    const i = list.indexOf(value);
    if (on && i < 0) list.push(value);
    if (!on && i >= 0) list.splice(i, 1);
}
function submit() {
    const o = { preserveScroll: true, onSuccess: () => (drawer.value = false) };
    form.transform((d) => ({
        ...(editing.value ? {} : { code: d.code.trim(), discount_pct: d.discount_pct === '' ? null : Number(d.discount_pct) }),
        description: d.description.trim() || null,
        starts_at: d.starts_at || null,
        ends_at: d.ends_at || null,
        max_redemptions: d.max_redemptions === '' ? null : Number(d.max_redemptions),
        plan_ids: d.plan_ids,
        cycles: d.cycles,
        active: d.active,
    }));
    if (editing.value) form.put(route('superadmin.coupons.update', editing.value.id), o);
    else form.post(route('superadmin.coupons.store'), o);
}

/** Exemplo do efeito nos planos e ciclos marcados: o primeiro preço e os que ficariam abaixo do mínimo por cobrança. */
const pct = computed(() => Math.min(props.maxPct, Math.max(0, Math.trunc(Number(form.discount_pct) || 0))));
const examples = computed(() =>
    props.plans
        .filter((p) => !form.plan_ids.length || form.plan_ids.includes(p.id))
        .flatMap((p) =>
            CYCLES.filter((c) => (!form.cycles.length || form.cycles.includes(c.value)) && p.prices[c.value] !== undefined).map((c) => {
                const from = p.prices[c.value] ?? 0;
                return { label: `${p.name} ${c.label.toLowerCase()}`, from, to: Math.round((from - Math.round(from * pct.value) / 100) * 100) / 100 };
            }),
        ),
);
const tooLow = computed(() => examples.value.filter((e) => e.to < props.minCharge));

// ---- Ações da linha ----
const copy = (c: Coupon) => copyText(c.code, `Código ${c.code}`);
const usesOf = ref<Coupon | null>(null);
/** Excluir é definitivo: confirma antes. Quem já assina com o cupom continua com o desconto. */
const { request: confirmRequest, ask } = useConfirm();
function remove(c: Coupon) {
    ask({
        title: `Excluir o cupom ${c.code}?`,
        details: [{ label: 'Cupom', value: c.code }, { label: 'Desconto', value: `${c.discount_pct}%` }],
        body: ['O cupom sai de vez e o código deixa de valer na página de pagamento. Quem já assina com ele continua com o desconto.', 'Não dá para desfazer.'],
        confirm: 'Excluir',
        danger: true,
        run: (close) => router.delete(route('superadmin.coupons.destroy', c.id), { preserveScroll: true, onFinish: close }),
    });
}
const menu = (c: Coupon) => [
    { label: 'Editar', action: () => open(c) },
    { label: 'Ver usos', action: () => (usesOf.value = c) },
    { label: 'Copiar código', action: () => copy(c) },
    { label: c.active ? 'Desativar' : 'Ativar', action: () => router.put(route('superadmin.coupons.update', c.id), { active: !c.active }, { preserveScroll: true }) },
    { divider: true, label: '' },
    { label: 'Excluir', danger: true, action: () => remove(c) },
];
</script>

<template>
    <Head title="Planos · Cupons" />
    <SuperadminLayout title="Planos">
        <template #actions><UiButton variant="primary" @click="open()"><Plus :size="18" />Novo cupom</UiButton></template>

        <PageTabs model-value="coupons" :tabs="planTabs()" label="Planos" />

        <!-- Sem nenhum cupom, o filtro não tem o que filtrar. -->
        <UiFilterBar v-if="counts.all"><ViewPills v-model="view" :views="views" /></UiFilterBar>

        <UiDataTable>
            <table v-if="coupons.length" class="ods-table">
                <thead>
                    <tr>
                        <th>Cupom</th>
                        <th class="hidden sm:table-cell">Desconto</th>
                        <th class="hidden md:table-cell">Planos</th>
                        <th class="hidden xl:table-cell">Válido até</th>
                        <th class="hidden text-right md:table-cell">Usos</th>
                        <th>Situação</th>
                        <th class="w-12"><span class="sr-only">Ações</span></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="c in coupons" :key="c.id">
                        <td class="w-full max-w-0">
                            <button type="button" class="flex w-full min-w-0 items-center gap-3 text-left" @click="open(c)">
                                <UiIconAvatar :icon="BadgePercent" :color-index="c.id" size="md" />
                                <span class="min-w-0">
                                    <span class="block font-medium break-all hover:underline">{{ c.code }}</span>
                                    <span v-if="c.description" v-tooltip.truncated="c.description" class="block truncate text-xs text-on-surface-variant md:max-w-[16rem]">{{ c.description }}</span>
                                    <!-- Até o computador largo: o que as colunas escondidas mostram (a validade entra só no xl) -->
                                    <span class="block text-xs text-on-surface-variant xl:hidden"
                                        ><span class="sm:hidden">{{ c.discount_pct }}% · </span><span class="md:hidden">{{ plansLabel(c) }} · </span>{{ until(c) }}<span class="md:hidden"> · {{ usesText(c) }}</span
                                    ></span>
                                </span>
                            </button>
                        </td>
                        <td class="hidden whitespace-nowrap sm:table-cell"><span class="font-medium">{{ c.discount_pct }}%</span></td>
                        <td class="hidden text-sm md:table-cell">
                            <span class="block min-w-40 xl:min-w-56">{{ plansLabel(c) }}</span>
                            <span class="block text-xs text-on-surface-variant">{{ cyclesLabel(c) }}</span>
                        </td>
                        <td class="hidden whitespace-nowrap text-sm xl:table-cell">
                            <span class="block">{{ c.ends_at ? formatDate(c.ends_at) : 'Sem prazo' }}</span>
                            <span v-if="c.starts_at && c.status === 'scheduled'" class="block text-xs text-on-surface-variant">a partir de {{ formatDateTime(c.starts_at) }}</span>
                        </td>
                        <td class="hidden text-right whitespace-nowrap tabular-nums md:table-cell">
                            <button type="button" class="text-right hover:underline" :aria-label="`Ver os usos do cupom ${c.code}`" @click="usesOf = c">
                                <span class="block">{{ usesLabel(c) }}</span>
                                <span v-if="c.held" class="block text-xs text-on-surface-variant">{{ c.held }} aguardando pagamento</span>
                            </button>
                        </td>
                        <td class="whitespace-nowrap">
                            <UiBadge :tone="STATUS[c.status].tone">{{ STATUS[c.status].label }}</UiBadge>
                        </td>
                        <td>
                            <UiRowMenu :items="menu(c)" :label="`Ações para o cupom ${c.code}`" />
                        </td>
                    </tr>
                </tbody>
            </table>
            <UiEmptyState v-else :title="view === 'all' ? 'Nenhum cupom ainda' : 'Nenhum cupom aqui'" description="Crie um código de desconto para a pessoa informar na página de pagamento ao contratar um plano.">
                <template #icon><BadgePercent :size="48" /></template>
                <UiButton variant="primary" @click="open()"><Plus :size="18" />Novo cupom</UiButton>
            </UiEmptyState>
        </UiDataTable>
        <p v-if="coupons.length" class="mt-3 text-xs text-on-surface-variant">
            O uso conta quando o pagamento é confirmado; um pedido aguardando pagamento segura a vaga do limite por até 7 dias. Desativar, mudar a validade ou excluir não muda quem já assina com o cupom.
        </p>

        <!-- Cadastro do cupom em seções: o desconto, onde vale, quando vale e o uso. -->
        <UiDrawer v-model:open="drawer" :title="editing ? `Editar cupom · ${editing.code}` : 'Novo cupom'" wide>
            <form id="coupon-form" class="space-y-6" novalidate @submit.prevent="submit">
                <section class="space-y-6" aria-labelledby="coupon-sec-discount">
                    <div>
                        <h3 id="coupon-sec-discount" class="ods-section-title">Desconto</h3>
                        <p class="text-sm text-on-surface-variant">Incide sobre o preço já com o desconto do plano e vale em todas as renovações, enquanto o plano e o ciclo forem mantidos.</p>
                    </div>
                    <div class="grid grid-cols-1 gap-x-4 gap-y-6 sm:grid-cols-2">
                        <UiInput
                            id="coupon-code"
                            :model-value="form.code"
                            label="Código"
                            required
                            maxlength="30"
                            autocomplete="off"
                            spellcheck="false"
                            :disabled="!!editing"
                            :error="form.errors.code"
                            :help="editing ? 'O código não muda depois de criar.' : 'De 3 a 30 letras, números, hífen ou sublinhado. Não muda depois de criar.'"
                            @update:model-value="onCode"
                        />
                        <UiInput
                            id="coupon-pct"
                            v-model="form.discount_pct"
                            type="number"
                            min="1"
                            :max="maxPct"
                            step="1"
                            label="Desconto (%)"
                            required
                            :disabled="!!editing"
                            :error="form.errors.discount_pct"
                            :help="editing ? 'O desconto não muda depois de criar.' : `Até ${maxPct}%. Não muda depois de criar.`"
                        />
                    </div>
                    <p v-if="pct > 0 && examples.length" class="ods-detail-summary text-xs text-on-surface-variant">
                        Ex.: {{ examples[0].label }} de {{ money(examples[0].from) }} por
                        <b class="font-medium text-on-surface">{{ money(examples[0].to) }}</b>, em todas as renovações.
                        <template v-if="tooLow.length"> Em {{ tooLow.map((e) => e.label).join(', ') }} a cobrança ficaria abaixo de {{ money(minCharge) }} e o cupom é recusado.</template>
                    </p>
                </section>

                <section class="space-y-6 border-t border-outline-variant pt-6" aria-labelledby="coupon-sec-where">
                    <h3 id="coupon-sec-where" class="ods-section-title">Onde vale</h3>
                    <fieldset>
                        <legend class="ods-label">Planos</legend>
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <UiCheckbox
                                v-for="p in plans"
                                :key="p.id"
                                :model-value="form.plan_ids.includes(p.id)"
                                :label="p.name"
                                :description="p.active ? undefined : 'Fora de venda'"
                                @update:model-value="(v) => toggle(form.plan_ids, p.id, !!v)"
                            />
                        </div>
                        <p v-if="form.errors.plan_ids" class="ods-error">{{ form.errors.plan_ids }}</p>
                        <p v-else class="ods-help mt-1">Sem nenhum marcado, vale para todos. O plano gratuito e o Interno ficam de fora.</p>
                    </fieldset>
                    <fieldset>
                        <legend class="ods-label">Ciclos</legend>
                        <div class="flex flex-wrap gap-x-6 gap-y-4">
                            <UiCheckbox v-for="c in CYCLES" :key="c.value" :model-value="form.cycles.includes(c.value)" :label="c.label" @update:model-value="(v) => toggle(form.cycles, c.value, !!v)" />
                        </div>
                        <p v-if="form.errors.cycles" class="ods-error">{{ form.errors.cycles }}</p>
                        <p v-else class="ods-help mt-1">Sem nenhum marcado, vale para os dois.</p>
                    </fieldset>
                </section>

                <section class="space-y-6 border-t border-outline-variant pt-6" aria-labelledby="coupon-sec-when">
                    <h3 id="coupon-sec-when" class="ods-section-title">Validade e limite</h3>
                    <div class="grid grid-cols-1 gap-x-4 gap-y-6 sm:grid-cols-2">
                        <UiDateInput id="coupon-starts" v-model="startDate" label="Válido a partir de" :max="endDate || undefined" :error="form.errors.starts_at" help="Em branco, já vale." />
                        <UiInput id="coupon-starts-time" v-model="startTime" type="time" label="Hora do início" :disabled="!startDate" help="Horário de Brasília." />
                        <UiDateInput id="coupon-ends" v-model="endDate" label="Válido até" :min="startDate || undefined" :error="form.errors.ends_at" help="Em branco, sem prazo." />
                        <UiInput id="coupon-ends-time" v-model="endTime" type="time" label="Hora do fim" :disabled="!endDate" help="Inclusive o minuto informado." />
                    </div>
                    <div class="sm:w-1/2 sm:pr-2">
                        <UiInput id="coupon-limit" v-model="form.max_redemptions" type="number" min="1" step="1" label="Limite de usos" placeholder="Sem limite" :error="form.errors.max_redemptions" help="Cada conta usa o cupom uma vez." />
                    </div>
                </section>

                <section class="space-y-6 border-t border-outline-variant pt-6" aria-labelledby="coupon-sec-use">
                    <h3 id="coupon-sec-use" class="ods-section-title">Uso</h3>
                    <UiInput id="coupon-description" v-model="form.description" label="Descrição" maxlength="200" :error="form.errors.description" help="Uso interno." />
                    <UiSwitch v-model="form.active" label="Cupom ativo" description="Desligado, não vale para novas contratações. Quem já usou continua com o desconto." />
                </section>
            </form>
            <template #footer>
                <UiButton variant="ghost" @click="drawer = false">Cancelar</UiButton>
                <UiButton variant="primary" type="submit" form="coupon-form" :loading="form.processing">{{ editing ? 'Salvar' : 'Criar cupom' }}</UiButton>
            </template>
        </UiDrawer>
        <CouponUsesDrawer :coupon="usesOf" @close="usesOf = null" />
        <ConfirmDialog v-model:request="confirmRequest" />
    </SuperadminLayout>
</template>
