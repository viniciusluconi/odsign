<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import { WhatsApp as WhatsAppIcon, Copy, Download, Printer, FileText, MessageSquareText, Link2, Users, FileSignature, FilePlus2, Eye, BadgeCheck } from '@/icons';
import { AUTH_ICONS } from '@/lib/authMethodIcons';
import { bytes } from '@/lib/format';
import AppLayout from '@/Layouts/AppLayout.vue';
import UiBackLink from '@/Components/ui/UiBackLink.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiPageHeader from '@/Components/ui/UiPageHeader.vue';
import UiPageTabs from '@/Components/ui/UiPageTabs.vue';
import UiRowMenu from '@/Components/ui/UiRowMenu.vue';
import UiAvatar from '@/Components/ui/UiAvatar.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import UiDetail from '@/Components/ui/UiDetail.vue';
import UiStatus from '@/Components/ui/UiStatus.vue';
import UiModal from '@/Components/ui/UiModal.vue';
import UiAlert from '@/Components/ui/UiAlert.vue';
import VoidDialog from '@/Components/VoidDialog.vue';
import CorrectDialog from '@/Components/CorrectDialog.vue';
import MoveDialog from '@/Components/MoveDialog.vue';
import UiCopyField from '@/Components/ui/UiCopyField.vue';
import UiTableScroll from '@/Components/ui/UiTableScroll.vue';
import { http } from '@/lib/http';
import { copyText } from '@/lib/clipboard';
import { useFeature } from '@/composables/useFeature';
import { useBusyAction } from '@/composables/useBusyAction';
import ProofStatus from '@/Components/Proofs/ProofStatus.vue';
import { confirmDeleteEnvelope, envelopeMenu } from '@/Components/EnvelopeActions';
import ConfirmDialog from '@/Components/ConfirmDialog.vue';
import { useConfirm } from '@/composables/useConfirm';
import { formatDate, formatDateTime } from '@/lib/format';
import { formatPhone } from '@/lib/phone';
import { toast } from '@/lib/toast';
import type { EnvelopeInfo, RecipientInfo } from '@/types';

interface Audit {
    id: number;
    action: string;
    action_label: string;
    description: string;
    actor_name: string | null;
    actor_email: string | null;
    source: string;
    ip: string | null;
    envelope_status_label: string | null;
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
    // Em correção ninguém assina: o estado é "A corrigir", não "Aguardando".
    if (e.value.status === 'correct') return e.value.status_label;
    if (inProgress.value) return props.can.sign_now ? 'Aguardando você' : 'Aguardando outras pessoas';
    return e.value.status_label;
});
/** Excluir é definitivo (sem Lixeira nem Desfazer): confirma antes, com o aviso do documento assinado quando concluído. */
const { request: confirmRequest, ask } = useConfirm();
const correctOpen = ref(false);
const moveOpen = ref(false);
const menu = computed(() =>
    envelopeMenu(
        { id: e.value.id, status: e.value.status },
        {
            canManage: props.can.manage,
            canSend: canSend.value,
            templates: props.templatesEnabled,
            onVoid: () => (voidOpen.value = true),
            onCorrect: () => (correctOpen.value = true),
            onMove: has('folders') ? () => (moveOpen.value = true) : undefined,
            onHistory: () => (historyOpen.value = true),
            onDelete: () => ask(confirmDeleteEnvelope(e.value)),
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
/** Ao lado da pílula: quantos assinaram, quem falta e o prazo. */
const situation = computed(() =>
    [
        missingText.value && props.waiting && props.waiting.total_count > 1 ? `${props.waiting.signed_count} de ${props.waiting.total_count}` : null,
        missingText.value,
        inProgress.value && e.value.expires_at ? `Expira em ${formatDate(e.value.expires_at, false)}` : null,
    ]
        .filter(Boolean)
        .join(' · '),
);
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
/** Assinar, Reenviar e Enviar de novo: o carregamento no botão e um clique só. */
const { busy, run } = useBusyAction();
const cancelling = ref(false);
function cancelCorrection() {
    router.post(route('envelopes.correct.cancel', e.value.id), {}, { preserveScroll: true, onStart: () => (cancelling.value = true), onFinish: () => (cancelling.value = false) });
}
/** As últimas atividades da aba Histórico, da mais recente para a mais antiga (a trilha inteira fica na janela). */
const recentAudit = computed(() => props.audit.slice(-8).reverse());

const historyActions = computed(() => [
    { label: 'Imprimir', icon: Printer, action: () => window.print() },
    { label: 'Baixar comprovante', icon: Download, href: route('envelopes.download', [e.value.id, 'certificate']), hidden: !e.value.has_final },
]);
const proofs = computed(() => e.value.proofs ?? null);
const hasProofs = computed(() => !!proofs.value && (!!proofs.value.timestamp || !!proofs.value.seal));
/**
 * Arquivos para baixar, na ordem da área Documentos (antes da conclusão só existe o original). O original e o assinado
 * levam o nome do documento na segunda linha (os outros, a dica) e o ícone de baixar fica à direita; o carimbo e o selo
 * ficam só na aba Detalhes (o cartão Provas da lateral saiu em 02/12/2026).
 */
type DownloadItem = { kind: string; label: string; hint: string; file?: string; href?: string };
const downloads = computed<DownloadItem[]>(() => {
    if (!e.value.documents.length) return [];
    const file = e.value.documents.map((d) => d.name).join(', ');
    // O PDF que chegou com assinatura digital, como veio: só nele ela vale (e só quem gerencia o envelope o baixa).
    const uploaded = e.value.documents
        .filter((d) => d.digitally_signed && props.can.manage)
        .map((d) => ({ kind: `uploaded-${d.id}`, label: 'Arquivo com a assinatura digital', file: d.name, hint: '', href: route('documents.uploaded', [e.value.id, d.id]) }));
    if (!e.value.has_final) return [{ kind: 'original', label: 'Documento original', file, hint: 'Ainda não concluído' }, ...uploaded];
    const tsr = proofs.value?.timestamp?.issued ? ', carimbo do tempo (.tsr)' : '';
    return [
        { kind: 'signed', label: 'Documento assinado', file, hint: 'Com a trilha de assinaturas no final' },
        { kind: 'original', label: 'Documento original', file, hint: 'Como foi enviado, antes das assinaturas' },
        ...uploaded,
        ...(e.value.has_certificate ? [{ kind: 'certificate', label: 'Comprovante', hint: 'Com as provas de integridade' }] : []),
        { kind: 'package', label: 'Trilha completa (.zip)', hint: `Assinado, original, comprovante${proofs.value?.seal?.issued ? ' selado' : ''}${tsr} e instruções` },
    ];
});
const retrying = ref<string | null>(null);
function retryProof(kind: 'timestamp' | 'seal') {
    retrying.value = kind;
    router.post(route('envelopes.proofs.retry', [e.value.id, kind]), {}, { preserveScroll: true, onFinish: () => (retrying.value = null) });
}
const copyId = () => copyText(e.value.id.toUpperCase(), 'Identificador do envelope');
/** Fotos do documento pessoal ou a selfie com documento (só para quem gerencia o envelope; cada visualização fica no histórico). */
const docsOf = ref<RecipientInfo | null>(null);
const docsSelfie = computed(() => docsOf.value?.auth_method === 'selfie' || !!docsOf.value?.identity_documents?.every((d) => d.side === 'selfie'));
const docsOpen = computed({ get: () => !!docsOf.value, set: (v: boolean) => !v && (docsOf.value = null) });
/** Documentos enviados por quem assina (pedidos em Preparar), com a mesma regra das fotos. */
const filesOf = ref<RecipientInfo | null>(null);
const filesOpen = computed({ get: () => !!filesOf.value, set: (v: boolean) => !v && (filesOf.value = null) });
/** Situação do destinatário: o selo curto e, fora dele, a data (08/12/2026). */
const recipientState = (r: EnvelopeInfo['recipients'][number]) => {
    if (r.status === 'declined') return { tone: 'danger' as const, label: 'Recusou', at: r.declined_at };
    if (['signed', 'completed'].includes(r.status)) return { tone: 'success' as const, label: r.type === 'cc' ? 'Cópia enviada' : 'Assinado', at: r.signed_at ?? r.sent_at };
    if (r.status === 'delivered') return { tone: 'info' as const, label: 'Visualizou', at: r.delivered_at };
    if (r.status === 'sent') return { tone: 'accent' as const, label: 'Convite enviado', at: r.sent_at };
    return { tone: 'neutral' as const, label: r.type_label, at: null };
};
</script>

<template>
    <Head :title="e.subject ?? 'Envelope'" />
    <AppLayout>
        <div class="ods-page">
            <UiBackLink :href="route('envelopes.index')" label="Envelopes" />
            <UiPageHeader :title="e.subject || '(sem assunto)'">
                <template #description>
                    <!-- Situação em pílula, como na lista e no Início. -->
                    <span class="flex flex-wrap items-center gap-x-2 gap-y-1"><UiStatus :status="e.status" :label="headerStatus" /><span v-if="situation" class="min-w-0">{{ situation }}</span></span>
                    <span class="mt-2 flex flex-wrap items-center gap-x-1">
                        De: <a :href="`mailto:${e.sender.email}`" class="min-w-0 text-accent-600 hover:underline">{{ e.sender.name }}</a> ·
                        <button type="button" class="ods-hit inline-flex items-center gap-1 hover:text-on-surface" v-tooltip="'Copiar identificador'" @click="copyId">ID {{ e.id.slice(0, 8).toUpperCase() }}… <Copy :size="16" /></button>
                    </span>
                </template>
                <!-- Uma ação por situação; o resto no menu ⋮. -->
                <UiButton v-if="can.sign_now" variant="primary" :loading="busy === 'sign'" @click="run('sign', route('envelopes.sign-now', e.id))">Assinar</UiButton>
                <UiButton v-else-if="e.status === 'created' && can.manage" variant="primary" :href="route('envelopes.prepare', e.id)">Continuar editando</UiButton>
                <UiButton v-else-if="e.status === 'correct' && can.manage" variant="primary" :href="route('envelopes.prepare', e.id)">Continuar correção</UiButton>
                <UiButton v-else-if="inProgress && e.status !== 'correct' && can.manage" variant="secondary" :loading="busy === 'resend'" @click="run('resend', route('envelopes.resend', e.id), {}, { preserveScroll: true })">Reenviar</UiButton>
                <UiButton v-else-if="e.status === 'completed' && e.has_final" variant="secondary" external :href="route('envelopes.download', [e.id, 'signed'])"><Download :size="18" />Baixar</UiButton>
                <UiRowMenu :items="menu" :label="`Mais ações para ${e.subject}`" />
            </UiPageHeader>

            <UiAlert v-if="e.status === 'voided'" tone="warning" class="mb-6" title="Envelope anulado">Motivo: {{ e.void_reason }}</UiAlert>
            <!-- Recusado ou expirado: o motivo e o caminho para mandar de novo (uma cópia, já com os destinatários). -->
            <UiAlert v-if="e.status === 'declined'" tone="danger" class="mb-6" :title="declinedBy ? `${declinedBy.name} recusou` : 'Envelope recusado'">
                <p v-if="declinedBy?.decline_reason">Motivo: {{ declinedBy.decline_reason }}</p>
                <template v-if="canSend" #action><UiButton variant="ghost" :loading="busy === 'duplicate'" @click="run('duplicate', route('envelopes.duplicate', e.id))">Enviar de novo</UiButton></template>
            </UiAlert>
            <UiAlert v-if="e.status === 'expired'" tone="warning" class="mb-6" title="O prazo para assinar terminou">
                <p v-if="e.expires_at">O envelope expirou em {{ formatDate(e.expires_at, false) }}.</p>
                <template v-if="canSend" #action><UiButton variant="ghost" :loading="busy === 'duplicate'" @click="run('duplicate', route('envelopes.duplicate', e.id))">Enviar de novo</UiButton></template>
            </UiAlert>
            <UiAlert v-if="e.status === 'correct'" tone="accent" class="mb-6" title="Em correção">
                Ninguém consegue assinar até as correções serem enviadas.
                <template v-if="can.cancel_correction"> Se abriu a correção por engano, desista: os destinatários voltam a assinar com os mesmos links.</template>
                <template v-if="can.cancel_correction" #action><UiButton variant="ghost" :loading="cancelling" @click="cancelCorrection">Desistir da correção</UiButton></template>
            </UiAlert>

            <!-- As abas na linha toda do conteúdo, acima das duas colunas (08/12/2026). -->
            <UiPageTabs
                v-model="tab"
                label="Seções do envelope"
                :tabs="[
                    { key: 'recipients', label: 'Destinatários', count: e.recipients.length },
                    { key: 'details', label: 'Detalhes' },
                    { key: 'history', label: 'Histórico' },
                ]"
            />
            <div class="grid grid-cols-1 gap-6 lg:grid-cols-[minmax(0,1fr)_280px]">
                <div class="min-w-0">
                    <div v-if="tab === 'recipients'">
                        <p v-if="e.signing_order_enabled" class="mb-3 text-sm text-on-surface-variant">Ordem de assinatura ativada</p>
                        <!-- Uma linha por destinatário, num cartão só com divisórias (08/12/2026), como as listas do Início. -->
                        <ol class="@container/people ods-panel divide-y divide-outline-variant">
                            <!-- Ícone e texto alinhados no topo: a linha longa quebra no texto, não embaixo do ícone. Sem largura para tudo (no celular e
                                 em 1024 px, com o menu e os Documentos ao lado), a situação e as ações ficam embaixo do texto. -->
                            <li v-for="r in e.recipients" :key="r.id" class="grid grid-cols-[auto_minmax(0,1fr)] items-start gap-x-4 p-4 sm:px-6 @min-[36rem]/people:flex">
                                <span class="flex shrink-0 items-center gap-4">
                                    <span v-if="e.signing_order_enabled" class="inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-primary text-xs font-semibold text-primary-foreground">{{ r.routing_order }}</span>
                                    <UiAvatar :name="r.name" :color-index="r.color_index" />
                                </span>
                                <div class="min-w-0 flex-1 space-y-0.5 text-sm text-on-surface-variant">
                                    <p class="font-medium text-on-surface">{{ r.name }} <UiBadge v-if="['sent', 'delivered'].includes(e.status) && r.routing_order === e.current_routing_order && ['sent', 'delivered'].includes(r.status)" tone="accent">Atual</UiBadge></p>
                                    <p v-if="r.email" class="truncate" v-tooltip.truncated="r.email">{{ r.email }}</p>
                                    <p v-if="r.phone" class="flex items-start gap-1.5">
                                        <component :is="r.channel === 'sms' ? MessageSquareText : WhatsAppIcon" :size="16" class="mt-0.5 shrink-0" aria-hidden="true" />
                                        <span class="flex min-w-0 flex-wrap items-center gap-1.5"><span>{{ formatPhone(r.phone) }}</span><span class="text-xs text-on-surface-variant">{{ r.channel === 'sms' ? 'SMS' : 'WhatsApp' }}</span><UiBadge v-if="r.whatsapp_auth" tone="accent">Código pelo WhatsApp</UiBadge><UiBadge v-if="r.sms_auth" tone="accent">Código por SMS</UiBadge></span>
                                    </p>
                                    <p v-if="r.auth_method" class="flex items-start gap-1.5">
                                        <component :is="AUTH_ICONS[r.auth_method]" :size="16" class="mt-0.5 shrink-0" aria-hidden="true" />
                                        <span class="min-w-0">{{ r.auth_label }} <UiButton v-if="r.identity_documents?.length" variant="link" @click="docsOf = r">{{ r.identity_documents.every((d) => d.side === 'selfie') ? 'Ver selfie' : 'Ver documento pessoal' }}<span class="sr-only"> de {{ r.name }}</span></UiButton></span>
                                    </p>
                                    <p v-if="r.sign_as_text" class="flex items-start gap-1.5"><Users :size="16" class="mt-0.5 shrink-0" aria-hidden="true" /><span class="min-w-0">{{ r.sign_as?.length && ['approve', 'ratify', 'receipt'].includes(r.sign_as[0]) ? r.sign_as_text : `Assina como ${r.sign_as_text.toLowerCase()}` }}</span></p>
                                    <p v-if="r.tax_id" class="flex items-start gap-1.5"><BadgeCheck :size="16" class="mt-0.5 shrink-0" aria-hidden="true" /><span class="min-w-0">{{ r.tax_id.length > 14 ? 'CNPJ' : 'CPF' }} {{ r.tax_id }}</span></p>
                                    <p v-else-if="r.require_tax_id && !['signed', 'completed', 'declined'].includes(r.status)" class="flex items-start gap-1.5"><BadgeCheck :size="16" class="mt-0.5 shrink-0" aria-hidden="true" /><span class="min-w-0">Informa o {{ r.sign_as?.includes('witness') ? 'CPF' : 'CPF ou CNPJ' }} antes de assinar</span></p>
                                    <p v-if="r.initials" class="flex items-start gap-1.5">
                                        <FileSignature :size="16" class="mt-0.5 shrink-0" aria-hidden="true" /><span class="min-w-0">{{ r.initialed_at ? `Rubricou as páginas em ${formatDateTime(r.initialed_at)}` : 'Rubrica todas as páginas' }}</span>
                                    </p>
                                    <p v-if="r.attachment_requests?.length" class="flex items-start gap-1.5">
                                        <FilePlus2 :size="16" class="mt-0.5 shrink-0" aria-hidden="true" />
                                        <span class="min-w-0">
                                            Documentos pedidos: {{ r.attachment_requests.map((a) => a.name).join(', ') }}
                                            <UiButton v-if="r.attachments?.length" variant="link" @click="filesOf = r">Ver {{ r.attachments.length === 1 ? 'o arquivo enviado' : `os ${r.attachments.length} arquivos enviados` }}<span class="sr-only"> por {{ r.name }}</span></UiButton>
                                        </span>
                                    </p>
                                    <p v-if="r.decline_reason" class="text-danger-600">Motivo: {{ r.decline_reason }}</p>
                                    <!-- A situação embaixo dos dados (com largura, à direita) -->
                                    <div class="flex flex-wrap items-center gap-x-2 gap-y-1 pt-1.5 text-xs @min-[36rem]/people:hidden">
                                        <UiBadge :tone="recipientState(r).tone">{{ recipientState(r).label }}</UiBadge>
                                        <span v-if="recipientState(r).at">{{ formatDateTime(recipientState(r).at) }}</span>
                                    </div>
                                </div>
                                <div class="hidden min-h-10 shrink-0 flex-col items-end justify-center gap-1 text-xs text-on-surface-variant @min-[36rem]/people:flex">
                                    <UiBadge :tone="recipientState(r).tone">{{ recipientState(r).label }}</UiBadge>
                                    <span v-if="recipientState(r).at">{{ formatDateTime(recipientState(r).at) }}</span>
                                </div>
                                <!-- Quem falta agora: lembrar só esta pessoa e o link para mandar pelo próprio WhatsApp ou e-mail. -->
                                <div v-if="remindable(r)" class="col-start-2 mt-2 flex min-h-10 shrink-0 items-center gap-1 @min-[36rem]/people:mt-0 @min-[36rem]/people:-mr-2">
                                    <UiButton size="sm" variant="secondary" :loading="reminding === r.id" @click="remind(r)">Lembrar</UiButton>
                                    <UiButton variant="ghost" icon :loading="sharing === r.id" :aria-label="`Copiar o link de assinatura de ${r.name}`" v-tooltip="'Copiar link de assinatura'" @click="shareLink(r)"><Link2 :size="24" /></UiButton>
                                </div>
                            </li>
                        </ol>
                    </div>
                    <!-- Os dados como as propriedades do Firebase: o rótulo e, ao lado, o valor. -->
                    <div v-else-if="tab === 'details'" class="space-y-6">
                        <UiCard>
                            <dl class="ods-properties">
                                <UiDetail property label="Nome do envelope" :value="e.subject" />
                                <UiDetail property label="Identificador" :value="e.id.toUpperCase()" />
                                <UiDetail property label="De" :value="`${e.sender.name} (${e.sender.email})`" />
                                <UiDetail property label="Enviado" :value="formatDateTime(e.sent_at)" />
                                <UiDetail v-if="e.category" property label="Categoria" :value="e.category" />
                                <UiDetail property label="Última alteração" :value="formatDateTime(e.updated_at)" />
                                <UiDetail v-if="e.completed_at" property label="Concluído" :value="formatDateTime(e.completed_at)" />
                                <UiDetail property label="Mensagem"><span class="whitespace-pre-line">{{ e.message || '—' }}</span></UiDetail>
                                <UiDetail v-if="e.final_sha256" property label="Hash SHA-256 do documento assinado">
                                    <span>{{ e.final_sha256 }} · <a :href="route('verify.show', e.final_sha256)" class="text-accent-600 hover:underline">verificar</a></span>
                                </UiDetail>
                            </dl>
                        </UiCard>
                        <UiCard v-if="e.status === 'completed' && proofs && hasProofs" title="Provas do envelope" :padded="false">
                            <ul class="divide-y divide-outline-variant">
                                <ProofStatus v-for="k in (['timestamp', 'seal'] as const)" :key="k" :kind="k" :proof="proofs[k]" show-reason>
                                    <UiButton v-if="can.manage && proofs[k] && !proofs[k]!.issued" size="sm" variant="secondary" class="mt-3" :loading="retrying === k" @click="retryProof(k)">Reprocessar</UiButton>
                                </ProofStatus>
                            </ul>
                        </UiCard>
                    </div>
                    <!-- Data numa coluna própria (no celular, em cima do texto) e o histórico completo no pé do cartão. -->
                    <UiCard v-else :padded="false">
                        <ol class="divide-y divide-outline-variant">
                            <li v-for="a in recentAudit" :key="a.id" class="flex flex-col gap-0.5 px-4 py-3.5 text-sm sm:flex-row sm:gap-4 sm:px-6">
                                <time :datetime="a.created_at" class="shrink-0 text-on-surface-variant sm:w-40">{{ formatDateTime(a.created_at) }}</time>
                                <span class="min-w-0 break-words">{{ a.description }}</span>
                            </li>
                        </ol>
                        <template #footer><UiButton variant="ghost" @click="historyOpen = true">Abrir histórico completo</UiButton></template>
                    </UiCard>
                </div>
                <aside class="min-w-0 space-y-6">
                    <UiCard v-if="downloads.length" title="Documentos" :padded="false">
                        <ul class="divide-y divide-outline-variant">
                            <li v-for="d in downloads" :key="d.kind">
                                <a :href="d.href ?? route('envelopes.download', [e.id, d.kind])" class="ods-list-item">
                                    <span class="ods-list-text">
                                        <span class="block font-medium">{{ d.label }}</span>
                                        <span v-if="d.file" class="ods-list-detail truncate" v-tooltip.truncated="d.file">{{ d.file }}</span>
                                        <span v-else class="ods-list-detail">{{ d.hint }}</span>
                                    </span>
                                    <Download :size="20" aria-hidden="true" />
                                </a>
                            </li>
                        </ul>
                    </UiCard>
                </aside>
            </div>
        </div>

        <UiModal v-model:open="historyOpen" title="Histórico do envelope" size="xl">
            <template #actions><UiRowMenu :items="historyActions" label="Ações do histórico" /></template>
            <dl class="ods-history-summary ods-detail-summary grid grid-cols-1 gap-x-12 gap-y-4 text-sm md:grid-cols-2">
                <UiDetail stacked label="Assunto" :value="e.subject" />
                <UiDetail stacked label="Documentos" :value="e.documents.map((d) => d.name).join(', ')" />
                <UiDetail stacked label="ID do envelope"><span class="font-medium break-all">{{ e.id.toUpperCase() }}</span></UiDetail>
                <UiDetail stacked label="Destinatários" :value="e.recipients.map((r) => r.name).join(', ')" />
                <UiDetail stacked label="Data de envio" :value="formatDateTime(e.sent_at)" />
                <UiDetail stacked label="Situação" :value="e.status_label" />
                <UiDetail stacked label="Criado em" :value="formatDateTime(e.created_at)" />
                <UiDetail stacked label="Titular" :value="e.sender.name" />
                <UiDetail stacked class="md:col-span-2" label="Hash SHA-256 (original / assinado)"><span class="text-xs leading-5 font-medium break-all">{{ e.original_sha256 ?? '—' }}<br />{{ e.final_sha256 ?? '—' }}</span></UiDetail>
            </dl>
            <h3 class="ods-section-title mt-6 mb-2">Atividades</h3>
            <UiTableScroll class="ods-list--bleed" label="Atividades">
                <!-- Celular: hora e atividade, com quem agiu embaixo da hora (as demais colunas ficam escondidas; na impressão, todas). -->
                <table class="ods-table">
                    <thead>
                        <tr>
                            <th>Hora</th><th class="hidden md:table-cell print:table-cell">Usuário</th><th class="hidden md:table-cell print:table-cell">Ação</th><th>Atividade</th><th class="hidden md:table-cell print:table-cell">Situação</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="a in audit" :key="a.id">
                            <td class="whitespace-nowrap">{{ formatDate(a.created_at) }}<span v-if="a.actor_name" class="block text-xs text-on-surface-variant md:hidden print:hidden">{{ a.actor_name }}</span></td>
                            <td class="hidden md:table-cell print:table-cell">{{ a.actor_name }}<br /><span class="text-xs text-on-surface-variant">{{ a.source }}{{ a.ip ? `: ${a.ip}` : '' }}</span></td>
                            <td class="hidden md:table-cell print:table-cell">{{ a.action_label }}</td>
                            <td class="break-words">{{ a.description }}<span v-if="a.document_sha256" class="block font-medium text-xs break-all text-on-surface-variant">SHA-256 {{ a.document_sha256 }}</span></td>
                            <td class="hidden whitespace-nowrap md:table-cell print:table-cell">{{ a.envelope_status_label }}</td>
                        </tr>
                    </tbody>
                </table>
            </UiTableScroll>
        </UiModal>

        <UiModal v-model:open="docsOpen" :title="docsSelfie ? `Selfie com documento de ${docsOf?.name ?? ''}` : `Documento pessoal de ${docsOf?.name ?? ''}`" size="lg">
            <p v-if="docsSelfie" class="text-sm text-on-surface-variant">Foto tirada pela câmera do navegador, com o rosto detectado na moldura e o documento ao lado (o sistema não compara o rosto com a foto do documento). Ela também vai nos anexos da trilha de assinaturas do documento assinado; aqui, cada visualização fica no histórico do envelope.</p>
            <p v-else class="text-sm text-on-surface-variant">Fotos da frente e do verso tiradas pela câmera do navegador na hora da assinatura (o sistema não confere o documento). Elas também vão nos anexos da trilha de assinaturas do documento assinado; aqui, cada visualização fica no histórico do envelope.</p>
            <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
                <figure v-for="d in docsOf?.identity_documents ?? []" :key="d.id">
                    <img :src="d.url" :alt="d.side === 'selfie' ? 'Selfie com o documento pessoal' : `${d.side_label} do documento pessoal`" class="w-full rounded-sm border border-outline-variant" loading="lazy" />
                    <figcaption class="mt-1 text-xs text-on-surface-variant">{{ d.side_label }} · {{ d.type_label }} · {{ formatDateTime(d.captured_at) }}<span class="mt-0.5 block font-medium break-all">SHA-256 {{ d.sha256 }}</span></figcaption>
                </figure>
            </div>
        </UiModal>
        <!-- Documentos enviados por quem assina (pedidos em Preparar): cada abertura fica no histórico -->
        <UiModal v-model:open="filesOpen" :title="`Documentos enviados por ${filesOf?.name ?? ''}`" size="md">
            <p class="text-sm text-on-surface-variant">Arquivos enviados antes da assinatura, guardados cifrados. Só você e os administradores da conta os abrem, e cada abertura fica no histórico do envelope; a trilha de assinaturas lista o nome e o SHA-256 de cada um.</p>
            <ul class="ods-list--bleed mt-4 divide-y divide-outline-variant">
                <li v-for="f in filesOf?.attachments ?? []" :key="f.id" class="ods-list-item ods-list-item--actions">
                    <FileText :size="20" aria-hidden="true" />
                    <div class="ods-list-text">
                        <p class="font-medium">{{ f.request }}</p>
                        <p class="ods-list-detail truncate" v-tooltip.truncated="f.name">{{ f.name }} · {{ bytes(f.size) }} · {{ formatDateTime(f.uploaded_at) }}</p>
                        <p class="ods-list-detail break-all">SHA-256 {{ f.sha256 }}</p>
                    </div>
                    <div class="flex gap-2">
                        <UiButton size="sm" variant="secondary" external :href="f.url" target="_blank" rel="noopener"><Eye :size="18" />Abrir<span class="sr-only"> {{ f.name }} (abre em outra aba)</span></UiButton>
                        <UiButton size="sm" variant="secondary" external :href="`${f.url}?baixar=1`"><Download :size="18" />Baixar<span class="sr-only"> {{ f.name }}</span></UiButton>
                    </div>
                </li>
            </ul>
        </UiModal>
        <VoidDialog v-model:open="voidOpen" :envelope-id="e.id" />
        <CorrectDialog v-model:open="correctOpen" :envelope-id="e.id" />
        <MoveDialog v-model:open="moveOpen" :ids="[e.id]" />
        <ConfirmDialog v-model:request="confirmRequest" />
        <!-- Link de assinatura copiado: o endereço à vista, para copiar de novo ou conferir. -->
        <UiModal v-model:open="sharedOpen" :title="`Link de assinatura de ${shared?.name ?? ''}`" size="sm">
            <p class="text-sm text-on-surface-variant">Envie este link apenas para {{ shared?.name || 'o destinatário' }}, pelo WhatsApp ou por e-mail. O link do convite continua valendo.</p>
            <UiCopyField v-if="shared" class="mt-4" :value="shared.url" what="Link" />
            <p v-if="shared?.expires_at" class="mt-2 text-xs text-on-surface-variant">Vale até {{ formatDate(shared.expires_at, false) }}.</p>
            <template #footer><UiButton variant="primary" @click="sharedOpen = false">Fechar</UiButton></template>
        </UiModal>
    </AppLayout>
</template>
