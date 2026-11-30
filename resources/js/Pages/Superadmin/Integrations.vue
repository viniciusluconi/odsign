<script setup lang="ts">
import CodexConnection from '@/Components/Superadmin/CodexConnection.vue';
import UiDataTable from '@/Components/ui/UiDataTable.vue';
import { computed, onBeforeUnmount, reactive, ref, watch, type Component } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import { BarChart3, CircleAlert, CircleCheck, Clock, CreditCard, GitBranch, HardDrive, LogIn, Mail, Megaphone, MessageCircle, MessageSquareText, MessagesSquare, Sparkles, Stamp, Webhook } from '@/icons';
import SuperadminLayout from '@/Layouts/SuperadminLayout.vue';
import StatCard from '@/Components/StatCard.vue';
import StatGrid from '@/Components/Superadmin/StatGrid.vue';
import TableGroupRow from '@/Components/Superadmin/TableGroupRow.vue';
import ConfirmDialog from '@/Components/Superadmin/ConfirmDialog.vue';
import DetailHeader from '@/Components/Superadmin/DetailHeader.vue';
import OAuthClients, { type OAuthClientRow } from '@/Components/Superadmin/OAuthClients.vue';
import { useConfirm } from '@/Components/Superadmin/useConfirm';
import SealCertificatePanel, { type SealInfo } from '@/Components/Superadmin/Proofs/SealCertificatePanel.vue';
import { useTabUrl } from '@/Components/Superadmin/useTabUrl';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import UiDetail from '@/Components/ui/UiDetail.vue';
import UiCopyField from '@/Components/ui/UiCopyField.vue';
import UiIconAvatar from '@/Components/ui/UiIconAvatar.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiRadio from '@/Components/ui/UiRadio.vue';
import UiRowMenu from '@/Components/ui/UiRowMenu.vue';
import UiSelect from '@/Components/ui/UiSelect.vue';
import UiSpinner from '@/Components/ui/UiSpinner.vue';
import UiSwitch from '@/Components/ui/UiSwitch.vue';
import UiTextarea from '@/Components/ui/UiTextarea.vue';
import { formatDate, formatDateTime, relativeTime } from '@/lib/format';
import IntegrationHealth, { integrationSituation, type IntegrationState } from '@/Components/Superadmin/IntegrationHealth.vue';

interface I { type: string; active: boolean; credentials: Record<string, string | null>; last_tested_at: string | null; last_test_ok: boolean | null; last_error: string | null }
interface FreeTsaInfo { url: string; ca_fingerprint: string | null; tsa_fingerprint: string | null; test_pending: boolean; test_result: string | null; tries: number; min_interval_ms: number }
const props = defineProps<{ integrations: Record<string, I>; openai: { callback: string; connected: boolean; selected: boolean }; webhookUrl: string; conversionFeeds: { user: string; google: string; microsoft: string; counts: Record<string, Record<string, number>> }; webhookTestUrl: string; envFallback: Record<string, boolean>; anthropicModels: { value: string; label: string }[]; anthropicEfforts: { value: string; label: string }[]; anthropicModes: { value: string; label: string; description?: string }[]; gitRemote: { url: string | null; branch: string } | null; tab: string; freetsa: FreeTsaInfo; seal: SealInfo; google: { redirect_uri: string; origin: string; domain: string }; apple: { bundle_id: string; team_id: string | null }; oauthClients: OAuthClientRow[] }>();

/** Grupos da visão geral, na ordem em que aparecem. */
const GROUPS = [
    { key: 'messages', label: 'Mensagens' },
    { key: 'platform', label: 'Cobrança, arquivos e login' },
    { key: 'proofs', label: 'Provas do envelope' },
    { key: 'dev', label: 'API, código e IA' },
    { key: 'ads', label: 'Anúncios e conversões' },
] as const;
type GroupKey = (typeof GROUPS)[number]['key'];

/**
 * Catálogo exibido: grupo, nome, descrição e ícone de cada integração (na ordem dos grupos). Com `page`, a integração tem
 * a página no próprio canal (WhatsApp e SMS, aba Conexão, com credenciais, teste e webhook): aqui ficam só a situação, o
 * teste e o liga/desliga, e Configurar leva para lá. A revisão pela IA de cada integração fica em Revisões de IA.
 */
const CATALOG: { type: string; group: GroupKey; name: string; title: string; description: string; icon: Component; page?: string }[] = [
    { type: 'mail', group: 'messages', name: 'E-mail', title: 'E-mail (SMTP ou SES)', description: 'Convites de assinatura, lembretes, redefinição de senha e notificações.', icon: Mail },
    { type: 'whatsapp', group: 'messages', name: 'WhatsApp', title: 'WhatsApp (Cloud API da Meta)', description: 'WhatsApp da plataforma: códigos, convites com link pessoal e lembretes. Credenciais em WhatsApp › Conexão.', icon: MessageCircle, page: 'superadmin.whatsapp.index' },
    { type: 'smsmais', group: 'messages', name: 'SMS Mais', title: 'SMS Mais (SMS)', description: 'Provedor principal do SMS da plataforma: códigos, convites, avisos e lembretes de cobrança. Credenciais em SMS › Conexão.', icon: MessageSquareText, page: 'superadmin.sms.index' },
    { type: 'sms', group: 'messages', name: 'Comtele', title: 'Comtele (SMS)', description: 'Reserva automática do SMS da plataforma quando o principal recusa ou está fora do ar. Credenciais em SMS › Conexão.', icon: MessagesSquare, page: 'superadmin.sms.index' },
    { type: 'asaas', group: 'platform', name: 'Asaas', title: 'Asaas (cobranças)', description: 'Assinaturas, cobranças avulsas, boleto/PIX e suspensão automática por inadimplência.', icon: CreditCard },
    { type: 's3', group: 'platform', name: 'Armazenamento S3', title: 'Armazenamento S3 / compatível', description: 'Documentos e PDFs assinados em AWS S3, MinIO, Cloudflare R2, Wasabi e similares.', icon: HardDrive },
    { type: 'google', group: 'platform', name: 'Google', title: 'Google (Continuar com o Google)', description: 'Entrar e criar conta com a conta Google, pelo OAuth com PKCE: só nome e e-mail, nenhum token guardado.', icon: LogIn },
    { type: 'apple', group: 'platform', name: 'Apple', title: 'Apple (Iniciar sessão com a Apple)', description: 'Entrar e criar conta com a Apple ID no app do iPhone: só nome e e-mail; o acesso é revogado na Apple quando a conta é excluída.', icon: LogIn },
    { type: 'freetsa', group: 'proofs', name: 'FreeTSA', title: 'Carimbo do tempo — FreeTSA (RFC 3161)', description: 'Carimbo do tempo independente sobre o PDF final de cada envelope concluído (só o SHA-256 sai do servidor).', icon: Clock },
    { type: 'icp_seal', group: 'proofs', name: 'Selo ICP-Brasil', title: 'Selo eletrônico ICP-Brasil do ODSign', description: 'Assinatura digital da empresa operadora (certificado SE-S ou e-CNPJ A1) sobre o documento assinado e o comprovante de conclusão, em PAdES.', icon: Stamp },
    { type: 'webhooks', group: 'dev', name: 'Webhooks', title: 'Webhooks de saída', description: 'Tempo limite global das chamadas enviadas aos sistemas dos clientes.', icon: Webhook },
    { type: 'github', group: 'dev', name: 'GitHub', title: 'GitHub (código-fonte)', description: 'Push do código pelo painel antes da troca de versão, com sincronização do remoto.', icon: GitBranch },
    { type: 'google_ads', group: 'ads', name: 'Google Ads', title: 'Google Ads (conversões offline)', description: 'Cadastros, ativações e pagamentos de quem clicou num anúncio (gclid), pelo arquivo de importação programada. Desligado até a Política de privacidade 2.11.', icon: BarChart3 },
    { type: 'meta_ads', group: 'ads', name: 'Meta', title: 'Meta (Conversions API)', description: 'Os mesmos marcos para o conjunto de dados do ODSign, pelo servidor, sem pixel: e-mail e celular só em SHA-256. Desligado até a Política de privacidade 2.11.', icon: Megaphone },
    { type: 'microsoft_ads', group: 'ads', name: 'Microsoft Ads', title: 'Microsoft Ads (conversões offline)', description: 'Os marcos de quem clicou num anúncio da Microsoft (msclkid), pelo arquivo de importação. Desligado até a Política de privacidade 2.11.', icon: BarChart3 },
    { type: 'openai', group: 'dev', name: 'OpenAI', title: 'OpenAI e ChatGPT', description: 'API da plataforma e assinatura pessoal do superadmin para notas de versão e operações de Git.', icon: Sparkles },
    { type: 'anthropic', group: 'dev', name: 'Anthropic', title: 'Anthropic (Claude)', description: 'IA no Superadmin (textos e commits da troca de versão, Revisões de IA), pela API key ou pela sua assinatura Claude; o assistente do Chat do WhatsApp usa só a API key.', icon: Sparkles },
];

/** Valores iniciais de campos com padrão (SMS: Painel Novo da Comtele). */
const withDefaults = (k: string, credentials: Record<string, string | null>) =>
    k === 'openai' ? { ...credentials, mode: 'api', model: credentials.model || 'gpt-6.2-sol', effort: credentials.effort || 'medium' } : k === 'sms' && !credentials.api ? { ...credentials, api: 'v4' } : k === 'meta_ads' && credentials.only_meta === null ? { ...credentials, only_meta: true as never } : { ...credentials };
/** Marcos que podem ir às plataformas de anúncio, com o nome sugerido da conversão (igual ao criado lá). */
const AD_EVENTS = [
    { key: 'cadastro', label: 'Cadastro', placeholder: 'ODSign - Cadastro' },
    { key: 'ativacao', label: '1º envio a outra pessoa', placeholder: 'ODSign - Ativação' },
    { key: 'teste_iniciado', label: 'Teste grátis iniciado', placeholder: 'ODSign - Teste' },
    { key: 'checkout_iniciado', label: 'Contratação iniciada', placeholder: 'ODSign - Pedido' },
    { key: 'pagamento_1', label: '1º pagamento (com o valor)', placeholder: 'ODSign - Pagamento' },
    { key: 'renovacao', label: 'Renovação (com o valor)', placeholder: 'ODSign - Renovação' },
];
const onlyMeta = computed(() => ![false, 0, '0', 'false'].includes(forms.meta_ads?.credentials.only_meta as never));
const feedCounts = (d: string) => props.conversionFeeds.counts[d] ?? {};
const forms = reactive<Record<string, { active: boolean; credentials: Record<string, string | null> }>>(Object.fromEntries(Object.entries(props.integrations).map(([k, v]) => [k, { active: v.active, credentials: withDefaults(k, v.credentials) }])));
watch(
    () => props.integrations,
    (list) => Object.entries(list).forEach(([k, v]) => (forms[k] = { active: v.active, credentials: withDefaults(k, v.credentials) })),
);

const googleHomepage = computed(() => `https://${props.google.domain}/`);
const page = usePage();
/** Erro de validação de um campo das credenciais (ex.: ambiente ou dias do Asaas). */
const credError = (f: string) => ((page.props.errors ?? {}) as Record<string, string>)[`credentials.${f}`];
/** Erro do destinatário do e-mail de teste. */
const testToError = computed(() => ((page.props.errors ?? {}) as Record<string, string>).to);

const anthropicMode = computed(() => forms.anthropic?.credentials.mode || 'api');
const icpBrand = computed(() => [true, 1, '1', 'true'].includes(forms.icp_seal?.credentials.icp_brand as never));

// Lista → página da integração: cada troca entra no histórico (Voltar volta à lista). WhatsApp e SMS abrem no próprio canal.
const tab = useTabUrl(props.tab, ['overview', ...CATALOG.filter((c) => !c.page).map((c) => c.type)], 'overview', { push: true });
function configure(t: string) {
    const c = CATALOG.find((x) => x.type === t);
    if (c?.page) router.visit(route(c.page, { tab: 'conexao' }));
    else tab.value = t;
}
// Da lista para a integração (e de volta) a página troca inteira: volta ao topo, como numa página nova.
watch(tab, () => window.scrollTo(0, 0));

const testTo = ref('');
// Pré-preenchida com o receptor de teste do próprio sistema; troque pela URL do cliente para testar outro endpoint.
const testUrl = ref(props.webhookTestUrl);
const saving = ref(false);
const testing = ref(false);
const save = (t: string, done?: () => void) => {
    saving.value = true;
    router.put(route('superadmin.integrations.update', t), forms[t] as Record<string, any>, { preserveScroll: true, preserveState: true, onFinish: () => ((saving.value = false), done?.()) });
};
const test = (t: string) => {
    testing.value = true;
    router.post(route('superadmin.integrations.test', t), { to: testTo.value, url: testUrl.value }, { preserveScroll: true, preserveState: true, onFinish: () => (testing.value = false) });
};
const flip = (t: string, done?: () => void) => {
    forms[t].active = !forms[t].active;
    save(t, done);
};
// Desligar para a integração na hora (cobranças, arquivos, envios...): confirma com o que muda. Ligar não pede.
const { request: confirmRequest, ask } = useConfirm();
function toggle(t: string) {
    if (!forms[t].active) return flip(t);
    ask({
        title: `Desligar ${nameOf(t)} no painel?`,
        body: [offText(t), 'As credenciais continuam salvas; para voltar, ligue de novo.'],
        confirm: 'Desligar',
        danger: true,
        run: (done) => flip(t, done),
    });
}
/** O que deixa de funcionar ao desligar cada integração sem a configuração do .env deste servidor. */
const OFF_IMPACT: Record<string, string> = {
    mail: 'nenhum e-mail da plataforma sai: convites, lembretes, códigos, redefinição de senha e avisos.',
    whatsapp: 'nada mais sai pelo WhatsApp: códigos, convites, lembretes e avisos de todas as contas e as respostas do Atendimento.',
    smsmais: 'os SMS saem só pela Comtele, se ela estiver pronta; sem ela, nenhum SMS da plataforma sai.',
    sms: 'a Comtele deixa de ser a reserva: se a SMS Mais recusar ou sair do ar, os SMS não saem.',
    asaas: 'param as cobranças, os links de pagamento, a contratação online e a suspensão por inadimplência.',
    google_ads: 'o arquivo de conversões do Google Ads passa a pedir autenticação e nada novo entra nele.',
    meta_ads: 'nenhuma conversão nova vai para a Meta; as que estão na fila param.',
    microsoft_ads: 'o arquivo de conversões da Microsoft Ads deixa de ser servido e nada novo entra nele.',
    s3: 'os documentos voltam para o disco deste servidor, e os que já estão no S3 ficam inacessíveis pelo ODSign.',
    google: 'o botão Continuar com o Google some do login e do cadastro; quem entrava por ele usa a senha (ou Esqueci minha senha) ou o código por SMS.',
    apple: 'o botão Iniciar sessão com a Apple some do app do iPhone; quem entrava por ele usa a senha (ou Esqueci minha senha).',
    freetsa: 'os envelopes concluídos a partir de agora saem sem o carimbo do tempo (os já carimbados não mudam).',
    icp_seal: 'os envelopes concluídos a partir de agora saem sem o selo ICP-Brasil da operadora e a trilha diz só "eletronicamente" (os já selados não mudam).',
    webhooks: 'o tempo limite das chamadas aos webhooks dos clientes volta ao padrão do servidor (10 s).',
    github: 'o push do código para o GitHub pelo painel (antes da troca de versão) para de funcionar.',
    openai: 'o sistema volta a usar a integração Anthropic configurada.',
    anthropic: 'param a IA do Superadmin (notas da versão, commits e Revisões de IA) e o assistente do Atendimento, que volta às respostas automáticas.',
};
function offText(t: string): string {
    if (t === 'mail' && props.envFallback.mail) return 'Os e-mails da plataforma (convites, lembretes, códigos e redefinição de senha) passam a sair pela configuração do .env deste servidor. Confira se ela entrega de verdade antes de desligar.';
    if (props.envFallback[t] && !['freetsa', 'icp_seal', 'webhooks'].includes(t)) return 'As credenciais desta tela deixam de valer e o ODSign volta a usar a configuração do .env deste servidor.';
    return `${['freetsa', 'icp_seal', 'webhooks'].includes(t) ? 'Ao desligar,' : 'Sem a configuração no .env deste servidor,'} ${OFF_IMPACT[t] ?? 'ela para de funcionar até você ligar de novo.'}`;
}

/** A integração no formato do IntegrationHealth (a mesma situação da aba Conexão do WhatsApp). */
const stateOf = (i: I): IntegrationState => ({ active: i.active, env: !!props.envFallback[i.type], last_test_ok: i.last_test_ok, last_error: i.last_error, tested_at: i.last_tested_at });
const source = (i: I) => (i.active ? 'Painel (banco)' : props.envFallback[i.type] ? 'Arquivo .env' : '—');
const nameOf = (t: string) => CATALOG.find((c) => c.type === t)?.name ?? t;
/** Último teste em poucas palavras (sob o nome, no celular). */
const testedLabel = (i: I) => (i.last_tested_at ? `testada ${relativeTime(i.last_tested_at)}` : 'nunca testada');

const list = computed(() => CATALOG.map((c) => ({ ...c, i: props.integrations[c.type], s: integrationSituation(stateOf(props.integrations[c.type])) })));
const groups = computed(() => GROUPS.map((g) => ({ ...g, items: list.value.filter((x) => x.group === g.key) })).filter((g) => g.items.length));
/** Colunas da visão geral (o título de cada grupo ocupa todas). */
const columns = 5;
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
    { label: CATALOG.find((c) => c.type === t)?.page ? 'Configurar no canal' : 'Configurar', action: () => configure(t) },
    { label: 'Testar conexão', action: () => test(t) },
    { divider: true, label: '' },
    { label: forms[t].active ? 'Desligar' : 'Ligar', action: () => toggle(t) },
];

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
</script>

<template>
    <Head title="Integrações" />
    <SuperadminLayout title="Integrações" :back="current ? { href: route('superadmin.integrations.index'), label: 'Integrações', action: () => (tab = 'overview') } : undefined">
        <!-- Visão geral: indicadores e todas as integrações, por grupo. Clicar numa abre a página dela. -->
        <template v-if="!current">
            <StatGrid>
                <StatCard label="Integrações ativas" :value="`${kpis.active} de ${list.length}`" :detail="kpis.untested ? `${kpis.untested} ainda sem teste` : kpis.active ? 'todas testadas' : 'nenhuma ligada no painel'" tone="accent" />
                <StatCard label="Com erro" :value="kpis.errors" :detail="kpis.errors === 1 ? 'falhou no último teste' : kpis.errors ? 'falharam no último teste' : 'nenhuma falha no último teste'" :tone="kpis.errors ? 'danger' : 'success'" :icon="kpis.errors ? CircleAlert : CircleCheck" />
                <StatCard label="Usando .env" :value="kpis.env" detail="desligadas no painel, configuradas no servidor" />
                <StatCard label="Último teste" :value="kpis.tested ? relativeTime(kpis.tested) : 'nunca'" :detail="kpis.tested ? formatDateTime(kpis.tested) : 'teste cada integração após configurar'" />
            </StatGrid>

            <UiDataTable class="!mt-0">
                <table class="ods-table">
                    <thead>
                        <tr>
                            <th>Integração</th>
                            <th class="hidden sm:table-cell">Situação</th>
                            <th class="hidden xl:table-cell">Fonte</th>
                            <th class="hidden md:table-cell">Último teste</th>
                            <th class="w-12"><span class="sr-only">Ações</span></th>
                        </tr>
                    </thead>
                    <tbody v-for="(g, gi) in groups" :key="g.key">
                        <TableGroupRow :label="g.label" :colspan="columns" :first="gi === 0" />
                        <tr v-for="x in g.items" :key="x.type">
                            <!-- Célula principal encolhe (w-full max-w-0): com o menu lateral aberto, a área do conteúdo fica mais
                                 estreita no lg do que no md. A fonte sai da própria situação (Ativa/Via .env/Desligada). -->
                            <td class="w-full max-w-0">
                                <button type="button" class="flex w-full items-center gap-3 text-left" @click="configure(x.type)">
                                    <UiIconAvatar :icon="x.icon" tone="accent" />
                                    <span class="min-w-0">
                                        <span class="block font-medium hover:underline">{{ x.name }}</span>
                                        <span class="block truncate text-xs text-ink-700">{{ x.description }}</span>
                                        <!-- Sob o nome, o que as colunas escondidas mostrariam: situação (celular) e último teste. -->
                                        <span class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-ink-700 md:hidden">
                                            <UiBadge :tone="x.s.tone" class="sm:hidden">{{ x.s.label }}</UiBadge>
                                            <span>{{ testedLabel(x.i) }}</span>
                                        </span>
                                    </span>
                                </button>
                            </td>
                            <td class="hidden sm:table-cell"><UiBadge :tone="x.s.tone" class="whitespace-nowrap">{{ x.s.label }}</UiBadge></td>
                            <td class="hidden whitespace-nowrap text-ink-700 xl:table-cell">{{ source(x.i) }}</td>
                            <td class="hidden whitespace-nowrap text-ink-700 md:table-cell" v-tooltip="formatDate(x.i.last_tested_at)">{{ x.i.last_tested_at ? relativeTime(x.i.last_tested_at) : 'nunca' }}</td>
                            <td><UiRowMenu :items="rowMenu(x.type)" :label="`Ações para ${x.name}`" /></td>
                        </tr>
                    </tbody>
                </table>
            </UiDataTable>
            <p class="mt-3 text-xs text-ink-700">Credenciais ficam cifradas no banco e aparecem mascaradas. Quando ativas no painel, têm prioridade sobre o <code>.env</code>.</p>
            <OAuthClients :clients="oauthClients" />
        </template>

        <!-- Página de uma integração -->
        <template v-else>
            <DetailHeader :title="current.title">
                <template #avatar><UiIconAvatar :icon="current.icon" tone="accent" size="lg" /></template>
                <template #badges><UiBadge :tone="current.s.tone">{{ current.s.label }}</UiBadge></template>
                <p class="mt-1 text-sm text-ink-700">{{ current.description }}</p>
                <template #footer>
                    <UiSwitch :model-value="forms[current.type].active" label="Ativa no painel" :description="activeHelp" @update:model-value="toggle(current.type)" />
                </template>
            </DetailHeader>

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
                                <UiDetail stacked label="Repositório (origin)"><span class="text-xs font-medium break-all tabular-nums">{{ gitRemote?.url ?? 'sem remote origin' }}</span></UiDetail>
                                <UiDetail stacked label="Branch atual"><span class="text-xs font-medium tabular-nums">{{ gitRemote?.branch ?? '—' }}</span></UiDetail>
                            </dl>
                        </template>
                        <template v-else-if="current.type === 'openai'">
                            <UiInput v-model="forms.openai.credentials.api_key" type="password" label="Chave da API da plataforma" autocomplete="new-password" :error="credError('api_key')" />

                            <template v-if="integrations.openai.credentials.client_id">
                                <UiInput v-model="forms.openai.credentials.client_id" label="Client ID do parceiro SIWC" />
                                <UiCopyField :value="openai.callback" label="URI de retorno SIWC" what="Endereço" />
                                <UiButton v-if="!openai.connected" type="button" @click="router.post(route('superadmin.integrations.openai.connect'))">Continuar com ChatGPT (SIWC)</UiButton>
                                <UiButton v-if="openai.selected" type="button" @click="router.delete(route('superadmin.integrations.openai.disconnect'))">Desconectar SIWC</UiButton>
                            </template>
                            <UiSelect v-model="forms.openai.credentials.model" label="Modelo" :options="[{ value: 'gpt-6.2-sol', label: 'GPT-6.2 Sol' }, { value: 'gpt-6.2-astra', label: 'GPT-6.2 Astra' }]" />
                            <UiSelect v-model="forms.openai.credentials.effort" label="Esforço" :options="[{ value: 'low', label: 'Baixo' }, { value: 'medium', label: 'Médio' }, { value: 'high', label: 'Alto' }]" />
                        </template>
                        <template v-else-if="current.type === 'anthropic'">
                            <!-- O título do grupo é o nome do radiogroup (o <label> do UiField não tinha campo a que se ligar). -->
                            <div class="ods-field-group">
                                <p id="anthropic-mode-label" class="ods-label">Conexão usada</p>
                                <UiRadio v-model="forms.anthropic.credentials.mode" name="anthropic-mode" :options="anthropicModes" aria-labelledby="anthropic-mode-label" />
                            </div>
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
                            <p class="text-xs text-ink-700">Usados para gerar as Notas da revisão, as Alterações realizadas e os commits da troca de versão, e nas Revisões de IA (que usam no mínimo o esforço alto). Mais esforço = textos mais cuidadosos, porém mais lentos e caros.</p>
                        </template>
                        <template v-else-if="current.type === 'freetsa'">
                            <p class="text-sm text-ink-700">Depois que o PDF final de um envelope é gravado, o ODSign envia à FreeTSA uma requisição RFC 3161 só com o SHA-256 dos bytes do arquivo (nunca o documento), confere a resposta (situação, algoritmo, resumo, nonce, assinatura e cadeia da FreeTSA) e guarda o .tsr. Não há credenciais: basta ativar.</p>
                            <dl class="grid grid-cols-1 gap-3 rounded-sm border border-ink-100 bg-surface-muted p-3 text-sm sm:grid-cols-2">
                                <UiDetail stacked label="Endereço"><span class="text-xs font-medium break-all tabular-nums">{{ freetsa.url }}</span></UiDetail>
                                <UiDetail stacked label="Limite">1 requisição a cada {{ freetsa.min_interval_ms / 1000 }} s por IP de saída (fila), até {{ freetsa.tries }} tentativas com espera crescente</UiDetail>
                                <UiDetail stacked class="sm:col-span-2" label="Raiz da FreeTSA (SHA-256)"><span class="text-xs font-medium break-all tabular-nums">{{ freetsa.ca_fingerprint ?? 'ausente' }}</span></UiDetail>
                                <UiDetail stacked class="sm:col-span-2" label="Certificado da TSA (SHA-256)"><span class="text-xs font-medium break-all tabular-nums">{{ freetsa.tsa_fingerprint ?? 'ausente' }}</span></UiDetail>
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
                            <UiInput id="google-ios-client-id" v-model="forms.google.credentials.ios_client_id" label="Client ID do app do iPhone (cliente do tipo iOS, opcional)" placeholder="000000000000-ios.apps.googleusercontent.com" autocomplete="off" :error="credError('ios_client_id')" />
                            <div class="space-y-2 rounded-sm border border-ink-100 bg-surface-muted p-3">
                                <UiCopyField :value="google.redirect_uri" what="Endereço de retorno" label="URI de redirecionamento autorizado (cliente OAuth do tipo Aplicativo da Web)" />
                                <UiCopyField :value="googleHomepage" what="Endereço" label="Página inicial pública para Google Auth Platform › Branding" />
                                <UiCopyField :value="googleHomepage + 'privacidade'" what="Endereço" label="Política de privacidade para o Google" />
                                <p class="text-xs text-ink-700">Verifique o domínio <b>{{ google.domain }}</b> no <a href="https://search.google.com/search-console" target="_blank" rel="noopener noreferrer" class="text-accent-600 underline">Search Console</a> com uma conta proprietária ou editora do projeto OAuth. Depois confira a página inicial em <a href="https://console.cloud.google.com/auth/branding" target="_blank" rel="noopener noreferrer" class="text-accent-600 underline">Branding</a> e reenvie a verificação.</p>
                            </div>
                            <p class="text-xs text-ink-700">Escopos só openid, email e profile (não sensíveis). Para o nome e o logotipo aparecerem na tela do Google, faça a verificação da marca. Com a integração ligada, o botão Continuar com o Google aparece no login e no cadastro.</p>
                        </template>
                        <template v-else-if="current.type === 'apple'">
                            <UiInput id="apple-team-id" v-model="forms.apple.credentials.team_id" label="Team ID" :placeholder="apple.team_id ?? 'ABCDE12345'" autocomplete="off" :help="apple.team_id ? 'Vazio usa o IOS_TEAM_ID do servidor.' : undefined" :error="credError('team_id')" />
                            <UiInput id="apple-key-id" v-model="forms.apple.credentials.key_id" label="Key ID" placeholder="ABCDE12345" autocomplete="off" :error="credError('key_id')" />
                            <UiTextarea id="apple-private-key" v-model="forms.apple.credentials.private_key" label="Chave (.p8)" :rows="4" placeholder="-----BEGIN PRIVATE KEY-----" autocomplete="off" :error="credError('private_key')" />
                            <div class="space-y-2 rounded-sm border border-ink-100 bg-surface-muted p-3">
                                <UiCopyField :value="apple.bundle_id" what="Bundle ID" label="App (Bundle ID) com a capacidade Sign in with Apple" />
                                <p class="text-xs text-ink-700">No <a href="https://developer.apple.com/account/resources/identifiers/list" target="_blank" rel="noopener noreferrer" class="text-accent-600 underline">Apple Developer</a>, ligue Sign in with Apple no identificador do app e crie uma chave (Keys) com o serviço Sign in with Apple para este app. Cole aqui o Key ID e o conteúdo do arquivo AuthKey_….p8.</p>
                            </div>
                            <p class="text-xs text-ink-700">Só nome e e-mail (às vezes o de retransmissão da Apple). Com a integração ligada, o botão Iniciar sessão com a Apple aparece no login e no cadastro do app do iPhone.</p>
                        </template>
                        <template v-else-if="current.type === 'google_ads' || current.type === 'microsoft_ads'">
                            <p class="text-sm text-ink-700">
                                Só os marcos de quem chegou por um clique {{ current.type === 'google_ads' ? 'do Google Ads (gclid)' : 'da Microsoft Ads (msclkid)' }}, até 90 dias depois do clique, com o identificador guardado
                                (Cobranças › Origem dos clientes, Identificadores de clique). Deixe em branco o que não deve ir.
                            </p>
                            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <UiInput v-for="e in AD_EVENTS" :id="`${current.type}-name-${e.key}`" :key="e.key" v-model="forms[current.type].credentials[`name_${e.key}`]" :label="e.label" :placeholder="e.placeholder" help="Nome da conversão, igual ao criado na plataforma." :error="credError(`name_${e.key}`)" />
                            </div>
                            <div class="space-y-2 rounded-sm border border-ink-100 bg-surface-muted p-3">
                                <UiCopyField :value="current.type === 'google_ads' ? conversionFeeds.google : conversionFeeds.microsoft" what="Endereço do arquivo" label="Arquivo de importação (HTTPS)" />
                                <p class="text-xs text-ink-700">Usuário <b class="font-medium">{{ conversionFeeds.user }}</b> e a senha do campo abaixo (gerada ao salvar). {{ current.type === 'google_ads' ? 'No Google Ads: Metas › Conversões › Importar › importação programada por HTTPS, todo dia.' : 'Na Microsoft Ads, baixe o arquivo em Cobranças › Origem dos clientes e envie em Conversões offline.' }}</p>
                                <p class="text-xs text-ink-700">Na fila: {{ feedCounts(current.type === 'google_ads' ? 'google' : 'microsoft').pending ?? 0 }} · já exportadas: {{ feedCounts(current.type === 'google_ads' ? 'google' : 'microsoft').exported ?? 0 }} · sem envio por oposição: {{ feedCounts(current.type === 'google_ads' ? 'google' : 'microsoft').skipped ?? 0 }}</p>
                            </div>
                            <UiInput :id="`${current.type}-feed-password`" v-model="forms[current.type].credentials.feed_password" label="Senha do arquivo" autocomplete="off" help="Gerada ao salvar; para trocar, apague e salve." :error="credError('feed_password')" />
                        </template>
                        <template v-else-if="current.type === 'meta_ads'">
                            <UiInput id="meta-dataset" v-model="forms.meta_ads.credentials.dataset_id" label="ID do conjunto de dados" placeholder="123456789012345" autocomplete="off" help="O conjunto de dados próprio do ODSign (Gerenciador de Eventos)." :error="credError('dataset_id')" />
                            <UiInput id="meta-token" v-model="forms.meta_ads.credentials.access_token" label="Token da Conversions API" autocomplete="off" :error="credError('access_token')" />
                            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <UiInput id="meta-version" v-model="forms.meta_ads.credentials.api_version" label="Versão da Graph API" placeholder="v27.0" :error="credError('api_version')" />
                                <UiInput id="meta-test-code" v-model="forms.meta_ads.credentials.test_event_code" label="Código de teste (opcional)" placeholder="TEST12345" help="Com ele, os eventos vão só para Testar eventos." :error="credError('test_event_code')" />
                            </div>
                            <UiSwitch
                                :model-value="onlyMeta"
                                label="Só contas que vieram da Meta"
                                description="Com o fbclid ou a campanha (utm_source) facebook, instagram ou meta. Desligado, vão os marcos de todas as contas (o e-mail e o celular sempre em SHA-256)."
                                @update:model-value="(v) => (forms.meta_ads.credentials.only_meta = (v ? true : false) as never)"
                            />
                            <p class="text-xs text-ink-700">Eventos: Cadastro → CompleteRegistration, 1º envio → ActivateAccount, Teste → StartTrial, Pedido → InitiateCheckout, 1º pagamento → Purchase, Renovação → Subscribe. Na fila: {{ feedCounts('meta').pending ?? 0 }} · enviados: {{ feedCounts('meta').sent ?? 0 }} · com falha: {{ feedCounts('meta').failed ?? 0 }}</p>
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
                    <CodexConnection v-if="current.type === 'openai'" />
                    <UiCard title="Saúde da conexão">
                        <IntegrationHealth :state="stateOf(current.i)" />
                        <div class="mt-4 space-y-3 border-t border-ink-100 pt-4">
                            <UiInput v-if="current.type === 'mail'" v-model="testTo" label="Enviar teste para" type="email" placeholder="seu e-mail (padrão)" size="sm" :error="testToError" />
                            <template v-if="current.type === 'webhooks'">
                                <UiInput v-model="testUrl" label="URL para teste" type="url" size="sm" :help="testUrl === webhookTestUrl ? 'Receptor de teste do ODSign: confere a assinatura e responde 200.' : 'Envia um evento test.ping para esta URL.'" />
                                <UiButton v-if="testUrl !== webhookTestUrl" variant="link" @click="testUrl = webhookTestUrl">Usar o receptor de teste do ODSign</UiButton>
                            </template>
                            <p v-if="current.type === 'freetsa' && freetsa.test_pending" role="status" class="flex items-center gap-2 text-sm text-ink-700"><UiSpinner size="sm" decorative />Teste na fila (limite de 1 requisição por segundo)…</p>
                            <p v-else-if="current.type === 'freetsa' && current.i.last_test_ok && freetsa.test_result" class="text-xs text-ink-700">{{ freetsa.test_result }}</p>
                            <UiButton variant="secondary" class="w-full" :loading="testing || (current.type === 'freetsa' && freetsa.test_pending)" @click="test(current.type)">{{ current.type === 'icp_seal' ? 'Testar selo' : current.type === 'freetsa' ? 'Testar carimbo' : 'Testar conexão' }}</UiButton>
                            <p v-if="current.type === 'icp_seal'" class="text-xs text-ink-700">Sela um PDF de exemplo com o certificado ativo e verifica o resultado (cadeia e LCR conferidas agora).</p>
                        </div>
                    </UiCard>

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

        <ConfirmDialog v-model:request="confirmRequest" />

    </SuperadminLayout>
</template>
