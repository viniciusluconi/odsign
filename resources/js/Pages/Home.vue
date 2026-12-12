<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { Bell, ChevronRight, ShieldCheck, CircleCheck, Clock, AlarmClock, FilePen, FileCheck, CloudUpload, PenLine, Mail, Rocket, SendFilled, Sparkles, TriangleAlert } from '@/icons';
import AppLayout from '@/Layouts/AppLayout.vue';
import SendChoiceDialog from '@/Components/SendChoiceDialog.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import UiStatus from '@/Components/ui/UiStatus.vue';
import UiEmptyState from '@/Components/ui/UiEmptyState.vue';
import UiAvatar from '@/Components/ui/UiAvatar.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiModal from '@/Components/ui/UiModal.vue';
import UiPageHeader from '@/Components/ui/UiPageHeader.vue';
import UiSelect from '@/Components/ui/UiSelect.vue';
import UiTooltip from '@/Components/ui/UiTooltip.vue';
import { formatDate, formatDateTime, relativeTime, TZ } from '@/lib/format';
import { toast } from '@/lib/toast';
import { envelopeFileAccept } from '@/lib/envelopeFiles';
import { useFeature } from '@/composables/useFeature';
import { useBusyAction } from '@/composables/useBusyAction';
import type { EnvelopeRow } from '@/types';

const monthLabel = new Intl.DateTimeFormat('pt-BR', { month: 'short', timeZone: TZ });
const props = defineProps<{
    tasks: EnvelopeRow[];
    activity: EnvelopeRow[];
    overview: { waiting: number; expiring: number; drafts: number; completed: number };
    /** Primeiros passos (some ao concluir tudo ou ao dispensar). */
    onboarding?: { steps: { key: 'send' | 'signature' | 'team' | 'company' | 'about'; done: boolean }[]; dismissible: boolean } | null;
    /** Linha do plano para o administrador, só quando importa (dias grátis, teste, cancelado, atraso ou 80% usado). */
    plan?: { name: string; status: string; until: string | null; used: number; limit: number | null } | null;
    /** Envio com IA (estado da conta); desde 12/12/2026 a escolha fica na janela do Enviar documento, sem botão próprio aqui. */
    ai?: { shown: boolean; available: boolean; reason: string | null; remaining: number | null } | null;
}>();
const page = usePage();
const { has } = useFeature();
// Criar o envelope e Assinar: o carregamento no botão e um clique só (o duplo criava dois rascunhos).
const { busy, run } = useBusyAction();
// Enviar documento (12/12/2026): abre a janela do menu lateral (como a pessoa assina e Preencher com IA); sem ela, cria o envelope direto.
const choiceOpen = ref(false);
/** Arquivos arrastados ou escolhidos na área de envio: vão para a janela, que cria o envelope com eles. */
const choiceFiles = ref<File[] | null>(null);
const start = () => {
    if (!page.props.sendModes) return run('start', route('envelopes.store'));
    choiceFiles.value = null;
    choiceOpen.value = true;
};
const canSend = computed(() => has('envelopes.send') && page.props.auth.user?.role !== 'viewer');
// Saudação curta com o primeiro nome (o nome inteiro quebrava em duas linhas no celular).
const firstName = computed(() => (page.props.auth.user?.name ?? '').trim().split(/\s+/)[0] ?? '');
// Os números abrem a lista com o mesmo filtro: o que você enviou ou recebeu (sender=me).
const overviewRows = computed(() => [
    { label: 'Aguardando outras pessoas', value: props.overview.waiting, icon: Clock, href: route('envelopes.index', { folder: 'inprogress', sender: 'me' }) },
    { label: 'Expiram em breve', value: props.overview.expiring, icon: AlarmClock, href: route('envelopes.index', { folder: 'expiring', sender: 'me' }) },
    { label: 'Rascunhos', value: props.overview.drafts, icon: FilePen, href: route('envelopes.index', { folder: 'drafts' }) },
    { label: 'Concluídos (6\u00a0meses)', value: props.overview.completed, icon: FileCheck, href: route('envelopes.index', { folder: 'completed', sender: 'me' }) },
]);

// ---------------------------------------------------------------- soltar o arquivo no Início já começa o envio
const ACCEPT = computed(() => envelopeFileAccept(has('docx_conversion')));
const formats = computed(() => (has('docx_conversion') ? 'PDF, Word ou imagem' : 'PDF ou imagem'));
// Celular e tablet (sem mouse): "escolher no celular", sem a frase de arrastar.
const touch = typeof window !== 'undefined' && window.matchMedia?.('(hover: none)').matches;
const dragging = ref(false);
const uploading = ref(false);
const fileInput = ref<HTMLInputElement | null>(null);
/** Arquivos soltos ou escolhidos: conferidos aqui e levados à janela (12/12/2026); sem a janela, sobem direto. */
function upload(files: FileList | File[] | null | undefined) {
    const list = Array.from(files ?? []);
    if (!list.length || uploading.value) return;
    if (list.length > 10) {
        toast('Escolha até 10 arquivos para começar o envelope. Você pode adicionar os demais em Preparar.', 'error');
        if (fileInput.value) fileInput.value.value = '';
        return;
    }
    // O mesmo limite de Preparar, antes de subir: acima dele o proxy recusa o corpo (413) e o aviso seria uma página de erro.
    const tooBig = list.filter((f) => f.size > 25 * 1024 * 1024);
    if (tooBig.length) {
        tooBig.forEach((f) => toast(`${f.name}: arquivo acima de 25 MB.`, 'error'));
        if (fileInput.value) fileInput.value.value = '';
        return;
    }
    if (page.props.sendModes) {
        choiceFiles.value = list;
        choiceOpen.value = true;
        if (fileInput.value) fileInput.value.value = '';
        return;
    }
    router.post(route('envelopes.store'), { files: list }, {
        forceFormData: true,
        onStart: () => (uploading.value = true),
        // Limpa o seletor: depois de um erro, escolher o mesmo arquivo de novo (já salvo como PDF) volta a enviar.
        onFinish: () => {
            uploading.value = false;
            if (fileInput.value) fileInput.value.value = '';
        },
        onError: (e) => toast((Object.values(e)[0] as string) ?? 'Não foi possível enviar o arquivo.', 'error'),
    });
}
function onDrop(ev: DragEvent) {
    dragging.value = false;
    if (canSend.value) upload(ev.dataTransfer?.files);
}
function onDragOver(ev: DragEvent) {
    if (!canSend.value || !ev.dataTransfer?.types.includes('Files')) return;
    ev.preventDefault();
    dragging.value = true;
}

// ---------------------------------------------------------------- primeiros passos
const STEPS = {
    send: { title: 'Envie seu primeiro documento', text: 'Pode ser para você mesmo, para ver como chega a quem assina.', action: 'Enviar documento', href: null as string | null },
    signature: { title: 'Guarde a sua assinatura', text: 'Desenhe uma vez e use em todos os documentos que você assinar.', action: 'Abrir Assinatura', href: route('settings.signature') },
    team: { title: 'Chame a sua equipe', text: 'Os usuários são ilimitados: cada pessoa envia e acompanha os seus envelopes.', action: 'Convidar usuário', href: route('settings.users') },
    company: { title: 'Complete os dados da empresa', text: 'O CNPJ e o nome da empresa aparecem para quem assina.', action: 'Abrir dados da empresa', href: route('settings.account') },
    about: { title: 'Conte sobre você (opcional)', text: 'O seu ramo e como conheceu o ODSign: duas perguntas, para mostrarmos o que mais serve para você.', action: 'Responder', href: null },
} as const;

// "Conte sobre você": duas escolhas numa janela curta (opcional; o cadastro não pede nada disso).
const SEGMENTS = [
    { value: 'contabilidade', label: 'Contabilidade' },
    { value: 'advocacia', label: 'Advocacia' },
    { value: 'imobiliaria', label: 'Imobiliária ou corretagem' },
    { value: 'rh', label: 'RH ou departamento pessoal' },
    { value: 'outro', label: 'Outro' },
];
const HEARD = [
    { value: 'google', label: 'Google' },
    { value: 'instagram', label: 'Instagram' },
    { value: 'indicacao', label: 'Indicação de colega' },
    { value: 'parceiro', label: 'Contador ou parceiro' },
    { value: 'evento', label: 'Evento' },
    { value: 'outro', label: 'Outro' },
];
const aboutOpen = ref(false);
const about = useForm({ segment: '', segment_other: '', heard: '', heard_other: '' });
function saveAbout() {
    about.post(route('home.about'), { preserveScroll: true, onSuccess: () => (aboutOpen.value = false) });
}
const steps = computed(() => (props.onboarding?.steps ?? []).map((s) => ({ ...s, ...STEPS[s.key] })));
const doneCount = computed(() => steps.value.filter((s) => s.done).length);
/** Dispensar: o carregamento no link e um clique só, como as outras ações de um clique da página. */
const dismiss = () => run('dismiss', route('home.onboarding.dismiss'), {}, { preserveScroll: true });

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
    };
    const head = heads[p.status] ?? { lead: `Plano ${p.name}`, icon: Sparkles };
    const ratio = p.limit ? Math.min(1, p.used / p.limit) : null;
    const full = p.limit !== null && p.used >= p.limit;
    const usageTone = full ? 'danger' : ratio !== null && ratio >= 0.8 ? 'warning' : 'primary';
    const warn = ['free_ended', 'overdue'].includes(p.status) || full;
    return {
        ...head,
        until: head.tail && until ? until : null,
        daysLeft,
        used: p.used,
        limit: p.limit,
        percent: ratio !== null ? Math.round(ratio * 100) : null,
        usageTone,
        tone: warn ? 'warning' : 'primary',
        icon: warn ? TriangleAlert : head.icon,
        action: p.status === 'overdue' ? 'Ver cobrança' : 'Ver planos',
    };
});
</script>

<template>
    <Head title="Início" />
    <AppLayout>
        <div class="ods-page" @dragover="onDragOver" @dragleave.self="dragging = false" @drop.prevent="onDrop">
            <!-- Faixa do plano (administrador), só quando importa: na largura toda, acima da saudação. -->
            <section v-if="planBanner" class="ods-plan-banner" :data-tone="planBanner.tone" aria-labelledby="plano-atual">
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
            <div class="ods-home-grid">
                <div class="ods-home-column">
                    <!-- Área de envio (04/12/2026, no lugar dos atalhos): arrastar os documentos até ela (ou escolher no computador)
                         abre a janela do Enviar documento com eles (12/12/2026; como a pessoa assina e Preencher com IA), que cria o
                         envelope; Enviar documento abre a mesma janela, como no menu lateral (sem o botão Enviar com IA). -->
                    <section v-if="canSend" class="ods-dropzone" :data-dragging="dragging" :aria-busy="uploading" aria-labelledby="enviar-documentos">
                        <span class="ods-dropzone-icon" aria-hidden="true"><CloudUpload :size="24" /></span>
                        <div class="ods-dropzone-text">
                            <h2 id="enviar-documentos" class="ods-dropzone-title">
                                <template v-if="uploading">Enviando arquivo…</template>
                                <template v-else-if="dragging">Solte os documentos aqui</template>
                                <template v-else><span class="[@media(hover:none)]:hidden">Arraste os documentos até aqui</span><span class="hidden [@media(hover:none)]:inline">Envie os seus documentos</span></template>
                            </h2>
                            <p class="ods-dropzone-detail">
                                {{ formats }}, até 25 MB ·
                                <button type="button" class="ods-dropzone-pick ods-hit" :disabled="uploading" @click="fileInput?.click()">escolher no {{ touch ? 'celular' : 'computador' }}</button>
                            </p>
                        </div>
                        <div class="ods-dropzone-action">
                            <UiButton variant="primary" :disabled="uploading" @click="start"><SendFilled :size="18" aria-hidden="true" />Enviar documento</UiButton>
                        </div>
                        <input ref="fileInput" type="file" class="sr-only" multiple :accept="ACCEPT" tabindex="-1" aria-hidden="true" @change="upload(($event.target as HTMLInputElement).files)" />
                    </section>
                    <UiCard v-if="tasks.length" title="Aguardando você" :padded="false" class="min-w-0">
                        <template v-if="tasks.length >= 5" #actions>
                            <UiButton variant="ghost" :href="route('envelopes.index', { folder: 'action' })">Ver todos</UiButton>
                        </template>
                        <ul class="divide-y divide-outline-variant">
                            <li v-for="t in tasks" :key="t.id" class="ods-list-item">
                                <UiAvatar :name="t.sender" :src="t.sender_avatar_url" :color-index="t.sender_id" size="md" />
                                <div class="ods-list-text">
                                    <p class="line-clamp-2 font-medium">{{ t.subject }}</p>
                                    <p class="ods-list-detail truncate">De {{ t.sender }} · {{ relativeTime(t.updated_at) }}</p>
                                </div>
                                <UiButton variant="primary" class="shrink-0" :loading="busy === t.id" @click="run(t.id, route('envelopes.sign-now', t.id))">Assinar<span class="sr-only"> {{ t.subject }}</span></UiButton>
                            </li>
                        </ul>
                    </UiCard>
                    <UiCard title="Últimos envelopes" :padded="false" class="min-w-0">
                        <template v-if="activity.length" #actions>
                            <UiButton variant="ghost" :href="route('envelopes.index')">Ver todos</UiButton>
                        </template>
                        <UiEmptyState v-if="!activity.length" title="Nenhum envelope ainda" :description="canSend ? 'Envie seu primeiro documento para assinatura e acompanhe aqui quem já assinou.' : 'Os envelopes que você enviar ou assinar aparecem aqui.'">
                            <template #icon><Mail :size="48" /></template>
                        </UiEmptyState>
                        <ul v-else class="divide-y divide-outline-variant">
                            <li v-for="a in activity" :key="a.id">
                                <!-- Celular: a situação embaixo do nome, que fica com a largura toda. -->
                                <Link :href="route('envelopes.show', a.id)" class="ods-activity-row">
                                    <time v-if="a.updated_at" :datetime="a.updated_at" class="ods-date-badge" :aria-label="formatDateTime(a.updated_at)">
                                        <strong>{{ formatDate(a.updated_at, false).slice(0, 2) }}</strong>
                                        <span>{{ monthLabel.format(new Date(a.updated_at)).replace('.', '') }}</span>
                                    </time>
                                    <div class="min-w-0 flex-1">
                                        <p class="truncate font-medium" v-tooltip.truncated="a.subject">{{ a.subject }}</p>
                                        <p class="ods-list-detail truncate">{{ a.sender }} · {{ relativeTime(a.updated_at) }}</p>
                                    </div>
                                    <UiStatus :status="a.status" :label="a.status_label" :progress="a.progress" :waiting-for="a.waiting_for" :signed-count="a.signed_count" :total-count="a.total_count" :waiting-names="a.waiting_names" />
                                </Link>
                            </li>
                        </ul>
                    </UiCard>
                </div>
                <aside class="ods-home-column" aria-label="Resumo e atalhos">
                    <UiCard title="Visão geral" :padded="false">
                        <ul class="divide-y divide-outline-variant">
                            <li v-for="o in overviewRows" :key="o.label"><Link :href="o.href" class="ods-list-item">
                                <component :is="o.icon" :size="20" /><span class="ods-list-text">{{ o.label }}</span><strong class="ods-list-value">{{ o.value }}</strong><ChevronRight :size="20" />
                            </Link></li>
                        </ul>
                    </UiCard>
                    <!-- Acesso rápido no layout da Visão geral (03/12/2026): linhas com ícone, nome e seta. -->
                    <UiCard title="Acesso rápido" :padded="false">
                        <ul class="divide-y divide-outline-variant">
                            <li><Link :href="route('settings.signature')" class="ods-list-item"><PenLine :size="20" /><span class="ods-list-text">Minha assinatura</span><ChevronRight :size="20" /></Link></li>
                            <li><Link :href="route('notifications.index')" class="ods-list-item"><Bell :size="20" /><span class="ods-list-text">Notificações</span><ChevronRight :size="20" /></Link></li>
                            <li><a :href="route('verify.show')" class="ods-list-item"><ShieldCheck :size="20" /><span class="ods-list-text">Verificar autenticidade</span><ChevronRight :size="20" /></a></li>
                        </ul>
                    </UiCard>
                    <UiCard v-if="steps.length" title="Primeiros passos" :description="`${doneCount} de ${steps.length} concluídos`" :padded="false" class="min-w-0">
                        <template v-if="onboarding?.dismissible" #actions>
                            <UiButton variant="ghost" :loading="busy === 'dismiss'" @click="dismiss">Dispensar</UiButton>
                        </template>
                        <ul class="divide-y divide-outline-variant">
                            <li v-for="(s, i) in steps" :key="s.key" class="ods-list-item items-start py-3">
                                <CircleCheck v-if="s.done" :size="24" class="shrink-0 text-success-600" aria-hidden="true" />
                                <!-- Marcador numerado: o passo do M3 (círculo de 24 no primary). -->
                                <span v-else class="inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-primary text-xs font-semibold text-primary-foreground" aria-hidden="true">{{ i + 1 }}</span>
                                <!-- O botão embaixo do texto: a coluna é estreita no computador e no celular. -->
                                <div class="ods-list-text pt-0.5">
                                    <p class="font-medium" :class="{ 'text-on-surface-variant line-through': s.done }">{{ s.title }}</p>
                                    <template v-if="!s.done">
                                        <p class="mb-2 text-on-surface-variant">{{ s.text }}</p>
                                        <UiButton v-if="s.key === 'send'" size="sm" variant="secondary" @click="start"><SendFilled :size="18" aria-hidden="true" />{{ s.action }}</UiButton>
                                        <!-- No "acessar como" (sem Dispensar), quem responde é a própria pessoa: o motivo fica na dica. -->
                                        <UiTooltip v-else-if="s.key === 'about'" :text="onboarding?.dismissible ? null : 'No “acessar como”, só a própria pessoa responde.'">
                                            <UiButton size="sm" variant="secondary" :disabled="!onboarding?.dismissible" @click="aboutOpen = true">{{ s.action }}</UiButton>
                                        </UiTooltip>
                                        <UiButton v-else size="sm" variant="secondary" :href="s.href!">{{ s.action }}</UiButton>
                                    </template>
                                </div>
                            </li>
                        </ul>
                    </UiCard>
                </aside>
            </div>
        </div>
        <SendChoiceDialog v-if="canSend" v-model:open="choiceOpen" :files="choiceFiles" />
        <UiModal v-model:open="aboutOpen" title="Conte sobre você">
            <form id="about-form" class="space-y-6" @submit.prevent="saveAbout">
                <div>
                    <UiSelect id="about-segment" v-model="about.segment" label="Seu ramo" :options="SEGMENTS" placeholder="Selecione" required :error="about.errors.segment" />
                </div>
                <div v-if="about.segment === 'outro'">
                    <UiInput id="about-segment-other" v-model="about.segment_other" label="Qual?" maxlength="60" required :error="about.errors.segment_other" />
                </div>
                <div>
                    <UiSelect id="about-heard" v-model="about.heard" label="Como conheceu o ODSign" :options="HEARD" placeholder="Selecione" required :error="about.errors.heard" />
                </div>
                <div v-if="about.heard === 'outro'">
                    <UiInput id="about-heard-other" v-model="about.heard_other" label="Onde?" maxlength="60" required :error="about.errors.heard_other" />
                </div>
            </form>
            <template #footer>
                <UiButton variant="ghost" @click="aboutOpen = false">Cancelar</UiButton>
                <UiTooltip :text="about.segment && about.heard ? null : 'Escolha o seu ramo e como conheceu o ODSign.'">
                    <UiButton type="submit" form="about-form" variant="primary" class="max-sm:flex-1" :loading="about.processing" :disabled="!about.segment || !about.heard">Salvar</UiButton>
                </UiTooltip>
            </template>
        </UiModal>
    </AppLayout>
</template>
