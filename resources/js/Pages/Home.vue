<script setup lang="ts">
import { computed, onBeforeUnmount, ref } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import { CircleHelp, Clock, ExternalLink, FileText, UploadFilled, Rocket, Sparkles, TriangleAlert, WhatsApp } from '@/icons';
import AppLayout from '@/Layouts/AppLayout.vue';
import SignupPreviewBar from '@/Components/Auth/SignupPreviewBar.vue';
import HomeEnvelope, { type HomeRow } from '@/Components/HomeEnvelope.vue';
import HomeIllustration from '@/Components/HomeIllustration.vue';
import PhoneInvite from '@/Components/PhoneInvite.vue';
import HomeUsageCard, { type HomeUsage } from '@/Components/Plans/HomeUsage.vue';
import UsageBanner from '@/Components/Plans/UsageBanner.vue';
import type { UsageBanner as UsageNotice } from '@/Components/Plans/usage';
import UiButton from '@/Components/ui/UiButton.vue';
import UiEmptyState from '@/Components/ui/UiEmptyState.vue';
import UiPageHeader from '@/Components/ui/UiPageHeader.vue';
import { formatDate } from '@/lib/format';
import { http } from '@/lib/http';
import { toast } from '@/lib/toast';
import { envelopeFileAccept } from '@/lib/envelopeFiles';
import { useFeature } from '@/composables/useFeature';
import { useBusyAction } from '@/composables/useBusyAction';

const props = defineProps<{
    /** Precisa de você: o que falta a pessoa assinar e, dos que ela enviou, o convite que não chegou ou o prazo no fim. */
    tasks: HomeRow[];
    attention: HomeRow[];
    pending: { tasks: number; attention: number };
    /** Da conta toda, para quem a vê em Envelopes; quem só envia recebe os que enviou ou recebeu. */
    progress: HomeRow[];
    recent: HomeRow[];
    /** Linha do plano para o administrador, só quando importa (dias grátis, teste, cancelado, atraso ou 80% usado). */
    plan?: { name: string; status: string; until: string | null; used: number; limit: number | null } | null;
    /** Fatura do uso perto de fechar, pronta ou recusada, só para quem paga por envelope: vem no lugar da faixa do plano. */
    usageBanner?: UsageNotice | null;
    /** Uso e consumo do plano no mês, ao lado do envio (quem não é administrador recebe só `locked`). */
    usage?: HomeUsage | { locked: true } | null;
    /** A IA pode ler o documento desta pessoa agora. */
    ai?: boolean;
    /** Precisa de ajuda?: artigos da central (vazio com os links dela desligados). */
    articles: { title: string; text: string; url: string }[];
    /** Convite para confirmar o celular, até a pessoa confirmar ou tocar em Agora não. */
    phoneInvite?: boolean;
    /** Pré-visualização do Superadmin: o Início de uma conta nova, com dados de exemplo; nada é enviado. */
    preview?: { name: string };
}>();
const page = usePage();
const { has } = useFeature();
// Assinar e Lembrar: o carregamento no botão e um clique só.
const { busy, run } = useBusyAction();
/** Sem conta (Superadmin da plataforma), não há envelopes para enviar nem para contar. */
const hasAccount = computed(() => !!props.preview || !!page.props.auth.user?.account);
const canSend = computed(() => !!props.preview || (hasAccount.value && has('envelopes.send') && page.props.auth.user?.role !== 'viewer'));
// Saudação curta com o primeiro nome (o nome inteiro quebrava em duas linhas no celular).
const firstName = computed(() => (props.preview?.name ?? page.props.auth.user?.name ?? '').trim().split(/\s+/)[0] ?? '');
const pendingCount = computed(() => props.pending.tasks + props.pending.attention);
const sign = (e: HomeRow) => run(e.id, route('envelopes.sign-now', e.id));
const remind = (e: HomeRow) => run(e.id, route('envelopes.recipients.remind', [e.id, e.remind!]), {}, { preserveScroll: true });

// ---------------------------------------------------------------- soltar o arquivo no Início já começa o envio
const ACCEPT = computed(() => envelopeFileAccept(has('docx_conversion')));
const dragging = ref(false);
const uploading = ref(false);
const fileInput = ref<HTMLInputElement | null>(null);
/**
 * Arquivos soltos ou escolhidos: o envelope do envio padrão já nasce com eles e abre Preparar, que pergunta se a IA preenche.
 * Um arquivo por requisição, como em Preparar: juntos, passariam do limite do pedido (30 MB). O que não entra é avisado, e
 * os outros seguem.
 */
async function upload(files: FileList | File[] | null | undefined) {
    const list = Array.from(files ?? []);
    if (!list.length || uploading.value) return;
    if (props.preview) return toast('Pré-visualização: nada foi enviado.', 'success');
    if (list.length > 10) {
        toast('Escolha até 10 arquivos para começar o envelope. Você pode adicionar os demais em Preparar.', 'error');
        if (fileInput.value) fileInput.value.value = '';
        return;
    }
    const tooBig = list.filter((f) => f.size > 25 * 1024 * 1024);
    tooBig.forEach((f) => toast(`${f.name}: arquivo acima de 25 MB.`, 'error'));
    uploading.value = true;
    let envelope: { id: string; url: string; error: string | null } | null = null;
    let loaded = 0;
    for (const f of list.filter((x) => !tooBig.includes(x))) {
        const body = new FormData();
        body.append('files[]', f);
        try {
            if (envelope) {
                await http(route('documents.store', envelope.id), 'POST', body);
                loaded++;
            } else {
                envelope = await http<{ id: string; url: string; error: string | null }>(route('envelopes.store'), 'POST', body);
                if (envelope.error) toast(`${f.name}: ${envelope.error}`, 'error');
                else loaded++;
            }
        } catch (e) {
            toast(`${f.name}: ${(e as Error).message}`, 'error');
        }
    }
    // Limpa o seletor: depois de um erro, escolher o mesmo arquivo de novo (já salvo como PDF) volta a enviar.
    const done = () => {
        uploading.value = false;
        if (fileInput.value) fileInput.value.value = '';
    };
    if (envelope && !left) return router.visit(envelope.url, { onFinish: done });
    done();
    // A pessoa já está em outra tela: ela não é puxada de volta.
    const url = envelope?.url;
    if (url) toast(`${loaded ? (loaded === 1 ? 'O documento foi carregado. ' : 'Os documentos foram carregados. ') : ''}O envelope está em Envelopes › Rascunhos.`, 'success', { label: 'Abrir', run: () => router.visit(url) });
}
let left = false;
onBeforeUnmount(() => (left = true));
function onDrop(ev: DragEvent) {
    dragging.value = false;
    if (canSend.value) upload(ev.dataTransfer?.files);
}
function onDragOver(ev: DragEvent) {
    if (!canSend.value || !ev.dataTransfer?.types.includes('Files')) return;
    ev.preventDefault();
    dragging.value = true;
}

// ---------------------------------------------------------------- convite para confirmar o celular
const inviteOpen = ref(true);
/** Agora não: some na hora e não volta (guardado por pessoa). */
function dismissInvite() {
    inviteOpen.value = false;
    if (!props.preview) router.post(route('home.phone.dismiss'), {}, { preserveScroll: true });
}

// ---------------------------------------------------------------- faixa do plano (administrador)
// Desde 02/12/2026 na largura toda, acima da saudação: o ícone grande, a data em destaque, os dias que faltam, o uso do
// mês com a barra (primary; âmbar a partir de 80%; vermelho no limite) e o botão para Plano e cobrança.
const DAY = 86_400_000;
const planBanner = computed(() => {
    const p = props.plan;
    if (!p) return null;
    const until = p.until ? formatDate(p.until, false) : null;
    const daysLeft = p.until && ['free', 'trial', 'canceled'].includes(p.status) ? Math.max(0, Math.ceil((new Date(p.until).getTime() - Date.now()) / DAY)) : null;
    const heads: Record<string, { lead: string; tail?: string; icon: typeof Sparkles }> = {
        free: { lead: `Plano ${p.name}`, tail: until ? 'grátis até' : 'grátis', icon: Sparkles },
        free_ended: { lead: `Os dias grátis do plano ${p.name} terminaram`, icon: TriangleAlert },
        trial: { lead: `Teste grátis do plano ${p.name}`, tail: until ? 'até' : undefined, icon: Rocket },
        canceled: { lead: `Plano ${p.name} cancelado`, tail: until ? 'acesso até' : undefined, icon: Clock },
        overdue: { lead: `Pagamento do plano ${p.name} em atraso`, icon: TriangleAlert },
        suspended: { lead: 'Envios parados: há uma cobrança vencida', icon: TriangleAlert },
        awaiting_plan: { lead: 'Envios parados até contratar um plano', icon: TriangleAlert },
    };
    const head = heads[p.status] ?? { lead: `Plano ${p.name}`, icon: Sparkles };
    const ratio = p.limit ? Math.min(1, p.used / p.limit) : null;
    // Com os envios parados, o limite é 0: a barra não diz nada.
    const paused = ['suspended', 'awaiting_plan'].includes(p.status);
    const full = p.limit !== null && p.used >= p.limit;
    const usageTone = full ? 'danger' : ratio !== null && ratio >= 0.8 ? 'warning' : 'primary';
    const warn = ['free_ended', 'overdue'].includes(p.status) || paused || full;
    return {
        ...head,
        until: head.tail && until ? until : null,
        daysLeft,
        used: p.used,
        limit: paused ? null : p.limit,
        percent: ratio !== null ? Math.round(ratio * 100) : null,
        usageTone,
        tone: warn ? 'warning' : 'primary',
        icon: warn ? TriangleAlert : head.icon,
        action: ['overdue', 'suspended'].includes(p.status) ? 'Ver cobrança' : 'Ver planos',
    };
});
</script>

<template>
    <Head title="Início" />
    <AppLayout>
        <template v-if="preview" #notice><SignupPreviewBar step="home" /></template>
        <div class="ods-page" @dragover="onDragOver" @dragleave.self="dragging = false" @drop.prevent="onDrop">
            <!-- Faixa do plano (administrador), só quando importa: na largura toda, acima da saudação. -->
            <UsageBanner v-if="usageBanner" :banner="usageBanner" />
            <section v-else-if="planBanner" class="ods-plan-banner" :data-tone="planBanner.tone" aria-labelledby="plano-atual">
                <span class="ods-plan-banner-icon" aria-hidden="true"><component :is="planBanner.icon" :size="24" /></span>
                <div class="ods-plan-banner-body">
                    <p id="plano-atual" class="ods-plan-banner-title">
                        <span>{{ planBanner.tail ? `${planBanner.lead} ${planBanner.tail}` : planBanner.lead }}<template v-if="planBanner.until">&nbsp;<time :datetime="plan?.until ?? undefined">{{ planBanner.until }}</time></template></span>
                        <span v-if="planBanner.daysLeft !== null" class="ods-plan-banner-chip">{{ planBanner.daysLeft === 1 ? 'falta 1 dia' : `faltam ${planBanner.daysLeft} dias` }}</span>
                    </p>
                    <div v-if="planBanner.limit !== null" class="ods-plan-banner-usage" :data-tone="planBanner.usageTone">
                        <p><strong>{{ planBanner.used.toLocaleString('pt-BR') }}</strong> de {{ planBanner.limit.toLocaleString('pt-BR') }} envelopes usados neste mês</p>
                        <span class="ods-plan-banner-meter" role="progressbar" :aria-valuenow="planBanner.used" aria-valuemin="0" :aria-valuemax="planBanner.limit" aria-label="Envelopes usados neste mês">
                            <span :style="{ width: `${Math.max(planBanner.percent ?? 0, planBanner.used ? 4 : 0)}%` }" />
                        </span>
                    </div>
                </div>
                <UiButton variant="primary" class="ods-plan-banner-action" :href="route('settings.plan')">
                    {{ planBanner.action }}
                </UiButton>
            </section>
            <!-- Saudação; desde 01/12/2026 sem o "Enviar documento" ao lado (ele fica no topo do menu lateral e na faixa). -->
            <UiPageHeader :title="firstName ? `Boas-vindas, ${firstName}` : 'Boas-vindas'" />
            <!-- Uma faixa baixa (24/12/2026): o envio, com o uso do plano ao lado, e, logo abaixo, o que precisa da pessoa. -->
            <div v-if="canSend || usage" class="ods-home-send">
                <button
                    v-if="canSend"
                    type="button"
                    class="ods-dropzone ods-dropzone--button ods-dropzone--center"
                    :data-dragging="dragging"
                    :aria-busy="uploading"
                    :disabled="uploading"
                    aria-describedby="enviar-documentos-detalhe"
                    @click="fileInput?.click()"
                >
                    <!-- Três cartões empilhados: com o mouse, o foco ou o arquivo por cima, a pilha se abre em leque e mostra as faíscas da IA
                         (sem ela, o documento) e o WhatsApp, por onde o convite sai. -->
                    <span class="ods-dropzone-fan" aria-hidden="true">
                        <span class="ods-dropzone-fan-item" data-side="left"><Sparkles v-if="ai" :size="24" /><FileText v-else :size="24" /></span>
                        <span class="ods-dropzone-fan-item" data-side="right"><WhatsApp :size="24" /></span>
                        <span class="ods-dropzone-icon"><UploadFilled :size="28" /></span>
                    </span>
                    <span class="ods-dropzone-text">
                        <!-- Título "Enviar documentos" e a frase "Clique aqui ou arraste os documentos" (12/12/2026, sem os formatos, o limite e o "escolher no
                             computador"); no toque, a frase pede o toque, e enviando ou arrastando, ela diz o que acontece. -->
                        <span class="ods-dropzone-title">Enviar documentos</span>
                        <span id="enviar-documentos-detalhe" class="ods-dropzone-detail">
                            <template v-if="uploading">Enviando arquivo…</template>
                            <template v-else-if="dragging">Solte os documentos aqui</template>
                            <template v-else><span class="[@media(hover:none)]:hidden">Clique aqui ou arraste os documentos</span><span class="hidden [@media(hover:none)]:inline">Toque para escolher os documentos</span></template>
                        </span>
                    </span>
                </button>
                <input v-if="canSend" ref="fileInput" type="file" class="sr-only" multiple :accept="ACCEPT" tabindex="-1" aria-hidden="true" @change="upload(($event.target as HTMLInputElement).files)" />
                <HomeUsageCard v-if="usage" :usage="usage" />
            </div>
            <PhoneInvite v-if="phoneInvite && inviteOpen" class="mb-6" :href="preview ? route('superadmin.settings.signup.preview', { etapa: 'phone' }) : route('phone.show')" @dismiss="dismissInvite" />
            <!-- A ordem é a do trabalho (24/12/2026): o que precisa da pessoa, o que está com os outros e o que mudou por último. -->
            <div v-if="hasAccount || articles.length" class="ods-home-column">
                <section v-if="pendingCount" class="ods-home-list" aria-labelledby="precisa-de-voce">
                    <header class="ods-home-list-head">
                        <h2 id="precisa-de-voce">Precisa de você ({{ pendingCount }})</h2>
                        <UiButton v-if="pending.tasks > tasks.length" variant="link" :href="route('envelopes.index', { folder: 'action', date: 'all' })">Ver todos</UiButton>
                    </header>
                    <ul>
                        <HomeEnvelope v-for="e in tasks" :key="e.id" :envelope="e" kind="task">
                            <UiButton variant="primary" :loading="busy === e.id" @click="sign(e)">Assinar<span class="sr-only"> {{ e.subject }}</span></UiButton>
                        </HomeEnvelope>
                        <HomeEnvelope v-for="e in attention" :key="e.id" :envelope="e" kind="attention">
                            <!-- O convite que não chegou se resolve na página do envelope: lá estão o motivo e Corrigir. -->
                            <UiButton v-if="e.undelivered || !e.remind" :href="route('envelopes.show', e.id)">{{ e.undelivered ? 'Resolver' : 'Abrir' }}<span class="sr-only"> {{ e.subject }}</span></UiButton>
                            <UiButton v-else :loading="busy === e.id" @click="remind(e)">Lembrar<span class="sr-only"> {{ e.waiting_names?.[0] }} de {{ e.subject }}</span></UiButton>
                        </HomeEnvelope>
                    </ul>
                </section>
                <div class="ods-home-pair">
                    <div class="ods-home-stack">
                        <section v-if="hasAccount" class="ods-home-list" aria-labelledby="em-andamento">
                            <header class="ods-home-list-head">
                                <h2 id="em-andamento">Em andamento</h2>
                                <UiButton v-if="progress.length" variant="link" :href="route('envelopes.index', { folder: 'inprogress', date: 'all' })">Ver todos<span class="sr-only"> em andamento</span></UiButton>
                            </header>
                            <ul v-if="progress.length">
                                <HomeEnvelope v-for="e in progress" :key="e.id" :envelope="e" kind="progress">
                                    <UiButton v-if="e.waiting_for === 'me' && e.status !== 'correct'" variant="primary" :loading="busy === e.id" @click="sign(e)">Assinar<span class="sr-only"> {{ e.subject }}</span></UiButton>
                                    <UiButton v-else-if="e.remind" :loading="busy === e.id" @click="remind(e)">Lembrar<span class="sr-only"> {{ e.waiting_names?.[0] }} de {{ e.subject }}</span></UiButton>
                                    <UiButton v-else-if="e.status === 'correct' && e.can_manage" :href="route('envelopes.prepare', e.id)">Continuar correção<span class="sr-only"> de {{ e.subject }}</span></UiButton>
                                    <UiButton v-else :href="route('envelopes.show', e.id)">Abrir<span class="sr-only"> {{ e.subject }}</span></UiButton>
                                </HomeEnvelope>
                            </ul>
                            <UiEmptyState v-else compact class="ods-home-empty" title="Nada em andamento" description="Os envelopes enviados ficam aqui até todos assinarem.">
                                <template #icon><HomeIllustration name="progress" /></template>
                            </UiEmptyState>
                        </section>
                        <!-- Os artigos abrem na central, em outra aba; com os links dela desligados, o bloco some. -->
                        <section v-if="articles.length" class="ods-home-list" aria-labelledby="precisa-de-ajuda">
                            <header class="ods-home-list-head">
                                <h2 id="precisa-de-ajuda">Precisa de ajuda?</h2>
                                <UiButton v-if="page.props.help?.url" variant="link" external :href="page.props.help.url" target="_blank" rel="noopener">Abrir central de ajuda</UiButton>
                            </header>
                            <ul>
                                <li v-for="a in articles" :key="a.url">
                                    <a :href="a.url" target="_blank" rel="noopener" class="ods-home-article">
                                        <CircleHelp :size="24" class="ods-home-article-icon" aria-hidden="true" />
                                        <span class="ods-feature-card-body">
                                            <span class="ods-feature-card-title">{{ a.title }}</span>
                                            <span class="ods-feature-card-text">{{ a.text }}</span>
                                        </span>
                                        <ExternalLink :size="20" class="ods-home-article-icon" aria-hidden="true" />
                                        <span class="sr-only">(abre em outra aba)</span>
                                    </a>
                                </li>
                            </ul>
                        </section>
                    </div>
                    <section v-if="hasAccount" class="ods-home-list" aria-labelledby="ultimos-envelopes">
                        <header class="ods-home-list-head">
                            <h2 id="ultimos-envelopes">Últimos envelopes</h2>
                            <UiButton v-if="recent.length" variant="link" :href="route('envelopes.index')">Ver todos<span class="sr-only"> os envelopes</span></UiButton>
                        </header>
                        <ul v-if="recent.length">
                            <HomeEnvelope v-for="e in recent" :key="e.id" :envelope="e" kind="recent" />
                        </ul>
                        <UiEmptyState v-else compact class="ods-home-empty" title="Nenhum envelope por aqui ainda" description="Os envelopes concluídos aparecem aqui.">
                            <template #icon><HomeIllustration name="recent" /></template>
                        </UiEmptyState>
                    </section>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
