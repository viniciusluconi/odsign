<script setup lang="ts">
import { computed, reactive, ref } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import { Upload, FileText, Trash2, ArrowUp, ArrowDown, UserPlus, ChevronDown, X, Info, Mail, MessageSquareText, PenLine, IdCard, Send, Link2, MailCheck, ScanFace, Contact } from '@/icons';
import WhatsAppIcon from '@/Components/icons/WhatsAppIcon.vue';
import FocusLayout from '@/Layouts/FocusLayout.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiTextarea from '@/Components/ui/UiTextarea.vue';
import UiSelect from '@/Components/ui/UiSelect.vue';
import UiTooltip from '@/Components/ui/UiTooltip.vue';
import UiCollapse from '@/Components/ui/UiCollapse.vue';
import UiCheckbox from '@/Components/ui/UiCheckbox.vue';
import UiSwitch from '@/Components/ui/UiSwitch.vue';
import UiModal from '@/Components/ui/UiModal.vue';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiSpinner from '@/Components/ui/UiSpinner.vue';
import UiAutocomplete, { type Suggestion } from '@/Components/ui/UiAutocomplete.vue';
import UiPhoneInput from '@/Components/ui/UiPhoneInput.vue';
import { normalizePhone, phoneError, phoneFieldValue } from '@/lib/phone';
import { http } from '@/lib/http';
import { toast } from '@/lib/toast';
import { bytes } from '@/lib/format';
import { useFeature } from '@/composables/useFeature';
import tokens from '@/tokens.json';
import type { AuthMethod, DocumentInfo, EnvelopeInfo, RecipientType } from '@/types';

const props = defineProps<{
    envelope: EnvelopeInfo;
    recipientTypes: Record<RecipientType, string>;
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
}>();

const page = usePage();
const { has } = useFeature();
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
    showMessage: boolean;
    locked: boolean;
    /** Contato da agenda escolhido nas sugestões (ou ligado num envio): o CPF ou CNPJ digitado ao assinar vai para ele. */
    contact_id: number | null;
    /** Nome, e-mail e celular do contato ligado: trocar o nome, ou digitar outro e-mail ou celular, desfaz a ligação. */
    contact_name: string;
    contact_email: string;
    contact_phone: string;
    /** "Adicionar aos contatos" (marcado por padrão): no envio, quem ainda não está na agenda entra nela. */
    save_contact: boolean;
}
let seq = 0;
const blank = (order: number): RecipientForm => ({ key: `n${++seq}`, type: 'signer', name: '', email: '', role_name: '', routing_order: order, access_code: null, has_access_code: false, private_message: '', channel: 'email', phone: '', auth_method: 'signature', require_tax_id: true, clearCode: false, showMessage: false, locked: false, contact_id: null, contact_name: '', contact_email: '', contact_phone: '', save_contact: true });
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
              clearCode: false, showMessage: !!r.private_message,
              locked: ['signed', 'completed', 'declined'].includes(r.status),
              // Agenda de contatos: o contato ligado e a opção de adicionar (sem decisão gravada, marcada).
              contact_id: r.contact_id ?? null, contact_name: r.contact_name ?? '', contact_email: r.contact_email ?? '', contact_phone: r.contact_phone ?? '', save_contact: r.save_contact ?? true,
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
/** Coluna do código: com a funcionalidade, ou para remover um código já existente (vindo de modelo/cópia ou de outro plano). */
const showCode = (r: RecipientForm) => props.accessCodeEnabled || r.has_access_code;
function removeRecipient(i: number) {
    form.recipients.splice(i, 1);
}
async function fetchContacts(q: string): Promise<Suggestion[]> {
    if (!has('contacts')) return [];
    return http<Suggestion[]>(route('contacts.search', { q }));
}
// ---------------------------------------------------------------- agenda de contatos
/** "Adicionar aos contatos" e "Já está nos contatos": só no envelope (o modelo define funções) e com a funcionalidade. */
const contactsOn = computed(() => !isTemplate && has('contacts'));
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
const accept = computed(() => ['.pdf', '.png', '.jpg', '.jpeg', ...(props.docxEnabled ? ['.doc', '.docx', '.odt', '.rtf', '.txt'] : [])].join(','));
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
    await http(route('documents.reorder', props.envelope.id), 'PUT', { ids: documents.value.map((d) => d.id) });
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
                const phoneErr = r.phone.trim() ? phoneError(r.phone) : 'Informe o celular que recebe o token.';
                if (phoneErr) e[`r${i}.auth_phone`] = phoneErr;
            }
        });
    }
    form.recipients.forEach((r, i) => {
        const m = signs(r) ? props.authMethods[r.auth_method] : null;
        if (m && !m.available) e[`r${i}.auth`] = `${m.label} está indisponível: ${m.reason ?? 'escolha outra forma.'}`;
        else if (signs(r) && r.auth_method === 'email' && emailTokenBlocked(r)) e[`r${i}.auth`] = 'O token por e-mail exige o e-mail como forma de envio.';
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
/** "Enviar para assinatura" salva e envia de uma vez (no modelo, só salva); fechar guarda o rascunho. */
function save(send: boolean) {
    if (send && !validate()) {
        toast('Revise os campos destacados.', 'error');
        return;
    }
    saving.value = true;
    router.put(route('envelopes.update', props.envelope.id), payload(send ? { send: true } : { close: true }) as any, {
        onError: (errs) => {
            errors.value = errs as Record<string, string>;
            toast(Object.values(errs)[0] as string, 'error');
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
const AUTH_ICONS: Record<AuthMethod, unknown> = { link: Link2, signature: PenLine, email: MailCheck, sms: MessageSquareText, whatsapp: WhatsAppIcon, document: IdCard, selfie: ScanFace };
const AUTH_HELP: Record<AuthMethod, string> = {
    link: 'A pessoa assina pelo link pessoal que recebe pela forma de envio, sem outra confirmação.',
    email: 'Na hora de assinar, a pessoa recebe um código de 6 dígitos por e-mail e o digita para confirmar.',
    signature: 'A pessoa desenha a assinatura na tela, com o dedo, o mouse ou uma caneta.',
    sms: 'Na hora de assinar, a pessoa recebe um código de 6 dígitos por SMS e o digita para confirmar.',
    whatsapp: 'Na hora de assinar, a pessoa recebe um código de 6 dígitos pelo WhatsApp e o digita para confirmar.',
    document: 'A pessoa fotografa a frente e o verso de um documento pessoal com foto pela câmera do navegador.',
    selfie: 'A pessoa tira uma selfie segurando um documento com foto ao lado do rosto, pela câmera da frente do celular ou do computador.',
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
            icon: AUTH_ICONS[k] as never,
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
const sendLabel = computed(() => (isTemplate ? 'Salvar modelo' : props.envelope.status === 'correct' ? 'Enviar correções' : 'Enviar para assinatura'));
const discardLabel = isTemplate ? 'Descartar modelo' : 'Descartar rascunho';
const steps = computed(() => [{ label: isTemplate ? 'Configurar modelo' : 'Configurar envelope' }]);
const typeOptions = computed(() => Object.entries(props.recipientTypes).map(([value, label]) => ({ value, label })));
</script>

<template>
    <Head :title="isTemplate ? 'Modelo' : 'Preparar envelope'" />
    <FocusLayout :steps="steps" :current="0" @close="save(false)">
        <template #actions>
            <!-- O envelope em correção já foi enviado: não é rascunho e o servidor só o elimina depois de anulado. -->
            <UiButton v-if="envelope.status !== 'correct'" variant="secondary-danger" :aria-label="discardLabel" :disabled="saving" @click="discard"><Trash2 :size="20" /><span class="hidden sm:inline">{{ discardLabel }}</span></UiButton>
            <UiButton variant="accent" :loading="saving" @click="save(true)"><Send v-if="!isTemplate" :size="20" /><span class="sm:hidden">{{ isTemplate ? 'Salvar' : 'Enviar' }}</span><span class="hidden sm:inline">{{ sendLabel }}</span></UiButton>
        </template>

        <div class="h-full overflow-y-auto">
            <div class="mx-auto max-w-[1040px] px-6 py-8">
                <UiAlert v-if="envelope.status === 'correct'" tone="accent" class="mb-6">Você está corrigindo um envelope enviado. Ao reenviar, os destinatários pendentes recebem um novo link.</UiAlert>
                <UiAlert v-if="errors.envelope" tone="danger" class="mb-6" title="Não foi possível enviar">{{ errors.envelope }}</UiAlert>

                <section v-if="isTemplate" class="mb-6 grid grid-cols-1 gap-4 rounded-lg border border-ink-100 bg-white p-6 md:grid-cols-2">
                    <UiInput id="tname" v-model="form.template_name" label="Nome do modelo" required maxlength="150" :error="errors.template_name" />
                    <UiInput id="tdesc" v-model="form.template_description" label="Descrição (opcional)" maxlength="1000" />
                </section>

                <!-- Documentos -->
                <section class="border-b border-ink-300 pb-6">
                    <button type="button" class="flex w-full items-center justify-between py-4 text-left" :aria-expanded="sections.docs" aria-controls="secao-docs" @click="sections.docs = !sections.docs">
                        <h2 class="text-2xl font-semibold">Adicionar documentos</h2><ChevronDown :size="24" class="shrink-0 transition-transform duration-200" :class="{ 'rotate-180': sections.docs }" />
                    </button>
                    <UiCollapse id="secao-docs" :open="sections.docs">
                        <div>
                            <div class="flex flex-wrap gap-4">
                                <div v-for="(d, i) in documents" :key="d.id" class="flex w-44 flex-col rounded-lg border border-ink-100 bg-white p-3">
                                    <a :href="d.url" target="_blank" class="flex h-40 items-center justify-center rounded-sm bg-ink-050"><FileText :size="40" class="text-ink-500" /></a>
                                    <p class="mt-2 truncate text-sm font-medium" v-tooltip.truncated="d.name">{{ d.name }}</p>
                                    <p class="text-xs text-ink-700">{{ d.pages }} pág. · {{ bytes(d.size) }}</p>
                                    <div class="mt-2 flex justify-between">
                                        <div class="flex">
                                            <button type="button" class="rounded-sm p-1 hover:bg-ink-050 disabled:opacity-30" :disabled="i === 0" aria-label="Mover para cima" @click="moveDoc(i, -1)"><ArrowUp :size="18" /></button>
                                            <button type="button" class="rounded-sm p-1 hover:bg-ink-050 disabled:opacity-30" :disabled="i === documents.length - 1" aria-label="Mover para baixo" @click="moveDoc(i, 1)"><ArrowDown :size="18" /></button>
                                        </div>
                                        <button type="button" class="rounded-sm p-1 text-danger-600 hover:bg-danger-100" :aria-label="`Eliminar ${d.name}`" @click="removeDoc(d)"><Trash2 :size="18" /></button>
                                    </div>
                                </div>
                                <label
                                    class="flex min-h-[230px] flex-1 cursor-pointer flex-col items-center justify-center gap-3 rounded-lg border-2 border-dashed p-6 text-center transition-colors"
                                    :class="dragOver ? 'border-accent-600 bg-accent-100' : 'border-ink-300 bg-ink-050 hover:border-ink-500'"
                                    @dragover.prevent="dragOver = true"
                                    @dragleave.prevent="dragOver = false"
                                    @drop.prevent="upload($event.dataTransfer?.files ?? null)"
                                >
                                    <UiSpinner v-if="uploading" size="lg" />
                                    <template v-else>
                                        <span class="flex h-12 w-12 items-center justify-center rounded-sm bg-ink-100"><Upload :size="24" /></span>
                                        <span>Arraste os arquivos aqui ou</span>
                                        <span class="inline-flex h-10 items-center rounded-sm bg-accent-600 px-4 font-medium text-white">Carregar</span>
                                        <span class="text-xs text-ink-700">PDF, imagens{{ docxEnabled ? ', DOCX' : '' }} · até 25 MB</span>
                                    </template>
                                    <input type="file" class="sr-only" multiple :accept="accept" @change="upload(($event.target as HTMLInputElement).files)" />
                                </label>
                            </div>
                            <p v-if="errors.documents" class="ods-error">{{ errors.documents }}</p>
                        </div>
                    </UiCollapse>
                </section>

                <!-- Destinatários -->
                <section class="border-b border-ink-300 pb-6">
                    <button type="button" class="flex w-full items-center justify-between py-4 text-left" :aria-expanded="sections.recipients" aria-controls="secao-recipients" @click="sections.recipients = !sections.recipients">
                        <h2 class="text-2xl font-semibold">Adicionar destinatários</h2><ChevronDown :size="24" class="shrink-0 transition-transform duration-200" :class="{ 'rotate-180': sections.recipients }" />
                    </button>
                    <UiCollapse id="secao-recipients" :open="sections.recipients">
                        <div class="space-y-4">
                            <div class="flex flex-wrap gap-6">
                                <UiCheckbox v-if="!isTemplate" v-model="onlySigner" label="Sou o único signatário" />
                                <UiCheckbox v-model="form.signing_order_enabled" label="Definir a ordem de assinatura" @update:model-value="(v?: boolean) => { if (!v) form.recipients.forEach((r) => (r.routing_order = 1)); }" />
                            </div>
                            <div v-for="(r, i) in form.recipients" :key="r.key" class="relative flex rounded-lg border border-ink-100 bg-white" :aria-label="r.name || `Destinatário ${i + 1}`" role="group">
                                <div class="w-2 shrink-0 rounded-l-lg" :style="{ background: tokens.color.recipientBorder[i % tokens.color.recipientBorder.length] }" />
                                <div class="min-w-0 flex-1 p-4 sm:p-5">
                                    <div class="flex items-start gap-4">
                                        <div v-if="form.signing_order_enabled" class="w-16 shrink-0 sm:w-20">
                                            <UiInput v-model.number="r.routing_order" label="Ordem" type="number" min="1" max="50" :disabled="r.locked" @change="sortRecipients" />
                                        </div>
                                        <div class="min-w-0 flex-1 space-y-4">
                                            <!-- Linha 1: nome (ou função, no modelo), código de acesso e papel -->
                                            <div class="grid grid-cols-1 gap-x-3 gap-y-4 sm:grid-cols-2 lg:grid-cols-[minmax(0,5fr)_minmax(0,2fr)_minmax(0,2fr)]">
                                                <div v-if="isTemplate" :class="['sm:col-span-2 lg:col-span-1', { 'lg:col-span-2': !showCode(r) }]">
                                                    <UiInput v-model="r.role_name" label="Função" required placeholder="Ex.: Cliente, Testemunha" :error="errors[`r${i}.role_name`]" :disabled="r.locked" />
                                                </div>
                                                <div v-else :class="['sm:col-span-2 lg:col-span-1', { 'lg:col-span-2': !showCode(r) }]" @focusout="autoLink(r)">
                                                    <UiAutocomplete
                                                        :id="`rname-${r.key}`"
                                                        v-model="r.name"
                                                        label="Nome"
                                                        required
                                                        :fetcher="fetchContacts"
                                                        :error="errors[`r${i}.name`] || errors[`recipients.${i}.name`]"
                                                        @select="(s) => pickContact(r, s)"
                                                    />
                                                    <!-- Agenda de contatos: quem veio dela fica ligado (o CPF ou CNPJ digitado ao assinar vai para o contato); quem não está entra no envio, com a opção marcada. -->
                                                    <template v-if="contactsOn && !r.locked">
                                                        <p v-if="linked(r)" class="mt-1.5 flex items-center gap-1.5 text-xs text-ink-700"><Contact :size="16" class="shrink-0 text-ink-500" aria-hidden="true" />Já está nos contatos</p>
                                                        <UiCheckbox v-else-if="!isSelf(r)" v-model="r.save_contact" class="mt-2" label="Adicionar aos contatos" />
                                                    </template>
                                                </div>
                                                <div v-if="showCode(r)">
                                                    <div class="mb-1 flex items-center gap-1.5">
                                                        <label :for="`rcode-${r.key}`" class="text-sm leading-6 font-medium">Código de acesso</label>
                                                        <UiTooltip text="O destinatário precisa digitar este código para abrir o documento. Combine o código com ele."><button type="button" class="text-accent-600" aria-label="Sobre o código de acesso"><Info :size="16" aria-hidden="true" /></button></UiTooltip>
                                                    </div>
                                                    <UiInput
                                                        :id="`rcode-${r.key}`"
                                                        v-model="r.access_code"
                                                        autocomplete="off"
                                                        maxlength="50"
                                                        :disabled="r.locked || !accessCodeEnabled"
                                                        :error="errors[`recipients.${i}.access_code`]"
                                                        :help="accessCodeEnabled ? undefined : r.clearCode ? 'O código será removido ao salvar.' : 'Seu plano não permite definir ou trocar o código; você pode removê-lo.'"
                                                        :placeholder="r.has_access_code && !r.clearCode ? '•••••• (manter atual)' : undefined"
                                                    />
                                                    <button v-if="r.has_access_code && !r.clearCode && !r.access_code && !r.locked" type="button" class="mt-1 text-xs text-accent-600 hover:underline" @click="r.clearCode = true">Remover código</button>
                                                </div>
                                                <div>
                                                    <span class="ods-label invisible" aria-hidden="true">Papel</span>
                                                    <UiSelect v-model="r.type" :options="typeOptions" aria-label="Papel do destinatário" :disabled="r.locked" />
                                                </div>
                                            </div>

                                            <!-- Linha 2: forma de envio (e-mail, WhatsApp ou SMS), forma de autenticação e, no modelo, o nome opcional -->
                                            <div class="flex flex-wrap items-start gap-x-3 gap-y-4">
                                                <UiAutocomplete v-if="isTemplate" :id="`rname-${r.key}`" v-model="r.name" class="w-full sm:w-64" label="Nome" :fetcher="fetchContacts" @select="(s) => pickContact(r, s)" />
                                                <div class="w-full sm:w-[460px]" role="group" :aria-labelledby="`rsend-${r.key}`">
                                                    <span :id="`rsend-${r.key}`" class="ods-label">Forma de envio<span v-if="!isTemplate" class="text-danger-600"> *</span></span>
                                                    <div class="flex items-start gap-2.5">
                                                        <UiSelect
                                                            :model-value="r.channel"
                                                            class="w-[124px] shrink-0 sm:w-[160px]"
                                                            :options="channelOptions(r)"
                                                            aria-label="Forma de envio"
                                                            :disabled="r.locked || channelOptions(r).length < 2"
                                                            @update:model-value="(v) => setChannel(r, v)"
                                                        />
                                                        <div class="min-w-0 flex-1">
                                                            <UiPhoneInput
                                                                v-if="r.channel === 'whatsapp' || r.channel === 'sms'"
                                                                v-model="r.phone"
                                                                :aria-label="r.channel === 'sms' ? 'Celular (SMS)' : 'Celular (WhatsApp)'"
                                                                :error="errors[`r${i}.phone`] || errors[`recipients.${i}.phone`]"
                                                                :disabled="r.locked"
                                                            />
                                                            <UiInput
                                                                v-else
                                                                v-model="r.email"
                                                                type="email"
                                                                aria-label="E-mail"
                                                                placeholder="nome@empresa.com.br"
                                                                :error="errors[`r${i}.email`] || errors[`recipients.${i}.email`]"
                                                                :disabled="r.locked"
                                                            />
                                                        </div>
                                                    </div>
                                                </div>

                                                <!-- Forma de autenticação (mesmo formato da forma de envio): só para quem assina -->
                                                <div v-if="signs(r)" class="w-full sm:w-[460px]" role="group" :aria-labelledby="`rauth-${r.key}`">
                                                    <div class="flex items-center gap-1.5">
                                                        <span :id="`rauth-${r.key}`" class="ods-label">Forma de autenticação<span v-if="!isTemplate" class="text-danger-600"> *</span></span>
                                                        <UiTooltip :text="authTooltip"><button type="button" class="mb-1 text-accent-600" aria-label="Sobre a forma de autenticação"><Info :size="16" aria-hidden="true" /></button></UiTooltip>
                                                    </div>
                                                    <div class="flex items-start gap-2.5">
                                                        <UiSelect
                                                            :model-value="r.auth_method"
                                                            :class="needsAuthPhone(r) ? 'w-[200px] shrink-0' : 'w-full'"
                                                            :options="authOptions(r)"
                                                            aria-label="Forma de autenticação"
                                                            :disabled="r.locked"
                                                            :error="errors[`r${i}.auth`] || errors[`recipients.${i}.auth_method`]"
                                                            @update:model-value="(v) => setAuth(r, v)"
                                                        />
                                                        <div v-if="needsAuthPhone(r)" class="min-w-0 flex-1">
                                                            <UiPhoneInput
                                                                v-model="r.phone"
                                                                :aria-label="r.auth_method === 'sms' ? 'Celular que recebe o token por SMS' : 'Celular que recebe o token pelo WhatsApp'"
                                                                :error="errors[`r${i}.auth_phone`] || errors[`recipients.${i}.phone`]"
                                                                :disabled="r.locked"
                                                            />
                                                        </div>
                                                    </div>
                                                    <p class="ods-help mt-1">{{ AUTH_HELP[r.auth_method] }}<template v-if="(r.auth_method === 'sms' || r.auth_method === 'whatsapp') && r.channel !== 'email'"> O código vai para o mesmo celular da forma de envio.</template></p>
                                                    <!-- CPF ou CNPJ antes de assinar: marcado por padrão; desmarque para quem não tem CPF (estrangeiro, por exemplo) -->
                                                    <UiCheckbox
                                                        v-model="r.require_tax_id"
                                                        class="mt-3"
                                                        label="Pedir CPF ou CNPJ antes de assinar"
                                                        description="A pessoa digita o número, com a pontuação automática, e ele vai para a trilha de assinaturas."
                                                        :disabled="r.locked"
                                                    />
                                                </div>
                                            </div>

                                            <div v-if="r.showMessage" class="max-w-[700px]">
                                                <UiInput v-model="r.private_message" label="Mensagem privada" maxlength="1000" />
                                            </div>
                                            <button v-else type="button" class="text-sm text-accent-600 hover:underline" @click="r.showMessage = true">Adicionar mensagem privada</button>
                                        </div>
                                        <button v-if="form.recipients.length > 1 && !r.locked" type="button" class="mt-7 shrink-0 rounded-sm p-2 text-ink-700 hover:bg-ink-050" :aria-label="`Remover destinatário ${i + 1}`" @click="removeRecipient(i)"><X :size="20" /></button>
                                    </div>
                                </div>
                            </div>
                            <p v-if="errors.recipients" class="ods-error">{{ errors.recipients }}</p>
                            <p v-if="whatsappOn && whatsapp && whatsapp.limit !== null" class="text-xs text-ink-700">WhatsApp do seu plano: {{ whatsapp.used }} de {{ whatsapp.limit }} mensagens usadas neste mês{{ whatsapp.remaining === 0 ? ' (esgotado: os avisos seguem só por e-mail)' : '' }}.</p>
                            <p v-if="smsOn && sms && sms.limit !== null" class="text-xs text-ink-700">SMS do seu plano: {{ sms.used }} de {{ sms.limit }} usados neste mês{{ sms.remaining === 0 ? ' (esgotado: novos envios por SMS ficam indisponíveis até o próximo mês)' : '' }}.</p>
                            <div class="flex flex-wrap gap-3">
                                <UiButton variant="secondary" @click="addRecipient"><UserPlus :size="20" />Adicionar destinatário</UiButton>
                                <UiButton variant="secondary" @click="advanced = true"><Mail :size="20" />Lembretes e expiração</UiButton>
                            </div>
                        </div>
                    </UiCollapse>
                </section>

                <!-- Mensagem -->
                <section class="pb-10">
                    <button type="button" class="flex w-full items-center justify-between py-4 text-left" :aria-expanded="sections.message" aria-controls="secao-message" @click="sections.message = !sections.message">
                        <h2 class="text-2xl font-semibold">Adicionar mensagem</h2><ChevronDown :size="24" class="shrink-0 transition-transform duration-200" :class="{ 'rotate-180': sections.message }" />
                    </button>
                    <UiCollapse id="secao-message" :open="sections.message">
                        <div class="max-w-[1120px] space-y-4">
                            <UiInput id="subject" v-model="form.subject" label="Assunto" :required="!isTemplate" maxlength="100" :counter="100" :error="errors.subject" />
                            <UiTextarea id="message" v-model="form.message" label="Mensagem" maxlength="10000" :counter="10000" :rows="5" placeholder="Escreva uma mensagem para os destinatários" />
                            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                                <UiSelect v-model="form.category" label="Categoria" :options="categories.map((c) => ({ value: c, label: c }))" placeholder="-- Selecione --" />
                            </div>
                        </div>
                    </UiCollapse>
                </section>
            </div>
        </div>

        <UiModal v-model:open="advanced" title="Opções avançadas" size="md">
            <div class="space-y-6">
                <div>
                    <h3 class="font-medium">Lembretes</h3>
                    <p class="text-sm text-ink-700">Os destinatários recebem e-mails até assinarem ou recusarem.</p>
                    <UiSwitch v-model="form.reminder_enabled" class="mt-2" label="Ativar lembretes automáticos" :disabled="!remindersEnabled" />
                    <div v-if="form.reminder_enabled" class="mt-3 grid grid-cols-2 gap-3">
                        <UiInput v-model.number="form.reminder_delay_days" type="number" min="1" max="60" label="Dias até o 1º lembrete" />
                        <UiInput v-model.number="form.reminder_frequency_days" type="number" min="1" max="60" label="Dias entre lembretes" />
                    </div>
                </div>
                <div>
                    <h3 class="font-medium">Expiração</h3>
                    <p class="text-sm text-ink-700">Depois de expirar, os destinatários não conseguem ver nem assinar.</p>
                    <UiSwitch v-model="form.expire_enabled" class="mt-2" label="O envelope expira" />
                    <div v-if="form.expire_enabled" class="mt-3 grid grid-cols-2 gap-3">
                        <UiInput v-model.number="form.expire_after_days" type="number" min="1" max="365" label="Dias até expirar" />
                        <UiInput v-model.number="form.expire_warn_days" type="number" min="0" max="60" label="Avisar dias antes (0 = não)" />
                    </div>
                </div>
            </div>
            <template #footer><UiButton variant="primary" @click="advanced = false">Concluir</UiButton></template>
        </UiModal>
    </FocusLayout>
</template>
