<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { ArrowLeft, Copy, MoreVertical, Download, FileText, ShieldCheck, MessageCircle, MessageSquareText, PenLine, IdCard, Link2, MailCheck, ScanFace, Users, FileSignature, FilePlus2, Eye, BadgeCheck, Trash2 } from '@/icons';
import { bytes } from '@/lib/format';
import AppLayout from '@/Layouts/AppLayout.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiTabs from '@/Components/ui/UiTabs.vue';
import UiDropdown from '@/Components/ui/UiDropdown.vue';
import UiAvatar from '@/Components/ui/UiAvatar.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import UiStatus from '@/Components/ui/UiStatus.vue';
import UiModal from '@/Components/ui/UiModal.vue';
import UiAlert from '@/Components/ui/UiAlert.vue';
import VoidDialog from '@/Components/VoidDialog.vue';
import CorrectDialog from '@/Components/CorrectDialog.vue';
import MoveDialog from '@/Components/MoveDialog.vue';
import UiCopyField from '@/Components/ui/UiCopyField.vue';
import { http } from '@/lib/http';
import { copyText } from '@/lib/clipboard';
import { useFeature } from '@/composables/useFeature';
import ProofStatus from '@/Components/Proofs/ProofStatus.vue';
import { envelopeMenu } from '@/Components/EnvelopeActions';
import { formatDate, formatDateTime } from '@/lib/format';
import { formatPhone } from '@/lib/phone';
import { toast } from '@/lib/toast';
import type { AuthMethod, EnvelopeInfo, RecipientInfo } from '@/types';

interface Audit {
    id: number;
    action: string;
    action_label: string;
    description: string;
    actor_name: string | null;
    actor_email: string | null;
    source: string;
    ip: string | null;
    envelope_status: string | null;
    document_sha256: string | null;
    created_at: string;
}

const props = defineProps<{
    envelope: EnvelopeInfo;
    audit: Audit[];
    can: { manage: boolean; sign_now: boolean; cancel_correction?: boolean; remind?: boolean };
    templatesEnabled: boolean;
    waiting?: { signed_count: number; total_count: number; waiting_names: string[] };
}>();
const page = usePage();
const { has } = useFeature();
const canSend = computed(() => has('envelopes.send') && page.props.auth.user?.role !== 'viewer');
const tab = ref('recipients');
const historyOpen = ref(new URLSearchParams(window.location.search).has('historico'));
const voidOpen = ref(false);
const e = computed(() => props.envelope);
const inProgress = computed(() => ['sent', 'delivered', 'correct'].includes(e.value.status));

const headerStatus = computed(() => {
    if (e.value.deleted_at) return 'Na lixeira';
    // Em correção ninguém assina: o estado é "A corrigir", não "Aguardando".
    if (e.value.status === 'correct') return e.value.status_label;
    if (inProgress.value) return props.can.sign_now ? 'Aguardando você' : 'Aguardando outras pessoas';
    return e.value.status_label;
});
const correctOpen = ref(false);
const moveOpen = ref(false);
const menu = computed(() =>
    envelopeMenu(
        { id: e.value.id, status: e.value.status, deleted: !!e.value.deleted_at },
        {
            canManage: props.can.manage,
            canSend: canSend.value,
            templates: props.templatesEnabled,
            onVoid: () => (voidOpen.value = true),
            onCorrect: () => (correctOpen.value = true),
            onMove: has('folders') ? () => (moveOpen.value = true) : undefined,
            onHistory: () => (historyOpen.value = true),
        },
    ),
);
const signs = (r: RecipientInfo) => ['signer', 'in_person_signer', 'viewer'].includes(r.type);
const isDone = (r: RecipientInfo) => ['signed', 'completed', 'declined'].includes(r.status);
/** Quem tem a vez agora e ainda não assinou (em curso, fora da correção). */
const missing = computed(() =>
    ['sent', 'delivered'].includes(e.value.status) ? e.value.recipients.filter((r) => signs(r) && !isDone(r) && r.routing_order === e.value.current_routing_order) : [],
);
/** "Falta: Ana (abriu em 12/11/2026) e Bruno", ao lado da situação. */
const missingText = computed(() => {
    const names = missing.value.map((r) => (r.status === 'delivered' && r.delivered_at ? `${r.name} (abriu em ${formatDate(r.delivered_at, false)})` : (r.name ?? '')));
    if (!names.length) return null;
    const shown = names.length > 3 ? [...names.slice(0, 2), `mais ${names.length - 2}`] : names;
    return `Falta: ${shown.length > 1 ? `${shown.slice(0, -1).join(', ')} e ${shown[shown.length - 1]}` : shown[0]}`;
});
const declinedBy = computed(() => e.value.recipients.find((r) => r.status === 'declined') ?? null);
/** Pode lembrar e copiar o link desta pessoa agora. */
const remindable = (r: RecipientInfo) => !!props.can.remind && missing.value.some((m) => m.id === r.id) && ['sent', 'delivered'].includes(r.status);
const reminding = ref<number | null>(null);
function remind(r: RecipientInfo) {
    router.post(route('envelopes.recipients.remind', [e.value.id, r.id]), {}, { preserveScroll: true, onStart: () => (reminding.value = r.id), onFinish: () => (reminding.value = null) });
}
/** Link de assinatura para mandar pelo próprio WhatsApp ou e-mail: sempre o mesmo, e o do convite continua valendo. */
const shared = ref<{ name: string; url: string; expires_at: string | null } | null>(null);
const sharing = ref<number | null>(null);
const sharedOpen = computed({ get: () => !!shared.value, set: (v: boolean) => !v && (shared.value = null) });
async function shareLink(r: RecipientInfo) {
    sharing.value = r.id;
    try {
        const res = await http<{ url: string; expires_at: string | null }>(route('envelopes.recipients.link', [e.value.id, r.id]), 'POST');
        shared.value = { name: r.name ?? '', ...res };
        void copyText(res.url, 'Link');
    } catch (err) {
        toast((err as Error).message, 'error');
    } finally {
        sharing.value = null;
    }
}
const cancelling = ref(false);
function cancelCorrection() {
    router.post(route('envelopes.correct.cancel', e.value.id), {}, { preserveScroll: true, onStart: () => (cancelling.value = true), onFinish: () => (cancelling.value = false) });
}
/** As últimas atividades da aba Histórico, da mais recente para a mais antiga (a trilha inteira fica na janela). */
const recentAudit = computed(() => props.audit.slice(-8).reverse());

const printPage = () => window.print();
const proofs = computed(() => e.value.proofs ?? null);
const hasProofs = computed(() => !!proofs.value && (!!proofs.value.timestamp || !!proofs.value.seal));
/**
 * Arquivos para baixar, na ordem da área Documentos (antes da conclusão só existe o original). O original e o assinado
 * levam o nome do documento no botão (o cartão do arquivo, que abria o mesmo original, saiu).
 */
type DownloadItem = { kind: string; label: string; hint: string; file?: string };
const downloads = computed<DownloadItem[]>(() => {
    if (!e.value.documents.length) return [];
    const file = e.value.documents.map((d) => d.name).join(', ');
    if (!e.value.has_final) return [{ kind: 'original', label: 'Documento original', file, hint: 'Ainda não concluído' }];
    const tsr = proofs.value?.timestamp?.issued ? ', carimbo do tempo (.tsr)' : '';
    return [
        { kind: 'signed', label: 'Documento assinado', file, hint: 'Com a trilha de assinaturas no final' },
        { kind: 'original', label: 'Documento original', file, hint: 'Como foi enviado, antes das assinaturas' },
        ...(e.value.has_certificate ? [{ kind: 'certificate', label: 'Comprovante', hint: 'Com as provas de integridade' }] : []),
        { kind: 'package', label: 'Trilha completa (.zip)', hint: `Assinado, original, comprovante${proofs.value?.seal?.issued ? ' selado' : ''}${tsr} e instruções` },
    ];
});
const retrying = ref<string | null>(null);
function retryProof(kind: 'timestamp' | 'seal') {
    retrying.value = kind;
    router.post(route('envelopes.proofs.retry', [e.value.id, kind]), {}, { preserveScroll: true, onFinish: () => (retrying.value = null) });
}
function copyId() {
    navigator.clipboard?.writeText(e.value.id.toUpperCase());
    toast('Identificador do envelope copiado.');
}
const AUTH_ICONS: Record<AuthMethod, unknown> = { link: Link2, signature: PenLine, email: MailCheck, sms: MessageSquareText, whatsapp: MessageCircle, document: IdCard, selfie: ScanFace };
/** Fotos do documento pessoal ou a selfie com documento (só para quem gerencia o envelope; cada visualização fica no histórico). */
const docsOf = ref<RecipientInfo | null>(null);
const docsSelfie = computed(() => docsOf.value?.auth_method === 'selfie' || !!docsOf.value?.identity_documents?.every((d) => d.side === 'selfie'));
const docsOpen = computed({ get: () => !!docsOf.value, set: (v: boolean) => !v && (docsOf.value = null) });
/** Documentos enviados por quem assina (pedidos em Preparar), com a mesma regra das fotos. */
const filesOf = ref<RecipientInfo | null>(null);
const filesOpen = computed({ get: () => !!filesOf.value, set: (v: boolean) => !v && (filesOf.value = null) });
const recipientState = (r: EnvelopeInfo['recipients'][number]) => {
    if (r.status === 'declined') return { tone: 'danger' as const, text: `Recusou em ${formatDateTime(r.declined_at)}` };
    if (['signed', 'completed'].includes(r.status)) return { tone: 'success' as const, text: `${r.type === 'cc' ? 'Cópia enviada' : 'Assinado'} em ${formatDateTime(r.signed_at ?? r.sent_at)}` };
    if (r.status === 'delivered') return { tone: 'info' as const, text: `Visualizou em ${formatDateTime(r.delivered_at)}` };
    if (r.status === 'sent') return { tone: 'accent' as const, text: `Convite enviado em ${formatDateTime(r.sent_at)}` };
    return { tone: 'neutral' as const, text: r.type_label };
};
</script>

<template>
    <Head :title="e.subject ?? 'Envelope'" />
    <AppLayout>
        <div class="mx-auto max-w-6xl px-4 py-6 sm:px-8 sm:py-8">
            <Link :href="route('envelopes.index')" class="mb-4 inline-flex items-center gap-1 text-sm text-ink-700 hover:text-ink-900"><ArrowLeft :size="18" />Envelopes</Link>
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div class="min-w-[12rem] flex-1">
                    <!-- Situação em pílula, como na lista e no Início. -->
                    <div class="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-ink-700">
                        <UiBadge v-if="e.deleted_at" tone="rascunho"><Trash2 :size="16" class="shrink-0" aria-hidden="true" />{{ headerStatus }}</UiBadge>
                        <UiStatus v-else :status="e.status" :label="headerStatus" />
                        <span v-if="missingText" class="min-w-0"><template v-if="waiting && waiting.total_count > 1">{{ waiting.signed_count }} de {{ waiting.total_count }} · </template>{{ missingText }}</span>
                        <span v-if="inProgress && e.expires_at">{{ missingText ? '· ' : '' }}Expira em {{ formatDate(e.expires_at, false) }}</span>
                    </div>
                    <h1 class="mt-2 text-2xl font-semibold break-words">{{ e.subject }}</h1>
                    <p class="mt-1 flex flex-wrap items-center gap-2 text-sm text-ink-700">
                        De: <a :href="`mailto:${e.sender.email}`" class="text-accent-600 hover:underline">{{ e.sender.name }}</a> |
                        <button type="button" class="inline-flex items-center gap-1 hover:text-ink-900" v-tooltip="'Copiar identificador'" @click="copyId">ID {{ e.id.slice(0, 8).toUpperCase() }}… <Copy :size="16" /></button>
                    </p>
                </div>
                <!-- Uma ação por situação; o resto no menu ⋮. -->
                <div class="flex items-center gap-2">
                    <UiButton v-if="e.deleted_at && can.manage" variant="secondary" @click="router.post(route('envelopes.restore', e.id), {}, { preserveScroll: true })">Restaurar</UiButton>
                    <template v-else-if="!e.deleted_at">
                        <UiButton v-if="can.sign_now" variant="primary" @click="router.post(route('envelopes.sign-now', e.id))">Assinar</UiButton>
                        <UiButton v-else-if="e.status === 'created' && can.manage" variant="primary" :href="route('envelopes.prepare', e.id)">Continuar editando</UiButton>
                        <UiButton v-else-if="e.status === 'correct' && can.manage" variant="primary" :href="route('envelopes.prepare', e.id)">Continuar correção</UiButton>
                        <UiButton v-else-if="inProgress && e.status !== 'correct' && can.manage" variant="secondary" @click="router.post(route('envelopes.resend', e.id), {}, { preserveScroll: true })">Reenviar</UiButton>
                        <UiButton v-else-if="e.status === 'completed' && e.has_final" variant="secondary" external :href="route('envelopes.download', [e.id, 'signed'])"><Download :size="20" />Baixar</UiButton>
                    </template>
                    <UiDropdown :items="menu" :label="`Mais ações para ${e.subject}`">
                        <UiButton variant="secondary" icon aria-label="Mais ações"><MoreVertical :size="24" /></UiButton>
                    </UiDropdown>
                </div>
            </div>

            <UiAlert v-if="e.status === 'voided'" tone="warning" class="mt-6" title="Envelope anulado">Motivo: {{ e.void_reason }}</UiAlert>
            <!-- Recusado ou expirado: o motivo e o caminho para mandar de novo (uma cópia, já com os destinatários). -->
            <UiAlert v-if="e.status === 'declined' && !e.deleted_at" tone="danger" class="mt-6" :title="declinedBy ? `${declinedBy.name} recusou` : 'Envelope recusado'">
                <p v-if="declinedBy?.decline_reason">Motivo: {{ declinedBy.decline_reason }}</p>
                <UiButton v-if="canSend" size="sm" variant="secondary" class="mt-3" @click="router.post(route('envelopes.duplicate', e.id))">Enviar de novo</UiButton>
            </UiAlert>
            <UiAlert v-if="e.status === 'expired' && !e.deleted_at" tone="warning" class="mt-6" title="O prazo para assinar terminou">
                <p v-if="e.expires_at">O envelope expirou em {{ formatDate(e.expires_at, false) }}.</p>
                <UiButton v-if="canSend" size="sm" variant="secondary" class="mt-3" @click="router.post(route('envelopes.duplicate', e.id))">Enviar de novo</UiButton>
            </UiAlert>
            <UiAlert v-if="e.status === 'correct'" tone="accent" class="mt-6" title="Em correção">
                Ninguém consegue assinar até as correções serem enviadas.
                <template v-if="can.cancel_correction"> Se abriu a correção por engano, desista: os destinatários voltam a assinar com os mesmos links.</template>
                <UiButton v-if="can.cancel_correction" size="sm" variant="secondary" class="mt-3" :loading="cancelling" @click="cancelCorrection">Desistir da correção</UiButton>
            </UiAlert>

            <div class="mt-8 grid grid-cols-1 gap-8 lg:grid-cols-[1fr_280px]">
                <div class="min-w-0">
                    <UiTabs
                        v-model="tab"
                        :tabs="[
                            { key: 'recipients', label: 'Destinatários', count: e.recipients.length },
                            { key: 'details', label: 'Detalhes' },
                            { key: 'history', label: 'Histórico' },
                        ]"
                    />
                    <div v-if="tab === 'recipients'" class="mt-4">
                        <p v-if="e.signing_order_enabled" class="mb-3 text-sm text-ink-700">Ordem de assinatura ativada</p>
                        <ol class="divide-y divide-ink-100">
                            <!-- Ícone e texto alinhados no topo: a linha longa quebra no texto, não embaixo do ícone -->
                            <li v-for="r in e.recipients" :key="r.id" class="flex items-start gap-x-4 py-4">
                                <span v-if="e.signing_order_enabled" class="mt-2 inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-canto-sm bg-ultramar text-xs font-bold text-white">{{ r.routing_order }}</span>
                                <UiAvatar :name="r.name" :color-index="r.color_index" />
                                <div class="min-w-0 flex-1 space-y-0.5 text-sm text-ink-700">
                                    <p class="text-base font-medium text-ink-900">{{ r.name }} <UiBadge v-if="['sent', 'delivered'].includes(e.status) && r.routing_order === e.current_routing_order && ['sent', 'delivered'].includes(r.status)" tone="accent">Atual</UiBadge></p>
                                    <p v-if="r.email" class="truncate" v-tooltip.truncated="r.email">{{ r.email }}</p>
                                    <p v-if="r.phone" class="flex items-start gap-1.5">
                                        <component :is="r.channel === 'sms' ? MessageSquareText : MessageCircle" :size="16" class="mt-0.5 shrink-0" aria-hidden="true" />
                                        <span class="flex min-w-0 flex-wrap items-center gap-1.5"><span class="tabular-nums">{{ formatPhone(r.phone) }}</span><span class="text-xs text-ink-500">{{ r.channel === 'sms' ? 'SMS' : 'WhatsApp' }}</span><UiBadge v-if="r.whatsapp_auth" tone="accent">Código pelo WhatsApp</UiBadge><UiBadge v-if="r.sms_auth" tone="accent">Código por SMS</UiBadge></span>
                                    </p>
                                    <p v-if="r.auth_method" class="flex items-start gap-1.5">
                                        <component :is="AUTH_ICONS[r.auth_method]" :size="16" class="mt-0.5 shrink-0" aria-hidden="true" />
                                        <span class="min-w-0">{{ r.auth_label }} <button v-if="r.identity_documents?.length" type="button" class="text-accent-600 hover:underline" @click="docsOf = r">{{ r.identity_documents.every((d) => d.side === 'selfie') ? 'Ver selfie' : 'Ver documento pessoal' }}</button></span>
                                    </p>
                                    <p v-if="r.sign_as_text" class="flex items-start gap-1.5"><Users :size="16" class="mt-0.5 shrink-0" aria-hidden="true" /><span class="min-w-0">{{ r.sign_as?.length && ['approve', 'ratify', 'receipt'].includes(r.sign_as[0]) ? r.sign_as_text : `Assina como ${r.sign_as_text.toLowerCase()}` }}</span></p>
                                    <p v-if="r.tax_id" class="flex items-start gap-1.5"><BadgeCheck :size="16" class="mt-0.5 shrink-0" aria-hidden="true" /><span class="min-w-0">{{ r.tax_id.length > 14 ? 'CNPJ' : 'CPF' }} <span class="tabular-nums">{{ r.tax_id }}</span></span></p>
                                    <p v-else-if="r.require_tax_id && !['signed', 'completed', 'declined'].includes(r.status)" class="flex items-start gap-1.5"><BadgeCheck :size="16" class="mt-0.5 shrink-0" aria-hidden="true" /><span class="min-w-0">Informa o CPF ou CNPJ antes de assinar</span></p>
                                    <p v-if="r.initials" class="flex items-start gap-1.5">
                                        <FileSignature :size="16" class="mt-0.5 shrink-0" aria-hidden="true" /><span class="min-w-0">{{ r.initialed_at ? `Rubricou as páginas em ${formatDateTime(r.initialed_at)}` : 'Rubrica todas as páginas' }}</span>
                                    </p>
                                    <p v-if="r.attachment_requests?.length" class="flex items-start gap-1.5">
                                        <FilePlus2 :size="16" class="mt-0.5 shrink-0" aria-hidden="true" />
                                        <span class="min-w-0">
                                            Documentos pedidos: {{ r.attachment_requests.map((a) => a.name).join(', ') }}
                                            <button v-if="r.attachments?.length" type="button" class="text-accent-600 hover:underline" @click="filesOf = r">Ver {{ r.attachments.length === 1 ? 'o arquivo enviado' : `os ${r.attachments.length} arquivos enviados` }}</button>
                                        </span>
                                    </p>
                                    <p v-if="r.decline_reason" class="text-danger-600">Motivo: {{ r.decline_reason }}</p>
                                    <!-- Celular: a situação embaixo dos dados (no computador, à direita) -->
                                    <div class="pt-1.5 md:hidden"><UiBadge :tone="recipientState(r).tone">{{ recipientState(r).text }}</UiBadge></div>
                                </div>
                                <div class="hidden shrink-0 pt-2 md:block"><UiBadge :tone="recipientState(r).tone">{{ recipientState(r).text }}</UiBadge></div>
                                <!-- Quem falta agora: lembrar só esta pessoa e o link para mandar pelo próprio WhatsApp ou e-mail. -->
                                <div v-if="remindable(r)" class="flex shrink-0 flex-col items-end gap-1 pt-1 sm:flex-row sm:items-center">
                                    <UiButton size="sm" variant="secondary" :loading="reminding === r.id" @click="remind(r)">Lembrar</UiButton>
                                    <UiButton size="sm" variant="ghost" icon :loading="sharing === r.id" :aria-label="`Copiar o link de assinatura de ${r.name}`" v-tooltip="'Copiar link de assinatura'" @click="shareLink(r)"><Link2 :size="18" /></UiButton>
                                </div>
                            </li>
                        </ol>
                    </div>
                    <!-- Rótulo discreto em cima, valor embaixo, em duas colunas no computador. -->
                    <dl v-else-if="tab === 'details'" class="mt-4 grid grid-cols-1 gap-x-8 gap-y-4 text-sm sm:grid-cols-2">
                        <div><dt class="text-ink-700">Nome do envelope</dt><dd class="mt-0.5 break-words">{{ e.subject }}</dd></div>
                        <div><dt class="text-ink-700">Identificador</dt><dd class="mt-0.5 font-medium tabular-nums text-xs leading-5 break-all">{{ e.id.toUpperCase() }}</dd></div>
                        <div><dt class="text-ink-700">De</dt><dd class="mt-0.5 break-words">{{ e.sender.name }}<br />{{ e.sender.email }}</dd></div>
                        <div><dt class="text-ink-700">Enviado</dt><dd class="mt-0.5">{{ formatDate(e.sent_at) }}</dd></div>
                        <div v-if="e.category"><dt class="text-ink-700">Categoria</dt><dd class="mt-0.5 break-words">{{ e.category }}</dd></div>
                        <div><dt class="text-ink-700">Última alteração</dt><dd class="mt-0.5">{{ formatDate(e.updated_at) }}</dd></div>
                        <div v-if="e.completed_at"><dt class="text-ink-700">Concluído</dt><dd class="mt-0.5">{{ formatDate(e.completed_at) }}</dd></div>
                        <div class="sm:col-span-2"><dt class="text-ink-700">Mensagem</dt><dd class="mt-0.5 break-words whitespace-pre-line">{{ e.message || '—' }}</dd></div>
                        <div v-if="e.final_sha256" class="sm:col-span-2">
                            <dt class="flex items-center gap-1 text-ink-700"><ShieldCheck :size="18" filled class="shrink-0 text-success-600" />Hash SHA-256 do documento assinado</dt>
                            <dd class="mt-0.5 font-medium tabular-nums text-xs leading-5 break-all">{{ e.final_sha256 }} · <a :href="route('verify.show', e.final_sha256)" class="text-accent-600 hover:underline">verificar</a></dd>
                        </div>
                        <div v-if="e.status === 'completed' && proofs && hasProofs" class="space-y-3 sm:col-span-2">
                            <dt class="text-ink-700">Provas do envelope</dt>
                            <dd class="space-y-3">
                                <ProofStatus v-for="k in (['timestamp', 'seal'] as const)" :key="k" :kind="k" :proof="proofs[k]" show-reason>
                                    <UiButton v-if="can.manage && proofs[k] && !proofs[k]!.issued" size="sm" variant="secondary" class="mt-3" :loading="retrying === k" @click="retryProof(k)">Reprocessar</UiButton>
                                </ProofStatus>
                            </dd>
                        </div>
                    </dl>
                    <div v-else class="mt-2">
                        <!-- Data numa coluna própria (no celular, em cima do texto) e o histórico completo no fim da lista. -->
                        <ol class="divide-y divide-linha-tabela">
                            <li v-for="a in recentAudit" :key="a.id" class="flex flex-col gap-0.5 py-3 text-sm sm:flex-row sm:gap-4">
                                <time :datetime="a.created_at" class="shrink-0 text-ink-700 tabular-nums sm:w-36">{{ formatDate(a.created_at) }}</time>
                                <span class="min-w-0 break-words">{{ a.description }}</span>
                            </li>
                        </ol>
                        <UiButton variant="secondary" size="sm" class="mt-3" @click="historyOpen = true">Abrir histórico completo</UiButton>
                    </div>
                </div>
                <aside class="min-w-0 space-y-6">
                    <UiCard v-if="downloads.length" title="Documentos" :padded="false">
                        <ul class="divide-y divide-ink-100">
                            <li v-for="d in downloads" :key="d.kind">
                                <a :href="route('envelopes.download', [e.id, d.kind])" class="flex items-start gap-3 px-4 py-3 hover:bg-ink-050 sm:px-5">
                                    <Download :size="20" class="shrink-0 text-ink-700" aria-hidden="true" />
                                    <span class="min-w-0 flex-1">
                                        <span class="block text-sm text-accent-600">{{ d.label }}</span>
                                        <span v-if="d.file" class="flex min-w-0 items-center gap-1 text-xs font-medium text-ink-900">
                                            <FileText :size="16" class="shrink-0" aria-hidden="true" /><span class="min-w-0 truncate" v-tooltip.truncated="d.file">{{ d.file }}</span>
                                        </span>
                                        <span class="block text-xs text-ink-700">{{ d.hint }}</span>
                                    </span>
                                </a>
                            </li>
                        </ul>
                    </UiCard>
                    <UiCard v-if="e.status === 'completed' && proofs && hasProofs" title="Provas">
                        <template #actions><button type="button" class="text-sm font-medium text-accent-600 hover:underline" @click="tab = 'details'">Ver detalhes</button></template>
                        <ul class="space-y-3 text-sm">
                            <li v-for="k in (['timestamp', 'seal'] as const)" :key="k" class="flex items-center justify-between gap-2">
                                <span>{{ k === 'timestamp' ? 'Carimbo FreeTSA' : 'Selo ICP-Brasil' }}</span>
                                <UiBadge :tone="!proofs[k] ? 'neutral' : proofs[k]!.issued ? 'success' : proofs[k]!.status === 'failed' ? 'danger' : 'warning'">
                                    {{ !proofs[k] ? 'Não aplicado' : proofs[k]!.issued ? formatDate(proofs[k]!.issued_at, false) : proofs[k]!.status === 'failed' ? 'Falhou' : 'Pendente' }}
                                </UiBadge>
                            </li>
                        </ul>
                    </UiCard>
                </aside>
            </div>
        </div>

        <UiModal v-model:open="historyOpen" title="Histórico do envelope" size="full">
            <dl class="grid grid-cols-1 gap-x-12 gap-y-4 text-sm sm:px-4 md:grid-cols-2">
                <div><dt class="text-ink-700">Assunto</dt><dd class="mt-0.5 break-words">{{ e.subject }}</dd></div>
                <div><dt class="text-ink-700">Documentos</dt><dd class="mt-0.5 break-words">{{ e.documents.map((d) => d.name).join(', ') }}</dd></div>
                <div><dt class="text-ink-700">ID do envelope</dt><dd class="mt-0.5 font-medium tabular-nums break-all">{{ e.id.toUpperCase() }}</dd></div>
                <div><dt class="text-ink-700">Destinatários</dt><dd class="mt-0.5 break-words">{{ e.recipients.map((r) => r.name).join(', ') }}</dd></div>
                <div><dt class="text-ink-700">Data de envio</dt><dd class="mt-0.5">{{ formatDate(e.sent_at) }}</dd></div>
                <div><dt class="text-ink-700">Situação</dt><dd class="mt-0.5">{{ e.status_label }}</dd></div>
                <div><dt class="text-ink-700">Criado em</dt><dd class="mt-0.5">{{ formatDate(e.created_at) }}</dd></div>
                <div><dt class="text-ink-700">Titular</dt><dd class="mt-0.5">{{ e.sender.name }}</dd></div>
                <div class="md:col-span-2"><dt class="text-ink-700">Hash SHA-256 (original / assinado)</dt><dd class="mt-0.5 font-medium tabular-nums text-xs leading-5 break-all">{{ e.original_sha256 ?? '—' }}<br />{{ e.final_sha256 ?? '—' }}</dd></div>
            </dl>
            <h3 class="mt-8 mb-2 text-base font-semibold sm:px-4">Atividades</h3>
            <div class="relative overflow-x-auto sm:px-4">
                <!-- Celular: hora e atividade, com quem agiu embaixo da hora (as demais colunas ficam escondidas; na impressão, todas). -->
                <table class="ods-table">
                    <thead>
                        <tr>
                            <th>Hora</th><th class="hidden md:table-cell print:table-cell">Usuário</th><th class="hidden md:table-cell print:table-cell">Ação</th><th>Atividade</th><th class="hidden md:table-cell print:table-cell">Situação</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="a in audit" :key="a.id">
                            <td class="whitespace-nowrap">{{ formatDate(a.created_at) }}<span v-if="a.actor_name" class="block text-xs text-ink-700 md:hidden print:hidden">{{ a.actor_name }}</span></td>
                            <td class="hidden md:table-cell print:table-cell">{{ a.actor_name }}<br /><span class="text-xs text-ink-700">{{ a.source }}{{ a.ip ? `: ${a.ip}` : '' }}</span></td>
                            <td class="hidden md:table-cell print:table-cell">{{ a.action_label }}</td>
                            <td class="break-words">{{ a.description }}<span v-if="a.document_sha256" class="block font-medium tabular-nums text-[11px] break-all text-ink-700">SHA-256 {{ a.document_sha256 }}</span></td>
                            <td class="hidden md:table-cell print:table-cell">{{ a.envelope_status }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <template #footer>
                <UiButton variant="secondary" @click="printPage">Imprimir</UiButton>
                <UiButton v-if="e.has_final" variant="primary" external :href="route('envelopes.download', [e.id, 'certificate'])"><Download :size="20" />Baixar comprovante</UiButton>
            </template>
        </UiModal>

        <UiModal v-model:open="docsOpen" :title="docsSelfie ? `Selfie com documento de ${docsOf?.name ?? ''}` : `Documento pessoal de ${docsOf?.name ?? ''}`" size="lg">
            <p v-if="docsSelfie" class="text-sm text-ink-700">Foto tirada pela câmera da frente do navegador, com o rosto detectado na moldura e o documento ao lado (o sistema não compara o rosto com a foto do documento). Ela também vai nos anexos da trilha de assinaturas do documento assinado; aqui, cada visualização fica no histórico do envelope.</p>
            <p v-else class="text-sm text-ink-700">Fotos da frente e do verso tiradas pela câmera do navegador na hora da assinatura (o sistema não confere o documento). Elas também vão nos anexos da trilha de assinaturas do documento assinado; aqui, cada visualização fica no histórico do envelope.</p>
            <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
                <figure v-for="d in docsOf?.identity_documents ?? []" :key="d.id">
                    <img :src="d.url" :alt="d.side === 'selfie' ? 'Selfie com o documento pessoal' : `${d.side_label} do documento pessoal`" class="w-full rounded-sm border border-ink-100" loading="lazy" />
                    <figcaption class="mt-1 text-xs text-ink-700">{{ d.side_label }} · {{ d.type_label }} · {{ formatDate(d.captured_at) }}<span class="mt-0.5 block font-medium tabular-nums break-all">SHA-256 {{ d.sha256 }}</span></figcaption>
                </figure>
            </div>
        </UiModal>
        <!-- Documentos enviados por quem assina (pedidos em Preparar): cada abertura fica no histórico -->
        <UiModal v-model:open="filesOpen" :title="`Documentos enviados por ${filesOf?.name ?? ''}`" size="md">
            <p class="text-sm text-ink-700">Arquivos enviados antes da assinatura, guardados cifrados. Só você e os administradores da conta os abrem, e cada abertura fica no histórico do envelope; a trilha de assinaturas lista o nome e o SHA-256 de cada um.</p>
            <ul class="mt-4 divide-y divide-linha-tabela">
                <li v-for="f in filesOf?.attachments ?? []" :key="f.id" class="flex flex-wrap items-start gap-x-3 gap-y-2 py-3">
                    <FileText :size="20" class="mt-0.5 shrink-0 text-ink-500" aria-hidden="true" />
                    <div class="min-w-[12rem] flex-1">
                        <p class="text-sm font-medium">{{ f.request }}</p>
                        <p class="truncate text-sm text-ink-700" v-tooltip.truncated="f.name">{{ f.name }} · {{ bytes(f.size) }} · {{ formatDate(f.uploaded_at) }}</p>
                        <p class="font-medium tabular-nums text-xs break-all text-ink-700">SHA-256 {{ f.sha256 }}</p>
                    </div>
                    <div class="flex gap-2">
                        <UiButton size="sm" variant="secondary" external :href="f.url" target="_blank" rel="noopener"><Eye :size="18" />Abrir</UiButton>
                        <UiButton size="sm" variant="secondary" external :href="`${f.url}?baixar=1`"><Download :size="18" />Baixar</UiButton>
                    </div>
                </li>
            </ul>
        </UiModal>
        <VoidDialog v-model:open="voidOpen" :envelope-id="e.id" />
        <CorrectDialog v-model:open="correctOpen" :envelope-id="e.id" />
        <MoveDialog v-model:open="moveOpen" :ids="[e.id]" />
        <!-- Link de assinatura copiado: o endereço à vista, para copiar de novo ou conferir. -->
        <UiModal v-model:open="sharedOpen" :title="`Link de assinatura de ${shared?.name ?? ''}`" size="sm">
            <p class="text-sm text-ink-700">O link foi copiado. Envie só para essa pessoa (é pessoal), pelo seu WhatsApp ou e-mail. O link do convite continua valendo.</p>
            <UiCopyField v-if="shared" class="mt-4" :value="shared.url" what="Link" />
            <p v-if="shared?.expires_at" class="mt-2 text-xs text-ink-700">Vale até {{ formatDate(shared.expires_at, false) }}.</p>
            <template #footer><UiButton variant="primary" @click="sharedOpen = false">Fechar</UiButton></template>
        </UiModal>
    </AppLayout>
</template>
