<script setup lang="ts">
import { computed, onBeforeUnmount, reactive, ref, watch, type Component } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import { BarChart3, Clock, CreditCard, GitBranch, HardDrive, LogIn, Mail, MessageCircle, MessageSquareText, QrCode, ShieldCheck, Sparkles, Stamp, Webhook } from '@/icons';
import SuperadminLayout from '@/Layouts/SuperadminLayout.vue';
import StatCard from '@/Components/StatCard.vue';
import StatGrid from '@/Components/Superadmin/StatGrid.vue';
import ConfirmDialog from '@/Components/ConfirmDialog.vue';
import DetailHeader from '@/Components/Superadmin/DetailHeader.vue';
import OAuthClients, { type OAuthClientRow } from '@/Components/Superadmin/OAuthClients.vue';
import { useConfirm } from '@/composables/useConfirm';
import SealCertificatePanel, { type SealInfo } from '@/Components/Superadmin/Proofs/SealCertificatePanel.vue';
import { useTabUrl } from '@/composables/useTabUrl';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import UiDetail from '@/Components/ui/UiDetail.vue';
import UiCopyField from '@/Components/ui/UiCopyField.vue';
import UiIconAvatar from '@/Components/ui/UiIconAvatar.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiRowMenu from '@/Components/ui/UiRowMenu.vue';
import UiSelect from '@/Components/ui/UiSelect.vue';
import UiSpinner from '@/Components/ui/UiSpinner.vue';
import UiSwitch from '@/Components/ui/UiSwitch.vue';
import UiTextarea from '@/Components/ui/UiTextarea.vue';
import { formatDate, formatDateTime, relativeTime } from '@/lib/format';
import IntegrationHealth, { integrationSituation, type IntegrationState } from '@/Components/Superadmin/IntegrationHealth.vue';

interface I { type: string; active: boolean; credentials: Record<string, string | null>; last_tested_at: string | null; last_test_ok: boolean | null; last_error: string | null }
interface TsaInfo { url: string; ca_fingerprint: string | null; tsa_fingerprint: string | null; test_pending: boolean; test_result: string | null; tries: number; min_interval_ms: number }
const props = defineProps<{ integrations: Record<string, I>; mailAddress: string | null; webhookUrl: string; webhookTestUrl: string; conversionFeed: { user: string; url: string; counts: Record<string, number> }; envFallback: Record<string, boolean>; gitRemote: { url: string | null; branch: string } | null; tab: string; tsa: Record<'freetsa' | 'digicert', TsaInfo>; seal: SealInfo; google: { redirect_uri: string; origin: string; domain: string }; apple: { bundle_id: string; team_id: string | null }; oauthClients: OAuthClientRow[]; ai: { default_model: string; month: { readings: number; failed: number; cost_usd: number; avg_ms: number } | null } }>();

/** Grupos da visão geral, na ordem em que aparecem. */
const GROUPS = [
    { key: 'messages', label: 'Mensagens' },
    { key: 'platform', label: 'Cobrança, arquivos e login' },
    { key: 'proofs', label: 'Provas do envelope' },
    { key: 'links', label: 'Links curtos' },
    { key: 'dev', label: 'API e código' },
    { key: 'ai', label: 'Inteligência artificial' },
    { key: 'ads', label: 'Anúncios e conversões' },
] as const;
type GroupKey = (typeof GROUPS)[number]['key'];

/**
 * Catálogo exibido: grupo, nome, descrição e ícone de cada integração (na ordem dos grupos). Com `page`, a integração tem
 * a página no próprio canal (WhatsApp e SMS, aba Conexão, com credenciais, teste e webhook): aqui ficam só a situação, o
 * teste e o liga/desliga, e Configurar leva para lá.
 */
const CATALOG: { type: string; group: GroupKey; name: string; title: string; description: string; icon: Component; page?: string }[] = [
    { type: 'mail', group: 'messages', name: 'E-mail', title: 'E-mail (Hostinger, SMTP ou SES)', description: 'Convites de assinatura, lembretes, redefinição de senha e notificações.', icon: Mail },
    { type: 'whatsapp', group: 'messages', name: 'WhatsApp', title: 'WhatsApp (Cloud API da Meta)', description: 'WhatsApp da plataforma: códigos, convites com link pessoal e lembretes. Credenciais em WhatsApp › Conexão.', icon: MessageCircle, page: 'superadmin.whatsapp.index' },
    { type: 'whatsapp_qr', group: 'messages', name: 'WhatsApp por QR Code', title: 'WhatsApp por QR Code (WAHA)', description: 'Número comum conectado pelo QR Code, no lugar da Cloud API (um por vez): as mesmas mensagens, como mensagens comuns. Configuração em WhatsApp › Conexão.', icon: QrCode, page: 'superadmin.whatsapp.index' },
    { type: 'smsmais', group: 'messages', name: 'SMS Mais', title: 'SMS Mais (SMS)', description: 'Provedor do SMS da plataforma: códigos, convites, avisos e lembretes de cobrança. Credenciais em SMS › Conexão.', icon: MessageSquareText, page: 'superadmin.sms.index' },
    { type: 'comtele', group: 'messages', name: 'Comtele', title: 'Comtele (códigos da conta por SMS)', description: 'Reserva dos códigos de entrar, confirmar o celular e nova senha, que saem pela SMS Mais. Credenciais em SMS › Conexão.', icon: MessageSquareText, page: 'superadmin.sms.index' },
    { type: 'asaas', group: 'platform', name: 'Asaas', title: 'Asaas (cobranças)', description: 'Assinaturas, cobranças avulsas, boleto/PIX e a parada dos envios por inadimplência.', icon: CreditCard },
    { type: 's3', group: 'platform', name: 'Armazenamento S3', title: 'Armazenamento S3 / compatível', description: 'Documentos e PDFs assinados em AWS S3, MinIO, Cloudflare R2, Wasabi e similares.', icon: HardDrive },
    { type: 'google', group: 'platform', name: 'Google', title: 'Google (Continuar com o Google)', description: 'Entrar e criar conta com a conta Google, pelo OAuth com PKCE: só nome e e-mail, nenhum token guardado.', icon: LogIn },
    { type: 'apple', group: 'platform', name: 'Apple', title: 'Apple (Iniciar sessão com a Apple)', description: 'Entrar e criar conta com a Apple ID no app do iPhone: só nome e e-mail; o acesso é revogado na Apple quando a conta é excluída.', icon: LogIn },
    { type: 'freetsa', group: 'proofs', name: 'FreeTSA', title: 'Carimbo do tempo — FreeTSA (RFC 3161)', description: 'Carimbo do tempo independente sobre o PDF final de cada envelope concluído (só o SHA-256 sai do servidor).', icon: Clock },
    { type: 'digicert', group: 'proofs', name: 'DigiCert', title: 'Carimbo do tempo — DigiCert (reserva da FreeTSA)', description: 'Emite o carimbo do tempo quando a FreeTSA falha ou está desligada, com as mesmas conferências (só o SHA-256 sai do servidor).', icon: Clock },
    { type: 'icp_seal', group: 'proofs', name: 'Selo ICP-Brasil', title: 'Selo eletrônico ICP-Brasil do ODSign', description: 'Assinatura digital da empresa operadora (certificado SE-S ou e-CNPJ A1) sobre o documento assinado e o comprovante de conclusão, em PAdES.', icon: Stamp },
    { type: 'web_risk', group: 'links', name: 'Google Web Risk', title: 'Google Web Risk (links curtos)', description: 'Confere se o destino dos links curtos dos clientes está na lista de páginas de golpe ou vírus do Google.', icon: ShieldCheck },
    { type: 'webhooks', group: 'dev', name: 'Webhooks', title: 'Webhooks de saída', description: 'Tempo limite global das chamadas enviadas aos sistemas dos clientes.', icon: Webhook },
    { type: 'google_ads', group: 'ads', name: 'Google Ads', title: 'Google Ads (conversões offline)', description: 'Cadastros, ativações e pagamentos de quem clicou num anúncio (gclid), pelo arquivo de importação programada, sem tag nem cookie no site.', icon: BarChart3 },
    { type: 'anthropic', group: 'ai', name: 'Anthropic', title: 'Anthropic (Preencher com IA)', description: 'Lê o documento do envelope e sugere quem assina, só quando quem envia escolhe Preencher com IA. Também escreve as notas da versão em Painel › Versões.', icon: Sparkles },
    { type: 'github', group: 'dev', name: 'GitHub', title: 'GitHub (código-fonte)', description: 'Consulta do repositório no GitHub (commits a enviar e a receber) antes da troca de versão.', icon: GitBranch },
];

/** Valores iniciais das credenciais (cópia, para o formulário não mexer nas props). */
const withDefaults = (credentials: Record<string, string | null>) => ({ ...credentials });
const forms = reactive<Record<string, { active: boolean; credentials: Record<string, string | null> }>>(Object.fromEntries(Object.entries(props.integrations).map(([k, v]) => [k, { active: v.active, credentials: withDefaults(v.credentials) }])));
watch(
    () => props.integrations,
    (list) => Object.entries(list).forEach(([k, v]) => (forms[k] = { active: v.active, credentials: withDefaults(v.credentials) })),
);

const googleHomepage = computed(() => `https://${props.google.domain}/`);
const page = usePage();
/** Erro de validação de um campo das credenciais (ex.: ambiente ou dias do Asaas). */
const credError = (f: string) => ((page.props.errors ?? {}) as Record<string, string>)[`credentials.${f}`];
/** Erro do destinatário do e-mail de teste. */
const testToError = computed(() => ((page.props.errors ?? {}) as Record<string, string>).to);

/** Marcos que podem ir ao Google Ads, com o nome sugerido da conversão (igual ao criado lá). */
const AD_EVENTS = [
    { key: 'cadastro', label: 'Cadastro', placeholder: 'ODSign - Cadastro' },
    { key: 'ativacao', label: '1º envio a outra pessoa', placeholder: 'ODSign - Ativacao' },
    { key: 'teste_iniciado', label: 'Teste grátis iniciado', placeholder: 'ODSign - Teste' },
    { key: 'checkout_iniciado', label: 'Contratação iniciada', placeholder: 'ODSign - Checkout' },
    { key: 'pagamento_1', label: '1º pagamento (com o valor)', placeholder: 'ODSign - Pagamento' },
    { key: 'renovacao', label: 'Renovação (com o valor)', placeholder: 'ODSign - Renovacao' },
];

const icpBrand = computed(() => [true, 1, '1', 'true'].includes(forms.icp_seal?.credentials.icp_brand as never));

// Lista → página da integração: cada troca entra no histórico (Voltar volta à lista). WhatsApp e SMS abrem no próprio canal.
const tab = useTabUrl(props.tab, ['overview', ...CATALOG.filter((c) => !c.page).map((c) => c.type)], 'overview', { push: true });
function configure(t: string) {
    const c = CATALOG.find((x) => x.type === t);
    if (c?.page) router.visit(route(c.page, { tab: 'conexao' }));
    else tab.value = t;
}
// Da lista para a integração (e de volta) a página troca inteira: volta ao topo, como numa página nova.
watch(tab, () => {
    window.scrollTo(0, 0);
    document.querySelector('[scroll-region]')?.scrollTo(0, 0);
});

const testTo = ref('');
// Pré-preenchida com o receptor de teste do próprio sistema; troque pela URL do cliente para testar outro endpoint.
const testUrl = ref(props.webhookTestUrl);
const saving = ref(false);
const testing = ref(false);
const save = (t: string, done?: (saved: boolean) => void) => {
    saving.value = true;
    let saved = false;
    router.put(route('superadmin.integrations.update', t), forms[t] as Record<string, any>, { preserveScroll: true, preserveState: true, onSuccess: () => (saved = true), onFinish: () => ((saving.value = false), done?.(saved)) });
};
const test = (t: string) => {
    testing.value = true;
    router.post(route('superadmin.integrations.test', t), { to: testTo.value, url: testUrl.value }, { preserveScroll: true, preserveState: true, onFinish: () => (testing.value = false) });
};
/** O interruptor só fica na posição nova quando o servidor gravou: sem resposta ou com um campo recusado, ele volta. */
const flip = (t: string, done?: () => void) => {
    const { active } = forms[t];
    forms[t].active = !active;
    save(t, (saved) => {
        if (!saved) forms[t].active = active;
        done?.();
    });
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
    whatsapp: 'nada mais sai pelo WhatsApp: códigos, convites, lembretes e avisos de todas as contas.',
    whatsapp_qr: 'as mensagens do WhatsApp voltam a sair pela Cloud API da Meta (o número do QR Code continua conectado).',
    smsmais: 'nenhum SMS da plataforma sai: códigos de acesso e de assinatura, convites, lembretes e cobranças.',
    comtele: 'os códigos de entrar, confirmar o celular e nova senha ficam sem reserva quando a SMS Mais falhar.',
    asaas: 'param as cobranças, os links de pagamento, a contratação online e a parada dos envios por inadimplência. O que já está no Asaas continua cobrando lá, e o que for cancelado aqui só sai de lá quando você ligar de novo.',
    s3: 'os documentos voltam para o disco deste servidor, e os que já estão no S3 ficam inacessíveis pelo ODSign.',
    google: 'o botão Continuar com o Google some do login e do cadastro; quem entrava por ele usa a senha (ou Esqueci minha senha) ou o código por SMS.',
    apple: 'o botão Iniciar sessão com a Apple some do app do iPhone; quem entrava por ele usa a senha (ou Esqueci minha senha).',
    freetsa: 'o carimbo do tempo passa a sair pela DigiCert, se ela estiver ligada; com as duas desligadas, os envelopes concluídos a partir de agora saem sem ele (os já carimbados não mudam).',
    digicert: 'com a FreeTSA fora do ar, o carimbo volta a ficar pendente até ela responder e, com ela desligada, os envelopes saem sem ele (os já carimbados não mudam).',
    icp_seal: 'os envelopes concluídos a partir de agora saem sem o selo ICP-Brasil da operadora e a trilha diz só "eletronicamente" (os já selados não mudam).',
    webhooks: 'o tempo limite das chamadas aos webhooks dos clientes volta ao padrão do servidor (10 s).',
    github: 'a consulta do repositório no GitHub pelo painel (antes da troca de versão) para de funcionar.',
    google_ads: 'o arquivo de conversões do Google Ads passa a pedir autenticação e nada novo entra nele.',
    anthropic: 'a pergunta do Preencher com IA deixa de aparecer em Preparar; o envio segue como sempre, sem IA.',
    web_risk: 'os links curtos dos clientes deixam de ser conferidos no Google: ficam só as regras do ODSign e o bloqueio pela equipe.',
};
/** Carimbo, selo e webhooks não têm segredos nem configuração no .env. */
const NO_SECRETS = ['freetsa', 'digicert', 'icp_seal', 'webhooks'];
function offText(t: string): string {
    if (t === 'mail' && props.envFallback.mail) return 'Os e-mails da plataforma (convites, lembretes, códigos e redefinição de senha) passam a sair pela configuração do .env deste servidor. Confira se ela entrega de verdade antes de desligar.';
    if (props.envFallback[t] && !NO_SECRETS.includes(t)) return 'As credenciais desta tela deixam de valer e o ODSign volta a usar a configuração do .env deste servidor.';
    return `${NO_SECRETS.includes(t) ? 'Ao desligar,' : 'Sem a configuração no .env deste servidor,'} ${OFF_IMPACT[t] ?? 'ela para de funcionar até você ligar de novo.'}`;
}

/** A integração no formato do IntegrationHealth (a mesma situação da aba Conexão do WhatsApp). */
const stateOf = (i: I): IntegrationState => ({ active: i.active, env: !!props.envFallback[i.type], last_test_ok: i.last_test_ok, last_error: i.last_error, tested_at: i.last_tested_at });
const source = (i: I) => (i.active ? 'Painel (banco)' : props.envFallback[i.type] ? 'Arquivo .env' : '—');
const nameOf = (t: string) => CATALOG.find((c) => c.type === t)?.name ?? t;
/** Último teste em poucas palavras (sob o nome, no celular). */
const testedLabel = (i: I) => (i.last_tested_at ? `testada ${relativeTime(i.last_tested_at)}` : 'ainda sem teste');

const list = computed(() => CATALOG.map((c) => ({ ...c, i: props.integrations[c.type], s: integrationSituation(stateOf(props.integrations[c.type])) })));
const groups = computed(() => GROUPS.map((g) => ({ ...g, items: list.value.filter((x) => x.group === g.key) })).filter((g) => g.items.length));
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
/** Autoridade de carimbo aberta (FreeTSA ou a reserva). */
const tsaInfo = computed(() => (current.value?.type === 'freetsa' || current.value?.type === 'digicert' ? props.tsa[current.value.type] : null));
/** Sem segredos, o cartão principal é de configuração. */
const formTitle = computed(() => (current.value && NO_SECRETS.includes(current.value.type) ? 'Configuração' : 'Credenciais'));
const hasSecrets = computed(() => !!current.value && !NO_SECRETS.includes(current.value.type));
/** O que o "Ativa no painel" faz (no lugar do antigo cartão Como funciona). */
const activeHelp = computed(() => {
    const c = current.value;
    if (!c || tsaInfo.value || c.type === 'icp_seal') return undefined;
    if (forms[c.type].active) return 'Usa as credenciais abaixo no lugar do .env.';
    return props.envFallback[c.type] ? 'Desligada: usa a configuração do .env deste servidor.' : 'Desligada: não há configuração no .env deste servidor.';
});
const rowMenu = (t: string) => [
    { label: CATALOG.find((c) => c.type === t)?.page ? 'Configurar no canal' : 'Configurar', action: () => configure(t) },
    { label: 'Testar conexão', action: () => test(t) },
    { divider: true, label: '' },
    { label: forms[t].active ? 'Desligar' : 'Ligar', action: () => toggle(t) },
];

// Teste do carimbo pela fila: recarrega até o resultado chegar.
let tsaPoll: ReturnType<typeof setInterval> | undefined;
watch(
    () => Object.values(props.tsa).some((t) => t.test_pending),
    (pending) => {
        clearInterval(tsaPoll);
        if (pending) tsaPoll = setInterval(() => router.reload({ only: ['tsa', 'integrations'] }), 2000);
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
                <StatCard label="Integrações ativas" :value="`${kpis.active} de ${list.length}`" :detail="kpis.untested ? `${kpis.untested} ainda sem teste` : kpis.active ? 'todas testadas' : 'nenhuma ligada no painel'" />
                <StatCard label="Com erro" :value="kpis.errors" :detail="kpis.errors === 1 ? 'falhou no último teste' : kpis.errors ? 'falharam no último teste' : 'nenhuma falha no último teste'" :tone="kpis.errors ? 'danger' : undefined" />
                <StatCard label="Usando .env" :value="kpis.env" detail="desligadas no painel, configuradas no servidor" />
                <StatCard label="Último teste" :value="kpis.tested ? relativeTime(kpis.tested) : 'nunca'" :detail="kpis.tested ? formatDateTime(kpis.tested) : 'teste cada integração após configurar'" />
            </StatGrid>

            <!-- Integrações em cartões numa grade só, na ordem dos grupos e sem os títulos deles (01/12/2026; antes uma tabela):
                 o cartão inteiro abre a página da integração, o menu de ações fica por cima, e o pé traz a situação, a fonte e
                 o último teste. Os aplicativos OAuth vêm em seguida, cada um num cartão. -->
            <ul class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3">
                <li v-for="x in groups.flatMap((g) => g.items)" :key="x.type" class="ods-panel relative flex flex-col gap-4 p-6">
                    <div class="flex items-start gap-3">
                        <UiIconAvatar :icon="x.icon" tone="accent" />
                        <div class="min-w-0 flex-1">
                            <button type="button" class="text-left font-medium after:absolute after:inset-0 after:rounded-[inherit] hover:underline" @click="configure(x.type)">{{ x.name }}</button>
                            <p class="mt-0.5 line-clamp-2 text-sm text-on-surface-variant">{{ x.description }}</p>
                        </div>
                        <div class="relative z-10 -mt-1 -mr-1"><UiRowMenu :items="rowMenu(x.type)" :label="`Ações para ${x.name}`" /></div>
                    </div>
                    <div class="mt-auto flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-on-surface-variant">
                        <UiBadge :tone="x.s.tone" class="whitespace-nowrap">{{ x.s.label }}</UiBadge>
                        <span v-tooltip="x.i.last_tested_at ? formatDate(x.i.last_tested_at) : null">{{ source(x.i) === '—' ? '' : `${source(x.i)} · ` }}{{ testedLabel(x.i) }}</span>
                    </div>
                </li>
                <OAuthClients :clients="oauthClients" />
            </ul>
            <p class="mt-3 text-xs text-on-surface-variant">Credenciais ficam cifradas no banco e aparecem mascaradas. Quando ativas no painel, têm prioridade sobre o <code>.env</code>.</p>
        </template>

        <!-- Página de uma integração -->
        <template v-else>
            <DetailHeader :title="current.title">
                <template #avatar><UiIconAvatar :icon="current.icon" tone="accent" size="lg" /></template>
                <template #badges><UiBadge :tone="current.s.tone">{{ current.s.label }}</UiBadge></template>
                <p class="mt-1 text-sm text-on-surface-variant">{{ current.description }}</p>
                <template #footer>
                    <UiSwitch :model-value="forms[current.type].active" label="Ativa no painel" :description="activeHelp" @update:model-value="toggle(current.type)" />
                </template>
            </DetailHeader>

            <!-- Duas colunas só do xl: no lg, com o menu lateral aberto, o formulário ficaria espremido. -->
            <div class="grid grid-cols-1 items-start gap-6 xl:grid-cols-3">
                <UiCard :title="formTitle" class="xl:col-span-2">
                    <form id="integration-form" class="space-y-6" @submit.prevent="save(current.type)">
                        <template v-if="current.type === 'asaas'">
                            <UiInput v-model="forms.asaas.credentials.api_key" label="API key" autocomplete="off" :error="credError('api_key')" />
                            <div class="grid grid-cols-1 gap-x-4 gap-y-6 sm:grid-cols-2">
                                <UiSelect v-model="forms.asaas.credentials.environment" label="Ambiente" placeholder="Selecione" :options="[{ value: 'sandbox', label: 'Sandbox' }, { value: 'production', label: 'Produção' }]" :error="credError('environment')" />
                                <UiInput v-model="forms.asaas.credentials.overdue_days" type="number" min="0" max="120" label="Parar os envios após (dias vencidos)" help="0 desliga." :error="credError('overdue_days')" />
                            </div>
                            <UiInput v-model="forms.asaas.credentials.webhook_token" label="Token do webhook" help="Configure o mesmo token no painel do Asaas." autocomplete="off" :error="credError('webhook_token')" />
                        </template>
                        <template v-else-if="current.type === 's3'">
                            <div class="grid grid-cols-1 gap-x-4 gap-y-6 sm:grid-cols-2"><UiInput v-model="forms.s3.credentials.key" label="Access key" autocomplete="off" :error="credError('key')" /><UiInput v-model="forms.s3.credentials.secret" label="Secret" autocomplete="off" :error="credError('secret')" /></div>
                            <div class="grid grid-cols-1 gap-x-4 gap-y-6 sm:grid-cols-2"><UiInput v-model="forms.s3.credentials.region" label="Região" placeholder="us-east-1" :error="credError('region')" /><UiInput v-model="forms.s3.credentials.bucket" label="Bucket" :error="credError('bucket')" /></div>
                            <UiInput v-model="forms.s3.credentials.endpoint" label="Endpoint (opcional)" placeholder="Para MinIO, R2, Wasabi etc." :error="credError('endpoint')" />
                        </template>
                        <template v-else-if="current.type === 'mail'">
                            <UiSelect v-model="forms.mail.credentials.driver" label="Envio por" placeholder="Selecione" class="sm:max-w-xs" :options="[{ value: 'hostinger', label: 'Hostinger (Mail API)' }, { value: 'smtp', label: 'SMTP' }, { value: 'ses', label: 'Amazon SES' }]" :error="credError('driver')" />
                            <template v-if="forms.mail.credentials.driver === 'hostinger'">
                                <UiInput v-model="forms.mail.credentials.api_token" label="Token da Mail API" autocomplete="off" :error="credError('api_token')" help="No hPanel, em E-mails › Agentic mail › API, gere o token da caixa que envia." />
                                <p class="text-sm text-on-surface-variant"><template v-if="mailAddress">Os e-mails saem por <b class="break-all">{{ mailAddress }}</b>. </template>O SMTP abaixo, quando preenchido, fica de reserva.</p>
                            </template>
                            <template v-if="['smtp', 'hostinger'].includes(forms.mail.credentials.driver ?? 'smtp')">
                                <div class="grid grid-cols-1 gap-x-4 gap-y-6 sm:grid-cols-3">
                                    <div class="sm:col-span-2"><UiInput v-model="forms.mail.credentials.host" label="Servidor" /></div>
                                    <UiInput v-model="forms.mail.credentials.port" label="Porta" placeholder="587" :error="credError('port')" />
                                </div>
                                <div class="grid grid-cols-1 gap-x-4 gap-y-6 sm:grid-cols-3">
                                    <UiInput v-model="forms.mail.credentials.username" label="Usuário" />
                                    <UiInput v-model="forms.mail.credentials.password" label="Senha" autocomplete="off" :error="credError('password')" />
                                    <UiSelect v-model="forms.mail.credentials.encryption" label="Segurança" placeholder="Selecione" :options="[{ value: 'tls', label: 'TLS' }, { value: 'ssl', label: 'SSL' }, { value: 'none', label: 'Nenhuma' }]" :error="credError('encryption')" />
                                </div>
                            </template>
                            <div v-else class="grid grid-cols-1 gap-x-4 gap-y-6 sm:grid-cols-3"><UiInput v-model="forms.mail.credentials.key" label="Key" autocomplete="off" :error="credError('key')" /><UiInput v-model="forms.mail.credentials.secret" label="Secret" autocomplete="off" :error="credError('secret')" /><UiInput v-model="forms.mail.credentials.region" label="Região" placeholder="us-east-1" /></div>
                            <div class="grid grid-cols-1 gap-x-4 gap-y-6 border-t border-outline-variant pt-6 sm:grid-cols-2"><UiInput v-model="forms.mail.credentials.from_address" label="Remetente (e-mail)" type="email" :error="credError('from_address')" /><UiInput v-model="forms.mail.credentials.from_name" label="Remetente (nome)" :error="credError('from_name')" /></div>
                            <p class="text-xs text-on-surface-variant">O remetente definido em Configurações gerais › E-mails, quando preenchido, tem prioridade sobre este.</p>
                        </template>
                        <template v-else-if="current.type === 'github'">
                            <UiInput v-model="forms.github.credentials.token" label="Token de acesso" placeholder="github_pat_..." autocomplete="off" :error="credError('token')" help="Token fine-grained com permissão Contents: Read-only no repositório (o painel só consulta). Só é enviado para o github.com (origin por HTTPS)." />
                            <dl class="ods-detail-summary grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                                <UiDetail stacked label="Repositório (origin)"><span class="text-xs font-medium break-all">{{ gitRemote?.url ?? 'sem remote origin' }}</span></UiDetail>
                                <UiDetail stacked label="Branch atual"><span class="text-xs font-medium">{{ gitRemote?.branch ?? '—' }}</span></UiDetail>
                            </dl>
                        </template>
                        <template v-else-if="current.type === 'anthropic'">
                            <p class="text-sm text-on-surface-variant">
                                Vai à Anthropic só o PDF do envelope (nos documentos longos, as primeiras e as últimas páginas), quando quem envia pede. Volta só a sugestão de quem assina, guardada até o envio; o texto do documento nunca fica no ODSign.
                                Para usar o crédito mensal do plano do Claude, a chave precisa ser da organização do Console ligada ao plano.
                            </p>
                            <div class="grid grid-cols-1 gap-x-4 gap-y-6 sm:grid-cols-2">
                                <UiInput v-model="forms.anthropic.credentials.api_key" label="Chave da API" placeholder="sk-ant-..." autocomplete="off" :error="credError('api_key')" help="Console da Anthropic › API keys. Fica cifrada; a tela mostra só os 4 últimos caracteres." />
                                <UiInput v-model="forms.anthropic.credentials.model" label="Modelo" :placeholder="ai.default_model" autocomplete="off" :error="credError('model')" :help="`Vazio: ${ai.default_model} (Haiku). O Sonnet (claude-sonnet-5-5) só se o Haiku não passar no teste com documentos reais.`" />
                            </div>
                            <dl v-if="ai.month" class="ods-detail-summary grid grid-cols-1 gap-3 text-sm sm:grid-cols-3">
                                <UiDetail stacked label="Leituras neste mês">{{ ai.month.readings }}<template v-if="ai.month.failed"> ({{ ai.month.failed }} com falha)</template></UiDetail>
                                <UiDetail stacked label="Custo estimado no mês">US$ {{ Number(ai.month.cost_usd).toFixed(2) }}</UiDetail>
                                <UiDetail stacked label="Tempo médio">{{ (Number(ai.month.avg_ms) / 1000).toFixed(1) }} s</UiDetail>
                            </dl>
                            <p class="text-xs text-on-surface-variant">A IA também depende da funcionalidade Preencher com IA, ligada em Planos › Funcionalidades (vale em todos os planos), e cada conta pode desligá-la em Configurações › Dados da empresa.</p>
                        </template>
                        <template v-else-if="current.type === 'web_risk'">
                            <p class="text-sm text-on-surface-variant">
                                O destino de cada link curto é conferido ao ser criado e, depois, a cada 7 dias. O perigoso é recusado ou deixa de abrir, com aviso à conta e à equipe. Vai ao Google só o domínio e o caminho do endereço, sem o que
                                vem depois do ponto de interrogação. Sem resposta dele, o link é criado e conferido depois.
                            </p>
                            <UiInput v-model="forms.web_risk.credentials.api_key" label="Chave da API" placeholder="AIza..." autocomplete="off" :error="credError('api_key')" help="Google Cloud › APIs e serviços › Credenciais, num projeto com a Web Risk API ativada e o faturamento ligado (até 100 mil consultas por mês, sem custo). Restrinja a chave a essa API. Ela fica cifrada; a tela mostra só os 4 últimos caracteres." />
                        </template>
                        <template v-else-if="current.type === 'google_ads'">
                            <p class="text-sm text-on-surface-variant">
                                Só os marcos de quem chegou por um clique do Google Ads (gclid), até 90 dias depois do clique, com o identificador guardado (Aquisição › Identificadores de clique). Sai só o código do
                                clique, o nome da conversão, a hora e o valor: nada de nome, e-mail ou celular. Deixe em branco o que não deve ir.
                            </p>
                            <div class="grid grid-cols-1 gap-x-4 gap-y-6 sm:grid-cols-2">
                                <UiInput
                                    v-for="e in AD_EVENTS"
                                    :id="`google-ads-name-${e.key}`"
                                    :key="e.key"
                                    v-model="forms.google_ads.credentials[`name_${e.key}`]"
                                    :label="e.label"
                                    :placeholder="e.placeholder"
                                    help="Nome da conversão, igual ao criado no Google Ads."
                                    :error="credError(`name_${e.key}`)"
                                />
                            </div>
                            <div class="ods-detail-summary space-y-4">
                                <template v-for="e in AD_EVENTS" :key="`feed-${e.key}`">
                                    <UiCopyField
                                        v-if="integrations.google_ads?.credentials[`name_${e.key}`]"
                                        :value="conversionFeed.url.replace(/\.csv$/, `-${e.key}.csv`)"
                                        what="Endereço do arquivo"
                                        :label="`Arquivo de importação (HTTPS): ${e.label}`"
                                    />
                                </template>
                                <UiCopyField v-if="integrations.google_ads?.credentials.feed_password" :value="integrations.google_ads.credentials.feed_password" what="Senha" label="Senha do arquivo (gerada ao salvar)" />
                                <p class="text-xs text-on-surface-variant">
                                    Usuário <b class="font-medium">{{ conversionFeed.user }}</b>. No Google Ads: Ferramentas › Central de dados › Conectar produto › HTTPS, uma conexão por ação (cada arquivo traz só aquele marco), todo dia. Na fila: {{ conversionFeed.counts.pending ?? 0 }} · já exportadas:
                                    {{ conversionFeed.counts.exported ?? 0 }} · sem envio por oposição: {{ conversionFeed.counts.skipped ?? 0 }}
                                </p>
                            </div>
                        </template>
                        <template v-else-if="tsaInfo">
                            <p class="text-sm text-on-surface-variant">Depois que o PDF final de um envelope é gravado, o ODSign envia à {{ current.name }}{{ current.type === 'digicert' ? ', só quando a FreeTSA falha,' : '' }} uma requisição RFC 3161 só com o SHA-256 dos bytes do arquivo (nunca o documento), confere a resposta (situação, algoritmo, resumo, nonce, assinatura e cadeia da autoridade) e guarda o .tsr. Não há credenciais: basta ativar.</p>
                            <dl class="ods-detail-summary grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                                <UiDetail stacked label="Endereço"><span class="text-xs font-medium break-all">{{ tsaInfo.url }}</span></UiDetail>
                                <UiDetail stacked label="Limite">1 requisição a cada {{ tsaInfo.min_interval_ms / 1000 }} s por IP de saída (fila), até {{ tsaInfo.tries }} tentativas com espera crescente</UiDetail>
                                <UiDetail stacked class="sm:col-span-2" :label="`Raiz da ${current.name} (SHA-256)`"><span class="text-xs font-medium break-all">{{ tsaInfo.ca_fingerprint ?? 'ausente' }}</span></UiDetail>
                                <UiDetail v-if="current.type === 'freetsa'" stacked class="sm:col-span-2" label="Certificado da TSA (SHA-256)"><span class="text-xs font-medium break-all">{{ tsaInfo.tsa_fingerprint ?? 'ausente' }}</span></UiDetail>
                            </dl>
                            <p v-if="current.type === 'digicert'" class="text-xs text-on-surface-variant">Carimbo independente da ICP-Brasil. A reserva age quando a FreeTSA falha ou está desligada; o envelope, a trilha completa e a verificação pública mostram qual das duas emitiu o carimbo.</p>
                            <p v-else class="text-xs text-on-surface-variant">Carimbo independente da ICP-Brasil. Se a FreeTSA estiver fora do ar, o envelope conclui normalmente e o carimbo sai pela DigiCert, quando ligada, ou fica pendente até a emissão (com a hora real informada pela autoridade).</p>
                        </template>
                        <template v-else-if="current.type === 'icp_seal'">
                            <div class="max-w-sm">
                                <UiInput v-model="forms.icp_seal.credentials.operator_cnpj" label="CNPJ da operadora" placeholder="00.000.000/0000-00" inputmode="numeric" :error="credError('operator_cnpj')" help="O certificado de selo precisa ser deste CNPJ." />
                            </div>
                            <p class="text-xs text-on-surface-variant">Com o selo ativo, o certificado assina o documento assinado (documento + trilha, na conclusão) e o comprovante de conclusão: {{ seal.policy }}. O certificado e a senha ficam no cofre do selo (abaixo), nunca nesta tela.</p>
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
                            <div class="ods-detail-summary space-y-4">
                                <UiCopyField :value="google.redirect_uri" what="Endereço de retorno" label="URI de redirecionamento autorizado (cliente OAuth do tipo Aplicativo da Web)" />
                                <UiCopyField :value="googleHomepage" what="Endereço" label="Página inicial pública para Google Auth Platform › Branding" />
                                <UiCopyField :value="googleHomepage + 'privacidade'" what="Endereço" label="Política de privacidade para o Google" />
                                <p class="text-xs text-on-surface-variant">Verifique o domínio <b>{{ google.domain }}</b> no <a href="https://search.google.com/search-console" target="_blank" rel="noopener noreferrer" class="text-accent-600 underline">Search Console</a> com uma conta proprietária ou editora do projeto OAuth. Depois confira a página inicial em <a href="https://console.cloud.google.com/auth/branding" target="_blank" rel="noopener noreferrer" class="text-accent-600 underline">Branding</a> e reenvie a verificação.</p>
                            </div>
                            <p class="text-xs text-on-surface-variant">Escopos só openid, email e profile (não sensíveis). Para o nome e o logotipo aparecerem na tela do Google, faça a verificação da marca. Com a integração ligada, o botão Continuar com o Google aparece no login e no cadastro.</p>
                        </template>
                        <template v-else-if="current.type === 'apple'">
                            <UiInput id="apple-team-id" v-model="forms.apple.credentials.team_id" label="Team ID" :placeholder="apple.team_id ?? 'ABCDE12345'" autocomplete="off" :help="apple.team_id ? 'Vazio usa o IOS_TEAM_ID do servidor.' : undefined" :error="credError('team_id')" />
                            <UiInput id="apple-key-id" v-model="forms.apple.credentials.key_id" label="Key ID" placeholder="ABCDE12345" autocomplete="off" :error="credError('key_id')" />
                            <UiTextarea id="apple-private-key" v-model="forms.apple.credentials.private_key" label="Chave (.p8)" :rows="4" placeholder="-----BEGIN PRIVATE KEY-----" autocomplete="off" :error="credError('private_key')" />
                            <div class="ods-detail-summary space-y-4">
                                <UiCopyField :value="apple.bundle_id" what="Bundle ID" label="App (Bundle ID) com a capacidade Sign in with Apple" />
                                <p class="text-xs text-on-surface-variant">No <a href="https://developer.apple.com/account/resources/identifiers/list" target="_blank" rel="noopener noreferrer" class="text-accent-600 underline">Apple Developer</a>, ligue Sign in with Apple no identificador do app e crie uma chave (Keys) com o serviço Sign in with Apple para este app. Cole aqui o Key ID e o conteúdo do arquivo AuthKey_….p8.</p>
                            </div>
                            <p class="text-xs text-on-surface-variant">Só nome e e-mail (às vezes o de retransmissão da Apple). Com a integração ligada, o botão Iniciar sessão com a Apple aparece no login e no cadastro do app do iPhone.</p>
                        </template>
                        <template v-else>
                            <p class="text-sm text-on-surface-variant">Os webhooks de cada conta são cadastrados pelo cliente em Configurações › API e automações, na aba Webhooks. Aqui fica apenas o tempo limite global.</p>
                            <div class="max-w-xs">
                                <UiInput v-model="forms.webhooks.credentials.timeout" type="number" min="1" max="60" label="Tempo limite (s)" help="De 1 a 60 segundos." :error="credError('timeout')" />
                            </div>
                        </template>
                        <p v-if="hasSecrets" class="text-xs text-on-surface-variant">Segredos aparecem mascarados; para mantê-los, deixe o valor como está. Ficam cifrados no banco.</p>
                    </form>
                    <template v-if="!tsaInfo" #footer>
                        <UiButton variant="primary" type="submit" form="integration-form" :loading="saving">Salvar</UiButton>
                    </template>
                </UiCard>

                <div class="space-y-6">
                    <UiCard title="Saúde da conexão">
                        <IntegrationHealth :state="stateOf(current.i)" />
                        <div class="mt-6 space-y-4 border-t border-outline-variant pt-6">
                            <UiInput v-if="current.type === 'mail'" v-model="testTo" label="Enviar teste para" type="email" placeholder="seu e-mail (padrão)" :error="testToError" />
                            <template v-if="current.type === 'webhooks'">
                                <UiInput v-model="testUrl" label="URL para teste" type="url" :help="testUrl === webhookTestUrl ? 'Receptor de teste do ODSign: confere a assinatura e responde 200.' : 'Envia um evento test.ping para esta URL.'" />
                                <UiButton v-if="testUrl !== webhookTestUrl" variant="ghost" size="sm" class="-ml-3 self-start" @click="testUrl = webhookTestUrl">Usar o receptor de teste do ODSign</UiButton>
                            </template>
                            <p v-if="tsaInfo?.test_pending" role="status" class="flex items-center gap-2 text-sm text-on-surface-variant"><UiSpinner size="sm" decorative />Teste na fila (limite de 1 requisição por segundo)…</p>
                            <p v-else-if="current.i.last_test_ok && tsaInfo?.test_result" class="text-xs text-on-surface-variant">{{ tsaInfo.test_result }}</p>
                            <UiButton variant="secondary" :loading="testing || !!tsaInfo?.test_pending" @click="test(current.type)">{{ current.type === 'icp_seal' ? 'Testar selo' : tsaInfo ? 'Testar carimbo' : 'Testar conexão' }}</UiButton>
                            <p v-if="current.type === 'icp_seal'" class="text-xs text-on-surface-variant">Sela um PDF de exemplo com o certificado ativo e verifica o resultado (cadeia e LCR conferidas agora).</p>
                        </div>
                    </UiCard>

                    <UiCard v-if="current.type === 'asaas'" title="Webhook do Asaas">
                        <p class="mb-3 text-sm text-on-surface-variant">Cole esta URL no painel do Asaas, com o mesmo token configurado ao lado.</p>
                        <UiCopyField :value="webhookUrl" what="Endereço" compact />
                    </UiCard>

                    <UiCard v-if="tsaInfo || current.type === 'icp_seal'" title="Como funciona">
                        <ul class="list-disc space-y-1.5 pl-4 text-sm text-on-surface-variant">
                            <li v-if="current.type === 'digicert'">Global para todas as contas; atende também os carimbos que já esperavam a FreeTSA (os emitidos não mudam).</li>
                            <li v-else>Global para todas as contas; vale para envelopes concluídos a partir da ativação (os anteriores não mudam).</li>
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
