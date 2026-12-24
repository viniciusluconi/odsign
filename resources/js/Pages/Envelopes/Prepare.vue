<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, shallowRef } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import { WhatsApp as WhatsAppIcon, UploadFilled, FileText, Trash2, ArrowUp, ArrowDown, UserPlus, X, Mail, MessageSquareText, SendFilled, Contact, FilePlus2, Plus, Lock, Clock, Sparkles, ChevronDown } from '@/icons';
import { AUTH_ICONS } from '@/lib/authMethodIcons';
import FocusLayout from '@/Layouts/FocusLayout.vue';
import AiOfferDialog from '@/Components/AiOfferDialog.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiTextarea from '@/Components/ui/UiTextarea.vue';
import UiSelect from '@/Components/ui/UiSelect.vue';
import UiInfoTip from '@/Components/ui/UiInfoTip.vue';
import AuthMethodList from '@/Components/AuthMethodList.vue';
import UiCollapse from '@/Components/ui/UiCollapse.vue';
import UiCollapseHeading from '@/Components/ui/UiCollapseHeading.vue';
import UiChip from '@/Components/ui/UiChip.vue';
import PlanLock from '@/Components/Plans/PlanLock.vue';
import UiCheckbox from '@/Components/ui/UiCheckbox.vue';
import UiSwitch from '@/Components/ui/UiSwitch.vue';
import UiModal from '@/Components/ui/UiModal.vue';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiSpinner from '@/Components/ui/UiSpinner.vue';
import UiProgress from '@/Components/ui/UiProgress.vue';
import UiAutocomplete, { type Suggestion } from '@/Components/ui/UiAutocomplete.vue';
import UiPhoneInput from '@/Components/ui/UiPhoneInput.vue';
import UiTooltip from '@/Components/ui/UiTooltip.vue';
import { formatPhone, normalizePhone, phoneError, phoneFieldValue } from '@/lib/phone';
import { http, httpProblem } from '@/lib/http';
import { scrollToElement } from '@/lib/scroll';
import { toast } from '@/lib/toast';
import { bytes, pageList } from '@/lib/format';
import { envelopeFileAccept } from '@/lib/envelopeFiles';
import { sessionExpired, useDraftSave } from '@/composables/useDraftSave';
import { useFeature } from '@/composables/useFeature';
import { useConfirm } from '@/composables/useConfirm';
import ConfirmDialog from '@/Components/ConfirmDialog.vue';
import { confirmDeleteEnvelope } from '@/Components/EnvelopeActions';
import type { AuthMethod, DocumentInfo, EnvelopeInfo, RecipientType } from '@/types';

const props = defineProps<{
    envelope: EnvelopeInfo;
    accessCodeEnabled: boolean;
    /** Formas de autenticação: link pessoal e assinatura na tela sempre; token por SMS/WhatsApp e documento pessoal quando prontos. */
    authMethods: Record<AuthMethod, { label: string; available: boolean; reason: string | null }>;
    /** WhatsApp da plataforma: o que está pronto (convite, lembrete, código) e a cota do plano da conta. */
    whatsapp?: { available: boolean; invite: boolean; reminder: boolean; code: boolean; limit: number | null; used: number; remaining: number | null };
    /** SMS da plataforma (SMS Mais): o mesmo, com a cota de SMS do plano. */
    sms?: { available: boolean; invite: boolean; reminder: boolean; code: boolean; limit: number | null; used: number; remaining: number | null };
    remindersEnabled: boolean;
    /** Teto de lembretes automáticos de cada vez na ordem. */
    reminderMax: number;
    docxEnabled: boolean;
    /** Letras que a fonte do documento assinado desenha (interior de uma classe de expressão regular). */
    pdfLetters: string;
    categories: string[];
    /** Papéis de quem assina ("assinar como"): qualificações (kind sign) e ações (aprovar, homologar, acusar recebimento). */
    signAsOptions: { value: string; label: string; kind: 'sign' | 'approve' | 'ratify' | 'receipt' }[];
    /** Documentos pedidos a quem assina (funcionalidade do plano) e as sugestões de nomes. */
    attachmentsEnabled: boolean;
    attachmentSuggestions: string[];
    /** Correção com assinaturas: os documentos não mudam. */
    documentsLocked: boolean;
    /** Envelopes que ainda dá para enviar neste mês (null = sem limite, modelo ou correção). */
    remaining?: number | null;
    /**
     * Preencher com IA (null no modelo e na correção): se aparece, se dá para ler agora (o motivo quando não dá), as leituras
     * que restam no mês e a pergunta sem resposta, a leitura em curso ou a última.
     */
    ai?: { shown: boolean; available: boolean; reason: string | null; remaining: number | null; extraction: AiExtraction | null } | null;
    /** Rascunho guardado sozinho (null no modelo e na correção de um envelope enviado). */
    draft?: { version: string; opened: string } | null;
}>();

/** Pessoa sugerida pela IA (RecipientExtractor::normalize): os dados lidos e conferidos, o motivo e o trecho. */
interface AiSuggestion {
    name: string | null;
    tax_id: string | null;
    tax_id_formatted: string | null;
    email: string | null;
    phone: string | null;
    roles: string[];
    role_label: string | null;
    represents: string | null;
    reason: string;
    page: number | null;
    excerpt: string | null;
    /** Campos preenchidos pela IA (destacados), os que vieram da agenda e os que pedem conferência. */
    ai: string[];
    contact: string[];
    check: string[];
    contact_id: number | null;
    contact_name: string | null;
    contact_email: string | null;
    contact_phone: string | null;
}
interface AiExtraction {
    status: 'offered' | 'reading' | 'done' | 'failed';
    document_type: string | null;
    recipients: AiSuggestion[];
    /** Pessoas que assinam e não couberam na resposta. */
    omitted: number;
    mentioned: { name: string; reason: string }[];
    error: string | null;
}

const page = usePage();
const { has, locked } = useFeature();
const admin = computed(() => page.props.auth.user?.role === 'admin');
/** Aviso do limite do mês só quando faltam poucos envelopes (ou nenhum). */
const quota = computed(() => (props.remaining === null || props.remaining === undefined || props.remaining > 3 ? null : props.remaining));
const isTemplate = props.envelope.is_template;
/** Envelope do Aceite via WhatsApp (item do menu lateral, 12/12/2026): cada pessoa começa nele e vale um documento só. */
const waMode = !isTemplate && props.envelope.sign_mode === 'whatsapp';
const documents = ref<DocumentInfo[]>([...props.envelope.documents]);
const uploading = ref(false);
const dragOver = ref(false);
const sections = reactive({ docs: true, recipients: true, message: true });
const advanced = ref(false);
/** Os erros gerais, pelo nome do campo, e os de cada pessoa, pela chave dela ("n3:email"): a posição na lista muda. */
const errors = ref<Record<string, string>>({});
const errorOf = (r: RecipientForm, ...fields: string[]) => fields.map((f) => errors.value[`${r.key}:${f}`]).find(Boolean);
const saving = ref(false);

interface RecipientForm {
    id?: number;
    key: string;
    type: RecipientType;
    name: string;
    email: string;
    role_name: string;
    routing_order: number;
    access_code: string | null;
    has_access_code: boolean;
    /** Forma de envio: e-mail, WhatsApp ou SMS (os dois últimos só com o celular; convite, lembretes e avisos por ele). */
    channel: 'email' | 'whatsapp' | 'sms';
    /** Celular: forma de envio WhatsApp/SMS ou token de assinatura por SMS/WhatsApp (o mesmo número para os dois). */
    phone: string;
    /** Forma de autenticação de quem assina; a assinatura vai para a trilha de assinaturas (sem campos). */
    /** Formas de autenticação, na ordem das etapas (várias desde 28/11/2026). */
    auth_methods: AuthMethod[];
    /** Pedir o CPF ou CNPJ antes de assinar (marcado por padrão). */
    require_tax_id: boolean;
    /** Apagar o código já salvo (o campo vazio mantém o atual). */
    clearCode: boolean;
    locked: boolean;
    /** Contato da agenda escolhido nas sugestões (ou ligado num envio): o CPF ou CNPJ digitado ao assinar vai para ele. */
    contact_id: number | null;
    /** Nome, e-mail e celular do contato ligado: trocar o nome, ou digitar outro e-mail ou celular, desfaz a ligação. */
    contact_name: string;
    contact_email: string;
    contact_phone: string;
    /** "Adicionar aos contatos" (marcado por padrão): no envio, quem ainda não está na agenda entra nela. */
    save_contact: boolean;
    /** Papéis na assinatura ("assinar como"); vazio = "Assinar". "other" usa o texto de sign_as_label. */
    sign_as: string[];
    sign_as_label: string;
    /** Rubricar todas as páginas (um clique antes de assinar; o primeiro nome sai na margem lateral de cada página). */
    initials: boolean;
    /** Documentos pedidos a quem assina, enviados antes de assinar. */
    attachment_requests: AttachmentRequest[];
    /** Sugerido pela IA: o motivo, o trecho, o CPF lido e os valores que ela preencheu (o destaque some quando a pessoa muda o campo). */
    ai?: { reason: string; excerpt: string | null; page: number | null; taxId: string | null; represents: string | null; fields: string[]; check: string[]; values: { name: string; email: string; phone: string; roles: string }; open: boolean };
}
interface AttachmentRequest {
    id?: string;
    name: string;
    help: string;
    required: boolean;
}
let seq = 0;
/**
 * Forma de envio de quem entra agora (08/12/2026): WhatsApp, quando o convite por ele está pronto, incluído no plano e
 * com cota no mês; senão, e-mail. No modelo, sempre e-mail (o contato só vem no envio).
 */
const defaultChannel: 'email' | 'whatsapp' = !isTemplate && props.whatsapp?.available && props.whatsapp.invite && props.whatsapp.remaining !== 0 ? 'whatsapp' : 'email';
/** Forma de envio de um destinatário salvo: sem e-mail nem celular ainda (função de um modelo, rascunho), a padrão. */
function savedChannel(r: EnvelopeInfo['recipients'][number]) {
    const emailToken = r.auth_method === 'email' || !!r.auth_methods?.includes('email');
    if (!r.email && !r.phone && !r.phone_draft) return emailToken ? ('email' as const) : defaultChannel;
    return r.channel ?? (r.email ? ('email' as const) : ('whatsapp' as const));
}
/**
 * Autenticação de quem entra agora: o link pessoal (08/12/2026); no envelope do Aceite via WhatsApp (12/12/2026), a
 * assinatura pelo WhatsApp, que nele é a única forma (com o documento pessoal opcional).
 */
const startAuth = (): AuthMethod[] => (waMode ? ['whatsapp_sign'] : ['link']);
/** Forma de envio de quem entra agora: no envelope do Aceite via WhatsApp, sempre o WhatsApp. */
const startChannel = (): RecipientForm['channel'] => (waMode ? 'whatsapp' : defaultChannel);
/** Quem entra agora: forma de envio padrão e autenticação pelo link pessoal (08/12/2026). */
const blank = (order: number): RecipientForm => ({ key: `n${++seq}`, type: 'signer', name: '', email: '', role_name: '', routing_order: order, access_code: null, has_access_code: false, channel: startChannel(), phone: '', auth_methods: startAuth(), require_tax_id: true, clearCode: false, locked: false, contact_id: null, contact_name: '', contact_email: '', contact_phone: '', save_contact: true, sign_as: [], sign_as_label: '', initials: false, attachment_requests: [] });
const form = reactive({
    template_name: props.envelope.template_name ?? '',
    template_description: props.envelope.template_description ?? '',
    subject: props.envelope.subject ?? '',
    message: props.envelope.message ?? '',
    category: props.envelope.category,
    signing_order_enabled: props.envelope.signing_order_enabled,
    reminder_enabled: props.envelope.reminder_enabled,
    reminder_delay_days: props.envelope.reminder_delay_days,
    reminder_frequency_days: props.envelope.reminder_frequency_days,
    expire_enabled: props.envelope.expire_enabled,
    expire_after_days: props.envelope.expire_after_days,
    expire_warn_days: props.envelope.expire_warn_days,
    allow_reassign: props.envelope.allow_reassign,
    recipients: (props.envelope.recipients.length
        ? props.envelope.recipients.map((r): RecipientForm => ({
              id: r.id, key: `r${r.id}`, type: r.type, name: r.name ?? '', email: r.email ?? '', role_name: r.role_name ?? '', routing_order: r.routing_order,
              access_code: null, has_access_code: r.has_access_code,
              channel: savedChannel(r), phone: phoneFieldValue(r.phone) || (r.phone_draft ?? ''),
              // Sem forma gravada (rascunho ou modelo anterior à opção): o código pelo celular para abrir vira o token na assinatura.
              auth_methods: r.auth_methods?.length ? [...r.auth_methods] : [r.auth_method ?? (r.whatsapp_auth ? 'whatsapp' : r.sms_auth ? 'sms' : 'signature')],
              // Sem a opção gravada (rascunho ou modelo anterior a ela): marcada, como para quem entra agora.
              require_tax_id: r.require_tax_id ?? true,
              clearCode: false,
              locked: ['signed', 'completed', 'declined'].includes(r.status),
              // Agenda de contatos: o contato ligado e a opção de adicionar (sem decisão gravada, marcada).
              contact_id: r.contact_id ?? null, contact_name: r.contact_name ?? '', contact_email: r.contact_email ?? '', contact_phone: r.contact_phone ?? '', save_contact: r.save_contact ?? true,
              sign_as: [...(r.sign_as ?? [])], sign_as_label: r.sign_as_label ?? '', initials: !!r.initials,
              attachment_requests: (r.attachment_requests ?? []).map((a) => ({ id: a.id, name: a.name, help: a.help ?? '', required: a.required })),
          }))
        : [blank(1)]) as RecipientForm[],
});

/** A lista antes de "Sou o único signatário": desmarcar a devolve como estava. */
const listBefore = shallowRef<{ recipients: RecipientForm[]; order: boolean } | null>(null);
const onlySigner = computed({
    get: () => form.recipients.length === 1 && form.recipients[0].email === page.props.auth.user?.email,
    set: (v: boolean) => {
        if (v) {
            const u = page.props.auth.user!;
            listBefore.value = { recipients: form.recipients, order: form.signing_order_enabled };
            // A própria pessoa que envia não entra nos contatos.
            form.recipients = [{ ...blank(1), name: u.name, email: u.email, channel: 'email', save_contact: false }];
            form.signing_order_enabled = false;
        } else if (listBefore.value) {
            form.recipients = listBefore.value.recipients;
            form.signing_order_enabled = listBefore.value.order;
            listBefore.value = null;
        } else addRecipient();
    },
});

/** O envelope vai até 50 pessoas (o limite do servidor). */
const MAX_RECIPIENTS = 50;
const full = computed(() => form.recipients.length >= MAX_RECIPIENTS);
function sortRecipients() {
    form.recipients.sort((a, b) => a.routing_order - b.routing_order);
}
/** Marcar a ordem numera a lista como ela está, depois de quem já assinou; os números já postos ficam, também ao desmarcar. */
function setOrder(on?: boolean) {
    const pending = form.recipients.filter((r) => !r.locked);
    if (!on || new Set(pending.map((r) => r.routing_order)).size > 1) return;
    pending.forEach((r, i) => (r.routing_order = i + 1 + (keptSignatures.value.length ? orderFloor.value : 0)));
}
/** O número de quem entra agora: o último da fila, quando a lista tem ordem. */
function nextNumber() {
    const numbers = form.recipients.map((r) => r.routing_order);
    return form.signing_order_enabled || new Set(numbers).size > 1 ? Math.min(MAX_RECIPIENTS, Math.max(0, ...numbers) + 1) : 1;
}
function addRecipient() {
    if (!full.value) form.recipients.push(blank(nextNumber()));
}
/** Incluir-me: você entra entre os destinatários com os seus dados (no cartão vazio, se houver); nunca vai para os contatos. */
const meIncluded = computed(() => form.recipients.some((r) => isSelf(r)));
function addMe() {
    const u = page.props.auth.user;
    if (!u || meIncluded.value) return;
    const empty = form.recipients.find((r) => !r.locked && !r.name.trim() && !r.email.trim() && !r.phone.trim());
    if (!empty && full.value) return;
    const target = empty ?? blank(nextNumber());
    Object.assign(target, { name: u.name, email: u.email, channel: 'email', save_contact: false, contact_id: null });
    if (!empty) form.recipients.push(target);
}
/** Coluna do código: com a funcionalidade, ou para remover um código já existente (vindo de modelo/cópia ou de outro plano). */
const showCode = (r: RecipientForm) => props.accessCodeEnabled || r.has_access_code;
function removeRecipient(i: number) {
    form.recipients.splice(i, 1);
}
/** A agenda é da conta: sem conta (Superadmin da plataforma) não há sugestões nem "Adicionar aos contatos". */
const hasBook = computed(() => has('contacts') && !!page.props.auth.user?.account);
async function fetchContacts(q: string): Promise<Suggestion[]> {
    if (!hasBook.value) return [];
    return http<Suggestion[]>(route('contacts.search', { q }));
}
// ---------------------------------------------------------------- agenda de contatos
/** "Adicionar aos contatos" e "Já está nos contatos": só no envelope (o modelo define funções) e com a funcionalidade. */
const contactsOn = computed(() => !isTemplate && hasBook.value);
/** Nome para comparar com o do contato: sem acentos, sem diferença de maiúsculas e com um espaço entre as palavras. */
const nameKey = (v: string) => v.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/\s+/g, ' ').trim();
const differs = (mine: string, theirs: string) => !!mine && !!theirs && mine !== theirs;
/** E-mail e celular que vão no envio (o celular só com WhatsApp, SMS ou token pelo celular), para comparar com os do contato. */
const sentEmail = (r: RecipientForm) => (r.channel === 'email' ? r.email.trim().toLowerCase() : '');
const sentPhone = (r: RecipientForm) => (r.channel !== 'email' || needsAuthPhone(r) ? (normalizePhone(r.phone) ?? '') : '');
/**
 * Ligado a um contato da agenda (escolhido nas sugestões ou o de mesmo nome): vale enquanto o nome é o mesmo e nenhum
 * e-mail ou celular digitado é diferente do dele, a mesma regra do envio. Fora disso, a pessoa é outra.
 */
const linked = (r: RecipientForm) =>
    !!r.contact_id && nameKey(r.name) === nameKey(r.contact_name) && !differs(sentEmail(r), r.contact_email) && !differs(sentPhone(r), r.contact_phone);
function linkContact(r: RecipientForm, s: Suggestion) {
    r.contact_id = s.contact_id ?? null;
    r.contact_name = s.contact_id ? s.name : '';
    r.contact_email = (s.email ?? '').toLowerCase();
    r.contact_phone = s.phone ?? '';
}
/** A própria pessoa que envia (como em "Sou o único signatário"): o servidor nunca a cadastra nos contatos. */
const isSelf = (r: RecipientForm) => !!r.email.trim() && r.email.trim().toLowerCase() === (page.props.auth.user?.email ?? '').toLowerCase();
/**
 * Sugestão escolhida (contato da agenda ou envio recente): a pessoa toda é trocada (nome, e-mail e celular). Com
 * celular, o convite vai pelo WhatsApp ou SMS já escolhido ou, vindo do e-mail, pela forma padrão (WhatsApp, quando
 * disponível); sem celular, ou com o código por e-mail marcado, pelo e-mail; só com celular e sem o WhatsApp, por SMS,
 * se disponível. O contato só com o nome não muda a forma de envio.
 */
function pickContact(r: RecipientForm, s: Suggestion) {
    r.name = s.name;
    r.email = s.email ?? '';
    r.phone = phoneFieldValue(s.phone);
    linkContact(r, s);
    if (!s.email && !s.phone) return;
    const keepEmail = !!s.email && ((defaultChannel === 'email' && r.channel === 'email') || hasAuth(r, 'email'));
    const chosen = r.channel !== 'email' ? r.channel : channelOptions(r).find((o) => o.value !== 'email')?.value;
    const byPhone = s.phone && !keepEmail ? chosen : undefined;
    setChannel(r, byPhone ?? 'email');
}
/**
 * Nome digitado sem escolher a sugestão: ao sair do campo, se é exatamente o nome de um só contato da agenda, sem e-mail
 * ou celular diferente do que já foi digitado, o destinatário passa a usar esse contato e ganha o e-mail e o celular
 * que faltavam (o envio também faria essa ligação, sem duplicar).
 */
async function autoLink(r: RecipientForm) {
    const typed = r.name;
    if (!contactsOn.value || r.locked || linked(r) || nameKey(typed).length < 2) return;
    let found: Suggestion[];
    try {
        found = await fetchContacts(typed.trim());
    } catch {
        return;
    }
    if (r.name !== typed || linked(r)) return;
    const same = found.filter(
        (s) => s.contact_id && nameKey(s.name) === nameKey(typed) && !differs(sentEmail(r), (s.email ?? '').toLowerCase()) && !differs(sentPhone(r), s.phone ?? ''),
    );
    if (same.length !== 1) return;
    const s = same[0];
    linkContact(r, s);
    if (!r.email.trim() && s.email) r.email = s.email;
    if (!r.phone.trim() && s.phone) r.phone = phoneFieldValue(s.phone);
    // Contato só com celular e nada digitado no e-mail: o convite vai pelo celular, quando disponível.
    if (r.channel === 'email' && !r.email.trim() && s.phone) {
        const byPhone = channelOptions(r).find((o) => o.value !== 'email')?.value;
        if (byPhone) setChannel(r, byPhone);
    } else if (r.channel !== 'email' && !r.phone.trim() && s.email) {
        // O contrário: contato só com e-mail e nenhum celular digitado, o convite vai pelo e-mail.
        setChannel(r, 'email');
    }
}

// ---------------------------------------------------------------- Preencher com IA
/**
 * Preencher com IA (11/12/2026, docs/modulos/envelopes-send.md): a cada documento adicionado, uma janela pergunta se a IA pode ler e
 * preencher quem assina (24/12/2026, no lugar do botão da página). A IA lê o documento e sugere só quem assina. Enquanto lê, o
 * cartão de destinatários mostra as etapas e os esqueletos; o resto da tela segue usável. Ao terminar, as pessoas entram
 * uma a uma, com os campos preenchidos pela IA destacados, e nada sai sem a pessoa conferir e enviar. Falhou ou demorou
 * demais, a tela segue como o envio manual. A forma de envio sai das regras de sempre (pickContact).
 */
const aiStatus = ref<'idle' | 'reading' | 'done' | 'failed'>('idle');
const aiError = ref<string | null>(null);
const aiDocumentType = ref<string | null>(null);
/** Quem assina o documento e ficou fora da lista cheia. */
const aiOmitted = ref(0);
const aiMentioned = ref<{ name: string; reason: string }[]>([]);
const aiMentionedOpen = ref(false);
const aiStarting = ref(false);
/** A pergunta aberta, e a que espera a leitura em curso terminar (documento adicionado enquanto a IA lia). */
const aiAsk = ref(false);
const aiAskNext = ref(false);
const aiApplying = ref(false);
const aiBusy = computed(() => aiStatus.value === 'reading' || aiApplying.value);
const AI_STEPS = ['Abrindo o documento', 'Entendendo o tipo de documento', 'Encontrando quem assina', 'Preenchendo nome, CPF e contato', 'Escolhendo a forma de envio'];
const aiStep = ref(0);
/** Quanto a tela espera a IA antes de cair no manual (o servidor desiste em 60 s). */
const AI_TIMEOUT_MS = 75_000;
let aiPoll: ReturnType<typeof setInterval> | null = null;
let aiSteps: ReturnType<typeof setInterval> | null = null;
let aiStartedAt = 0;
function stopAiTimers() {
    if (aiPoll) clearInterval(aiPoll);
    if (aiSteps) clearInterval(aiSteps);
    aiPoll = aiSteps = null;
}
onBeforeUnmount(stopAiTimers);
/** Entrou um documento: pergunta agora ou, com a IA lendo ou preenchendo, assim que ela terminar. */
function askAi() {
    if (aiBusy.value) aiAskNext.value = true;
    else aiAsk.value = documents.value.length > 0;
}
function askAiNext() {
    if (!aiAskNext.value) return;
    aiAskNext.value = false;
    askAi();
}
const AI_FAILED = 'Não consegui ler os destinatários deste documento. Preencha abaixo.';
function aiFail(message?: string | null) {
    stopAiTimers();
    aiStatus.value = 'failed';
    aiError.value = message || AI_FAILED;
    askAiNext();
}
/** Etapas por tempo; a última espera o resultado real, para nunca parecer pronto antes da hora. */
function watchAi() {
    stopAiTimers();
    aiStatus.value = 'reading';
    aiError.value = null;
    aiStep.value = 0;
    aiStartedAt = Date.now();
    aiSteps = setInterval(() => (aiStep.value = Math.min(AI_STEPS.length - 1, aiStep.value + 1)), 2500);
    aiPoll = setInterval(async () => {
        if (Date.now() - aiStartedAt > AI_TIMEOUT_MS) return aiFail();
        try {
            const res = await http<{ ai: AiExtraction | null }>(route('envelopes.ai.status', props.envelope.id));
            if (!res.ai || res.ai.status === 'failed') return aiFail(res.ai?.error);
            if (res.ai.status === 'done') void applyAi(res.ai);
        } catch {
            // Falha de rede passageira: tenta de novo no próximo intervalo (o tempo máximo ainda vale).
        }
    }, 1500);
}
/** Preencher com IA, na pergunta: a leitura começa e a tela vai até os destinatários. Se não começar, a pergunta continua aberta. */
async function startAi() {
    if (aiStarting.value) return;
    aiStarting.value = true;
    try {
        const res = await http<{ ai: AiExtraction | null }>(route('envelopes.ai.start', props.envelope.id), 'POST');
        aiAsk.value = false;
        sections.recipients = true;
        void nextTick(() => scrollToElement(document.getElementById('destinatarios'), 'start'));
        if (res.ai?.status === 'done') void applyAi(res.ai);
        else watchAi();
    } catch (e) {
        toast((e as Error).message, 'error');
    } finally {
        aiStarting.value = false;
    }
}
/** A pergunta respondida, a leitura cancelada ou as sugestões já na tela: nada disso fica guardado no envelope. */
const discardAi = () => http(route('envelopes.ai.discard', props.envelope.id), 'DELETE').catch(() => undefined);
/** Preencher manualmente, na pergunta: ela não volta até entrar outro documento. */
function declineAi() {
    aiAsk.value = false;
    void discardAi();
}
/** Preencher manualmente, durante a leitura: para de esperar (o resultado que chegar depois é descartado). */
async function cancelAi() {
    stopAiTimers();
    aiStatus.value = 'idle';
    await discardAi();
    askAiNext();
}
const sleep = (ms: number) => new Promise((resolve) => setTimeout(resolve, ms));
const sameText = (a?: string | null, b?: string | null) => !!a && !!b && nameKey(a) === nameKey(b);
/** Recipient vazio (o cartão em branco do começo): é trocado pelas sugestões. */
const emptyCard = (r: RecipientForm) => !r.locked && !r.name.trim() && !r.email.trim() && !r.phone.trim();
/**
 * Aplica as sugestões: quem já está na lista (mesmo nome, e-mail ou celular) ganha só o motivo; você mesmo vira o
 * Incluir-me; os demais entram um a um (cerca de 150 ms entre eles). Nunca apaga nem troca o que a pessoa digitou.
 */
async function applyAi(x: AiExtraction) {
    stopAiTimers();
    aiApplying.value = true;
    aiStatus.value = 'done';
    aiDocumentType.value = x.document_type;
    aiOmitted.value = x.omitted;
    aiMentioned.value = x.mentioned ?? [];
    form.recipients = form.recipients.filter((r) => !emptyCard(r));
    const me = page.props.auth.user;
    let order = Math.max(0, ...form.recipients.map((r) => r.routing_order));
    for (const s of x.recipients) {
        const meta = {
            reason: s.represents && !s.reason.includes(s.represents) ? `${s.reason} · Representa ${s.represents}` : s.reason,
            excerpt: s.excerpt, page: s.page, taxId: s.tax_id_formatted, represents: s.represents, check: s.check, open: false,
        };
        // A mesma pessoa só pelo nome e sem e-mail ou celular diferente; sem nome no cartão, pelo e-mail ou pelo celular.
        // Duas pessoas que dividem o e-mail ou o celular (o do escritório, por exemplo) continuam sendo duas.
        const conflicts = (r: RecipientForm) =>
            (!!s.email && !!r.email.trim() && r.email.trim().toLowerCase() !== s.email) || (!!s.phone && !!r.phone.trim() && normalizePhone(r.phone) !== s.phone);
        const existing =
            form.recipients.find((r) => sameText(r.name, s.name) && !conflicts(r)) ??
            form.recipients.find((r) => !r.name.trim() && ((!!s.email && r.email.trim().toLowerCase() === s.email) || (!!s.phone && normalizePhone(r.phone) === s.phone)));
        if (existing) {
            existing.ai = { ...meta, fields: [], values: { name: '', email: '', phone: '', roles: '' } };
            continue;
        }
        if (full.value) {
            aiOmitted.value++;
            continue;
        }
        // Você mesmo: pelo e-mail ou, sem e-mail nem celular no documento, pelo nome. Com outro contato, é outra pessoa.
        // No Aceite via WhatsApp, você também assina pelo WhatsApp, como qualquer pessoa.
        const self = !waMode && !!me && ((!!s.email && s.email === me.email.toLowerCase()) || (sameText(s.name, me.name) && !s.email && !s.phone));
        const r = blank(form.signing_order_enabled ? ++order : 1);
        if (self && me) {
            Object.assign(r, { name: me.name, email: me.email, channel: 'email', save_contact: false });
        } else {
            r.name = s.name ?? '';
            r.email = s.email ?? '';
            r.phone = phoneFieldValue(s.phone);
            if (s.contact_id) linkContact(r, { contact_id: s.contact_id, name: s.contact_name ?? '', email: s.contact_email, phone: s.contact_phone } as Suggestion);
            // As regras do preenchimento manual: com celular, a forma padrão pelo celular (WhatsApp, quando disponível);
            // só com e-mail, ou com a forma padrão por e-mail, o e-mail; só com celular e sem WhatsApp, SMS.
            const keepEmail = !!s.email && (defaultChannel === 'email' || !s.phone);
            const byPhone = s.phone && !keepEmail ? channelOptions(r).find((o) => o.value !== 'email')?.value : undefined;
            setChannel(r, byPhone ?? 'email');
        }
        fitWaMode(r);
        r.sign_as = s.roles.filter((v) => !isAction(v)).slice(0, 3);
        r.sign_as_label = s.role_label ?? '';
        if (r.sign_as.includes('witness') || s.tax_id) r.require_tax_id = true;
        r.ai = { ...meta, fields: self ? [] : s.ai, values: { name: r.name, email: r.email, phone: r.phone, roles: r.sign_as.join(',') } };
        form.recipients.push(r);
        await sleep(150);
    }
    if (!form.recipients.length) form.recipients.push(blank(1));
    if (!x.recipients.length) aiError.value = 'A IA não encontrou quem assina neste documento. Preencha abaixo.';
    await discardAi();
    aiApplying.value = false;
    askAiNext();
}
/** O campo ainda tem o valor que a IA preencheu (editou, o destaque some). */
function aiFilled(r: RecipientForm, field: 'name' | 'email' | 'phone' | 'roles' | 'contact'): boolean {
    if (!r.ai) return false;
    if (field === 'contact') return r.channel === 'email' ? aiFilled(r, 'email') : aiFilled(r, 'phone');
    if (!r.ai.fields.includes(field)) return false;
    if (field === 'roles') return r.sign_as.join(',') === r.ai.values.roles;
    return r[field] === r.ai.values[field];
}
const aiCheck = (r: RecipientForm, field: 'name' | 'email' | 'phone' | 'roles' | 'contact') =>
    !!r.ai && (field === 'contact' ? r.ai.check.includes(r.channel === 'email' ? 'email' : 'phone') : r.ai.check.includes(field)) && (field === 'roles' || field === 'contact' || aiFilled(r, field));
/** Sem e-mail nem celular (o documento não traz e não há contato com o CPF): o envio segue barrado até preencher. */
const aiMissingContact = (r: RecipientForm) => !!r.ai && !r.email.trim() && !r.phone.trim();
/** Citado que a IA deixou de fora: Adicionar traz a pessoa para a lista com um toque. */
function addMentioned(m: { name: string }) {
    const empty = form.recipients.findIndex((x) => emptyCard(x));
    if (empty < 0 && full.value) return;
    const r = blank(nextNumber());
    r.name = m.name;
    if (empty >= 0) form.recipients.splice(empty, 1, r);
    else form.recipients.push(r);
    aiMentioned.value = aiMentioned.value.filter((x) => x !== m);
}
onMounted(() => {
    const x = props.ai?.extraction;
    if (!x || autosave.old) return;
    // No "acessar como", só consulta: a pergunta é de quem envia. Sem leituras no mês, não há o que perguntar.
    if (x.status === 'offered') {
        if (props.ai?.available && !page.props.auth.impersonating) askAi();
    } else if (x.status === 'reading') watchAi();
    else if (x.status === 'done') void applyAi(x);
    else aiFail(x.error);
});

// ---------------------------------------------------------------- documentos
const MAX_UPLOAD_BYTES = 25 * 1024 * 1024;
// Os formatos de texto são os de DocumentConverter::OFFICE (o servidor confere o conteúdo e a extensão do nome).
const accept = computed(() => envelopeFileAccept(props.docxEnabled));
/** O campo volta vazio: sem isso, o navegador ignora quem escolhe de novo o mesmo arquivo (excluído ou corrigido antes, por exemplo). */
function pick(input: HTMLInputElement) {
    void upload(input.files);
    input.value = '';
}
async function upload(files: FileList | File[] | null) {
    if (!files || !files.length) return;
    // Um arquivo por requisição: juntos, vários arquivos passariam do limite do corpo (30 MB) e o proxy responde 413.
    let list = Array.from(files);
    // Assinatura pelo WhatsApp: um documento só (o PDF vai na conversa).
    if (waMode && documents.value.length + list.length > 1) {
        toast('A assinatura pelo WhatsApp aceita um documento só.', 'error');
        if (documents.value.length) return;
        list = list.slice(0, 1);
    }
    const tooBig = list.filter((f) => f.size > MAX_UPLOAD_BYTES);
    tooBig.forEach((f) => toast(`${f.name}: arquivo acima de 25 MB.`, 'error'));
    uploading.value = true;
    await autosave.hold();
    let added = 0;
    let ask = false;
    try {
        for (const f of list.filter((x) => x.size <= MAX_UPLOAD_BYTES)) {
            const fd = new FormData();
            fd.append('files[]', f);
            try {
                const res = await http<{ documents: DocumentInfo[]; subject: string | null; versions: [string, string]; ask_ai: boolean }>(route('documents.store', props.envelope.id), 'POST', fd);
                autosave.moved(res.versions);
                documents.value.push(...res.documents);
                added += res.documents.length;
                ask = res.ask_ai;
                if (!form.subject && res.subject) form.subject = res.subject;
            } catch (e) {
                toast(`${f.name}: ${(e as Error).message}`, 'error');
            }
        }
        // Com a pergunta da IA abrindo agora, o aviso só cobriria a janela no celular.
        if (added && (!ask || aiBusy.value)) toast(added > 1 ? 'Documentos adicionados.' : 'Documento adicionado.');
    } finally {
        uploading.value = false;
        dragOver.value = false;
        autosave.release();
    }
    if (ask) askAi();
    void measureRooms();
}
/**
 * Páginas sem espaço em branco (23/12/2026): o carimbo do ODSign e as rubricas nunca saem por cima do conteúdo e, nelas, ficam só na
 * trilha. A conta é do servidor, um documento por vez; sem resposta, não há aviso.
 */
const rooms = reactive<Record<number, ({ stamp: boolean; initials: number } | null)[]>>({});
let measuring = false;
async function measureRooms() {
    if (measuring || isTemplate) return;
    measuring = true;
    for (let d; (d = documents.value.find((x) => !(x.id in rooms))); ) {
        rooms[d.id] = [];
        await http<{ pages: (typeof rooms)[number] }>(route('documents.room', [props.envelope.id, d.id])).then((r) => (rooms[d!.id] = r.pages), () => undefined);
    }
    measuring = false;
}
onMounted(measureRooms);
function roomNotice(d: DocumentInfo): string | null {
    const people = form.recipients.filter((r) => signs(r) && r.initials).length;
    const without = (lacks: (p: { stamp: boolean; initials: number }) => boolean) => (rooms[d.id] ?? []).flatMap((p, i) => (p && lacks(p) ? [i + 1] : []));
    const stamp = without((p) => !p.stamp);
    const initials = without((p) => p.initials < people);
    const pages = [...new Set([...stamp, ...initials])].sort((a, b) => a - b);
    if (!pages.length) return null;
    const initialsLabel = initials.every((n) => !rooms[d.id][n - 1]!.initials) ? 'as rubricas' : 'as rubricas que não cabem';
    const what = !initials.length ? 'o carimbo do ODSign fica' : stamp.length ? `o carimbo do ODSign e ${initialsLabel} ficam` : `${initialsLabel} ficam`;
    return `Sem espaço em branco ${d.pages === 1 ? 'na página' : pages.length === 1 ? `na página ${pages[0]}` : `nas páginas ${pageList(pages)}`}: ${what} só na trilha de assinaturas.`;
}
function removeDoc(d: DocumentInfo) {
    ask({
        title: 'Excluir o documento?',
        details: [{ label: 'Documento', value: d.name }],
        body: `O documento sai do ${isTemplate ? 'modelo' : 'envelope'} de vez. Não dá para desfazer.`,
        confirm: 'Excluir',
        danger: true,
        run: async (done) => {
            try {
                await http(route('documents.destroy', [props.envelope.id, d.id]), 'DELETE');
                documents.value = documents.value.filter((x) => x.id !== d.id);
            } catch (e) {
                toast((e as Error).message, 'error');
            }
            done();
        },
    });
}
async function moveDoc(i: number, dir: -1 | 1) {
    const j = i + dir;
    if (j < 0 || j >= documents.value.length) return;
    [documents.value[i], documents.value[j]] = [documents.value[j], documents.value[i]];
    try {
        await http(route('documents.reorder', props.envelope.id), 'PUT', { ids: documents.value.map((d) => d.id) });
    } catch (e) {
        // Não salvou (ex.: correção com assinaturas, sessão expirada): a lista volta à ordem que vale no servidor.
        [documents.value[i], documents.value[j]] = [documents.value[j], documents.value[i]];
        toast((e as Error).message, 'error');
    }
}

// ---------------------------------------------------------------- salvar
function validate(): boolean {
    const e: Record<string, string> = {};
    if (!documents.value.length) e.documents = 'Adicione pelo menos um documento.';
    if (isTemplate) {
        if (!form.template_name.trim()) e.template_name = 'Dê um nome ao modelo.';
        form.recipients.forEach((r) => {
            if (!r.role_name.trim()) e[`${r.key}:role_name`] = 'Informe a função (ex.: Cliente).';
        });
    } else {
        if (!form.subject.trim()) e.subject = 'Informe o assunto.';
        form.recipients.forEach((r) => {
            // Quem já assinou (correção) fica como está, sem campos no cartão: o servidor também não confere de novo.
            if (r.locked) return;
            if (!r.name.trim()) e[`${r.key}:name`] = 'Informe o nome.';
            if (r.channel === 'whatsapp' || r.channel === 'sms') {
                const phoneErr = r.phone.trim() ? phoneError(r.phone) : 'Informe o celular com DDD.';
                if (phoneErr) e[`${r.key}:phone`] = phoneErr;
            } else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(r.email)) e[`${r.key}:email`] = 'Informe um e-mail válido.';
            if (needsAuthPhone(r)) {
                const phoneErr = r.phone.trim() ? phoneError(r.phone) : 'Informe o celular que recebe o código.';
                if (phoneErr) e[`${r.key}:auth_phone`] = phoneErr;
            }
        });
    }
    form.recipients.forEach((r) => {
        // A forma de autenticação de quem já assinou pode ter ficado indisponível depois (ex.: a cota de SMS do mês
        // acabou): o erro cairia num campo que o cartão travado não mostra e as correções não sairiam.
        if (r.locked) return;
        const off = signs(r) ? r.auth_methods.map((k) => props.authMethods[k]).find((m) => m && !m.available) : null;
        if (signs(r) && !r.auth_methods.length) e[`${r.key}:auth`] = 'Escolha pelo menos uma forma de autenticação.';
        else if (off) e[`${r.key}:auth`] = `${off.label} está indisponível: ${off.reason ?? 'escolha outra forma.'}`;
        else if (signs(r) && hasAuth(r, 'email') && emailTokenBlocked(r)) e[`${r.key}:auth`] = 'O código por e-mail exige o e-mail como forma de envio.';
        else if (signs(r) && hasAuth(r, 'whatsapp_sign') && waSignBlocked(r)) e[`${r.key}:auth`] = 'A assinatura pelo WhatsApp exige o WhatsApp como forma de envio.';
        if (signs(r) && r.sign_as.includes('other') && !r.sign_as_label.trim()) e[`${r.key}:sign_as`] = 'Escreva o papel desta pessoa.';
    });
    if (!form.recipients.length) e.recipients = 'Adicione pelo menos um destinatário.';
    errors.value = e;
    return !Object.keys(e).length;
}
function payload(extra: Record<string, boolean>) {
    return {
        ...form,
        recipients: form.recipients.map((r) => {
            const auth = signs(r) ? r.auth_methods : null;
            const mobileToken = !!auth && (auth.includes('sms') || auth.includes('whatsapp'));
            return {
                id: r.id, type: r.type, name: r.name || null, role_name: r.role_name || null, routing_order: r.routing_order,
                // Uma forma de envio por destinatário: e-mail ou celular (WhatsApp ou SMS). O celular também vai quando o
                // token de assinatura é por SMS ou WhatsApp (o mesmo número; convites seguem pela forma de envio).
                channel: r.channel,
                email: r.channel === 'email' ? r.email || null : null,
                phone: r.channel !== 'email' || mobileToken ? r.phone.trim() || null : null,
                auth_method: auth?.[0] ?? null,
                auth_methods: auth,
                require_tax_id: signs(r) ? r.require_tax_id : null,
                // Agenda de contatos: o contato ligado (vale só com o mesmo nome) e "Adicionar aos contatos", usados no envio.
                contact_id: linked(r) ? r.contact_id : null,
                save_contact: r.save_contact,
                // Papéis ("assinar como"), rubrica e documentos pedidos: só quem assina.
                sign_as: signs(r) ? r.sign_as.filter(Boolean) : [],
                sign_as_label: signs(r) && r.sign_as.includes('other') ? r.sign_as_label.trim() || null : null,
                initials: signs(r) ? r.initials : false,
                // Sempre na lista (também vazia): sem a funcionalidade, tirar o último pedido que veio de modelo ou cópia
                // precisa chegar ao servidor, que não aceita pedido novo nesse caso.
                attachment_requests: signs(r) ? r.attachment_requests.map((a) => ({ id: a.id, name: a.name.trim(), help: a.help.trim() || null, required: a.required })).filter((a) => a.name) : [],
                // O código pelo celular para abrir o documento virou o token pedido na hora de assinar.
                whatsapp_auth: false,
                sms_auth: false,
                // Código de acesso: só espaços conta como "não digitado" (mantém o atual); "Remover código" envia nulo.
                ...(r.access_code?.trim() ? { access_code: r.access_code.trim() } : r.clearCode || !r.has_access_code ? { access_code: null } : {}),
            };
        }),
        ...extra,
    };
}
/**
 * "Enviar para assinatura" salva e envia de uma vez (no modelo, só salva); fechar guarda o rascunho. Na correção, o envio
 * pede confirmação com quem recebe o convite de novo.
 */
/** Erro em Preparar: abre a seção (e as "Mais opções") onde ele está e leva o cursor ao primeiro campo destacado. */
async function focusFirstError() {
    const keys = Object.keys(errors.value);
    if (keys.includes('documents')) sections.docs = true;
    if (keys.some((k) => k === 'recipients' || k.includes(':'))) sections.recipients = true;
    if (keys.includes('subject') || keys.includes('message')) sections.message = true;
    // Prazos de lembretes e expiração ficam na janela "Lembretes e expiração": ela abre com o campo destacado.
    if (keys.some((k) => /^(reminder|expire)_/.test(k))) advanced.value = true;
    await nextTick();
    // A seção abre com animação: espera ela abrir para rolar até o campo.
    setTimeout(() => {
        const el = document.querySelector<HTMLElement>('[aria-invalid="true"]') ?? document.querySelector<HTMLElement>('.ods-error');
        scrollToElement(el, 'center');
        if (el && el.matches('input, textarea, select, button')) el.focus({ preventScroll: true });
    }, 250);
}
async function save(send: boolean, confirmed = false) {
    if (saving.value) return;
    if (send && !validate()) {
        toast('Revise os campos destacados.', 'error');
        void focusFirstError();
        return;
    }
    if (send && isCorrection && !confirmed) {
        confirmOpen.value = true;
        return;
    }
    confirmOpen.value = false;
    saving.value = true;
    const from = await autosave.hold();
    router.put(route('envelopes.update', props.envelope.id), { ...payload(send ? { send: true } : { close: true }), ...from } as any, {
        onError: (errs) => {
            errors.value = Object.fromEntries(Object.entries(errs as Record<string, string>).map(([key, message]) => {
                const [, index, field] = key.match(/^recipients\.(\d+)\.(.+)$/) ?? [];
                return [index ? `${form.recipients[Number(index)]?.key}:${field}` : key, message];
            }));
            toast(Object.values(errs)[0] as string, 'error');
            void focusFirstError();
        },
        // Nenhuma falha troca Preparar por outra tela: o que a pessoa digitou continua aqui.
        onHttpException: ({ status, data }) => {
            if (status === 401) sessionExpired();
            else toast((data as { props?: { message?: string } } | undefined)?.props?.message || httpProblem(status), 'error');
            return false;
        },
        onFinish: () => {
            saving.value = false;
            autosave.release();
        },
    });
}
/** Descartar exclui de vez (sem Desfazer): confirma antes; o servidor redireciona para a lista (de envelopes ou de modelos). */
const { request: confirmRequest, ask } = useConfirm();
function discard() {
    const request = confirmDeleteEnvelope(props.envelope, { template: isTemplate });
    ask({
        ...request,
        run: async (done) => {
            await autosave.hold();
            request.run(() => {
                done();
                autosave.release();
            });
        },
    });
}
// ---------------------------------------------------------------- WhatsApp e SMS da plataforma
const whatsappOn = computed(() => !isTemplate && !!props.whatsapp?.available);
const smsOn = computed(() => !isTemplate && !!props.sms?.available);
/** A cota do mês só aparece quando alguém recebe ou confirma por aquele canal. */
const usesWhatsApp = computed(() => form.recipients.some((r) => r.channel === 'whatsapp' || (signs(r) && hasAuth(r, 'whatsapp'))));
const usesSms = computed(() => form.recipients.some((r) => r.channel === 'sms' || (signs(r) && hasAuth(r, 'sms'))));
// ---------------------------------------------------------------- lembretes e expiração
const days = (n: number) => `${n} ${n === 1 ? 'dia' : 'dias'}`;
/** Resumo na linha "Lembretes e expiração" (a janela abre no Alterar). */
const remindersSummary = computed(() =>
    [
        props.remindersEnabled && form.reminder_enabled ? `Lembretes a cada ${days(form.reminder_frequency_days)}` : 'Sem lembretes',
        form.expire_enabled ? `expira em ${days(form.expire_after_days)}` : 'não expira',
    ].join(' · '),
);
/**
 * WhatsApp ou SMS como forma de envio só quando o convite por esse canal está pronto e incluído no plano (o
 * destinatário já salvo assim mantém a opção).
 */
const channelOptions = (r: RecipientForm) => waMode && signs(r) ? [{ value: 'whatsapp', label: 'WhatsApp', icon: WhatsAppIcon }] : [
    { value: 'email', label: 'E-mail', icon: Mail },
    ...((whatsappOn.value && props.whatsapp?.invite) || r.channel === 'whatsapp' ? [{ value: 'whatsapp', label: 'WhatsApp', icon: WhatsAppIcon }] : []),
    ...((smsOn.value && props.sms?.invite) || r.channel === 'sms' ? [{ value: 'sms', label: 'SMS', icon: MessageSquareText }] : []),
];
function setChannel(r: RecipientForm, v?: string | number | null) {
    r.channel = v === 'whatsapp' || v === 'sms' ? v : 'email';
    if (waMode) fitWaMode(r);
}
/**
 * Envelope do Aceite via WhatsApp: quem assina recebe pelo WhatsApp e assina pelo WhatsApp, com o documento pessoal se
 * marcado; nada de outras formas (também em rascunhos salvos antes e nas sugestões da IA).
 */
function fitWaMode(r: RecipientForm) {
    if (!waMode || !signs(r) || r.locked) return;
    r.channel = 'whatsapp';
    r.auth_methods = AUTH_ORDER.filter((m) => m === 'whatsapp_sign' || (m === 'document' && hasAuth(r, 'document')));
}
// ---------------------------------------------------------------- forma de autenticação
/** O que o documento assinado não mostra do nome: emoji e letras que a Arial não tem saem só no PDF (23/12/2026). */
const unprintable = new RegExp(`[^${props.pdfLetters}\\p{Z}\\p{C}\\p{M}]`, 'gu');
function nameNotice(name: string): string | null {
    const text = name.normalize('NFC');
    const lost = [...new Set(text.match(unprintable) ?? [])];
    if (!lost.length) return null;
    return text.replace(unprintable, '').replace(/[\p{Z}\p{C}\p{M}]/gu, '') ? `No documento assinado, o nome sai sem ${lost.join(' ')}` : 'No documento assinado, este nome não aparece: escreva com letras como as do português.';
}
const signs = (r: RecipientForm) => r.type === 'signer' || r.type === 'in_person_signer';
/** Token por e-mail vai para o e-mail da forma de envio: quem recebe pelo celular não tem e-mail no envelope. */
const emailTokenBlocked = (r: RecipientForm) => !isTemplate && r.channel !== 'email';
/** Assinatura pelo WhatsApp (11/12/2026): o PDF e os botões vão na conversa, então só com o WhatsApp como forma de envio. */
const waSignBlocked = (r: RecipientForm) => !isTemplate && r.channel !== 'whatsapp';
/** Forma que a forma de envio impede (o código por e-mail sem e-mail; a assinatura pelo WhatsApp sem WhatsApp). */
const channelBlocked = (r: RecipientForm, k: AuthMethod) => (k === 'email' && emailTokenBlocked(r)) || (k === 'whatsapp_sign' && waSignBlocked(r));
/** Formas que dependem do plano: fora dele, o nome do plano mais barato que tem (cadeado, nunca escondida). */
const AUTH_FEATURES: Partial<Record<AuthMethod, string>> = { document: 'auth_document', selfie: 'auth_selfie' };
const authLockedPlan = (k: AuthMethod) => (AUTH_FEATURES[k] ? locked(AUTH_FEATURES[k]) : null);
/**
 * Forma indisponível não aparece (08/12/2026): a desligada na plataforma ou na conta, a sem cota e o código por e-mail
 * com o envio pelo celular. Ficam a que falta só no plano (desativada, com o nome do plano) e a já escolhida, para dar
 * para desmarcar.
 */
const authVisible = (r: RecipientForm, k: AuthMethod) => {
    // Aceite via WhatsApp: só a assinatura pelo WhatsApp e o documento pessoal (a única forma que soma a ela). Envio padrão:
    // a assinatura pelo WhatsApp não aparece (só a já escolhida, num rascunho antigo, para dar para desmarcar).
    if (waMode) return k === 'whatsapp_sign' || (k === 'document' && (hasAuth(r, k) || props.authMethods[k].available || !!authLockedPlan(k)));
    if (k === 'whatsapp_sign' && !isTemplate) return hasAuth(r, k);
    return hasAuth(r, k) || (props.authMethods[k].available ? !channelBlocked(r, k) : !!authLockedPlan(k));
};
const authOptions = (r: RecipientForm) =>
    (Object.keys(props.authMethods) as AuthMethod[]).filter((k) => authVisible(r, k)).map((k) => {
        const off = !props.authMethods[k].available || channelBlocked(r, k);
        const plan = authLockedPlan(k);
        return {
            value: k,
            label:
                props.authMethods[k].label +
                (!props.authMethods[k].available
                    ? plan
                        ? ` (no plano ${plan})`
                        : ' (indisponível)'
                    : channelBlocked(r, k)
                      ? k === 'email'
                          ? ' (só com envio por e-mail)'
                          : ' (só com envio pelo WhatsApp)'
                      : ''),
            icon: AUTH_ICONS[k],
            // No Aceite via WhatsApp, a assinatura pelo WhatsApp fica sempre marcada.
            disabled: (waMode && k === 'whatsapp_sign') || (off && !hasAuth(r, k)),
        };
    });
/** Dica do título, com o motivo das indisponíveis que aparecem na lista. */
const authTooltip = (r: RecipientForm) =>
    [
        'A assinatura vai para a trilha de assinaturas anexada ao fim do documento; não é preciso posicionar campos.',
        ...(Object.keys(props.authMethods) as AuthMethod[])
            .filter((k) => !props.authMethods[k].available && authVisible(r, k))
            .map((k) => `${props.authMethods[k].label}: ${props.authMethods[k].reason}`),
    ].join(' ');
/** Token por SMS ou WhatsApp para quem recebe por e-mail: pede o celular ao lado (com WhatsApp/SMS, vale o mesmo número). */
const needsAuthPhone = (r: RecipientForm) => signs(r) && (hasAuth(r, 'sms') || hasAuth(r, 'whatsapp')) && r.channel === 'email';
/**
 * Várias formas de autenticação (28/11/2026), as mesmas regras do servidor (Recipient::normalizeAuth): na ordem das
 * etapas; o link pessoal só sozinho (marcá-lo desmarca as outras, e marcar outra o desmarca); um código por pessoa
 * (marcar outro troca o anterior).
 */
const AUTH_ORDER: AuthMethod[] = ['signature', 'document', 'selfie', 'email', 'sms', 'whatsapp', 'link', 'whatsapp_sign'];
const TOKEN_AUTH: AuthMethod[] = ['email', 'sms', 'whatsapp'];
/** Formas que valem sozinhas: o link pessoal e a assinatura pelo WhatsApp (esta, também com o documento pessoal, 12/12/2026). */
const SOLO_AUTH: AuthMethod[] = ['link', 'whatsapp_sign'];
/** Par aceito: a assinatura pelo WhatsApp com a foto do documento pessoal no Flow. */
const WA_PAIR: AuthMethod[] = ['whatsapp_sign', 'document'];
const hasAuth = (r: RecipientForm, m: AuthMethod) => r.auth_methods.includes(m);
function toggleAuth(r: RecipientForm, m: AuthMethod, on: boolean) {
    if (waMode && signs(r)) {
        if (m === 'document') r.auth_methods = AUTH_ORDER.filter((x) => x === 'whatsapp_sign' || (x === 'document' && on));
        return;
    }
    let list = r.auth_methods.filter((x) => x !== m);
    if (on) {
        const pair = WA_PAIR.includes(m) ? list.filter((x) => WA_PAIR.includes(x) && x !== m && (m === 'whatsapp_sign' || x === 'whatsapp_sign')) : [];
        list = SOLO_AUTH.includes(m) ? pair : [...list.filter((x) => !SOLO_AUTH.includes(x)), ...pair];
        if (TOKEN_AUTH.includes(m)) list = list.filter((x) => !TOKEN_AUTH.includes(x));
        list.push(m);
    }
    r.auth_methods = AUTH_ORDER.filter((x) => list.includes(x));
}
// Rascunho do Aceite via WhatsApp salvo antes: cada pessoa que assina entra nas regras dele.
if (waMode) form.recipients.forEach(fitWaMode);
// ---------------------------------------------------------------- papel na assinatura ("assinar como")
const ROLE_KIND = Object.fromEntries(props.signAsOptions.map((o) => [o.value, o.kind]));
const isAction = (v?: string) => !!v && ROLE_KIND[v] !== undefined && ROLE_KIND[v] !== 'sign';
/**
 * Campo Papel: "Assinar" (sem papel, o valor inicial), as qualificações, as ações e, no fim, quem não assina (recebe uma
 * cópia ou só visualiza), que antes era um campo Tipo à parte.
 */
const AS_CC = 'type:cc';
const AS_VIEWER = 'type:viewer';
const firstRoleOptions = computed(() => [
    { value: null, label: 'Assinar' },
    ...props.signAsOptions.map((o) => ({ value: o.value, label: o.label })),
    { value: AS_CC, label: 'Só recebe uma cópia' },
    { value: AS_VIEWER, label: 'Só visualiza' },
]);
const firstRoleValue = (r: RecipientForm) => (r.type === 'cc' ? AS_CC : r.type === 'viewer' ? AS_VIEWER : r.sign_as[0] || null);
/** Papéis a mais (até três): só qualificações, sem repetir as já escolhidas. */
const moreRoleOptions = (r: RecipientForm, idx: number) =>
    props.signAsOptions.filter((o) => o.kind === 'sign' && (r.sign_as[idx] === o.value || !r.sign_as.includes(o.value))).map((o) => ({ value: o.value, label: o.label }));
function setRole(r: RecipientForm, idx: number, v?: string | number | null) {
    const value = v ? String(v) : '';
    if (idx === 0) {
        if (value === AS_CC || value === AS_VIEWER) {
            r.type = value === AS_CC ? 'cc' : 'viewer';
            r.sign_as = [];
            return;
        }
        if (!signs(r)) {
            r.type = 'signer';
            fitWaMode(r);
        }
        // Ação (aprovar, homologar, acusar recebimento) fica sozinha; "Assinar" tira todos os papéis.
        r.sign_as = !value ? [] : isAction(value) ? [value] : [value, ...r.sign_as.slice(1).filter((x) => x && x !== value && !isAction(x))];
    } else {
        r.sign_as[idx] = value;
        r.sign_as = r.sign_as.filter((x, i) => i === 0 || (x && r.sign_as.indexOf(x) === i));
    }
    // Testemunha sempre informa o CPF.
    if (r.sign_as.includes('witness')) r.require_tax_id = true;
}
const canAddRole = (r: RecipientForm) => r.sign_as.length > 0 && r.sign_as.length < 3 && !isAction(r.sign_as[0]) && !r.sign_as.includes('');
function addRole(r: RecipientForm) {
    if (canAddRole(r)) r.sign_as.push('');
}
function removeRole(r: RecipientForm, idx: number) {
    r.sign_as.splice(idx, 1);
}
const isWitness = (r: RecipientForm) => r.sign_as.includes('witness');
// ---------------------------------------------------------------- documentos pedidos a quem assina
const docsFor = ref<RecipientForm | null>(null);
/** Rascunho da janela: showHelp abre o campo de instrução daquele documento. */
const docsDraft = ref<(AttachmentRequest & { showHelp?: boolean })[]>([]);
const docsOpen = computed({ get: () => !!docsFor.value, set: (v: boolean) => !v && (docsFor.value = null) });
const MAX_REQUESTS = 10;
function openDocs(r: RecipientForm) {
    docsFor.value = r;
    // Sem pedidos ainda: a janela abre só com as sugestões (um clique em cada) e "Outro documento".
    docsDraft.value = r.attachment_requests.map((a) => ({ ...a }));
}
function addDocRequest(name = '') {
    const empty = docsDraft.value.findIndex((a) => !a.name.trim());
    if (empty >= 0) {
        if (name) docsDraft.value[empty].name = name;
    } else if (docsDraft.value.length < MAX_REQUESTS) {
        docsDraft.value.push({ name, help: '', required: true });
    }
    // "Outro documento": o cursor vai para o campo vazio.
    if (!name) {
        const idx = empty >= 0 ? empty : docsDraft.value.length - 1;
        void nextTick(() => document.getElementById(`doc-name-${idx}`)?.focus());
    }
}
function saveDocs() {
    if (!docsFor.value) return;
    docsFor.value.attachment_requests = docsDraft.value.map((a) => ({ id: a.id, name: a.name.trim(), help: a.help.trim(), required: a.required })).filter((a) => a.name);
    docsFor.value = null;
}
const unusedSuggestions = computed(() => props.attachmentSuggestions.filter((s) => !docsDraft.value.some((a) => a.name.trim().toLowerCase() === s.toLowerCase())));
// ---------------------------------------------------------------- correção
const isCorrection = props.envelope.status === 'correct';
const confirmOpen = ref(false);
/** Na correção com assinaturas, ninguém pendente fica antes de quem já assinou (o servidor confere de novo). */
// Correção: quem já assinou, concluiu ou recusou fica como está (o servidor também não muda).
const lockedStatus = (r: RecipientForm) => props.envelope.recipients.find((x) => x.id === r.id)?.status;
const lockedLabel = (r: RecipientForm) => (lockedStatus(r) === 'declined' ? 'Recusou' : signs(r) ? 'Já assinou' : 'Já concluiu');
const ROLE_LABEL = Object.fromEntries(props.signAsOptions.map((o) => [o.value, o.label]));
/** Contato e papel de quem já assinou, numa linha (ex.: "diego@empresa.com · Parte e fiador"). */
const lockedDetails = (r: RecipientForm) => {
    const roles = r.sign_as.map((v) => (v === 'other' ? r.sign_as_label || 'Outro' : ROLE_LABEL[v] ?? v));
    const words = roles.map((x, i) => (i === 0 ? x : x.toLowerCase()));
    const role = words.length > 1 ? `${words.slice(0, -1).join(', ')} e ${words[words.length - 1]}` : (words[0] ?? null);
    return [r.channel === 'email' ? r.email : formatPhone(r.phone), role].filter(Boolean).join(' · ');
};
const orderFloor = computed(() => Math.max(1, ...form.recipients.filter((r) => r.locked).map((r) => r.routing_order)));
const pendingRecipients = computed(() => form.recipients.filter((r) => !r.locked && (signs(r) || r.type === 'viewer')));
const nextOrder = computed(() => Math.min(...pendingRecipients.value.map((r) => (form.signing_order_enabled ? r.routing_order : 1))));
/** Quem recebe o convite (de novo) ao enviar as correções: os pendentes da próxima vez. */
const willInvite = computed(() => pendingRecipients.value.filter((r) => (form.signing_order_enabled ? r.routing_order : 1) === nextOrder.value));
const keptSignatures = computed(() => form.recipients.filter((r) => r.locked));
const sendLabel = computed(() => (isTemplate ? 'Salvar modelo' : props.envelope.status === 'correct' ? 'Enviar correções' : 'Enviar para assinatura'));
const discardLabel = isTemplate ? 'Descartar modelo' : 'Descartar rascunho';
const steps = computed(() => [{ label: isTemplate ? 'Modelo' : props.envelope.status === 'correct' ? 'Correção do envelope' : 'Preparar envelope' }]);
// ---------------------------------------------------------------- rascunho guardado sozinho
const autosave = useDraftSave<typeof form>({
    draft: () => props.draft ?? null,
    envelope: props.envelope.id,
    user: page.props.auth.user!.id,
    // "Sou o único signatário" marcado agora: a lista de antes ainda pode voltar, e guardar a apagaria do servidor.
    body: (leaving) => {
        const { recipients, ...rest } = payload({});
        return listBefore.value && !leaving ? rest : { ...rest, recipients };
    },
    // Um nome pela metade viraria outra pessoa a cada pausa, e os campos dela (modelo) perderiam o que já tinham.
    busy: () => uploading.value || !!document.activeElement?.id.startsWith('rname-'),
    adopt: () => {
        const sent = [...form.recipients];
        return (ids) => ids.forEach((id, i) => sent[i] && (sent[i].id = id));
    },
    form: () => form,
    restore: (left) => Object.assign(form, left, { recipients: left.recipients.map((r) => ({ ...r, key: `n${++seq}` })) }),
});
</script>

<template>
    <Head :title="isTemplate ? 'Modelo' : 'Preparar envelope'" />
    <FocusLayout :steps="steps" :current="0" @close="save(false)">
        <template #status>
            <p v-if="autosave.label.value" class="text-sm text-on-surface-variant">{{ autosave.label.value }}</p>
        </template>
        <template #actions>
            <!-- O envelope em correção já foi enviado: não é rascunho e o servidor só o exclui depois de anulado. -->
            <UiButton v-if="envelope.status !== 'correct'" variant="secondary-danger" :aria-label="discardLabel" :disabled="saving" @click="discard"><Trash2 :size="18" /><span class="hidden sm:inline">{{ discardLabel }}</span></UiButton>
            <UiButton variant="primary" :loading="saving" @click="save(true)"><SendFilled v-if="!isTemplate" :size="18" aria-hidden="true" />{{ sendLabel }}</UiButton>
        </template>

        <div>
            <div class="ods-frame ods-frame--focus py-6 lg:py-8">
                <UiAlert v-if="envelope.status === 'correct'" tone="accent" class="mb-6" title="Corrigindo um envelope enviado">
                    Ninguém consegue assinar enquanto a correção está aberta.<template v-if="documentsLocked"> Quem já assinou e os documentos ficam como estão.</template><template v-else-if="keptSignatures.length"> Quem já assinou fica como está.</template> Ao enviar as correções, quem ainda não assinou recebe um novo convite.
                </UiAlert>
                <UiAlert v-if="autosave.conflict.value" tone="warning" class="mb-6" :title="autosave.conflict.value">
                    O que você mudar aqui não é mais guardado sozinho. Recarregue para ver como ele está.
                    <template #action><UiButton variant="link" class="shrink-0" @click="autosave.fresh">Recarregar</UiButton></template>
                </UiAlert>
                <UiAlert v-if="errors.envelope" tone="danger" class="mb-6" title="Não foi possível enviar">{{ errors.envelope }}</UiAlert>
                <!-- Limite do mês: só quando faltam poucos (o administrador vê o caminho para resolver). -->
                <UiAlert v-if="quota !== null" :tone="quota === 0 ? 'danger' : 'warning'" class="mb-6" :title="quota === 0 ? 'Os envelopes do mês acabaram' : quota === 1 ? 'Resta 1 envelope neste mês' : `Restam ${quota} envelopes neste mês`">
                    {{ quota === 0 ? 'O plano da conta não tem mais envelopes neste mês.' : 'O plano da conta está perto do limite do mês.' }}
                    <template v-if="!admin"> Fale com o administrador da conta.</template>
                    <!-- O administrador vai direto aos planos (abre em outra aba: o rascunho continua aqui). -->
                    <template v-if="admin" #action>
                        <UiButton variant="link" external class="shrink-0" :href="route('settings.plan')" target="_blank" rel="noopener">Ver planos<span class="sr-only"> (abre em outra aba)</span></UiButton>
                    </template>
                </UiAlert>

                <section v-if="isTemplate" class="mb-6 grid grid-cols-1 gap-x-4 gap-y-6 ods-panel p-6 md:grid-cols-2">
                    <UiInput id="tname" v-model="form.template_name" label="Nome do modelo" required maxlength="150" :error="errors.template_name" />
                    <UiInput id="tdesc" v-model="form.template_description" label="Descrição (opcional)" maxlength="1000" />
                </section>

                <!-- Aceite via WhatsApp: o aviso abre a tela, acima dos documentos e em destaque (12/12/2026; antes, em Destinatários). -->
                <UiAlert v-if="waMode" tone="accent" prominent class="mb-6" :icon="WhatsAppIcon" title="Aceite via WhatsApp">
                    Cada pessoa recebe o PDF no WhatsApp e <strong class="font-semibold text-accent-600">assina na própria conversa</strong>, confirmando com o CPF. Para pedir também a foto do documento, marque Documento pessoal na autenticação.
                </UiAlert>
                <!-- Documentos -->
                <section class="border-b border-outline-variant pb-6">
                    <UiCollapseHeading v-model:open="sections.docs" title="Adicionar documentos" controls="secao-docs" />
                    <UiCollapse id="secao-docs" :open="sections.docs">
                        <div class="space-y-3">
                            <!-- Uma linha por documento, com o nome inteiro: abre o PDF, muda a ordem ou exclui -->
                            <ul v-if="documents.length" class="divide-y divide-outline-variant ods-panel">
                                <li v-for="(d, i) in documents" :key="d.id" class="ods-list-item sm:px-6">
                                    <FileText :size="20" aria-hidden="true" />
                                    <div class="ods-list-text">
                                        <a :href="d.url" target="_blank" rel="noopener" class="block font-medium hover:underline">{{ d.name }}<span class="sr-only"> (abre em outra aba)</span></a>
                                        <p class="ods-list-detail">{{ d.pages }} {{ d.pages === 1 ? 'página' : 'páginas' }} · {{ bytes(d.size) }}</p>
                                        <p v-if="d.restricted" class="ods-list-detail">A restrição de edição deste PDF não vai para o documento assinado.</p>
                                        <p v-if="d.digitally_signed" class="ods-list-detail">A assinatura digital deste PDF não vale no documento assinado. O arquivo enviado fica guardado na página do envelope.</p>
                                        <p v-if="roomNotice(d)" class="ods-list-detail">{{ roomNotice(d) }}</p>
                                    </div>
                                    <!-- O motivo no ⓘ (foco e leitor de tela), não numa dica do texto, que o teclado não alcança. -->
                                    <p v-if="documentsLocked" class="flex shrink-0 items-center gap-1.5 text-xs text-on-surface-variant">
                                        <Lock :size="16" class="shrink-0 text-on-surface-variant" aria-hidden="true" />Assinado, não muda
                                        <UiInfoTip :label="`Por que ${d.name} não muda`" text="Já há assinaturas: para trocar um documento, anule o envelope e envie uma cópia corrigida." />
                                    </p>
                                    <!-- Os botões de ícone de 40 do M3 no fim da linha: subir, descer e excluir. -->
                                    <div v-else class="-mr-2 flex shrink-0 items-center">
                                        <template v-if="documents.length > 1">
                                            <UiButton variant="ghost" icon :disabled="i === 0" :aria-label="`Mover ${d.name} para cima`" v-tooltip="'Mover para cima'" @click="moveDoc(i, -1)"><ArrowUp :size="24" /></UiButton>
                                            <UiButton variant="ghost" icon :disabled="i === documents.length - 1" :aria-label="`Mover ${d.name} para baixo`" v-tooltip="'Mover para baixo'" @click="moveDoc(i, 1)"><ArrowDown :size="24" /></UiButton>
                                        </template>
                                        <UiButton variant="ghost" icon :aria-label="`Excluir ${d.name}`" v-tooltip="'Excluir'" @click="removeDoc(d)"><Trash2 :size="24" /></UiButton>
                                    </div>
                                </li>
                            </ul>
                            <!-- Área de envio no desenho da do Início (12/12/2026): o bloco inteiro abre a escolha dos arquivos, com o título,
                                 "Clique aqui ou arraste os documentos" e o ícone animado com o mouse, o foco e ao arrastar; grande enquanto
                                 não há documento, depois uma faixa para adicionar mais. Sem os formatos e o limite; o Word fora do plano
                                 segue avisado com o plano. -->
                            <label
                                v-if="!documentsLocked && !(waMode && documents.length)"
                                class="ods-dropzone ods-dropzone--button"
                                :class="documents.length ? 'ods-dropzone--compact' : 'ods-dropzone--center min-h-[180px]'"
                                :data-dragging="dragOver"
                                :aria-busy="uploading || undefined"
                                @dragover.prevent="dragOver = true"
                                @dragleave.prevent="dragOver = false"
                                @drop.prevent="upload($event.dataTransfer?.files ?? null)"
                            >
                                <span class="ods-dropzone-icon" aria-hidden="true"><UiSpinner v-if="uploading" size="md" /><UploadFilled v-else :size="24" /></span>
                                <span class="ods-dropzone-text">
                                    <span class="ods-dropzone-title">{{ uploading ? 'Enviando arquivo…' : documents.length ? 'Adicionar mais documentos' : waMode ? 'Enviar documento' : 'Enviar documentos' }}</span>
                                    <span class="ods-dropzone-detail">
                                        <template v-if="dragOver">Solte os documentos aqui</template>
                                        <template v-else><span class="[@media(hover:none)]:hidden">Clique aqui ou arraste {{ waMode ? 'o documento' : 'os documentos' }}</span><span class="hidden [@media(hover:none)]:inline">Toque para escolher {{ waMode ? 'o documento' : 'os documentos' }}</span></template>
                                        <template v-if="!docxEnabled && locked('docx_conversion')"> · Word no plano {{ locked('docx_conversion') }}</template>
                                    </span>
                                </span>
                                <input type="file" class="sr-only" :multiple="!waMode" :accept="accept" :disabled="uploading" @change="pick($event.target as HTMLInputElement)" />
                            </label>
                            <p v-if="errors.documents" class="ods-error">{{ errors.documents }}</p>
                        </div>
                    </UiCollapse>
                </section>

                <!-- Destinatários -->
                <section id="destinatarios" class="scroll-mt-20 border-b border-outline-variant pb-6">
                    <UiCollapseHeading v-model:open="sections.recipients" title="Adicionar destinatários" controls="secao-recipients" />
                    <UiCollapse id="secao-recipients" :open="sections.recipients">
                        <div class="space-y-4">
                            <div class="flex flex-wrap gap-6">
                                <UiCheckbox v-if="!isTemplate && !waMode" v-model="onlySigner" label="Sou o único signatário" />
                                <UiCheckbox v-model="form.signing_order_enabled" label="Definir a ordem de assinatura" @update:model-value="setOrder" />
                            </div>
                            <!-- Sem leituras no mês, a pergunta não aparece ao adicionar um documento: o motivo fica aqui. -->
                            <p v-if="ai?.shown && !ai.available && aiStatus === 'idle'" class="text-xs text-on-surface-variant">{{ ai.reason }}</p>
                            <UiAlert v-if="aiStatus === 'failed' || (aiStatus === 'done' && aiError)" tone="warning" :title="aiError ?? undefined" />
                            <UiAlert v-else-if="aiStatus === 'done'" tone="accent" :icon="Sparkles" title="Preenchido pela IA a partir do documento">
                                <template v-if="aiDocumentType">{{ aiDocumentType }}. </template>Confira nome, contato e papel de cada pessoa antes de enviar.
                            </UiAlert>
                            <UiAlert v-if="aiStatus === 'done' && aiOmitted" tone="warning" :title="aiOmitted === 1 ? 'Falta 1 pessoa que assina este documento' : `Faltam ${aiOmitted} pessoas que assinam este documento`">
                                O envelope vai até {{ MAX_RECIPIENTS }} pessoas. Inclua quem falta em outro envelope.
                            </UiAlert>
                            <!-- Enquanto a IA lê: o ícone, o indicador contínuo, as etapas e os esqueletos no formato da lista. -->
                            <div v-if="aiStatus === 'reading'" class="space-y-4 ods-panel p-4 sm:p-6" role="status" aria-live="polite">
                                <div class="flex items-center gap-4">
                                    <span class="ods-ai-icon" aria-hidden="true"><Sparkles :size="24" /></span>
                                    <div class="min-w-0 flex-1 space-y-2">
                                        <p class="font-medium">{{ AI_STEPS[aiStep] }}…</p>
                                        <UiProgress indeterminate label="Lendo o documento" />
                                    </div>
                                </div>
                                <div v-for="n in 2" :key="n" class="space-y-3 rounded-[var(--shape-md)] border border-outline-variant p-4" aria-hidden="true">
                                    <div class="ods-ai-skeleton h-4 w-1/3" />
                                    <div class="ods-ai-skeleton h-10 w-full" />
                                    <div class="ods-ai-skeleton h-10 w-2/3" />
                                </div>
                                <UiButton variant="link" @click="cancelAi">Preencher manualmente</UiButton>
                            </div>
                            <template v-if="aiStatus !== 'reading'">
                            <div v-for="(r, i) in form.recipients" :key="r.key" class="relative flex ods-panel focus-within:z-10" :aria-label="r.name || `Destinatário ${i + 1}`" role="group">
                                <!-- Só a borda do bloco, sem a faixa colorida à esquerda (28/11/2026). -->
                                <!-- Correção: quem já assinou aparece resumido, sem campos (fica como está) -->
                                <div v-if="r.locked" class="flex min-w-0 flex-1 flex-wrap items-center gap-x-4 gap-y-2 p-4 sm:px-6">
                                    <span v-if="form.signing_order_enabled" v-tooltip="'Ordem de assinatura'" class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-primary text-sm font-medium text-primary-foreground"><span class="sr-only">Ordem de assinatura: </span>{{ r.routing_order }}</span>
                                    <div class="min-w-[12rem] flex-1">
                                        <p class="truncate font-medium" v-tooltip.truncated="r.name">{{ r.name }}</p>
                                        <p class="truncate text-sm text-on-surface-variant" v-tooltip.truncated="lockedDetails(r)">{{ lockedDetails(r) }}</p>
                                    </div>
                                    <UiBadge :tone="lockedStatus(r) === 'declined' ? 'rascunho' : 'selo'">{{ lockedLabel(r) }}</UiBadge>
                                </div>
                                <div v-else class="min-w-0 flex-1 p-4 sm:p-6">
                                    <!-- No celular, a ordem fica acima dos campos e o X no canto: os campos usam a largura toda -->
                                    <div class="flex flex-col gap-4 sm:flex-row sm:items-start">
                                        <div v-if="form.signing_order_enabled" class="w-24 shrink-0 sm:w-20">
                                            <UiInput v-model.number="r.routing_order" label="Ordem" type="number" :min="orderFloor" max="50" @change="() => { if (r.routing_order < orderFloor) r.routing_order = orderFloor; sortRecipients(); }" />
                                        </div>
                                        <div class="@container/recipient min-w-0 flex-1 space-y-4">
                                            <!-- Envelope de um modelo: a função de cada pessoa (Locatário, Fiador) no topo do cartão. -->
                                            <p v-if="!isTemplate && r.role_name" class="-mb-1 text-xs font-semibold text-on-surface-variant">{{ r.role_name }}</p>
                                            <!-- Sugerido pela IA: o motivo (tocar mostra o trecho lido), o CPF do documento e o que falta. -->
                                            <div v-if="r.ai" class="ods-ai-enter space-y-1 pb-1 text-sm text-on-surface-variant">
                                                <button type="button" class="flex items-start gap-1.5 text-left hover:underline" :aria-expanded="r.ai.open" :disabled="!r.ai.excerpt" @click="r.ai.open = !r.ai.open">
                                                    <Sparkles :size="18" class="mt-px shrink-0 text-accent-600" aria-hidden="true" /><span>{{ r.ai.reason }}</span>
                                                </button>
                                                <blockquote v-if="r.ai.open && r.ai.excerpt" class="ml-6 border-l-2 border-outline-variant pl-3 text-xs italic">“{{ r.ai.excerpt }}”<template v-if="r.ai.page"> (pág. {{ r.ai.page }})</template></blockquote>
                                                <p v-if="r.ai.taxId" class="ml-6 text-xs">CPF/CNPJ no documento: <span class="font-mono">{{ r.ai.taxId }}</span></p>
                                                <p v-else-if="r.ai.check.includes('tax_id')" class="ml-6 text-xs text-warning-600">O CPF/CNPJ do documento não confere: quem assina informa o número antes de assinar.</p>
                                                <UiBadge v-if="aiMissingContact(r)" tone="rascunho" class="ml-6">Falta o contato</UiBadge>
                                            </div>
                                            <!--
                                                Uma coluna, na ordem de 28/11/2026: nome; forma de envio com o e-mail ou o celular; forma de autenticação;
                                                papel; e as opções numa linha, sempre visíveis (sem "Mais opções").
                                            -->
                                            <!--
                                                Duas colunas (28/11/2026): à esquerda nome, forma de envio com o e-mail ou o celular e papel; à direita a forma de
                                                autenticação em lista. Quem não assina (cópia, visualização) usa a largura toda. No celular, uma coluna.
                                            -->
                                            <div class="grid grid-cols-1 gap-x-8 gap-y-6" :class="{ '@min-[44rem]/recipient:grid-cols-[minmax(0,5fr)_minmax(0,6fr)]': signs(r) }">
                                                <div class="min-w-0 space-y-4">
                                                <!-- No modelo: a função e, embaixo, o nome de quem já é conhecido (opcional) -->
                                                <div v-if="isTemplate" class="space-y-6">
                                                    <UiInput v-model="r.role_name" label="Função" required placeholder="Ex.: Cliente, Testemunha" :error="errorOf(r, 'role_name')" />
                                                    <UiAutocomplete :id="`rname-${r.key}`" v-model="r.name" label="Nome (opcional)" :fetcher="fetchContacts" @select="(s) => pickContact(r, s)" />
                                                </div>
                                                <div v-else :class="{ 'ods-ai-filled': aiFilled(r, 'name'), 'ods-ai-check': aiCheck(r, 'name') }" @focusout="autoLink(r)">
                                                    <UiAutocomplete
                                                        :id="`rname-${r.key}`"
                                                        v-model="r.name"
                                                        label="Nome"
                                                        required
                                                        :fetcher="fetchContacts"
                                                        :error="errorOf(r, 'name')"
                                                        @select="(s) => pickContact(r, s)"
                                                    />
                                                    <p v-if="aiCheck(r, 'name')" class="mt-1 text-xs text-warning-600">Confira este campo</p>
                                                    <p v-if="nameNotice(r.name)" class="mt-1 text-xs text-on-surface-variant">{{ nameNotice(r.name) }}</p>
                                                </div>
                                                <div class="ods-field-group min-w-0" role="group" :aria-labelledby="`rsend-${r.key}`">
                                                    <label :id="`rsend-${r.key}`" :for="`rsend-${r.key}-control`" class="ods-label">Forma de envio<span v-if="!isTemplate" class="text-danger-600" aria-hidden="true"> *</span></label>
                                                    <!-- No celular, o e-mail ou o celular embaixo da forma de envio, com a largura toda -->
                                                    <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:gap-2.5">
                                                        <UiSelect
                                                            :id="`rsend-${r.key}-control`"
                                                            :model-value="r.channel"
                                                            class="w-full shrink-0 sm:w-[164px]"
                                                            :options="channelOptions(r)"
                                                            aria-label="Forma de envio"
                                                            :required="!isTemplate"
                                                            :disabled="channelOptions(r).length < 2"
                                                            @update:model-value="(v) => setChannel(r, v)"
                                                        />
                                                        <div class="min-w-0 flex-1" :class="{ 'ods-ai-filled': aiFilled(r, 'contact'), 'ods-ai-check': aiCheck(r, 'contact') }">
                                                            <UiPhoneInput
                                                                v-if="r.channel === 'whatsapp' || r.channel === 'sms'"
                                                                v-model="r.phone"
                                                                :aria-label="r.channel === 'sms' ? 'Celular (SMS)' : 'Celular (WhatsApp)'"
                                                                :error="errorOf(r, 'phone')"
                                                            />
                                                            <UiInput
                                                                v-else
                                                                v-model="r.email"
                                                                type="email"
                                                                aria-label="E-mail"
                                                                placeholder="nome@empresa.com.br"
                                                                :error="errorOf(r, 'email')"
                                                            />
                                                        </div>
                                                    </div>
                                                </div>
                                                <!-- Papel: assinar (com até três qualificações, como parte e fiador), uma ação (aprovar, homologar, acusar recebimento) ou não assinar (cópia, visualização) -->
                                                <div class="ods-field-group min-w-0" role="group" :aria-labelledby="`rrole-${r.key}`">
                                                    <div class="ods-label ods-label-row">
                                                        <label :id="`rrole-${r.key}`" :for="`rrole-${r.key}-0`">Papel</label>
                                                        <UiInfoTip
                                                            label="Sobre o papel"
                                                            text="Como a pessoa participa. O papel aparece para quem assina e na trilha de assinaturas (ex.: assinou como testemunha); Aprovar, Homologar e Acusar recebimento trocam o botão de assinar pela ação. Testemunhas informam o CPF; pela Lei 14.620/2023, elas são dispensáveis no título executivo eletrônico, mas continuam aceitas."
                                                        />
                                                    </div>
                                                    <div class="space-y-2" :class="{ 'ods-ai-filled': aiFilled(r, 'roles'), 'ods-ai-check': aiCheck(r, 'roles') }">
                                                        <div v-for="(role, ri) in (signs(r) && r.sign_as.length ? r.sign_as : [''])" :key="`${r.key}-role-${ri}`" class="flex items-start gap-1.5">
                                                            <UiSelect
                                                                :id="`rrole-${r.key}-${ri}`"
                                                                :model-value="ri === 0 ? firstRoleValue(r) : role || null"
                                                                class="min-w-0 flex-1"
                                                                :options="ri === 0 ? firstRoleOptions : moreRoleOptions(r, ri)"
                                                                :placeholder="ri === 0 ? undefined : 'Escolha o papel'"
                                                                :aria-label="ri === 0 ? 'Papel' : `Papel ${ri + 1}`"
                                                                :error="ri === 0 ? errorOf(r, 'sign_as') : undefined"
                                                                @update:model-value="(v) => setRole(r, ri, v)"
                                                            />
                                                            <UiButton v-if="ri > 0" variant="ghost" icon size="sm" class="mt-0.5" :aria-label="`Tirar o papel ${ri + 1}`" v-tooltip="'Tirar o papel'" @click="removeRole(r, ri)"><X :size="20" /></UiButton>
                                                        </div>
                                                        <UiInput v-if="signs(r) && r.sign_as.includes('other')" :id="`rrole-other-${r.key}`" v-model="r.sign_as_label" aria-label="Qual papel?" placeholder="Qual papel? Ex.: Síndico" maxlength="60" />
                                                        <UiButton v-if="signs(r) && canAddRole(r)" variant="link" class="gap-1" @click="addRole(r)"><Plus :size="18" aria-hidden="true" />Adicionar papel</UiButton>
                                                    </div>
                                                </div>
                                                </div>
                                                <!-- Formas de autenticação: só para quem assina, em lista (padrão e avançada); várias, com as regras do toggleAuth -->
                                                <div v-if="signs(r)" class="ods-field-group min-w-0">
                                                    <div class="ods-label ods-label-row">
                                                        <span :id="`rauth-${r.key}`">Forma de autenticação<span v-if="!isTemplate" class="text-danger-600" aria-hidden="true"> *</span></span>
                                                        <UiInfoTip label="Sobre a forma de autenticação" :text="authTooltip(r)" />
                                                    </div>
                                                    <AuthMethodList :selected="r.auth_methods" :name="`rauth-${r.key}-opt`" :labelledby="`rauth-${r.key}`" :options="authOptions(r)" class="mt-2" @toggle="(m, on) => toggleAuth(r, m as AuthMethod, on)" />
                                                    <p v-if="errorOf(r, 'auth', 'auth_method')" class="ods-error mt-2">{{ errorOf(r, 'auth', 'auth_method') }}</p>
                                                    <div v-if="needsAuthPhone(r)" class="mt-3 max-w-sm">
                                                        <UiPhoneInput
                                                            v-model="r.phone"
                                                            :label="hasAuth(r, 'sms') ? 'Celular que recebe o código por SMS' : 'Celular que recebe o código pelo WhatsApp'"
                                                            :error="errorOf(r, 'auth_phone', 'phone')"
                                                        />
                                                    </div>
                                                </div>
                                            </div>

                                            <!-- Opções de cada destinatário, sempre à vista -->
                                            <div class="space-y-3">
                                                <div class="flex flex-wrap items-center gap-x-6 gap-y-3 pointer-coarse:gap-y-6">
                                                    <!-- Agenda de contatos: quem veio dela fica ligado (o CPF ou CNPJ digitado ao assinar vai para o contato); quem não está entra no envio, com a opção marcada. -->
                                                    <template v-if="contactsOn">
                                                        <p v-if="linked(r)" class="flex items-center gap-1.5 text-sm text-on-surface-variant"><Contact :size="18" class="shrink-0 text-on-surface-variant" aria-hidden="true" />Já está nos contatos</p>
                                                        <UiCheckbox v-else-if="!isSelf(r)" v-model="r.save_contact" label="Adicionar aos contatos" />
                                                    </template>
                                                    <template v-if="signs(r)">
                                                        <!-- CPF ou CNPJ antes de assinar: marcado por padrão; desmarque para quem não tem CPF (estrangeiro, por exemplo). Testemunha sempre informa. -->
                                                        <span v-tooltip="isWitness(r) ? 'Sempre pedido para testemunhas.' : hasAuth(r, 'whatsapp_sign') ? 'Sempre pedido na assinatura pelo WhatsApp: o CPF confirma a assinatura.' : null" class="inline-flex">
                                                            <UiCheckbox
                                                                :model-value="r.require_tax_id || isWitness(r) || hasAuth(r, 'whatsapp_sign')"
                                                                label="Pedir CPF/CNPJ"
                                                                :disabled="isWitness(r) || hasAuth(r, 'whatsapp_sign')"
                                                                @update:model-value="(v?: boolean) => (r.require_tax_id = !!v)"
                                                            />
                                                        </span>
                                                        <!-- Rubrica: confirmada junto com a assinatura; o primeiro nome sai na margem lateral de cada página do documento assinado -->
                                                        <UiCheckbox v-model="r.initials" label="Rubricar todas as páginas" />
                                                        <!-- Documentos pedidos a quem assina (RG, comprovante de residência...), enviados antes de assinar -->
                                                        <UiButton v-if="attachmentsEnabled || r.attachment_requests.length" variant="secondary" size="sm" @click="openDocs(r)"><FilePlus2 :size="18" aria-hidden="true" />Solicitar documentos em arquivo</UiButton>
                                                        <PlanLock v-else feature="signer_attachments" inline v-slot="{ plan }">Pedir documentos a quem assina faz parte do plano {{ plan }}.</PlanLock>
                                                    </template>
                                                </div>
                                                <ul v-if="signs(r) && r.attachment_requests.length" class="flex flex-wrap gap-1.5" aria-label="Documentos pedidos">
                                                    <li v-for="a in r.attachment_requests" :key="a.id ?? a.name" class="min-w-0">
                                                        <UiBadge class="break-words">{{ a.name }}<span v-if="!a.required" class="text-on-surface-variant">(opcional)</span></UiBadge>
                                                    </li>
                                                </ul>
                                                    <PlanLock v-if="!showCode(r)" feature="access_code" inline v-slot="{ plan }">O código de acesso faz parte do plano {{ plan }}.</PlanLock>
                                                    <div v-if="showCode(r)" class="max-w-xs">
                                                        <div class="ods-label ods-label-row">
                                                            <label :for="`rcode-${r.key}`">Código de acesso</label>
                                                            <UiInfoTip label="Sobre o código de acesso" text="O destinatário precisa digitar este código para abrir o documento. Combine o código com ele." />
                                                        </div>
                                                        <UiInput
                                                            :id="`rcode-${r.key}`"
                                                            v-model="r.access_code"
                                                            autocomplete="off"
                                                            autocapitalize="none"
                                                            autocorrect="off"
                                                            spellcheck="false"
                                                            maxlength="50"
                                                            :disabled="!accessCodeEnabled"
                                                            :error="errorOf(r, 'access_code')"
                                                            :help="accessCodeEnabled ? undefined : r.clearCode ? 'O código será removido ao salvar.' : 'Seu plano não permite definir ou trocar o código; você pode removê-lo.'"
                                                            :placeholder="r.has_access_code && !r.clearCode ? '•••••• (manter atual)' : 'Opcional'"
                                                        />
                                                        <UiButton v-if="r.has_access_code && !r.clearCode && !r.access_code" variant="link" class="mt-1" @click="r.clearCode = true">Remover código</UiButton>
                                                    </div>
                                            </div>
                                        </div>
                                        <UiButton v-if="form.recipients.length > 1" variant="ghost" icon class="absolute top-2 right-2 sm:relative sm:inset-auto sm:mt-6.5 sm:-mr-2" :aria-label="`Remover ${r.name || `destinatário ${i + 1}`}`" v-tooltip="'Remover destinatário'" @click="removeRecipient(i)"><X :size="24" /></UiButton>
                                    </div>
                                </div>
                            </div>
                            </template>
                            <!-- Quem a IA deixou de fora, com o motivo: Adicionar traz para a lista. -->
                            <div v-if="aiMentioned.length && aiStatus === 'done'" class="ods-panel">
                                <button type="button" class="flex w-full items-center gap-2 p-4 text-left text-sm font-medium sm:px-6" :aria-expanded="aiMentionedOpen" aria-controls="ai-mentioned" @click="aiMentionedOpen = !aiMentionedOpen">
                                    <span class="flex-1">Também citados no documento (não incluídos)</span>
                                    <ChevronDown :size="20" aria-hidden="true" class="transition-transform" :class="{ 'rotate-180': aiMentionedOpen }" />
                                </button>
                                <ul v-show="aiMentionedOpen" id="ai-mentioned" class="divide-y divide-outline-variant border-t border-outline-variant">
                                    <li v-for="m in aiMentioned" :key="m.name" class="ods-list-item sm:px-6">
                                        <div class="ods-list-text">
                                            <p class="font-medium">{{ m.name }}</p>
                                            <p class="ods-list-detail">{{ m.reason }}</p>
                                        </div>
                                        <UiButton variant="ghost" size="sm" :aria-label="`Adicionar ${m.name}`" :disabled="full" @click="addMentioned(m)"><Plus :size="18" aria-hidden="true" />Adicionar</UiButton>
                                    </li>
                                </ul>
                            </div>
                            <p v-if="errors.recipients" class="ods-error">{{ errors.recipients }}</p>
                            <p v-if="whatsappOn && whatsapp && whatsapp.limit !== null && usesWhatsApp" class="text-xs text-on-surface-variant">WhatsApp do seu plano: {{ whatsapp.used }} de {{ whatsapp.limit }} mensagens usadas neste mês{{ whatsapp.remaining === 0 ? ' (esgotado: os avisos seguem só por e-mail)' : '' }}.</p>
                            <p v-if="smsOn && sms && sms.limit !== null && usesSms" class="text-xs text-on-surface-variant">SMS do seu plano: {{ sms.used }} de {{ sms.limit }} usados neste mês{{ sms.remaining === 0 ? ' (esgotado: novos envios por SMS ficam indisponíveis até o próximo mês)' : '' }}.</p>
                            <div class="flex flex-wrap gap-2">
                                <UiTooltip :text="full ? `O envelope vai até ${MAX_RECIPIENTS} pessoas.` : null">
                                    <UiButton variant="primary" :disabled="full" @click="addRecipient"><UserPlus :size="18" />Adicionar destinatário</UiButton>
                                </UiTooltip>
                                <UiButton v-if="!isTemplate && !waMode && !meIncluded && !onlySigner && !full" variant="secondary" @click="addMe">Incluir-me</UiButton>
                            </div>
                        </div>
                    </UiCollapse>
                </section>

                <!-- Mensagem -->
                <section class="pb-10">
                    <UiCollapseHeading v-model:open="sections.message" title="Adicionar mensagem" controls="secao-message" />
                    <UiCollapse id="secao-message" :open="sections.message">
                        <div class="space-y-6">
                            <UiInput id="subject" v-model="form.subject" label="Assunto" :required="!isTemplate" maxlength="100" :counter="100" :error="errors.subject" />
                            <UiTextarea id="message" v-model="form.message" label="Mensagem" maxlength="10000" :counter="10000" :rows="5" placeholder="Escreva uma mensagem para os destinatários" />
                            <div class="grid grid-cols-1 gap-x-4 gap-y-6 lg:grid-cols-2">
                                <UiSelect v-model="form.category" label="Categoria" :options="categories.map((c) => ({ value: c, label: c }))" placeholder="Selecione" />
                                <!-- Lembretes e expiração: o resumo do que vale, e a janela para mudar -->
                                <!-- ods-field-group: o mesmo rótulo dos outros campos (13 px, na cor de foco quando o campo está em uso). -->
                                <div class="ods-field-group">
                                    <span class="ods-label" aria-hidden="true">Lembretes e expiração</span>
                                    <!-- ods-field: a altura, o raio e a borda dos campos, alinhado à Categoria ao lado. -->
                                    <button
                                        type="button"
                                        class="ods-field flex w-full items-center gap-2 bg-surface text-left"
                                        :aria-label="`Lembretes e expiração: ${remindersSummary}. Alterar`"
                                        @click="advanced = true"
                                    >
                                        <Clock :size="20" class="shrink-0 text-on-surface-variant" aria-hidden="true" />
                                        <span class="min-w-0 flex-1 truncate">{{ remindersSummary }}</span>
                                        <span class="shrink-0 text-sm font-medium text-accent-600">Alterar</span>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </UiCollapse>
                </section>
            </div>
        </div>

        <!-- Os mesmos nomes e a mesma arrumação dos padrões em Configurações › Conta -->
        <UiModal v-model:open="advanced" title="Lembretes e expiração" size="md">
            <div class="-my-4 divide-y divide-outline-variant">
                <PlanLock v-if="!remindersEnabled" feature="reminders" inline class="py-4" v-slot="{ plan }">Lembretes automáticos fazem parte do plano {{ plan }}.</PlanLock>
                <div v-if="remindersEnabled" class="py-4">
                    <UiSwitch
                        v-model="form.reminder_enabled"
                        label="Lembretes automáticos"
                        :description="`Quem está na vez e ainda não assinou recebe até ${reminderMax} ${reminderMax === 1 ? 'lembrete' : 'lembretes'} pela forma de envio.`"
                    />
                    <div v-if="form.reminder_enabled || errors.reminder_delay_days || errors.reminder_frequency_days" class="mt-3 grid grid-cols-2 gap-4 sm:pl-16.5">
                        <UiInput id="adv-reminder-delay" v-model.number="form.reminder_delay_days" type="number" min="1" max="60" inputmode="numeric" label="Primeiro após (dias)" :error="errors.reminder_delay_days" />
                        <UiInput id="adv-reminder-frequency" v-model.number="form.reminder_frequency_days" type="number" min="1" max="60" inputmode="numeric" label="Repetir a cada (dias)" :error="errors.reminder_frequency_days" />
                    </div>
                </div>
                <div class="py-4">
                    <UiSwitch v-model="form.expire_enabled" label="Prazo de validade" description="Depois do prazo, os destinatários não conseguem ver nem assinar." />
                    <div v-if="form.expire_enabled || errors.expire_after_days || errors.expire_warn_days" class="mt-3 grid grid-cols-2 gap-4 sm:pl-16.5">
                        <UiInput id="adv-expire-days" v-model.number="form.expire_after_days" type="number" min="1" max="365" inputmode="numeric" label="Expira após (dias)" :error="errors.expire_after_days" />
                        <UiInput id="adv-expire-warn" v-model.number="form.expire_warn_days" type="number" min="0" max="60" inputmode="numeric" label="Avisar antes (dias)" help="0 desliga o aviso." :error="errors.expire_warn_days" />
                    </div>
                </div>
            </div>
            <template #footer><UiButton variant="primary" @click="advanced = false">Concluir</UiButton></template>
        </UiModal>

        <!-- Documentos pedidos a quem assina: as sugestões entram com um clique; cada documento numa linha -->
        <UiModal v-model:open="docsOpen" :title="`Documentos pedidos a ${docsFor?.name || 'quem assina'}`" size="md">
            <p class="text-sm text-on-surface-variant">A pessoa envia os documentos antes de assinar, em PDF, JPG ou PNG. Só você e os administradores da conta abrem os arquivos.</p>
            <!-- Sem a funcionalidade no plano: os pedidos que vieram do modelo ou da cópia ficam como estão ou saem -->
            <UiAlert v-if="!attachmentsEnabled" tone="warning" class="mt-3">O plano da conta não inclui pedir documentos. Você pode manter ou tirar os que vieram do modelo ou da cópia.</UiAlert>
            <div v-if="attachmentsEnabled && unusedSuggestions.length && docsDraft.length < MAX_REQUESTS" class="mt-4">
                <p class="text-sm font-medium">Sugestões</p>
                <!-- Um clique em cada sugestão (o chip do kit, 32 px com a área de toque de 40; gap-2 entre as áreas). -->
                <div class="mt-2 flex flex-wrap gap-2">
                    <UiChip v-for="sg in unusedSuggestions" :key="sg" @click="addDocRequest(sg)"><Plus :size="18" aria-hidden="true" />{{ sg }}</UiChip>
                </div>
            </div>
            <ul v-if="docsDraft.length" class="mt-4 divide-y divide-outline-variant border-y border-outline-variant">
                <li v-for="(a, di) in docsDraft" :key="di" class="py-3">
                    <!-- No celular, o nome na largura toda e, embaixo, Obrigatório e a lixeira -->
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                        <div class="min-w-[15rem] flex-1"><UiInput :id="`doc-name-${di}`" v-model="a.name" aria-label="Nome do documento" maxlength="80" placeholder="Ex.: Comprovante de residência" :disabled="!attachmentsEnabled" /></div>
                        <UiCheckbox v-model="a.required" label="Obrigatório" :disabled="!attachmentsEnabled" />
                        <UiButton variant="ghost" icon class="ml-auto sm:ml-0" :aria-label="`Tirar ${a.name || 'este documento'}`" v-tooltip="'Tirar documento'" @click="docsDraft.splice(di, 1)"><Trash2 :size="24" /></UiButton>
                    </div>
                    <div v-if="a.help || a.showHelp" class="mt-2 sm:mr-12"><UiInput :id="`doc-help-${di}`" v-model="a.help" aria-label="Instrução para a pessoa" maxlength="200" placeholder="Instrução (opcional). Ex.: dos últimos 3 meses" :disabled="!attachmentsEnabled" /></div>
                    <UiButton v-else-if="attachmentsEnabled" variant="link" class="mt-1" :aria-label="`Adicionar instrução a ${a.name || 'este documento'}`" @click="a.showHelp = true">Adicionar instrução</UiButton>
                </li>
            </ul>
            <UiButton v-if="attachmentsEnabled && docsDraft.length < MAX_REQUESTS" variant="secondary" size="sm" class="mt-4" @click="addDocRequest()"><Plus :size="18" />Outro documento</UiButton>
            <template #footer>
                <UiButton variant="ghost" @click="docsFor = null">Cancelar</UiButton>
                <UiButton variant="primary" @click="saveDocs">Salvar documentos</UiButton>
            </template>
        </UiModal>

        <!-- Correção: confirmação antes de enviar -->
        <UiModal v-model:open="confirmOpen" title="Enviar as correções?" size="md">
            <div class="space-y-3 text-sm">
                <template v-if="pendingRecipients.length">
                    <p>Ao enviar, {{ willInvite.length === 1 ? 'esta pessoa recebe' : 'estas pessoas recebem' }} um novo convite agora:</p>
                    <ul class="list-disc space-y-1 pl-5">
                        <li v-for="r in willInvite" :key="r.key"><b>{{ r.name || 'Sem nome' }}</b> · {{ r.channel === 'email' ? r.email : formatPhone(r.phone) }}</li>
                    </ul>
                    <p v-if="pendingRecipients.length > willInvite.length" class="text-on-surface-variant">Quem vem depois na ordem recebe o convite na sua vez.</p>
                </template>
                <UiAlert v-else tone="warning">Todas as pessoas que ficaram no envelope já assinaram: ao enviar, o envelope será concluído com essas assinaturas.</UiAlert>
                <p v-if="keptSignatures.length" class="text-on-surface-variant">{{ keptSignatures.length === 1 ? '1 pessoa já assinou e mantém a assinatura' : `${keptSignatures.length} pessoas já assinaram e mantêm as assinaturas` }}. Cada mudança fica registrada no histórico do envelope.</p>
            </div>
            <template #footer>
                <UiButton variant="ghost" @click="confirmOpen = false">Voltar</UiButton>
                <UiButton variant="primary" :loading="saving" @click="save(true, true)"><SendFilled :size="18" aria-hidden="true" />Enviar correções</UiButton>
            </template>
        </UiModal>
        <ConfirmDialog v-model:request="confirmRequest" />
        <AiOfferDialog v-model:open="aiAsk" :busy="aiStarting" :documents="documents.length" @accept="startAi" @decline="declineAi" />
    </FocusLayout>
</template>
