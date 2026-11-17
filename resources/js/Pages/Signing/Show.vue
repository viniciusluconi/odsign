<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { PenLine, MoreVertical, CircleCheck, Ban, CircleX, Clock, Lock, Download, ChevronRight, MessageSquareText, IdCard, FileCheck, FileText, FileArchive, Link2, MailCheck, ScanFace, FilePlus2 } from '@/icons';
import AppLogo from '@/Components/AppLogo.vue';
import WhatsAppIcon from '@/Components/icons/WhatsAppIcon.vue';
import PdfDocument from '@/Components/PdfDocument.vue';
import SignatureAdopt from '@/Components/SignatureAdopt.vue';
import IdDocumentCapture from '@/Components/Signing/IdDocumentCapture.vue';
import SelfieCapture from '@/Components/Signing/SelfieCapture.vue';
import TaxIdDialog from '@/Components/Signing/TaxIdDialog.vue';
import SignerRequests from '@/Components/Signing/SignerRequests.vue';
import InitialsNote from '@/Components/Signing/InitialsNote.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiModal from '@/Components/ui/UiModal.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiTextarea from '@/Components/ui/UiTextarea.vue';
import UiDropdown from '@/Components/ui/UiDropdown.vue';
import UiToaster from '@/Components/ui/UiToaster.vue';
import UiSpinner from '@/Components/ui/UiSpinner.vue';
import { http } from '@/lib/http';
import { formatDate } from '@/lib/format';
import type { AuthMethod } from '@/types';
import { toast } from '@/lib/toast';
import type { DocumentInfo, FieldInfo, SignerRequestInfo } from '@/types';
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
    /** Papel na assinatura ("assinar como") e o verbo do botão (null: quem não assina). */
    signAs?: { label: string | null; kind: 'sign' | 'approve' | 'ratify' | 'receipt'; action: string; witness: boolean } | null;
    /** Rubrica de todas as páginas pedida pelo remetente (null: não pediu). */
    initials?: { text: string; pages: number; done: boolean; date: string } | null;
    /** Documentos pedidos pelo remetente, com os arquivos já enviados. */
    attachments?: SignerRequestInfo[];
    envelope: { id: string; subject: string; message: string | null; sender: { name: string; email: string }; status: string; void_reason: string | null; has_final: boolean; final_url?: string | null; expires_at: string | null; proofs?: { package: boolean; timestamp_issued: boolean } | null };
    recipient: { id: number; name: string; email: string; type: string; initials: string; private_message: string | null; has_signature: boolean; signature_type?: string | null; signature_image?: string | null; initials_image?: string | null };
    documents: DocumentInfo[];
    fields: FieldInfo[];
    savedSignature: { full_name: string; initials: string; type: string; font: string | null } | null;
    /** Depois de assinar: convite discreto para conhecer o ODSign (só com o cadastro público ligado). */
    signupUrl?: string | null;
}>();

const fields = ref<FieldInfo[]>(props.fields.map((f) => ({ ...f })));
/** Documento fechado até informar o código de acesso e/ou o código pelo celular (WhatsApp ou SMS). */
const locked = computed(() => props.needsCode || !!props.needsWhatsApp || !!props.needsSms);
/**
 * Termo de uso de assinatura eletrônica: aceito ao selecionar Assinar (ou ao enviar os documentos pedidos), como diz a
 * frase ao lado do botão; o termo inteiro abre pelo link, só para leitura. Antes era uma janela com caixa de concordar
 * logo ao abrir o link, antes do documento.
 */
const consented = ref(!props.needsConsent);
watch(
    () => props.needsConsent,
    (v) => (consented.value = !v),
);
const termOpen = ref(false);
const consenting = ref(false);
function ensureConsent(then: () => void) {
    if (consented.value) return then();
    router.post(route('signing.consent', props.token), {}, {
        preserveScroll: true,
        preserveState: true,
        onStart: () => (consenting.value = true),
        onFinish: () => (consenting.value = false),
        onSuccess: () => {
            consented.value = true;
            then();
        },
    });
}
const adoptOpen = ref(false);
const declineOpen = ref(false);
const adopter = ref<InstanceType<typeof SignatureAdopt> | null>(null);
const adopting = ref(false);
const finishing = ref(false);
const started = ref(false);
const zoom = ref(window.innerWidth < 900 ? Math.max(0.5, (window.innerWidth - 32) / 612) : 1.2);
/**
 * Largura da primeira página na tela: o aviso do topo e a barra de baixo ficam alinhados ao documento (até ele abrir, a
 * largura de uma página Carta; no mínimo 480 px, ou a tela inteira no celular, para um documento estreito não espremer).
 */
const pageWidth = ref<number | null>(null);
function onDocumentLoaded(sizes: { w: number; h: number }[]) {
    if (pageWidth.value === null && sizes[0]) pageWidth.value = Math.ceil(sizes[0].w * zoom.value);
}
const alignStyle = computed(() => ({ maxWidth: `${Math.max(pageWidth.value ?? Math.ceil(612 * zoom.value), Math.min(480, window.innerWidth - 32))}px` }));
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
/** Código pelo celular antes de abrir o documento: a mesma tela para o WhatsApp e o SMS, só muda o canal. */
const phoneGate = computed(() => {
    if (props.state !== 'sign' && props.state !== 'completed') return null;
    if (props.needsWhatsApp && props.whatsapp)
        return { info: props.whatsapp, via: 'pelo WhatsApp', icon: WhatsAppIcon, inputId: 'wa-code', form: waForm, wait: waWait.value, sending: waSending.value, error: waError.value, send: sendWhatsAppCode, digits: onlyDigits, verify: () => waForm.post(route('signing.whatsapp.verify', props.token)) };
    if (props.needsSms && props.sms)
        return { info: props.sms, via: 'por SMS', icon: MessageSquareText, inputId: 'sms-code', form: smsForm, wait: smsWait.value, sending: smsSending.value, error: smsError.value, send: sendSmsCode, digits: smsDigits, verify: () => smsForm.post(route('signing.sms.verify', props.token)) };
    return null;
});
const sendPhoneCode = () => phoneGate.value?.send();
const verifyPhoneCode = () => phoneGate.value?.verify();
const phoneDigits = (v: string | number | null | undefined) => phoneGate.value?.digits(v);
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
const AUTH_ICONS: Record<AuthMethod, unknown> = { link: Link2, signature: PenLine, email: MailCheck, sms: MessageSquareText, whatsapp: WhatsAppIcon, document: IdCard, selfie: ScanFace };
/** Verbo do botão: Assinar, ou a ação escolhida pelo remetente (Aprovar, Homologar, Acusar recebimento). */
const actionLabel = computed(() => (method.value ? (props.signAs?.action ?? 'Assinar') : 'Concluir'));
/** "assinar como testemunha", "aprovar", "homologar", "confirmar o recebimento de" (o texto de "enviou este documento para você…"). */
const purpose = computed(() => {
    if (props.recipient.type === 'viewer') return 'visualizar';
    switch (props.signAs?.kind) {
        case 'approve':
            return 'aprovar';
        case 'ratify':
            return 'homologar';
        case 'receipt':
            return 'confirmar o recebimento';
        default:
            return props.signAs?.label ? `assinar como ${props.signAs.label.toLowerCase()}` : 'assinar';
    }
});
const readyTitle = computed(() => {
    if (!method.value) return 'Pronto para terminar?';
    switch (props.signAs?.kind) {
        case 'approve':
            return 'Pronto para aprovar?';
        case 'ratify':
            return 'Pronto para homologar?';
        case 'receipt':
            return 'Pronto para confirmar o recebimento?';
        default:
            return 'Pronto para assinar?';
    }
});
const howText = computed(() => {
    const a = actionLabel.value;
    switch (method.value) {
        case 'link':
            return `Leia o documento e selecione ${a} para confirmar.`;
        case 'signature':
            return `Leia o documento e selecione ${a} para desenhar sua assinatura.`;
        case 'email':
        case 'sms':
        case 'whatsapp':
            return `Leia o documento e selecione ${a}: enviaremos um código ${tokenVia.value} para ${props.auth?.token?.masked ?? (method.value === 'email' ? 'o seu e-mail' : 'o seu celular')}.`;
        case 'document':
            return `Leia o documento e selecione ${a} para fotografar a frente e o verso do seu documento pessoal.`;
        case 'selfie':
            return `Leia o documento e selecione ${a} para tirar uma selfie segurando o seu documento pessoal.`;
        default:
            return 'Você preencheu os campos obrigatórios. Revise e selecione Concluir.';
    }
});
// ---------------------------------------------------------------- rubrica de todas as páginas
// Vai junto com a assinatura: a janela final mostra as iniciais e o botão diz "Rubricar e assinar" (sem passo à parte).
const initialsPending = computed(() => !!props.initials && !props.initials.done);
/** Verbo da frase da confirmação ("você assina X", "você aprova X", "você confirma o recebimento de X"). */
const CONFIRM_VERBS: Record<string, string> = { approve: 'aprova', ratify: 'homologa', receipt: 'confirma o recebimento de' };
const confirmVerb = computed(() => CONFIRM_VERBS[props.signAs?.kind ?? ''] ?? 'assina');
/** Botão da janela final: "Confirmar e assinar", ou "Rubricar e assinar" quando a rubrica vai junto. */
const confirmLabel = computed(() => `${initialsPending.value ? 'Rubricar' : 'Confirmar'} e ${actionLabel.value.toLowerCase()}`);
/** Título da confirmação do link pessoal, pelo papel ("Confirmar aprovação", nunca "Confirmar: aprovar"). */
const CONFIRM_TITLES: Record<string, string> = { approve: 'Confirmar aprovação', ratify: 'Confirmar homologação', receipt: 'Confirmar recebimento' };
const linkConfirmTitle = computed(() => CONFIRM_TITLES[props.signAs?.kind ?? ''] ?? 'Confirmar assinatura');
// ---------------------------------------------------------------- documentos pedidos pelo remetente
const requests = ref<SignerRequestInfo[]>(props.attachments ?? []);
watch(
    () => props.attachments,
    (v) => (requests.value = v ?? []),
);
const missingRequests = computed(() => requests.value.filter((q) => q.required && !q.files.length));
const requestsOpen = ref(false);
const requestsBusy = ref(false);
/** A janela dos documentos foi aberta pelo botão de assinar: ao continuar, a assinatura segue. */
const continueAfterRequests = ref(false);
function openRequests(continueAfter = false) {
    // Enviar os documentos pedidos já é parte da assinatura: o termo vale a partir daqui.
    if (!consented.value) return ensureConsent(() => openRequests(continueAfter));
    continueAfterRequests.value = continueAfter;
    requestsOpen.value = true;
}
function requestsDone() {
    requestsOpen.value = false;
    if (continueAfterRequests.value) {
        continueAfterRequests.value = false;
        finish();
    }
}
/** Uma frase com tudo o que vem depois de selecionar Assinar (documentos, CPF, rubrica e a forma de autenticação). */
const stepsText = computed(() => {
    const a = actionLabel.value;
    if (!method.value) return howText.value;
    const steps: string[] = [];
    if (missingRequests.value.length) steps.push(missingRequests.value.length === 1 ? 'envia o documento pedido' : `envia os ${missingRequests.value.length} documentos pedidos`);
    if (props.taxId && !taxIdValue.value) steps.push('digita seu CPF');
    if (initialsPending.value) steps.push(props.initials!.pages === 1 ? 'rubrica a página' : `rubrica as ${props.initials!.pages} páginas`);
    if (!steps.length) return howText.value;
    switch (method.value) {
        case 'link':
            steps.push('confirma');
            break;
        case 'signature':
            steps.push('desenha sua assinatura');
            break;
        case 'email':
        case 'sms':
        case 'whatsapp':
            steps.push(`confirma com o código que enviaremos ${tokenVia.value}`);
            break;
        case 'document':
            steps.push('fotografa seu documento pessoal');
            break;
        case 'selfie':
            steps.push('tira uma selfie com seu documento');
            break;
    }
    const list = steps.length > 1 ? `${steps.slice(0, -1).join(', ')} e ${steps[steps.length - 1]}` : steps[0];
    return `Leia o documento e selecione ${a}. Depois, você ${list}.`;
});
/** O que o remetente pediu além da assinatura, numa frase do termo (papel, rubrica e documentos). */
const consentExtras = computed(() => {
    const parts: string[] = [];
    if (props.signAs?.label && props.signAs.kind === 'sign') parts.push(`assine como ${props.signAs.label.toLowerCase()}`);
    if (props.initials) parts.push('rubrique as páginas (as suas iniciais e a data saem no canto de cada uma)');
    if (requests.value.length) parts.push(`envie ${requests.value.length === 1 ? 'o documento pedido' : 'os documentos pedidos'} (${requests.value.map((q) => q.name).join(', ')}), que só o remetente abre`);
    if (!parts.length) return null;
    const list = parts.length > 1 ? `${parts.slice(0, -1).join(', ')} e ${parts[parts.length - 1]}` : parts[0];
    return `${props.envelope.sender.name} pediu que você ${list}. Tudo fica registrado na trilha de assinaturas.`;
});
/** Botão da janela do desenho: com a assinatura em seguida, "Assinar" (ou "Rubricar e assinar"). */
const adoptButton = computed(() => (finishAfterAdopt.value ? (initialsPending.value ? confirmLabel.value : actionLabel.value) : 'Adotar e assinar'));

const isAuto = (t: string) => ['date_signed', 'name', 'email'].includes(t);
const filled = (f: FieldInfo) => f.value !== null && f.value !== undefined && f.value !== '';
const pending = computed(() => fields.value.filter((f) => f.required && !f.read_only && !isAuto(f.type) && !filled(f)));
const ready = computed(() => pending.value.length === 0);
/** Barra "Pronto para assinar?" no rodapé (com ela, no celular, o botão do cabeçalho some). */
const barVisible = computed(() => ready.value && (started.value || !hasFields.value) && !locked.value && !doneInfo.value);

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
    // O termo de uso é aceito ao selecionar Assinar (a frase fica ao lado do botão); depois seguem os passos.
    if (!consented.value) return ensureConsent(() => finish());
    // Documentos pedidos pelo remetente: os obrigatórios antes de tudo, numa janela que segue para a assinatura.
    if (missingRequests.value.length) return openRequests(true);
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
    // Selfie já aceita (janela fechada antes de concluir, ou tirada no celular): com a rubrica pendente, a câmera abre
    // em "Selfie aceita", que mostra as iniciais junto do botão final; a rubrica nunca é confirmada sem aparecer.
    if (method.value === 'selfie' && (!props.auth?.selfie?.photo || initialsPending.value)) {
        if (!props.auth?.selfie?.photo && !props.auth?.selfie?.available) return toast('A verificação da selfie está indisponível no momento. Tente de novo mais tarde.', 'error');
        selfieOpen.value = true;
        return;
    }
    submitFinish();
}
function submitFinish(code?: string) {
    finishing.value = true;
    // A rubrica (quando pedida) vai na mesma confirmação: a janela final mostrou as iniciais.
    router.post(route('signing.finish', props.token), { ...(code ? { code } : {}), ...(initialsPending.value ? { initials: true } : {}) }, {
        // Com erro (token errado, documento faltando) a página fica como está: a janela do token continua aberta.
        preserveState: 'errors',
        preserveScroll: true,
        onFinish: () => (finishing.value = false),
        onError: (e) => {
            if (e.code) tokenError.value = e.code as string;
            else if (e.attachments) {
                tokenOpen.value = false;
                linkConfirmOpen.value = false;
                router.reload({ only: ['attachments'], onSuccess: () => openRequests(true) });
            } else if (e.tax_id) {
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
// Os avisos seguintes chegam pela forma de envio de cada um (e-mail, WhatsApp ou SMS): os textos não citam o canal.
const doneInfo = computed(() => {
    switch (props.state) {
        case 'signed': return { icon: CircleCheck, tone: 'text-success-600', title: 'Pronto! Você concluiu sua parte.', text: 'Quando todos concluírem, você receberá o documento assinado.' };
        case 'finalizing': return finalizePolls.value >= FINALIZE_POLLS
            ? { icon: Clock, tone: 'text-ink-500', title: 'Finalizando o documento', text: 'Está demorando mais que o normal. Você receberá o documento assinado assim que ele ficar pronto.' }
            : { icon: null, tone: '', title: 'Finalizando o documento…', text: 'Todos assinaram. Estamos gerando o documento assinado; ele aparece aqui em instantes.' };
        case 'completed': return { icon: CircleCheck, tone: 'text-success-600', title: 'Documento concluído', text: props.envelope.final_url ? 'Todos assinaram. Baixe o documento assinado ou confira abaixo.' : props.envelope.has_final ? 'Todos assinaram. Baixe o documento assinado.' : 'Todos assinaram.' };
        case 'declined': return { icon: CircleX, tone: 'text-danger-600', title: 'Documento recusado', text: 'Este documento foi recusado e não pode mais ser assinado.' };
        case 'voided': return { icon: Ban, tone: 'text-ink-500', title: 'Documento anulado', text: props.envelope.void_reason ? `O remetente anulou este documento. Motivo: ${props.envelope.void_reason}` : 'O remetente anulou este documento.' };
        case 'expired': return { icon: Clock, tone: 'text-warning-600', title: 'Documento expirado', text: 'O prazo para assinatura terminou. Fale com o remetente.' };
        case 'waiting': return { icon: Clock, tone: 'text-ink-500', title: 'Ainda não é a sua vez', text: 'Você receberá um aviso quando o documento estiver pronto para você.' };
        case 'correcting': return { icon: Clock, tone: 'text-ink-500', title: 'Documento em correção', text: 'O remetente está corrigindo o documento. Você receberá um novo aviso quando ele terminar.' };
        default: return null;
    }
});
const fieldStyle = (f: FieldInfo, scale: number) => ({ left: `${f.x * scale}px`, top: `${f.y * scale}px`, width: `${f.width * scale}px`, height: `${f.height * scale}px`, fontSize: `${Math.max(9, f.font_size * scale)}px` });
/** Ajuda do campo do token: validade e, no e-mail, a caixa de spam. */
const tokenHelp = computed(() => `O código vale por ${props.auth?.token?.ttl ?? 10} minutos.${method.value === 'email' ? ' Não chegou? Confira também a caixa de spam.' : ''}`);
/**
 * Botão final das câmeras (documento pessoal e selfie): "Concluir assinatura", ou o da confirmação quando ela muda
 * ("Rubricar e assinar" com a rubrica junto, "Confirmar e aprovar" em outro papel).
 */
const captureConfirm = computed(() => (initialsPending.value || (props.signAs && props.signAs.kind !== 'sign') ? confirmLabel.value : undefined));
</script>

<template>
    <Head :title="envelope.subject" />
    <!-- Com a barra fixa de baixo, o espaço dela no fim da página: o rodapé (Verificar, Privacidade) não fica escondido -->
    <div class="flex min-h-screen flex-col bg-surface-muted" :class="{ 'pb-44 sm:pb-36': barVisible }">
        <header class="sticky top-0 z-30 flex h-[70px] items-center gap-3 bg-brand-950 px-4 text-white sm:gap-4 sm:px-5">
            <AppLogo dark name="" />
            <h1 class="min-w-0 truncate text-xl font-semibold">{{ state === 'sign' && !locked ? 'Revisar e concluir' : envelope.subject }}</h1>
            <div v-if="state === 'sign' && !locked" class="ml-auto flex shrink-0 items-center gap-2">
                <!-- No celular, o botão fica só na barra de baixo (ao alcance do polegar) quando ela aparece -->
                <UiButton variant="secondary" class="!border-white/70 !text-white hover:!bg-white/10" :class="{ '!bg-accent-600 !border-accent-600': ready, 'max-sm:hidden': barVisible }" :loading="finishing" @click="finish">{{ actionLabel }}</UiButton>
                <UiDropdown :items="[{ label: 'Terminar mais tarde', action: () => toast('Seu progresso foi salvo. Para continuar, abra o mesmo link que você recebeu.', 'info') }, { label: 'Recusar assinatura', action: () => (declineOpen = true), danger: true }]">
                    <button type="button" class="flex h-10 w-10 items-center justify-center rounded-md hover:bg-white/10" aria-label="Outras ações"><MoreVertical :size="24" /></button>
                </UiDropdown>
            </div>
        </header>

        <!-- Código de acesso -->
        <main v-if="needsCode" class="flex flex-1 items-center justify-center px-4 py-8 sm:p-6">
            <form class="w-full max-w-sm rounded-lg border border-ink-100 bg-white p-6 sm:p-8" @submit.prevent="codeForm.post(route('signing.code', token))">
                <Lock :size="32" class="mb-3 text-accent-600" />
                <h2 class="text-xl font-semibold">Código de acesso</h2>
                <p class="mt-1 text-sm text-ink-700">{{ envelope.sender.name }} protegeu este documento. Digite o código combinado com o remetente.</p>
                <div class="mt-5"><UiInput id="code" v-model="codeForm.code" label="Código" required autofocus autocomplete="off" maxlength="50" :error="codeForm.errors.code" /></div>
                <UiButton type="submit" variant="primary" block class="mt-4" :loading="codeForm.processing">Validar</UiButton>
                <p class="mt-5 border-t border-ink-100 pt-4 text-xs break-words text-ink-700">Não tem o código? Fale com {{ envelope.sender.name }} ({{ envelope.sender.email }}).</p>
            </form>
        </main>

        <!-- Código pelo WhatsApp ou por SMS (a mesma tela, só muda o canal) -->
        <main v-else-if="phoneGate" class="flex flex-1 items-center justify-center px-4 py-8 sm:p-6">
            <div class="w-full max-w-sm rounded-lg border border-ink-100 bg-white p-6 sm:p-8">
                <component :is="phoneGate.icon" :size="32" class="mb-3 text-accent-600" />
                <h2 class="text-xl font-semibold">Confirme que é você</h2>
                <p class="mt-1 text-sm text-ink-700">
                    {{ envelope.sender.name }} pediu uma confirmação extra. {{ phoneGate.info.sent ? 'Enviamos' : 'Enviaremos' }} um código {{ phoneGate.via }} para
                    <b class="text-ink-900 tabular-nums">{{ phoneGate.info.masked }}</b>.
                </p>
                <UiButton v-if="!phoneGate.info.sent" variant="primary" block class="mt-5" :loading="phoneGate.sending" @click="sendPhoneCode">
                    <component :is="phoneGate.icon" v-if="!phoneGate.sending" :size="20" />Enviar código {{ phoneGate.via }}
                </UiButton>
                <form v-else class="mt-5 space-y-4" @submit.prevent="verifyPhoneCode">
                    <UiInput
                        :id="phoneGate.inputId"
                        :model-value="phoneGate.form.code"
                        label="Código de 6 dígitos"
                        inputmode="numeric"
                        autocomplete="one-time-code"
                        maxlength="6"
                        required
                        autofocus
                        class="text-center text-2xl tracking-[0.5em] tabular-nums"
                        :error="phoneGate.form.errors.code"
                        :help="`O código vale por ${phoneGate.info.ttl} minutos.`"
                        @update:model-value="phoneDigits"
                    />
                    <UiButton type="submit" variant="primary" block :loading="phoneGate.form.processing" :disabled="phoneGate.form.code.length !== 6">Validar</UiButton>
                    <button type="button" class="text-sm text-accent-600 hover:underline disabled:text-ink-500 disabled:no-underline" :disabled="phoneGate.wait > 0 || phoneGate.sending" @click="sendPhoneCode">
                        {{ phoneGate.wait > 0 ? `Reenviar em ${phoneGate.wait} s` : 'Reenviar código' }}
                    </button>
                </form>
                <p v-if="phoneGate.error" class="ods-error" role="alert">{{ phoneGate.error }}</p>
                <p class="mt-5 border-t border-ink-100 pt-4 text-xs break-words text-ink-700">Não reconhece este número? Fale com {{ envelope.sender.name }} ({{ envelope.sender.email }}).</p>
            </div>
        </main>

        <!-- Estados finais -->
        <main v-else-if="doneInfo" class="flex flex-1 flex-col items-center px-4 py-6 sm:p-6" :class="{ 'justify-center': !envelope.final_url }">
            <div class="w-full max-w-lg rounded-lg border border-ink-100 bg-white p-6 text-center sm:p-10">
                <component :is="doneInfo.icon" v-if="doneInfo.icon" :size="48" filled class="mx-auto" :class="doneInfo.tone" />
                <UiSpinner v-else size="lg" class="mx-auto" />
                <h2 class="mt-4 text-2xl font-semibold">{{ doneInfo.title }}</h2>
                <p class="mt-2 text-ink-700">{{ doneInfo.text }}</p>
                <!-- Três downloads: documento com a trilha no fim, o original enviado e a trilha completa (ZIP com tudo) -->
                <div v-if="state === 'completed' && envelope.has_final" class="mt-6 grid gap-2 text-left">
                    <a
                        v-for="d in downloads"
                        :key="d.kind"
                        :href="route('signing.download', [token, d.kind])"
                        class="flex items-center gap-3 rounded-md border px-4 py-3 transition-colors hover:bg-ink-050"
                        :class="d.kind === 'signed' ? 'border-accent-600' : 'border-ink-100'"
                    >
                        <component :is="d.icon" :size="24" class="shrink-0 text-accent-600" aria-hidden="true" />
                        <span class="min-w-0 flex-1"><span class="block font-medium text-ink-900">{{ d.label }}</span><span class="block text-sm text-ink-700">{{ d.help }}</span></span>
                        <Download :size="20" class="shrink-0 text-ink-500" aria-hidden="true" />
                    </a>
                </div>
                <!-- Quem já concluiu a sua parte: o original para guardar (o assinado chega quando todos concluírem). -->
                <a v-if="(state === 'signed' || state === 'finalizing') && documents.length" :href="route('signing.download', [token, 'original'])" class="mt-6 flex items-center gap-3 rounded-md border border-ink-100 px-4 py-3 text-left transition-colors hover:bg-ink-050">
                    <FileText :size="24" class="shrink-0 text-accent-600" aria-hidden="true" />
                    <span class="min-w-0 flex-1"><span class="block font-medium text-ink-900">Documento original</span><span class="block text-sm text-ink-700">Como foi enviado, para você guardar</span></span>
                    <Download :size="20" class="shrink-0 text-ink-500" aria-hidden="true" />
                </a>
                <!-- O documento e quem enviou (com o e-mail, para falar com o remetente) -->
                <div class="mt-6 border-t border-ink-100 pt-4 text-sm">
                    <p class="font-medium break-words text-ink-900">{{ envelope.subject }}</p>
                    <p class="mt-0.5 text-ink-700">Enviado por {{ envelope.sender.name }}</p>
                    <p v-if="envelope.sender.email" class="text-ink-700 [overflow-wrap:anywhere]">{{ envelope.sender.email }}</p>
                </div>
                <!-- Convite discreto (cadastro público ligado, quem assina sem conta aberta). -->
                <p v-if="signupUrl" class="mt-4 text-sm text-ink-700">
                    Também precisa colher assinaturas? <a :href="signupUrl" class="font-medium text-accent-600 hover:underline">Experimente o {{ appName }} grátis</a>
                </p>
            </div>
            <div v-if="state === 'completed' && envelope.final_url" class="mt-6 w-full">
                <PdfDocument :url="envelope.final_url" :scale="zoom" :document-id="0" />
            </div>
        </main>

        <!-- Assinatura -->
        <main v-else class="relative flex-1 pb-8">
            <!-- Aviso do topo, alinhado ao documento: o que é, quem enviou e para quê, a mensagem e os documentos pedidos -->
            <div class="px-4 pt-4 sm:pt-6">
                <section class="mx-auto mb-4 w-full rounded-lg border border-ink-100 bg-white p-4 sm:p-5" :style="alignStyle">
                    <h2 class="text-base font-semibold break-words">{{ envelope.subject }}</h2>
                    <p class="mt-1 text-sm"><b class="font-semibold">{{ envelope.sender.name }}</b> enviou este documento para você {{ purpose }}.</p>
                    <p class="mt-0.5 flex flex-wrap gap-x-2 text-xs text-ink-700">
                        <span class="break-all">{{ envelope.sender.email }}</span>
                        <template v-if="envelope.expires_at"><span aria-hidden="true">·</span><span>Expira em {{ formatDate(envelope.expires_at, false) }}</span></template>
                    </p>
                    <p v-if="envelope.message" class="mt-3 border-l-2 border-ink-100 pl-3 text-sm whitespace-pre-line text-ink-700">{{ envelope.message }}</p>
                    <p v-if="recipient.private_message" class="mt-3 border-l-2 border-accent-300 pl-3 text-sm text-ink-700"><b class="font-semibold text-ink-900">Mensagem para você:</b> {{ recipient.private_message }}</p>
                    <p v-if="!consented" class="mt-3 text-xs text-ink-700">
                        Ao continuar, você aceita o <button type="button" class="text-accent-600 underline" @click="termOpen = true">termo de uso de assinatura eletrônica</button>.
                    </p>
                    <!-- Documentos pedidos: enviados na janela que abre ao assinar (ou já aqui, por quem preferir) -->
                    <div v-if="requests.length" class="mt-3 flex items-start gap-2 border-t border-ink-100 pt-3 text-sm">
                        <FilePlus2 v-if="missingRequests.length" :size="18" class="mt-0.5 shrink-0 text-accent-600" aria-hidden="true" />
                        <CircleCheck v-else :size="18" filled class="mt-0.5 shrink-0 text-success-600" aria-hidden="true" />
                        <p class="min-w-0">
                            {{ missingRequests.length ? `Antes de ${actionLabel.toLowerCase()}, envie: ${requests.map((q) => q.name + (q.required ? '' : ' (opcional)')).join(', ')}.` : 'Documentos pedidos enviados.' }}
                            <button type="button" class="font-medium text-accent-600 hover:underline" @click="openRequests()">{{ missingRequests.length ? 'Enviar agora' : 'Ver ou trocar' }}</button>
                        </p>
                    </div>
                </section>
            </div>
            <button
                v-if="hasFields && (!ready || !started)"
                type="button"
                class="fixed top-[120px] left-4 z-20 flex h-12 items-center gap-1 bg-brand-900 pr-6 pl-5 font-medium text-white [clip-path:polygon(0_0,85%_0,100%_50%,85%_100%,0_100%)]"
                @click="goNext"
            >
                {{ !started ? 'Iniciar' : pending[0]?.type === 'signature' ? 'Assinar' : 'Próximo' }}<ChevronRight :size="20" />
            </button>
            <div v-for="(d, i) in documents" :key="d.id" class="mb-8">
                <!-- Mais de um documento: o nome e a posição de cada um, para quem assina saber onde está. -->
                <div v-if="documents.length > 1" class="mx-auto mb-2 flex items-baseline justify-between gap-3 px-4 text-sm" :style="alignStyle">
                    <p class="min-w-0 truncate font-medium text-ink-900" v-tooltip.truncated="d.name">Documento {{ i + 1 }} de {{ documents.length }} · {{ d.name }}</p>
                    <span class="shrink-0 text-xs text-ink-700 tabular-nums">{{ d.pages === 1 ? '1 página' : `${d.pages} páginas` }}</span>
                </div>
                <PdfDocument :url="d.url" :scale="zoom" :document-id="d.id" @loaded="(sizes) => i === 0 && onDocumentLoaded(sizes)">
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

            <!-- Barra de baixo: no celular, compacta (a frase e o botão na largura toda) para o documento continuar à vista -->
            <div v-if="barVisible" class="fixed inset-x-0 bottom-0 z-20 border-t border-ink-100 bg-white px-4 py-3 shadow-modal sm:px-6 sm:py-4">
                <div class="mx-auto flex w-full flex-col gap-3 sm:flex-row sm:items-center sm:justify-between sm:gap-6" :style="alignStyle">
                    <div class="flex items-start gap-3 sm:min-w-0 sm:flex-1 sm:items-center">
                        <span v-if="method" class="flex h-12 w-12 shrink-0 items-center justify-center rounded-full bg-accent-100 text-accent-600 max-sm:hidden" aria-hidden="true"><component :is="AUTH_ICONS[method]" :size="24" /></span>
                        <div class="min-w-0">
                            <h2 class="text-xl font-semibold max-sm:hidden">{{ readyTitle }}</h2>
                            <p class="text-sm text-ink-700 sm:mt-0.5 sm:text-base">{{ stepsText }}</p>
                            <p v-if="!consented" class="mt-1 text-xs text-ink-700">
                                Ao selecionar {{ actionLabel }}, você aceita o <button type="button" class="text-accent-600 underline" @click="termOpen = true">termo de uso</button>.
                            </p>
                            <p v-if="taxId && taxIdValue" class="mt-1 text-sm text-ink-700">
                                {{ taxId.kind === 'cnpj' || taxIdValue.length > 14 ? 'CNPJ' : 'CPF' }} <b class="font-medium text-ink-900 tabular-nums">{{ taxIdValue }}</b> ·
                                <button type="button" class="text-accent-600 hover:underline" @click="changeTaxId">Alterar</button>
                            </p>
                        </div>
                    </div>
                    <UiButton variant="accent" size="lg" class="w-full shrink-0 sm:w-auto sm:min-w-40" :loading="finishing || consenting" @click="finish">{{ actionLabel }}</UiButton>
                </div>
            </div>
        </main>

        <footer class="flex min-h-12 flex-wrap items-center gap-x-4 gap-y-1 border-t border-ink-100 bg-white px-4 py-3 text-xs text-ink-700 sm:px-6">
            <span>Tecnologia ODSign</span><a href="/verificar" class="hover:underline">Verificar documento</a><a v-if="legal?.privacy_url" :href="legal.privacy_url" target="_blank" rel="noopener" class="hover:underline">Privacidade</a><span class="w-full sm:ml-auto sm:w-auto">Assinatura eletrônica · Lei 14.063/2020</span>
        </footer>

        <!-- Consentimento -->
        <UiModal v-model:open="termOpen" title="Termo de uso de assinatura eletrônica" size="md">
            <p class="text-sm">{{ envelope.sender.name }} enviou <b class="font-semibold">{{ envelope.subject }}</b> para você.</p>
            <!-- O termo rola dentro do quadro (a caixa de concordar fica sempre à vista); o esmaecido embaixo mostra que há mais -->
            <div class="mt-4 max-h-56 overflow-y-auto rounded-md border border-ink-100 bg-white px-4 pt-4 text-sm text-ink-700" tabindex="0" role="region" aria-label="Termo de uso de assinatura eletrônica">
                <p class="mb-2 font-semibold text-ink-900">Termo de uso de assinatura eletrônica</p>
                <p>Ao continuar, você concorda em receber e assinar este documento em formato eletrônico e admite como válida a assinatura eletrônica feita nesta plataforma, como meio de comprovar a autoria e a integridade do documento (art. 10, § 2º, da MP nº 2.200-2/2001).</p>
                <p class="mt-2">Registraremos seu e-mail, endereço IP, navegador, data e hora de cada ação e o resumo criptográfico (SHA-256) do documento, que constarão no certificado de conclusão.</p>
                <p v-if="method === 'link'" class="mt-2">Este link é pessoal: o acesso por ele e a sua confirmação na tela registram a assinatura, que será incluída na trilha de assinaturas anexada ao fim do documento.</p>
                <p v-else-if="method === 'signature'" class="mt-2">Você vai desenhar sua assinatura na tela; ela será incluída na trilha de assinaturas anexada ao fim do documento.</p>
                <p v-else-if="usesToken" class="mt-2">Para confirmar a assinatura, enviaremos um código de 6 dígitos {{ tokenVia }} para {{ auth?.token?.masked }}.</p>
                <p v-else-if="method === 'document'" class="mt-2">Para confirmar a assinatura, você vai fotografar a frente e o verso de um documento pessoal com foto pela câmera deste aparelho. As fotos ficam guardadas com segurança e são anexadas à trilha de assinaturas do documento assinado, que as partes recebem.</p>
                <p v-else-if="method === 'selfie'" class="mt-2">Para confirmar a assinatura, você vai tirar uma selfie segurando um documento pessoal com foto, pela câmera da frente deste aparelho. A foto fica guardada com segurança e é anexada à trilha de assinaturas do documento assinado, que as partes recebem.</p>
                <p v-if="taxId" class="mt-2">Antes de assinar, você vai digitar o seu CPF (ou o CNPJ, se assinar por uma empresa), que constará na trilha de assinaturas.</p>
                <p v-if="consentExtras" class="mt-2">{{ consentExtras }}</p>
                <p class="mt-2">Você pode recusar a assinatura a qualquer momento pelo menu "Outras ações" e solicitar uma cópia em papel ao remetente.</p>
                <p v-if="legal?.terms_url || legal?.privacy_url" class="mt-2">
                    {{ envelope.sender.name }} é responsável pelo documento e pelos dados pedidos nele; o {{ appName }} trata esses dados em nome do remetente, só para viabilizar a assinatura. Saiba mais
                    <template v-if="legal.terms_url">nos <a :href="legal.terms_url" target="_blank" rel="noopener" class="text-accent-600 underline">Termos de uso</a></template><template v-if="legal.terms_url && legal.privacy_url"> e </template><template v-if="legal.privacy_url">na <a :href="legal.privacy_url" target="_blank" rel="noopener" class="text-accent-600 underline">Política de privacidade</a></template>.
                </p>
                <div class="pointer-events-none sticky bottom-0 -mx-4 h-8 bg-gradient-to-t from-white to-transparent" aria-hidden="true" />
            </div>
            <p class="mt-4 text-xs text-ink-700">O termo vale quando você seleciona {{ actionLabel }} (ou envia os documentos pedidos), e o aceite fica registrado na trilha de assinaturas.</p>
            <template #footer><UiButton variant="primary" @click="termOpen = false">Fechar</UiButton></template>
        </UiModal>

        <!-- Adotar assinatura (aberta pelo Assinar: o botão já conclui a assinatura, com a rubrica junto quando pedida) -->
        <UiModal v-model:open="adoptOpen" :title="method === 'signature' ? 'Assinatura manuscrita' : 'Adotar sua assinatura'" size="lg" @update:open="(v) => !v && (finishAfterAdopt = false)">
            <SignatureAdopt ref="adopter" :name="savedSignature?.full_name || recipient.name" :initials="savedSignature?.initials || recipient.initials" :preferred="savedSignature" :modes="method === 'signature' ? ['draw'] : undefined" />
            <InitialsNote v-if="finishAfterAdopt && initialsPending && initials" class="mt-4" :text="initials.text" :pages="initials.pages" :date="initials.date" />
            <p class="mt-4 text-xs text-ink-700">Ao selecionar {{ adoptButton }}, {{ adoptTerms }}</p>
            <template #footer>
                <UiButton variant="ghost" @click="adoptOpen = false">Cancelar</UiButton>
                <UiButton :variant="finishAfterAdopt ? 'accent' : 'primary'" :loading="adopting || finishing" @click="adopt">{{ adoptButton }}</UiButton>
            </template>
        </UiModal>

        <!-- Link pessoal: confirmação da assinatura -->
        <UiModal v-model:open="linkConfirmOpen" :title="linkConfirmTitle" size="sm">
            <p class="text-sm">
                Ao confirmar, você {{ confirmVerb }} <b class="font-semibold">{{ envelope.subject }}</b> eletronicamente{{ signAs?.kind === 'sign' && signAs.label ? ` como ${signAs.label.toLowerCase()}` : '' }}, em nome de {{ recipient.name }}. O registro vai para a
                trilha de assinaturas, no fim do documento.
            </p>
            <InitialsNote v-if="initialsPending && initials" class="mt-4" :text="initials.text" :pages="initials.pages" :date="initials.date" />
            <template #footer>
                <UiButton variant="ghost" @click="linkConfirmOpen = false">Cancelar</UiButton>
                <UiButton variant="accent" :loading="finishing" @click="submitFinish()">{{ confirmLabel }}</UiButton>
            </template>
        </UiModal>

        <!-- Código por e-mail, SMS ou WhatsApp, pedido na hora de assinar -->
        <UiModal v-model:open="tokenOpen" :title="`${actionLabel} com código ${tokenVia}`" size="sm">
            <p class="text-sm text-ink-700">
                <template v-if="tokenSent">Enviamos um código de 6 dígitos {{ tokenVia }} para <b class="text-ink-900 tabular-nums">{{ auth?.token?.masked }}</b>. Digite-o para confirmar.</template>
                <template v-else>Vamos enviar um código de 6 dígitos {{ tokenVia }} para <b class="text-ink-900 tabular-nums">{{ auth?.token?.masked }}</b>.</template>
            </p>
            <form class="mt-4" @submit.prevent="tokenCode.length === 6 && submitFinish(tokenCode)">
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
                    :help="tokenHelp"
                    @update:model-value="tokenDigits"
                />
                <button type="button" class="mt-2 text-sm text-accent-600 hover:underline disabled:text-ink-500 disabled:no-underline" :disabled="tokenWait > 0 || tokenSending" @click="sendToken">
                    {{ tokenSending ? 'Enviando…' : tokenWait > 0 ? `Reenviar em ${tokenWait} s` : tokenSent ? 'Reenviar código' : 'Enviar código' }}
                </button>
            </form>
            <InitialsNote v-if="initialsPending && initials" class="mt-4" :text="initials.text" :pages="initials.pages" :date="initials.date" />
            <p class="mt-4 border-t border-ink-100 pt-3 text-xs break-words text-ink-700">Não reconhece {{ method === 'email' ? 'este e-mail' : 'este número' }}? Fale com {{ envelope.sender.name }} ({{ envelope.sender.email }}).</p>
            <template #footer>
                <UiButton variant="ghost" @click="tokenOpen = false">Cancelar</UiButton>
                <UiButton variant="accent" :disabled="tokenCode.length !== 6" :loading="finishing" @click="submitFinish(tokenCode)">{{ confirmLabel }}</UiButton>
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
            :confirm-label="captureConfirm"
            :initials="initialsPending ? initials : null"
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
            :confirm-label="captureConfirm"
            :initials="initialsPending ? initials : null"
            @close="onCaptureClose"
            @done="onCaptureDone"
        />

        <!-- Documentos pedidos pelo remetente: enviados antes de assinar; aberta pelo botão de assinar, segue para a assinatura -->
        <UiModal v-if="requests.length" v-model:open="requestsOpen" :title="requests.length === 1 ? 'Envie o documento pedido' : 'Envie os documentos pedidos'" size="md" @update:open="(v) => !v && (continueAfterRequests = false)">
            <p class="mb-4 text-sm text-ink-700">{{ envelope.sender.name }} pediu {{ requests.length === 1 ? 'este documento' : 'estes documentos' }}. Envie em PDF, JPG ou PNG, até 10 MB por arquivo; só o remetente abre os arquivos.</p>
            <SignerRequests v-model="requests" v-model:busy="requestsBusy" :token="token" />
            <template #footer>
                <UiButton variant="ghost" @click="requestsOpen = false">{{ continueAfterRequests ? 'Cancelar' : 'Fechar' }}</UiButton>
                <UiButton v-if="continueAfterRequests" variant="primary" :disabled="!!missingRequests.length || requestsBusy" @click="requestsDone">Continuar</UiButton>
            </template>
        </UiModal>

        <!-- CPF ou CNPJ antes de assinar (quando o remetente pediu) -->
        <TaxIdDialog v-if="taxId" v-model:open="taxIdOpen" :token="token" :sender="envelope.sender.name" :value="taxIdValue" @saved="onTaxIdSaved" @update:open="(v) => !v && (continueAfterTaxId = false)" />

        <!-- Recusar -->
        <UiModal v-model:open="declineOpen" title="Recusar assinatura" size="md">
            <p class="text-sm text-ink-700">O remetente e os demais destinatários serão avisados e o documento não poderá mais ser assinado.</p>
            <div class="mt-4"><UiTextarea id="decline-reason" v-model="declineForm.reason" label="Motivo" required maxlength="500" :rows="3" :error="declineForm.errors.reason" /></div>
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
