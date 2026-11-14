<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { ArrowLeft, BadgePercent, Barcode, Check, CircleCheck, Copy, CreditCard, Download, ExternalLink, Lock, QrCode, ShieldCheck } from '@/icons';
import SettingsLayout from '@/Layouts/SettingsLayout.vue';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiPhoneInput from '@/Components/ui/UiPhoneInput.vue';
import UiSpinner from '@/Components/ui/UiSpinner.vue';
import { formatDate, money } from '@/lib/format';
import { http, HttpError } from '@/lib/http';
import { toast } from '@/lib/toast';
import { BRAND_LABELS, cardBrand, cvvLength, expiryValid, luhn, maskCardNumber, maskExpiry, type CardBrand } from '@/lib/card';
import { documentValid, maskCep, maskDocument } from '@/lib/document';
import { normalizePhone } from '@/lib/phone';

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
}

const props = defineProps<{
    account: { name: string; document: string | null; has_document: boolean };
    payer: { phone: string | null };
    offer: Offer;
    planId: number;
    currentPlan: { name: string; free: boolean } | null;
    order: Order | null;
    otherPending: { plan: string | null; cycle: Cycle | null } | null;
    trial: { plan_id: number; plan: string | null; until: string | null } | null;
    // Cupom vindo de um link (?cupom=): conferido e aplicado ao abrir.
    couponCode: string | null;
    supportUrl: string | null;
    today: string;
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
const renewal = computed(() => {
    const [y, m, d] = props.today.split('-').map(Number);
    const date = cycle.value === 'yearly' ? new Date(Date.UTC(y + 1, m - 1, d)) : new Date(Date.UTC(y, m, d));
    return date.toISOString().slice(0, 10);
});

// ---- Formulário ----
const method = ref<Method>('credit_card');
const METHODS: { value: Method; label: string; hint: string; icon: typeof CreditCard }[] = [
    { value: 'credit_card', label: 'Cartão de crédito', hint: 'Ativação imediata', icon: CreditCard },
    { value: 'pix', label: 'Pix', hint: 'Confirmação em segundos', icon: QrCode },
    { value: 'boleto', label: 'Boleto', hint: 'Até 3 dias úteis', icon: Barcode },
];
const form = reactive({
    document: '',
    card_number: '',
    card_expiry: '',
    card_cvv: '',
    card_name: '',
    holder_document: maskDocument(props.account.document),
    holder_postal_code: '',
    holder_address_number: '',
    holder_phone: props.payer.phone ?? '',
});
const errors = reactive<Record<string, string>>({});
const failure = ref<string | null>(null);
const processing = ref(false);

const brand = computed<CardBrand>(() => cardBrand(form.card_number));
const brands = Object.entries(BRAND_LABELS) as [Exclude<CardBrand, null>, string][];
const onNumber = (v: string) => (form.card_number = maskCardNumber(v));
const onExpiry = (v: string) => (form.card_expiry = maskExpiry(v, form.card_expiry));
const onCvv = (v: string) => (form.card_cvv = v.replace(/\D/g, '').slice(0, 4));
const onDoc = (key: 'document' | 'holder_document', v: string) => (form[key] = maskDocument(v));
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
    if (!props.account.has_document && !documentValid(form.document)) e.document = 'Informe um CPF ou CNPJ válido.';
    if (method.value !== 'credit_card') return e;
    if (!luhn(form.card_number)) e.card_number = 'Confira o número do cartão.';
    if (!expiryValid(form.card_expiry)) e.card_expiry = 'Validade inválida ou vencida (use MM/AA).';
    if (form.card_cvv.length !== cvvLength(brand.value)) e.card_cvv = `O código de segurança tem ${cvvLength(brand.value)} dígitos.`;
    if (form.card_name.trim().length < 3) e.card_name = 'Informe o nome como está no cartão.';
    if (!documentValid(form.holder_document)) e.holder_document = 'Informe um CPF ou CNPJ válido.';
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

async function submit() {
    failure.value = null;
    Object.keys(errors).forEach((k) => delete errors[k]);
    Object.assign(errors, clientErrors());
    if (Object.keys(errors).length) return;
    // Código digitado sem clicar em Aplicar: confere antes (recusado, nada é enviado e o erro fica no campo).
    if (couponOpen.value && couponInput.value.trim() && !applied.value && !(await applyCoupon())) return;
    processing.value = true;
    const card = method.value === 'credit_card';
    try {
        const res = await http<{ order: Order | null }>(route('settings.plan.checkout'), 'POST', {
            plan_id: planId.value,
            method: method.value,
            coupon: applied.value?.code ?? null,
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
        order.value = res.order;
        if (!res.order) failure.value = 'Não foi possível acompanhar o pedido. Atualize a página.';
    } catch (e) {
        if (card) form.card_cvv = '';
        if (e instanceof HttpError && e.errors.coupon?.length) {
            // O cupom deixou de valer entre a conferência e o pagamento (limite, validade): nada foi cobrado.
            coupon.value = null;
            couponOpen.value = true;
            couponError.value = e.errors.coupon[0];
        } else if (e instanceof HttpError && Object.keys(e.errors).length) {
            for (const [k, v] of Object.entries(e.errors)) errors[k] = v[0];
        } else {
            failure.value = e instanceof Error ? e.message : 'Não foi possível concluir agora. Tente de novo.';
        }
    } finally {
        processing.value = false;
    }
}

// ---- Pedido em andamento: acompanha a confirmação sozinho ----
const order = ref<Order | null>(props.order);
let timer: ReturnType<typeof setTimeout> | null = null;
const waitingSince = ref(Date.now());
const slow = ref(false);

async function poll() {
    if (!order.value) return;
    if (document.hidden) return schedule();
    try {
        const res = await http<{ order: Order | null }>(route('settings.plan.payment.status', { pedido: order.value.id }));
        if (!res.order || res.order.state === 'canceled') {
            order.value = null;
            failure.value = 'O pagamento não foi concluído e nada foi cobrado. Tente de novo ou escolha outra forma de pagamento.';
            return;
        }
        order.value = res.order;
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
    if (!o || o.state === 'paid' || o.state === 'canceled') return;
    timer = setTimeout(poll, o.method === 'boleto' ? 15000 : o.state === 'processing' ? 3000 : 5000);
}
watch(
    () => order.value?.state,
    (state, old) => {
        if (state !== old) waitingSince.value = Date.now();
        if (state === 'paid' && old && old !== 'paid') toast('Pagamento confirmado. Seu novo plano já está ativo.');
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
    method.value = m === 'pix' ? 'credit_card' : m === 'boleto' ? 'pix' : 'pix';
    order.value = null;
    failure.value = null;
    if (code && !applied.value) {
        couponOpen.value = true;
        couponInput.value = code;
        void applyCoupon(code);
    }
}
function cancelOrder() {
    router.post(route('settings.plan.cancel'));
}
async function copy(text: string, what: string) {
    try {
        await navigator.clipboard.writeText(text);
        toast(`${what} copiado.`);
    } catch {
        toast('Não foi possível copiar. Selecione o texto e copie.', 'error');
    }
}
/** "2026-11-11 23:59:59" (horário de Brasília, como o Asaas manda) → "11/11/2026 às 23:59". */
function pixExpiry(v: string | null): string | null {
    const m = v ? /^(\d{4}-\d{2}-\d{2})[ T](\d{2}:\d{2})/.exec(v) : null;
    return m ? `${formatDate(m[1])} às ${m[2]}` : null;
}
// Nome base da oferta ("Selo"): o ciclo aparece à parte, sem repetir "Selo Anual anual".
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
const extBtn = (variant: 'accent' | 'secondary') => [
    'inline-flex h-10 items-center justify-center gap-2 rounded-sm border px-3 text-base font-medium whitespace-nowrap transition-colors duration-100',
    variant === 'accent' ? 'border-transparent bg-accent-600 text-white hover:bg-accent-700' : 'border-ink-500 bg-transparent text-ink-900 hover:bg-ink-050',
];
</script>

<template>
    <Head title="Pagamento" />
    <SettingsLayout title="Contratar plano" width="max-w-5xl">
        <template #actions>
            <UiButton variant="ghost" :href="route('settings.plan')"><ArrowLeft :size="20" />Voltar aos planos</UiButton>
        </template>

        <div class="grid grid-cols-1 max-w-5xl gap-6 lg:grid-cols-[minmax(0,1fr)_360px] lg:items-start">
            <!-- Resumo do pedido: primeiro no celular, fixo ao lado no computador -->
            <aside class="lg:sticky lg:top-24 lg:order-2" aria-labelledby="resumo-titulo">
                <section class="rounded-lg border border-ink-100 bg-white">
                    <div class="border-b border-ink-100 p-5">
                        <p id="resumo-titulo" class="text-xs font-semibold tracking-wide text-ink-700 uppercase">Resumo do pedido</p>
                        <div class="mt-3 flex items-start justify-between gap-2">
                            <h2 class="text-lg font-semibold">Plano {{ orderPlan }}</h2>
                            <UiBadge v-if="offer.badge" tone="info">{{ offer.badge }}</UiBadge>
                        </div>
                        <p v-if="offer.description" class="mt-1 text-sm text-ink-700">{{ offer.description }}</p>
                        <div v-if="canToggle && !order" class="mt-4 flex rounded-sm border border-ink-100 bg-ink-050 p-0.5" role="group" aria-label="Periodicidade da cobrança">
                            <button type="button" class="flex-1 rounded-sm px-3 py-1.5 text-sm" :class="cycle === 'yearly' ? 'bg-white font-semibold shadow-sm' : 'text-ink-700'" :aria-pressed="cycle === 'yearly'" @click="setCycle('yearly')">
                                Anual<span v-if="offer.yearly?.savings_pct" class="ml-1 text-xs font-semibold text-success-600">−{{ offer.yearly.savings_pct }}%</span>
                            </button>
                            <button type="button" class="flex-1 rounded-sm px-3 py-1.5 text-sm" :class="cycle === 'monthly' ? 'bg-white font-semibold shadow-sm' : 'text-ink-700'" :aria-pressed="cycle === 'monthly'" @click="setCycle('monthly')">
                                Mensal
                            </button>
                        </div>
                    </div>
                    <div class="space-y-3 p-5 text-sm">
                        <dl class="space-y-2">
                            <div class="flex justify-between gap-4">
                                <dt>Plano {{ orderPlan }} {{ shownCycle === 'yearly' ? 'anual' : 'mensal' }}</dt>
                                <dd class="tabular-nums">{{ money(shownDiscount ? shownList : shownPrice) }}</dd>
                            </div>
                            <div v-if="shownPlanDiscount" class="flex justify-between gap-4 text-success-600">
                                <dt>Desconto de {{ shownPlanDiscountPct }}%</dt>
                                <dd class="tabular-nums">−{{ money(shownPlanDiscount) }}</dd>
                            </div>
                            <div v-if="shownCoupon" class="flex justify-between gap-4 text-success-600">
                                <dt>Cupom {{ shownCoupon.code }} ({{ shownCoupon.pct }}%)</dt>
                                <dd class="tabular-nums">−{{ money(shownCoupon.discount) }}</dd>
                            </div>
                            <div v-if="shownCycle === 'yearly' && offer.yearly" class="flex justify-between gap-4 text-ink-700">
                                <dt>Equivale a</dt>
                                <dd class="tabular-nums">{{ money(shownPerMonth) }}/mês</dd>
                            </div>
                            <div v-if="shownCycle === 'yearly' && offer.yearly?.savings_value" class="flex justify-between gap-4 text-success-600">
                                <dt>Economia em relação ao mensal</dt>
                                <dd class="tabular-nums">−{{ money(offer.yearly.savings_value) }}</dd>
                            </div>
                        </dl>

                        <!-- Cupom de desconto, em destaque (fundo névoa, raio 8): conferido na hora; com o pedido gerado, fica só a linha acima -->
                        <div v-if="!order" class="rounded-md bg-accent-100 p-3">
                            <p v-if="applied" class="flex items-center justify-between gap-3">
                                <span class="inline-flex min-w-0 items-center gap-1.5"><BadgePercent :size="18" class="shrink-0 text-success-600" /><span class="truncate">Cupom <b class="font-semibold">{{ applied.code }}</b> aplicado</span></span>
                                <button type="button" class="shrink-0 text-sm font-medium text-accent-600 hover:underline" @click="removeCoupon">Remover</button>
                            </p>
                            <button v-else-if="!couponOpen" type="button" class="flex w-full items-center gap-1.5 text-left text-sm font-medium text-accent-600 hover:underline" @click="couponOpen = true">
                                <BadgePercent :size="18" class="shrink-0" />Tenho um cupom de desconto
                            </button>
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
                                <UiButton class="mt-6 shrink-0" :loading="couponBusy" @click="applyCoupon()">Aplicar</UiButton>
                            </div>
                        </div>

                        <dl>
                            <div class="flex items-baseline justify-between gap-4 border-t border-ink-100 pt-3">
                                <dt class="text-base font-semibold">Total hoje</dt>
                                <dd class="font-display text-2xl font-semibold tabular-nums">{{ money(shownPrice) }}</dd>
                            </div>
                        </dl>
                        <p class="text-xs text-ink-700">
                            Depois, {{ money(shownPrice) }} por {{ per(shownCycle) }}<template v-if="shownCoupon"> (com {{ shownPlanDiscount ? 'os descontos' : 'o cupom' }}, enquanto você mantiver o plano e o ciclo)</template
                            ><template v-else-if="shownDiscount"> (com o desconto)</template>, com renovação automática<template v-if="!order"> a partir de {{ formatDate(renewal) }}</template>. Para cancelar, fale com o suporte.
                        </p>
                        <p v-if="trial && !order" class="text-xs text-ink-700">
                            Você está no teste grátis do plano {{ trial.plan }} até {{ formatDate(trial.until) }}. Ao pagar, a assinatura começa hoje e o teste termina.
                        </p>
                    </div>
                    <ul v-if="offer.highlights.length" class="hidden space-y-2 border-t border-ink-100 p-5 text-sm lg:block">
                        <li v-for="h in offer.highlights.slice(0, 5)" :key="h" class="flex gap-2"><Check :size="16" class="mt-0.5 shrink-0 text-accent-600" />{{ h }}</li>
                    </ul>
                    <p class="flex gap-2 border-t border-ink-100 p-5 text-xs text-ink-700">
                        <ShieldCheck :size="16" class="shrink-0 text-accent-600" />
                        <span
                            >Pagamento processado pelo Asaas.<template v-if="currentPlan"> Seu plano atual ({{ currentPlan.name }}) continua valendo até a confirmação.</template></span
                        >
                    </p>
                </section>
            </aside>

            <div class="min-w-0 space-y-4 lg:order-1">
                <!-- Pagamento confirmado -->
                <section v-if="order?.state === 'paid'" class="rounded-lg border border-ink-100 bg-white p-8 text-center">
                    <CircleCheck :size="48" filled class="mx-auto text-success-600" />
                    <h2 class="mt-4 text-2xl font-semibold">Pagamento confirmado</h2>
                    <p class="mt-2 text-ink-700">Seu plano <b class="text-ink-900">{{ orderPlan }}</b> já está ativo. Obrigado por escolher o ODSign!</p>
                    <div class="mt-6 flex flex-wrap justify-center gap-2">
                        <UiButton variant="accent" :href="route('home')">Começar a usar</UiButton>
                        <UiButton :href="route('settings.plan')">Ver plano e cobrança</UiButton>
                    </div>
                </section>

                <!-- Cartão sendo confirmado -->
                <section v-else-if="order?.state === 'processing'" class="rounded-lg border border-ink-100 bg-white p-8 text-center" aria-live="polite">
                    <UiSpinner size="lg" label="Confirmando o pagamento" />
                    <h2 class="mt-4 text-xl font-semibold">Confirmando o pagamento com a operadora do cartão</h2>
                    <p class="mt-2 text-sm text-ink-700">Isso costuma levar poucos segundos. Não feche nem atualize esta página.</p>
                    <p v-if="slow && order.confirming" class="mt-4 text-sm text-ink-700">Está demorando mais que o normal. Assim que a operadora responder, esta página atualiza sozinha; nenhum valor é cobrado duas vezes.</p>
                    <div v-else-if="slow" class="mt-6 flex flex-wrap justify-center gap-2">
                        <UiButton variant="ghost" @click="otherMethod">Pagar de outra forma</UiButton>
                    </div>
                </section>

                <!-- Pix gerado -->
                <section v-else-if="order?.state === 'awaiting' && order.method === 'pix'" class="rounded-lg border border-ink-100 bg-white p-6">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h2 class="flex items-center gap-2 text-lg font-semibold"><QrCode :size="20" class="text-accent-600" />Pague com Pix</h2>
                        <span class="inline-flex items-center gap-2 text-sm text-ink-700" aria-live="polite"><UiSpinner size="sm" label="Aguardando" />Aguardando pagamento</span>
                    </div>
                    <div v-if="order.pix" class="mt-5 grid grid-cols-1 gap-6 sm:grid-cols-[200px_minmax(0,1fr)]">
                        <img v-if="order.pix.image" :src="`data:image/png;base64,${order.pix.image}`" alt="QR Code Pix" class="mx-auto size-[200px] rounded-sm border border-ink-100" />
                        <div class="min-w-0 space-y-4">
                            <ol class="space-y-1.5 text-sm">
                                <li><b>1.</b> Abra o app do seu banco e escolha <b>Pix</b>.</li>
                                <li><b>2.</b> Leia o QR Code ou use o <b>Pix copia e cola</b>.</li>
                                <li><b>3.</b> Confira o valor de <b>{{ money(order.value) }}</b> e confirme.</li>
                            </ol>
                            <div>
                                <p class="ods-label">Pix copia e cola</p>
                                <div class="flex gap-2">
                                    <input :value="order.pix.payload" readonly aria-label="Código Pix copia e cola" class="h-10 min-w-0 flex-1 rounded-sm border border-ink-500 bg-surface-muted px-3 font-medium tabular-nums text-xs text-ink-900" @focus="($event.target as HTMLInputElement).select()" />
                                    <UiButton variant="accent" @click="copy(order.pix.payload, 'Código Pix')"><Copy :size="20" />Copiar</UiButton>
                                </div>
                                <p v-if="pixExpiry(order.pix.expires_at)" class="ods-help mt-1">Válido até {{ pixExpiry(order.pix.expires_at) }}.</p>
                            </div>
                        </div>
                    </div>
                    <UiAlert v-else tone="warning" class="mt-5">
                        Não conseguimos carregar o QR Code agora.
                        <a v-if="order.invoice_url" :href="order.invoice_url" target="_blank" rel="noopener" class="font-medium text-accent-600 hover:underline">Abra a cobrança</a
                        ><template v-else>Aguarde alguns segundos</template> ou tente outra forma de pagamento.
                    </UiAlert>
                    <p class="mt-5 border-t border-ink-100 pt-4 text-sm text-ink-700">Assim que o Pix for pago, esta página atualiza sozinha e o plano é ativado na hora.</p>
                    <div class="mt-3 flex flex-wrap gap-2">
                        <UiButton variant="ghost" size="sm" @click="otherMethod">Pagar de outra forma</UiButton>
                        <UiButton variant="ghost" size="sm" @click="cancelOrder">Cancelar pedido</UiButton>
                    </div>
                </section>

                <!-- Boleto gerado -->
                <section v-else-if="order?.state === 'awaiting' && order.method === 'boleto'" class="rounded-lg border border-ink-100 bg-white p-6">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h2 class="flex items-center gap-2 text-lg font-semibold"><Barcode :size="20" class="text-accent-600" />Boleto gerado</h2>
                        <span v-if="order.due_date" class="text-sm text-ink-700">Vence em {{ formatDate(order.due_date) }}</span>
                    </div>
                    <div v-if="order.boleto" class="mt-5 space-y-4">
                        <div>
                            <p class="ods-label">Linha digitável</p>
                            <p class="rounded-sm border border-ink-100 bg-surface-muted px-3 py-2.5 font-medium tabular-nums text-sm break-all">{{ order.boleto.line }}</p>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <UiButton variant="accent" @click="copy(order.boleto.line, 'Código do boleto')"><Copy :size="20" />Copiar código</UiButton>
                            <a v-if="order.boleto.pdf_url" :href="order.boleto.pdf_url" target="_blank" rel="noopener" :class="extBtn('secondary')"><Download :size="20" />Baixar boleto (PDF)</a>
                        </div>
                    </div>
                    <UiAlert v-else tone="warning" class="mt-5">
                        Não conseguimos carregar o boleto agora.
                        <a v-if="order.invoice_url" :href="order.invoice_url" target="_blank" rel="noopener" class="font-medium text-accent-600 hover:underline">Abra a cobrança</a
                        ><template v-else>Aguarde alguns segundos</template> ou tente outra forma de pagamento.
                    </UiAlert>
                    <p class="mt-5 border-t border-ink-100 pt-4 text-sm text-ink-700">
                        O banco leva até 3 dias úteis para confirmar o pagamento. Você pode fechar esta página: o plano é ativado sozinho na confirmação, e o boleto continua em Plano e cobrança.
                    </p>
                    <div class="mt-3 flex flex-wrap gap-2">
                        <UiButton variant="ghost" size="sm" @click="otherMethod">Pagar de outra forma</UiButton>
                        <UiButton variant="ghost" size="sm" @click="cancelOrder">Cancelar pedido</UiButton>
                    </div>
                </section>

                <!-- Pedido antigo ("cliente escolhe" na página do Asaas) -->
                <section v-else-if="order?.state === 'awaiting'" class="rounded-lg border border-ink-100 bg-white p-6">
                    <h2 class="text-lg font-semibold">Pedido aguardando pagamento</h2>
                    <p class="mt-2 text-sm text-ink-700">Este pedido foi criado antes da nova página de pagamento. Pague pela cobrança já emitida ou escolha uma forma de pagamento aqui.</p>
                    <div class="mt-4 flex flex-wrap gap-2">
                        <a v-if="order.invoice_url" :href="order.invoice_url" target="_blank" rel="noopener" :class="extBtn('accent')"><ExternalLink :size="20" />Abrir a cobrança</a>
                        <UiButton @click="otherMethod">Escolher forma de pagamento</UiButton>
                    </div>
                </section>

                <!-- Formulário -->
                <form v-else class="space-y-4" novalidate @submit.prevent="submit">
                    <UiAlert v-if="otherPending" tone="warning">
                        Você tem um pedido do plano <b>{{ otherPending.plan }}</b> aguardando pagamento. Ao concluir este, aquele pedido é cancelado.
                    </UiAlert>

                    <section class="rounded-lg border border-ink-100 bg-white p-6">
                        <h2 class="text-lg font-semibold">Dados de cobrança</h2>
                        <dl class="mt-3 grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                            <div>
                                <dt class="text-ink-700">Conta</dt>
                                <dd class="font-medium">{{ account.name }}</dd>
                            </div>
                            <div v-if="account.has_document">
                                <dt class="text-ink-700">CPF ou CNPJ</dt>
                                <dd class="font-medium tabular-nums">{{ account.document }}</dd>
                            </div>
                        </dl>
                        <UiInput
                            v-if="!account.has_document"
                            id="ck-document"
                            :model-value="form.document"
                            class="mt-4"
                            label="CPF ou CNPJ da conta"
                            required
                            inputmode="numeric"
                            autocomplete="off"
                            placeholder="000.000.000-00"
                            :error="errors.document"
                            help="Vai na cobrança como pagador."
                            @update:model-value="(v) => onDoc('document', String(v ?? ''))"
                        />
                    </section>

                    <section class="rounded-lg border border-ink-100 bg-white p-6">
                        <h2 class="text-lg font-semibold">Forma de pagamento</h2>
                        <div class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-3" role="radiogroup" aria-label="Forma de pagamento">
                            <label
                                v-for="m in METHODS"
                                :key="m.value"
                                class="flex items-start gap-3 rounded-lg border p-3 transition-colors duration-100"
                                :class="method === m.value ? 'border-accent-600 bg-accent-100' : 'border-ink-100 hover:bg-ink-050'"
                            >
                                <input v-model="method" type="radio" name="method" :value="m.value" class="mt-1 h-4 w-4 accent-accent-600" />
                                <span class="min-w-0">
                                    <span class="flex items-center gap-1.5 text-sm font-semibold"><component :is="m.icon" :size="18" />{{ m.label }}</span>
                                    <span class="block text-xs text-ink-700">{{ m.hint }}</span>
                                </span>
                            </label>
                        </div>

                        <!-- Cartão -->
                        <div v-if="method === 'credit_card'" class="mt-6 space-y-4">
                            <!-- Bandeiras aceitas: a do número digitado fica em destaque, as outras esmaecem -->
                            <ul class="grid max-w-xs grid-cols-6 gap-1 sm:flex sm:max-w-none sm:flex-wrap sm:gap-2" aria-label="Bandeiras aceitas">
                                <li
                                    v-for="[key, label] in brands"
                                    :key="key"
                                    v-tooltip="label"
                                    class="flex h-7 items-center justify-center sm:h-9 sm:w-14 rounded-sm border bg-white p-1 transition-opacity duration-100"
                                    :class="brand === key ? 'border-accent-600' : brand ? 'border-ink-100 opacity-30' : 'border-ink-100'"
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
                            <div class="grid grid-cols-2 gap-4">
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

                            <div class="border-t border-ink-100 pt-4">
                                <h3 class="text-sm font-semibold">Titular do cartão</h3>
                                <p class="text-xs text-ink-700">A operadora pede esses dados para aprovar a compra.</p>
                            </div>
                            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <UiInput
                                    id="ck-holder-doc"
                                    :model-value="form.holder_document"
                                    label="CPF ou CNPJ do titular"
                                    required
                                    inputmode="numeric"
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
                            <p class="flex gap-2 rounded-sm bg-surface-muted p-3 text-xs text-ink-700">
                                <Lock :size="16" class="shrink-0 text-accent-600" />
                                <span>Os dados do cartão seguem por conexão segura direto para o Asaas, que processa o pagamento. O ODSign não guarda o número do cartão nem o código de segurança.</span>
                            </p>
                        </div>

                        <!-- Pix -->
                        <div v-else-if="method === 'pix'" class="mt-6 rounded-sm bg-surface-muted p-4 text-sm">
                            <p>Ao continuar, geramos um QR Code Pix de <b>{{ money(total) }}</b> para você pagar no app do seu banco. A confirmação leva segundos e o plano é ativado na hora.</p>
                            <p class="mt-2 text-ink-700">Nas renovações, a nova cobrança Pix aparece em Plano e cobrança.</p>
                        </div>

                        <!-- Boleto -->
                        <div v-else class="mt-6 rounded-sm bg-surface-muted p-4 text-sm">
                            <p>Ao continuar, geramos um boleto de <b>{{ money(total) }}</b> com vencimento em 3 dias. O banco leva até 3 dias úteis para confirmar o pagamento; o plano é ativado na confirmação.</p>
                            <p class="mt-2 text-ink-700">Nas renovações, o novo boleto aparece em Plano e cobrança.</p>
                        </div>
                    </section>

                    <UiAlert v-if="failure" tone="danger">{{ failure }}</UiAlert>

                    <div class="space-y-3">
                        <UiButton type="submit" variant="accent" size="lg" block :loading="processing"><Lock v-if="method === 'credit_card'" :size="20" />{{ cta }}</UiButton>
                        <p class="text-center text-xs text-ink-700">
                            Ao continuar, você autoriza a cobrança de {{ money(total) }} agora e a cada {{ per(cycle) }} até cancelar. O plano muda quando o pagamento for confirmado.
                        </p>
                    </div>
                </form>
            </div>
        </div>
    </SettingsLayout>
</template>
