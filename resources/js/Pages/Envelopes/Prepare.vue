<script setup lang="ts">
import { computed, reactive, ref } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import { Upload, FileText, Trash2, ArrowUp, ArrowDown, UserPlus, Settings2, ChevronDown, X, Info, Mail, MessageSquareText } from '@lucide/vue';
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
import UiDropdown from '@/Components/ui/UiDropdown.vue';
import UiPhoneInput from '@/Components/ui/UiPhoneInput.vue';
import { phoneError } from '@/lib/phone';
import { http } from '@/lib/http';
import { toast } from '@/lib/toast';
import { bytes } from '@/lib/format';
import { useFeature } from '@/composables/useFeature';
import tokens from '@/tokens.json';
import type { DocumentInfo, EnvelopeInfo, RecipientType } from '@/types';

const props = defineProps<{
    envelope: EnvelopeInfo;
    recipientTypes: Record<RecipientType, string>;
    accessCodeEnabled: boolean;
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
    /** Celular (WhatsApp ou SMS); com whatsapp_auth/sms_auth, código pelo mesmo canal antes de abrir. */
    phone: string;
    whatsapp_auth: boolean;
    sms_auth: boolean;
    /** Apagar o código já salvo (o campo vazio mantém o atual). */
    clearCode: boolean;
    /** Mostra o campo "Mensagem privada" (aberto quando já há mensagem). */
    showMessage: boolean;
    locked: boolean;
}
let seq = 0;
const blank = (order: number): RecipientForm => ({ key: `n${++seq}`, type: 'signer', name: '', email: '', role_name: '', routing_order: order, access_code: null, has_access_code: false, private_message: '', channel: 'email', phone: '', whatsapp_auth: false, sms_auth: false, clearCode: false, showMessage: false, locked: false });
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
              channel: r.channel ?? (!r.email && r.phone ? ('whatsapp' as const) : ('email' as const)), phone: r.phone ?? '', whatsapp_auth: !!r.whatsapp_auth, sms_auth: !!r.sms_auth, clearCode: false, showMessage: !!r.private_message,
              locked: ['signed', 'completed', 'declined'].includes(r.status),
          }))
        : [blank(1)],
});

const onlySigner = computed({
    get: () => form.recipients.length === 1 && form.recipients[0].email === page.props.auth.user?.email,
    set: (v: boolean) => {
        if (v) {
            const u = page.props.auth.user!;
            form.recipients = [{ ...blank(1), name: u.name, email: u.email }];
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

// ---------------------------------------------------------------- documentos
const accept = computed(() => ['.pdf', '.png', '.jpg', '.jpeg', ...(props.docxEnabled ? ['.doc', '.docx', '.odt', '.rtf', '.txt'] : [])].join(','));
async function upload(files: FileList | File[] | null) {
    if (!files || !files.length) return;
    const fd = new FormData();
    Array.from(files).forEach((f) => fd.append('files[]', f));
    uploading.value = true;
    try {
        const res = await http<{ documents: DocumentInfo[]; subject: string | null }>(route('documents.store', props.envelope.id), 'POST', fd);
        documents.value.push(...res.documents);
        if (!form.subject && res.subject) form.subject = res.subject;
        toast(res.documents.length > 1 ? 'Documentos adicionados.' : 'Documento adicionado.');
    } catch (e) {
        toast((e as Error).message, 'error');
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
        });
    }
    if (!form.recipients.length) e.recipients = 'Adicione pelo menos um destinatário.';
    errors.value = e;
    return !Object.keys(e).length;
}
function payload(extra: Record<string, boolean>) {
    return {
        ...form,
        recipients: form.recipients.map((r) => ({
            id: r.id, type: r.type, name: r.name || null, role_name: r.role_name || null, routing_order: r.routing_order,
            private_message: r.private_message || null,
            // Uma forma de envio por destinatário: e-mail ou celular (WhatsApp ou SMS).
            channel: r.channel,
            ...(r.channel === 'whatsapp'
                ? { email: null, phone: r.phone.trim() || null, whatsapp_auth: !!props.whatsapp?.code && r.whatsapp_auth, sms_auth: false }
                : r.channel === 'sms'
                  ? { email: null, phone: r.phone.trim() || null, whatsapp_auth: false, sms_auth: !!props.sms?.code && r.sms_auth }
                  : { email: r.email || null, phone: null, whatsapp_auth: false, sms_auth: false }),
            // Código de acesso: só espaços conta como "não digitado" (mantém o atual); "Remover código" envia nulo.
            ...(r.access_code?.trim() ? { access_code: r.access_code.trim() } : r.clearCode ? { access_code: null } : {}),
        })),
        ...extra,
    };
}
function save(next: boolean) {
    if (next && !validate()) {
        toast('Revise os campos destacados.', 'error');
        return;
    }
    saving.value = true;
    router.put(route('envelopes.update', props.envelope.id), payload(next ? { next: true } : { close: true }) as any, {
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
    if (r.channel !== 'whatsapp') r.whatsapp_auth = false;
    if (r.channel !== 'sms') r.sms_auth = false;
}
const steps = computed(() => [{ label: isTemplate ? 'Configurar modelo' : 'Configurar envelope' }, { label: 'Adicionar campos' }]);
const typeOptions = computed(() => Object.entries(props.recipientTypes).map(([value, label]) => ({ value, label })));
</script>

<template>
    <Head :title="isTemplate ? 'Modelo' : 'Preparar envelope'" />
    <FocusLayout :steps="steps" :current="0" @close="save(false)">
        <template #actions>
            <UiDropdown :items="[{ label: 'Opções avançadas', action: () => (advanced = true) }, { label: isTemplate ? 'Descartar modelo' : 'Descartar rascunho', action: discard, danger: true }]">
                <button type="button" class="rounded-sm p-2 hover:bg-ink-050" aria-label="Opções" v-tooltip="'Opções'"><Settings2 :size="22" /></button>
            </UiDropdown>
            <UiButton variant="accent" :loading="saving" @click="save(true)">Seguinte: Adicionar campos</UiButton>
        </template>

        <div class="h-full overflow-y-auto">
            <div class="mx-auto max-w-[1040px] px-6 py-8">
                <UiAlert v-if="envelope.status === 'correct'" tone="accent" class="mb-6">Você está corrigindo um envelope enviado. Ao reenviar, os destinatários pendentes recebem um novo link.</UiAlert>

                <section v-if="isTemplate" class="mb-6 grid gap-4 rounded-lg border border-ink-100 bg-white p-6 md:grid-cols-2">
                    <UiInput id="tname" v-model="form.template_name" label="Nome do modelo" required maxlength="150" :error="errors.template_name" />
                    <UiInput id="tdesc" v-model="form.template_description" label="Descrição (opcional)" maxlength="1000" />
                </section>

                <!-- Documentos -->
                <section class="border-b border-ink-300 pb-6">
                    <button type="button" class="flex w-full items-center justify-between py-4 text-left" :aria-expanded="sections.docs" aria-controls="secao-docs" @click="sections.docs = !sections.docs">
                        <h2 class="text-2xl font-normal">Adicionar documentos</h2><ChevronDown :size="22" class="transition-transform duration-200" :class="{ 'rotate-180': sections.docs }" />
                    </button>
                    <UiCollapse id="secao-docs" :open="sections.docs">
                        <div>
                            <div class="flex flex-wrap gap-4">
                                <div v-for="(d, i) in documents" :key="d.id" class="flex w-44 flex-col rounded-lg border border-ink-100 bg-white p-3">
                                    <a :href="d.url" target="_blank" class="flex h-40 items-center justify-center rounded-sm bg-ink-050"><FileText :size="44" class="text-ink-500" /></a>
                                    <p class="mt-2 truncate text-sm font-medium" v-tooltip.truncated="d.name">{{ d.name }}</p>
                                    <p class="text-xs text-ink-700">{{ d.pages }} pág. · {{ bytes(d.size) }}</p>
                                    <div class="mt-2 flex justify-between">
                                        <div class="flex">
                                            <button type="button" class="rounded-sm p-1 hover:bg-ink-050 disabled:opacity-30" :disabled="i === 0" aria-label="Mover para cima" @click="moveDoc(i, -1)"><ArrowUp :size="16" /></button>
                                            <button type="button" class="rounded-sm p-1 hover:bg-ink-050 disabled:opacity-30" :disabled="i === documents.length - 1" aria-label="Mover para baixo" @click="moveDoc(i, 1)"><ArrowDown :size="16" /></button>
                                        </div>
                                        <button type="button" class="rounded-sm p-1 text-danger-600 hover:bg-danger-100" :aria-label="`Eliminar ${d.name}`" @click="removeDoc(d)"><Trash2 :size="16" /></button>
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
                        <h2 class="text-2xl font-normal">Adicionar destinatários</h2><ChevronDown :size="22" class="transition-transform duration-200" :class="{ 'rotate-180': sections.recipients }" />
                    </button>
                    <UiCollapse id="secao-recipients" :open="sections.recipients">
                        <div class="space-y-4">
                            <div class="flex flex-wrap gap-6">
                                <UiCheckbox v-if="!isTemplate" v-model="onlySigner" label="Sou o único signatário" />
                                <UiCheckbox v-model="form.signing_order_enabled" label="Definir a ordem de assinatura" @update:model-value="(v?: boolean) => { if (!v) form.recipients.forEach((r) => (r.routing_order = 1)); }" />
                            </div>
                            <div v-for="(r, i) in form.recipients" :key="r.key" class="relative flex rounded-lg border border-ink-100 bg-white" :aria-label="r.name || `Destinatário ${i + 1}`" role="group">
                                <div class="w-2 shrink-0 rounded-l-lg" :style="{ background: tokens.color.recipientBorder[i % tokens.color.recipientBorder.length] }" />
                                <div class="flex-1 p-5">
                                    <div class="flex items-start gap-4">
                                        <div v-if="form.signing_order_enabled" class="w-20 shrink-0">
                                            <UiInput v-model.number="r.routing_order" label="Ordem" type="number" min="1" max="50" :disabled="r.locked" @change="sortRecipients" />
                                        </div>
                                        <div class="min-w-0 flex-1 space-y-4">
                                            <!-- Linha 1: nome (ou função, no modelo), código de acesso e papel -->
                                            <div class="grid gap-x-3 gap-y-4 sm:grid-cols-2 lg:grid-cols-[minmax(0,5fr)_minmax(0,2fr)_minmax(0,2fr)]">
                                                <div v-if="isTemplate" :class="['sm:col-span-2 lg:col-span-1', { 'lg:col-span-2': !showCode(r) }]">
                                                    <UiInput v-model="r.role_name" label="Função" required placeholder="Ex.: Cliente, Testemunha" :error="errors[`r${i}.role_name`]" :disabled="r.locked" />
                                                </div>
                                                <UiAutocomplete
                                                    v-else
                                                    v-model="r.name"
                                                    :class="['sm:col-span-2 lg:col-span-1', { 'lg:col-span-2': !showCode(r) }]"
                                                    label="Nome"
                                                    required
                                                    :fetcher="fetchContacts"
                                                    :error="errors[`r${i}.name`] || errors[`recipients.${i}.name`]"
                                                    @select="(s) => ((r.name = s.name), (r.email = s.email), setChannel(r, 'email'))"
                                                />
                                                <div v-if="showCode(r)">
                                                    <div class="mb-1 flex items-center gap-1.5">
                                                        <label :for="`rcode-${r.key}`" class="text-sm leading-6 font-medium">Código de acesso</label>
                                                        <UiTooltip text="O destinatário precisa digitar este código para abrir o documento. Combine o código com ele."><button type="button" class="text-accent-600" aria-label="Sobre o código de acesso"><Info :size="14" aria-hidden="true" /></button></UiTooltip>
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

                                            <!-- Linha 2: forma de envio (e-mail ou WhatsApp) e, no modelo, o nome opcional -->
                                            <div class="flex flex-wrap items-start gap-x-3 gap-y-4">
                                                <UiAutocomplete v-if="isTemplate" v-model="r.name" class="w-full sm:w-64" label="Nome" :fetcher="fetchContacts" @select="(s) => ((r.name = s.name), (r.email = s.email))" />
                                                <div class="w-full sm:w-[460px]" role="group" :aria-labelledby="`rsend-${r.key}`">
                                                    <span :id="`rsend-${r.key}`" class="ods-label">Forma de envio<span v-if="!isTemplate" class="text-danger-600"> *</span></span>
                                                    <div class="flex items-start gap-2.5">
                                                        <UiSelect
                                                            :model-value="r.channel"
                                                            class="w-[160px] shrink-0"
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
                                                    <UiCheckbox
                                                        v-if="r.channel === 'whatsapp' && whatsapp?.code"
                                                        v-model="r.whatsapp_auth"
                                                        class="mt-2"
                                                        label="Exigir código pelo WhatsApp para abrir"
                                                        description="A pessoa recebe um código de 6 dígitos no celular antes de ver o documento."
                                                        :disabled="r.locked"
                                                    />
                                                    <UiCheckbox
                                                        v-if="r.channel === 'sms' && sms?.code"
                                                        v-model="r.sms_auth"
                                                        class="mt-2"
                                                        label="Exigir código por SMS para abrir"
                                                        description="A pessoa recebe um código de 6 dígitos por SMS antes de ver o documento."
                                                        :disabled="r.locked"
                                                    />
                                                </div>
                                            </div>

                                            <div v-if="r.showMessage" class="max-w-[700px]">
                                                <UiInput v-model="r.private_message" label="Mensagem privada" maxlength="1000" />
                                            </div>
                                            <button v-else type="button" class="text-sm text-accent-600 hover:underline" @click="r.showMessage = true">Adicionar mensagem privada</button>
                                        </div>
                                        <button v-if="form.recipients.length > 1 && !r.locked" type="button" class="mt-6 shrink-0 rounded-sm p-1 text-ink-700 hover:bg-ink-050" :aria-label="`Remover destinatário ${i + 1}`" @click="removeRecipient(i)"><X :size="20" /></button>
                                    </div>
                                </div>
                            </div>
                            <p v-if="errors.recipients" class="ods-error">{{ errors.recipients }}</p>
                            <p v-if="whatsappOn && whatsapp && whatsapp.limit !== null" class="text-xs text-ink-700">WhatsApp do seu plano: {{ whatsapp.used }} de {{ whatsapp.limit }} mensagens usadas neste mês{{ whatsapp.remaining === 0 ? ' (esgotado: os avisos seguem só por e-mail)' : '' }}.</p>
                            <p v-if="smsOn && sms && sms.limit !== null" class="text-xs text-ink-700">SMS do seu plano: {{ sms.used }} de {{ sms.limit }} usados neste mês{{ sms.remaining === 0 ? ' (esgotado: novos envios por SMS ficam indisponíveis até o próximo mês)' : '' }}.</p>
                            <div class="flex flex-wrap gap-3">
                                <UiButton variant="secondary" @click="addRecipient"><UserPlus :size="18" />Adicionar destinatário</UiButton>
                                <UiButton variant="secondary" @click="advanced = true"><Mail :size="18" />Lembretes e expiração</UiButton>
                            </div>
                        </div>
                    </UiCollapse>
                </section>

                <!-- Mensagem -->
                <section class="pb-10">
                    <button type="button" class="flex w-full items-center justify-between py-4 text-left" :aria-expanded="sections.message" aria-controls="secao-message" @click="sections.message = !sections.message">
                        <h2 class="text-2xl font-normal">Adicionar mensagem</h2><ChevronDown :size="22" class="transition-transform duration-200" :class="{ 'rotate-180': sections.message }" />
                    </button>
                    <UiCollapse id="secao-message" :open="sections.message">
                        <div class="max-w-[1120px] space-y-4">
                            <UiInput id="subject" v-model="form.subject" label="Assunto" :required="!isTemplate" maxlength="100" :counter="100" :error="errors.subject" />
                            <UiTextarea id="message" v-model="form.message" label="Mensagem" maxlength="10000" :counter="10000" :rows="5" placeholder="Escreva uma mensagem para os destinatários" />
                            <div class="grid gap-4 md:grid-cols-2">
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
