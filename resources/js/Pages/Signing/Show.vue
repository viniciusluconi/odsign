<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, provide, reactive, ref, watch } from 'vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { WhatsApp as WhatsAppIcon, ArrowDown, PenLine, CircleCheck, Ban, CircleX, Clock, Lock, Download, MessageSquareText, FileCheck, FileText, FileArchive, FilePlus2 } from '@/icons';
import { AUTH_ICONS } from '@/lib/authMethodIcons';
import AppLogo from '@/Components/AppLogo.vue';
import PdfDocument from '@/Components/PdfDocument.vue';
import SignatureAdopt from '@/Components/SignatureAdopt.vue';
import IdDocumentCapture from '@/Components/Signing/IdDocumentCapture.vue';
import SelfieCapture from '@/Components/Signing/SelfieCapture.vue';
import TaxIdDialog from '@/Components/Signing/TaxIdDialog.vue';
import SignerRequests from '@/Components/Signing/SignerRequests.vue';
import InitialsNote from '@/Components/Signing/InitialsNote.vue';
import RestartButton, { RESTART } from '@/Components/Signing/RestartButton.vue';
import SenderMessage from '@/Components/Signing/SenderMessage.vue';
import SigningGate from '@/Components/Signing/SigningGate.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiModal from '@/Components/ui/UiModal.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiTextarea from '@/Components/ui/UiTextarea.vue';
import UiRowMenu from '@/Components/ui/UiRowMenu.vue';
import UiIconAvatar from '@/Components/ui/UiIconAvatar.vue';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiToaster from '@/Components/ui/UiToaster.vue';
import UiSpinner from '@/Components/ui/UiSpinner.vue';
import UiCodeInput from '@/Components/ui/UiCodeInput.vue';
import UiCodeSubmit from '@/Components/ui/UiCodeSubmit.vue';
import UiResendButton from '@/Components/ui/UiResendButton.vue';
import UiTooltip from '@/Components/ui/UiTooltip.vue';
import { useCountdown } from '@/composables/useCountdown';
import { useSigningVersion } from '@/composables/useSigningVersion';
import { preloadFirebaseSms, resolveSmsCode, startFirebaseSms, submitSmsCode, type FirebaseSmsChallenge } from '@/lib/firebaseSms';
import { formatDate } from '@/lib/format';
import { scrollToElement } from '@/lib/scroll';
import { signingHttp } from '@/lib/signing';
import { codeHint } from '@/lib/validation';
import type { AuthMethod } from '@/types';
import { toast } from '@/lib/toast';
import type { DocumentInfo, FieldInfo, RubricFit, SignerRequestInfo } from '@/types';
import UiSelect from '@/Components/ui/UiSelect.vue';

const appName = computed(() => usePage().props.app?.name ?? 'ODSign');

type TokenChannel = 'email' | 'sms' | 'whatsapp';
const props = defineProps<{
    token: string;
    state: 'sign' | 'signed' | 'finalizing' | 'completed' | 'declined' | 'voided' | 'expired' | 'waiting' | 'correcting';
    needsCode: boolean;
    /** Remetente exigiu código pelo WhatsApp (depois do código de acesso, se houver os dois). */
    needsWhatsApp?: boolean;
    whatsapp?: { via: 'sms' | 'whatsapp'; masked: string; sent: boolean; resend_in: number; ttl: number } | null;
    /** Remetente exigiu código por SMS (forma de envio SMS). */
    needsSms?: boolean;
    /** O código por SMS pode sair pelo Firebase (Google): só então a tela prepara as conexões com ele. */
    smsFirebase?: boolean;
    sms?: { masked: string; sent: boolean; resend_in: number; ttl: number } | null;
    needsConsent: boolean;
    /** O que esta tela mostra (documentos, papel e pedidos), devolvido em cada ação; null com o documento fechado. */
    version?: string | null;
    /** Link de teste (App\Services\SigningTestLinks): o ícone Começar de novo no cabeçalho e nas telas da câmera. */
    testLink?: boolean;
    /** Termos de uso e Política de privacidade (links no termo e no rodapé). */
    legal?: { terms_url: string | null; privacy_url: string | null };
    /** Forma de autenticação escolhida pelo remetente (null: envelope antigo, assinatura pelos campos). */
    auth?: {
        method: AuthMethod;
        /** Todas as formas, na ordem das etapas (várias desde 28/11/2026); method é a primeira. */
        methods?: AuthMethod[];
        label: string;
        token?: { channel: TokenChannel; via: TokenChannel; masked: string; sent: boolean; resend_in: number; ttl: number };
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
    /** CPF ou CNPJ pedido antes de assinar (null: o remetente não pediu); o já informado vem parcialmente oculto. */
    taxId?: { value: string | null; kind: 'cpf' | 'cnpj' | null } | null;
    /** Papel na assinatura ("assinar como") e o verbo do botão (null: quem não assina). */
    signAs?: { label: string | null; kind: 'sign' | 'approve' | 'ratify' | 'receipt'; action: string; witness: boolean } | null;
    /** Rubrica de todas as páginas pedida pelo remetente (null: não pediu). */
    initials?: { text: string; fit?: RubricFit | null; pages: number; done: boolean; date: string } | null;
    /** Documentos pedidos pelo remetente, com os arquivos já enviados. */
    attachments?: SignerRequestInfo[];
    envelope: { id: string; subject: string; message: string | null; sender: { name: string; email: string }; status: string; void_reason: string | null; has_final: boolean; has_signers: boolean; final_url?: string | null; expires_at: string | null; proofs?: { package: boolean; timestamp_issued: boolean } | null };
    recipient: { id: number; name: string; email: string; type: string; shared: boolean; initials: string; has_signature: boolean; signature_type?: string | null; signature_image?: string | null; initials_image?: string | null };
    documents: DocumentInfo[];
    fields: FieldInfo[];
    savedSignature: { full_name: string; initials: string; type: string; font: string | null } | null;
    /** Depois de assinar: convite discreto para conhecer o ODSign (só com o cadastro público ligado). */
    signupUrl?: string | null;
    /** "Tecnologia ODSign" do rodapé leva ao site (com a campanha da página de assinatura). */
    siteUrl?: string | null;
}>();

/** O remetente corrigiu o documento com a página aberta: ela abriu de novo, na versão atual. */
const corrected = useSigningVersion(() => props.version);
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
// Começar de novo, só nos links de teste: o servidor apaga a rodada e a página volta como na primeira visita.
const restarting = ref(false);
function restart() {
    router.post(route('signing.restart', props.token), {}, {
        preserveState: 'errors',
        onStart: () => (restarting.value = true),
        onFinish: () => (restarting.value = false),
        onError: (e) => toast(Object.values(e)[0] as string, 'error'),
    });
}
if (props.testLink) provide(RESTART, { busy: restarting, run: restart });
const adoptOpen = ref(false);
const declineOpen = ref(false);
const adopter = ref<InstanceType<typeof SignatureAdopt> | null>(null);
const adopting = ref(false);
const finishing = ref(false);
const started = ref(false);
/** Largura da página: muda ao girar o aparelho, no zoom do navegador e com a barra de rolagem. */
const root = ref<HTMLElement | null>(null);
const pageWidth = ref(document.documentElement.clientWidth);
/** Largura livre para o documento, com a margem dos lados. */
const room = computed(() => pageWidth.value - 32);
const zoom = computed(() => (pageWidth.value < 900 ? Math.max(0.5, room.value / 612) : 1.2));
/** Girar o aparelho muda o tamanho das folhas: a que está sendo lida continua no mesmo ponto da tela. */
function keepPlace(change: () => void) {
    const top = root.value!.querySelector('header')!.offsetHeight + 1;
    const sheet = Array.from(root.value!.querySelectorAll('[data-page]')).find((el) => {
        const r = el.getBoundingClientRect();
        return r.top <= top && r.bottom > top;
    });
    const before = sheet?.getBoundingClientRect();
    change();
    if (!sheet || !before) return;
    void nextTick(() => {
        const after = sheet.getBoundingClientRect();
        window.scrollBy(0, after.top + ((top - before.top) / before.height) * after.height - top);
    });
}
let pageObserver: ResizeObserver | undefined;
onMounted(() => {
    pageObserver = new ResizeObserver(() => {
        const width = root.value?.clientWidth;
        if (width && width !== pageWidth.value) keepPlace(() => (pageWidth.value = width));
    });
    pageObserver.observe(root.value!);
});
onBeforeUnmount(() => pageObserver?.disconnect());
/**
 * Largura da primeira página na tela: o aviso do topo e a barra de baixo ficam alinhados ao documento (até ele abrir, a
 * largura de uma página Carta; no mínimo 480 px, ou a tela inteira no celular, para um documento estreito não espremer).
 */
const firstSheet = ref(612);
const alignStyle = computed(() => ({ maxWidth: `${Math.max(Math.ceil(Math.min(firstSheet.value * zoom.value, room.value)), Math.min(480, room.value))}px` }));
// ---------------------------------------------------------------- documento aberto na tela
type Reader = InstanceType<typeof PdfDocument>;
const readers: Record<number, Reader | null> = {};
const reading = reactive<Record<number, 'opening' | 'ready' | 'failed'>>({});
/** Só dá para assinar com todos os documentos abertos e nenhuma folha incompleta. */
const opened = computed(() => {
    const all = props.documents.map((d) => reading[d.id] ?? 'opening');
    return all.includes('failed') ? 'failed' : all.includes('opening') ? 'opening' : 'ready';
});
const settling = ref(false);
/** O botão Assinar: espera o que está na tela terminar de aparecer; o que não abriu vem para a vista, com o que fazer. */
async function sign() {
    if (settling.value) return;
    settling.value = true;
    await saveAll();
    const shown = (await Promise.all(props.documents.map((d) => readers[d.id]?.settled()))).every(Boolean);
    settling.value = false;
    if (shown) return finish();
    scrollToElement(document.querySelector('[data-problem]'), 'center');
    toast(`Parte do documento não apareceu. Selecione Tentar de novo antes de ${actionLabel.value.toLowerCase()}.`, 'error');
}
const codeForm = useForm({ code: '' });
// ---------------------------------------------------------------- código pelo WhatsApp
const waForm = useForm({ code: '' });
const waSending = ref(false);
const waError = ref<string | null>(null);
const { wait: waWait } = useCountdown(() => props.whatsapp?.resend_in);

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
// Código por SMS (pedido pelo Firebase): o SDK e as conexões com o Google ficam prontos antes do pedido.
onMounted(() => {
    if (props.smsFirebase && (props.needsSms || props.auth?.token?.channel === 'sms')) preloadFirebaseSms();
});
watch(() => props.state, pollFinalizing);
onBeforeUnmount(() => clearTimeout(finalizeTimer));
function sendWhatsAppCode() {
    router.post(route('signing.whatsapp.send', props.token), {}, {
        preserveScroll: true,
        onStart: () => ((waSending.value = true), (waError.value = null)),
        onError: (e) => (waError.value = (e.whatsapp as string) ?? 'Não foi possível enviar o código. Tente de novo em instantes.'),
        onFinish: () => (waSending.value = false),
    });
}
// ---------------------------------------------------------------- código por SMS
const smsForm = useForm({ code: '' });
const smsSending = ref(false);
const smsError = ref<string | null>(null);
const { wait: smsWait } = useCountdown(() => props.sms?.resend_in);
function sendSmsCode() {
    router.post(route('signing.sms.send', props.token), {}, {
        preserveScroll: true,
        onStart: () => ((smsSending.value = true), (smsError.value = null)),
        onError: (e) => (smsError.value = (e.sms as string) ?? 'Não foi possível enviar o código. Tente de novo em instantes.'),
        onFinish: () => (smsSending.value = false),
    });
}
/** Código pelo celular antes de abrir o documento: a mesma tela para o WhatsApp e o SMS, só muda o canal. */
const phoneGate = computed(() => {
    if (props.state !== 'sign' && props.state !== 'completed') return null;
    if (props.needsWhatsApp && props.whatsapp)
        return { info: props.whatsapp, ...(props.whatsapp.via === 'sms' ? { via: 'por SMS', icon: MessageSquareText } : { via: 'pelo WhatsApp', icon: WhatsAppIcon }), inputId: 'wa-code', form: waForm, wait: waWait.value, sending: waSending.value, error: waError.value, send: sendWhatsAppCode, verify: () => waForm.post(route('signing.whatsapp.verify', props.token), { onSuccess: () => waForm.reset() }) };
    if (props.needsSms && props.sms)
        return { info: props.sms, via: 'por SMS', icon: MessageSquareText, inputId: 'sms-code', form: smsForm, wait: smsWait.value, sending: smsSending.value, error: smsError.value, send: sendSmsCode, verify: () => submitSmsCode(smsForm, 'signing', () => smsForm.post(route('signing.sms.verify', props.token), { onSuccess: () => smsForm.reset() })) };
    return null;
});
const sendPhoneCode = () => phoneGate.value?.send();
const verifyPhoneCode = () => phoneGate.value?.verify();
const declineForm = useForm({ reason: '' });
/** Quem só visualiza não recusa: a recusa encerra o envelope de todos. */
const menu = computed(() => [
    { label: 'Baixar o documento', href: route('signing.download', [props.token, 'original']) },
    { label: 'Terminar mais tarde', action: () => toast('Seu progresso foi salvo. Para continuar, abra o mesmo link que você recebeu.', 'info') },
    ...(props.signAs ? [{ label: 'Recusar assinatura', action: () => (declineOpen.value = true), danger: true }] : []),
]);
const hasSignature = ref(props.recipient.has_signature);
// ---------------------------------------------------------------- forma de autenticação
const method = computed<AuthMethod | null>(() => props.auth?.method ?? null);
/** Todas as formas pedidas, na ordem das etapas (várias desde 28/11/2026): desenho, documento, selfie e código. */
const methods = computed<AuthMethod[]>(() => props.auth?.methods ?? (props.auth?.method ? [props.auth.method] : []));
const has = (m: AuthMethod) => methods.value.includes(m);
const multi = computed(() => methods.value.length > 1);
/** Fotos confirmadas nesta visita; docOk e selfieOk, as que o servidor já aceitou, em qualquer uma. */
const docDone = ref(false);
const selfieDone = ref(false);
const docOk = computed(() => !!(props.auth?.document?.front && props.auth.document.back));
const selfieOk = computed(() => !!props.auth?.selfie?.photo);
/** Desenho confirmado nesta visita. O de uma visita anterior (savedDrawing) aparece na janela antes de valer. */
const drawn = ref(false);
const savedDrawing = computed(() => (props.recipient.signature_type === 'draw' ? props.recipient.signature_image : null));
/** O desenho foi aberto pelo botão Assinar: ao adotar, a assinatura é concluída em seguida. */
const finishAfterAdopt = ref(false);
const captureOpen = ref(false);
const selfieOpen = ref(false);
// ---------------------------------------------------------------- CPF ou CNPJ antes de assinar
const taxIdNow = ref(props.taxId);
const taxIdLabel = computed(() => (taxIdNow.value?.kind === 'cnpj' ? 'CNPJ' : 'CPF'));
const taxIdOpen = ref(false);
/** O passo do CPF foi aberto pelo botão Assinar: ao confirmar, a assinatura segue para a forma de autenticação. */
const continueAfterTaxId = ref(false);
watch(
    () => props.taxId?.value,
    () => (taxIdNow.value = props.taxId),
);
function onTaxIdSaved(v: NonNullable<typeof props.taxId>) {
    taxIdNow.value = v;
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
const { wait: tokenWait, restart: restartTokenWait } = useCountdown(() => props.auth?.token?.resend_in);
/** O código da assinatura (e-mail, SMS ou WhatsApp), quando uma das formas pede: é sempre a última etapa. */
const tokenMethod = computed(() => props.auth?.token?.channel ?? null);
/** Por onde o código saiu: com o WhatsApp fora, a reserva manda por SMS o código pedido pelo WhatsApp. */
const tokenSentVia = ref<TokenChannel | null>(null);
const TOKEN_VIA: Record<TokenChannel, string> = { email: 'por e-mail', sms: 'por SMS', whatsapp: 'pelo WhatsApp' };
const tokenVia = computed(() => TOKEN_VIA[tokenSentVia.value ?? props.auth?.token?.via ?? 'whatsapp']);
const usesToken = computed(() => !!tokenMethod.value);
/** A etapa que conclui: o código, senão a última câmera (que mostra a rubrica e o botão final), senão a confirmação. */
const finalStep = computed(() => (usesToken.value ? 'token' : has('selfie') ? 'selfie' : has('document') ? 'document' : 'confirm'));
/** O que cada forma pede de quem assina, para as frases da página. */
const methodSteps = computed(() =>
    methods.value
        .map((m) =>
            m === 'signature'
                ? 'desenha sua assinatura'
                : m === 'document'
                  ? 'fotografa seu documento pessoal'
                  : m === 'selfie'
                    ? 'tira uma selfie com seu documento'
                    : m === 'link'
                      ? 'confirma'
                      : `confirma com o código que enviaremos ${tokenVia.value}`,
        ),
);
const joinSteps = (steps: string[]) => (steps.length > 1 ? `${steps.slice(0, -1).join(', ')} e ${steps[steps.length - 1]}` : (steps[0] ?? ''));
/** Link pessoal: a assinatura só pede a confirmação na tela. */
const linkConfirmOpen = ref(false);
async function sendToken() {
    tokenSending.value = true;
    tokenError.value = null;
    try {
        const res = await signingHttp<{ via: TokenChannel; resend_in: number; firebase?: FirebaseSmsChallenge }>(route('signing.token.send', props.token), 'POST');
        // Token por SMS pelo Firebase: o navegador pede o SMS (com a SMS Mais de reserva).
        if (res.firebase) void startFirebaseSms(res.firebase);
        tokenSent.value = true;
        tokenSentVia.value = res.via;
        restartTokenWait(res.resend_in);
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
function onCaptureClose() {
    captureOpen.value = false;
    selfieOpen.value = false;
    // Fotos aceitas ficam no servidor: a página passa a saber dos lados já reconhecidos (e, se a assinatura terminou no
    // celular, da nova situação, com os downloads).
    router.reload({ only: ['auth', 'state', 'envelope'] });
}
/** Câmera concluída: na última etapa, assina; senão, segue para a próxima (a selfie, o código). */
function onDocDone() {
    captureOpen.value = false;
    docDone.value = true;
    if (finalStep.value === 'document') submitFinish();
    else finish();
}
function onSelfieDone() {
    selfieOpen.value = false;
    selfieDone.value = true;
    if (finalStep.value === 'selfie') submitFinish();
    else finish();
}
const hasFields = computed(() => fields.value.length > 0);
const hasInitialsField = computed(() => fields.value.some((f) => f.type === 'initials'));
// Termo da janela de assinatura: as iniciais só entram quando a janela as pede (envelopes com campos) ou quando o
// documento tem campo Rubricar desta pessoa; na assinatura na tela, só desenhada, não há iniciais.
const adoptTerms = computed(() =>
    !has('signature') || hasInitialsField.value
        ? 'concordo que a assinatura e as iniciais sejam a representação eletrônica da minha assinatura e iniciais para todos os fins em que eu as utilizar em documentos, inclusive contratos juridicamente vinculativos.'
        : 'concordo que a assinatura desenhada seja a representação eletrônica da minha assinatura para todos os fins em que eu a utilizar em documentos, inclusive contratos juridicamente vinculativos.',
);
/**
 * Downloads da página final, numa lista só: concluído, os três (documento com a trilha no fim, o original enviado e a
 * trilha completa em ZIP, o primeiro em destaque); quem já concluiu a sua parte, o original para guardar (o assinado
 * chega quando todos concluírem).
 */
const downloads = computed(() => {
    if (props.state === 'completed' && props.envelope.has_final)
        return [
            { kind: 'signed', label: 'Documento assinado', help: 'O documento com a trilha de assinaturas no final', icon: FileCheck, main: true },
            { kind: 'original', label: 'Documento original', help: 'O documento como foi enviado, antes das assinaturas', icon: FileText, main: false },
            { kind: 'package', label: 'Trilha completa (.zip)', help: 'Documento assinado, original, comprovante e provas de integridade', icon: FileArchive, main: false },
        ];
    if ((props.state === 'signed' || props.state === 'finalizing') && props.documents.length) return [{ kind: 'original', label: 'Documento original', help: 'Como foi enviado, para você guardar', icon: FileText, main: false }];
    return [];
});
/** Rótulo do campo para o leitor de tela, quando o remetente não deu um. */
const FIELD_LABELS: Record<string, string> = { text: 'Texto', number: 'Número', company: 'Empresa', title: 'Cargo', email: 'E-mail', date: 'Data' };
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
    if (multi.value) return `Leia o documento e selecione ${a}. Depois, você ${joinSteps(methodSteps.value)}.`;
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
            // Quem só visualiza não preenche nem assina nada.
            return props.recipient.type === 'viewer' ? 'Leia o documento e selecione Concluir.' : 'Você preencheu os campos obrigatórios. Revise e selecione Concluir.';
    }
});
// ---------------------------------------------------------------- rubrica de todas as páginas
// Vai junto com a assinatura: a janela final mostra a rubrica e o botão diz "Rubricar e assinar" (sem passo à parte).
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
/** A janela foi pedida pelo "Enviar agora" do aviso: o carregamento do aceite do termo aparece nele, não no Assinar. */
const requestsFromNotice = ref(false);
watch(consenting, (v) => !v && (requestsFromNotice.value = false));
/** Assinar carregando (cabeçalho e barra): o documento ainda abre, o termo está sendo aceito ou a assinatura, concluída. */
const signBusy = computed(() => opened.value === 'opening' || settling.value || finishing.value || (consenting.value && !requestsFromNotice.value));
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
    if (props.taxId && !taxIdNow.value?.value) steps.push('digita seu CPF');
    if (initialsPending.value) steps.push(props.initials!.pages === 1 ? 'rubrica a página' : `rubrica as ${props.initials!.pages} páginas`);
    if (!steps.length) return howText.value;
    if (multi.value) {
        steps.push(...methodSteps.value);
        return `Leia o documento e selecione ${a}. Depois, você ${joinSteps(steps)}.`;
    }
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
    if (props.initials) parts.push('rubrique as páginas (o seu primeiro nome, o ID da assinatura e a data saem na margem lateral de cada uma, onde houver espaço em branco)');
    if (requests.value.length) parts.push(`envie ${requests.value.length === 1 ? 'o documento pedido' : 'os documentos pedidos'} (${requests.value.map((q) => q.name).join(', ')}), que só o remetente e os administradores da conta dele abrem`);
    if (!parts.length) return null;
    const list = parts.length > 1 ? `${parts.slice(0, -1).join(', ')} e ${parts[parts.length - 1]}` : parts[0];
    return `${props.envelope.sender.name} pediu que você ${list}. Tudo fica registrado na trilha de assinaturas.`;
});
/** Botão da janela do desenho: com a assinatura em seguida, "Assinar" (ou "Rubricar e assinar"). */
const adoptButton = computed(() => (finishAfterAdopt.value ? (initialsPending.value ? confirmLabel.value : actionLabel.value) : 'Adotar e assinar'));

const isAuto = (t: string) => ['date_signed', 'name', 'email'].includes(t);
const filled = (f: FieldInfo) => f.value !== null && f.value !== undefined && f.value !== '';
/** Campos que o servidor não guardou, com o motivo: o que a pessoa digitou fica na tela, e o campo segue pendente. */
const unsaved = reactive(new Map<number, string>());
const pending = computed(() => fields.value.filter((f) => unsaved.has(f.id!) || (f.required && !f.read_only && !isAuto(f.type) && !filled(f))));
const ready = computed(() => pending.value.length === 0);
/** Barra "Pronto para assinar?" no rodapé (com ela, no celular, o botão do cabeçalho some). */
const barVisible = computed(() => ready.value && (started.value || !hasFields.value) && !locked.value && !doneInfo.value);
/** Envelope com campos no documento: o botão flutuante que leva ao próximo campo, até a barra de baixo entrar. */
const guideVisible = computed(() => hasFields.value && opened.value === 'ready' && (!ready.value || !started.value) && !locked.value && !doneInfo.value);
/**
 * Altura da barra de baixo, medida: o fim da página reserva o mesmo espaço, para a barra nunca cobrir o fim do documento
 * nem o rodapé (no celular, a frase dos passos, a do termo e o CPF podem somar quatro ou cinco linhas). Até medir, a
 * reserva fixa de antes.
 */
const bar = ref<HTMLElement | null>(null);
const barHeight = ref(0);
let barObserver: ResizeObserver | undefined;
watch(
    bar,
    (el) => {
        barObserver?.disconnect();
        barHeight.value = 0;
        if (!el || typeof ResizeObserver === 'undefined') return;
        barObserver = new ResizeObserver(() => (barHeight.value = el.offsetHeight));
        barObserver.observe(el);
    },
    { flush: 'post' },
);
onBeforeUnmount(() => barObserver?.disconnect());

/** Os campos vão ao servidor um de cada vez, na ordem em que foram preenchidos. */
let saving: Promise<void> = Promise.resolve();
// A página que abriu de novo, na versão corrigida, não mostra o que esta ainda ia guardar.
let gone = false;
onBeforeUnmount(() => (gone = true));
function save(f: FieldInfo, value: string | null) {
    f.value = value;
    saving = saving.then(async () => {
        if (gone) return;
        try {
            await signingHttp(route('signing.field', [props.token, f.id]), 'PUT', { value });
            unsaved.delete(f.id!);
        } catch (e) {
            unsaved.set(f.id!, (e as Error).message);
            toast((e as Error).message, 'error');
        }
    });
}
/** Espera o que está a caminho e manda de novo o que o servidor não guardou: a conexão pode ter voltado. */
async function saveAll() {
    const lost = fields.value.filter((f) => unsaved.has(f.id!));
    await saving;
    lost.filter((f) => unsaved.has(f.id!)).forEach((f) => save(f, f.value ?? null));
    await saving;
}
function goNext() {
    started.value = true;
    const next = pending.value[0];
    if (!next) return;
    const el = document.querySelector<HTMLElement>(`[data-field-id="${next.id}"]`);
    scrollToElement(el, 'center');
    nextTick(() => (el?.querySelector('input,select,textarea,button') as HTMLElement | null)?.focus());
}
/** Botão flutuante: leva ao próximo campo; quando já diz "Assinar", leva à assinatura e abre a janela dela, como o campo. */
async function guide() {
    if (unsaved.size) await saveAll();
    const next = pending.value[0];
    if (!started.value || next?.type !== 'signature') return goNext();
    scrollToElement(document.querySelector<HTMLElement>(`[data-field-id="${next.id}"]`), 'center');
    clickSignature(next);
}
function clickSignature(f: FieldInfo) {
    if (filled(f) && !hasSignature.value) return;
    adoptOpen.value = true; // também permite trocar a assinatura já adotada
}
async function adopt() {
    if (adopting.value) return;
    adopting.value = true;
    try {
        // A resposta traz os campos como estão guardados: o que foi preenchido há pouco precisa ter chegado antes dela.
        await saveAll();
        if (!adopter.value?.kept) {
            const sig = await adopter.value?.produce();
            if (!sig) return;
            const res = await signingHttp<{ fields: FieldInfo[] }>(route('signing.adopt', props.token), 'POST', { ...sig, remember: true });
            const typed = new Map(fields.value.map((f) => [f.id, f.value]));
            fields.value = res.fields.map((f) => (unsaved.has(f.id!) ? { ...f, value: typed.get(f.id) } : f));
            signaturePreview.value = sig.signature;
            initialsPreview.value = sig.initials_image;
        }
        hasSignature.value = true;
        drawn.value = true;
        adoptOpen.value = false;
        if (finishAfterAdopt.value && ready.value) {
            finishAfterAdopt.value = false;
            // Com outras formas depois do desenho (documento, selfie, código), segue para a próxima etapa.
            if (multi.value) finish();
            else submitFinish();
        } else nextTick(goNext);
    } catch (e) {
        toast((e as Error).message, 'error');
    } finally {
        adopting.value = false;
    }
}
const signaturePreview = ref<string | null>(props.recipient.signature_image ?? null);
const initialsPreview = ref<string | null>(props.recipient.initials_image ?? null);
// Com o código de acesso ou o do celular, os campos e a assinatura guardada só vêm depois de a pessoa abrir o documento.
watch(locked, (now) => {
    if (now) return;
    // O que a pessoa digitou e ainda não foi guardado (a sessão venceu no meio) continua na tela.
    const typed = new Map(fields.value.map((f) => [f.id, f.value]));
    fields.value = props.fields.map((f) => (unsaved.has(f.id!) ? { ...f, value: typed.get(f.id) } : { ...f }));
    signaturePreview.value = props.recipient.signature_image ?? null;
    initialsPreview.value = props.recipient.initials_image ?? null;
});

/** Assinar/Concluir: campos pendentes primeiro (envelopes antigos); depois, a forma de autenticação escolhida pelo remetente. */
function finish() {
    if (!ready.value) return goNext();
    // O termo de uso é aceito ao selecionar Assinar (a frase fica ao lado do botão); depois seguem os passos.
    if (!consented.value) return ensureConsent(() => finish());
    // Documentos pedidos pelo remetente: os obrigatórios antes de tudo, numa janela que segue para a assinatura.
    if (missingRequests.value.length) return openRequests(true);
    // CPF ou CNPJ antes de tudo, quando o remetente pediu (marcado por padrão em Preparar).
    if (props.taxId && !taxIdNow.value?.value) {
        continueAfterTaxId.value = true;
        taxIdOpen.value = true;
        return;
    }
    // As formas na ordem das etapas (uma ou várias): desenho, documento, selfie e, por último, o código.
    if (has('signature') && !drawn.value) {
        finishAfterAdopt.value = true;
        adoptOpen.value = true;
        return;
    }
    // Fotos já aceitas noutra visita, no celular ou com a janela fechada antes de concluir: a câmera abre em "aceita", e a
    // pessoa confirma o que está mandando (com a rubrica junto, quando esta é a última etapa).
    if (has('document') && !docDone.value) {
        if (!docOk.value && !props.auth?.document?.available) return toast('A verificação de documentos está indisponível no momento. Tente de novo mais tarde.', 'error');
        captureOpen.value = true;
        return;
    }
    if (has('selfie') && !selfieDone.value) {
        if (!selfieOk.value && !props.auth?.selfie?.available) return toast('A verificação da selfie está indisponível no momento. Tente de novo mais tarde.', 'error');
        selfieOpen.value = true;
        return;
    }
    if (usesToken.value) return openToken();
    if (has('link')) {
        linkConfirmOpen.value = true;
        return;
    }
    if (initialsPending.value) {
        linkConfirmOpen.value = true;
        return;
    }
    submitFinish();
}
async function submitFinish(code?: string) {
    // Um envio por vez: o Enter repetido no código ou o toque duplo no botão final não mandam a assinatura duas vezes.
    if (finishing.value) return;
    finishing.value = true;
    // Token por SMS pelo Firebase: vai o token do Firebase no lugar dos 6 dígitos.
    if (code && props.auth?.token?.channel === 'sms') {
        try {
            code = await resolveSmsCode(code, 'signing');
        } catch (e) {
            tokenError.value = (e as Error).message;
            finishing.value = false;
            return;
        }
    }
    // A rubrica (quando pedida) vai na mesma confirmação: a janela final mostrou a rubrica.
    router.post(route('signing.finish', props.token), { ...(code ? { code } : {}), ...(initialsPending.value ? { initials: true } : {}) }, {
        ...outcome('assinatura', () => (finishing.value = false)),
        // Com erro (token errado, documento faltando), a janela do token continua aberta.
        onError: async (e) => {
            await nextTick();
            if (away.value) return; // a página já mostra o que houve
            if (e.code) tokenError.value = e.code as string;
            else if (e.attachments) {
                tokenOpen.value = false;
                linkConfirmOpen.value = false;
                router.reload({ only: ['attachments'], onSuccess: () => openRequests(true) });
            } else if (e.tax_id) {
                taxIdNow.value = { value: null, kind: null };
                tokenOpen.value = false;
                linkConfirmOpen.value = false;
                continueAfterTaxId.value = true;
                taxIdOpen.value = true;
            } else if (e.document) captureOpen.value = true;
            else if (e.selfie) selfieOpen.value = true;
            else if (!e.version) toast(Object.values(e)[0] as string, 'error');
        },
    });
}
function decline() {
    declineForm.post(route('signing.decline', props.token), outcome('recusa', () => undefined));
}
// ---------------------------------------------------------------- resposta que não chega e página que mudou de situação
/** A assinatura ou a recusa saiu sem resposta: a página espera a conexão para perguntar ao servidor se ela valeu. */
const unknown = ref<'assinatura' | 'recusa' | null>(null);
let asking: ReturnType<typeof setTimeout> | undefined;
function ask(what: 'assinatura' | 'recusa') {
    unknown.value = what;
    const later = () => {
        asking = setTimeout(() => ask(what), 3000);
        return false;
    };
    const answered = async (message: string) => {
        unknown.value = null;
        await nextTick();
        if (!away.value) toast(message, 'error', undefined, 10000);
    };
    router.reload({
        onSuccess: () => answered(`A conexão caiu e a sua ${what} ainda não foi registrada. Tente de novo.`),
        onError: (errors) => answered(Object.values(errors)[0] as string),
        onNetworkError: later,
        onHttpException: (response) => (response.headers['x-inertia'] ? undefined : later()),
    });
}
onBeforeUnmount(() => clearTimeout(asking));
/** Concluir e recusar: sem a resposta, só o servidor sabe se valeu. A pessoa nunca fica na dúvida nem repete às cegas. */
function outcome(what: 'assinatura' | 'recusa', done: () => void) {
    const offline = !navigator.onLine;
    let lost = false;
    const lose = () => {
        lost = true;
        return false;
    };
    return {
        // A página fica como está enquanto o documento espera pela pessoa; quando a situação muda, as janelas fecham (away).
        preserveState: true,
        preserveScroll: true,
        onNetworkError: lose,
        onHttpException: (response: { headers: Record<string, unknown> }) => (response.headers['x-inertia'] ? undefined : lose()),
        onFinish: () => {
            done();
            if (!lost) return;
            if (offline) toast(`Sem conexão. Sua ${what} ainda não foi registrada: confira a internet e tente de novo.`, 'error', undefined, 10000);
            else ask(what);
        },
    };
}
/** A página mudou de situação (assinada, recusada, anulada) ou voltou a pedir o código: nada fica aberto por cima dela. */
const away = computed(() => props.state !== 'sign' || locked.value);
watch(away, (gone) => {
    if (!gone) return;
    for (const open of [adoptOpen, declineOpen, captureOpen, selfieOpen, taxIdOpen, tokenOpen, linkConfirmOpen, requestsOpen]) open.value = false;
    finishAfterAdopt.value = continueAfterTaxId.value = continueAfterRequests.value = false;
});
// Os avisos seguintes chegam pela forma de envio de cada um (e-mail, WhatsApp ou SMS): os textos não citam o canal.
const doneInfo = computed(() => {
    // Só com cópias ou quem visualiza, ninguém assinou nada.
    const [all, file] = props.envelope.has_signers ? ['Todos assinaram. ', 'documento assinado'] : ['', 'documento'];
    switch (props.state) {
        case 'signed': return { icon: CircleCheck, tone: 'text-success-600', title: 'Pronto! Você concluiu sua parte.', text: 'Quando todos concluírem, você receberá o documento assinado.' };
        case 'finalizing': return finalizePolls.value >= FINALIZE_POLLS
            ? { icon: Clock, tone: 'text-on-surface-variant', title: 'Finalizando o documento', text: 'Está demorando mais que o normal. Você receberá o documento assinado assim que ele ficar pronto.' }
            : { icon: null, tone: '', title: 'Finalizando o documento…', text: `${all}Estamos gerando o ${file}; ele aparece aqui em instantes.` };
        case 'completed': return { icon: CircleCheck, tone: 'text-success-600', title: 'Documento concluído', text: props.envelope.final_url ? `${all}Baixe o ${file} ou confira abaixo.` : props.envelope.has_final ? `${all}Baixe o ${file}.` : all.trim() };
        case 'declined': return { icon: CircleX, tone: 'text-danger-600', title: 'Documento recusado', text: 'Este documento foi recusado e não pode mais ser assinado.' };
        case 'voided': return { icon: Ban, tone: 'text-on-surface-variant', title: 'Documento anulado', text: props.envelope.void_reason ? `O remetente anulou este documento. Motivo: ${props.envelope.void_reason}` : 'O remetente anulou este documento.' };
        case 'expired': return { icon: Clock, tone: 'text-warning-600', title: 'Documento expirado', text: 'O prazo para assinatura terminou. Fale com o remetente.' };
        case 'waiting': return { icon: Clock, tone: 'text-on-surface-variant', title: 'Ainda não é a sua vez', text: 'Você receberá um aviso quando o documento estiver pronto para você.' };
        case 'correcting': return { icon: Clock, tone: 'text-on-surface-variant', title: 'Documento em correção', text: 'O remetente está corrigindo o documento. Você receberá um novo aviso quando ele terminar.' };
        default: return null;
    }
});
/** Rubricar e Assinar só com o ícone quando o campo não comporta o texto (no celular). */
const roomy = (f: FieldInfo, scale: number) => f.width * scale >= 56 && f.height * scale >= 28;
/** Toque na folga em volta do campo (.ods-sheet-field): vale como no próprio campo. */
function reach(e: MouseEvent) {
    const control = (e.currentTarget as HTMLElement).querySelector<HTMLElement>('input, textarea, button');
    if (control?.matches('button, [type="checkbox"]')) control.click();
    else control?.focus();
}
const fieldStyle = (f: FieldInfo, scale: number) => ({ left: `${f.x * scale}px`, top: `${f.y * scale}px`, width: `${f.width * scale}px`, height: `${f.height * scale}px`, fontSize: `${Math.max(9, f.font_size * scale)}px` });
/** Ajuda do campo do token: validade e, no e-mail, a caixa de spam. */
const tokenHelp = computed(() => `O código vale por ${props.auth?.token?.ttl ?? 10} minutos.${tokenMethod.value === 'email' ? ' Não chegou? Confira também a caixa de spam.' : ''}`);
/**
 * Botão final das câmeras (documento pessoal e selfie): "Concluir assinatura", ou o da confirmação quando ela muda
 * ("Rubricar e assinar" com a rubrica junto, "Confirmar e aprovar" em outro papel).
 */
const captureConfirm = computed(() => (initialsPending.value || (props.signAs && props.signAs.kind !== 'sign') ? confirmLabel.value : undefined));
</script>

<template>
    <Head :title="envelope.subject" />
    <!-- Com a barra fixa de baixo, o espaço dela no fim da página (a altura medida): o rodapé (Verificar, Privacidade) não fica escondido -->
    <div ref="root" class="flex min-h-screen flex-col bg-canvas" :class="{ 'pb-44 sm:pb-36': barVisible && !barHeight }" :style="barVisible && barHeight ? { paddingBottom: `${barHeight}px`, '--ods-bottom-bar': `${barHeight}px` } : guideVisible ? { paddingBottom: '5.5rem', '--ods-bottom-bar': '4.5rem' } : undefined">
        <header class="sticky top-0 z-30 flex h-14 items-center gap-3 border-b border-outline-variant bg-surface px-4 sm:gap-4 sm:px-5">
            <AppLogo name="" />
            <div class="min-w-0 flex-1">
                <h1 v-tooltip.truncated.bottom="envelope.subject" class="truncate text-base font-medium sm:text-lg">{{ envelope.subject }}</h1>
                <p v-if="envelope.sender.name" v-tooltip.truncated.bottom="envelope.sender.name" class="truncate text-xs text-on-surface-variant">Enviado por {{ envelope.sender.name }}</p>
            </div>
            <RestartButton v-if="state !== 'finalizing'" class="ods-row-action ml-auto shrink-0" />
            <div v-if="state === 'sign' && !locked" class="ml-auto flex shrink-0 items-center gap-2">
                <!-- No celular, o botão fica só na barra de baixo (ao alcance do polegar) quando ela aparece. Com campos
                     pendentes, o contornado; pronto, o preenchido. -->
                <UiButton
                    :variant="ready ? 'primary' : 'secondary'"
                    :class="{ 'max-sm:hidden': barVisible }"
                    :loading="signBusy"
                    @click="sign"
                    >{{ actionLabel }}</UiButton
                >
                <UiRowMenu label="Outras ações" :items="menu" />
            </div>
        </header>

        <!-- Código de acesso -->
        <SigningGate v-if="needsCode" :icon="Lock" title="Código de acesso" :contact="`Não tem o código? Fale com ${envelope.sender.name} (${envelope.sender.email}).`">
            <form @submit.prevent="codeForm.post(route('signing.code', token), { onSuccess: () => codeForm.reset() })">
                <p class="mt-1 text-sm text-on-surface-variant">{{ envelope.sender.name }} protegeu este documento. Digite o código combinado com o remetente.</p>
                <div class="mt-5"><UiInput id="code" v-model="codeForm.code" label="Código" required autofocus autocomplete="off" autocapitalize="none" autocorrect="off" spellcheck="false" maxlength="50" :error="codeForm.errors.code" /></div>
                <UiButton type="submit" variant="primary" block class="mt-4" :loading="codeForm.processing">Validar</UiButton>
            </form>
        </SigningGate>

        <!-- Código pelo WhatsApp ou por SMS (a mesma tela, só muda o canal) -->
        <SigningGate v-else-if="phoneGate" :icon="phoneGate.icon" title="Confirme que é você" :contact="`Não reconhece este número? Fale com ${envelope.sender.name} (${envelope.sender.email}).`">
            <p class="mt-1 text-sm text-on-surface-variant">
                {{ envelope.sender.name }} pediu uma confirmação extra. {{ phoneGate.info.sent ? 'Enviamos' : 'Enviaremos' }} um código {{ phoneGate.via }} para
                <b class="text-on-surface tabular-nums">{{ phoneGate.info.masked }}</b>.
            </p>
            <UiButton v-if="!phoneGate.info.sent" variant="primary" block class="mt-5" :loading="phoneGate.sending" @click="sendPhoneCode">
                <component :is="phoneGate.icon" v-if="!phoneGate.sending" :size="18" />Enviar código {{ phoneGate.via }}
            </UiButton>
            <form v-else class="mt-5 space-y-4" @submit.prevent="verifyPhoneCode">
                <UiCodeInput :id="phoneGate.inputId" v-model="phoneGate.form.code" required autofocus :error="phoneGate.form.errors.code" :help="`O código vale por ${phoneGate.info.ttl} minutos.`" />
                <UiCodeSubmit :code="phoneGate.form.code" :loading="phoneGate.form.processing" :wait="phoneGate.wait" :sending="phoneGate.sending" @resend="sendPhoneCode">Validar</UiCodeSubmit>
            </form>
            <p v-if="phoneGate.error" class="ods-error" role="alert">{{ phoneGate.error }}</p>
        </SigningGate>

        <!-- Estados finais -->
        <main v-else-if="doneInfo" class="flex flex-1 flex-col items-center px-4 py-6 sm:p-6" :class="{ 'justify-center': !envelope.final_url }">
            <div class="ods-panel w-full max-w-lg p-6 text-center sm:pt-10">
                <component :is="doneInfo.icon" v-if="doneInfo.icon" :size="48" class="mx-auto" :class="doneInfo.tone" />
                <UiSpinner v-else size="lg" class="mx-auto" />
                <h2 class="mt-4 text-2xl font-semibold">{{ doneInfo.title }}</h2>
                <p class="mt-2 text-on-surface-variant">{{ doneInfo.text }}</p>
                <!-- Downloads: o documento com a trilha no fim (em destaque), o original e a trilha completa (ZIP com tudo) -->
                <ul v-if="downloads.length" class="ods-list--bleed mt-6 divide-y divide-outline-variant border-t border-outline-variant">
                    <li v-for="d in downloads" :key="d.kind">
                        <a :href="route('signing.download', [token, d.kind])" class="ods-list-item">
                            <component :is="d.icon" :size="20" :class="{ 'text-accent-600': d.main }" aria-hidden="true" />
                            <span class="ods-list-text"><span class="block font-medium">{{ d.label }}</span><span class="ods-list-detail">{{ d.help }}</span></span>
                            <Download :size="20" aria-hidden="true" />
                        </a>
                    </li>
                </ul>
                <!-- O documento e quem enviou (com o e-mail, para falar com o remetente) -->
                <div class="-mx-6 border-t border-outline-variant px-6 pt-4 text-sm" :class="{ 'mt-6': !downloads.length }">
                    <p class="font-medium break-words text-on-surface">{{ envelope.subject }}</p>
                    <p class="mt-0.5 text-on-surface-variant">Enviado por {{ envelope.sender.name }}</p>
                    <p v-if="envelope.sender.email" class="text-on-surface-variant [overflow-wrap:anywhere]">{{ envelope.sender.email }}</p>
                </div>
                <!-- Convite a quem assinou sem conta (App\Support\SignerInvite): abaixo de tudo, um bloco só, sem janela. -->
                <div v-if="signupUrl" class="ods-detail-summary mt-6 flex flex-col gap-3 sm:flex-row sm:items-center sm:text-left">
                    <p class="min-w-0 flex-1 text-sm">
                        <span class="block font-medium text-on-surface">Também precisa colher assinaturas?</span>
                        <span class="block text-on-surface-variant">Envie seus documentos pelo {{ appName }}. Comece grátis, sem cartão de crédito.</span>
                    </p>
                    <UiButton variant="secondary" external :href="signupUrl" class="shrink-0">Criar conta grátis</UiButton>
                </div>
            </div>
            <div v-if="state === 'completed' && envelope.final_url" class="mt-6 w-full">
                <PdfDocument :url="envelope.final_url" :scale="zoom" :room="room" :document-id="0" @refused="router.reload()" />
            </div>
        </main>

        <!-- Assinatura -->
        <main v-else class="relative flex-1 pb-8">
            <!-- Aviso do topo, alinhado ao documento: o que é, quem enviou e para quê, a mensagem e os documentos pedidos -->
            <div class="px-4 pt-4 sm:pt-6">
                <UiAlert v-if="corrected" tone="warning" class="mx-auto mb-4" :style="alignStyle" title="O remetente corrigiu este documento">Esta é a versão atual. Leia de novo antes de {{ actionLabel.toLowerCase() }}.</UiAlert>
                <section class="ods-panel mx-auto mb-4 w-full p-4 sm:p-5" :style="alignStyle">
                    <h2 class="text-base font-semibold break-words">{{ envelope.subject }}</h2>
                    <p class="mt-1 text-sm"><b class="font-semibold">{{ envelope.sender.name }}</b> enviou este documento para <b v-if="recipient.shared" class="font-semibold">{{ recipient.name }}</b><template v-else>você</template> {{ purpose }}.</p>
                    <p v-if="method" class="mt-1 text-sm text-on-surface-variant">{{ stepsText }}</p>
                    <p class="mt-0.5 flex flex-wrap gap-x-2 text-xs text-on-surface-variant">
                        <span class="min-w-0 [overflow-wrap:anywhere]">{{ envelope.sender.email }}</span>
                        <template v-if="envelope.expires_at"><span aria-hidden="true">·</span><span>Expira em {{ formatDate(envelope.expires_at, false) }}</span></template>
                    </p>
                    <SenderMessage v-if="envelope.message" :text="envelope.message" />
                    <!-- Com a barra de baixo à vista, a frase do termo fica só lá, ao lado do botão -->
                    <p v-if="!consented && !barVisible" class="mt-3 text-xs text-on-surface-variant">
                        Ao continuar, você aceita o <button type="button" class="ods-hit text-accent-600 underline" @click="termOpen = true">termo de uso de assinatura eletrônica</button>.
                    </p>
                    <!-- Documentos pedidos: enviados na janela que abre ao assinar (ou já aqui, por quem preferir) -->
                    <div v-if="requests.length" class="mt-3 flex items-start gap-2 border-t border-outline-variant pt-3 text-sm">
                        <FilePlus2 v-if="missingRequests.length" :size="18" class="mt-px shrink-0 text-accent-600" aria-hidden="true" />
                        <CircleCheck v-else :size="18" class="mt-px shrink-0 text-success-600" aria-hidden="true" />
                        <p class="min-w-0">
                            {{ missingRequests.length ? `Antes de ${actionLabel.toLowerCase()}, envie: ${missingRequests.map((q) => q.name).join(', ')}.` : requests.every((q) => q.files.length) ? 'Documentos pedidos enviados.' : 'Você pode enviar documentos opcionais.' }}
                            <UiButton variant="link" :loading="consenting && requestsFromNotice" @click="(requestsFromNotice = !consented), openRequests()">{{ missingRequests.length ? 'Enviar agora' : 'Ver ou trocar' }}</UiButton>
                        </p>
                    </div>
                </section>
            </div>
            <!-- O botão flutuante estendido do M3, embaixo à direita (08/12/2026; antes, uma seta que cobria o texto no celular) -->
            <button v-if="guideVisible" type="button" class="ods-fab" @click="guide">
                <component :is="started && pending[0]?.type === 'signature' ? PenLine : ArrowDown" :size="24" aria-hidden="true" />{{ !started ? 'Iniciar' : pending[0]?.type === 'signature' ? 'Assinar' : 'Próximo' }}
            </button>
            <div v-for="(d, i) in documents" :key="d.id" class="mb-8">
                <!-- Mais de um documento: o nome e a posição de cada um, para quem assina saber onde está. -->
                <div v-if="documents.length > 1" class="mx-auto mb-2 flex items-baseline justify-between gap-3 px-4 text-sm" :style="alignStyle">
                    <p class="min-w-0 truncate font-medium text-on-surface" v-tooltip.truncated="d.name">Documento {{ i + 1 }} de {{ documents.length }} · {{ d.name }}</p>
                    <span class="shrink-0 text-xs text-on-surface-variant tabular-nums">{{ d.pages === 1 ? '1 página' : `${d.pages} páginas` }}</span>
                </div>
                <PdfDocument
                    :ref="(el) => (readers[d.id] = el as Reader | null)"
                    :url="d.url"
                    :scale="zoom"
                    :room="room"
                    :document-id="d.id"
                    @loaded="(sizes) => i === 0 && sizes[0] && (firstSheet = sizes[0].w)"
                    @status="(s) => (reading[d.id] = s)"
                    @refused="router.reload()"
                >
                    <template #overlay="{ page, scale }">
                        <div
                            v-for="f in fields.filter((x) => x.document_id === d.id && x.page === page)"
                            :key="f.id"
                            class="ods-sheet-field"
                            :class="unsaved.has(f.id!) && 'rounded-xs outline-2 outline-danger-600'"
                            :style="fieldStyle(f, scale)"
                            :data-field-id="f.id"
                            @click.self="reach"
                            v-tooltip="unsaved.get(f.id!) || f.tooltip || (f.required ? 'Obrigatório' : 'Opcional')"
                        >
                            <!-- assinatura / iniciais -->
                            <button
                                v-if="f.type === 'signature' || f.type === 'initials'"
                                type="button"
                                class="flex h-full w-full flex-col items-center justify-center rounded-xs text-xs leading-none font-semibold transition"
                                :class="filled(f) ? 'border-l-2 border-primary bg-transparent' : 'bg-primary text-primary-foreground hover:bg-primary/90'"
                                :aria-label="filled(f) ? (f.type === 'signature' ? 'Assinatura aplicada' : 'Rubrica aplicada') + (hasSignature ? (f.type === 'signature' ? '. Trocar a assinatura' : '. Trocar a rubrica') : '') : f.type === 'signature' ? 'Assinar aqui' : 'Rubricar aqui'"
                                @click="clickSignature(f)"
                            >
                                <template v-if="filled(f)">
                                    <img v-if="(f.type === 'signature' ? signaturePreview : initialsPreview)" :src="(f.type === 'signature' ? signaturePreview : initialsPreview)!" alt="Assinatura aplicada" class="max-h-full max-w-full object-contain" />
                                    <span v-else class="font-sig-1 text-lg text-nanquim">{{ f.type === 'signature' ? recipient.name : recipient.initials }}</span>
                                </template>
                                <template v-else><span v-if="roomy(f, scale)">{{ f.type === 'signature' ? 'Assinar' : 'Rubricar' }}</span><PenLine :size="16" /></template>
                            </button>
                            <!-- automáticos -->
                            <div v-else-if="isAuto(f.type)" class="flex h-full w-full items-center bg-surface-container-high/60 px-1 text-on-surface-variant">
                                {{ f.type === 'name' ? recipient.name : f.type === 'email' ? recipient.email : 'Data da assinatura' }}
                            </div>
                            <!-- caixa de seleção -->
                            <label v-else-if="f.type === 'checkbox'" class="flex h-full w-full items-center justify-center rounded-xs border border-primary bg-primary-container/70">
                                <input type="checkbox" class="h-full w-full accent-primary" :disabled="f.read_only" :checked="f.value === '1'" :aria-label="f.label || 'Caixa de seleção'" @change="save(f, ($event.target as HTMLInputElement).checked ? '1' : null)" />
                            </label>
                            <!-- lista -->
                            <UiSelect
                                v-else-if="f.type === 'dropdown'"
                                class="h-full w-full"
                                trigger-class="h-full w-full rounded-xs border border-primary bg-primary-container/70 px-1"
                                :model-value="f.value ?? null"
                                :disabled="f.read_only"
                                :aria-label="f.label || 'Lista'"
                                placeholder="Selecione"
                                :options="(f.options ?? []).map((o) => ({ value: o, label: o }))"
                                @update:model-value="(v) => save(f, v === null ? null : String(v))"
                            />
                            <!-- texto / número / nota / empresa / cargo: defaultValue, porque :value apagaria o texto pela metade a cada vez
                                 que o leitor desenha uma folha -->
                            <textarea
                                v-else-if="f.type === 'note'"
                                class="block h-full w-full resize-none rounded-xs border border-primary bg-primary-container/70 px-1"
                                :defaultValue="f.value ?? ''"
                                :readonly="f.read_only"
                                :maxlength="f.max_length"
                                :placeholder="f.label ?? ''"
                                :aria-label="f.label || 'Nota'"
                                :aria-invalid="unsaved.has(f.id!)"
                                @change="save(f, ($event.target as HTMLTextAreaElement).value || null)"
                            />
                            <input
                                v-else
                                class="block h-full w-full rounded-xs border bg-primary-container/70 px-1"
                                :class="f.required && !filled(f) ? 'border-primary' : 'border-outline'"
                                :defaultValue="f.value ?? ''"
                                :readonly="f.read_only"
                                :maxlength="f.max_length"
                                :inputmode="f.type === 'number' ? 'decimal' : undefined"
                                :placeholder="f.label || (f.type === 'company' ? 'Empresa' : f.type === 'title' ? 'Cargo' : '')"
                                :aria-label="f.label || FIELD_LABELS[f.type] || 'Campo'"
                                :aria-invalid="unsaved.has(f.id!)"
                                @change="save(f, ($event.target as HTMLInputElement).value || null)"
                            />
                        </div>
                    </template>
                </PdfDocument>
            </div>

            <!-- Barra de baixo: no celular, compacta (a frase e o botão na largura toda) para o documento continuar à vista -->
            <div v-if="barVisible" ref="bar" class="fixed inset-x-0 bottom-0 z-20 border-t border-outline-variant bg-surface px-4 pt-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] shadow-lg sm:px-6 sm:py-4">
                <div class="mx-auto flex w-full flex-col gap-3 sm:flex-row sm:items-center sm:justify-between sm:gap-6" :style="alignStyle">
                    <div class="flex items-start gap-3 sm:min-w-0 sm:flex-1 sm:items-center">
                        <UiIconAvatar v-if="method" :icon="AUTH_ICONS[method]" tone="accent" size="lg" class="max-sm:hidden" />
                        <div class="min-w-0">
                            <h2 class="text-xl font-semibold max-sm:hidden">{{ opened === 'failed' ? 'Falta abrir o documento' : readyTitle }}</h2>
                            <p class="text-sm text-on-surface-variant sm:mt-0.5 sm:text-base">{{ opened === 'failed' ? `Parte do documento não apareceu. Selecione Tentar de novo na página para ler tudo antes de ${actionLabel.toLowerCase()}.` : stepsText }}</p>
                            <p v-if="!consented" class="mt-1 text-xs text-on-surface-variant">
                                Ao selecionar {{ actionLabel }}, você aceita o <button type="button" class="ods-hit text-accent-600 underline" @click="termOpen = true">termo de uso</button>.
                            </p>
                            <p v-if="taxIdNow?.value" class="mt-1 text-sm text-on-surface-variant">
                                {{ taxIdLabel }} <b class="font-medium text-on-surface tabular-nums">{{ taxIdNow.value }}</b> ·
                                <UiButton variant="link" :aria-label="`Alterar o ${taxIdLabel}`" @click="changeTaxId">Alterar</UiButton>
                            </p>
                        </div>
                    </div>
                    <UiButton variant="primary" size="lg" class="w-full shrink-0 sm:w-auto sm:min-w-40" :loading="signBusy" @click="sign">{{ actionLabel }}</UiButton>
                </div>
            </div>
        </main>

        <footer class="flex min-h-12 flex-wrap items-center gap-x-4 gap-y-1 border-t border-outline-variant px-4 py-3 text-xs text-on-surface-variant sm:px-6">
            <a v-if="siteUrl" :href="siteUrl" target="_blank" rel="noopener" class="ods-hit hover:underline">Tecnologia {{ appName }}<span class="sr-only"> (abre em outra aba)</span></a><span v-else>Tecnologia {{ appName }}</span><a :href="route('verify.show')" class="ods-hit hover:underline">Verificar documento</a><a v-if="legal?.privacy_url" :href="legal.privacy_url" target="_blank" rel="noopener" class="ods-hit hover:underline">Privacidade<span class="sr-only"> (abre em outra aba)</span></a><span class="w-full sm:ml-auto sm:w-auto">Assinatura eletrônica · Lei 14.063/2020</span>
        </footer>

        <!-- Consentimento -->
        <UiModal v-model:open="termOpen" title="Termo de uso de assinatura eletrônica" size="md">
            <p class="text-sm">{{ envelope.sender.name }} enviou <b class="font-semibold">{{ envelope.subject }}</b> para você.</p>
            <!-- O termo rola dentro do quadro (a caixa de concordar fica sempre à vista); o esmaecido embaixo mostra que há mais -->
            <div class="mt-4 max-h-56 overflow-y-auto rounded-md border border-outline-variant bg-surface px-4 pt-4 text-sm text-on-surface-variant" tabindex="0" role="region" aria-label="Termo de uso de assinatura eletrônica">
                <p class="mb-2 font-semibold text-on-surface">Termo de uso de assinatura eletrônica</p>
                <p>Ao continuar, você concorda em receber e assinar este documento em formato eletrônico e admite como válida a assinatura eletrônica feita nesta plataforma, como meio de comprovar a autoria e a integridade do documento (art. 10, § 2º, da MP nº 2.200-2/2001).</p>
                <p class="mt-2">Registraremos seu e-mail ou celular, endereço IP, navegador, data e hora de cada ação e o resumo criptográfico (SHA-256) do documento, que constarão na trilha de assinaturas e no comprovante de conclusão.</p>
                <p v-if="has('link')" class="mt-2">Este link é pessoal: o acesso por ele e a sua confirmação na tela registram a assinatura, que será incluída na trilha de assinaturas anexada ao fim do documento.</p>
                <p v-if="has('signature')" class="mt-2">Você vai desenhar sua assinatura na tela; ela será incluída na trilha de assinaturas anexada ao fim do documento.</p>
                <p v-if="usesToken" class="mt-2">Para confirmar a assinatura, enviaremos um código de 6 dígitos {{ tokenVia }} para {{ auth?.token?.masked }}.</p>
                <p v-if="has('document')" class="mt-2">Para confirmar a assinatura, você vai fotografar a frente e o verso de um documento pessoal com foto pela câmera deste aparelho. As fotos ficam guardadas com segurança e são anexadas à trilha de assinaturas do documento assinado, que as partes recebem.</p>
                <p v-if="has('selfie')" class="mt-2">Para confirmar a assinatura, você vai tirar uma selfie segurando um documento pessoal com foto, pela câmera da frente deste aparelho. A foto fica guardada com segurança e é anexada à trilha de assinaturas do documento assinado, que as partes recebem.</p>
                <p v-if="taxId" class="mt-2">Antes de assinar, você vai digitar o seu CPF{{ signAs?.witness ? '' : ' (ou o CNPJ, se assinar por uma empresa)' }}, que constará na trilha de assinaturas.</p>
                <p v-if="consentExtras" class="mt-2">{{ consentExtras }}</p>
                <p class="mt-2">Você pode {{ signAs ? 'recusar a assinatura a qualquer momento pelo menu "Outras ações" e ' : '' }}solicitar uma cópia em papel ao remetente.</p>
                <p v-if="legal?.terms_url || legal?.privacy_url" class="mt-2">
                    {{ envelope.sender.name }} é responsável pelo documento e pelos dados pedidos nele; o {{ appName }} trata esses dados em nome do remetente, só para viabilizar a assinatura. Saiba mais
                    <template v-if="legal.terms_url">nos <a :href="legal.terms_url" target="_blank" rel="noopener" class="text-accent-600 underline">Termos de uso<span class="sr-only"> (abre em outra aba)</span></a></template><template v-if="legal.terms_url && legal.privacy_url"> e </template><template v-if="legal.privacy_url">na <a :href="legal.privacy_url" target="_blank" rel="noopener" class="text-accent-600 underline">Política de privacidade<span class="sr-only"> (abre em outra aba)</span></a></template>.
                </p>
                <div class="pointer-events-none sticky bottom-0 -mx-4 h-8 bg-gradient-to-t from-surface to-transparent" aria-hidden="true" />
            </div>
            <p class="mt-4 text-xs text-on-surface-variant">O termo vale quando você seleciona {{ actionLabel }} (ou envia os documentos pedidos), e o aceite fica registrado na trilha de assinaturas.</p>
            <template #footer><UiButton variant="primary" @click="termOpen = false">Fechar</UiButton></template>
        </UiModal>

        <!-- Adotar assinatura (aberta pelo Assinar: o botão já conclui a assinatura, com a rubrica junto quando pedida) -->
        <UiModal v-model:open="adoptOpen" :title="has('signature') ? 'Assinatura na tela' : 'Adotar sua assinatura'" size="lg" @update:open="(v) => !v && (finishAfterAdopt = false)">
            <SignatureAdopt ref="adopter" :name="(method !== 'signature' && savedSignature?.full_name) || recipient.name" :initials="(method !== 'signature' && savedSignature?.initials) || recipient.initials" :preferred="savedSignature" :modes="method === 'signature' ? ['draw'] : undefined" :saved="method === 'signature' ? savedDrawing : null" :with-initials="hasInitialsField" />
            <InitialsNote v-if="finishAfterAdopt && initialsPending && initials" class="mt-4" :text="initials.text" :fit="initials.fit" :pages="initials.pages" :date="initials.date" />
            <p class="mt-4 text-xs text-on-surface-variant">Ao selecionar {{ adoptButton }}, {{ adoptTerms }}</p>
            <template #footer>
                <UiButton variant="ghost" @click="adoptOpen = false">Cancelar</UiButton>
                <UiButton variant="primary" :loading="adopting || finishing" @click="adopt">{{ adoptButton }}</UiButton>
            </template>
        </UiModal>

        <!-- Link pessoal: confirmação da assinatura -->
        <UiModal v-model:open="linkConfirmOpen" :title="linkConfirmTitle" size="sm">
            <p class="text-sm">
                Ao confirmar, você {{ confirmVerb }} <b class="font-semibold">{{ envelope.subject }}</b> eletronicamente{{ signAs?.kind === 'sign' && signAs.label ? ` como ${signAs.label.toLowerCase()}` : '' }}, em nome de {{ recipient.name }}. O registro vai para a
                trilha de assinaturas, no fim do documento.
            </p>
            <InitialsNote v-if="initialsPending && initials" class="mt-4" :text="initials.text" :fit="initials.fit" :pages="initials.pages" :date="initials.date" />
            <template #footer>
                <UiButton variant="ghost" @click="linkConfirmOpen = false">Cancelar</UiButton>
                <UiButton variant="primary" :loading="finishing" @click="submitFinish()">{{ confirmLabel }}</UiButton>
            </template>
        </UiModal>

        <!-- Código por e-mail, SMS ou WhatsApp, pedido na hora de assinar -->
        <UiModal v-model:open="tokenOpen" :title="`${actionLabel} com código ${tokenVia}`" size="sm">
            <p class="text-sm text-on-surface-variant">
                <template v-if="tokenSent">Enviamos um código de 6 dígitos {{ tokenVia }} para <b class="text-on-surface tabular-nums">{{ auth?.token?.masked }}</b>. Digite-o para confirmar.</template>
                <template v-else>Vamos enviar um código de 6 dígitos {{ tokenVia }} para <b class="text-on-surface tabular-nums">{{ auth?.token?.masked }}</b>.</template>
            </p>
            <form class="mt-4" @submit.prevent="tokenCode.length === 6 && submitFinish(tokenCode)">
                <UiCodeInput id="sign-token" v-model="tokenCode" autofocus :error="tokenError" :help="tokenHelp" />
                <UiResendButton class="mt-1" :wait="tokenWait" :sending="tokenSending" :sent="tokenSent" @resend="sendToken" />
            </form>
            <InitialsNote v-if="initialsPending && initials" class="mt-4" :text="initials.text" :fit="initials.fit" :pages="initials.pages" :date="initials.date" />
            <p class="mt-4 border-t border-outline-variant pt-3 text-xs break-words text-on-surface-variant">Não reconhece {{ tokenMethod === 'email' ? 'este e-mail' : 'este número' }}? Fale com {{ envelope.sender.name }} ({{ envelope.sender.email }}).</p>
            <template #footer>
                <UiButton variant="ghost" @click="tokenOpen = false">Cancelar</UiButton>
                <UiTooltip :text="codeHint(tokenCode)">
                    <UiButton variant="primary" class="max-sm:w-full" :disabled="tokenCode.length !== 6" :loading="finishing" @click="submitFinish(tokenCode)">{{ confirmLabel }}</UiButton>
                </UiTooltip>
            </template>
        </UiModal>

        <!-- Documento pessoal: câmera do navegador, frente e verso -->
        <IdDocumentCapture
            v-if="captureOpen && auth?.document"
            :token="token"
            :sender="envelope.sender"
            :types="auth.document.types"
            :front="auth.document.front"
            :back="auth.document.back"
            :handoff-url="auth.document.handoff_url"
            :confirm-label="finalStep === 'document' ? captureConfirm : 'Continuar'"
            :initials="initialsPending && finalStep === 'document' ? initials : null"
            @close="onCaptureClose"
            @done="onDocDone"
        />

        <!-- Selfie com documento: câmera frontal, rosto na moldura oval e documento ao lado -->
        <SelfieCapture
            v-if="selfieOpen && auth?.selfie"
            :token="token"
            :sender="envelope.sender"
            :types="auth.selfie.types"
            :photo="auth.selfie.photo"
            :handoff-url="auth.selfie.handoff_url"
            :confirm-label="finalStep === 'selfie' ? captureConfirm : 'Continuar'"
            :initials="initialsPending && finalStep === 'selfie' ? initials : null"
            @close="onCaptureClose"
            @done="onSelfieDone"
        />

        <!-- Documentos pedidos pelo remetente: enviados antes de assinar; aberta pelo botão de assinar, segue para a assinatura -->
        <UiModal v-if="requests.length" v-model:open="requestsOpen" :title="requests.length === 1 ? 'Envie o documento pedido' : 'Envie os documentos pedidos'" size="md" @update:open="(v) => !v && (continueAfterRequests = false)">
            <p class="mb-4 text-sm text-on-surface-variant">{{ envelope.sender.name }} pediu {{ requests.length === 1 ? 'este documento' : 'estes documentos' }}. Envie em PDF, JPG ou PNG, até 10 MB por arquivo; só o remetente e os administradores da conta dele abrem os arquivos.</p>
            <SignerRequests v-model="requests" v-model:busy="requestsBusy" :token="token" />
            <template #footer>
                <UiButton variant="ghost" @click="requestsOpen = false">{{ continueAfterRequests ? 'Cancelar' : 'Fechar' }}</UiButton>
                <UiTooltip v-if="continueAfterRequests" :text="requestsBusy ? 'Espere o envio do arquivo terminar.' : missingRequests.length ? `Envie ${missingRequests.map((q) => q.name).join(', ')} para continuar.` : null">
                    <UiButton variant="primary" class="max-sm:w-full" :disabled="!!missingRequests.length || requestsBusy" @click="requestsDone">Continuar</UiButton>
                </UiTooltip>
            </template>
        </UiModal>

        <!-- CPF ou CNPJ antes de assinar (quando o remetente pediu) -->
        <TaxIdDialog v-if="taxId" v-model:open="taxIdOpen" :token="token" :sender="envelope.sender.name" :witness="signAs?.witness" @saved="onTaxIdSaved" @update:open="(v) => !v && (continueAfterTaxId = false)" />

        <!-- Recusar -->
        <UiModal v-model:open="declineOpen" title="Recusar assinatura" size="md">
            <p class="text-sm text-on-surface-variant">O remetente e os demais destinatários serão avisados e o documento não poderá mais ser assinado.</p>
            <div class="mt-4"><UiTextarea id="decline-reason" v-model="declineForm.reason" label="Motivo" required maxlength="500" :rows="3" :error="declineForm.errors.reason" help="O remetente recebe o motivo junto com o aviso da recusa." /></div>
            <template #footer>
                <UiButton variant="ghost" @click="declineOpen = false">Cancelar</UiButton>
                <UiTooltip :text="declineForm.reason.trim() ? null : 'Escreva o motivo para recusar.'">
                    <UiButton variant="danger" class="max-sm:w-full" :loading="declineForm.processing" :disabled="!declineForm.reason.trim()" @click="decline">Recusar</UiButton>
                </UiTooltip>
            </template>
        </UiModal>
        <div v-if="finishing || unknown" class="fixed inset-0 z-50 flex flex-col items-center justify-center gap-4 bg-surface/80 p-6 text-center" role="status">
            <UiSpinner size="lg" decorative />
            <p class="font-medium text-on-surface">{{ unknown ? `A conexão caiu. Conferindo se a sua ${unknown} foi registrada…` : 'Finalizando a sua assinatura…' }}</p>
        </div>
        <UiToaster />
    </div>
</template>
