<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import { Building2, Headset, History, ChevronDown, CloudDownload, CloudUpload, GitCommitHorizontal, RefreshCw, Rocket, Sparkles } from '@/icons';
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
import { formatDate, formatDateTime } from '@/lib/format';
import { TONE_DOT } from '@/lib/tones';
import { useFeature } from '@/composables/useFeature';
import { http, HttpError } from '@/lib/http';
import ConfirmDialog from './ConfirmDialog.vue';
import LogOutput from './LogOutput.vue';
import { useConfirm, type ConfirmRequest } from './useConfirm';

/**
 * Blocos do Dashboard (antes a aba Configurações › Sistema): card "Sistema" (versão, status dos serviços em linha,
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
    maintenanceSecret: string | null;
    deployAgent: boolean;
    ai: { configured: boolean; model: string; effort: string };
    releases: Release[];
}
const props = defineProps<{ data: SystemData }>();
const d = computed(() => props.data);
const plural = (n: number, one: string, many: string) => `${n.toLocaleString('pt-BR')} ${n === 1 ? one : many}`;

// ---------------------------------------------------------------- status dos serviços
const names: Record<string, string> = {
    database: 'Banco de dados',
    cache: 'Cache',
    redis: 'Redis',
    storage: 'Armazenamento',
    queue: 'Filas',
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

// ---------------------------------------------------------------- integrações
const { has } = useFeature();
const integrationNames: Record<string, string> = { asaas: 'Asaas', s3: 'Armazenamento S3', mail: 'E-mail', webhooks: 'Webhooks', github: 'GitHub', anthropic: 'Anthropic', openai: 'OpenAI e ChatGPT', whatsapp: 'WhatsApp', smsmais: 'SMS Mais', sms: 'Comtele (SMS)', freetsa: 'FreeTSA (carimbo do tempo)', icp_seal: 'Selo ICP-Brasil', google: 'Google (login)', google_ads: 'Google Ads (conversões)', meta_ads: 'Meta (conversões)', microsoft_ads: 'Microsoft Ads (conversões)' };
const integrations = computed(() =>
    d.value.integrations.map((i) => {
        let note: string;
        let state: Dot;
        if (!i.active) [note, state] = [i.env ? 'Desligada · usando .env' : 'Desligada', 'off'];
        else if (i.ok) [note, state] = [`Ativa · testada em ${formatDate(i.tested_at, false)}`, 'ok'];
        else if (i.ok === false) [note, state] = ['Com erro', 'fail'];
        else [note, state] = ['Ativa · não testada', 'warn'];
        return { key: i.type, label: integrationNames[i.type] ?? i.type, note, state, error: i.ok === false && i.active ? i.last_error || 'Falha no último teste' : null };
    }),
);

// ---------------------------------------------------------------- ações predefinidas
const run = (a: string, done?: () => void) => router.post(route('superadmin.system.action', a), {}, { preserveScroll: true, onFinish: done });
const { request: confirmRequest, ask } = useConfirm();
/** Ações que mexem com quem está usando o app: confirmam com o impacto antes de rodar. */
const CONFIRM: Record<string, () => Omit<ConfirmRequest, 'run'>> = {
    'maintenance-on': () => ({
        title: 'Ativar o modo manutenção?',
        body: [
            'Todo o app passa a mostrar a página de manutenção até você desativar: telas, links de assinatura e API. Os webhooks recebidos (Asaas, WhatsApp, SMS) ganham erro 503 e os provedores tentam de novo depois.',
            'Você continua entrando pelo link de acesso que aparece em seguida.',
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
function openRelease() {
    releaseForm.reset();
    releaseForm.clearErrors();
    generateError.value = null;
    releaseForm.version = nextPatch(d.value.details.app_version);
    gitMessage.value = null;
    releaseOpen.value = true;
    loadGit();
}
/** Código-fonte: commit e push obrigatórios antes da troca de versão (feitos pela IA). */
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
    ai: boolean;
}
const git = ref<GitStatus | null>(null);
const gitLoading = ref(false);
const gitBusy = ref<'commit' | 'push' | 'pull' | null>(null);
const gitMessage = ref<{ tone: 'success' | 'danger'; text: string; items?: string[] } | null>(null);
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
const canCommit = computed(() => !!git.value?.repo && (git.value.pending ?? 0) > 0 && git.value.ai);
const canPush = computed(() => !!git.value?.repo && git.value.pending === 0 && !!git.value.token && !gitSynced.value);
// Pull remote: só traz o que está no GitHub e não está aqui (sem enviar), com tudo commitado.
const canPull = computed(() => !!git.value?.repo && git.value.pending === 0 && !!git.value.token && !!git.value.remote && (git.value.behind ?? 0) > 0);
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
async function gitAction(kind: 'commit' | 'push' | 'pull') {
    if (kind === 'pull') {
        const g = git.value!;
        const text = `Trazer ${plural(g.behind ?? 0, 'commit', 'commits')} do GitHub (origin/${g.branch}) para o servidor${g.ahead ? ', juntando com os commits daqui (conflitos resolvidos pela IA)' : ''}? Nada é enviado ao GitHub. Depois, use "Alterar versão" para instalar as dependências, refazer o build e rodar as migrações.`;
        if (!window.confirm(text)) return;
    }
    if (kind === 'push') {
        const g = git.value!;
        const text = g.behind
            ? `O GitHub tem ${plural(g.behind, 'commit que não está aqui. Ele será integrado', 'commits que não estão aqui. Eles serão integrados')} (conflitos resolvidos pela IA) e o resultado enviado para origin/${g.branch}. Continuar?`
            : `Enviar ${g.ahead ? plural(g.ahead, 'commit', 'commits') : 'os commits'} para origin/${g.branch}?`;
        if (!window.confirm(text)) return;
    }
    gitBusy.value = kind;
    gitMessage.value = null;
    try {
        if (kind === 'commit') {
            const res = await http<{ message: string; commits: { sha: string; message: string; files: number }[] }>(route('superadmin.system.git.commit'), 'POST');
            gitMessage.value = { tone: 'success', text: res.message, items: res.commits.map((c) => `${c.sha} ${c.message} (${plural(c.files, 'arquivo', 'arquivos')})`) };
        } else {
            const res = await http<{ message: string; resolved: { path: string; summary: string }[] }>(route(kind === 'pull' ? 'superadmin.system.git.pull' : 'superadmin.system.git.push'), 'POST');
            gitMessage.value = { tone: 'success', text: res.message, items: res.resolved.map((r) => `${r.path}: ${r.summary}`) };
        }
    } catch (e) {
        gitMessage.value = { tone: 'danger', text: e instanceof HttpError ? e.message : 'A operação falhou.' };
    } finally {
        gitBusy.value = null;
        await loadGit();
    }
}

/** Textos do modal gerados pela integração Anthropic, a partir do que mudou desde a última versão. */
const generating = ref<'notes' | 'changes' | null>(null);
const generateError = ref<string | null>(null);
async function generate(kind: 'notes' | 'changes') {
    if (releaseForm[kind].trim() && !window.confirm('Substituir o texto atual pelo texto gerado?')) return;
    generating.value = kind;
    generateError.value = null;
    try {
        const res = await http<{ text: string }>(route('superadmin.system.releases.generate'), 'POST', {
            kind,
            version: releaseForm.version,
            notes: releaseForm.notes,
            changes: releaseForm.changes,
        });
        releaseForm[kind] = res.text;
        releaseForm.clearErrors(kind);
    } catch (e) {
        generateError.value = e instanceof HttpError ? e.message : 'Não foi possível gerar o texto.';
    } finally {
        generating.value = null;
    }
}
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
        <div class="ods-home-grid">
            <UiCard title="Sistema" :padded="false">
                <template #actions>
                    <div class="flex flex-wrap items-center gap-2">
                        <UiDropdown :items="actionItems" label="Ações do sistema">
                            <UiButton size="sm" variant="secondary">Ações <ChevronDown :size="18" /></UiButton>
                        </UiDropdown>
                        <UiTooltip :text="active ? 'Aguarde a troca de versão em andamento terminar.' : null">
                            <UiButton size="sm" variant="primary" :disabled="!!active" @click="openRelease"><Rocket :size="18" /> Alterar versão</UiButton>
                        </UiTooltip>
                    </div>
                </template>
                <div v-if="d.details.maintenance || !d.deployAgent || active" class="space-y-3 border-b border-ink-100 p-5">
                    <UiAlert v-if="d.details.maintenance" tone="warning" title="Modo manutenção ativo"
                        >Usuários veem a página de manutenção. <span v-if="d.maintenanceSecret">Acesso: /{{ d.maintenanceSecret }}</span></UiAlert
                    >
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
                            <UiButton variant="link" @click="cancelRelease(active)">Cancelar pedido</UiButton>
                        </template>
                    </UiAlert>
                </div>

                <!-- rótulo à esquerda, valor à direita -->
                <dl class="divide-y divide-ink-100 text-sm">
                    <div v-for="r in infoRows" :key="r.label" class="flex items-center justify-between gap-4 px-5 py-2.5">
                        <dt class="shrink-0 text-ink-700">{{ r.label }}</dt>
                        <dd class="min-w-0 truncate" :class="r.warn ? 'text-warning-600' : ''" v-tooltip.truncated="r.value">{{ r.value }}</dd>
                    </div>
                    <div v-for="s in services" :key="s.key" class="flex items-center justify-between gap-4 px-5 py-2.5" v-tooltip="s.error ?? undefined">
                        <dt class="shrink-0 text-ink-700">{{ s.label }}</dt>
                        <dd class="flex min-w-0 items-center gap-2">
                            <span class="truncate" :class="s.error ? 'text-danger-600' : s.state === 'off' ? 'text-ink-500' : ''">{{ s.error || s.note || '—' }}</span>
                            <span class="h-2 w-2 shrink-0 rounded-full" :class="dotClass[s.state]" aria-hidden="true" /><span class="sr-only">({{ dotLabel[s.state] }})</span>
                        </dd>
                    </div>
                </dl>
            </UiCard>

            <aside class="ods-home-column" aria-label="Atalhos e integrações">
                <UiCard title="Acesso rápido">
                    <div class="ods-quick-links">
                        <Link v-if="has('superadmin.accounts') || has('superadmin.users')" :href="route(has('superadmin.accounts') ? 'superadmin.accounts.index' : 'superadmin.users.index')"><span><Building2 :size="20" /></span>Clientes</Link>
                        <Link v-if="has('superadmin.support')" :href="route('superadmin.support.index')"><span><Headset :size="20" /></span>Atendimento</Link>
                        <Link :href="route('superadmin.activity')"><span><History :size="20" /></span>Atividades</Link>
                    </div>
                </UiCard>
                <UiCard title="Integrações" :padded="false">
                    <template v-if="has('superadmin.integrations')" #actions>
                        <UiButton variant="link" :href="route('superadmin.integrations.index')">Gerenciar</UiButton>
                    </template>
                    <dl class="divide-y divide-ink-100 text-sm">
                        <div v-for="i in integrations" :key="i.key" class="flex items-center justify-between gap-4 px-5 py-2.5" v-tooltip="i.error ?? undefined">
                            <dt class="shrink-0 text-ink-700">{{ i.label }}</dt>
                            <dd class="flex min-w-0 items-center gap-2">
                                <span class="truncate" :class="i.error ? 'text-danger-600' : i.state === 'off' ? 'text-ink-500' : ''">{{ i.note }}</span>
                                <span class="h-2 w-2 shrink-0 rounded-full" :class="dotClass[i.state]" aria-hidden="true" /><span class="sr-only">({{ dotLabel[i.state] }})</span>
                            </dd>
                        </div>
                    </dl>
                </UiCard>
            </aside>
        </div>

        <div class="grid grid-cols-1 items-start gap-6 lg:grid-cols-2">
            <UiCard title="Últimos erros" :padded="false">
                <template v-if="d.errors.length" #actions>
                    <div class="flex items-center gap-4">
                        <UiButton v-if="d.errors.length > LIMIT" variant="link" :aria-expanded="allErrors" @click="allErrors = !allErrors">
                            {{ allErrors ? 'Mostrar menos' : `Ver todos (${d.errors.length})` }}
                        </UiButton>
                        <button type="button" class="ods-hit text-sm font-semibold text-danger-ink hover:underline" @click="clearErrors">Limpar</button>
                    </div>
                </template>
                <ul v-if="d.errors.length" class="divide-y divide-ink-100 text-xs">
                    <li v-for="(e, i) in errors" :key="i" class="px-5 py-2.5">
                        <span class="text-ink-500">{{ e.at }}</span>
                        <b class="text-danger-600">{{ e.level }}</b>
                        <span class="break-words">{{ e.message }}</span>
                    </li>
                </ul>
                <p v-else class="p-5 text-sm text-ink-700">Nenhum erro registrado no log.</p>
            </UiCard>

            <UiCard title="Histórico de versões" :padded="false">
                <template v-if="d.releases.length > LIMIT" #actions>
                    <UiButton variant="link" :aria-expanded="allReleases" @click="allReleases = !allReleases">
                        {{ allReleases ? 'Mostrar menos' : `Ver todas (${d.releases.length})` }}
                    </UiButton>
                </template>
                <ul v-if="d.releases.length" class="divide-y divide-ink-100 text-sm">
                    <li v-for="r in releases" :key="r.id">
                        <button
                            type="button"
                            class="flex w-full items-center gap-2 px-5 py-2.5 text-left hover:bg-ink-050"
                            :aria-expanded="expanded === r.id"
                            @click="expanded = expanded === r.id ? null : r.id"
                        >
                            <b>{{ r.version }}</b>
                            <span class="text-xs text-ink-500">antes {{ r.previous_version ?? '—' }}</span>
                            <UiBadge :tone="statusTone[r.status]">{{ r.status_label }}</UiBadge>
                            <span class="ml-auto text-xs text-ink-700"
                                >{{ formatDateTime(r.created_at) }}<span v-if="r.requested_by"> · {{ r.requested_by }}</span></span
                            >
                            <ChevronDown :size="16" class="shrink-0 text-ink-500 transition-transform duration-200" :class="{ 'rotate-180': expanded === r.id }" />
                        </button>
                        <UiCollapse :open="expanded === r.id">
                            <div class="px-5 pb-3">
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
                <p v-else class="p-5 text-sm text-ink-700">Nenhuma troca de versão registrada.</p>
            </UiCard>
        </div>


        <ConfirmDialog v-model:request="confirmRequest" />
        <UiModal v-model:open="releaseOpen" title="Alterar versão do aplicativo" size="lg">
            <form id="release-form" class="space-y-4" @submit.prevent="submitRelease">
                <UiAlert tone="warning" title="Redeploy automático"
                    ><template v-if="d.details.hosting === 'shared'"
                        >Ao confirmar, o agente da hospedagem instala as dependências, refaz o build do frontend, roda as migrações e refaz o cache no minuto seguinte, sobre o
                        código que está no servidor.</template
                    ><template v-else
                        >Ao confirmar, todos os containers (app, filas, agendador, Caddy e Gotenberg) são atualizados e recriados com a nova versão. O sistema fica indisponível
                        por alguns instantes.</template
                    >
                    Em caso de falha, volta para {{ d.details.app_version }}.</UiAlert
                >
                <section class="rounded-sm border border-ink-100 p-4" aria-label="Código-fonte">
                    <div class="flex flex-wrap items-center gap-2">
                        <h3 class="font-medium">Código-fonte</h3>
                        <UiBadge v-if="git?.branch" tone="neutral">{{ git.branch }}</UiBadge>
                        <UiBadge v-if="git?.required" :tone="gitSynced ? 'success' : 'warning'">{{ gitSynced ? 'Sincronizado com o GitHub' : 'Commit e push obrigatórios' }}</UiBadge>
                        <UiBadge v-if="remoteState" :tone="remoteState.tone">{{ remoteState.text }}</UiBadge>
                        <UiButton size="sm" variant="ghost" class="ml-auto" :loading="gitLoading" :disabled="!!gitBusy" @click="loadGit"><RefreshCw :size="18" /> Verificar GitHub</UiButton>
                    </div>
                    <p v-if="!git && gitLoading" class="mt-2 text-sm text-ink-700">Consultando o repositório e o GitHub…</p>
                    <template v-else-if="git">
                        <p v-if="!git.repo || git.error" class="mt-2 text-sm text-danger-600">{{ git.error }}</p>
                        <template v-if="git.repo">
                            <ul class="mt-2 space-y-1 text-sm text-ink-700">
                                <li>Último commit: <span class="font-medium tabular-nums text-xs text-ink-900">{{ git.head }}</span></li>
                                <li v-if="checkedAt">GitHub consultado às <span class="tabular-nums">{{ checkedAt }}</span></li>
                                <li>
                                    <span :class="git.pending ? 'font-medium text-warning-600' : ''">{{ git.pending ? `${plural(git.pending, 'alteração', 'alterações')} sem commit` : 'Nenhuma alteração sem commit' }}</span>
                                    · {{ git.remote ? `${plural(git.ahead ?? 0, 'commit', 'commits')} a enviar` : 'branch ainda não existe no GitHub' }}
                                    <template v-if="git.behind"> · <span class="font-medium text-warning-600">{{ plural(git.behind, 'commit', 'commits') }} do GitHub a integrar</span></template>
                                </li>
                            </ul>
                            <div v-if="git.files?.length" class="mt-2 text-xs">
                                <UiButton variant="link" :aria-expanded="showGitFiles" aria-controls="git-arquivos" @click="showGitFiles = !showGitFiles">
                                    Ver arquivos pendentes<ChevronDown :size="16" class="transition-transform duration-200" :class="{ 'rotate-180': showGitFiles }" />
                                </UiButton>
                                <UiCollapse id="git-arquivos" :open="showGitFiles">
                                    <ul class="mt-1 max-h-32 overflow-y-auto rounded-sm bg-surface-muted p-2 font-mono">
                                        <li v-for="f in git.files" :key="f">{{ f }}</li>
                                        <li v-if="(git.pending ?? 0) > git.files.length">… e mais {{ (git.pending ?? 0) - git.files.length }}</li>
                                    </ul>
                                </UiCollapse>
                            </div>
                            <div class="mt-3 flex flex-wrap gap-2">
                                <UiButton size="sm" :disabled="!canCommit || !!gitBusy" :loading="gitBusy === 'commit'" @click="gitAction('commit')"><GitCommitHorizontal :size="18" /> Fazer commit</UiButton>
                                <UiButton size="sm" :disabled="!canPull || !!gitBusy" :loading="gitBusy === 'pull'" @click="gitAction('pull')"><CloudDownload :size="18" /> Pull remote</UiButton>
                                <UiButton size="sm" :disabled="!canPush || !!gitBusy" :loading="gitBusy === 'push'" @click="gitAction('push')"><CloudUpload :size="18" /> Push GitHub</UiButton>
                            </div>
                            <p v-if="gitBusy" class="mt-2 text-xs text-ink-700">{{ gitBusy === 'commit' ? 'A IA está organizando as alterações em commits…' : gitBusy === 'pull' ? 'Trazendo o código do GitHub…' : 'Sincronizando com o GitHub…' }} Isso pode levar alguns minutos.</p>
                            <p v-if="!git.ai || !git.token" class="mt-2 text-xs text-ink-700">
                                Configure em
                                <Link v-if="has('superadmin.integrations')" :href="route('superadmin.integrations.index', { tab: !git.ai ? 'anthropic' : 'github' })" class="text-accent-600 hover:underline">Integrações</Link
                                ><template v-else>Integrações</template>: {{ [!git.ai ? 'Provedor de IA (commits)' : '', !git.token ? 'GitHub (push)' : ''].filter(Boolean).join(' e ') }}.
                            </p>
                        </template>
                    </template>
                    <UiAlert v-if="gitMessage" :tone="gitMessage.tone" class="mt-3">
                        {{ gitMessage.text }}
                        <ul v-if="gitMessage.items?.length" class="mt-1 list-disc pl-4 text-xs">
                            <li v-for="i in gitMessage.items" :key="i">{{ i }}</li>
                        </ul>
                    </UiAlert>
                </section>
                <div class="grid grid-cols-2 gap-3">
                    <UiInput :model-value="d.details.app_version" label="Versão atual" disabled />
                    <UiInput v-model="releaseForm.version" label="Nova versão" required placeholder="1.0.1" :error="releaseForm.errors.version" help="Formato MAIOR.MENOR.CORREÇÃO" />
                </div>
                <UiAlert v-if="generateError" tone="danger">{{ generateError }}</UiAlert>
                <UiTextarea
                    v-model="releaseForm.notes"
                    label="Notas da revisão"
                    required
                    :rows="4"
                    :error="releaseForm.errors.notes"
                    placeholder="Resumo da versão: objetivo, impacto para os usuários, observações."
                />
                <div class="-mt-2 flex flex-wrap items-center gap-2">
                    <UiButton size="sm" :disabled="!d.ai.configured || !!generating" :loading="generating === 'notes'" @click="generate('notes')"><Sparkles :size="18" /> Gerar Notas da revisão</UiButton>
                </div>
                <UiTextarea
                    v-model="releaseForm.changes"
                    label="Alterações realizadas"
                    required
                    :rows="6"
                    :error="releaseForm.errors.changes"
                    help="Uma alteração por linha. Vai para o CHANGELOG.md e o histórico."
                    placeholder="Logotipo do sistema por upload (PNG/SVG)&#10;Correção no envio de e-mails"
                />
                <div class="-mt-2 flex flex-wrap items-center gap-2">
                    <UiButton size="sm" :disabled="!d.ai.configured || !!generating" :loading="generating === 'changes'" @click="generate('changes')"><Sparkles :size="18" /> Gerar Alterações realizadas</UiButton>
                </div>
                <p class="text-xs text-ink-700">
                    <template v-if="d.ai.configured">Textos gerados com {{ d.ai.model }} (esforço {{ d.ai.effort }}) a partir dos commits e alterações desde a última versão. Revise antes de confirmar.</template>
                    <template v-else
                        >Para gerar os textos com IA, configure a OpenAI ou a Anthropic em
                        <Link v-if="has('superadmin.integrations')" :href="route('superadmin.integrations.index', { tab: d.ai.model?.toLowerCase().startsWith('gpt-') ? 'openai' : 'anthropic' })" class="text-accent-600 hover:underline">Integrações</Link
                        ><template v-else>Integrações</template>.</template
                    >
                </p>
            </form>
            <template #footer>
                <UiButton variant="ghost" @click="releaseOpen = false">Cancelar</UiButton>
                <UiTooltip :text="gitReady ? null : 'Faça commit e push antes de alterar a versão'"><UiButton type="submit" form="release-form" variant="primary" class="max-sm:w-full" :loading="releaseForm.processing" :disabled="!gitReady || !!gitBusy"><Rocket :size="20" /> Alterar versão e fazer redeploy</UiButton></UiTooltip>
            </template>
        </UiModal>
    </section>
</template>
