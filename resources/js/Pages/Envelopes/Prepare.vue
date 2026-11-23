<script setup lang="ts">
import { computed, nextTick, reactive, ref } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import { WhatsApp as WhatsAppIcon, Upload, FileText, Trash2, ArrowUp, ArrowDown, UserPlus, ChevronDown, X, Mail, MessageSquareText, Send, Contact, FilePlus2, Plus, Lock, Clock } from '@/icons';
import { AUTH_ICONS } from '@/lib/authMethodIcons';
import FocusLayout from '@/Layouts/FocusLayout.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiTextarea from '@/Components/ui/UiTextarea.vue';
import UiSelect from '@/Components/ui/UiSelect.vue';
import UiInfoTip from '@/Components/ui/UiInfoTip.vue';
import UiCollapse from '@/Components/ui/UiCollapse.vue';
import UiCheckbox from '@/Components/ui/UiCheckbox.vue';
import UiSwitch from '@/Components/ui/UiSwitch.vue';
import UiModal from '@/Components/ui/UiModal.vue';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiSpinner from '@/Components/ui/UiSpinner.vue';
import UiAutocomplete, { type Suggestion } from '@/Components/ui/UiAutocomplete.vue';
import UiPhoneInput from '@/Components/ui/UiPhoneInput.vue';
import { formatPhone, normalizePhone, phoneError, phoneFieldValue } from '@/lib/phone';
import { http } from '@/lib/http';
import { scrollToElement } from '@/lib/scroll';
import { toast } from '@/lib/toast';
import { bytes } from '@/lib/format';
import { envelopeFileAccept } from '@/lib/envelopeFiles';
import { useFeature } from '@/composables/useFeature';
import tokens from '@/tokens.json';
import type { AuthMethod, DocumentInfo, EnvelopeInfo, RecipientType } from '@/types';

const props = defineProps<{
    envelope: EnvelopeInfo;
    accessCodeEnabled: boolean;
    /** Formas de autenticação: assinatura manuscrita sempre; token por SMS/WhatsApp e documento pessoal quando prontos. */
    authMethods: Record<AuthMethod, { label: string; available: boolean; reason: string | null }>;
    /** WhatsApp da plataforma: o que está pronto (convite, lembrete, código) e a cota do plano da conta. */
    whatsapp?: { available: boolean; invite: boolean; reminder: boolean; code: boolean; limit: number | null; used: number; remaining: number | null };
    /** SMS da plataforma (Comtele): o mesmo, com a cota de SMS do plano. */
    sms?: { available: boolean; invite: boolean; reminder: boolean; code: boolean; limit: number | null; used: number; remaining: number | null };
    remindersEnabled: boolean;
    docxEnabled: boolean;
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
}>();

const page = usePage();
const { has, locked } = useFeature();
const admin = computed(() => page.props.auth.user?.role === 'admin');
/** Aviso do limite do mês só quando faltam poucos envelopes (ou nenhum). */
const quota = computed(() => (props.remaining === null || props.remaining === undefined || props.remaining > 3 ? null : props.remaining));
const isTemplate = props.envelope.is_template;
const documents = ref<DocumentInfo[]>([...props.envelope.documents]);
const uploading = ref(false);
const dragOver = ref(false);
const sections = reactive({ docs: true, recipients: true, message: true });
const advanced = ref(false);
const errors = ref<Record<string, string>>({});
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
    private_message: string;
    /** Forma de envio: e-mail, WhatsApp ou SMS (os dois últimos só com o celular; convite, lembretes e avisos por ele). */
    channel: 'email' | 'whatsapp' | 'sms';
    /** Celular: forma de envio WhatsApp/SMS ou token de assinatura por SMS/WhatsApp (o mesmo número para os dois). */
    phone: string;
    /** Forma de autenticação de quem assina; a assinatura vai para a trilha de assinaturas (sem campos). */
    auth_method: AuthMethod;
    /** Pedir o CPF ou CNPJ antes de assinar (marcado por padrão). */
    require_tax_id: boolean;
    /** Apagar o código já salvo (o campo vazio mantém o atual). */
    clearCode: boolean;
    /** Mostra o campo "Mensagem privada" (aberto quando já há mensagem). */
    /** "Mais opções" aberto (CPF, rubrica, documentos pedidos, código de acesso e mensagem privada). */
    showOptions: boolean;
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
    /** Rubricar todas as páginas (um clique antes de assinar; as iniciais saem no canto de cada página). */
    initials: boolean;
    /** Documentos pedidos a quem assina, enviados antes de assinar. */
    attachment_requests: AttachmentRequest[];
}
interface AttachmentRequest {
    id?: string;
    name: string;
    help: string;
    required: boolean;
}
let seq = 0;
const blank = (order: number): RecipientForm => ({ key: `n${++seq}`, type: 'signer', name: '', email: '', role_name: '', routing_order: order, access_code: null, has_access_code: false, private_message: '', channel: 'email', phone: '', auth_method: 'signature', require_tax_id: true, clearCode: false, showOptions: false, locked: false, contact_id: null, contact_name: '', contact_email: '', contact_phone: '', save_contact: true, sign_as: [], sign_as_label: '', initials: false, attachment_requests: [] });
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
    recipients: props.envelope.recipients.length
        ? props.envelope.recipients.map((r) => ({
              id: r.id, key: `r${r.id}`, type: r.type, name: r.name ?? '', email: r.email ?? '', role_name: r.role_name ?? '', routing_order: r.routing_order,
              access_code: null, has_access_code: r.has_access_code, private_message: r.private_message ?? '',
              channel: r.channel ?? (!r.email && r.phone ? ('whatsapp' as const) : ('email' as const)), phone: phoneFieldValue(r.phone),
              // Sem forma gravada (rascunho ou modelo anterior à opção): o código pelo celular para abrir vira o token na assinatura.
              auth_method: r.auth_method ?? (r.whatsapp_auth ? 'whatsapp' : r.sms_auth ? 'sms' : 'signature'),
              // Sem a opção gravada (rascunho ou modelo anterior a ela): marcada, como para quem entra agora.
              require_tax_id: r.require_tax_id ?? true,
              clearCode: false, showOptions: false,
              locked: ['signed', 'completed', 'declined'].includes(r.status),
              // Agenda de contatos: o contato ligado e a opção de adicionar (sem decisão gravada, marcada).
              contact_id: r.contact_id ?? null, contact_name: r.contact_name ?? '', contact_email: r.contact_email ?? '', contact_phone: r.contact_phone ?? '', save_contact: r.save_contact ?? true,
              sign_as: [...(r.sign_as ?? [])], sign_as_label: r.sign_as_label ?? '', initials: !!r.initials,
              attachment_requests: (r.attachment_requests ?? []).map((a) => ({ id: a.id, name: a.name, help: a.help ?? '', required: a.required })),
          }))
        : [blank(1)],
});

const onlySigner = computed({
    get: () => form.recipients.length === 1 && form.recipients[0].email === page.props.auth.user?.email,
    set: (v: boolean) => {
        if (v) {
            const u = page.props.auth.user!;
            // A própria pessoa que envia não entra nos contatos.
            form.recipients = [{ ...blank(1), name: u.name, email: u.email, save_contact: false }];
            form.signing_order_enabled = false;
        }
    },
});

function sortRecipients() {
    form.recipients.sort((a, b) => a.routing_order - b.routing_order);
}
function addRecipient() {
    form.recipients.push(blank(form.signing_order_enabled ? Math.max(0, ...form.recipients.map((r) => r.routing_order)) + 1 : 1));
}
/** Incluir-me: você entra entre os destinatários com os seus dados (no cartão vazio, se houver); nunca vai para os contatos. */
const meIncluded = computed(() => form.recipients.some((r) => isSelf(r)));
function addMe() {
    const u = page.props.auth.user;
    if (!u || meIncluded.value) return;
    const empty = form.recipients.find((r) => !r.locked && !r.name.trim() && !r.email.trim() && !r.phone.trim());
    const target = empty ?? blank(form.signing_order_enabled ? Math.max(0, ...form.recipients.map((r) => r.routing_order)) + 1 : 1);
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
 * Sugestão escolhida (contato da agenda ou envio recente): a pessoa toda é trocada (nome, e-mail e celular). Sem
 * e-mail, o convite vai pelo celular (WhatsApp ou SMS, o que estiver disponível); com e-mail, pelo e-mail.
 */
function pickContact(r: RecipientForm, s: Suggestion) {
    r.name = s.name;
    r.email = s.email ?? '';
    r.phone = phoneFieldValue(s.phone);
    linkContact(r, s);
    const byPhone = !s.email && s.phone ? channelOptions(r).find((o) => o.value !== 'email')?.value : undefined;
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
    }
}

// ---------------------------------------------------------------- documentos
const MAX_UPLOAD_BYTES = 25 * 1024 * 1024;
// Os formatos de texto são os de DocumentConverter::OFFICE (o servidor confere o conteúdo e a extensão do nome).
const accept = computed(() => envelopeFileAccept(props.docxEnabled));
async function upload(files: FileList | File[] | null) {
    if (!files || !files.length) return;
    // Um arquivo por requisição: juntos, vários arquivos passariam do limite do corpo (30 MB) e o proxy responde 413.
    const list = Array.from(files);
    const tooBig = list.filter((f) => f.size > MAX_UPLOAD_BYTES);
    tooBig.forEach((f) => toast(`${f.name}: arquivo acima de 25 MB.`, 'error'));
    uploading.value = true;
    let added = 0;
    try {
        for (const f of list.filter((x) => x.size <= MAX_UPLOAD_BYTES)) {
            const fd = new FormData();
            fd.append('files[]', f);
            try {
                const res = await http<{ documents: DocumentInfo[]; subject: string | null }>(route('documents.store', props.envelope.id), 'POST', fd);
                documents.value.push(...res.documents);
                added += res.documents.length;
                if (!form.subject && res.subject) form.subject = res.subject;
            } catch (e) {
                toast(`${f.name}: ${(e as Error).message}`, 'error');
            }
        }
        if (added) toast(added > 1 ? 'Documentos adicionados.' : 'Documento adicionado.');
    } finally {
        uploading.value = false;
        dragOver.value = false;
    }
}
async function removeDoc(d: DocumentInfo) {
    try {
        await http(route('documents.destroy', [props.envelope.id, d.id]), 'DELETE');
        documents.value = documents.value.filter((x) => x.id !== d.id);
    } catch (e) {
        toast((e as Error).message, 'error');
    }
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
        form.recipients.forEach((r, i) => {
            if (!r.role_name.trim()) e[`r${i}.role_name`] = 'Informe a função (ex.: Cliente).';
        });
    } else {
        if (!form.subject.trim()) e.subject = 'Informe o assunto.';
        form.recipients.forEach((r, i) => {
            if (!r.name.trim()) e[`r${i}.name`] = 'Informe o nome.';
            if (r.channel === 'whatsapp' || r.channel === 'sms') {
                const phoneErr = r.phone.trim() ? phoneError(r.phone) : 'Informe o celular com DDD.';
                if (phoneErr) e[`r${i}.phone`] = phoneErr;
            } else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(r.email)) e[`r${i}.email`] = 'Informe um e-mail válido.';
            if (needsAuthPhone(r)) {
                const phoneErr = r.phone.trim() ? phoneError(r.phone) : 'Informe o celular que recebe o código.';
                if (phoneErr) e[`r${i}.auth_phone`] = phoneErr;
            }
        });
    }
    form.recipients.forEach((r, i) => {
        const m = signs(r) ? props.authMethods[r.auth_method] : null;
        if (m && !m.available) e[`r${i}.auth`] = `${m.label} está indisponível: ${m.reason ?? 'escolha outra forma.'}`;
        else if (signs(r) && r.auth_method === 'email' && emailTokenBlocked(r)) e[`r${i}.auth`] = 'O código por e-mail exige o e-mail como forma de envio.';
        if (signs(r) && r.sign_as.includes('other') && !r.sign_as_label.trim()) e[`r${i}.sign_as`] = 'Escreva o papel desta pessoa.';
    });
    if (!form.recipients.length) e.recipients = 'Adicione pelo menos um destinatário.';
    errors.value = e;
    return !Object.keys(e).length;
}
function payload(extra: Record<string, boolean>) {
    return {
        ...form,
        recipients: form.recipients.map((r) => {
            const auth = signs(r) ? r.auth_method : null;
            return {
                id: r.id, type: r.type, name: r.name || null, role_name: r.role_name || null, routing_order: r.routing_order,
                private_message: r.private_message || null,
                // Uma forma de envio por destinatário: e-mail ou celular (WhatsApp ou SMS). O celular também vai quando o
                // token de assinatura é por SMS ou WhatsApp (o mesmo número; convites seguem pela forma de envio).
                channel: r.channel,
                email: r.channel === 'email' ? r.email || null : null,
                phone: r.channel !== 'email' || auth === 'sms' || auth === 'whatsapp' ? r.phone.trim() || null : null,
                auth_method: auth,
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
                ...(r.access_code?.trim() ? { access_code: r.access_code.trim() } : r.clearCode ? { access_code: null } : {}),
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
    if (keys.some((k) => k === 'recipients' || /^r(ecipients\.)?\d+\./.test(k))) sections.recipients = true;
    if (keys.includes('subject') || keys.includes('message')) sections.message = true;
    keys.forEach((k) => {
        const m = k.match(/^(?:r|recipients\.)(\d+)\.(access_code|private_message)$/);
        if (m && form.recipients[Number(m[1])]) form.recipients[Number(m[1])].showOptions = true;
    });
    await nextTick();
    // A seção abre com animação: espera ela abrir para rolar até o campo.
    setTimeout(() => {
        const el = document.querySelector<HTMLElement>('[aria-invalid="true"]') ?? document.querySelector<HTMLElement>('.ods-error');
        scrollToElement(el, 'center');
        if (el && el.matches('input, textarea, select, button')) el.focus({ preventScroll: true });
    }, 250);
}
function save(send: boolean, confirmed = false) {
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
    router.put(route('envelopes.update', props.envelope.id), payload(send ? { send: true } : { close: true }) as any, {
        onError: (errs) => {
            errors.value = errs as Record<string, string>;
            toast(Object.values(errs)[0] as string, 'error');
            void focusFirstError();
        },
        onFinish: () => (saving.value = false),
    });
}
function discard() {
    // O servidor redireciona para a lista (de envelopes ou de modelos) com o toast de "Desfazer".
    router.delete(route('envelopes.destroy', props.envelope.id));
}
// ---------------------------------------------------------------- WhatsApp e SMS da plataforma
const whatsappOn = computed(() => !isTemplate && !!props.whatsapp?.available);
const smsOn = computed(() => !isTemplate && !!props.sms?.available);
/** A cota do mês só aparece quando alguém recebe ou confirma por aquele canal. */
const usesWhatsApp = computed(() => form.recipients.some((r) => r.channel === 'whatsapp' || (signs(r) && r.auth_method === 'whatsapp')));
const usesSms = computed(() => form.recipients.some((r) => r.channel === 'sms' || (signs(r) && r.auth_method === 'sms')));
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
const channelOptions = (r: RecipientForm) => [
    { value: 'email', label: 'E-mail', icon: Mail },
    ...((whatsappOn.value && props.whatsapp?.invite) || r.channel === 'whatsapp' ? [{ value: 'whatsapp', label: 'WhatsApp', icon: WhatsAppIcon }] : []),
    ...((smsOn.value && props.sms?.invite) || r.channel === 'sms' ? [{ value: 'sms', label: 'SMS', icon: MessageSquareText }] : []),
];
function setChannel(r: RecipientForm, v?: string | number | null) {
    r.channel = v === 'whatsapp' || v === 'sms' ? v : 'email';
}
// ---------------------------------------------------------------- forma de autenticação
const signs = (r: RecipientForm) => r.type === 'signer' || r.type === 'in_person_signer';
/** Uma linha embaixo da forma de autenticação: o que a pessoa faz para assinar. */
const AUTH_HELP: Record<AuthMethod, string> = {
    link: 'Assina pelo link pessoal, sem outra confirmação.',
    email: 'Confirma com um código de 6 dígitos enviado por e-mail.',
    signature: 'Desenha a assinatura na tela, com o dedo ou o mouse.',
    sms: 'Confirma com um código de 6 dígitos enviado por SMS.',
    whatsapp: 'Confirma com um código de 6 dígitos enviado pelo WhatsApp.',
    document: 'Fotografa a frente e o verso de um documento com foto.',
    selfie: 'Tira uma selfie segurando um documento com foto.',
};
/** Token por e-mail vai para o e-mail da forma de envio: quem recebe pelo celular não tem e-mail no envelope. */
const emailTokenBlocked = (r: RecipientForm) => !isTemplate && r.channel !== 'email';
/** Formas indisponíveis aparecem desativadas (o motivo fica na dica); a já escolhida continua na lista. */
const authOptions = (r: RecipientForm) =>
    (Object.keys(props.authMethods) as AuthMethod[]).map((k) => {
        const off = !props.authMethods[k].available || (k === 'email' && emailTokenBlocked(r));
        return {
            value: k,
            label: props.authMethods[k].label + (!props.authMethods[k].available ? ' (indisponível)' : k === 'email' && emailTokenBlocked(r) ? ' (só com envio por e-mail)' : ''),
            icon: AUTH_ICONS[k],
            disabled: off && r.auth_method !== k,
        };
    });
const unavailableAuth = computed(() => (Object.keys(props.authMethods) as AuthMethod[]).filter((k) => !props.authMethods[k].available));
const authTooltip = computed(() =>
    ['A assinatura vai para a trilha de assinaturas anexada ao fim do documento; não é preciso posicionar campos.', ...unavailableAuth.value.map((k) => `${props.authMethods[k].label}: ${props.authMethods[k].reason}`)].join(' '),
);
/** Token por SMS ou WhatsApp para quem recebe por e-mail: pede o celular ao lado (com WhatsApp/SMS, vale o mesmo número). */
const needsAuthPhone = (r: RecipientForm) => signs(r) && (r.auth_method === 'sms' || r.auth_method === 'whatsapp') && r.channel === 'email';
const AUTH_KEYS: AuthMethod[] = ['link', 'signature', 'email', 'sms', 'whatsapp', 'document', 'selfie'];
function setAuth(r: RecipientForm, v?: string | number | null) {
    r.auth_method = AUTH_KEYS.includes(v as AuthMethod) ? (v as AuthMethod) : 'signature';
}
// ---------------------------------------------------------------- papel na assinatura ("assinar como")
const ROLE_KIND = Object.fromEntries(props.signAsOptions.map((o) => [o.value, o.kind]));
const isAction = (v?: string) => !!v && ROLE_KIND[v] !== undefined && ROLE_KIND[v] !== 'sign';
/**
 * Campo Papel: "Assinar" (sem papel, o placeholder), as qualificações, as ações e, no fim, quem não assina (recebe uma
 * cópia ou só visualiza), que antes era um campo Tipo à parte.
 */
const AS_CC = 'type:cc';
const AS_VIEWER = 'type:viewer';
const firstRoleOptions = computed(() => [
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
        if (!signs(r)) r.type = 'signer';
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
// ---------------------------------------------------------------- "Mais opções" de cada destinatário
/** Resumo do que está ligado, ao lado de "Mais opções" fechado. */
const optionChips = (r: RecipientForm) =>
    [
        signs(r) && (r.require_tax_id || isWitness(r)) ? 'Pede CPF' : null,
        signs(r) && r.initials ? 'Rubrica' : null,
        signs(r) && r.attachment_requests.length ? (r.attachment_requests.length === 1 ? '1 documento pedido' : `${r.attachment_requests.length} documentos pedidos`) : null,
        r.access_code || (r.has_access_code && !r.clearCode) ? 'Código de acesso' : null,
        r.private_message.trim() ? 'Mensagem privada' : null,
    ].filter((c): c is string => !!c);
/** Abre sozinho quando há erro num campo de dentro (o código de acesso, por exemplo). */
const optionsOpen = (r: RecipientForm, i: number) => r.showOptions || !!errors.value[`recipients.${i}.access_code`] || !!errors.value[`recipients.${i}.private_message`];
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
</script>

<template>
    <Head :title="isTemplate ? 'Modelo' : 'Preparar envelope'" />
    <FocusLayout :steps="steps" :current="0" @close="save(false)">
        <template #actions>
            <!-- O envelope em correção já foi enviado: não é rascunho e o servidor só o exclui depois de anulado. -->
            <UiButton v-if="envelope.status !== 'correct'" variant="secondary-danger" :aria-label="discardLabel" :disabled="saving" @click="discard"><Trash2 :size="20" /><span class="hidden sm:inline">{{ discardLabel }}</span></UiButton>
            <UiButton variant="accent" :loading="saving" @click="save(true)"><Send v-if="!isTemplate" :size="20" />{{ sendLabel }}</UiButton>
        </template>

        <div class="h-full overflow-y-auto">
            <div class="ods-frame py-6 lg:py-8">
                <UiAlert v-if="envelope.status === 'correct'" tone="accent" class="mb-6" title="Corrigindo um envelope enviado">
                    Ninguém consegue assinar enquanto a correção está aberta.<template v-if="documentsLocked"> Quem já assinou e os documentos ficam como estão.</template><template v-else-if="keptSignatures.length"> Quem já assinou fica como está.</template> Ao enviar as correções, quem ainda não assinou recebe um novo convite.
                </UiAlert>
                <UiAlert v-if="errors.envelope" tone="danger" class="mb-6" title="Não foi possível enviar">{{ errors.envelope }}</UiAlert>
                <!-- Limite do mês: só quando faltam poucos (o administrador vê o caminho para resolver). -->
                <UiAlert v-if="quota !== null" :tone="quota === 0 ? 'danger' : 'warning'" class="mb-6" :title="quota === 0 ? 'Os envelopes do mês acabaram' : quota === 1 ? 'Resta 1 envelope neste mês' : `Restam ${quota} envelopes neste mês`">
                    {{ quota === 0 ? 'O plano da conta não tem mais envelopes neste mês.' : 'O plano da conta está perto do limite do mês.' }}
                    <template v-if="!admin"> Fale com o administrador da conta.</template>
                    <!-- O administrador vai direto aos planos (abre em outra aba: o rascunho continua aqui). -->
                    <template v-if="admin" #action>
                        <a :href="route('settings.plan')" target="_blank" rel="noopener" class="shrink-0 font-medium text-accent-600 hover:underline">Ver planos<span class="sr-only"> (abre em outra aba)</span></a>
                    </template>
                </UiAlert>

                <section v-if="isTemplate" class="mb-6 grid grid-cols-1 gap-4 ods-panel p-6 md:grid-cols-2">
                    <UiInput id="tname" v-model="form.template_name" label="Nome do modelo" required maxlength="150" :error="errors.template_name" />
                    <UiInput id="tdesc" v-model="form.template_description" label="Descrição (opcional)" maxlength="1000" />
                </section>

                <!-- Documentos -->
                <section class="border-b border-ink-300 pb-6">
                    <button type="button" class="flex w-full items-center justify-between py-4 text-left" :aria-expanded="sections.docs" aria-controls="secao-docs" @click="sections.docs = !sections.docs">
                        <h2 class="ods-section-title">Adicionar documentos</h2><ChevronDown :size="24" class="shrink-0 transition-transform duration-200" :class="{ 'rotate-180': sections.docs }" />
                    </button>
                    <UiCollapse id="secao-docs" :open="sections.docs">
                        <div class="space-y-3">
                            <!-- Uma linha por documento, com o nome inteiro: abre o PDF, muda a ordem ou exclui -->
                            <ul v-if="documents.length" class="divide-y divide-linha-tabela ods-panel">
                                <li v-for="(d, i) in documents" :key="d.id" class="flex items-center gap-3 px-3 py-3 sm:px-4">
                                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-sm bg-ink-050"><FileText :size="20" class="text-ink-500" aria-hidden="true" /></span>
                                    <div class="min-w-0 flex-1">
                                        <a :href="d.url" target="_blank" rel="noopener" class="block font-medium [overflow-wrap:anywhere] hover:underline">{{ d.name }}<span class="sr-only"> (abre em outra aba)</span></a>
                                        <p class="text-xs text-ink-700">{{ d.pages }} {{ d.pages === 1 ? 'página' : 'páginas' }} · {{ bytes(d.size) }}</p>
                                    </div>
                                    <p v-if="documentsLocked" v-tooltip="'Já há assinaturas: para trocar um documento, anule o envelope e envie uma cópia corrigida.'" class="flex shrink-0 items-center gap-1.5 text-xs text-ink-700"><Lock :size="16" class="shrink-0 text-ink-500" aria-hidden="true" />Assinado, não muda</p>
                                    <div v-else class="flex shrink-0 items-center">
                                        <template v-if="documents.length > 1">
                                            <button type="button" class="rounded-sm p-2 hover:bg-ink-050 disabled:opacity-30" :disabled="i === 0" :aria-label="`Mover ${d.name} para cima`" v-tooltip="'Mover para cima'" @click="moveDoc(i, -1)"><ArrowUp :size="20" /></button>
                                            <button type="button" class="rounded-sm p-2 hover:bg-ink-050 disabled:opacity-30" :disabled="i === documents.length - 1" :aria-label="`Mover ${d.name} para baixo`" v-tooltip="'Mover para baixo'" @click="moveDoc(i, 1)"><ArrowDown :size="20" /></button>
                                        </template>
                                        <button type="button" class="rounded-sm p-2 text-danger-600 hover:bg-danger-100" :aria-label="`Excluir ${d.name}`" v-tooltip="'Excluir'" @click="removeDoc(d)"><Trash2 :size="20" /></button>
                                    </div>
                                </li>
                            </ul>
                            <!-- Área de envio: grande enquanto não há documento; depois, uma faixa para carregar mais -->
                            <label
                                v-if="!documentsLocked"
                                class="flex items-center justify-center rounded-lg border-2 border-dashed text-center transition-colors"
                                :class="[
                                    dragOver ? 'border-accent-600 bg-accent-100' : 'border-ink-300 bg-ink-050 hover:border-ink-500',
                                    documents.length ? 'min-h-[72px] flex-wrap gap-x-3 gap-y-2 px-4 py-3' : 'min-h-[230px] flex-col gap-3 p-6',
                                ]"
                                @dragover.prevent="dragOver = true"
                                @dragleave.prevent="dragOver = false"
                                @drop.prevent="upload($event.dataTransfer?.files ?? null)"
                            >
                                <UiSpinner v-if="uploading" :size="documents.length ? 'md' : 'lg'" />
                                <template v-else-if="documents.length">
                                    <Upload :size="20" class="shrink-0 text-ink-700" aria-hidden="true" />
                                    <span class="hidden sm:inline">Arraste mais arquivos aqui ou</span>
                                    <!-- O visual do botão do kit (a área toda é o rótulo do campo de arquivo, por isso não é um <button>). -->
                                    <span class="ods-button ods-button--primary ods-button--sm">Carregar<span class="sm:hidden">&nbsp;mais documentos</span></span>
                                    <span class="hidden text-xs text-ink-700 md:inline">PDF, imagens{{ docxEnabled ? ', DOCX' : '' }} · até 25 MB{{ !docxEnabled && locked('docx_conversion') ? ` · Word no plano ${locked('docx_conversion')}` : '' }}</span>
                                </template>
                                <template v-else>
                                    <span class="flex h-12 w-12 items-center justify-center rounded-sm bg-ink-100"><Upload :size="24" /></span>
                                    <span>Arraste os arquivos aqui ou</span>
                                    <span class="ods-button ods-button--primary ods-button--md">Carregar</span>
                                    <span class="text-xs text-ink-700">PDF, imagens{{ docxEnabled ? ', DOCX' : '' }} · até 25 MB{{ !docxEnabled && locked('docx_conversion') ? ` · Word no plano ${locked('docx_conversion')}` : '' }}</span>
                                </template>
                                <input type="file" class="sr-only" multiple :accept="accept" @change="upload(($event.target as HTMLInputElement).files)" />
                            </label>
                            <p v-if="errors.documents" class="ods-error">{{ errors.documents }}</p>
                        </div>
                    </UiCollapse>
                </section>

                <!-- Destinatários -->
                <section class="border-b border-ink-300 pb-6">
                    <button type="button" class="flex w-full items-center justify-between py-4 text-left" :aria-expanded="sections.recipients" aria-controls="secao-recipients" @click="sections.recipients = !sections.recipients">
                        <h2 class="ods-section-title">Adicionar destinatários</h2><ChevronDown :size="24" class="shrink-0 transition-transform duration-200" :class="{ 'rotate-180': sections.recipients }" />
                    </button>
                    <UiCollapse id="secao-recipients" :open="sections.recipients">
                        <div class="space-y-4">
                            <div class="flex flex-wrap gap-6">
                                <UiCheckbox v-if="!isTemplate" v-model="onlySigner" label="Sou o único signatário" />
                                <UiCheckbox v-model="form.signing_order_enabled" label="Definir a ordem de assinatura" @update:model-value="(v?: boolean) => { if (!v) form.recipients.forEach((r) => (r.routing_order = 1)); }" />
                            </div>
                            <div v-for="(r, i) in form.recipients" :key="r.key" class="relative flex ods-panel" :aria-label="r.name || `Destinatário ${i + 1}`" role="group">
                                <div class="w-2 shrink-0 rounded-l-lg" :style="{ background: tokens.color.recipientBorder[i % tokens.color.recipientBorder.length] }" />
                                <!-- Correção: quem já assinou aparece resumido, sem campos (fica como está) -->
                                <div v-if="r.locked" class="flex min-w-0 flex-1 flex-wrap items-center gap-x-4 gap-y-2 p-4 sm:px-5">
                                    <span v-if="form.signing_order_enabled" v-tooltip="'Ordem de assinatura'" class="flex h-8 w-8 shrink-0 items-center justify-center rounded-canto-sm bg-ink-050 text-sm font-medium tabular-nums">{{ r.routing_order }}</span>
                                    <div class="min-w-[12rem] flex-1">
                                        <p class="truncate font-medium" v-tooltip.truncated="r.name">{{ r.name }}</p>
                                        <p class="truncate text-sm text-ink-700" v-tooltip.truncated="lockedDetails(r)">{{ lockedDetails(r) }}</p>
                                    </div>
                                    <UiBadge :tone="lockedStatus(r) === 'declined' ? 'rascunho' : 'selo'"><Lock :size="16" aria-hidden="true" />{{ lockedLabel(r) }}</UiBadge>
                                </div>
                                <div v-else class="min-w-0 flex-1 p-4 sm:p-5">
                                    <!-- No celular, a ordem fica acima dos campos e o X no canto: os campos usam a largura toda -->
                                    <div class="flex flex-col gap-4 sm:flex-row sm:items-start">
                                        <div v-if="form.signing_order_enabled" class="w-24 shrink-0 sm:w-20">
                                            <UiInput v-model.number="r.routing_order" label="Ordem" type="number" :min="orderFloor" max="50" @change="() => { if (r.routing_order < orderFloor) r.routing_order = orderFloor; sortRecipients(); }" />
                                        </div>
                                        <div class="@container/recipient min-w-0 flex-1 space-y-4">
                                            <!-- Envelope de um modelo: a função de cada pessoa (Locatário, Fiador) no topo do cartão. -->
                                            <p v-if="!isTemplate && r.role_name" class="-mb-1 font-sans text-xs font-semibold tracking-wide text-ink-700 uppercase">{{ r.role_name }}</p>
                                            <!--
                                                Os quatro campos essenciais numa grade de duas colunas, alinhados: quem é e por onde recebe o
                                                convite; como participa e como confirma a assinatura. O resto fica em "Mais opções".
                                            -->
                                            <div class="grid grid-cols-1 gap-x-3 gap-y-4 @min-[44rem]/recipient:grid-cols-[minmax(0,4fr)_minmax(0,5fr)]">
                                                <!-- No modelo: a função e, embaixo, o nome de quem já é conhecido (opcional) -->
                                                <div v-if="isTemplate" class="space-y-4">
                                                    <UiInput v-model="r.role_name" label="Função" required placeholder="Ex.: Cliente, Testemunha" :error="errors[`r${i}.role_name`]" />
                                                    <UiAutocomplete :id="`rname-${r.key}`" v-model="r.name" label="Nome (opcional)" :fetcher="fetchContacts" @select="(s) => pickContact(r, s)" />
                                                </div>
                                                <div v-else @focusout="autoLink(r)">
                                                    <UiAutocomplete
                                                        :id="`rname-${r.key}`"
                                                        v-model="r.name"
                                                        label="Nome"
                                                        required
                                                        :fetcher="fetchContacts"
                                                        :error="errors[`r${i}.name`] || errors[`recipients.${i}.name`]"
                                                        @select="(s) => pickContact(r, s)"
                                                    />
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
                                                        <div class="min-w-0 flex-1">
                                                            <UiPhoneInput
                                                                v-if="r.channel === 'whatsapp' || r.channel === 'sms'"
                                                                v-model="r.phone"
                                                                :aria-label="r.channel === 'sms' ? 'Celular (SMS)' : 'Celular (WhatsApp)'"
                                                                :error="errors[`r${i}.phone`] || errors[`recipients.${i}.phone`]"
                                                            />
                                                            <UiInput
                                                                v-else
                                                                v-model="r.email"
                                                                type="email"
                                                                aria-label="E-mail"
                                                                placeholder="nome@empresa.com.br"
                                                                :error="errors[`r${i}.email`] || errors[`recipients.${i}.email`]"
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
                                                    <div class="space-y-2">
                                                        <div v-for="(role, ri) in (signs(r) && r.sign_as.length ? r.sign_as : [''])" :key="`${r.key}-role-${ri}`" class="flex items-start gap-1.5">
                                                            <UiSelect
                                                                :id="`rrole-${r.key}-${ri}`"
                                                                :model-value="ri === 0 ? firstRoleValue(r) : role || null"
                                                                class="min-w-0 flex-1"
                                                                :options="ri === 0 ? firstRoleOptions : moreRoleOptions(r, ri)"
                                                                :placeholder="ri === 0 ? 'Assinar' : 'Escolha o papel'"
                                                                :aria-label="ri === 0 ? 'Papel' : `Papel ${ri + 1}`"
                                                                :error="ri === 0 ? errors[`r${i}.sign_as`] : undefined"
                                                                @update:model-value="(v) => setRole(r, ri, v)"
                                                            />
                                                            <button v-if="ri > 0" type="button" class="ods-hit mt-1 shrink-0 rounded-sm p-1 text-ink-700 hover:bg-ink-050" :aria-label="`Tirar o papel ${ri + 1}`" @click="removeRole(r, ri)"><X :size="20" /></button>
                                                        </div>
                                                        <UiInput v-if="signs(r) && r.sign_as.includes('other')" :id="`rrole-other-${r.key}`" v-model="r.sign_as_label" aria-label="Qual papel?" placeholder="Qual papel? Ex.: Síndico" maxlength="60" />
                                                        <button v-if="signs(r) && canAddRole(r)" type="button" class="inline-flex items-center gap-1 text-sm text-accent-600 hover:underline" @click="addRole(r)"><Plus :size="16" aria-hidden="true" />Adicionar papel</button>
                                                    </div>
                                                </div>
                                                <!-- Forma de autenticação (mesmo formato da forma de envio): só para quem assina -->
                                                <div v-if="signs(r)" class="ods-field-group min-w-0" role="group" :aria-labelledby="`rauth-${r.key}`">
                                                    <div class="ods-label ods-label-row">
                                                        <label :id="`rauth-${r.key}`" :for="`rauth-${r.key}-control`">Forma de autenticação<span v-if="!isTemplate" class="text-danger-600" aria-hidden="true"> *</span></label>
                                                        <UiInfoTip label="Sobre a forma de autenticação" :text="authTooltip" />
                                                    </div>
                                                    <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:gap-2.5">
                                                        <UiSelect
                                                            :id="`rauth-${r.key}-control`"
                                                            :model-value="r.auth_method"
                                                            :class="needsAuthPhone(r) ? 'w-full shrink-0 sm:w-[200px]' : 'w-full'"
                                                            :options="authOptions(r)"
                                                            aria-label="Forma de autenticação"
                                                            :required="!isTemplate"
                                                            :error="errors[`r${i}.auth`] || errors[`recipients.${i}.auth_method`]"
                                                            @update:model-value="(v) => setAuth(r, v)"
                                                        />
                                                        <div v-if="needsAuthPhone(r)" class="min-w-0 flex-1">
                                                            <UiPhoneInput
                                                                v-model="r.phone"
                                                                :aria-label="r.auth_method === 'sms' ? 'Celular que recebe o código por SMS' : 'Celular que recebe o código pelo WhatsApp'"
                                                                :error="errors[`r${i}.auth_phone`] || errors[`recipients.${i}.phone`]"
                                                            />
                                                        </div>
                                                    </div>
                                                    <p class="ods-help mt-1">{{ AUTH_HELP[r.auth_method] }}<template v-if="(r.auth_method === 'sms' || r.auth_method === 'whatsapp') && r.channel !== 'email'"> Vai para o mesmo celular do convite.</template></p>
                                                </div>
                                            </div>

                                            <!-- Mais opções: o que é opcional fica recolhido, com o resumo do que está ligado -->
                                            <div>
                                                <div class="flex flex-wrap items-center gap-2">
                                                    <button type="button" class="inline-flex items-center gap-1 text-sm font-medium text-accent-600 hover:underline" :aria-expanded="optionsOpen(r, i)" :aria-controls="`ropts-${r.key}`" @click="r.showOptions = !optionsOpen(r, i)">
                                                        <ChevronDown :size="18" class="shrink-0 transition-transform duration-200" :class="{ 'rotate-180': optionsOpen(r, i) }" aria-hidden="true" />{{ optionsOpen(r, i) ? 'Menos opções' : 'Mais opções' }}
                                                    </button>
                                                    <template v-if="!optionsOpen(r, i)">
                                                        <span v-for="c in optionChips(r)" :key="c" class="inline-flex h-7 items-center rounded-sm bg-ink-050 px-2.5 text-xs text-ink-700">{{ c }}</span>
                                                    </template>
                                                </div>
                                                <div v-if="optionsOpen(r, i)" :id="`ropts-${r.key}`" class="mt-3 space-y-4 border-l-2 border-ink-100 pl-4">
                                                    <template v-if="signs(r)">
                                                        <!-- CPF ou CNPJ antes de assinar: marcado por padrão; desmarque para quem não tem CPF (estrangeiro, por exemplo). Testemunha sempre informa. -->
                                                        <div>
                                                            <UiCheckbox
                                                                :model-value="r.require_tax_id || isWitness(r)"
                                                                label="Pedir CPF ou CNPJ antes de assinar"
                                                                :description="isWitness(r) ? 'Sempre pedido para testemunhas.' : 'O número vai para a trilha de assinaturas.'"
                                                                :disabled="isWitness(r)"
                                                                @update:model-value="(v?: boolean) => (r.require_tax_id = !!v)"
                                                            />
                                                        </div>
                                                        <!-- Rubrica: confirmada junto com a assinatura; as iniciais saem no canto de cada página do documento assinado -->
                                                        <div><UiCheckbox v-model="r.initials" label="Rubricar todas as páginas" description="As iniciais saem no canto de cada página do documento assinado." /></div>
                                                        <!-- Documentos pedidos a quem assina (RG, comprovante de residência...), enviados antes de assinar -->
                                                        <p v-if="!attachmentsEnabled && !r.attachment_requests.length && locked('signer_attachments')" class="flex items-center gap-1.5 text-sm text-ink-700">
                                                            <Lock :size="18" class="shrink-0 text-ink-500" aria-hidden="true" />Pedir documentos a quem assina faz parte do plano {{ locked('signer_attachments') }}.
                                                        </p>
                                                        <div v-if="attachmentsEnabled || r.attachment_requests.length">
                                                            <p class="text-sm font-medium">Documentos pedidos</p>
                                                            <ul v-if="r.attachment_requests.length" class="mt-1.5 flex flex-wrap gap-1.5">
                                                                <li v-for="a in r.attachment_requests" :key="a.id ?? a.name" class="inline-flex min-h-8 items-center gap-1.5 rounded-sm bg-ink-050 px-3 py-1 text-sm">
                                                                    {{ a.name }}<span v-if="!a.required" class="text-xs text-ink-700">(opcional)</span>
                                                                </li>
                                                            </ul>
                                                            <button type="button" class="mt-1.5 inline-flex items-center gap-1.5 text-sm text-accent-600 hover:underline" @click="openDocs(r)">
                                                                <FilePlus2 :size="18" aria-hidden="true" />{{ r.attachment_requests.length ? 'Alterar documentos pedidos' : 'Pedir documentos (RG, comprovante…)' }}
                                                            </button>
                                                        </div>
                                                    </template>
                                                    <p v-if="!showCode(r) && locked('access_code')" class="flex items-center gap-1.5 text-sm text-ink-700">
                                                        <Lock :size="18" class="shrink-0 text-ink-500" aria-hidden="true" />O código de acesso faz parte do plano {{ locked('access_code') }}.
                                                    </p>
                                                    <div v-if="showCode(r)" class="max-w-xs">
                                                        <div class="mb-1 flex items-center gap-1.5">
                                                            <label :for="`rcode-${r.key}`" class="text-sm leading-6 font-medium">Código de acesso</label>
                                                            <UiInfoTip label="Sobre o código de acesso" text="O destinatário precisa digitar este código para abrir o documento. Combine o código com ele." />
                                                        </div>
                                                        <UiInput
                                                            :id="`rcode-${r.key}`"
                                                            v-model="r.access_code"
                                                            autocomplete="off"
                                                            maxlength="50"
                                                            :disabled="!accessCodeEnabled"
                                                            :error="errors[`recipients.${i}.access_code`]"
                                                            :help="accessCodeEnabled ? undefined : r.clearCode ? 'O código será removido ao salvar.' : 'Seu plano não permite definir ou trocar o código; você pode removê-lo.'"
                                                            :placeholder="r.has_access_code && !r.clearCode ? '•••••• (manter atual)' : 'Opcional'"
                                                        />
                                                        <button v-if="r.has_access_code && !r.clearCode && !r.access_code" type="button" class="mt-1 text-xs text-accent-600 hover:underline" @click="r.clearCode = true">Remover código</button>
                                                    </div>
                                                    <div class="max-w-[700px]">
                                                        <UiInput :id="`rmsg-${r.key}`" v-model="r.private_message" label="Mensagem privada (opcional)" maxlength="1000" placeholder="Só esta pessoa vê, no convite e na página de assinatura" :error="errors[`recipients.${i}.private_message`]" />
                                                    </div>
                                                    <!-- Agenda de contatos: quem veio dela fica ligado (o CPF ou CNPJ digitado ao assinar vai para o contato); quem não está entra no envio, com a opção marcada. -->
                                                    <template v-if="contactsOn">
                                                        <p v-if="linked(r)" class="flex items-center gap-1.5 text-sm text-ink-700"><Contact :size="18" class="shrink-0 text-ink-500" aria-hidden="true" />Já está nos contatos</p>
                                                        <div v-else-if="!isSelf(r)"><UiCheckbox v-model="r.save_contact" label="Adicionar aos contatos" description="No envio, a pessoa entra na agenda da conta." /></div>
                                                    </template>
                                                </div>
                                            </div>
                                        </div>
                                        <button v-if="form.recipients.length > 1" type="button" class="absolute top-2 right-2 shrink-0 rounded-sm p-2 text-ink-700 hover:bg-ink-050 sm:static sm:mt-7" :aria-label="`Remover destinatário ${i + 1}`" @click="removeRecipient(i)"><X :size="20" /></button>
                                    </div>
                                </div>
                            </div>
                            <p v-if="errors.recipients" class="ods-error">{{ errors.recipients }}</p>
                            <p v-if="whatsappOn && whatsapp && whatsapp.limit !== null && usesWhatsApp" class="text-xs text-ink-700">WhatsApp do seu plano: {{ whatsapp.used }} de {{ whatsapp.limit }} mensagens usadas neste mês{{ whatsapp.remaining === 0 ? ' (esgotado: os avisos seguem só por e-mail)' : '' }}.</p>
                            <p v-if="smsOn && sms && sms.limit !== null && usesSms" class="text-xs text-ink-700">SMS do seu plano: {{ sms.used }} de {{ sms.limit }} usados neste mês{{ sms.remaining === 0 ? ' (esgotado: novos envios por SMS ficam indisponíveis até o próximo mês)' : '' }}.</p>
                            <div class="flex flex-wrap gap-2">
                                <UiButton variant="secondary" @click="addRecipient"><UserPlus :size="20" />Adicionar destinatário</UiButton>
                                <UiButton v-if="!isTemplate && !meIncluded && !onlySigner" variant="ghost" @click="addMe">Incluir-me</UiButton>
                            </div>
                        </div>
                    </UiCollapse>
                </section>

                <!-- Mensagem -->
                <section class="pb-10">
                    <button type="button" class="flex w-full items-center justify-between py-4 text-left" :aria-expanded="sections.message" aria-controls="secao-message" @click="sections.message = !sections.message">
                        <h2 class="ods-section-title">Adicionar mensagem</h2><ChevronDown :size="24" class="shrink-0 transition-transform duration-200" :class="{ 'rotate-180': sections.message }" />
                    </button>
                    <UiCollapse id="secao-message" :open="sections.message">
                        <div class="space-y-4">
                            <UiInput id="subject" v-model="form.subject" label="Assunto" :required="!isTemplate" maxlength="100" :counter="100" :error="errors.subject" />
                            <UiTextarea id="message" v-model="form.message" label="Mensagem" maxlength="10000" :counter="10000" :rows="5" placeholder="Escreva uma mensagem para os destinatários" />
                            <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
                                <UiSelect v-model="form.category" label="Categoria" :options="categories.map((c) => ({ value: c, label: c }))" placeholder="-- Selecione --" />
                                <!-- Lembretes e expiração: o resumo do que vale, e a janela para mudar -->
                                <div>
                                    <span class="ods-label" aria-hidden="true">Lembretes e expiração</span>
                                    <!-- ods-field: a altura, o raio e a borda dos campos, alinhado à Categoria ao lado. -->
                                    <button
                                        type="button"
                                        class="ods-field flex w-full items-center gap-2 border border-control-edge bg-surface px-3 text-left"
                                        :aria-label="`Lembretes e expiração: ${remindersSummary}. Alterar`"
                                        @click="advanced = true"
                                    >
                                        <Clock :size="20" class="shrink-0 text-ink-500" aria-hidden="true" />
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
            <div class="-my-4 divide-y divide-linha-tabela">
                <p v-if="!remindersEnabled && locked('reminders')" class="flex items-center gap-2 py-4 text-sm text-ink-700">
                    <Lock :size="18" class="shrink-0" aria-hidden="true" />Lembretes automáticos fazem parte do plano {{ locked('reminders') }}.
                </p>
                <div v-if="remindersEnabled" class="py-4">
                    <UiSwitch
                        v-model="form.reminder_enabled"
                        label="Lembretes automáticos"
                        description="Quem ainda não assinou recebe um lembrete pela forma de envio, até assinar ou recusar."
                    />
                    <div v-if="form.reminder_enabled" class="mt-3 grid grid-cols-2 gap-3 sm:pl-12">
                        <UiInput id="adv-reminder-delay" v-model.number="form.reminder_delay_days" type="number" min="1" max="60" inputmode="numeric" label="Primeiro após (dias)" />
                        <UiInput id="adv-reminder-frequency" v-model.number="form.reminder_frequency_days" type="number" min="1" max="60" inputmode="numeric" label="Repetir a cada (dias)" />
                    </div>
                </div>
                <div class="py-4">
                    <UiSwitch v-model="form.expire_enabled" label="Prazo de validade" description="Depois do prazo, os destinatários não conseguem ver nem assinar." />
                    <div v-if="form.expire_enabled" class="mt-3 grid grid-cols-2 gap-3 sm:pl-12">
                        <UiInput id="adv-expire-days" v-model.number="form.expire_after_days" type="number" min="1" max="365" inputmode="numeric" label="Expira após (dias)" />
                        <UiInput id="adv-expire-warn" v-model.number="form.expire_warn_days" type="number" min="0" max="60" inputmode="numeric" label="Avisar antes (dias)" help="0 desliga o aviso." />
                    </div>
                </div>
            </div>
            <template #footer><UiButton variant="primary" @click="advanced = false">Concluir</UiButton></template>
        </UiModal>

        <!-- Documentos pedidos a quem assina: as sugestões entram com um clique; cada documento numa linha -->
        <UiModal v-model:open="docsOpen" :title="`Documentos pedidos a ${docsFor?.name || 'quem assina'}`" size="md">
            <p class="text-sm text-ink-700">A pessoa envia os documentos antes de assinar, em PDF, JPG ou PNG. Só você e os administradores da conta abrem os arquivos.</p>
            <!-- Sem a funcionalidade no plano: os pedidos que vieram do modelo ou da cópia ficam como estão ou saem -->
            <UiAlert v-if="!attachmentsEnabled" tone="warning" class="mt-3">O plano da conta não inclui pedir documentos. Você pode manter ou tirar os que vieram do modelo ou da cópia.</UiAlert>
            <div v-if="attachmentsEnabled && unusedSuggestions.length && docsDraft.length < MAX_REQUESTS" class="mt-4">
                <p class="text-sm font-medium">Sugestões</p>
                <div class="mt-2 flex flex-wrap gap-1.5">
                    <button v-for="sg in unusedSuggestions" :key="sg" type="button" class="inline-flex h-8 items-center gap-1 rounded-sm bg-ink-050 px-3 text-sm hover:bg-ink-100" @click="addDocRequest(sg)"><Plus :size="16" aria-hidden="true" />{{ sg }}</button>
                </div>
            </div>
            <ul v-if="docsDraft.length" class="mt-4 divide-y divide-linha-tabela border-y border-linha-tabela">
                <li v-for="(a, ai) in docsDraft" :key="ai" class="py-3">
                    <!-- No celular, o nome na largura toda e, embaixo, Obrigatório e a lixeira -->
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                        <div class="min-w-[15rem] flex-1"><UiInput :id="`doc-name-${ai}`" v-model="a.name" aria-label="Nome do documento" maxlength="80" placeholder="Ex.: Comprovante de residência" :disabled="!attachmentsEnabled" /></div>
                        <UiCheckbox v-model="a.required" label="Obrigatório" :disabled="!attachmentsEnabled" />
                        <button type="button" class="ml-auto shrink-0 rounded-sm p-2 text-ink-700 hover:bg-ink-050 sm:ml-0" :aria-label="`Tirar ${a.name || 'este documento'}`" @click="docsDraft.splice(ai, 1)"><Trash2 :size="20" /></button>
                    </div>
                    <div v-if="a.help || a.showHelp" class="mt-2 sm:mr-12"><UiInput :id="`doc-help-${ai}`" v-model="a.help" aria-label="Instrução para a pessoa" maxlength="200" placeholder="Instrução (opcional). Ex.: dos últimos 3 meses" :disabled="!attachmentsEnabled" /></div>
                    <button v-else-if="attachmentsEnabled" type="button" class="mt-1 text-xs text-accent-600 hover:underline" @click="a.showHelp = true">Adicionar instrução</button>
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
                    <p>Ao enviar, {{ willInvite.length === 1 ? 'esta pessoa recebe' : 'estas pessoas recebem' }} um novo convite agora (o link anterior deixa de valer):</p>
                    <ul class="list-disc space-y-1 pl-5">
                        <li v-for="r in willInvite" :key="r.key"><b>{{ r.name || 'Sem nome' }}</b> · <span :class="{ 'tabular-nums': r.channel !== 'email' }">{{ r.channel === 'email' ? r.email : formatPhone(r.phone) }}</span></li>
                    </ul>
                    <p v-if="pendingRecipients.length > willInvite.length" class="text-ink-700">Quem vem depois na ordem recebe o convite na sua vez.</p>
                </template>
                <UiAlert v-else tone="warning">Todas as pessoas que ficaram no envelope já assinaram: ao enviar, o envelope será concluído com essas assinaturas.</UiAlert>
                <p v-if="keptSignatures.length" class="text-ink-700">{{ keptSignatures.length === 1 ? '1 pessoa já assinou e mantém a assinatura' : `${keptSignatures.length} pessoas já assinaram e mantêm as assinaturas` }}. Cada mudança fica registrada no histórico do envelope.</p>
            </div>
            <template #footer>
                <UiButton variant="ghost" @click="confirmOpen = false">Voltar</UiButton>
                <UiButton variant="accent" :loading="saving" @click="save(true, true)"><Send :size="20" />Enviar correções</UiButton>
            </template>
        </UiModal>
    </FocusLayout>
</template>
