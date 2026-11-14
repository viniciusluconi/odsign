<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { ArrowLeft, Copy, MoreVertical, Download, FileText, ShieldCheck, MessageCircle, MessageSquareText, PenLine, IdCard, Link2, MailCheck, ScanFace } from '@/icons';
import AppLayout from '@/Layouts/AppLayout.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiTabs from '@/Components/ui/UiTabs.vue';
import UiDropdown from '@/Components/ui/UiDropdown.vue';
import UiAvatar from '@/Components/ui/UiAvatar.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiModal from '@/Components/ui/UiModal.vue';
import UiAlert from '@/Components/ui/UiAlert.vue';
import VoidDialog from '@/Components/VoidDialog.vue';
import ProofStatus from '@/Components/Proofs/ProofStatus.vue';
import { envelopeMenu } from '@/Components/EnvelopeActions';
import { formatDate } from '@/lib/format';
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

const props = defineProps<{ envelope: EnvelopeInfo; audit: Audit[]; can: { manage: boolean; sign_now: boolean }; templatesEnabled: boolean }>();
const tab = ref('recipients');
const historyOpen = ref(new URLSearchParams(window.location.search).has('historico'));
const voidOpen = ref(false);
const e = computed(() => props.envelope);
const inProgress = computed(() => ['sent', 'delivered', 'correct'].includes(e.value.status));

const headerStatus = computed(() => {
    if (e.value.deleted_at) return 'Eliminado';
    if (inProgress.value) return 'Aguardando outras pessoas';
    return e.value.status_label;
});
const menu = computed(() => envelopeMenu({ id: e.value.id, status: e.value.status, deleted: !!e.value.deleted_at }, { canManage: props.can.manage, templates: props.templatesEnabled, onVoid: () => (voidOpen.value = true), onHistory: () => (historyOpen.value = true) }));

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
        ...(e.value.has_certificate ? [{ kind: 'certificate', label: 'Relatório', hint: 'Comprovante com as provas de integridade' }] : []),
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
const recipientState = (r: EnvelopeInfo['recipients'][number]) => {
    if (r.status === 'declined') return { tone: 'danger' as const, text: `Recusou em ${formatDate(r.declined_at)}` };
    if (['signed', 'completed'].includes(r.status)) return { tone: 'success' as const, text: `${r.type === 'cc' ? 'Cópia enviada' : 'Assinado'} em ${formatDate(r.signed_at ?? r.sent_at)}` };
    if (r.status === 'delivered') return { tone: 'info' as const, text: `Visualizou em ${formatDate(r.delivered_at)}` };
    if (r.status === 'sent') return { tone: 'accent' as const, text: `${r.type_label} — enviado em ${formatDate(r.sent_at)}` };
    return { tone: 'neutral' as const, text: r.type_label };
};
</script>

<template>
    <Head :title="e.subject ?? 'Envelope'" />
    <AppLayout>
        <div class="mx-auto max-w-6xl px-4 py-6 sm:px-8 sm:py-8">
            <Link :href="route('envelopes.index')" class="mb-4 inline-flex items-center gap-1 text-sm text-ink-700 hover:text-ink-900"><ArrowLeft :size="18" />Envelopes</Link>
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div class="min-w-0">
                    <p class="text-sm font-medium" :class="{ 'text-success-600': e.status === 'completed', 'text-danger-600': e.status === 'declined' }">
                        {{ headerStatus }}<span v-if="inProgress && e.expires_at" class="text-ink-700"> · Expira em {{ formatDate(e.expires_at, false) }}</span>
                    </p>
                    <h1 class="mt-1 text-2xl font-semibold break-words">{{ e.subject }}</h1>
                    <p class="mt-1 flex flex-wrap items-center gap-2 text-sm text-ink-700">
                        De: <a :href="`mailto:${e.sender.email}`" class="text-accent-600 hover:underline">{{ e.sender.name }}</a> |
                        <button type="button" class="inline-flex items-center gap-1 hover:text-ink-900" v-tooltip="'Copiar identificador'" @click="copyId">ID {{ e.id.slice(0, 8).toUpperCase() }}… <Copy :size="16" /></button>
                    </p>
                </div>
                <div class="flex items-center gap-2">
                    <UiButton v-if="can.sign_now" variant="primary" @click="router.post(route('envelopes.sign-now', e.id))">Assinar</UiButton>
                    <UiButton v-else-if="e.status === 'created' && can.manage" variant="primary" :href="route('envelopes.prepare', e.id)">Continuar editando</UiButton>
                    <UiButton v-else-if="inProgress && e.status !== 'correct' && can.manage" variant="secondary" @click="router.post(route('envelopes.resend', e.id), {}, { preserveScroll: true })">Reenviar</UiButton>
                    <UiDropdown :items="menu" :label="`Mais ações para ${e.subject}`">
                        <button type="button" class="rounded-sm border border-ink-500 p-2 hover:bg-ink-050" aria-label="Mais ações"><MoreVertical :size="24" /></button>
                    </UiDropdown>
                </div>
            </div>

            <UiAlert v-if="e.status === 'voided'" tone="warning" class="mt-6" title="Envelope anulado">Motivo: {{ e.void_reason }}</UiAlert>
            <UiAlert v-if="e.status === 'correct'" tone="accent" class="mt-6" title="Em correção">
                Os destinatários não conseguem assinar até você reenviar. <Link :href="route('envelopes.prepare', e.id)" class="font-semibold underline">Continuar correção</Link>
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
                            <li v-for="r in e.recipients" :key="r.id" class="flex flex-wrap items-center gap-x-4 gap-y-2 py-4">
                                <span v-if="e.signing_order_enabled" class="inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-canto-sm bg-ultramar text-xs font-bold text-white">{{ r.routing_order }}</span>
                                <UiAvatar :name="r.name" :color-index="r.color_index" />
                                <div class="min-w-[10rem] flex-1">
                                    <p class="font-medium">{{ r.name }} <UiBadge v-if="inProgress && r.routing_order === e.current_routing_order && ['sent', 'delivered'].includes(r.status)" tone="accent">Atual</UiBadge></p>
                                    <p class="truncate text-sm text-ink-700">{{ r.email }}</p>
                                    <p v-if="r.phone" class="flex flex-wrap items-center gap-1.5 text-sm text-ink-700">
                                        <component :is="r.channel === 'sms' ? MessageSquareText : MessageCircle" :size="16" class="shrink-0" aria-hidden="true" /><span class="tabular-nums">{{ formatPhone(r.phone) }}</span>
                                        <span class="text-xs text-ink-500">{{ r.channel === 'sms' ? 'SMS' : 'WhatsApp' }}</span>
                                        <UiBadge v-if="r.whatsapp_auth" tone="accent">Código pelo WhatsApp</UiBadge>
                                        <UiBadge v-if="r.sms_auth" tone="accent">Código por SMS</UiBadge>
                                    </p>
                                    <p v-if="r.auth_method" class="flex flex-wrap items-center gap-1.5 text-sm text-ink-700">
                                        <component :is="AUTH_ICONS[r.auth_method]" :size="16" class="shrink-0" aria-hidden="true" /><span>{{ r.auth_label }}</span>
                                        <button v-if="r.identity_documents?.length" type="button" class="text-accent-600 hover:underline" @click="docsOf = r">{{ r.identity_documents.every((d) => d.side === 'selfie') ? 'Ver selfie' : 'Ver documento pessoal' }}</button>
                                    </p>
                                    <p v-if="r.tax_id" class="text-sm text-ink-700">{{ r.tax_id.length > 14 ? 'CNPJ' : 'CPF' }} <span class="tabular-nums">{{ r.tax_id }}</span></p>
                                    <p v-else-if="r.require_tax_id && !['signed', 'completed', 'declined'].includes(r.status)" class="text-sm text-ink-700">Vai informar o CPF ou CNPJ antes de assinar</p>
                                    <p v-if="r.decline_reason" class="text-sm text-danger-600">Motivo: {{ r.decline_reason }}</p>
                                </div>
                                <UiBadge :tone="recipientState(r).tone">{{ recipientState(r).text }}</UiBadge>
                            </li>
                        </ol>
                    </div>
                    <dl v-else-if="tab === 'details'" class="mt-4 grid grid-cols-1 gap-x-8 gap-y-4 sm:grid-cols-2">
                        <div><dt class="text-sm font-medium">Nome do envelope</dt><dd class="text-sm">{{ e.subject }}</dd></div>
                        <div><dt class="text-sm font-medium">Identificador</dt><dd class="font-medium tabular-nums text-xs break-all">{{ e.id.toUpperCase() }}</dd></div>
                        <div><dt class="text-sm font-medium">De</dt><dd class="text-sm">{{ e.sender.name }}<br />{{ e.sender.email }}</dd></div>
                        <div><dt class="text-sm font-medium">Enviado</dt><dd class="text-sm">{{ formatDate(e.sent_at) }}</dd></div>
                        <div><dt class="text-sm font-medium">Última alteração</dt><dd class="text-sm">{{ formatDate(e.updated_at) }}</dd></div>
                        <div v-if="e.completed_at"><dt class="text-sm font-medium">Concluído</dt><dd class="text-sm">{{ formatDate(e.completed_at) }}</dd></div>
                        <div class="sm:col-span-2"><dt class="text-sm font-medium">Mensagem</dt><dd class="text-sm whitespace-pre-line">{{ e.message || '—' }}</dd></div>
                        <div v-if="e.final_sha256" class="sm:col-span-2">
                            <dt class="flex items-center gap-1 text-sm font-medium"><ShieldCheck :size="18" filled class="shrink-0 text-success-600" />Hash SHA-256 do documento assinado</dt>
                            <dd class="font-medium tabular-nums text-xs break-all">{{ e.final_sha256 }} · <a :href="route('verify.show', e.final_sha256)" class="text-accent-600 hover:underline">verificar</a></dd>
                        </div>
                        <div v-if="e.status === 'completed' && proofs && hasProofs" class="space-y-3 sm:col-span-2">
                            <dt class="text-sm font-medium">Provas do envelope</dt>
                            <dd class="space-y-3">
                                <ProofStatus v-for="k in (['timestamp', 'seal'] as const)" :key="k" :kind="k" :proof="proofs[k]" show-reason>
                                    <UiButton v-if="can.manage && proofs[k] && !proofs[k]!.issued" size="sm" variant="secondary" class="mt-3" :loading="retrying === k" @click="retryProof(k)">Reprocessar</UiButton>
                                </ProofStatus>
                            </dd>
                        </div>
                    </dl>
                    <div v-else class="mt-4">
                        <UiButton variant="secondary" size="sm" @click="historyOpen = true">Abrir histórico completo</UiButton>
                        <ul class="mt-4 space-y-3">
                            <li v-for="a in audit.slice(-8).reverse()" :key="a.id" class="text-sm"><span class="text-ink-700">{{ formatDate(a.created_at) }}</span> — {{ a.description }}</li>
                        </ul>
                    </div>
                </div>
                <aside class="min-w-0">
                    <h2 class="mb-3 text-lg font-semibold">Documentos</h2>
                    <ul v-if="downloads.length" class="divide-y divide-ink-100 rounded-sm border border-ink-100">
                        <li v-for="d in downloads" :key="d.kind">
                            <a :href="route('envelopes.download', [e.id, d.kind])" class="flex items-start gap-3 p-3 hover:bg-ink-050">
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
                    <template v-if="e.status === 'completed' && proofs && hasProofs">
                        <h2 class="mt-6 mb-3 text-lg font-semibold">Provas</h2>
                        <ul class="space-y-2 text-sm">
                            <li v-for="k in (['timestamp', 'seal'] as const)" :key="k" class="flex items-center justify-between gap-2">
                                <span>{{ k === 'timestamp' ? 'Carimbo FreeTSA' : 'Selo ICP-Brasil' }}</span>
                                <UiBadge :tone="!proofs[k] ? 'neutral' : proofs[k]!.issued ? 'success' : proofs[k]!.status === 'failed' ? 'danger' : 'warning'">
                                    {{ !proofs[k] ? 'Não aplicado' : proofs[k]!.issued ? formatDate(proofs[k]!.issued_at) : proofs[k]!.status === 'failed' ? 'Falhou' : 'Pendente' }}
                                </UiBadge>
                            </li>
                        </ul>
                        <button type="button" class="mt-2 text-sm text-accent-600 hover:underline" @click="tab = 'details'">Ver detalhes</button>
                    </template>
                </aside>
            </div>
        </div>

        <UiModal v-model:open="historyOpen" title="Histórico do envelope" size="full">
            <dl class="grid grid-cols-1 gap-x-12 gap-y-5 px-4 md:grid-cols-2">
                <div><dt class="font-medium">Assunto</dt><dd class="text-sm">{{ e.subject }}</dd></div>
                <div><dt class="font-medium">Documentos</dt><dd class="text-sm">{{ e.documents.map((d) => d.name).join(', ') }}</dd></div>
                <div><dt class="font-medium">ID do envelope</dt><dd class="font-medium tabular-nums text-sm">{{ e.id.toUpperCase() }}</dd></div>
                <div><dt class="font-medium">Destinatários</dt><dd class="text-sm">{{ e.recipients.map((r) => r.name).join(', ') }}</dd></div>
                <div><dt class="font-medium">Data de envio</dt><dd class="text-sm">{{ formatDate(e.sent_at) }}</dd></div>
                <div><dt class="font-medium">Estado</dt><dd class="text-sm">{{ e.status_label }}</dd></div>
                <div><dt class="font-medium">Criado em</dt><dd class="text-sm">{{ formatDate(e.created_at) }}</dd></div>
                <div><dt class="font-medium">Titular</dt><dd class="text-sm">{{ e.sender.name }}</dd></div>
                <div class="md:col-span-2"><dt class="font-medium">Hash SHA-256 (original / assinado)</dt><dd class="font-medium tabular-nums text-xs break-all">{{ e.original_sha256 ?? '—' }}<br />{{ e.final_sha256 ?? '—' }}</dd></div>
            </dl>
            <h3 class="mt-8 mb-2 px-4 text-lg font-medium">Atividades</h3>
            <div class="overflow-x-auto px-4">
                <table class="ods-table">
                    <thead><tr><th>Hora</th><th>Usuário</th><th>Ação</th><th>Atividade</th><th>Estado</th></tr></thead>
                    <tbody>
                        <tr v-for="a in audit" :key="a.id">
                            <td class="whitespace-nowrap">{{ formatDate(a.created_at) }}</td>
                            <td>{{ a.actor_name }}<br /><span class="text-xs text-ink-700">{{ a.source }}{{ a.ip ? `: ${a.ip}` : '' }}</span></td>
                            <td>{{ a.action_label }}</td>
                            <td>{{ a.description }}<span v-if="a.document_sha256" class="block font-medium tabular-nums text-[11px] text-ink-700">SHA-256 {{ a.document_sha256 }}</span></td>
                            <td>{{ a.envelope_status }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <template #footer>
                <UiButton variant="secondary" @click="printPage">Imprimir</UiButton>
                <UiButton v-if="e.has_final" variant="primary" :href="route('envelopes.download', [e.id, 'certificate'])">Baixar comprovante</UiButton>
            </template>
        </UiModal>

        <UiModal v-model:open="docsOpen" :title="docsSelfie ? `Selfie com documento de ${docsOf?.name ?? ''}` : `Documento pessoal de ${docsOf?.name ?? ''}`" size="lg">
            <p v-if="docsSelfie" class="text-sm text-ink-700">Foto tirada pela câmera da frente do navegador, com o rosto detectado na moldura e o documento ao lado (o sistema não compara o rosto com a foto do documento). Ela também vai nos anexos da trilha de assinaturas do documento assinado; aqui, cada visualização fica no histórico do envelope.</p>
            <p v-else class="text-sm text-ink-700">Fotos tiradas pela câmera do navegador e reconhecidas como documento de identificação. Elas também vão nos anexos da trilha de assinaturas do documento assinado; aqui, cada visualização fica no histórico do envelope.</p>
            <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
                <figure v-for="d in docsOf?.identity_documents ?? []" :key="d.id">
                    <img :src="d.url" :alt="d.side === 'selfie' ? 'Selfie com o documento pessoal' : `${d.side_label} do documento pessoal`" class="w-full rounded-sm border border-ink-100" loading="lazy" />
                    <figcaption class="mt-1 text-xs text-ink-700">{{ d.side_label }} · {{ d.type_label }} · {{ formatDate(d.captured_at) }}<span class="mt-0.5 block font-medium tabular-nums break-all">SHA-256 {{ d.sha256 }}</span></figcaption>
                </figure>
            </div>
        </UiModal>
        <VoidDialog v-model:open="voidOpen" :envelope-id="e.id" />
    </AppLayout>
</template>
