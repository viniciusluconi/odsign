<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { ArrowLeft, Copy, MoreVertical, Download, FileText, ShieldCheck, MessageCircle, MessageSquareText } from '@lucide/vue';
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
import { formatDate, bytes } from '@/lib/format';
import { formatPhone } from '@/lib/phone';
import { toast } from '@/lib/toast';
import type { EnvelopeInfo } from '@/types';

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
const downloadOpen = ref(false);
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
const retrying = ref<string | null>(null);
function retryProof(kind: 'timestamp' | 'seal') {
    retrying.value = kind;
    router.post(route('envelopes.proofs.retry', [e.value.id, kind]), {}, { preserveScroll: true, onFinish: () => (retrying.value = null) });
}
function copyId() {
    navigator.clipboard?.writeText(e.value.id.toUpperCase());
    toast('Identificador do envelope copiado.');
}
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
        <div class="mx-auto max-w-6xl px-8 py-8">
            <Link :href="route('envelopes.index')" class="mb-4 inline-flex items-center gap-1 text-sm text-ink-700 hover:text-ink-900"><ArrowLeft :size="16" />Envelopes</Link>
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div class="min-w-0">
                    <p class="text-sm font-medium" :class="{ 'text-success-600': e.status === 'completed', 'text-danger-600': e.status === 'declined' }">
                        {{ headerStatus }}<span v-if="inProgress && e.expires_at" class="text-ink-700"> · Expira em {{ formatDate(e.expires_at, false) }}</span>
                    </p>
                    <h1 class="mt-1 text-2xl font-normal break-words">{{ e.subject }}</h1>
                    <p class="mt-1 flex flex-wrap items-center gap-2 text-sm text-ink-700">
                        De: <a :href="`mailto:${e.sender.email}`" class="text-accent-600 hover:underline">{{ e.sender.name }}</a> |
                        <button type="button" class="inline-flex items-center gap-1 hover:text-ink-900" v-tooltip="'Copiar identificador'" @click="copyId">ID {{ e.id.slice(0, 8).toUpperCase() }}… <Copy :size="14" /></button>
                    </p>
                </div>
                <div class="flex items-center gap-2">
                    <UiButton v-if="can.sign_now" variant="primary" @click="router.post(route('envelopes.sign-now', e.id))">Assinar</UiButton>
                    <UiButton v-else-if="e.status === 'created' && can.manage" variant="primary" :href="route('envelopes.prepare', e.id)">Continuar editando</UiButton>
                    <UiButton v-else-if="inProgress && e.status !== 'correct' && can.manage" variant="secondary" @click="router.post(route('envelopes.resend', e.id), {}, { preserveScroll: true })">Reenviar</UiButton>
                    <UiButton v-if="e.documents.length" variant="secondary" @click="downloadOpen = true"><Download :size="18" />Baixar</UiButton>
                    <UiDropdown :items="menu" :label="`Mais ações para ${e.subject}`">
                        <button type="button" class="rounded-sm border border-ink-500 p-2 hover:bg-ink-050" aria-label="Mais ações"><MoreVertical :size="20" /></button>
                    </UiDropdown>
                </div>
            </div>

            <UiAlert v-if="e.status === 'voided'" tone="warning" class="mt-6" title="Envelope anulado">Motivo: {{ e.void_reason }}</UiAlert>
            <UiAlert v-if="e.status === 'correct'" tone="accent" class="mt-6" title="Em correção">
                Os destinatários não conseguem assinar até você reenviar. <Link :href="route('envelopes.prepare', e.id)" class="font-semibold underline">Continuar correção</Link>
            </UiAlert>

            <div class="mt-8 grid gap-8 lg:grid-cols-[1fr_280px]">
                <div>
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
                            <li v-for="r in e.recipients" :key="r.id" class="flex items-center gap-4 py-4">
                                <span v-if="e.signing_order_enabled" class="w-6 text-center text-sm text-ink-700">{{ r.routing_order }}</span>
                                <UiAvatar :name="r.name" :color-index="r.color_index" />
                                <div class="min-w-0 flex-1">
                                    <p class="font-medium">{{ r.name }} <UiBadge v-if="inProgress && r.routing_order === e.current_routing_order && ['sent', 'delivered'].includes(r.status)" tone="accent">Atual</UiBadge></p>
                                    <p class="truncate text-sm text-ink-700">{{ r.email }}</p>
                                    <p v-if="r.phone" class="flex flex-wrap items-center gap-1.5 text-sm text-ink-700">
                                        <component :is="r.channel === 'sms' ? MessageSquareText : MessageCircle" :size="14" class="shrink-0" aria-hidden="true" /><span class="tabular-nums">{{ formatPhone(r.phone) }}</span>
                                        <span class="text-xs text-ink-500">{{ r.channel === 'sms' ? 'SMS' : 'WhatsApp' }}</span>
                                        <UiBadge v-if="r.whatsapp_auth" tone="accent">Código pelo WhatsApp</UiBadge>
                                        <UiBadge v-if="r.sms_auth" tone="accent">Código por SMS</UiBadge>
                                    </p>
                                    <p v-if="r.decline_reason" class="text-sm text-danger-600">Motivo: {{ r.decline_reason }}</p>
                                </div>
                                <UiBadge :tone="recipientState(r).tone">{{ recipientState(r).text }}</UiBadge>
                            </li>
                        </ol>
                    </div>
                    <dl v-else-if="tab === 'details'" class="mt-4 grid gap-x-8 gap-y-4 sm:grid-cols-2">
                        <div><dt class="text-sm font-medium">Nome do envelope</dt><dd class="text-sm">{{ e.subject }}</dd></div>
                        <div><dt class="text-sm font-medium">Identificador</dt><dd class="font-mono text-xs break-all">{{ e.id.toUpperCase() }}</dd></div>
                        <div><dt class="text-sm font-medium">De</dt><dd class="text-sm">{{ e.sender.name }}<br />{{ e.sender.email }}</dd></div>
                        <div><dt class="text-sm font-medium">Enviado</dt><dd class="text-sm">{{ formatDate(e.sent_at) }}</dd></div>
                        <div><dt class="text-sm font-medium">Última alteração</dt><dd class="text-sm">{{ formatDate(e.updated_at) }}</dd></div>
                        <div v-if="e.completed_at"><dt class="text-sm font-medium">Concluído</dt><dd class="text-sm">{{ formatDate(e.completed_at) }}</dd></div>
                        <div class="sm:col-span-2"><dt class="text-sm font-medium">Mensagem</dt><dd class="text-sm whitespace-pre-line">{{ e.message || '—' }}</dd></div>
                        <div v-if="e.final_sha256" class="sm:col-span-2">
                            <dt class="flex items-center gap-1 text-sm font-medium"><ShieldCheck :size="16" class="text-success-600" />Hash SHA-256 do documento assinado</dt>
                            <dd class="font-mono text-xs break-all">{{ e.final_sha256 }} · <a :href="route('verify.show', e.final_sha256)" class="text-accent-600 hover:underline">verificar</a></dd>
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
                <aside>
                    <h2 class="mb-3 text-lg font-medium">Documentos</h2>
                    <ul class="space-y-2">
                        <li v-for="d in e.documents" :key="d.id">
                            <a :href="d.url" target="_blank" class="flex items-center gap-3 rounded-sm border border-ink-100 p-3 hover:bg-ink-050">
                                <FileText :size="22" class="text-ink-700" />
                                <span class="min-w-0"><span class="block truncate text-sm text-accent-600">{{ d.name }}</span><span class="text-xs text-ink-700">{{ d.pages }} página(s) · {{ bytes(d.size) }}</span></span>
                            </a>
                        </li>
                    </ul>
                    <template v-if="e.status === 'completed' && proofs && hasProofs">
                        <h2 class="mt-6 mb-3 text-lg font-medium">Provas</h2>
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
            <dl class="grid gap-x-12 gap-y-5 px-4 md:grid-cols-2">
                <div><dt class="font-medium">Assunto</dt><dd class="text-sm">{{ e.subject }}</dd></div>
                <div><dt class="font-medium">Documentos</dt><dd class="text-sm">{{ e.documents.map((d) => d.name).join(', ') }}</dd></div>
                <div><dt class="font-medium">ID do envelope</dt><dd class="font-mono text-sm">{{ e.id.toUpperCase() }}</dd></div>
                <div><dt class="font-medium">Destinatários</dt><dd class="text-sm">{{ e.recipients.map((r) => r.name).join(', ') }}</dd></div>
                <div><dt class="font-medium">Data de envio</dt><dd class="text-sm">{{ formatDate(e.sent_at) }}</dd></div>
                <div><dt class="font-medium">Estado</dt><dd class="text-sm">{{ e.status_label }}</dd></div>
                <div><dt class="font-medium">Criado em</dt><dd class="text-sm">{{ formatDate(e.created_at) }}</dd></div>
                <div><dt class="font-medium">Titular</dt><dd class="text-sm">{{ e.sender.name }}</dd></div>
                <div class="md:col-span-2"><dt class="font-medium">Hash SHA-256 (original / assinado)</dt><dd class="font-mono text-xs break-all">{{ e.original_sha256 ?? '—' }}<br />{{ e.final_sha256 ?? '—' }}</dd></div>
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
                            <td>{{ a.description }}<span v-if="a.document_sha256" class="block font-mono text-[11px] text-ink-700">SHA-256 {{ a.document_sha256 }}</span></td>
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

        <UiModal v-model:open="downloadOpen" title="Baixar arquivos" size="sm">
            <div class="space-y-2">
                <template v-if="e.has_final">
                    <a v-if="proofs?.package" :href="route('envelopes.download', [e.id, 'package'])" class="block rounded-sm border border-ink-100 p-3 hover:bg-ink-050"><b>Tudo em um ZIP</b><span class="block text-sm text-ink-700">Contrato original, comprovante{{ proofs.seal?.issued ? ' selado' : '' }}{{ proofs.timestamp?.issued ? ', carimbo .tsr' : '' }} e instruções de verificação</span></a>
                    <a v-else :href="route('envelopes.download', [e.id, 'combined'])" class="block rounded-sm border border-ink-100 p-3 hover:bg-ink-050"><b>Tudo em um PDF</b><span class="block text-sm text-ink-700">Documento assinado + comprovante de conclusão</span></a>
                    <a :href="route('envelopes.download', [e.id, 'final'])" class="block rounded-sm border border-ink-100 p-3 hover:bg-ink-050"><b>Documento assinado</b><span class="block text-sm text-ink-700">PDF original concluído, com campos e assinaturas aplicados</span></a>
                    <a :href="route('envelopes.download', [e.id, 'certificate'])" class="block rounded-sm border border-ink-100 p-3 hover:bg-ink-050"><b>Comprovante de conclusão{{ proofs?.seal?.issued ? ' (selado)' : '' }}</b><span class="block text-sm text-ink-700">Trilha de aceite, IP, data/hora e SHA-256{{ proofs?.seal?.issued ? ', com selo eletrônico ICP-Brasil' : '' }}</span></a>
                    <a v-if="proofs?.timestamp?.issued" :href="route('envelopes.download', [e.id, 'timestamp'])" class="block rounded-sm border border-ink-100 p-3 hover:bg-ink-050"><b>Carimbo do tempo (.tsr)</b><span class="block text-sm text-ink-700">Resposta RFC 3161 da FreeTSA sobre o documento assinado</span></a>
                </template>
                <a v-else :href="route('envelopes.download', [e.id, 'original'])" class="block rounded-sm border border-ink-100 p-3 hover:bg-ink-050"><b>Documento original</b><span class="block text-sm text-ink-700">Ainda não concluído</span></a>
            </div>
        </UiModal>
        <VoidDialog v-model:open="voidOpen" :envelope-id="e.id" />
    </AppLayout>
</template>
