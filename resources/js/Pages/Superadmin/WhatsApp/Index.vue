<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { MessageCircle, Plus, RefreshCw } from '@/icons';
import SuperadminLayout from '@/Layouts/SuperadminLayout.vue';
import StatCard from '@/Components/StatCard.vue';
import StatGrid from '@/Components/Superadmin/StatGrid.vue';
import ChannelFailures, { type FailedSend, type FailureFilters } from '@/Components/Superadmin/ChannelFailures.vue';
import PageTabs from '@/Components/ui/UiPageTabs.vue';
import { useTabUrl } from '@/composables/useTabUrl';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import ChannelSetup from '@/Components/Superadmin/ChannelSetup.vue';
import ConfirmDialog from '@/Components/ConfirmDialog.vue';
import { useConfirm } from '@/composables/useConfirm';
import WaActionDrawer from '@/Components/Superadmin/WhatsApp/WaActionDrawer.vue';
import WaActions from '@/Components/Superadmin/WhatsApp/WaActions.vue';
import WaConnectionTab from '@/Components/Superadmin/WhatsApp/WaConnection.vue';
import WaOverview from '@/Components/Superadmin/WhatsApp/WaOverview.vue';
import WaTemplateDrawer from '@/Components/Superadmin/WhatsApp/WaTemplateDrawer.vue';
import WaTemplates from '@/Components/Superadmin/WhatsApp/WaTemplates.vue';
import type { WaAction, WaConnection, WaKpis, WaMethod, WaQrConnection, WaSessionText, WaTemplate, WaVariable } from '@/Components/Superadmin/WhatsApp/types';
import { relativeTime } from '@/lib/format';
import type { Paginated } from '@/types';

/**
 * Superadmin › WhatsApp: WhatsApp da plataforma (Cloud API da Meta), exclusivo do Superadmin. Contas e usuários
 * não conectam o próprio WhatsApp: todos os envios saem do número escolhido aqui. Tudo do canal num lugar só, com as
 * mesmas abas do SMS: Visão geral · Mensagens (o modelo de cada ação; ?tab=actions) · Modelos · Envios com falha
 * (?tab=falhas) · Conexão (credenciais, teste e webhook; ?tab=conexao, e o antigo Integrações › WhatsApp leva para cá).
 * Dois métodos de conexão, um por vez (15/12/2026): a Cloud API da Meta ou um número comum conectado por QR Code (WAHA).
 */
const props = defineProps<{
    tab: string;
    method: WaMethod;
    qr: WaQrConnection;
    sessionText: WaSessionText;
    connection: WaConnection;
    templates: WaTemplate[];
    actions: WaAction[];
    kpis: WaKpis;
    variables: WaVariable[];
    languages: { value: string; label: string }[];
    recommended: { name: string; label: string; category: string; exists: boolean }[];
    linkBase: string;
    failures: Paginated<FailedSend>;
    failureFilters: FailureFilters;
    appName: string;
}>();

const tab = useTabUrl(props.tab, ['overview', 'actions', 'templates', 'falhas', 'conexao']);
const SETUP_STEPS = [
    'No Meta for Developers, crie um app do tipo Empresa e adicione o produto WhatsApp.',
    'No Gerenciador de Negócios, crie um usuário do sistema, dê acesso ao app e à conta WhatsApp Business e gere um token permanente com whatsapp_business_management e whatsapp_business_messaging.',
    'Cole o token, o ID da conta WhatsApp Business e o ID do número na aba Conexão e teste a conexão. Pela tela da Meta, na mesma aba, o token é gerado sem copiar.',
];
/** Sincronizar e Novo modelo valem para os números e os modelos: ficam só nas abas que tratam deles. */
const templateTabs = computed(() => ['overview', 'templates', 'actions'].includes(tab.value));
const readyActions = computed(() => props.actions.filter((a) => a.ready).length);
const tabs = computed(() => [
    { key: 'overview', label: 'Visão geral' },
    { key: 'actions', label: 'Mensagens', count: readyActions.value },
    { key: 'templates', label: 'Modelos', count: props.kpis.templates },
    { key: 'falhas', label: 'Envios com falha', count: props.kpis.failed || undefined },
    { key: 'conexao', label: 'Conexão', tone: props.method === 'qr' ? (props.qr.status === 'WORKING' && !props.qr.paused_until ? ('success' as const) : ('danger' as const)) : props.connection.configured ? (props.connection.last_test_ok === false || props.connection.snapshot.error ? ('danger' as const) : ('success' as const)) : ('neutral' as const) },
]);

const connectionCard = computed(() => {
    if (props.method === 'qr') {
        const q = props.qr;
        if (q.paused_until) return { value: 'Envios parados', tone: 'warning' as const, detail: q.pause_reason || 'limite do WhatsApp' };
        return q.status === 'WORKING' ? { value: 'Conectado', detail: `QR Code · ${q.number ?? ''}` } : { value: q.status_label, tone: 'danger' as const, detail: 'QR Code: confira na aba Conexão' };
    }
    const c = props.connection;
    if (!c.configured) return { value: 'Não conectado', detail: 'configure na aba Conexão' };
    if (c.last_test_ok === false || c.snapshot.error) return { value: 'Com erro', tone: 'danger' as const, detail: c.snapshot.error || c.last_error || 'falha no último teste' };
    return { value: 'Conectado', detail: c.snapshot.waba?.name ? `${c.snapshot.waba.name}${c.env ? ' · via .env' : ''}` : c.tested_at ? `testado ${relativeTime(c.tested_at)}` : 'ainda sem teste' };
});
const sender = computed(() => props.connection.snapshot.numbers.find((n) => n.id === props.connection.phone_number_id));
const deliveredPct = computed(() => (props.kpis.month_total ? Math.round((props.kpis.delivered / props.kpis.month_total) * 100) : 0));
const plural = (n: number, one: string, many: string) => `${n.toLocaleString('pt-BR')} ${n === 1 ? one : many}`;

// ---------------------------------------------------------------- modelos
const drawer = ref(false);
const mode = ref<'create' | 'edit' | 'duplicate'>('create');
const source = ref<WaTemplate | null>(null);
function openTemplate(m: 'create' | 'edit' | 'duplicate', t: WaTemplate | null = null) {
    mode.value = m;
    source.value = t;
    drawer.value = true;
}
const missingRecommended = computed(() => props.recommended.filter((r) => !r.exists).length);
// Criar os recomendados manda os textos para a análise da Meta (sem volta): confirma no ConfirmDialog, com a lista no slot.
const { request: confirmRequest, ask } = useConfirm();
function confirmRecommended() {
    if (!missingRecommended.value) return;
    ask({
        title: 'Criar modelos recomendados?',
        body: 'Os modelos abaixo vão para a análise da Meta (de minutos a 24 h) e cada ação já fica configurada com o seu. Elas começam a enviar quando a Meta aprovar. O Flow da assinatura pelo WhatsApp é publicado na hora e não muda depois.',
        confirm: `Enviar ${plural(missingRecommended.value, 'item', 'itens')} à Meta`,
        run: (done) => router.post(route('superadmin.whatsapp.templates.recommended'), {}, { preserveScroll: true, onFinish: done }),
    });
}
const syncing = ref(false);
const sync = () => router.post(route('superadmin.whatsapp.sync'), {}, { preserveScroll: true, onStart: () => (syncing.value = true), onFinish: () => (syncing.value = false) });

// ---------------------------------------------------------------- ações
const configuring = ref<WaAction | null>(null);
const actionOpen = computed({ get: () => !!configuring.value, set: (v) => !v && (configuring.value = null) });
</script>

<template>
    <Head title="WhatsApp" />
    <SuperadminLayout title="WhatsApp">
        <!-- Sem conexão, as ações dos modelos não aparecem: a ação principal é Configurar a conexão, no cartão abaixo. -->
        <template v-if="connection.configured && templateTabs" #actions>
            <UiButton :loading="syncing" @click="sync"><RefreshCw :size="18" />Sincronizar</UiButton>
            <UiButton variant="primary" @click="openTemplate('create')"><Plus :size="18" />Novo modelo</UiButton>
        </template>

        <ChannelSetup v-if="!connection.configured && method === 'cloud' && !qr.paired && tab !== 'conexao'" :icon="MessageCircle" title="Conecte o WhatsApp da plataforma" :steps="SETUP_STEPS">
            Pela Cloud API da Meta, o {{ appName }} envia códigos de verificação (celular, senha e assinatura), convites com o link pessoal, lembretes e avisos de documento. É um único número da plataforma: contas e usuários
            não conectam o próprio WhatsApp. A quantidade de envios de cada conta segue o plano.
            <template #actions><UiButton variant="primary" @click="tab = 'conexao'">Configurar a conexão</UiButton></template>
        </ChannelSetup>

        <StatGrid>
            <StatCard :label="method === 'qr' ? 'Conexão (QR Code)' : 'Conexão com a Meta'" :value="connectionCard.value" :detail="connectionCard.detail" :tone="connectionCard.tone" />
            <StatCard v-if="method === 'qr'" label="Limites do número" :value="`${qr.settings.hourly_limit}/h · ${qr.settings.daily_limit}/dia`" :detail="qr.limit_reached || `intervalo de ${qr.settings.min_interval} a ${qr.settings.min_interval * 2} s entre avisos`" :tone="qr.limit_reached ? 'warning' : undefined" />
            <StatCard v-else label="Números conectados" :value="connection.snapshot.numbers.length" :detail="sender ? `envia por ${sender.display_phone_number}` : 'nenhum escolhido'" />
            <StatCard label="Modelos aprovados" :value="`${kpis.approved} de ${kpis.templates}`" :detail="kpis.pending ? `${kpis.pending} em análise na Meta` : 'nenhum em análise'" />
            <StatCard
                label="Mensagens no mês"
                :value="kpis.month_total"
                :detail="kpis.month_total ? `${deliveredPct}% entregues · ${plural(kpis.failed, 'falha', 'falhas')}` : 'nenhum envio neste mês'"
                :tone="kpis.failed ? 'warning' : undefined"
                :href="route('superadmin.whatsapp.index', { tab: 'falhas', period: 'month' })"
            />
        </StatGrid>

        <PageTabs v-model="tab" :tabs="tabs" label="WhatsApp" />

        <WaOverview
            v-if="tab === 'overview'"
            :connection="connection"
            :templates="templates"
            :actions="actions"
            :recommended="recommended"
            @tab="(t) => (tab = t)"
            @recommended="confirmRecommended"
        />
        <WaTemplates
            v-else-if="tab === 'templates'"
            :templates="templates"
            :actions="actions"
            :configured="connection.configured"
            :missing-recommended="missingRecommended"
            @create="openTemplate('create')"
            @edit="(t) => openTemplate('edit', t)"
            @duplicate="(t) => openTemplate('duplicate', t)"
            @recommended="confirmRecommended"
        />
        <WaActions v-else-if="tab === 'actions'" :actions="actions" :templates="templates" :method="method" :session-text="sessionText" @configure="(a) => (configuring = a)" />
        <ChannelFailures v-else-if="tab === 'falhas'" :rows="failures" :filters="failureFilters" route-name="superadmin.whatsapp.index" provider="Meta" />
        <WaConnectionTab v-else :connection="connection" :qr="qr" :method="method" />

        <WaTemplateDrawer
            v-model:open="drawer"
            :mode="mode"
            :source="source"
            :variables="variables"
            :languages="languages"
            :link-base="linkBase"
            :app-name="appName"
        />
        <WaActionDrawer v-model:open="actionOpen" :action="configuring" :templates="templates" :variables="variables" :method="method" :session-text="sessionText.enabled" @create="((configuring = null), openTemplate('create'))" />

        <!-- A única confirmação da página (criar os recomendados): a lista e o aviso da confirmação do celular no slot. -->
        <ConfirmDialog v-model:request="confirmRequest">
            <ul class="ods-list--bleed mt-4 divide-y divide-outline-variant border-y border-outline-variant">
                <li v-for="r in recommended" :key="r.name" class="ods-list-item">
                    <span class="ods-list-text">{{ r.label }}<span class="ods-list-detail">{{ r.name }}</span></span>
                    <span class="shrink-0 text-xs" :class="r.exists ? 'text-success-600' : 'text-on-surface-variant'">{{ r.exists ? 'já existe' : r.category === 'AUTHENTICATION' ? 'autenticação' : r.category === 'FLOW' ? 'Flow, publicado na hora' : 'utilidade' }}</span>
                </li>
            </ul>
            <UiAlert tone="warning" class="mt-4">Com o modelo de código aprovado, a confirmação do celular passa a ser obrigatória para os usuários usarem o app (você pode desligar em Mensagens › Confirmação do celular).</UiAlert>
        </ConfirmDialog>
    </SuperadminLayout>
</template>
