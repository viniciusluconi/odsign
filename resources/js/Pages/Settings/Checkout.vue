<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, useTemplateRef, watch } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import { BadgePercent, Barcode, Check, CircleCheck, Copy, CreditCard, Download, ExternalLink, Lock, QrCode, ShieldCheck } from '@/icons';
import SettingsLayout from '@/Layouts/SettingsLayout.vue';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiPhoneInput from '@/Components/ui/UiPhoneInput.vue';
import UiSpinner from '@/Components/ui/UiSpinner.vue';
import UiSegmented from '@/Components/ui/UiSegmented.vue';
import UiDetail from '@/Components/ui/UiDetail.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import { copyText } from '@/lib/clipboard';
import { formatDate, money } from '@/lib/format';
import { http, HttpError } from '@/lib/http';
import { focusInvalid, scrollToElement } from '@/lib/scroll';
import { toast } from '@/lib/toast';
import { BRAND_LABELS, cardBrand, cvvLength, expiryValid, luhn, maskCardNumber, maskCep, maskExpiry, type CardBrand } from '@/lib/card';
import { normalizePhone, phoneFieldValue } from '@/lib/phone';
import { maskTaxId, taxIdValid } from '@/lib/taxId';

/**
 * Página de pagamento própria (checkout do app): resumo do pedido fixo ao lado e a forma de pagamento à esquerda.
 * Por trás é o Asaas: o cartão vai direto para ele numa única chamada (sem tokenização, nada guardado aqui); Pix e
 * boleto mostram o QR Code e a linha digitável da 1ª cobrança. A página acompanha a confirmação sozinha.
 */
type Method = 'credit_card' | 'pix' | 'boleto';
type Cycle = 'yearly' | 'monthly';
interface Offer {
    key: string;
    name: string;
    description: string | null;
    badge: string | null;
    // price já com o desconto do plano; list_price é o de tabela.
    monthly: { plan_id: number; price: number; list_price: number; discount_pct: number } | null;
    yearly: { plan_id: number; price: number; list_price: number; discount_pct: number; per_month: number; savings_pct: number | null; savings_value: number | null; months_free: number | null } | null;
    highlights: string[];
}
interface Order {
    id: number;
    state: 'paid' | 'awaiting' | 'processing' | 'canceled';
    method: Method | 'other';
    plan: { id: number; name: string | null; cycle: Cycle | null };
    value: number;
    list_value: number;
    // Desconto total (plano + cupom); a parte do cupom vem em coupon.discount.
    discount: number;
    coupon: { code: string; pct: number; discount: number } | null;
    due_date: string | null;
    pix: { image: string | null; payload: string; expires_at: string | null } | null;
    boleto: { line: string; pdf_url: string | null } | null;
    invoice_url: string | null;
    confirming: boolean;
    /** Dá para pagar de outra forma agora: a cobrança no cartão não está mais com a operadora. */
    can_replace: boolean;
}

const props = defineProps<{
    account: { name: string; document: string | null; has_document: boolean };
    payer: { phone: string | null };
    offer: Offer;
    planId: number;
    // Fora de venda, só dá para pagar ou cancelar o pedido já feito.
    onSale: boolean;
    // Quando a renovação começa, por plano e forma de pagamento.
    renewals: Record<number, Record<Method, string>>;
    currentPlan: { name: string; free: boolean } | null;
    // Até quando vai o período já pago do plano atual: esses dias não são descontados do novo.
    paidUntil: string | null;
    /** Os finais personalizados de link curto que pausam neste plano. */
    linksAfter: string | null;
    order: Order | null;
    otherPending: { plan: string | null; cycle: Cycle | null } | null;
    trial: { plan_id: number; plan: string | null; until: string | null } | null;
    // Cupom vindo de um link (?cupom=): conferido e aplicado ao abrir.
    couponCode: string | null;
    supportUrl: string | null;
}>();
/** Cupom conferido pelo servidor para um plano: valores por ciclo (desconto do cupom sobre o preço já com o do plano). */
interface CouponQuote {
    code: string;
    pct: number;
    plan_id: number;
    list_value: number;
    plan_discount: number;
    discount: number;
    value: number;
}

// ---- Plano e ciclo (anual é o padrão; só muda se a pessoa escolheu o mensal) ----
const planId = ref(props.planId);
const cycle = computed<Cycle>(() => (props.offer.yearly?.plan_id === planId.value ? 'yearly' : 'monthly'));
const price = computed(() => (cycle.value === 'yearly' ? props.offer.yearly?.price : props.offer.monthly?.price) ?? 0);
const canToggle = computed(() => !!props.offer.monthly && !!props.offer.yearly);
function setCycle(c: Cycle) {
    const id = c === 'yearly' ? props.offer.yearly?.plan_id : props.offer.monthly?.plan_id;
    if (id) planId.value = id;
}
const per = (c: Cycle | null) => (c === 'yearly' ? 'ano' : 'mês');
const cycleOptions = computed(() => [
    { value: 'yearly', label: 'Anual', hint: props.offer.yearly?.savings_pct ? `−${props.offer.yearly.savings_pct}%` : null },
    { value: 'monthly', label: 'Mensal' },
]);

// ---- Formulário ----
const method = ref<Method>('credit_card');
const renewal = computed(() => props.renewals[planId.value]?.[method.value] ?? null);
const METHODS: { value: Method; label: string; hint: string; icon: typeof CreditCard }[] = [
    { value: 'credit_card', label: 'Cartão de crédito', hint: 'Ativação imediata', icon: CreditCard },
    { value: 'pix', label: 'Pix', hint: 'Confirmação em segundos', icon: QrCode },
    { value: 'boleto', label: 'Boleto', hint: 'Até 3 dias úteis', icon: Barcode },
];
const form = reactive({
    // Um CPF ou CNPJ errado que já estava na conta volta no campo, para corrigir.
    document: props.account.has_document ? '' : maskTaxId(props.account.document, true),
    card_number: '',
    card_expiry: '',
    card_cvv: '',
    card_name: '',
    holder_document: props.account.has_document ? maskTaxId(props.account.document, true) : '',
    holder_postal_code: '',
    holder_address_number: '',
    holder_phone: phoneFieldValue(props.payer.phone),
});
const errors = reactive<Record<string, string>>({});
const failure = ref<string | null>(null);
/** O pagamento pode ter sido feito sem a resposta chegar: o aviso leva a Plano e cobrança. */
const unanswered = ref(false);
const processing = ref(false);

// ---- O que muda vem à vista: no celular, o campo com erro, o aviso e o pedido ficam longe do botão tocado. ----
const panel = useTemplateRef<HTMLElement>('panel');
const notice = useTemplateRef<HTMLElement>('notice');
/** Mostra o aviso junto do botão e leva ao primeiro campo com erro ou, sem campo, ao próprio aviso. */
async function fail(message: string, toField = false) {
    failure.value = message;
    await nextTick();
    if (!toField || !focusInvalid()) scrollToElement(notice.value, 'nearest');
}
/** O pedido (ou o formulário de volta) aparece desde o começo, com o foco no título. */
async function showPanel() {
    await nextTick();
    const top = panel.value?.getBoundingClientRect().top ?? 0;
    if (top < 64 || top > window.innerHeight / 2) scrollToElement(panel.value, 'start');
    const title = panel.value?.querySelector<HTMLElement>('h2, h3');
    title?.setAttribute('tabindex', '-1');
    title?.focus({ preventScroll: true });
}

const brand = computed<CardBrand>(() => cardBrand(form.card_number));
const brands = Object.entries(BRAND_LABELS) as [Exclude<CardBrand, null>, string][];
const onNumber = (v: string) => (form.card_number = maskCardNumber(v));
const onExpiry = (v: string) => (form.card_expiry = maskExpiry(v, form.card_expiry));
const onCvv = (v: string) => (form.card_cvv = v.replace(/\D/g, '').slice(0, 4));
const onDoc = (key: 'document' | 'holder_document', v: string) => (form[key] = maskTaxId(v, true));
const onCep = (v: string) => (form.holder_postal_code = maskCep(v));
// O titular costuma ser a própria conta: o CPF/CNPJ digitado na cobrança já vale para o cartão.
watch(
    () => form.document,
    (v, old) => {
        if (!form.holder_document || form.holder_document === old) form.holder_document = v;
    },
);

// ---- Cupom de desconto: conferido na hora pelo servidor (e de novo ao gerar a cobrança) ----
const couponOpen = ref(!!props.couponCode);
const couponInput = ref(props.couponCode ?? '');
const coupon = ref<CouponQuote | null>(null);
const couponError = ref<string | null>(null);
const couponBusy = ref(false);
let couponRequest = 0;
/** O cupom aplicado vale para o plano (ciclo) escolhido agora; ao trocar de ciclo ele é conferido de novo. */
const applied = computed(() => (coupon.value && coupon.value.plan_id === planId.value ? coupon.value : null));
async function applyCoupon(code = couponInput.value): Promise<boolean> {
    const value = code.trim().toUpperCase();
    couponError.value = null;
    if (!value) {
        couponError.value = 'Informe o código do cupom.';
        return false;
    }
    const ticket = ++couponRequest;
    couponBusy.value = true;
    try {
        const res = await http<{ coupon: CouponQuote }>(route('settings.plan.coupon'), 'POST', { code: value, plan_id: planId.value });
        if (ticket !== couponRequest) return false;
        coupon.value = res.coupon;
        couponInput.value = res.coupon.code;
        return true;
    } catch (e) {
        if (ticket !== couponRequest) return false;
        coupon.value = null;
        couponError.value = e instanceof HttpError ? (e.errors.coupon?.[0] ?? e.message) : 'Não foi possível conferir o cupom agora. Tente de novo.';
        return false;
    } finally {
        if (ticket === couponRequest) couponBusy.value = false;
    }
}
function removeCoupon() {
    couponRequest++;
    coupon.value = null;
    couponError.value = null;
    couponInput.value = '';
    couponBusy.value = false;
}
// Trocou o ciclo (Anual/Mensal) com um cupom aplicado, ou recusado só naquele ciclo: confere de novo para o outro plano
// (voltar ao ciclo em que ele vale o aplica sem outro clique).
watch(planId, () => {
    const code = coupon.value?.code ?? (couponError.value ? couponInput.value.trim() : '');
    if (code) void applyCoupon(code);
});
onMounted(() => {
    if (props.couponCode && !props.order) void applyCoupon(props.couponCode);
});
// O que se paga por ciclo: com o cupom aplicado ao plano escolhido, o valor dele.
const total = computed(() => applied.value?.value ?? price.value);

const cta = computed(() => {
    if (method.value === 'pix') return `Gerar Pix de ${money(total.value)}`;
    if (method.value === 'boleto') return `Gerar boleto de ${money(total.value)}`;
    return `Pagar ${money(total.value)}`;
});

function clientErrors(): Record<string, string> {
    const e: Record<string, string> = {};
    if (!props.account.has_document && !taxIdValid(form.document)) e.document = 'Informe um CPF ou CNPJ válido.';
    if (method.value !== 'credit_card') return e;
    if (!luhn(form.card_number)) e.card_number = 'Confira o número do cartão.';
    if (!expiryValid(form.card_expiry)) e.card_expiry = 'Validade inválida ou vencida (use MM/AA).';
    if (form.card_cvv.length !== cvvLength(brand.value)) e.card_cvv = `O código de segurança tem ${cvvLength(brand.value)} dígitos.`;
    if (form.card_name.trim().length < 3) e.card_name = 'Informe o nome como está no cartão.';
    if (!taxIdValid(form.holder_document)) e.holder_document = 'Informe um CPF ou CNPJ válido.';
    if (form.holder_postal_code.replace(/\D/g, '').length !== 8) e.holder_postal_code = 'Informe um CEP válido (8 dígitos).';
    if (!form.holder_address_number.trim()) e.holder_address_number = 'Informe o número.';
    if (!normalizePhone(form.holder_phone)) e.holder_phone = 'Informe um celular válido com DDD.';
    return e;
}

/** Dados do cartão saem da memória da página assim que o pedido é enviado (dando certo ou não). */
function wipeCard() {
    form.card_number = '';
    form.card_cvv = '';
    form.card_expiry = '';
}

/** Campos do formulário que mostram o próprio erro; o de outra chave (o plano saiu de venda) vai para o aviso. */
const FIELDS = Object.keys(form);
const REVIEW = 'Revise os campos destacados.';

async function submit() {
    if (processing.value) return;
    failure.value = null;
    unanswered.value = false;
    Object.keys(errors).forEach((k) => delete errors[k]);
    Object.assign(errors, clientErrors());
    if (Object.keys(errors).length) return fail(REVIEW, true);
    processing.value = true;
    // Código digitado sem clicar em Aplicar: confere antes (recusado, nada é enviado e o erro fica no campo).
    if (couponOpen.value && couponInput.value.trim() && !applied.value && !(await applyCoupon())) {
        processing.value = false;
        return fail(couponError.value ?? REVIEW, true);
    }
    const card = method.value === 'credit_card';
    try {
        const res = await http<{ order: Order | null }>(route('settings.plan.checkout'), 'POST', {
            plan_id: planId.value,
            method: method.value,
            coupon: applied.value?.code ?? null,
            total: total.value,
            document: props.account.has_document ? null : form.document,
            ...(card
                ? {
                      card_number: form.card_number,
                      card_expiry: form.card_expiry,
                      card_cvv: form.card_cvv,
                      card_name: form.card_name,
                      holder_document: form.holder_document,
                      holder_postal_code: form.holder_postal_code,
                      holder_address_number: form.holder_address_number,
                      holder_phone: form.holder_phone,
                  }
                : {}),
        });
        if (card) wipeCard();
        left = null;
        order.value = res.order;
        if (res.order) await showPanel();
        else await fail('Não foi possível acompanhar o pedido. Atualize a página.');
    } catch (e) {
        if (card) form.card_cvv = '';
        if (e instanceof HttpError && e.errors.total?.length) {
            // O preço mudou com a página aberta: nada foi cobrado, e os valores são recarregados (o cupom, conferido de novo).
            void fail(e.errors.total[0]);
            const code = coupon.value?.code;
            coupon.value = null;
            router.reload({ only: ['offer', 'renewals'], onSuccess: () => code && void applyCoupon(code) });
        } else if (e instanceof HttpError && e.errors.coupon?.length) {
            // O cupom deixou de valer entre a conferência e o pagamento (limite, validade): nada foi cobrado.
            coupon.value = null;
            couponOpen.value = true;
            couponError.value = e.errors.coupon[0];
            void fail(`${e.errors.coupon[0]} Nada foi cobrado: confira o valor sem ele.`, true);
        } else if (e instanceof HttpError && Object.keys(e.errors).length) {
            for (const k of FIELDS) if (e.errors[k]) errors[k] = e.errors[k][0];
            const general = Object.entries(e.errors).find(([k]) => !FIELDS.includes(k));
            void fail(general?.[1][0] ?? REVIEW, true);
        } else if (card && e instanceof HttpError && [0, 502, 504].includes(e.status)) {
            // Sem a resposta, não dá para saber daqui se o cartão foi cobrado.
            unanswered.value = true;
            void fail('A conexão caiu antes da resposta, e o cartão pode já ter sido cobrado. Confira em Plano e cobrança antes de pagar de novo.');
        } else {
            void fail(e instanceof Error ? e.message : 'Não foi possível concluir agora. Tente de novo.');
        }
    } finally {
        processing.value = false;
    }
}

// ---- Pedido em andamento: acompanha a confirmação sozinho ----
const order = ref<Order | null>(props.order);
/** Pedido deixado em Pagar de outra forma: até o novo sair, ele ainda pode ser aprovado, e a página mostra. */
let left: number | null = null;
let timer: ReturnType<typeof setTimeout> | null = null;
const waitingSince = ref(Date.now());
const slow = ref(false);

async function poll() {
    const id = order.value?.id ?? left;
    if (!id) return;
    if (document.hidden) return schedule();
    try {
        const res = await http<{ order: Order | null }>(route('settings.plan.payment.status', { pedido: id }));
        // A pessoa trocou de forma ou pagou enquanto a resposta vinha.
        if (id !== (order.value?.id ?? left)) return;
        const gone = !res.order || res.order.state === 'canceled';
        if (!order.value) {
            if (gone) left = null;
            else if (res.order?.state === 'paid') order.value = res.order;
        } else if (gone) {
            if (!props.onSale) return router.visit(route('settings.plan'));
            order.value = null;
            void fail('O pagamento não foi concluído e nada foi cobrado. Tente de novo ou escolha outra forma de pagamento.');
            return;
        } else order.value = res.order;
    } catch {
        // rede instável: tenta de novo no próximo ciclo
    }
    slow.value = Date.now() - waitingSince.value > 20000;
    schedule();
}
function schedule() {
    if (timer) clearTimeout(timer);
    timer = null;
    const o = order.value;
    if (o ? o.state === 'paid' || o.state === 'canceled' : !left) return;
    timer = setTimeout(poll, o?.method === 'boleto' ? 15000 : o?.state === 'processing' ? 3000 : 5000);
}
watch(
    () => order.value?.state,
    (state, old) => {
        if (state !== old) waitingSince.value = Date.now();
        if (state === 'paid' && (old || left)) {
            left = null;
            toast('Pagamento confirmado. Seu novo plano já está ativo.');
            void showPanel();
        }
        schedule();
    },
    { immediate: true },
);
onBeforeUnmount(() => timer && clearTimeout(timer));

function otherMethod() {
    if (!order.value) return;
    const m = order.value.method;
    // O cupom do pedido (também o retomado ao abrir a página) continua no novo pedido.
    const code = order.value.coupon?.code;
    method.value = m === 'pix' ? 'credit_card' : 'pix';
    left = order.value.id;
    order.value = null;
    failure.value = null;
    void showPanel();
    if (code && !applied.value) {
        couponOpen.value = true;
        couponInput.value = code;
        void applyCoupon(code);
    }
}
function cancelOrder() {
    router.post(route('settings.plan.cancel'));
}
const copy = (text: string, what: string) => copyText(text, what);
/** "2026-11-11 23:59:59" (horário de Brasília, como o Asaas manda) → "11/11/2026 às 23:59". */
function pixExpiry(v: string | null): string | null {
    const m = v ? /^(\d{4}-\d{2}-\d{2})[ T](\d{2}:\d{2})/.exec(v) : null;
    return m ? `${formatDate(m[1])} às ${m[2]}` : null;
}
// Nome base da oferta ("Business"): o ciclo aparece à parte, sem repetir "Business Anual anual".
const orderPlan = computed(() => props.offer.name);
const shownCycle = computed<Cycle>(() => order.value?.plan.cycle ?? cycle.value);
const shownPrice = computed(() => order.value?.value ?? total.value);
// Descontos: os do pedido em aberto (os da época) ou os do ciclo escolhido, o do plano e o do cupom em linhas separadas.
const shownList = computed(() => order.value?.list_value ?? (cycle.value === 'yearly' ? props.offer.yearly?.list_price : props.offer.monthly?.list_price) ?? shownPrice.value);
const shownCoupon = computed(() => (order.value ? order.value.coupon : applied.value ? { code: applied.value.code, pct: applied.value.pct, discount: applied.value.discount } : null));
const shownDiscount = computed(() => Math.max(0, Math.round((shownList.value - shownPrice.value) * 100) / 100));
const shownPlanDiscount = computed(() => Math.max(0, Math.round((shownDiscount.value - (shownCoupon.value?.discount ?? 0)) * 100) / 100));
const shownPlanDiscountPct = computed(() => (shownList.value > 0 ? Math.round((shownPlanDiscount.value / shownList.value) * 100) : 0));
const shownPerMonth = computed(() => Math.round((shownPrice.value / 12) * 100) / 100);
const appName = computed(() => usePage().props.app.name);
</script>

<template>
    <Head title="Pagamento" />
    <SettingsLayout title="Contratar plano" :back="{ href: route('settings.plan'), label: 'Plano e cobrança' }">

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-[minmax(0,1fr)_360px] lg:items-start">
            <!-- Resumo do pedido: primeiro no celular, fixo ao lado no computador -->
            <aside class="lg:sticky lg:top-6 lg:order-2" aria-labelledby="resumo-titulo">
                <section class="ods-panel">
                    <div class="border-b border-outline-variant p-4 sm:p-6">
                        <p id="resumo-titulo" class="text-sm font-semibold text-on-surface-variant">Resumo do pedido</p>
                        <div class="mt-3 flex items-start justify-between gap-2">
                            <h2 class="text-lg font-semibold">Plano {{ orderPlan }}</h2>
                            <UiBadge v-if="offer.badge" tone="info">{{ offer.badge }}</UiBadge>
                        </div>
                        <p v-if="offer.description" class="mt-1 text-sm text-on-surface-variant">{{ offer.description }}</p>
                        <UiSegmented v-if="canToggle && !order" class="mt-4" :model-value="cycle" :options="cycleOptions" label="Periodicidade da cobrança" @update:model-value="(v) => setCycle(v as Cycle)" />
                    </div>
                    <div class="space-y-3 p-4 sm:p-6 text-sm">
                        <!-- Linhas do recibo: o preço em nanquim, os descontos em verde (o rótulo com a cor da linha). -->
                        <dl class="space-y-2">
                            <UiDetail inherit :label="`Plano ${orderPlan} ${shownCycle === 'yearly' ? 'anual' : 'mensal'}`"><span class="tabular-nums">{{ money(shownDiscount ? shownList : shownPrice) }}</span></UiDetail>
                            <UiDetail v-if="shownPlanDiscount" inherit class="text-success-600" :label="`Desconto de ${shownPlanDiscountPct}%`"><span class="tabular-nums">−{{ money(shownPlanDiscount) }}</span></UiDetail>
                            <UiDetail v-if="shownCoupon" inherit class="text-success-600" :label="`Cupom ${shownCoupon.code} (${shownCoupon.pct}%)`"><span class="tabular-nums">−{{ money(shownCoupon.discount) }}</span></UiDetail>
                            <UiDetail v-if="shownCycle === 'yearly' && offer.yearly" label="Equivale a"><span class="text-on-surface-variant tabular-nums">{{ money(shownPerMonth) }}/mês</span></UiDetail>
                            <UiDetail v-if="shownCycle === 'yearly' && offer.yearly?.savings_value" inherit class="text-success-600" label="Economia em relação ao mensal"><span class="tabular-nums">−{{ money(offer.yearly.savings_value) }}</span></UiDetail>
                        </dl>

                        <!-- Cupom de desconto, em destaque (o botão tonal, no contêiner do primary): conferido na hora; com o pedido gerado, fica só a linha acima -->
                        <div v-if="!order" class="py-1">
                            <UiAlert v-if="applied" tone="success" :icon="BadgePercent">
                                Cupom {{ applied.code }} aplicado
                                <template #action><UiButton variant="ghost" :aria-label="`Remover o cupom ${applied.code}`" @click="removeCoupon">Remover</UiButton></template>
                            </UiAlert>
                            <UiButton v-else-if="!couponOpen" variant="tonal" block @click="couponOpen = true"><BadgePercent :size="18" />Tenho um cupom de desconto</UiButton>
                            <div v-else class="flex items-start gap-2">
                                <div class="min-w-0 flex-1">
                                    <UiInput
                                        id="ck-coupon"
                                        v-model="couponInput"
                                        label="Cupom de desconto"
                                        maxlength="30"
                                        autocomplete="off"
                                        spellcheck="false"
                                        placeholder="Código do cupom"
                                        :error="couponError"
                                        @keydown.enter.prevent="applyCoupon()"
                                    />
                                </div>
                                <UiButton class="mt-7 shrink-0" :loading="couponBusy" @click="applyCoupon()">Aplicar</UiButton>
                            </div>
                        </div>

                        <dl>
                            <div class="flex items-baseline justify-between gap-4 border-t border-outline-variant pt-3">
                                <dt class="text-base font-semibold">Total hoje</dt>
                                <dd class="text-2xl font-semibold">{{ money(shownPrice) }}</dd>
                            </div>
                        </dl>
                        <p class="text-xs text-on-surface-variant">
                            Depois, {{ money(shownPrice) }} por {{ per(shownCycle) }}<template v-if="shownCoupon"> (com {{ shownPlanDiscount ? 'os descontos' : 'o cupom' }}, enquanto você mantiver o plano e o ciclo)</template
                            ><template v-else-if="shownDiscount"> (com o desconto)</template>, com renovação automática<template v-if="!order && renewal"> a partir de {{ formatDate(renewal) }}</template>. Dá para cancelar quando quiser, em Plano e cobrança.
                        </p>
                        <UiAlert v-if="paidUntil && currentPlan && order?.state !== 'paid'" tone="warning">
                            O plano {{ order ? orderPlan : offer.name }} começa assim que você pagar. Os dias já pagos do {{ currentPlan.name }}, até {{ formatDate(paidUntil) }}, não são descontados.
                        </UiAlert>
                        <UiAlert v-if="linksAfter && order?.state !== 'paid'" tone="warning">{{ linksAfter }}</UiAlert>
                        <p v-if="trial && !order" class="text-xs text-on-surface-variant">
                            Você está no teste grátis do plano {{ trial.plan }} até {{ formatDate(trial.until) }}. Ao pagar, a assinatura começa hoje e o teste termina.
                        </p>
                    </div>
                    <ul v-if="offer.highlights.length" class="hidden space-y-2 border-t border-outline-variant p-4 sm:p-6 text-sm lg:block">
                        <li v-for="h in offer.highlights.slice(0, 5)" :key="h" class="flex gap-2"><Check :size="16" class="mt-0.5 shrink-0 text-accent-600" />{{ h }}</li>
                    </ul>
                    <p class="flex gap-2 border-t border-outline-variant p-4 sm:p-6 text-xs text-on-surface-variant">
                        <ShieldCheck :size="16" class="shrink-0 text-accent-600" />
                        <span
                            >Pagamento processado pelo Asaas.<template v-if="currentPlan"> Seu plano atual ({{ currentPlan.name }}) continua valendo até a confirmação.</template></span
                        >
                    </p>
                </section>
            </aside>

            <div ref="panel" class="min-w-0 scroll-mt-24 space-y-4 lg:order-1">
                <!-- Pagamento confirmado -->
                <section v-if="order?.state === 'paid'" class="ods-panel p-8 text-center">
                    <CircleCheck :size="48" class="mx-auto text-success-600" />
                    <h2 class="mt-4 text-2xl font-semibold">Pagamento confirmado</h2>
                    <p class="mt-2 text-on-surface-variant">Seu plano <b class="text-on-surface">{{ orderPlan }}</b> já está ativo. Obrigado por escolher o {{ appName }}!</p>
                    <div class="mt-6 flex flex-wrap justify-center gap-2">
                        <UiButton variant="primary" :href="route('home')">Começar a usar</UiButton>
                        <UiButton :href="route('settings.plan')">Ver plano e cobrança</UiButton>
                    </div>
                </section>

                <!-- Cartão sendo confirmado -->
                <section v-else-if="order?.state === 'processing'" class="ods-panel p-8 text-center" aria-live="polite">
                    <UiSpinner size="lg" label="Confirmando o pagamento" />
                    <h2 class="mt-4 text-xl font-semibold">Confirmando o pagamento com a operadora do cartão</h2>
                    <p class="mt-2 text-sm text-on-surface-variant">Isso costuma levar poucos segundos. Não feche nem atualize esta página.</p>
                    <p v-if="slow" class="mt-4 text-sm text-on-surface-variant">Está demorando mais que o normal. Assim que a operadora responder, esta página atualiza sozinha; nenhum valor é cobrado duas vezes.</p>
                    <div v-if="slow && order.can_replace && onSale" class="mt-6 flex flex-wrap justify-center gap-2">
                        <UiButton variant="ghost" @click="otherMethod">Pagar de outra forma</UiButton>
                    </div>
                </section>

                <!-- Pix gerado -->
                <UiCard v-else-if="order?.state === 'awaiting' && order.method === 'pix'" title="Pague com Pix">
                    <template #actions>
                        <span class="inline-flex items-center gap-2 text-sm text-on-surface-variant" aria-live="polite"><UiSpinner size="sm" decorative />Aguardando pagamento</span>
                    </template>
                    <div v-if="order.pix" class="grid grid-cols-1 gap-6 sm:grid-cols-[200px_minmax(0,1fr)]">
                        <img v-if="order.pix.image" :src="`data:image/png;base64,${order.pix.image}`" alt="QR Code Pix" class="mx-auto size-[200px] rounded-md border border-outline-variant" />
                        <div class="min-w-0 space-y-4">
                            <ol class="space-y-1.5 text-sm">
                                <li><b>1.</b> Abra o app do seu banco e escolha <b>Pix</b>.</li>
                                <li><b>2.</b> Leia o QR Code ou use o <b>Pix copia e cola</b>.</li>
                                <li><b>3.</b> Confira o valor de <b>{{ money(order.value) }}</b> e confirme.</li>
                            </ol>
                            <div>
                                <p class="ods-label">Pix copia e cola</p>
                                <div class="flex gap-2">
                                    <!-- ods-field: a mesma altura e o raio dos campos, alinhado ao botão Copiar ao lado. -->
                                    <input :value="order.pix.payload" readonly aria-label="Código Pix copia e cola" class="ods-field min-w-0 flex-1 bg-surface-container-high px-3 text-xs font-medium text-on-surface" @focus="($event.target as HTMLInputElement).select()" />
                                    <UiButton variant="primary" @click="copy(order.pix.payload, 'Código Pix')"><Copy :size="18" />Copiar</UiButton>
                                </div>
                                <p v-if="pixExpiry(order.pix.expires_at)" class="ods-help mt-1">Válido até {{ pixExpiry(order.pix.expires_at) }}.</p>
                            </div>
                        </div>
                    </div>
                    <UiAlert v-else-if="order.confirming" tone="info">
                        O sistema de pagamentos está demorando mais que o normal. O QR Code aparece aqui assim que ele responder: não precisa pedir de novo.
                    </UiAlert>
                    <UiAlert v-else tone="warning">
                        Não conseguimos carregar o QR Code agora.
                        <a v-if="order.invoice_url" :href="order.invoice_url" target="_blank" rel="noopener">Abra a cobrança<span class="sr-only"> (abre em outra aba)</span></a
                        ><template v-else>Aguarde alguns segundos</template> ou tente outra forma de pagamento.
                    </UiAlert>
                    <p class="mt-5 border-t border-outline-variant pt-4 text-sm text-on-surface-variant">Assim que o Pix for pago, esta página atualiza sozinha e o plano é ativado na hora.</p>
                    <template v-if="!order.confirming" #footer>
                        <UiButton variant="ghost" @click="cancelOrder">Cancelar pedido</UiButton>
                        <UiButton v-if="onSale" variant="ghost" @click="otherMethod">Pagar de outra forma</UiButton>
                    </template>
                </UiCard>

                <!-- Boleto gerado -->
                <UiCard v-else-if="order?.state === 'awaiting' && order.method === 'boleto'" title="Boleto gerado">
                    <template v-if="order.due_date" #actions>
                        <span class="text-sm text-on-surface-variant">Vence em {{ formatDate(order.due_date) }}</span>
                    </template>
                    <div v-if="order.boleto" class="space-y-4">
                        <div>
                            <p class="ods-label">Linha digitável</p>
                            <p class="ods-detail-summary text-sm font-medium break-all">{{ order.boleto.line }}</p>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <UiButton variant="primary" @click="copy(order.boleto.line, 'Código do boleto')"><Copy :size="18" />Copiar código</UiButton>
                            <UiButton v-if="order.boleto.pdf_url" :href="order.boleto.pdf_url" external target="_blank" rel="noopener"><Download :size="18" />Baixar boleto (PDF)<span class="sr-only"> (abre em outra aba)</span></UiButton>
                        </div>
                    </div>
                    <UiAlert v-else-if="order.confirming" tone="info">
                        O sistema de pagamentos está demorando mais que o normal. O boleto aparece aqui assim que ele responder: não precisa pedir de novo.
                    </UiAlert>
                    <UiAlert v-else tone="warning">
                        Não conseguimos carregar o boleto agora.
                        <a v-if="order.invoice_url" :href="order.invoice_url" target="_blank" rel="noopener">Abra a cobrança<span class="sr-only"> (abre em outra aba)</span></a
                        ><template v-else>Aguarde alguns segundos</template> ou tente outra forma de pagamento.
                    </UiAlert>
                    <p class="mt-5 border-t border-outline-variant pt-4 text-sm text-on-surface-variant">
                        O banco leva até 3 dias úteis para confirmar o pagamento. Você pode fechar esta página: o plano é ativado sozinho na confirmação, e o boleto continua em Plano e cobrança. Se você já pagou, aguarde: não precisa cancelar nem pagar de outra forma.
                    </p>
                    <template v-if="!order.confirming" #footer>
                        <UiButton variant="ghost" @click="cancelOrder">Cancelar pedido</UiButton>
                        <UiButton v-if="onSale" variant="ghost" @click="otherMethod">Pagar de outra forma</UiButton>
                    </template>
                </UiCard>

                <!-- Pedido antigo ("cliente escolhe" na página do Asaas) -->
                <UiCard v-else-if="order?.state === 'awaiting'" title="Pedido aguardando pagamento">
                    <p class="text-sm text-on-surface-variant">Este pedido foi criado antes da nova página de pagamento. Pague pela cobrança já emitida ou escolha uma forma de pagamento aqui.</p>
                    <template #footer>
                        <UiButton v-if="onSale" @click="otherMethod">Escolher forma de pagamento</UiButton>
                        <UiButton v-if="order.invoice_url" variant="primary" :href="order.invoice_url" external target="_blank" rel="noopener"><ExternalLink :size="18" />Abrir a cobrança<span class="sr-only"> (abre em outra aba)</span></UiButton>
                    </template>
                </UiCard>

                <!-- Formulário -->
                <form v-else class="space-y-6" novalidate @submit.prevent="submit">
                    <UiAlert v-if="otherPending" tone="warning">
                        Você tem um pedido do plano <b>{{ otherPending.plan }}</b> aguardando pagamento. Ao concluir este, aquele pedido é cancelado.
                    </UiAlert>

                    <UiCard title="Dados de cobrança">
                        <dl class="grid grid-cols-1 gap-3 text-sm sm:grid-cols-2 lg:grid-cols-1 xl:grid-cols-2">
                            <UiDetail stacked label="Conta"><span class="font-medium">{{ account.name }}</span></UiDetail>
                            <UiDetail v-if="account.has_document" stacked label="CPF ou CNPJ"><span class="font-medium">{{ account.document }}</span></UiDetail>
                        </dl>
                        <!-- A class do UiInput vai para o campo: o espaço acima fica num envoltório. -->
                        <div v-if="!account.has_document" class="mt-6 sm:max-w-xs">
                            <UiInput
                                id="ck-document"
                                :model-value="form.document"
                                label="CPF ou CNPJ da conta"
                                required
                                autocomplete="off"
                                placeholder="000.000.000-00"
                                :error="errors.document"
                                :help="account.document ? 'O número guardado na conta não é válido. Corrija para gerar a cobrança.' : 'Vai na cobrança como pagador.'"
                                @update:model-value="(v) => onDoc('document', String(v ?? ''))"
                            />
                        </div>
                    </UiCard>

                    <UiCard title="Forma de pagamento">
                        <!-- Entre 1024 e 1280 px, com o menu e o resumo dos lados, a coluna só tem lugar para uma por linha. -->
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3 lg:grid-cols-1 xl:grid-cols-3" role="radiogroup" aria-label="Forma de pagamento">
                            <label v-for="m in METHODS" :key="m.value" class="ods-choice-card">
                                <input v-model="method" type="radio" name="method" :value="m.value" class="ods-radio-input" />
                                <span class="ods-choice-card-icon" aria-hidden="true"><component :is="m.icon" :size="20" /></span>
                                <span class="ods-choice-card-text">
                                    <span class="ods-choice-card-title">{{ m.label }}</span>
                                    <span class="ods-choice-card-detail">{{ m.hint }}</span>
                                </span>
                            </label>
                        </div>

                        <!-- Cartão -->
                        <div v-if="method === 'credit_card'" class="mt-6 space-y-6">
                            <!-- Bandeiras aceitas: a do número digitado fica em destaque, as outras esmaecem -->
                            <ul class="grid max-w-xs grid-cols-6 gap-1 sm:flex sm:max-w-none sm:flex-wrap sm:gap-2" aria-label="Bandeiras aceitas">
                                <li
                                    v-for="[key, label] in brands"
                                    :key="key"
                                    v-tooltip="label"
                                    class="flex h-7 items-center justify-center sm:h-9 sm:w-14 rounded-sm border bg-branco p-1 transition-opacity duration-100"
                                    :class="brand === key ? 'border-accent-600' : brand ? 'border-outline-variant opacity-30' : 'border-outline-variant'"
                                >
                                    <img :src="`/img/card-brands/${key}.svg`" :alt="label" class="h-full w-full object-contain" />
                                </li>
                            </ul>
                            <UiInput
                                id="ck-number"
                                :model-value="form.card_number"
                                label="Número do cartão"
                                required
                                inputmode="numeric"
                                autocomplete="cc-number"
                                placeholder="0000 0000 0000 0000"
                                :error="errors.card_number"
                                @update:model-value="(v) => onNumber(String(v ?? ''))"
                            />
                            <div class="grid grid-cols-2 gap-x-4 gap-y-6">
                                <UiInput
                                    id="ck-expiry"
                                    :model-value="form.card_expiry"
                                    label="Validade"
                                    required
                                    inputmode="numeric"
                                    autocomplete="cc-exp"
                                    placeholder="MM/AA"
                                    :error="errors.card_expiry"
                                    @update:model-value="(v) => onExpiry(String(v ?? ''))"
                                />
                                <UiInput
                                    id="ck-cvv"
                                    :model-value="form.card_cvv"
                                    label="CVV"
                                    required
                                    inputmode="numeric"
                                    autocomplete="cc-csc"
                                    :placeholder="brand === 'amex' ? '0000' : '000'"
                                    :error="errors.card_cvv"
                                    :help="brand === 'amex' ? 'Código de 4 dígitos na frente do cartão.' : 'Código de 3 dígitos no verso.'"
                                    @update:model-value="(v) => onCvv(String(v ?? ''))"
                                />
                            </div>
                            <UiInput id="ck-name" v-model="form.card_name" label="Nome impresso no cartão" required autocomplete="cc-name" :error="errors.card_name" />

                            <div class="border-t border-outline-variant pt-6">
                                <h3 class="ods-section-title">Titular do cartão</h3>
                                <p class="ods-card-description">A operadora pede esses dados para aprovar a compra.</p>
                            </div>
                            <div class="grid grid-cols-1 gap-x-4 gap-y-6 sm:grid-cols-2 lg:grid-cols-1 xl:grid-cols-2">
                                <UiInput
                                    id="ck-holder-doc"
                                    :model-value="form.holder_document"
                                    label="CPF ou CNPJ do titular"
                                    required
                                    autocomplete="off"
                                    placeholder="000.000.000-00"
                                    :error="errors.holder_document"
                                    @update:model-value="(v) => onDoc('holder_document', String(v ?? ''))"
                                />
                                <UiPhoneInput id="ck-phone" v-model="form.holder_phone" label="Celular" required autocomplete="tel-national" :error="errors.holder_phone" />
                                <UiInput
                                    id="ck-cep"
                                    :model-value="form.holder_postal_code"
                                    label="CEP"
                                    required
                                    inputmode="numeric"
                                    autocomplete="postal-code"
                                    placeholder="00000-000"
                                    :error="errors.holder_postal_code"
                                    @update:model-value="(v) => onCep(String(v ?? ''))"
                                />
                                <UiInput id="ck-number-addr" v-model="form.holder_address_number" label="Número do endereço" required maxlength="10" :error="errors.holder_address_number" />
                            </div>
                            <p class="ods-detail-summary flex gap-2 text-xs text-on-surface-variant">
                                <Lock :size="16" class="shrink-0 text-accent-600" />
                                <span>Os dados do cartão seguem por conexão segura direto para o Asaas, que processa o pagamento. O {{ appName }} não guarda o número do cartão nem o código de segurança.</span>
                            </p>
                        </div>

                        <!-- Pix -->
                        <div v-else-if="method === 'pix'" class="ods-detail-summary mt-6 text-sm">
                            <p>Ao continuar, geramos um QR Code Pix de <b>{{ money(total) }}</b> para você pagar no app do seu banco. A confirmação leva segundos e o plano é ativado na hora.</p>
                            <p class="mt-2 text-on-surface-variant">Nas renovações, a nova cobrança Pix aparece em Plano e cobrança.</p>
                        </div>

                        <!-- Boleto -->
                        <div v-else class="ods-detail-summary mt-6 text-sm">
                            <p>Ao continuar, geramos um boleto de <b>{{ money(total) }}</b> com vencimento em 3 dias. O banco leva até 3 dias úteis para confirmar o pagamento; o plano é ativado na confirmação.</p>
                            <p class="mt-2 text-on-surface-variant">Nas renovações, o novo boleto aparece em Plano e cobrança.</p>
                        </div>
                    </UiCard>

                    <div v-if="failure" ref="notice" class="scroll-my-24">
                        <UiAlert tone="danger">
                            {{ failure }}
                            <template v-if="unanswered" #action><UiButton variant="ghost" :href="route('settings.plan')">Ver Plano e cobrança</UiButton></template>
                        </UiAlert>
                    </div>

                    <div class="space-y-3">
                        <UiButton type="submit" variant="primary" size="lg" block :loading="processing"><Lock v-if="method === 'credit_card'" :size="18" />{{ cta }}</UiButton>
                        <p class="text-center text-xs text-on-surface-variant">
                            Ao continuar, você autoriza a cobrança de {{ money(total) }} agora e a cada {{ per(cycle) }} até cancelar. O plano muda quando o pagamento for confirmado.
                        </p>
                    </div>
                </form>
            </div>
        </div>
    </SettingsLayout>
</template>
