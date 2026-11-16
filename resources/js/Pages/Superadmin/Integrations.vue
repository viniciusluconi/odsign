<script setup lang="ts">
import UiDataTable from '@/Components/ui/UiDataTable.vue';
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch, type Component } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import { ArrowLeft, ArrowRight, CircleAlert, CircleCheck, CircleMinus, Clock, CreditCard, GitBranch, HardDrive, LogIn, Mail, MessageCircle, MessageSquareText, MessagesSquare, MoreVertical, Sparkles, Stamp, Webhook } from '@/icons';
import SuperadminLayout from '@/Layouts/SuperadminLayout.vue';
import StatCard from '@/Components/StatCard.vue';
import ModuleReviewDrawer from '@/Components/Superadmin/ModuleReviewDrawer.vue';
import OAuthClients, { type OAuthClientRow } from '@/Components/Superadmin/OAuthClients.vue';
import SmsProviderFields from '@/Components/Superadmin/Sms/SmsProviderFields.vue';
import SealCertificatePanel, { type SealInfo } from '@/Components/Superadmin/Proofs/SealCertificatePanel.vue';
import { useTabUrl } from '@/Components/Superadmin/useTabUrl';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import UiCopyField from '@/Components/ui/UiCopyField.vue';
import UiDropdown from '@/Components/ui/UiDropdown.vue';
import UiField from '@/Components/ui/UiField.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiModal from '@/Components/ui/UiModal.vue';
import UiRadio from '@/Components/ui/UiRadio.vue';
import UiSelect from '@/Components/ui/UiSelect.vue';
import UiSpinner from '@/Components/ui/UiSpinner.vue';
import UiSwitch from '@/Components/ui/UiSwitch.vue';
import UiTooltip from '@/Components/ui/UiTooltip.vue';
import { formatDate, relativeTime } from '@/lib/format';

interface I { type: string; active: boolean; credentials: Record<string, string | null>; last_tested_at: string | null; last_test_ok: boolean | null; last_error: string | null }
type Tone = 'success' | 'danger' | 'warning' | 'neutral';
interface ReviewInfo { id: number; status: string; status_label: string; last_review_at: string | null; available_at: string | null; available_at_label: string | null }
interface Reviews { items: Record<string, ReviewInfo>; running: string | null; types: string[]; aliases: Record<string, string>; blockers: string[] }
interface FreeTsaInfo { url: string; ca_fingerprint: string | null; tsa_fingerprint: string | null; test_pending: boolean; test_result: string | null; tries: number; min_interval_ms: number }
const props = defineProps<{ integrations: Record<string, I>; webhookUrl: string; whatsappWebhookUrl: string; smsWebhookUrl: string | null; smsMaisWebhookUrl: string | null; smsApis: { value: string; label: string }[]; webhookTestUrl: string; envFallback: Record<string, boolean>; anthropicModels: { value: string; label: string }[]; anthropicEfforts: { value: string; label: string }[]; anthropicModes: { value: string; label: string; description?: string }[]; gitRemote: { url: string | null; branch: string } | null; tab: string; reviews: Reviews | null; freetsa: FreeTsaInfo; seal: SealInfo; google: { redirect_uri: string; origin: string; domain: string }; oauthClients: OAuthClientRow[] }>();

/** Grupos da visão geral, na ordem em que aparecem. */
const GROUPS = [
    { key: 'messages', label: 'Mensagens' },
    { key: 'platform', label: 'Cobrança, arquivos e login' },
    { key: 'proofs', label: 'Provas do envelope' },
    { key: 'dev', label: 'API, código e IA' },
] as const;
type GroupKey = (typeof GROUPS)[number]['key'];

/** Catálogo exibido: grupo, nome, descrição e ícone de cada integração (na ordem dos grupos). */
const CATALOG: { type: string; group: GroupKey; name: string; title: string; description: string; icon: Component }[] = [
    { type: 'mail', group: 'messages', name: 'E-mail', title: 'E-mail (SMTP ou SES)', description: 'Convites de assinatura, lembretes, redefinição de senha e notificações.', icon: Mail },
    { type: 'whatsapp', group: 'messages', name: 'WhatsApp', title: 'WhatsApp (Cloud API da Meta)', description: 'WhatsApp da plataforma: códigos de verificação, convites com link pessoal, lembretes e recuperação de senha.', icon: MessageCircle },
    { type: 'smsmais', group: 'messages', name: 'SMS Mais', title: 'SMS Mais (SMS)', description: 'Provedor principal do SMS da plataforma: código do cadastro público, códigos de acesso, convites e avisos (forma de envio SMS) e lembretes de cobrança.', icon: MessageSquareText },
    { type: 'sms', group: 'messages', name: 'Comtele', title: 'Comtele (SMS)', description: 'Reserva automática do SMS da plataforma quando o principal recusa ou está fora do ar (ordem e liga/desliga em Superadmin › SMS).', icon: MessagesSquare },
    { type: 'asaas', group: 'platform', name: 'Asaas', title: 'Asaas (cobranças)', description: 'Assinaturas, cobranças avulsas, boleto/PIX e suspensão automática por inadimplência.', icon: CreditCard },
    { type: 's3', group: 'platform', name: 'Armazenamento S3', title: 'Armazenamento S3 / compatível', description: 'Documentos e PDFs assinados em AWS S3, MinIO, Cloudflare R2, Wasabi e similares.', icon: HardDrive },
    { type: 'google', group: 'platform', name: 'Google', title: 'Google (Continuar com o Google)', description: 'Entrar e criar conta com a conta Google no endereço do login, pelo OAuth com PKCE: só nome e e-mail, nenhum token guardado.', icon: LogIn },
    { type: 'freetsa', group: 'proofs', name: 'FreeTSA', title: 'Carimbo do tempo — FreeTSA (RFC 3161)', description: 'Carimbo do tempo independente sobre o PDF final de cada envelope concluído (só o SHA-256 sai do servidor).', icon: Clock },
    { type: 'icp_seal', group: 'proofs', name: 'Selo ICP-Brasil', title: 'Selo eletrônico ICP-Brasil do ODSign', description: 'Assinatura digital da empresa operadora (certificado SE-S ou e-CNPJ A1) sobre o documento assinado e o comprovante de conclusão, em PAdES.', icon: Stamp },
    { type: 'webhooks', group: 'dev', name: 'Webhooks', title: 'Webhooks de saída', description: 'Tempo limite global das chamadas enviadas aos sistemas dos clientes.', icon: Webhook },
    { type: 'github', group: 'dev', name: 'GitHub', title: 'GitHub (código-fonte)', description: 'Push do código pelo painel antes da troca de versão, com sincronização do remoto.', icon: GitBranch },
    { type: 'anthropic', group: 'dev', name: 'Anthropic', title: 'Anthropic (Claude)', description: 'IA no Superadmin (textos e commits da troca de versão, revisão de módulos), pela API key ou pela sua assinatura Claude; o assistente do Chat do WhatsApp usa só a API key.', icon: Sparkles },
];

/** Valores iniciais de campos com padrão (SMS: Painel Novo da Comtele). */
const withDefaults = (k: string, credentials: Record<string, string | null>) => (k === 'sms' && !credentials.api ? { ...credentials, api: 'v4' } : { ...credentials });
const forms = reactive<Record<string, { active: boolean; credentials: Record<string, string | null> }>>(Object.fromEntries(Object.entries(props.integrations).map(([k, v]) => [k, { active: v.active, credentials: withDefaults(k, v.credentials) }])));
watch(
    () => props.integrations,
    (list) => Object.entries(list).forEach(([k, v]) => (forms[k] = { active: v.active, credentials: withDefaults(k, v.credentials) })),
);

const page = usePage();
/** Erro de validação de um campo das credenciais (ex.: ambiente ou dias do Asaas). */
const credError = (f: string) => ((page.props.errors ?? {}) as Record<string, string>)[`credentials.${f}`];
/** Campos do SMS (SMS Mais e Comtele) vêm do componente compartilhado com Superadmin › SMS. */
function setSmsCredentials(c: Record<string, unknown>) {
    if (current.value) forms[current.value.type].credentials = c as Record<string, string | null>;
}
/** Erros de validação das credenciais (campos do SMS). */
const credErrors = computed(() => (page.props.errors ?? {}) as Record<string, string>);
/** Erro do destinatário do e-mail de teste. */
const testToError = computed(() => ((page.props.errors ?? {}) as Record<string, string>).to);

const anthropicMode = computed(() => forms.anthropic?.credentials.mode || 'api');
const icpBrand = computed(() => [true, 1, '1', 'true'].includes(forms.icp_seal?.credentials.icp_brand as never));

// Lista → página da integração: cada troca entra no histórico (Voltar volta à lista).
const tab = useTabUrl(props.tab, ['overview', ...CATALOG.map((c) => c.type)], 'overview', { push: true });
// Da lista para a integração (e de volta) a página troca inteira: volta ao topo, como numa página nova.
watch(tab, () => window.scrollTo(0, 0));

const testTo = ref('');
// Pré-preenchida com o receptor de teste do próprio sistema; troque pela URL do cliente para testar outro endpoint.
const testUrl = ref(props.webhookTestUrl);
const saving = ref(false);
const testing = ref(false);
const save = (t: string) => {
    saving.value = true;
    router.put(route('superadmin.integrations.update', t), forms[t] as Record<string, any>, { preserveScroll: true, preserveState: true, onFinish: () => (saving.value = false) });
};
const test = (t: string) => {
    testing.value = true;
    router.post(route('superadmin.integrations.test', t), { to: testTo.value, url: testUrl.value }, { preserveScroll: true, preserveState: true, onFinish: () => (testing.value = false) });
};
const toggle = (t: string) => {
    forms[t].active = !forms[t].active;
    save(t);
};

/** Situação resumida (badge, cor e detalhe). */
function status(i: I): { label: string; tone: Tone; detail: string; icon: Component } {
    if (!i.active) return props.envFallback[i.type] ? { label: 'Via .env', tone: 'neutral', detail: 'Desligada no painel; usando o .env', icon: CircleMinus } : { label: 'Desligada', tone: 'neutral', detail: 'Sem configuração ativa', icon: CircleMinus };
    if (i.last_test_ok) return { label: 'Ativa', tone: 'success', detail: `Testada ${relativeTime(i.last_tested_at)}`, icon: CircleCheck };
    if (i.last_test_ok === false) return { label: 'Com erro', tone: 'danger', detail: i.last_error || 'Falha no último teste', icon: CircleAlert };
    return { label: 'Não testada', tone: 'warning', detail: 'Ativa, mas ainda sem teste', icon: CircleMinus };
}
const source = (i: I) => (i.active ? 'Painel (banco)' : props.envFallback[i.type] ? 'Arquivo .env' : '—');
/** Último teste em poucas palavras (sob o nome, no celular). */
const testedLabel = (i: I) => (i.last_tested_at ? `testada ${relativeTime(i.last_tested_at)}` : 'nunca testada');

const list = computed(() => CATALOG.map((c) => ({ ...c, i: props.integrations[c.type], s: status(props.integrations[c.type]) })));
const groups = computed(() => GROUPS.map((g) => ({ ...g, items: list.value.filter((x) => x.group === g.key) })).filter((g) => g.items.length));
/** Colunas da visão geral (o título de cada grupo ocupa todas). */
const columns = computed(() => (props.reviews ? 6 : 5));
const kpis = computed(() => {
    const all = list.value;
    const tested = all.map((x) => x.i.last_tested_at).filter(Boolean).sort().reverse()[0] ?? null;
    return {
        active: all.filter((x) => x.i.active).length,
        errors: all.filter((x) => x.i.active && x.i.last_test_ok === false).length,
        env: all.filter((x) => !x.i.active && props.envFallback[x.type]).length,
        untested: all.filter((x) => x.i.active && x.i.last_test_ok === null).length,
        tested,
    };
});
const current = computed(() => (tab.value === 'overview' ? null : list.value.find((x) => x.type === tab.value)!));
/** Carimbo, selo e webhooks não têm segredos: o cartão principal é de configuração. */
const formTitle = computed(() => (current.value && ['freetsa', 'icp_seal', 'webhooks'].includes(current.value.type) ? 'Configuração' : 'Credenciais'));
const hasSecrets = computed(() => !!current.value && !['freetsa', 'icp_seal', 'webhooks'].includes(current.value.type));
/** O que o "Ativa no painel" faz (no lugar do antigo cartão Como funciona). */
const activeHelp = computed(() => {
    const c = current.value;
    if (!c || c.type === 'freetsa' || c.type === 'icp_seal') return undefined;
    if (forms[c.type].active) return 'Usa as credenciais abaixo no lugar do .env.';
    return props.envFallback[c.type] ? 'Desligada: usa a configuração do .env deste servidor.' : 'Desligada: não há configuração no .env deste servidor.';
});
const rowMenu = (t: string) => [
    { label: 'Configurar', action: () => (tab.value = t) },
    { label: 'Testar conexão', action: () => test(t) },
    { divider: true, label: '' },
    { label: forms[t].active ? 'Desligar' : 'Ligar', action: () => toggle(t) },
    ...(canReview(t)
        ? [
              { divider: true, label: '' },
              { label: 'Revisar integração', disabled: !!blockedReason(t), action: () => (confirming.value = t) },
              ...(reviewOf(t) ? [{ label: 'Ver última revisão', action: () => openReview(t) }] : []),
          ]
        : []),
];

// ---------------------------------------------------------------- revisão da integração pela IA (mesma execução da revisão de módulos)
// Abas que usam a revisão de outra integração (SMS Mais e Comtele são revisadas juntas, como "sms").
const reviewType = (t: string) => props.reviews?.aliases?.[t] ?? t;
const canReview = (t: string) => !!props.reviews?.types.includes(reviewType(t));
const reviewOf = (t: string) => props.reviews?.items[reviewType(t)] ?? null;
const running = computed(() => props.reviews?.running ?? null);
const nameOf = (t: string) => CATALOG.find((c) => c.type === t)?.name ?? t;
const now = ref(Date.now());
let clock: ReturnType<typeof setInterval> | undefined;
let poll: ReturnType<typeof setInterval> | undefined;
onMounted(() => (clock = setInterval(() => (now.value = Date.now()), 15000)));
onBeforeUnmount(() => (clearInterval(clock), clearInterval(poll)));
// Enquanto houver revisão em andamento (de integração ou de módulo), recarrega a situação.
watch(
    running,
    (key) => {
        clearInterval(poll);
        if (key) poll = setInterval(() => router.reload({ only: ['reviews'] }), 10000);
    },
    { immediate: true },
);
// Teste da FreeTSA pela fila: recarrega até o resultado chegar.
let tsaPoll: ReturnType<typeof setInterval> | undefined;
watch(
    () => props.freetsa.test_pending,
    (pending) => {
        clearInterval(tsaPoll);
        if (pending) tsaPoll = setInterval(() => router.reload({ only: ['freetsa', 'integrations'] }), 2000);
    },
    { immediate: true },
);
onBeforeUnmount(() => clearInterval(tsaPoll));

const blockedReason = (t: string): string | null => {
    const r = reviewOf(t);
    if (props.reviews?.blockers.length) return `Indisponível: ${props.reviews.blockers.length > 1 ? 'há pré-requisitos pendentes' : 'há um pré-requisito pendente'} (veja o aviso na página da integração).`;
    if (running.value === `integration.${reviewType(t)}`) return 'Revisão em andamento';
    if (running.value) return 'Outra revisão em andamento';
    if (r?.available_at && Date.parse(r.available_at) > now.value) return `Disponível a partir de ${r.available_at_label}`;
    return null;
};
const confirming = ref<string | null>(null);
const confirmOpen = computed({ get: () => !!confirming.value, set: (v) => !v && (confirming.value = null) });
const starting = ref(false);
function startReview() {
    const t = confirming.value;
    if (!t) return;
    starting.value = true;
    router.post(route('superadmin.reviews.store'), { key: `integration.${reviewType(t)}` }, {
        preserveScroll: true,
        onSuccess: () => {
            confirming.value = null;
            openReview(t);
        },
        onFinish: () => (starting.value = false),
    });
}
const drawer = ref<{ id: number; name: string } | null>(null);
const drawerOpen = computed({ get: () => !!drawer.value, set: (v) => !v && (drawer.value = null) });
const openReview = (t: string) => {
    const r = reviewOf(t);
    if (r) drawer.value = { id: r.id, name: nameOf(t) };
};
const REVIEW_TONE: Record<string, 'success' | 'danger' | 'info' | 'neutral'> = { integro: 'success', nao_integro: 'danger', error: 'danger', running: 'info', canceled: 'neutral' };
/** Endereço do webhook do SMS da integração aberta (Comtele ou SMS Mais). */
const smsHook = computed(() => (current.value?.type === 'sms' ? props.smsWebhookUrl : props.smsMaisWebhookUrl));
</script>

<template>
    <Head title="Integrações" />
    <SuperadminLayout title="Integrações">
        <!-- Visão geral: indicadores e todas as integrações, por grupo. Clicar numa abre a página dela. -->
        <template v-if="!current">
            <div class="mb-6 grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4">
                <StatCard label="Integrações ativas" :value="`${kpis.active} de ${list.length}`" :detail="kpis.untested ? `${kpis.untested} ainda sem teste` : kpis.active ? 'todas testadas' : 'nenhuma ligada no painel'" tone="accent" />
                <StatCard label="Com erro" :value="kpis.errors" :detail="kpis.errors === 1 ? 'falhou no último teste' : kpis.errors ? 'falharam no último teste' : 'nenhuma falha no último teste'" :tone="kpis.errors ? 'danger' : 'success'" :icon="kpis.errors ? CircleAlert : CircleCheck" />
                <StatCard label="Usando .env" :value="kpis.env" detail="desligadas no painel, configuradas no servidor" />
                <StatCard label="Último teste" :value="kpis.tested ? relativeTime(kpis.tested) : 'nunca'" :detail="kpis.tested ? formatDate(kpis.tested) : 'teste cada integração após configurar'" />
            </div>

            <UiDataTable class="!mt-0">
                <table class="ods-table">
                    <thead>
                        <tr>
                            <th>Integração</th>
                            <th class="hidden sm:table-cell">Situação</th>
                            <th class="hidden xl:table-cell">Fonte</th>
                            <th class="hidden md:table-cell">Último teste</th>
                            <th v-if="reviews" class="hidden xl:table-cell">Últ. revisão</th>
                            <th class="w-12"><span class="sr-only">Ações</span></th>
                        </tr>
                    </thead>
                    <tbody v-for="(g, gi) in groups" :key="g.key">
                        <tr>
                            <th :colspan="columns" scope="rowgroup" class="bg-white tracking-wide text-ink-700 uppercase"><span class="block" :class="{ 'pt-4': gi > 0 }">{{ g.label }}</span></th>
                        </tr>
                        <tr v-for="x in g.items" :key="x.type">
                            <!-- Célula principal encolhe (w-full max-w-0): com o menu lateral aberto, a área do conteúdo fica mais
                                 estreita no lg do que no md. A fonte sai da própria situação (Ativa/Via .env/Desligada). -->
                            <td class="w-full max-w-0">
                                <button type="button" class="flex w-full items-center gap-3 text-left" @click="tab = x.type">
                                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-accent-100 text-accent-600"><component :is="x.icon" :size="20" /></span>
                                    <span class="min-w-0">
                                        <span class="block font-medium hover:underline">{{ x.name }}</span>
                                        <span class="block truncate text-xs text-ink-700">{{ x.description }}</span>
                                        <!-- Sob o nome, o que as colunas escondidas mostrariam: situação (celular), último teste e revisão. -->
                                        <span class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-ink-700 xl:hidden">
                                            <UiBadge :tone="x.s.tone" class="sm:hidden">{{ x.s.label }}</UiBadge>
                                            <span class="md:hidden">{{ testedLabel(x.i) }}</span>
                                            <span v-if="reviewOf(x.type)"><span class="md:hidden">· </span>revisão: {{ reviewOf(x.type)!.status_label.toLowerCase() }}</span>
                                        </span>
                                    </span>
                                </button>
                            </td>
                            <td class="hidden sm:table-cell"><UiBadge :tone="x.s.tone" class="whitespace-nowrap">{{ x.s.label }}</UiBadge></td>
                            <td class="hidden whitespace-nowrap text-ink-700 xl:table-cell">{{ source(x.i) }}</td>
                            <td class="hidden whitespace-nowrap text-ink-700 md:table-cell" v-tooltip="formatDate(x.i.last_tested_at)">{{ x.i.last_tested_at ? relativeTime(x.i.last_tested_at) : 'nunca' }}</td>
                            <td v-if="reviews" class="hidden xl:table-cell">
                                <button v-if="reviewOf(x.type)" type="button" class="flex flex-col items-start gap-1 text-left" :aria-label="`Ver revisão de ${x.name}`" @click="openReview(x.type)">
                                    <UiBadge :tone="REVIEW_TONE[reviewOf(x.type)!.status] ?? 'neutral'">{{ reviewOf(x.type)!.status_label }}</UiBadge>
                                    <span v-if="reviewOf(x.type)!.last_review_at" class="text-xs text-ink-700">{{ reviewOf(x.type)!.last_review_at }}</span>
                                </button>
                                <span v-else class="text-xs text-ink-500">{{ canReview(x.type) ? 'nunca' : '—' }}</span>
                            </td>
                            <td><UiDropdown :items="rowMenu(x.type)"><button type="button" class="rounded-sm p-2 hover:bg-ink-050" :aria-label="`Ações para ${x.name}`"><MoreVertical :size="24" /></button></UiDropdown></td>
                        </tr>
                    </tbody>
                </table>
            </UiDataTable>
            <p class="mt-3 text-xs text-ink-700">Credenciais ficam cifradas no banco e aparecem mascaradas. Quando ativas no painel, têm prioridade sobre o <code>.env</code>.</p>
            <OAuthClients :clients="oauthClients" />
        </template>

        <!-- Página de uma integração -->
        <template v-else>
            <UiButton variant="ghost" size="sm" class="mb-4 -ml-3" @click="tab = 'overview'"><ArrowLeft :size="18" />Todas as integrações</UiButton>

            <section class="mb-6 rounded-lg border border-ink-100 bg-white">
                <div class="flex items-start gap-4 p-4 sm:p-5">
                    <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-full bg-accent-100 text-accent-600"><component :is="current.icon" :size="24" /></span>
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                            <h2 class="text-xl font-semibold break-words">{{ current.title }}</h2>
                            <UiBadge :tone="current.s.tone">{{ current.s.label }}</UiBadge>
                        </div>
                        <p class="mt-1 text-sm text-ink-700">{{ current.description }}</p>
                    </div>
                </div>
                <div class="flex flex-wrap items-center justify-between gap-x-6 gap-y-3 border-t border-ink-100 px-4 py-3 sm:px-5">
                    <UiSwitch :model-value="forms[current.type].active" label="Ativa no painel" :description="activeHelp" @update:model-value="toggle(current.type)" />
                    <div v-if="canReview(current.type)" class="flex flex-wrap items-center gap-x-3 gap-y-2">
                        <button v-if="reviewOf(current.type)" type="button" class="inline-flex items-center gap-2 text-xs text-ink-700 hover:text-ink-900" :aria-label="`Ver revisão de ${current.name}`" @click="openReview(current.type)">
                            <UiSpinner v-if="reviewOf(current.type)!.status === 'running'" size="sm" label="Revisão em andamento" />
                            <UiBadge :tone="REVIEW_TONE[reviewOf(current.type)!.status] ?? 'neutral'">{{ reviewOf(current.type)!.status_label }}</UiBadge>
                            <span v-if="reviewOf(current.type)!.last_review_at" class="underline-offset-2 hover:underline">{{ reviewOf(current.type)!.last_review_at }}</span>
                        </button>
                        <UiTooltip v-if="blockedReason(current.type)" :text="blockedReason(current.type)!">
                            <UiButton size="sm" disabled><Sparkles :size="18" />Revisar integração</UiButton>
                        </UiTooltip>
                        <UiButton v-else size="sm" @click="confirming = current.type"><Sparkles :size="18" />Revisar integração</UiButton>
                    </div>
                </div>
            </section>

            <UiAlert v-if="canReview(current.type) && reviews?.blockers.length" tone="warning" title="Revisão da integração indisponível" class="mb-6">
                <ul class="list-disc space-y-1 pl-4">
                    <li v-for="b in reviews.blockers" :key="b">{{ b }}</li>
                </ul>
            </UiAlert>

            <!-- Duas colunas só do xl: no lg, com o menu lateral aberto, o formulário ficaria espremido. -->
            <div class="grid grid-cols-1 items-start gap-6 xl:grid-cols-3">
                <UiCard :title="formTitle" class="xl:col-span-2">
                    <form id="integration-form" class="space-y-4" @submit.prevent="save(current.type)">
                        <template v-if="current.type === 'asaas'">
                            <UiInput v-model="forms.asaas.credentials.api_key" label="API key" autocomplete="off" />
                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <UiSelect v-model="forms.asaas.credentials.environment" label="Ambiente" :options="[{ value: 'sandbox', label: 'Sandbox' }, { value: 'production', label: 'Produção' }]" :error="credError('environment')" />
                                <UiInput v-model="forms.asaas.credentials.overdue_days" type="number" min="0" max="120" label="Suspender após (dias vencidos)" help="0 desliga a suspensão automática." :error="credError('overdue_days')" />
                            </div>
                            <UiInput v-model="forms.asaas.credentials.webhook_token" label="Token do webhook" help="Configure o mesmo token no painel do Asaas." autocomplete="off" />
                        </template>
                        <template v-else-if="current.type === 's3'">
                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2"><UiInput v-model="forms.s3.credentials.key" label="Access key" autocomplete="off" /><UiInput v-model="forms.s3.credentials.secret" label="Secret" autocomplete="off" /></div>
                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2"><UiInput v-model="forms.s3.credentials.region" label="Região" placeholder="us-east-1" :error="credError('region')" /><UiInput v-model="forms.s3.credentials.bucket" label="Bucket" :error="credError('bucket')" /></div>
                            <UiInput v-model="forms.s3.credentials.endpoint" label="Endpoint (opcional)" placeholder="Para MinIO, R2, Wasabi etc." :error="credError('endpoint')" />
                        </template>
                        <template v-else-if="current.type === 'mail'">
                            <UiSelect v-model="forms.mail.credentials.driver" label="Envio por" class="sm:max-w-xs" :options="[{ value: 'smtp', label: 'SMTP' }, { value: 'ses', label: 'Amazon SES' }]" :error="credError('driver')" />
                            <template v-if="(forms.mail.credentials.driver ?? 'smtp') === 'smtp'">
                                <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                                    <div class="sm:col-span-2"><UiInput v-model="forms.mail.credentials.host" label="Servidor" /></div>
                                    <UiInput v-model="forms.mail.credentials.port" label="Porta" placeholder="587" :error="credError('port')" />
                                </div>
                                <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                                    <UiInput v-model="forms.mail.credentials.username" label="Usuário" />
                                    <UiInput v-model="forms.mail.credentials.password" label="Senha" autocomplete="off" />
                                    <UiSelect v-model="forms.mail.credentials.encryption" label="Segurança" :options="[{ value: 'tls', label: 'TLS' }, { value: 'ssl', label: 'SSL' }, { value: 'none', label: 'Nenhuma' }]" :error="credError('encryption')" />
                                </div>
                            </template>
                            <div v-else class="grid grid-cols-1 gap-3 sm:grid-cols-3"><UiInput v-model="forms.mail.credentials.key" label="Key" autocomplete="off" /><UiInput v-model="forms.mail.credentials.secret" label="Secret" autocomplete="off" /><UiInput v-model="forms.mail.credentials.region" label="Região" placeholder="us-east-1" /></div>
                            <div class="grid grid-cols-1 gap-3 border-t border-ink-100 pt-4 sm:grid-cols-2"><UiInput v-model="forms.mail.credentials.from_address" label="Remetente (e-mail)" type="email" :error="credError('from_address')" /><UiInput v-model="forms.mail.credentials.from_name" label="Remetente (nome)" :error="credError('from_name')" /></div>
                            <p class="text-xs text-ink-700">O remetente definido em Configurações gerais › E-mails, quando preenchido, tem prioridade sobre este.</p>
                        </template>
                        <template v-else-if="current.type === 'github'">
                            <UiInput v-model="forms.github.credentials.token" label="Token de acesso" placeholder="github_pat_..." autocomplete="off" help="Token fine-grained com permissão Contents: Read and write no repositório. Só é enviado para o github.com (origin por HTTPS)." />
                            <dl class="grid grid-cols-1 gap-3 rounded-sm border border-ink-100 bg-surface-muted p-3 text-sm sm:grid-cols-2">
                                <div><dt class="text-xs text-ink-700">Repositório (origin)</dt><dd class="text-xs font-medium break-all tabular-nums">{{ gitRemote?.url ?? 'sem remote origin' }}</dd></div>
                                <div><dt class="text-xs text-ink-700">Branch atual</dt><dd class="text-xs font-medium tabular-nums">{{ gitRemote?.branch ?? '—' }}</dd></div>
                            </dl>
                        </template>
                        <template v-else-if="current.type === 'whatsapp'">
                            <p class="text-sm text-ink-700">Um único WhatsApp da plataforma, usado por todas as contas (ninguém conecta o próprio). Use um token permanente de usuário do sistema do Gerenciador de Negócios da Meta.</p>
                            <UiInput v-model="forms.whatsapp.credentials.token" label="Token de acesso (usuário do sistema)" placeholder="EAAG..." autocomplete="off" help="Permissões: whatsapp_business_management e whatsapp_business_messaging (e business_management)." :error="credError('token')" />
                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <UiInput v-model="forms.whatsapp.credentials.waba_id" label="ID da conta WhatsApp Business" inputmode="numeric" autocomplete="off" :error="credError('waba_id')" />
                                <UiInput v-model="forms.whatsapp.credentials.phone_number_id" label="ID do número que envia" inputmode="numeric" autocomplete="off" help="Depois do teste, troque o número em Superadmin › WhatsApp." :error="credError('phone_number_id')" />
                            </div>
                            <div class="grid grid-cols-1 gap-3 border-t border-ink-100 pt-4 sm:grid-cols-2">
                                <UiInput v-model="forms.whatsapp.credentials.app_id" label="ID do app (Meta for Developers)" inputmode="numeric" autocomplete="off" :error="credError('app_id')" />
                                <UiInput v-model="forms.whatsapp.credentials.app_secret" label="Segredo do app" autocomplete="off" help="Confere a assinatura dos webhooks (X-Hub-Signature-256)." :error="credError('app_secret')" />
                            </div>
                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <UiInput v-model="forms.whatsapp.credentials.verify_token" label="Token de verificação do webhook" autocomplete="off" help="Vazio: gerado ao salvar." :error="credError('verify_token')" />
                                <UiInput v-model="forms.whatsapp.credentials.api_version" label="Versão da Graph API" placeholder="v27.0" :error="credError('api_version')" />
                            </div>
                        </template>
                        <template v-else-if="current.type === 'sms' || current.type === 'smsmais'">
                            <SmsProviderFields :credentials="forms[current.type].credentials" :type="current.type" :apis="smsApis" :errors="credErrors" @update:credentials="setSmsCredentials" />
                        </template>
                        <template v-else-if="current.type === 'anthropic'">
                            <UiField label="Conexão usada">
                                <UiRadio v-model="forms.anthropic.credentials.mode" name="anthropic-mode" :options="anthropicModes" />
                            </UiField>
                            <div class="rounded-sm border border-ink-100 p-3" :class="{ 'bg-surface-muted': anthropicMode !== 'api' }">
                                <UiInput
                                    v-model="forms.anthropic.credentials.api_key"
                                    label="API key"
                                    placeholder="sk-ant-..."
                                    autocomplete="off"
                                    help="Crie a chave em console.anthropic.com › API keys. Cobrança por uso, na conta da API. O assistente do Chat do WhatsApp usa sempre a API key."
                                />
                            </div>
                            <div class="space-y-3 rounded-sm border border-ink-100 p-3" :class="{ 'bg-surface-muted': anthropicMode !== 'subscription' }">
                                <p class="text-sm font-medium">Assinatura Claude (Pro ou Max)</p>
                                <ol class="list-decimal space-y-1 pl-4 text-xs text-ink-700">
                                    <li>No seu computador (ou no servidor), com o Claude Code instalado, rode <code>claude setup-token</code>.</li>
                                    <li>O navegador abre o login da sua conta Claude; autorize o acesso.</li>
                                    <li>Copie o token exibido no terminal (começa com <code>sk-ant-oat</code>) e cole abaixo.</li>
                                </ol>
                                <UiInput v-model="forms.anthropic.credentials.oauth_token" label="Token da assinatura" placeholder="sk-ant-oat..." autocomplete="off" help="As chamadas rodam pelo Claude Code instalado no servidor e usam os limites da sua assinatura." />
                            </div>
                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <UiSelect v-model="forms.anthropic.credentials.model" label="Modelo" :options="anthropicModels" placeholder="Claude Opus 5.5 (recomendado)" />
                                <UiSelect v-model="forms.anthropic.credentials.effort" label="Esforço (effort)" :options="anthropicEfforts" placeholder="Médio (recomendado)" />
                            </div>
                            <p class="text-xs text-ink-700">Usados para gerar as Notas da revisão, as Alterações realizadas e os commits da troca de versão, e na revisão de módulos (que usa no mínimo o esforço alto). Mais esforço = textos mais cuidadosos, porém mais lentos e caros.</p>
                        </template>
                        <template v-else-if="current.type === 'freetsa'">
                            <p class="text-sm text-ink-700">Depois que o PDF final de um envelope é gravado, o ODSign envia à FreeTSA uma requisição RFC 3161 só com o SHA-256 dos bytes do arquivo (nunca o documento), confere a resposta (situação, algoritmo, resumo, nonce, assinatura e cadeia da FreeTSA) e guarda o .tsr. Não há credenciais: basta ativar.</p>
                            <dl class="grid grid-cols-1 gap-3 rounded-sm border border-ink-100 bg-surface-muted p-3 text-sm sm:grid-cols-2">
                                <div><dt class="text-xs text-ink-700">Endereço</dt><dd class="text-xs font-medium break-all tabular-nums">{{ freetsa.url }}</dd></div>
                                <div><dt class="text-xs text-ink-700">Limite</dt><dd>1 requisição a cada {{ freetsa.min_interval_ms / 1000 }} s por IP de saída (fila), até {{ freetsa.tries }} tentativas com espera crescente</dd></div>
                                <div class="sm:col-span-2"><dt class="text-xs text-ink-700">Raiz da FreeTSA (SHA-256)</dt><dd class="text-xs font-medium break-all tabular-nums">{{ freetsa.ca_fingerprint ?? 'ausente' }}</dd></div>
                                <div class="sm:col-span-2"><dt class="text-xs text-ink-700">Certificado da TSA (SHA-256)</dt><dd class="text-xs font-medium break-all tabular-nums">{{ freetsa.tsa_fingerprint ?? 'ausente' }}</dd></div>
                            </dl>
                            <p class="text-xs text-ink-700">Carimbo independente da ICP-Brasil. Se a FreeTSA estiver fora do ar, o envelope conclui normalmente e o carimbo fica pendente até a emissão (com a hora real informada pela FreeTSA).</p>
                        </template>
                        <template v-else-if="current.type === 'icp_seal'">
                            <div class="max-w-sm">
                                <UiInput v-model="forms.icp_seal.credentials.operator_cnpj" label="CNPJ da operadora" placeholder="00.000.000/0000-00" inputmode="numeric" :error="credError('operator_cnpj')" help="O certificado de selo precisa ser deste CNPJ." />
                            </div>
                            <p class="text-xs text-ink-700">Com o selo ativo, o certificado assina o documento assinado (documento + trilha, na conclusão) e o comprovante de conclusão: {{ seal.policy }}. O certificado e a senha ficam no cofre do selo (abaixo), nunca nesta tela.</p>
                            <UiSwitch
                                :model-value="icpBrand"
                                label="Mostrar a marca ICP-Brasil nos PDFs assinados com o certificado"
                                description="A logo oficial aparece no bloco de validade da trilha, só quando a assinatura foi aplicada. O uso da marca exige autorização expressa do ITI (Resolução CG ICP-Brasil nº 82/2010, art. 4º, § 2º): ligue só com essa autorização."
                                @update:model-value="(v) => (forms.icp_seal.credentials.icp_brand = (v ? true : false) as never)"
                            />
                        </template>
                        <template v-else-if="current.type === 'google'">
                            <UiInput id="google-client-id" v-model="forms.google.credentials.client_id" label="Client ID" placeholder="000000000000-abc.apps.googleusercontent.com" autocomplete="off" :error="credError('client_id')" />
                            <UiInput id="google-client-secret" v-model="forms.google.credentials.client_secret" label="Client secret" placeholder="GOCSPX-..." autocomplete="off" :error="credError('client_secret')" />
                            <div class="space-y-2 rounded-sm border border-ink-100 bg-surface-muted p-3">
                                <UiCopyField :value="google.redirect_uri" what="Endereço de retorno" label="URI de redirecionamento autorizado (cliente OAuth do tipo Aplicativo da Web)" />
                                <p class="text-xs text-ink-700">Domínio autorizado na marca (Branding): <b class="font-medium">{{ google.domain }}</b>, confirmado no Search Console.</p>
                            </div>
                            <p class="text-xs text-ink-700">Escopos só openid, email e profile (não sensíveis). Para o nome e o logotipo aparecerem na tela do Google, faça a verificação da marca. Com a integração ligada, o botão Continuar com o Google aparece no login e no cadastro.</p>
                        </template>
                        <template v-else>
                            <p class="text-sm text-ink-700">Os webhooks de cada conta são cadastrados pelo cliente em Configurações › API, na aba Webhooks. Aqui fica apenas o tempo limite global.</p>
                            <div class="max-w-xs">
                                <UiInput v-model="forms.webhooks.credentials.timeout" type="number" min="1" max="60" label="Tempo limite (s)" help="De 1 a 60 segundos." :error="credError('timeout')" />
                            </div>
                        </template>
                        <p v-if="hasSecrets" class="text-xs text-ink-700">Segredos aparecem mascarados; para mantê-los, deixe o valor como está. Ficam cifrados no banco.</p>
                    </form>
                    <template v-if="current.type !== 'freetsa'" #footer>
                        <UiButton variant="primary" type="submit" form="integration-form" :loading="saving">Salvar</UiButton>
                    </template>
                </UiCard>

                <div class="space-y-6">
                    <UiCard title="Saúde da conexão">
                        <div class="flex items-start gap-3">
                            <component :is="current.s.icon" :size="20" filled class="shrink-0" :class="{ success: 'text-success-600', danger: 'text-danger-600', warning: 'text-warning-600', neutral: 'text-ink-500' }[current.s.tone]" />
                            <div class="min-w-0">
                                <p class="text-sm font-medium">{{ current.s.label }}</p>
                                <p class="text-sm break-words text-ink-700">{{ current.s.detail }}</p>
                                <p v-if="current.i.last_tested_at" class="mt-1 text-xs text-ink-500">{{ formatDate(current.i.last_tested_at) }}</p>
                            </div>
                        </div>
                        <div class="mt-4 space-y-3 border-t border-ink-100 pt-4">
                            <UiInput v-if="current.type === 'mail'" v-model="testTo" label="Enviar teste para" type="email" placeholder="seu e-mail (padrão)" size="sm" :error="testToError" />
                            <template v-if="current.type === 'webhooks'">
                                <UiInput v-model="testUrl" label="URL para teste" type="url" size="sm" :help="testUrl === webhookTestUrl ? 'Receptor de teste do ODSign: confere a assinatura e responde 200.' : 'Envia um evento test.ping para esta URL.'" />
                                <button v-if="testUrl !== webhookTestUrl" type="button" class="text-xs text-accent-600 hover:underline" @click="testUrl = webhookTestUrl">Usar o receptor de teste do ODSign</button>
                            </template>
                            <p v-if="current.type === 'freetsa' && freetsa.test_pending" class="flex items-center gap-2 text-sm text-ink-700"><UiSpinner size="sm" label="Teste em andamento" />Teste na fila (limite de 1 requisição por segundo)…</p>
                            <p v-else-if="current.type === 'freetsa' && current.i.last_test_ok && freetsa.test_result" class="text-xs text-ink-700">{{ freetsa.test_result }}</p>
                            <UiButton variant="secondary" class="w-full" :loading="testing || (current.type === 'freetsa' && freetsa.test_pending)" @click="test(current.type)">{{ current.type === 'icp_seal' ? 'Testar selo' : current.type === 'freetsa' ? 'Testar carimbo' : 'Testar conexão' }}</UiButton>
                            <p v-if="current.type === 'icp_seal'" class="text-xs text-ink-700">Sela um PDF de exemplo com o certificado ativo e verifica o resultado (cadeia e LCR conferidas agora).</p>
                        </div>
                    </UiCard>

                    <template v-if="current.type === 'whatsapp'">
                        <UiCard title="Webhook do WhatsApp">
                            <p class="mb-3 text-sm text-ink-700">No app da Meta (WhatsApp › Configuração), use esta URL de retorno e o token de verificação salvo ao lado, ou configure automaticamente em Superadmin › WhatsApp.</p>
                            <UiCopyField :value="whatsappWebhookUrl" what="Endereço" compact />
                        </UiCard>
                        <UiCard title="Modelos, ações e números">
                            <p class="text-sm text-ink-700">Crie e acompanhe os modelos de mensagem, escolha o modelo de cada ação e veja os números conectados e o histórico de envios.</p>
                            <UiButton class="mt-3 w-full" variant="secondary" :href="route('superadmin.whatsapp.index')">Abrir WhatsApp<ArrowRight :size="20" /></UiButton>
                        </UiCard>
                    </template>
                    <template v-if="current.type === 'sms' || current.type === 'smsmais'">
                        <UiCard :title="current.type === 'sms' ? 'Webhook da Comtele' : 'Webhook da SMS Mais'">
                            <template v-if="smsHook">
                                <p v-if="current.type === 'sms'" class="mb-3 text-sm text-ink-700">No portal da Comtele, cadastre esta URL como webhook de status e de respostas. O token secreto vai na própria URL (a Comtele não assina os avisos): não a compartilhe.</p>
                                <p v-else class="mb-3 text-sm text-ink-700">No painel da SMS Mais, em API &amp; Integrações, cadastre esta URL no webhook de entrega (deixe o token de lá vazio ou use o mesmo do fim da URL). O token secreto vai na própria URL: não a compartilhe.</p>
                                <UiCopyField :value="smsHook" what="Endereço" compact />
                            </template>
                            <p v-else class="text-sm text-ink-700">Salve a integração para gerar a URL do webhook.</p>
                        </UiCard>
                        <UiCard title="Ordem de envio, mensagens e histórico">
                            <p class="text-sm text-ink-700">Defina o provedor principal e a reserva, {{ current.type === 'sms' ? 'escolha a rota de envio da Comtele, ' : '' }}revise o texto de cada mensagem e acompanhe as entregas.</p>
                            <UiButton class="mt-3 w-full" variant="secondary" :href="route('superadmin.sms.index')">Abrir SMS<ArrowRight :size="20" /></UiButton>
                        </UiCard>
                    </template>
                    <UiCard v-if="current.type === 'asaas'" title="Webhook do Asaas">
                        <p class="mb-3 text-sm text-ink-700">Cole esta URL no painel do Asaas, com o mesmo token configurado ao lado.</p>
                        <UiCopyField :value="webhookUrl" what="Endereço" compact />
                    </UiCard>

                    <UiCard v-if="current.type === 'freetsa' || current.type === 'icp_seal'" title="Como funciona">
                        <ul class="list-disc space-y-1.5 pl-4 text-sm text-ink-700">
                            <li>Global para todas as contas; vale para envelopes concluídos a partir da ativação (os anteriores não mudam).</li>
                            <li>Carimbo e selo são independentes: um pode sair com o outro pendente, e cada falha mostra o próprio motivo na página do envelope, com Reprocessar.</li>
                            <li v-if="current.type === 'icp_seal'">Trocar ou remover o certificado só afeta selagens novas.</li>
                            <li v-else>Os arquivos (.tsr, contrato e comprovante) ficam no pacote ZIP do envelope, com o comando de verificação.</li>
                        </ul>
                    </UiCard>
                </div>
            </div>
            <SealCertificatePanel v-if="current.type === 'icp_seal'" :seal="seal" class="mt-6" />
        </template>

        <UiModal v-model:open="confirmOpen" :title="`Revisar integração · ${confirming ? nameOf(confirming) : ''}`">
            <div class="space-y-3 text-sm">
                <p>A IA (Claude, pela conexão escolhida em Integrações › Anthropic: API key ou assinatura) vai revisar esta integração direto no código local, na branch main: o cliente do serviço externo, os métodos e todos os pontos do sistema que a usam. Procura problemas, corrige o que encontrar, roda testes, lint, tipos e build, e registra a integridade na documentação (docs/integracoes).</p>
                <p>O serviço externo não é chamado: os testes usam simulações. Nada é commitado, enviado ao GitHub nem publicado: as alterações ficam no código local para você revisar. A revisão pode levar de minutos a mais de uma hora e consome créditos da API ou os limites de uso da assinatura.</p>
                <p v-if="confirming && reviewType(confirming) !== confirming">{{ nameOf(confirming) }} é revisada junto com {{ nameOf(reviewType(confirming)) }}: a mesma revisão cobre os dois provedores e a reserva automática entre eles.</p>
                <p class="text-ink-700">Só uma revisão roda por vez (módulos e integrações). Depois de concluir, a integração só pode ser revisada de novo após 1 hora.</p>
            </div>
            <template #footer>
                <UiButton variant="ghost" @click="confirming = null">Cancelar</UiButton>
                <UiButton variant="primary" :loading="starting" @click="startReview">Iniciar revisão</UiButton>
            </template>
        </UiModal>
        <ModuleReviewDrawer v-model:open="drawerOpen" :review-id="drawer?.id ?? null" :module-name="drawer?.name ?? ''" noun="a integração" @finished="router.reload({ only: ['reviews'] })" />
    </SuperadminLayout>
</template>
