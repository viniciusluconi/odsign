<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { PenLine, MoreVertical, CircleCheck, Ban, CircleX, Clock, Lock, Download, ChevronRight, MessageCircle, MessageSquareText, IdCard, FileCheck, FileText, FileArchive, Link2, MailCheck, ScanFace } from '@/icons';
import AppLogo from '@/Components/AppLogo.vue';
import PdfDocument from '@/Components/PdfDocument.vue';
import SignatureAdopt from '@/Components/SignatureAdopt.vue';
import IdDocumentCapture from '@/Components/Signing/IdDocumentCapture.vue';
import SelfieCapture from '@/Components/Signing/SelfieCapture.vue';
import TaxIdDialog from '@/Components/Signing/TaxIdDialog.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiModal from '@/Components/ui/UiModal.vue';
import UiCheckbox from '@/Components/ui/UiCheckbox.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiTextarea from '@/Components/ui/UiTextarea.vue';
import UiDropdown from '@/Components/ui/UiDropdown.vue';
import UiToaster from '@/Components/ui/UiToaster.vue';
import UiSpinner from '@/Components/ui/UiSpinner.vue';
import { http } from '@/lib/http';
import type { AuthMethod } from '@/types';
import { toast } from '@/lib/toast';
import type { DocumentInfo, FieldInfo } from '@/types';
import UiSelect from '@/Components/ui/UiSelect.vue';

const appName = computed(() => usePage().props.app?.name ?? 'ODSign');

const props = defineProps<{
    token: string;
    state: 'sign' | 'signed' | 'finalizing' | 'completed' | 'declined' | 'voided' | 'expired' | 'waiting' | 'correcting';
    needsCode: boolean;
    /** Remetente exigiu código pelo WhatsApp (depois do código de acesso, se houver os dois). */
    needsWhatsApp?: boolean;
    whatsapp?: { masked: string; sent: boolean; resend_in: number; ttl: number } | null;
    /** Remetente exigiu código por SMS (forma de envio SMS). */
    needsSms?: boolean;
    sms?: { masked: string; sent: boolean; resend_in: number; ttl: number } | null;
    needsConsent: boolean;
    /** Termos de uso e Política de privacidade (links no termo e no rodapé). */
    legal?: { terms_url: string | null; privacy_url: string | null };
    /** Forma de autenticação escolhida pelo remetente (null: envelope antigo, assinatura pelos campos). */
    auth?: {
        method: AuthMethod;
        label: string;
        token?: { channel: 'email' | 'sms' | 'whatsapp'; masked: string; sent: boolean; resend_in: number; ttl: number };
        document?: {
            available: boolean;
            types: Record<string, string>;
            front: { type: string; recognized: string; captured_at: string | null } | null;
            back: { type: string; recognized: string; captured_at: string | null } | null;
            handoff_url: string;
        };
        selfie?: {
            available: boolean;
            types: Record<string, string>;
            photo: { type: string; recognized: string; captured_at: string | null } | null;
            handoff_url: string;
        };
    } | null;
    /** CPF ou CNPJ pedido antes de assinar (null: o remetente não pediu). */
    taxId?: { value: string | null; kind: 'cpf' | 'cnpj' | null } | null;
    envelope: { id: string; subject: string; message: string | null; sender: { name: string; email: string }; status: string; void_reason: string | null; has_final: boolean; final_url?: string | null; expires_at: string | null; proofs?: { package: boolean; timestamp_issued: boolean } | null };
    recipient: { id: number; name: string; email: string; type: string; initials: string; private_message: string | null; has_signature: boolean; signature_type?: string | null; signature_image?: string | null; initials_image?: string | null };
    documents: DocumentInfo[];
    fields: FieldInfo[];
    savedSignature: { full_name: string; initials: string; type: string; font: string | null } | null;
}>();

const fields = ref<FieldInfo[]>(props.fields.map((f) => ({ ...f })));
/** Documento fechado até informar o código de acesso e/ou o código pelo celular (WhatsApp ou SMS). */
const locked = computed(() => props.needsCode || !!props.needsWhatsApp || !!props.needsSms);
const consentOpen = ref(props.state === 'sign' && props.needsConsent && !locked.value);
const consentChecked = ref(false);
const adoptOpen = ref(false);
const declineOpen = ref(false);
const adopter = ref<InstanceType<typeof SignatureAdopt> | null>(null);
const adopting = ref(false);
const finishing = ref(false);
const started = ref(false);
const zoom = ref(window.innerWidth < 900 ? Math.max(0.5, (window.innerWidth - 32) / 612) : 1.2);
const codeForm = useForm({ code: '' });
// ---------------------------------------------------------------- código pelo WhatsApp
const waForm = useForm({ code: '' });
const waSending = ref(false);
const waError = ref<string | null>(null);
const waWait = ref(props.whatsapp?.resend_in ?? 0);
let waTimer: ReturnType<typeof setInterval> | undefined;
onMounted(() => (waTimer = setInterval(() => (waWait.value = Math.max(0, waWait.value - 1)), 1000)));
onBeforeUnmount(() => clearInterval(waTimer));

// Todos assinaram e o documento final está sendo gerado: a página se atualiza sozinha até ele ficar pronto (até ~5 min).
const FINALIZE_POLLS = 100;
const finalizePolls = ref(0);
let finalizeTimer: ReturnType<typeof setTimeout> | undefined;
function pollFinalizing() {
    clearTimeout(finalizeTimer);
    if (props.state !== 'finalizing' || finalizePolls.value >= FINALIZE_POLLS) return;
    finalizeTimer = setTimeout(() => {
        finalizePolls.value++;
        router.reload({ onFinish: pollFinalizing });
    }, 3000);
}
onMounted(pollFinalizing);
watch(() => props.state, pollFinalizing);
onBeforeUnmount(() => clearTimeout(finalizeTimer));
watch(
    () => props.whatsapp?.resend_in,
    (v) => (waWait.value = v ?? 0),
);
function sendWhatsAppCode() {
    router.post(route('signing.whatsapp.send', props.token), {}, {
        preserveScroll: true,
        onStart: () => ((waSending.value = true), (waError.value = null)),
        onError: (e) => (waError.value = (e.whatsapp as string) ?? 'Não foi possível enviar o código.'),
        onFinish: () => (waSending.value = false),
    });
}
const onlyDigits = (v: string | number | null | undefined) => (waForm.code = String(v ?? '').replace(/\D/g, '').slice(0, 6));
// ---------------------------------------------------------------- código por SMS
const smsForm = useForm({ code: '' });
const smsSending = ref(false);
const smsError = ref<string | null>(null);
const smsWait = ref(props.sms?.resend_in ?? 0);
let smsTimer: ReturnType<typeof setInterval> | undefined;
onMounted(() => (smsTimer = setInterval(() => (smsWait.value = Math.max(0, smsWait.value - 1)), 1000)));
onBeforeUnmount(() => clearInterval(smsTimer));
watch(
    () => props.sms?.resend_in,
    (v) => (smsWait.value = v ?? 0),
);
function sendSmsCode() {
    router.post(route('signing.sms.send', props.token), {}, {
        preserveScroll: true,
        onStart: () => ((smsSending.value = true), (smsError.value = null)),
        onError: (e) => (smsError.value = (e.sms as string) ?? 'Não foi possível enviar o código.'),
        onFinish: () => (smsSending.value = false),
    });
}
const smsDigits = (v: string | number | null | undefined) => (smsForm.code = String(v ?? '').replace(/\D/g, '').slice(0, 6));
const declineForm = useForm({ reason: '' });
const hasSignature = ref(props.recipient.has_signature);
// ---------------------------------------------------------------- forma de autenticação
const method = computed<AuthMethod | null>(() => props.auth?.method ?? null);
/** Assinatura manuscrita já desenhada nesta sessão (ou antes, pelo mesmo link). */
const drawn = ref(props.recipient.has_signature && props.recipient.signature_type === 'draw');
/** O desenho foi aberto pelo botão Assinar: ao adotar, a assinatura é concluída em seguida. */
const finishAfterAdopt = ref(false);
const captureOpen = ref(false);
const selfieOpen = ref(false);
// ---------------------------------------------------------------- CPF ou CNPJ antes de assinar
const taxIdValue = ref<string | null>(props.taxId?.value ?? null);
const taxIdOpen = ref(false);
/** O passo do CPF foi aberto pelo botão Assinar: ao confirmar, a assinatura segue para a forma de autenticação. */
const continueAfterTaxId = ref(false);
watch(
    () => props.taxId?.value,
    (v) => (taxIdValue.value = v ?? null),
);
function onTaxIdSaved(v: string) {
    taxIdValue.value = v;
    if (continueAfterTaxId.value) {
        continueAfterTaxId.value = false;
        finish();
    }
}
function changeTaxId() {
    continueAfterTaxId.value = false;
    taxIdOpen.value = true;
}
const tokenOpen = ref(false);
const tokenCode = ref('');
const tokenError = ref<string | null>(null);
const tokenSending = ref(false);
const tokenSent = ref(!!props.auth?.token?.sent);
const tokenWait = ref(props.auth?.token?.resend_in ?? 0);
let tokenTimer: ReturnType<typeof setInterval> | undefined;
onMounted(() => (tokenTimer = setInterval(() => (tokenWait.value = Math.max(0, tokenWait.value - 1)), 1000)));
onBeforeUnmount(() => clearInterval(tokenTimer));
const tokenVia = computed(() => (method.value === 'email' ? 'por e-mail' : method.value === 'sms' ? 'por SMS' : 'pelo WhatsApp'));
const usesToken = computed(() => method.value === 'email' || method.value === 'sms' || method.value === 'whatsapp');
/** Link pessoal: a assinatura só pede a confirmação na tela. */
const linkConfirmOpen = ref(false);
async function sendToken() {
    tokenSending.value = true;
    tokenError.value = null;
    try {
        const res = await http<{ resend_in: number }>(route('signing.token.send', props.token), 'POST');
        tokenSent.value = true;
        tokenWait.value = res.resend_in;
    } catch (e) {
        tokenError.value = (e as Error).message;
    } finally {
        tokenSending.value = false;
    }
}
function openToken() {
    tokenOpen.value = true;
    if (!tokenSent.value) void sendToken();
}
const tokenDigits = (v: string | number | null | undefined) => (tokenCode.value = String(v ?? '').replace(/\D/g, '').slice(0, 6));
function onCaptureClose() {
    captureOpen.value = false;
    selfieOpen.value = false;
    // Fotos aceitas ficam no servidor: a página passa a saber dos lados já reconhecidos (e, se a assinatura terminou no
    // celular, da nova situação, com os downloads).
    router.reload({ only: ['auth', 'state', 'envelope'] });
}
function onCaptureDone() {
    captureOpen.value = false;
    selfieOpen.value = false;
    submitFinish();
}
const hasFields = computed(() => fields.value.length > 0);
// Termo da janela de assinatura: as iniciais só entram quando a janela as pede (envelopes com campos) ou quando o
// documento tem campo Rubricar desta pessoa; na assinatura manuscrita só desenhada, não há iniciais.
const adoptTerms = computed(() =>
    method.value !== 'signature' || fields.value.some((f) => f.type === 'initials')
        ? 'concordo que a assinatura e as iniciais sejam a representação eletrônica da minha assinatura e iniciais para todos os fins em que eu as utilizar em documentos, inclusive contratos juridicamente vinculativos.'
        : 'concordo que a assinatura desenhada seja a representação eletrônica da minha assinatura para todos os fins em que eu a utilizar em documentos, inclusive contratos juridicamente vinculativos.',
);
const downloads = [
    { kind: 'signed', label: 'Documento assinado', help: 'O documento com a trilha de assinaturas no final', icon: FileCheck },
    { kind: 'original', label: 'Documento original', help: 'O documento como foi enviado, antes das assinaturas', icon: FileText },
    { kind: 'package', label: 'Trilha completa (.zip)', help: 'Documento assinado, original, comprovante e provas de integridade', icon: FileArchive },
];
const AUTH_ICONS: Record<AuthMethod, unknown> = { link: Link2, signature: PenLine, email: MailCheck, sms: MessageSquareText, whatsapp: MessageCircle, document: IdCard, selfie: ScanFace };
const actionLabel = computed(() => (method.value ? 'Assinar' : 'Concluir'));
const howText = computed(() => {
    switch (method.value) {
        case 'link':
            return 'Leia o documento e selecione Assinar para confirmar sua assinatura.';
        case 'signature':
            return 'Leia o documento e selecione Assinar para desenhar sua assinatura.';
        case 'email':
        case 'sms':
        case 'whatsapp':
            return `Leia o documento e selecione Assinar: enviaremos um código ${tokenVia.value} para ${props.auth?.token?.masked ?? (method.value === 'email' ? 'o seu e-mail' : 'o seu celular')}.`;
        case 'document':
            return 'Leia o documento e selecione Assinar para fotografar a frente e o verso do seu documento pessoal.';
        case 'selfie':
            return 'Leia o documento e selecione Assinar para tirar uma selfie segurando o seu documento pessoal.';
        default:
            return 'Você preencheu os campos obrigatórios. Revise e selecione Concluir.';
    }
});
/** Antes da forma de autenticação, o CPF ou CNPJ (quando pedido e ainda não informado). */
const taxIdNote = computed(() => (props.taxId && !taxIdValue.value ? 'Antes, você vai digitar o seu CPF.' : null));

const isAuto = (t: string) => ['date_signed', 'name', 'email'].includes(t);
const filled = (f: FieldInfo) => f.value !== null && f.value !== undefined && f.value !== '';
const pending = computed(() => fields.value.filter((f) => f.required && !f.read_only && !isAuto(f.type) && !filled(f)));
const ready = computed(() => pending.value.length === 0);

async function save(f: FieldInfo, value: string | null) {
    f.value = value;
    try {
        await http(route('signing.field', [props.token, f.id]), 'PUT', { value });
    } catch (e) {
        toast((e as Error).message, 'error');
    }
}
function goNext() {
    started.value = true;
    const next = pending.value[0];
    if (!next) return;
    const el = document.querySelector<HTMLElement>(`[data-field-id="${next.id}"]`);
    el?.scrollIntoView({ behavior: 'smooth', block: 'center' });
    nextTick(() => (el?.querySelector('input,select,textarea,button') as HTMLElement | null)?.focus());
}
function clickSignature(f: FieldInfo) {
    if (filled(f) && !hasSignature.value) return;
    adoptOpen.value = true; // também permite trocar a assinatura já adotada
}
async function adopt() {
    const sig = await adopter.value?.produce();
    if (!sig) return;
    adopting.value = true;
    try {
        const res = await http<{ fields: FieldInfo[] }>(route('signing.adopt', props.token), 'POST', { ...sig, remember: true });
        fields.value = res.fields;
        hasSignature.value = true;
        if (sig.type === 'draw') drawn.value = true;
        adoptOpen.value = false;
        signaturePreview.value = sig.signature;
        initialsPreview.value = sig.initials_image;
        if (finishAfterAdopt.value && ready.value) {
            finishAfterAdopt.value = false;
            submitFinish();
        } else nextTick(goNext);
    } catch (e) {
        toast((e as Error).message, 'error');
    } finally {
        adopting.value = false;
    }
}
const signaturePreview = ref<string | null>(props.recipient.signature_image ?? null);
const initialsPreview = ref<string | null>(props.recipient.initials_image ?? null);

/** Assinar/Concluir: campos pendentes primeiro (envelopes antigos); depois, a forma de autenticação escolhida pelo remetente. */
function finish() {
    if (!ready.value) return goNext();
    // CPF ou CNPJ antes de tudo, quando o remetente pediu (marcado por padrão em Preparar).
    if (props.taxId && !taxIdValue.value) {
        continueAfterTaxId.value = true;
        taxIdOpen.value = true;
        return;
    }
    if (method.value === 'signature' && !drawn.value) {
        finishAfterAdopt.value = true;
        adoptOpen.value = true;
        return;
    }
    if (usesToken.value) return openToken();
    if (method.value === 'link') {
        linkConfirmOpen.value = true;
        return;
    }
    if (method.value === 'document' && !(props.auth?.document?.front && props.auth?.document?.back)) {
        if (!props.auth?.document?.available) return toast('A verificação de documentos está indisponível no momento. Tente de novo mais tarde.', 'error');
        captureOpen.value = true;
        return;
    }
    if (method.value === 'selfie' && !props.auth?.selfie?.photo) {
        if (!props.auth?.selfie?.available) return toast('A verificação da selfie está indisponível no momento. Tente de novo mais tarde.', 'error');
        selfieOpen.value = true;
        return;
    }
    submitFinish();
}
function submitFinish(code?: string) {
    finishing.value = true;
    router.post(route('signing.finish', props.token), code ? { code } : {}, {
        // Com erro (token errado, documento faltando) a página fica como está: a janela do token continua aberta.
        preserveState: 'errors',
        preserveScroll: true,
        onFinish: () => (finishing.value = false),
        onError: (e) => {
            if (e.code) tokenError.value = e.code as string;
            else if (e.tax_id) {
                taxIdValue.value = null;
                tokenOpen.value = false;
                continueAfterTaxId.value = true;
                taxIdOpen.value = true;
            } else if (e.document) captureOpen.value = true;
            else if (e.selfie) selfieOpen.value = true;
            else toast(Object.values(e)[0] as string, 'error');
        },
    });
}
function acceptConsent() {
    router.post(route('signing.consent', props.token), {}, { preserveScroll: true, onSuccess: () => (consentOpen.value = false) });
}
const doneInfo = computed(() => {
    switch (props.state) {
        case 'signed': return { icon: CircleCheck, tone: 'text-success-600', title: 'Pronto! Você concluiu sua parte.', text: 'Quando todos assinarem, você receberá o documento final por e-mail.' };
        case 'finalizing': return finalizePolls.value >= FINALIZE_POLLS
            ? { icon: Clock, tone: 'text-ink-700', title: 'Finalizando o documento', text: 'Está demorando mais que o normal. Você receberá o documento assinado assim que ele ficar pronto.' }
            : { icon: null, tone: '', title: 'Finalizando o documento…', text: 'Todos assinaram. Estamos gerando o documento assinado; ele aparece aqui em instantes.' };
        case 'completed': return { icon: CircleCheck, tone: 'text-success-600', title: 'Documento concluído', text: 'Todos assinaram. Baixe o documento assinado, o original ou a trilha completa, ou confira o documento abaixo.' };
        case 'declined': return { icon: CircleX, tone: 'text-danger-600', title: 'Documento recusado', text: 'Este documento foi recusado e não pode mais ser assinado.' };
        case 'voided': return { icon: Ban, tone: 'text-ink-900', title: 'Documento anulado', text: `O remetente anulou este documento. Motivo: ${props.envelope.void_reason ?? '—'}` };
        case 'expired': return { icon: Clock, tone: 'text-warning-600', title: 'Documento expirado', text: 'O prazo para assinatura terminou. Fale com o remetente.' };
        case 'waiting': return { icon: Clock, tone: 'text-ink-700', title: 'Ainda não é a sua vez', text: 'Você receberá um e-mail quando o documento estiver pronto para você.' };
        case 'correcting': return { icon: Clock, tone: 'text-ink-700', title: 'Documento em correção', text: 'O remetente está corrigindo o documento. Aguarde um novo e-mail.' };
        default: return null;
    }
});
const fieldStyle = (f: FieldInfo, scale: number) => ({ left: `${f.x * scale}px`, top: `${f.y * scale}px`, width: `${f.width * scale}px`, height: `${f.height * scale}px`, fontSize: `${Math.max(9, f.font_size * scale)}px` });
</script>

<template>
    <Head :title="envelope.subject" />
    <div class="flex min-h-screen flex-col bg-surface-muted">
        <header class="sticky top-0 z-30 flex h-[70px] items-center gap-4 bg-brand-950 px-5 text-white">
            <AppLogo dark name="" />
            <h1 class="truncate text-xl font-semibold">{{ state === 'sign' && !locked ? 'Revisar e concluir' : envelope.subject }}</h1>
            <div v-if="state === 'sign' && !locked" class="ml-auto flex items-center gap-2">
                <UiButton variant="secondary" class="!border-white/70 !text-white hover:!bg-white/10" :class="{ '!bg-accent-600 !border-accent-600': ready }" :loading="finishing" @click="finish">{{ actionLabel }}</UiButton>
                <UiDropdown :items="[{ label: 'Terminar mais tarde', action: () => toast('Seu progresso foi salvo. Use o mesmo link do e-mail para continuar.', 'info') }, { label: 'Recusar assinar', action: () => (declineOpen = true), danger: true }]">
                    <button type="button" class="rounded-sm p-2 hover:bg-white/10" aria-label="Outras ações"><MoreVertical :size="24" /></button>
                </UiDropdown>
            </div>
        </header>

        <!-- Código de acesso -->
        <main v-if="needsCode" class="flex flex-1 items-center justify-center p-6">
            <form class="w-full max-w-sm rounded-lg border border-ink-100 bg-white p-8" @submit.prevent="codeForm.post(route('signing.code', token))">
                <Lock :size="32" class="mb-3 text-accent-600" />
                <h2 class="text-xl font-semibold">Código de acesso</h2>
                <p class="mt-1 mb-4 text-sm text-ink-700">{{ envelope.sender.name }} protegeu este documento. Digite o código combinado com o remetente.</p>
                <UiInput id="code" v-model="codeForm.code" label="Código" required autofocus autocomplete="off" maxlength="50" :error="codeForm.errors.code" />
                <UiButton type="submit" variant="primary" block class="mt-4" :loading="codeForm.processing">Validar</UiButton>
            </form>
        </main>

        <!-- Código pelo WhatsApp -->
        <main v-else-if="needsWhatsApp && whatsapp && (state === 'sign' || state === 'completed')" class="flex flex-1 items-center justify-center p-6">
            <div class="w-full max-w-sm rounded-lg border border-ink-100 bg-white p-8">
                <MessageCircle :size="32" class="mb-3 text-accent-600" />
                <h2 class="text-xl font-semibold">Confirme que é você</h2>
                <p class="mt-1 mb-4 text-sm text-ink-700">{{ envelope.sender.name }} pediu uma confirmação extra. Enviaremos um código pelo WhatsApp para <b class="tabular-nums">{{ whatsapp.masked }}</b>.</p>
                <UiButton v-if="!whatsapp.sent" variant="primary" block :loading="waSending" @click="sendWhatsAppCode"><MessageCircle :size="20" />Enviar código pelo WhatsApp</UiButton>
                <form v-else class="space-y-4" @submit.prevent="waForm.post(route('signing.whatsapp.verify', token))">
                    <UiInput id="wa-code" :model-value="waForm.code" label="Código de 6 dígitos" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required autofocus class="text-center text-2xl tracking-[0.5em] tabular-nums" :error="waForm.errors.code" @update:model-value="onlyDigits" />
                    <UiButton type="submit" variant="primary" block :loading="waForm.processing" :disabled="waForm.code.length !== 6">Validar</UiButton>
                    <p class="text-xs text-ink-700">O código vale por {{ whatsapp.ttl }} minutos.</p>
                    <button type="button" class="text-sm text-accent-600 hover:underline disabled:text-ink-500 disabled:no-underline" :disabled="waWait > 0 || waSending" @click="sendWhatsAppCode">{{ waWait > 0 ? `Reenviar em ${waWait} s` : 'Reenviar código' }}</button>
                </form>
                <p v-if="waError" class="ods-error" role="alert">{{ waError }}</p>
                <p class="mt-4 text-xs text-ink-700">Não reconhece {{ method === 'email' ? 'este e-mail' : 'este número' }}? Fale com {{ envelope.sender.name }} ({{ envelope.sender.email }}).</p>
            </div>
        </main>

        <!-- Código por SMS -->
        <main v-else-if="needsSms && sms && (state === 'sign' || state === 'completed')" class="flex flex-1 items-center justify-center p-6">
            <div class="w-full max-w-sm rounded-lg border border-ink-100 bg-white p-8">
                <MessageSquareText :size="32" class="mb-3 text-accent-600" />
                <h2 class="text-xl font-semibold">Confirme que é você</h2>
                <p class="mt-1 mb-4 text-sm text-ink-700">{{ envelope.sender.name }} pediu uma confirmação extra. Enviaremos um código por SMS para <b class="tabular-nums">{{ sms.masked }}</b>.</p>
                <UiButton v-if="!sms.sent" variant="primary" block :loading="smsSending" @click="sendSmsCode"><MessageSquareText :size="20" />Enviar código por SMS</UiButton>
                <form v-else class="space-y-4" @submit.prevent="smsForm.post(route('signing.sms.verify', token))">
                    <UiInput id="sms-code" :model-value="smsForm.code" label="Código de 6 dígitos" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required autofocus class="text-center text-2xl tracking-[0.5em] tabular-nums" :error="smsForm.errors.code" @update:model-value="smsDigits" />
                    <UiButton type="submit" variant="primary" block :loading="smsForm.processing" :disabled="smsForm.code.length !== 6">Validar</UiButton>
                    <p class="text-xs text-ink-700">O código vale por {{ sms.ttl }} minutos.</p>
                    <button type="button" class="text-sm text-accent-600 hover:underline disabled:text-ink-500 disabled:no-underline" :disabled="smsWait > 0 || smsSending" @click="sendSmsCode">{{ smsWait > 0 ? `Reenviar em ${smsWait} s` : 'Reenviar código' }}</button>
                </form>
                <p v-if="smsError" class="ods-error" role="alert">{{ smsError }}</p>
                <p class="mt-4 text-xs text-ink-700">Não reconhece {{ method === 'email' ? 'este e-mail' : 'este número' }}? Fale com {{ envelope.sender.name }} ({{ envelope.sender.email }}).</p>
            </div>
        </main>

        <!-- Estados finais -->
        <main v-else-if="doneInfo" class="flex flex-1 flex-col items-center p-6" :class="{ 'justify-center': !envelope.final_url }">
            <div class="w-full max-w-lg rounded-lg border border-ink-100 bg-white p-10 text-center">
                <component :is="doneInfo.icon" v-if="doneInfo.icon" :size="48" filled class="mx-auto" :class="doneInfo.tone" />
                <UiSpinner v-else size="lg" class="mx-auto" />
                <h2 class="mt-4 text-2xl font-semibold">{{ doneInfo.title }}</h2>
                <p class="mt-2 text-ink-700">{{ doneInfo.text }}</p>
                <p class="mt-4 text-sm text-ink-700">{{ envelope.subject }} · enviado por {{ envelope.sender.name }}</p>
                <!-- Três downloads: documento com a trilha no fim, o original enviado e a trilha completa (ZIP com tudo) -->
                <div v-if="state === 'completed' && envelope.has_final" class="mt-6 grid gap-2 text-left">
                    <a v-for="d in downloads" :key="d.kind" :href="route('signing.download', [token, d.kind])" class="flex items-center gap-3 rounded-sm border p-3 hover:bg-ink-050" :class="d.kind === 'signed' ? 'border-accent-600' : 'border-ink-100'">
                        <component :is="d.icon" :size="24" class="shrink-0 text-accent-600" aria-hidden="true" />
                        <span class="min-w-0"><b class="block">{{ d.label }}</b><span class="block text-sm text-ink-700">{{ d.help }}</span></span>
                        <Download :size="20" class="ml-auto shrink-0 text-ink-700" aria-hidden="true" />
                    </a>
                </div>
            </div>
            <div v-if="state === 'completed' && envelope.final_url" class="mt-6 w-full">
                <PdfDocument :url="envelope.final_url" :scale="zoom" :document-id="0" />
            </div>
        </main>

        <!-- Assinatura -->
        <main v-else class="relative flex-1 pb-28">
            <div class="mx-auto max-w-5xl px-4 pt-6">
                <div class="mb-4 rounded-sm border border-ink-100 bg-white p-4 text-sm">
                    <p><b>{{ envelope.sender.name }}</b> ({{ envelope.sender.email }}) enviou este documento para você{{ recipient.type === 'viewer' ? ' visualizar' : ' assinar' }}.</p>
                    <p v-if="envelope.message" class="mt-2 whitespace-pre-line text-ink-700">{{ envelope.message }}</p>
                    <p v-if="recipient.private_message" class="mt-2 text-ink-700"><b>Mensagem para você:</b> {{ recipient.private_message }}</p>
                </div>
            </div>
            <button
                v-if="hasFields && (!ready || !started)"
                type="button"
                class="fixed top-[120px] left-4 z-20 flex h-12 items-center gap-1 bg-brand-900 pr-6 pl-5 font-medium text-white [clip-path:polygon(0_0,85%_0,100%_50%,85%_100%,0_100%)]"
                @click="goNext"
            >
                {{ !started ? 'Iniciar' : pending[0]?.type === 'signature' ? 'Assinar' : 'Próximo' }}<ChevronRight :size="20" />
            </button>
            <div v-for="d in documents" :key="d.id" class="mb-8">
                <PdfDocument :url="d.url" :scale="zoom" :document-id="d.id">
                    <template #overlay="{ page, scale }">
                        <div
                            v-for="f in fields.filter((x) => x.document_id === d.id && x.page === page)"
                            :key="f.id"
                            class="absolute"
                            :style="fieldStyle(f, scale)"
                            :data-field-id="f.id"
                            v-tooltip="f.tooltip || (f.required ? 'Obrigatório' : 'Opcional')"
                        >
                            <!-- assinatura / iniciais -->
                            <button
                                v-if="f.type === 'signature' || f.type === 'initials'"
                                type="button"
                                class="flex h-full w-full flex-col items-center justify-center rounded-[2px] text-[10px] font-semibold transition"
                                :class="filled(f) ? 'border-l-2 border-accent-600 bg-transparent' : 'bg-accent-600 text-white hover:bg-accent-700'"
                                :aria-label="f.type === 'signature' ? 'Assinar aqui' : 'Rubricar aqui'"
                                @click="clickSignature(f)"
                            >
                                <template v-if="filled(f)">
                                    <img v-if="(f.type === 'signature' ? signaturePreview : initialsPreview)" :src="(f.type === 'signature' ? signaturePreview : initialsPreview)!" alt="Assinatura aplicada" class="max-h-full max-w-full object-contain" />
                                    <span v-else class="font-sig-1 text-lg text-brand-950">{{ f.type === 'signature' ? recipient.name : recipient.initials }}</span>
                                </template>
                                <template v-else><span>{{ f.type === 'signature' ? 'Assinar' : 'Rubricar' }}</span><PenLine :size="16" /></template>
                            </button>
                            <!-- automáticos -->
                            <div v-else-if="isAuto(f.type)" class="flex h-full w-full items-center bg-ink-050/60 px-1 text-ink-700">
                                {{ f.type === 'name' ? recipient.name : f.type === 'email' ? recipient.email : 'Data da assinatura' }}
                            </div>
                            <!-- caixa de seleção -->
                            <label v-else-if="f.type === 'checkbox'" class="flex h-full w-full items-center justify-center rounded-[2px] border border-accent-600 bg-accent-100/70">
                                <input type="checkbox" class="h-full w-full accent-accent-600" :checked="f.value === '1'" :aria-label="f.label || 'Caixa de seleção'" @change="save(f, ($event.target as HTMLInputElement).checked ? '1' : null)" />
                            </label>
                            <!-- lista -->
                            <UiSelect
                                v-else-if="f.type === 'dropdown'"
                                class="h-full w-full"
                                trigger-class="h-full w-full rounded-[2px] border border-accent-600 bg-accent-100/70 px-1"
                                :model-value="f.value ?? null"
                                :disabled="f.read_only"
                                :aria-label="f.label || 'Lista'"
                                placeholder="Selecione"
                                :options="(f.options ?? []).map((o) => ({ value: o, label: o }))"
                                @update:model-value="(v) => save(f, v === null ? null : String(v))"
                            />
                            <!-- texto / número / nota / empresa / cargo -->
                            <textarea
                                v-else-if="f.type === 'note'"
                                class="h-full w-full resize-none rounded-[2px] border border-accent-600 bg-accent-100/70 px-1"
                                :value="f.value ?? ''"
                                :readonly="f.read_only"
                                :maxlength="f.max_length"
                                :placeholder="f.label ?? ''"
                                :aria-label="f.label || 'Nota'"
                                @change="save(f, ($event.target as HTMLTextAreaElement).value || null)"
                            />
                            <input
                                v-else
                                class="h-full w-full rounded-[2px] border bg-accent-100/70 px-1"
                                :class="f.required && !filled(f) ? 'border-accent-600' : 'border-ink-300'"
                                :value="f.value ?? ''"
                                :readonly="f.read_only"
                                :maxlength="f.max_length"
                                :inputmode="f.type === 'number' ? 'decimal' : undefined"
                                :placeholder="f.label || (f.type === 'company' ? 'Empresa' : f.type === 'title' ? 'Cargo' : '')"
                                :aria-label="f.label || f.type"
                                @change="save(f, ($event.target as HTMLInputElement).value || null)"
                            />
                        </div>
                    </template>
                </PdfDocument>
            </div>

            <div v-if="ready && (started || !hasFields)" class="fixed inset-x-0 bottom-0 z-20 border-t border-ink-100 bg-white px-6 py-5 shadow-modal">
                <div class="mx-auto flex max-w-3xl flex-wrap items-center justify-between gap-4">
                    <div class="flex min-w-0 items-start gap-3">
                        <component :is="AUTH_ICONS[method]" v-if="method" :size="32" class="shrink-0 text-accent-600" aria-hidden="true" />
                        <div>
                            <p class="text-2xl font-normal">{{ method ? 'Pronto para assinar?' : 'Pronto para terminar?' }}</p>
                            <p class="text-ink-700">{{ taxIdNote ? `${howText} ${taxIdNote}` : howText }}</p>
                            <p v-if="taxId && taxIdValue" class="mt-1 text-sm text-ink-700">
                                {{ taxId.kind === 'cnpj' || taxIdValue.length > 14 ? 'CNPJ' : 'CPF' }} <b class="tabular-nums">{{ taxIdValue }}</b> ·
                                <button type="button" class="text-accent-600 hover:underline" @click="changeTaxId">Alterar</button>
                            </p>
                        </div>
                    </div>
                    <UiButton variant="accent" size="lg" :loading="finishing" @click="finish">{{ actionLabel }}</UiButton>
                </div>
            </div>
        </main>

        <footer class="flex h-12 items-center gap-4 border-t border-ink-100 bg-white px-6 text-xs text-ink-700">
            <span>Tecnologia ODSign</span><a href="/verificar" class="hover:underline">Verificar documento</a><a v-if="legal?.privacy_url" :href="legal.privacy_url" target="_blank" rel="noopener" class="hover:underline">Privacidade</a><span class="ml-auto">Assinatura eletrônica · Lei 14.063/2020</span>
        </footer>

        <!-- Consentimento -->
        <UiModal v-model:open="consentOpen" title="Antes de começar" :dismissible="false" size="md">
            <p class="text-sm">{{ envelope.sender.name }} enviou <b>{{ envelope.subject }}</b> para você.</p>
            <div class="mt-4 max-h-56 overflow-y-auto rounded-sm bg-ink-050 p-4 text-sm text-ink-700">
                <p class="mb-2 font-semibold text-ink-900">Termo de uso de assinatura eletrônica</p>
                <p>Ao continuar, você concorda em receber e assinar este documento em formato eletrônico e admite como válida a assinatura eletrônica feita nesta plataforma, como meio de comprovar a autoria e a integridade do documento (art. 10, § 2º, da MP nº 2.200-2/2001).</p>
                <p class="mt-2">Registraremos seu e-mail, endereço IP, navegador, data e hora de cada ação e o resumo criptográfico (SHA-256) do documento, que constarão no certificado de conclusão.</p>
                <p v-if="method === 'link'" class="mt-2">Este link é pessoal: o acesso por ele e a sua confirmação na tela registram a assinatura, que será incluída na trilha de assinaturas anexada ao fim do documento.</p>
                <p v-else-if="method === 'signature'" class="mt-2">Você vai desenhar sua assinatura na tela; ela será incluída na trilha de assinaturas anexada ao fim do documento.</p>
                <p v-else-if="usesToken" class="mt-2">Para confirmar a assinatura, enviaremos um código de 6 dígitos {{ tokenVia }} para {{ auth?.token?.masked }}.</p>
                <p v-else-if="method === 'document'" class="mt-2">Para confirmar a assinatura, você vai fotografar a frente e o verso de um documento pessoal com foto pela câmera deste aparelho. As fotos ficam guardadas com segurança e são anexadas à trilha de assinaturas do documento assinado, que as partes recebem.</p>
                <p v-else-if="method === 'selfie'" class="mt-2">Para confirmar a assinatura, você vai tirar uma selfie segurando um documento pessoal com foto, pela câmera da frente deste aparelho. A foto fica guardada com segurança e é anexada à trilha de assinaturas do documento assinado, que as partes recebem.</p>
                <p v-if="taxId" class="mt-2">Antes de assinar, você vai digitar o seu CPF (ou o CNPJ, se assinar por uma empresa), que constará na trilha de assinaturas.</p>
                <p class="mt-2">Você pode recusar a assinatura a qualquer momento pelo menu "Outras ações" e solicitar uma cópia em papel ao remetente.</p>
                <p v-if="legal?.terms_url || legal?.privacy_url" class="mt-2">
                    {{ envelope.sender.name }} é responsável pelo documento e pelos dados pedidos nele; o {{ appName }} trata esses dados em nome do remetente, só para viabilizar a assinatura. Saiba mais
                    <template v-if="legal.terms_url">nos <a :href="legal.terms_url" target="_blank" rel="noopener" class="text-accent-600 underline">Termos de uso</a></template><template v-if="legal.terms_url && legal.privacy_url"> e </template><template v-if="legal.privacy_url">na <a :href="legal.privacy_url" target="_blank" rel="noopener" class="text-accent-600 underline">Política de privacidade</a></template>.
                </p>
            </div>
            <UiCheckbox v-model="consentChecked" class="mt-4" label="Concordo em usar registros e assinaturas eletrônicas." />
            <template #footer><UiButton variant="primary" :disabled="!consentChecked" @click="acceptConsent">Continuar</UiButton></template>
        </UiModal>

        <!-- Adotar assinatura -->
        <UiModal v-model:open="adoptOpen" :title="method === 'signature' ? 'Assinatura manuscrita' : 'Adotar sua assinatura'" size="lg" @update:open="(v) => !v && (finishAfterAdopt = false)">
            <SignatureAdopt ref="adopter" :name="savedSignature?.full_name || recipient.name" :initials="savedSignature?.initials || recipient.initials" :preferred="savedSignature" :modes="method === 'signature' ? ['draw'] : undefined" />
            <p class="mt-4 text-xs text-ink-700">Ao selecionar {{ finishAfterAdopt ? 'Assinar' : 'Adotar e assinar' }}, {{ adoptTerms }}</p>
            <template #footer>
                <UiButton variant="ghost" @click="adoptOpen = false">Cancelar</UiButton>
                <UiButton variant="primary" :loading="adopting || finishing" @click="adopt">{{ finishAfterAdopt ? 'Assinar' : 'Adotar e assinar' }}</UiButton>
            </template>
        </UiModal>

        <!-- Link pessoal: confirmação da assinatura -->
        <UiModal v-model:open="linkConfirmOpen" title="Confirmar assinatura" size="sm">
            <p class="text-sm">Ao confirmar, você assina <b>{{ envelope.subject }}</b> eletronicamente, como {{ recipient.name }}. A assinatura será incluída na trilha de assinaturas anexada ao fim do documento.</p>
            <template #footer>
                <UiButton variant="ghost" @click="linkConfirmOpen = false">Cancelar</UiButton>
                <UiButton variant="primary" :loading="finishing" @click="submitFinish()">Confirmar e assinar</UiButton>
            </template>
        </UiModal>

        <!-- Token por e-mail, SMS ou WhatsApp, pedido na hora de assinar -->
        <UiModal v-model:open="tokenOpen" :title="`Assinar com token ${tokenVia}`" size="sm">
            <p class="text-sm text-ink-700">
                <template v-if="tokenSent">Enviamos um código de 6 dígitos {{ tokenVia }} para <b class="tabular-nums">{{ auth?.token?.masked }}</b>. Digite-o para confirmar sua assinatura.</template>
                <template v-else>Vamos enviar um código de 6 dígitos {{ tokenVia }} para <b class="tabular-nums">{{ auth?.token?.masked }}</b>.</template>
            </p>
            <form class="mt-4 space-y-3" @submit.prevent="tokenCode.length === 6 && submitFinish(tokenCode)">
                <UiInput
                    id="sign-token"
                    :model-value="tokenCode"
                    label="Código de 6 dígitos"
                    inputmode="numeric"
                    autocomplete="one-time-code"
                    maxlength="6"
                    autofocus
                    class="text-center text-2xl tracking-[0.5em] tabular-nums"
                    :error="tokenError"
                    @update:model-value="tokenDigits"
                />
                <p class="text-xs text-ink-700">O código vale por {{ auth?.token?.ttl ?? 10 }} minutos.<template v-if="method === 'email'"> Não chegou? Confira também a caixa de spam.</template></p>
                <button type="button" class="text-sm text-accent-600 hover:underline disabled:text-ink-500 disabled:no-underline" :disabled="tokenWait > 0 || tokenSending" @click="sendToken">
                    {{ tokenSending ? 'Enviando…' : tokenWait > 0 ? `Reenviar em ${tokenWait} s` : tokenSent ? 'Reenviar código' : 'Enviar código' }}
                </button>
                <p class="text-xs text-ink-700">Não reconhece {{ method === 'email' ? 'este e-mail' : 'este número' }}? Fale com {{ envelope.sender.name }} ({{ envelope.sender.email }}).</p>
            </form>
            <template #footer>
                <UiButton variant="ghost" @click="tokenOpen = false">Cancelar</UiButton>
                <UiButton variant="primary" :disabled="tokenCode.length !== 6" :loading="finishing" @click="submitFinish(tokenCode)">Confirmar e assinar</UiButton>
            </template>
        </UiModal>

        <!-- Documento pessoal: câmera do navegador, frente e verso -->
        <IdDocumentCapture
            v-if="captureOpen && auth?.document"
            :token="token"
            :sender="envelope.sender.name"
            :types="auth.document.types"
            :front="auth.document.front"
            :back="auth.document.back"
            :handoff-url="auth.document.handoff_url"
            @close="onCaptureClose"
            @done="onCaptureDone"
        />

        <!-- Selfie com documento: câmera frontal, rosto na moldura oval e documento ao lado -->
        <SelfieCapture
            v-if="selfieOpen && auth?.selfie"
            :token="token"
            :sender="envelope.sender.name"
            :types="auth.selfie.types"
            :photo="auth.selfie.photo"
            :handoff-url="auth.selfie.handoff_url"
            @close="onCaptureClose"
            @done="onCaptureDone"
        />

        <!-- CPF ou CNPJ antes de assinar (quando o remetente pediu) -->
        <TaxIdDialog v-if="taxId" v-model:open="taxIdOpen" :token="token" :sender="envelope.sender.name" :value="taxIdValue" @saved="onTaxIdSaved" @update:open="(v) => !v && (continueAfterTaxId = false)" />

        <!-- Recusar -->
        <UiModal v-model:open="declineOpen" title="Recusar assinatura" size="md">
            <p class="text-sm text-ink-700">O remetente e os demais destinatários serão avisados e o documento não poderá mais ser assinado.</p>
            <UiTextarea v-model="declineForm.reason" class="mt-4" label="Motivo" required maxlength="500" :rows="3" :error="declineForm.errors.reason" />
            <template #footer>
                <UiButton variant="ghost" @click="declineOpen = false">Cancelar</UiButton>
                <UiButton variant="danger" :loading="declineForm.processing" :disabled="!declineForm.reason" @click="declineForm.post(route('signing.decline', token))">Recusar</UiButton>
            </template>
        </UiModal>
        <div v-if="finishing" class="fixed inset-0 z-50 flex flex-col items-center justify-center gap-4 bg-white/80" role="status">
            <UiSpinner size="lg" />
            <p class="font-medium text-ink-900">Finalizando a sua assinatura…</p>
        </div>
        <UiToaster />
    </div>
</template>
