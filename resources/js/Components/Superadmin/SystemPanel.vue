<script setup lang="ts">
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { ArrowDropDown, ChevronDown, RefreshCw, Rocket, Sparkles } from '@/icons';
import UiButton from '@/Components/ui/UiButton.vue';
import UiTooltip from '@/Components/ui/UiTooltip.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiModal from '@/Components/ui/UiModal.vue';
import UiDropdown from '@/Components/ui/UiDropdown.vue';
import UiTextarea from '@/Components/ui/UiTextarea.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiCollapse from '@/Components/ui/UiCollapse.vue';
import UiCopyField from '@/Components/ui/UiCopyField.vue';
import UiDetail from '@/Components/ui/UiDetail.vue';
import { formatDateTime } from '@/lib/format';
import { TONE_DOT } from '@/lib/tones';
import { http, HttpError } from '@/lib/http';
import ConfirmDialog from '@/Components/ConfirmDialog.vue';
import LogOutput from './LogOutput.vue';
import { useConfirm, type ConfirmRequest } from '@/composables/useConfirm';

/**
 * Blocos do Painel (antes a aba Configurações › Sistema): card "Sistema" (versão, status dos serviços em linha,
 * ações no cabeçalho, configurações em gaveta) com "Integrações" ao lado (nome, marca e VPS ficam em Superadmin > Configurações), e cards "Últimos erros"
 * e "Histórico de versões".
 */
type ReleaseStatus = 'pending' | 'running' | 'success' | 'failed' | 'canceled';
export interface Release {
    id: number;
    version: string;
    previous_version: string | null;
    notes: string;
    changes: string[];
    status: ReleaseStatus;
    status_label: string;
    log: string | null;
    requested_by: string | null;
    created_at: string | null;
    finished_at: string | null;
}
type Check = {
    ok: boolean | null;
    error?: string | null;
    driver?: string;
    disk?: string;
    pending?: number | null;
    failed?: number | null;
};
export interface SystemData {
    health: Record<string, Check>;
    details: {
        app_version: string;
        laravel: string;
        php: string;
        environment: string;
        debug: boolean;
        maintenance: boolean;
        qpdf: boolean;
        gotenberg: boolean;
        hosting?: 'docker' | 'shared';
    };
    errors: { at: string; level: string; message: string }[];
    integrations: { type: string; active: boolean; ok: boolean | null; last_error: string | null; tested_at: string | null; env: boolean }[];
    actions: Record<string, string>;
    /** Link de acesso durante a manutenção (null fora dela). */
    maintenanceUrl: string | null;
    deployAgent: boolean;
    /** A integração da Anthropic está ligada: as faíscas aparecem no modal da versão. */
    releaseAi: boolean;
    releases: Release[];
}
/** `section`: a aba do Painel (como no Orvya, 03/12/2026): Visão geral (sistema e erros) ou Versões (histórico e troca). */
const props = withDefaults(defineProps<{ data: SystemData; section?: 'overview' | 'versions' }>(), { section: 'overview' });
const d = computed(() => props.data);
const plural = (n: number, one: string, many: string) => `${n.toLocaleString('pt-BR')} ${n === 1 ? one : many}`;

// ---------------------------------------------------------------- status dos serviços
const names: Record<string, string> = {
    database: 'Banco de dados',
    cache: 'Cache',
    redis: 'Redis',
    storage: 'Armazenamento',
    queue: 'Filas',
    scheduler: 'Agendador',
};
type Dot = 'ok' | 'warn' | 'fail' | 'off';
/** A bolinha de cada serviço e integração (lib/tones, desligado em ink-500) e o que ela diz, para o leitor de tela. */
const dotClass: Record<Dot, string> = { ok: TONE_DOT.success, warn: TONE_DOT.warning, fail: TONE_DOT.danger, off: TONE_DOT.neutral };
const dotLabel: Record<Dot, string> = { ok: 'funcionando', warn: 'pede atenção', fail: 'com falha', off: 'desligado' };
const services = computed(() => {
    const list = Object.entries(d.value.health).map(([k, c]) => {
        const queue = k === 'queue' ? `${plural(c.pending ?? 0, 'pendente', 'pendentes')} · ${(c.failed ?? 0).toLocaleString('pt-BR')} com falha` : '';
        const state: Dot = c.ok === null ? 'off' : !c.ok ? 'fail' : k === 'queue' && c.failed ? 'warn' : 'ok';
        return {
            key: k,
            label: names[k] ?? k,
            note: [c.driver ?? c.disk, queue].filter(Boolean).join(' · ') || (c.ok === null ? c.error : ''),
            error: c.ok === false ? c.error : null,
            state,
        };
    });
    list.push({
        key: 'qpdf',
        label: 'qpdf',
        note: d.value.details.qpdf ? 'disponível' : 'ausente',
        error: null,
        state: d.value.details.qpdf ? 'ok' : 'off',
    });
    list.push({
        key: 'gotenberg',
        label: 'Conversão DOCX',
        note: d.value.details.gotenberg ? 'Gotenberg' : 'não configurada',
        error: null,
        state: d.value.details.gotenberg ? 'ok' : 'off',
    });
    return list;
});

/** Versão e ambiente da aplicação (rótulo à esquerda, valor à direita). */
const infoRows = computed(() => [
    { label: 'Versão do app', value: d.value.details.app_version, warn: false },
    { label: 'Laravel', value: d.value.details.laravel, warn: false },
    { label: 'PHP', value: d.value.details.php, warn: false },
    { label: 'Ambiente', value: d.value.details.environment + (d.value.details.debug ? ' (debug ligado)' : ''), warn: d.value.details.debug },
]);

// ---------------------------------------------------------------- ações predefinidas
const run = (a: string, done?: () => void) => router.post(route('superadmin.system.action', a), {}, { preserveScroll: true, onFinish: done });
const { request: confirmRequest, ask } = useConfirm();
/** Ações que mexem com quem está usando o app: confirmam com o impacto antes de rodar. */
const CONFIRM: Record<string, () => Omit<ConfirmRequest, 'run'>> = {
    'maintenance-on': () => ({
        title: 'Ativar o modo manutenção?',
        body: [
            'Todo o app passa a mostrar a página de manutenção até você desativar: telas, links de assinatura e API. As filas e as tarefas agendadas esperam, e os webhooks recebidos (Asaas, WhatsApp, SMS) ganham erro 503 e os provedores tentam de novo depois.',
            'Você continua no painel por este navegador. O link para entrar por outro aparelho fica no aviso do Painel.',
        ],
        confirm: 'Ativar manutenção',
        danger: true,
    }),
    'restart-workers': () => ({
        title: 'Reiniciar os workers das filas?',
        body: ['Cada worker termina o job em andamento e reinicia com o código e a configuração atuais. Os jobs pendentes continuam na fila: nada se perde.', 'Envios demoram alguns segundos a mais enquanto os workers voltam.'],
        confirm: 'Reiniciar workers',
    }),
    'retry-failed': () => {
        const n = Number(d.value.health.queue?.failed ?? 0);
        return {
            title: 'Reprocessar os jobs com falha?',
            body: [
                `${n === 1 ? 'O job com falha volta' : `Os ${n.toLocaleString('pt-BR')} jobs com falha voltam`} para a fila e rodam de novo agora: e-mails, mensagens de WhatsApp e SMS e webhooks podem sair outra vez.`,
                'Para escolher um por um, use a lista Jobs com falha, logo abaixo.',
            ],
            confirm: 'Reprocessar todos',
        };
    },
};
function runAction(key: string) {
    const c = CONFIRM[key];
    if (!c) return run(key);
    ask({ ...c(), run: (done) => run(key, done) });
}
function clearErrors() {
    ask({
        title: 'Limpar o log de erros?',
        body: ['Os erros registrados da aplicação são apagados do arquivo de log. Não dá para desfazer.'],
        confirm: 'Limpar log',
        danger: true,
        run: (done) => router.delete(route('superadmin.system.errors.clear'), { preserveScroll: true, onFinish: done }),
    });
}
/** Ações do sistema e, por último, o atalho para Configurações (nome, marca e VPS), que saiu do cabeçalho do cartão. */
const actionItems = computed(() => [
    ...Object.entries(d.value.actions).map(([key, label]) => ({
        label,
        action: () => runAction(key),
        disabled: (key === 'maintenance-on' && d.value.details.maintenance) || (key === 'maintenance-off' && !d.value.details.maintenance),
    })),
    { divider: true, label: '' },
    { label: 'Configurações gerais', action: () => router.visit(route('superadmin.settings.general')) },
]);

// ---------------------------------------------------------------- troca de versão + redeploy
function nextPatch(v: string): string {
    const p = v.split('.').map((n) => parseInt(n, 10) || 0);
    return `${p[0] ?? 1}.${p[1] ?? 0}.${(p[2] ?? 0) + 1}`;
}
const releaseOpen = ref(false);
const releaseForm = useForm({
    version: nextPatch(props.data.details.app_version),
    notes: '',
    changes: '',
});
/** Faíscas dos campos: a IA escreve o texto a partir dos commits, no lugar do que estiver no campo, e a pessoa confere. */
type AiField = 'notes' | 'changes';
const writing = reactive<Record<AiField, boolean>>({ notes: false, changes: false });
/** Cada abertura do modal: a resposta que chega depois de fechar não entra no formulário novo. */
let opening = 0;
async function writeWithAi(field: AiField) {
    const mine = opening;
    writing[field] = true;
    releaseForm.clearErrors(field);
    try {
        const { text } = await http<{ text: string }>(route('superadmin.system.releases.write'), 'POST', { field });
        if (mine === opening) releaseForm[field] = text;
    } catch (e) {
        if (mine === opening) releaseForm.setError(field, e instanceof HttpError ? e.message : 'Não foi possível escrever com a IA. Tente de novo.');
    } finally {
        if (mine === opening) writing[field] = false;
    }
}
function openRelease() {
    opening++;
    writing.notes = writing.changes = false;
    releaseForm.reset();
    releaseForm.clearErrors();
    releaseForm.version = nextPatch(d.value.details.app_version);
    gitMessage.value = null;
    releaseOpen.value = true;
    loadGit();
}
/** Código-fonte: commit e push obrigatórios antes da troca de versão (feitos no servidor, fora do painel). */
interface GitStatus {
    repo: boolean;
    branch?: string;
    remote_url?: string | null;
    head?: string;
    pending?: number;
    files?: string[];
    ahead?: number;
    behind?: number;
    remote?: boolean;
    fetched?: boolean;
    checked_at?: string | null;
    error?: string | null;
    token?: boolean;
    required: boolean;
}
const git = ref<GitStatus | null>(null);
const gitLoading = ref(false);
const gitMessage = ref<{ tone: 'success' | 'danger'; text: string } | null>(null);
async function loadGit() {
    gitLoading.value = true;
    try {
        git.value = await http<GitStatus>(route('superadmin.system.git'));
    } catch (e) {
        gitMessage.value = { tone: 'danger', text: e instanceof HttpError ? e.message : 'Não foi possível ler o repositório.' };
    } finally {
        gitLoading.value = false;
    }
}
const gitSynced = computed(() => !!git.value?.repo && !git.value.error && git.value.pending === 0 && git.value.ahead === 0 && git.value.behind === 0 && !!git.value.remote);
const gitReady = computed(() => !!git.value && (!git.value.required || gitSynced.value));
/** Situação do servidor em relação ao GitHub, na última consulta. */
const remoteState = computed<{ tone: 'success' | 'warning' | 'neutral'; text: string } | null>(() => {
    const g = git.value;
    if (!g?.repo || g.error || !g.fetched) return null;
    if (!g.remote) return { tone: 'neutral', text: 'Branch fora do GitHub' };
    if (g.behind && g.ahead) return { tone: 'warning', text: `Atrás do GitHub (${g.behind}) e à frente (${g.ahead})` };
    if (g.behind) return { tone: 'warning', text: `Atrás do GitHub: ${plural(g.behind, 'commit', 'commits')}` };
    if (g.ahead) return { tone: 'neutral', text: `À frente do GitHub: ${plural(g.ahead, 'commit', 'commits')}` };
    return { tone: 'success', text: 'Em dia com o GitHub' };
});
const checkedAt = computed(() => (git.value?.checked_at ? new Date(git.value.checked_at).toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' }) : null));
function submitRelease() {
    releaseForm.post(route('superadmin.system.releases.store'), {
        preserveScroll: true,
        onSuccess: () => (releaseOpen.value = false),
    });
}
const cancelRelease = (r: Release) => router.post(route('superadmin.system.releases.cancel', r.id), {}, { preserveScroll: true });
const statusTone: Record<ReleaseStatus, 'neutral' | 'success' | 'danger' | 'warning' | 'info'> = {
    pending: 'warning',
    running: 'info',
    success: 'success',
    failed: 'danger',
    canceled: 'neutral',
};

// Durante o redeploy o app reinicia: consulta JSON leve e ignora falhas de rede até voltar.
const active = computed(() => d.value.releases.find((r) => r.status === 'pending' || r.status === 'running') ?? null);
const liveLog = ref<string | null>(null);
const offline = ref(false);
let timer: ReturnType<typeof setInterval> | null = null;
async function poll() {
    try {
        const s = await http<{
            version: string;
            active: {
                id: number;
                status: ReleaseStatus;
                log: string | null;
            } | null;
        }>(route('superadmin.system.releases.status'));
        offline.value = false;
        liveLog.value = s.active?.log ?? null;
        if (!s.active || s.active.status !== active.value?.status) router.reload({ only: ['system'] });
    } catch {
        offline.value = true;
    }
}
watch(
    active,
    (a) => {
        if (a && !timer) {
            liveLog.value = a.log;
            timer = setInterval(poll, 3000);
        } else if (!a && timer) {
            clearInterval(timer);
            timer = null;
        }
    },
    { immediate: true },
);
onBeforeUnmount(() => timer && clearInterval(timer));

// ---------------------------------------------------------------- listas (5 itens, expansível)
const LIMIT = 5;
const allErrors = ref(false);
const allReleases = ref(false);
const errors = computed(() => (allErrors.value ? d.value.errors : d.value.errors.slice(0, LIMIT)));
const releases = computed(() => (allReleases.value ? d.value.releases : d.value.releases.slice(0, LIMIT)));
const expanded = ref<number | null>(null);
const showGitFiles = ref(false);
</script>

<template>
    <section class="mt-6 space-y-6" aria-label="Sistema">
        <div v-if="section === 'overview'">
            <UiCard title="Sistema">
                <template #actions>
                    <UiDropdown :items="actionItems" label="Ações do sistema">
                        <UiButton variant="secondary">Ações<ArrowDropDown :size="18" aria-hidden="true" /></UiButton>
                    </UiDropdown>
                    <UiTooltip :text="active ? 'Aguarde a troca de versão em andamento terminar.' : null">
                        <UiButton variant="primary" :disabled="!!active" @click="openRelease"><Rocket :size="18" /> Alterar versão</UiButton>
                    </UiTooltip>
                </template>
                <div v-if="d.details.maintenance || !d.deployAgent || active" class="mt-1.5 mb-4 space-y-3">
                    <UiAlert v-if="d.details.maintenance" tone="warning" title="Modo manutenção ativo">
                        <p>Clientes e quem está assinando veem a página de manutenção. Para voltar ao normal, use Ações › Desativar modo manutenção.</p>
                        <UiCopyField v-if="d.maintenanceUrl" class="mt-3" :value="d.maintenanceUrl" label="Link de acesso por outro aparelho" what="Link" />
                    </UiAlert>
                    <UiAlert v-if="!d.deployAgent && d.details.hosting === 'shared'" tone="warning" title="Agente da hospedagem ainda não rodou"
                        >Confira o cron do agendador no hPanel (docs/hostinger.md): é ele que roda a troca de versão. Sem ele, os pedidos de versão ficam
                        aguardando.</UiAlert
                    >
                    <UiAlert v-else-if="!d.deployAgent" tone="warning" title="Agente de redeploy não instalado"
                        >No servidor, rode uma vez como root: scripts/install-deploy-agent.sh. Sem ele, os pedidos de versão ficam aguardando.</UiAlert
                    >
                    <!-- A troca em andamento no aviso do kit (nunca a caixa colorida escrita à mão), com o registro ao vivo. -->
                    <UiAlert v-if="active" tone="info" :title="`${active.previous_version} → ${active.version}`">
                        {{ active.status_label }}<span v-if="offline" class="text-warning-ink"> · app reiniciando, aguardando voltar…</span>
                        <LogOutput v-if="liveLog" :text="liveLog" label="Registro da troca de versão" class="mt-2" />
                        <template v-if="active.status === 'pending'" #action>
                            <UiButton variant="ghost" size="sm" @click="cancelRelease(active)">Cancelar pedido</UiButton>
                        </template>
                    </UiAlert>
                </div>

                <dl class="ods-properties">
                    <UiDetail v-for="r in infoRows" :key="r.label" property :label="r.label">
                        <span :class="r.warn ? 'text-warning-600' : ''">{{ r.value }}</span>
                    </UiDetail>
                    <UiDetail v-for="s in services" :key="s.key" property :label="s.label">
                        <span class="h-2 w-2 shrink-0 rounded-full" :class="dotClass[s.state]" aria-hidden="true" /><span class="sr-only">({{ dotLabel[s.state] }})</span>
                        <span class="min-w-0 flex-1" :class="s.error ? 'text-danger-600' : s.state === 'off' ? 'text-on-surface-variant' : ''">{{ s.error || s.note || '—' }}</span>
                    </UiDetail>
                </dl>
            </UiCard>

        </div>

        <div class="grid grid-cols-1 items-start gap-6">
            <UiCard v-if="section === 'overview'" title="Últimos erros" :padded="false">
                <template v-if="d.errors.length" #actions>
                    <UiButton v-if="d.errors.length > LIMIT" variant="ghost" :aria-expanded="allErrors" @click="allErrors = !allErrors">
                        {{ allErrors ? 'Mostrar menos' : `Ver todos (${d.errors.length})` }}
                    </UiButton>
                    <UiButton variant="ghost" class="text-danger-600" @click="clearErrors">Limpar</UiButton>
                </template>
                <ul v-if="d.errors.length" class="divide-y divide-outline-variant">
                    <li v-for="(e, i) in errors" :key="i" class="ods-list-item">
                        <div class="ods-list-text">
                            <p>{{ e.message }}</p>
                            <p class="ods-list-detail">{{ e.at }} · <b class="text-danger-600">{{ e.level }}</b></p>
                        </div>
                    </li>
                </ul>
                <p v-else class="ods-card-note">Nenhum erro registrado no log.</p>
            </UiCard>

            <UiCard v-if="section === 'versions'" title="Histórico de versões" :padded="false">
                <template #actions>
                    <UiButton v-if="d.releases.length > LIMIT" variant="ghost" :aria-expanded="allReleases" @click="allReleases = !allReleases">
                        {{ allReleases ? 'Mostrar menos' : `Ver todas (${d.releases.length})` }}
                    </UiButton>
                    <UiTooltip :text="active ? 'Aguarde a troca de versão em andamento terminar.' : null">
                        <UiButton variant="primary" :disabled="!!active" @click="openRelease"><Rocket :size="18" /> Alterar versão</UiButton>
                    </UiTooltip>
                </template>
                <ul v-if="d.releases.length" class="divide-y divide-outline-variant text-sm">
                    <li v-for="r in releases" :key="r.id">
                        <button
                            type="button"
                            class="ods-list-item flex-wrap gap-x-3 gap-y-1"
                            :aria-expanded="expanded === r.id"
                            @click="expanded = expanded === r.id ? null : r.id"
                        >
                            <b>{{ r.version }}</b>
                            <span class="text-xs text-on-surface-variant">antes {{ r.previous_version ?? '—' }}</span>
                            <UiBadge :tone="statusTone[r.status]">{{ r.status_label }}</UiBadge>
                            <span class="ml-auto text-xs text-on-surface-variant"
                                >{{ formatDateTime(r.created_at) }}<span v-if="r.requested_by"> · {{ r.requested_by }}</span></span
                            >
                            <ChevronDown :size="20" class="transition-transform duration-200" :class="{ 'rotate-180': expanded === r.id }" aria-hidden="true" />
                        </button>
                        <UiCollapse :open="expanded === r.id">
                            <div class="px-4 pb-3 sm:px-6">
                                <p class="whitespace-pre-line">{{ r.notes }}</p>
                                <ul class="mt-1 list-disc pl-5">
                                    <li v-for="(c, i) in r.changes" :key="i">
                                        {{ c }}
                                    </li>
                                </ul>
                                <LogOutput v-if="r.log && !(active && active.id === r.id)" :text="r.log" :label="`Registro da versão ${r.version}`" tall class="mt-2" />
                            </div>
                        </UiCollapse>
                    </li>
                </ul>
                <p v-else class="ods-card-note">Nenhuma troca de versão registrada.</p>
            </UiCard>
        </div>

        <UiModal v-model:open="releaseOpen" title="Alterar versão do aplicativo" size="lg">
            <form id="release-form" class="space-y-6" @submit.prevent="submitRelease">
                <UiAlert tone="warning" title="Redeploy automático"
                    ><template v-if="d.details.hosting === 'shared'"
                        >Ao confirmar, o agente da hospedagem instala as dependências, refaz o build do frontend, roda as migrações e refaz o cache no minuto seguinte, sobre o
                        código que está no servidor.</template
                    ><template v-else
                        >Ao confirmar, os containers do ODSign (app, filas, agendador e Gotenberg) são atualizados e recriados com a nova versão. O sistema fica indisponível
                        por alguns instantes.</template
                    >
                    Em caso de falha, volta para {{ d.details.app_version }}.</UiAlert
                >
                <section class="rounded-lg border border-outline-variant p-4" aria-label="Código-fonte">
                    <div class="flex flex-wrap items-center gap-2">
                        <h3 class="font-medium">Código-fonte</h3>
                        <UiBadge v-if="git?.branch" tone="neutral">{{ git.branch }}</UiBadge>
                        <UiBadge v-if="git?.required" :tone="gitSynced ? 'success' : 'warning'">{{ gitSynced ? 'Sincronizado com o GitHub' : 'Commit e push obrigatórios' }}</UiBadge>
                        <UiBadge v-if="remoteState" :tone="remoteState.tone">{{ remoteState.text }}</UiBadge>
                        <UiButton size="sm" variant="ghost" class="ml-auto" :loading="gitLoading" @click="loadGit"><RefreshCw :size="18" /> Verificar GitHub</UiButton>
                    </div>
                    <p v-if="!git && gitLoading" class="mt-2 text-sm text-on-surface-variant">Consultando o repositório e o GitHub…</p>
                    <template v-else-if="git">
                        <p v-if="!git.repo || git.error" class="mt-2 text-sm text-danger-600">{{ git.error }}</p>
                        <template v-if="git.repo">
                            <ul class="mt-2 space-y-1 text-sm text-on-surface-variant">
                                <li>Último commit: <span class="font-medium text-xs text-on-surface">{{ git.head }}</span></li>
                                <li v-if="checkedAt">GitHub consultado às {{ checkedAt }}</li>
                                <li>
                                    <span :class="git.pending ? 'font-medium text-warning-600' : ''">{{ git.pending ? `${plural(git.pending, 'alteração', 'alterações')} sem commit` : 'Nenhuma alteração sem commit' }}</span>
                                    · {{ git.remote ? `${plural(git.ahead ?? 0, 'commit', 'commits')} a enviar` : 'branch ainda não existe no GitHub' }}
                                    <template v-if="git.behind"> · <span class="font-medium text-warning-600">{{ plural(git.behind, 'commit', 'commits') }} do GitHub a integrar</span></template>
                                </li>
                            </ul>
                            <div v-if="git.files?.length" class="mt-2 text-xs">
                                <UiButton variant="ghost" size="sm" class="-ml-3" :aria-expanded="showGitFiles" aria-controls="git-arquivos" @click="showGitFiles = !showGitFiles">
                                    Ver arquivos pendentes<ChevronDown :size="18" class="transition-transform duration-200" :class="{ 'rotate-180': showGitFiles }" />
                                </UiButton>
                                <UiCollapse id="git-arquivos" :open="showGitFiles">
                                    <ul class="mt-1 max-h-32 overflow-y-auto rounded-sm bg-surface-container-high p-2 font-mono">
                                        <li v-for="f in git.files" :key="f">{{ f }}</li>
                                        <li v-if="(git.pending ?? 0) > git.files.length">… e mais {{ (git.pending ?? 0) - git.files.length }}</li>
                                    </ul>
                                </UiCollapse>
                            </div>
                            <p v-if="git.required && !gitSynced" class="mt-2 text-xs text-on-surface-variant">Faça o commit e o push no servidor e clique em Verificar GitHub.</p>
                        </template>
                    </template>
                    <UiAlert v-if="gitMessage" :tone="gitMessage.tone" class="mt-3">{{ gitMessage.text }}</UiAlert>
                </section>
                <div class="grid grid-cols-2 gap-x-4 gap-y-6">
                    <UiInput :model-value="d.details.app_version" label="Versão atual" disabled />
                    <UiInput v-model="releaseForm.version" label="Nova versão" required placeholder="1.0.1" :error="releaseForm.errors.version" help="Formato MAIOR.MENOR.CORREÇÃO" />
                </div>
                <UiTextarea
                    v-model="releaseForm.notes"
                    label="Notas da revisão"
                    required
                    :rows="4"
                    :error="releaseForm.errors.notes"
                    placeholder="Resumo da versão: objetivo, impacto para os usuários, observações."
                    :readonly="writing.notes"
                >
                    <template v-if="d.releaseAi" #action>
                        <UiButton v-tooltip="'Escrever com a IA'" variant="icon" size="sm" aria-label="Escrever as notas da revisão com a IA" :loading="writing.notes" @click="writeWithAi('notes')"><Sparkles v-if="!writing.notes" :size="20" /></UiButton>
                    </template>
                </UiTextarea>
                <UiTextarea
                    v-model="releaseForm.changes"
                    label="Alterações realizadas"
                    required
                    :rows="6"
                    :error="releaseForm.errors.changes"
                    help="Uma alteração por linha. Vai para o CHANGELOG.md e o histórico."
                    placeholder="Logotipo do sistema por upload (PNG/SVG)&#10;Correção no envio de e-mails"
                    :readonly="writing.changes"
                >
                    <template v-if="d.releaseAi" #action>
                        <UiButton v-tooltip="'Escrever com a IA'" variant="icon" size="sm" aria-label="Escrever as alterações realizadas com a IA" :loading="writing.changes" @click="writeWithAi('changes')"><Sparkles v-if="!writing.changes" :size="20" /></UiButton>
                    </template>
                </UiTextarea>
            </form>
            <template #footer>
                <UiButton variant="ghost" @click="releaseOpen = false">Cancelar</UiButton>
                <UiTooltip :text="gitReady ? null : 'Faça commit e push no servidor antes de alterar a versão'"><UiButton type="submit" form="release-form" variant="primary" class="max-sm:w-full" :loading="releaseForm.processing" :disabled="!gitReady"><Rocket :size="18" /> Alterar versão e fazer redeploy</UiButton></UiTooltip>
            </template>
        </UiModal>
        <!-- Depois do modal da versão: as confirmações abrem por cima dele. -->
        <ConfirmDialog v-model:request="confirmRequest" />
    </section>
</template>
