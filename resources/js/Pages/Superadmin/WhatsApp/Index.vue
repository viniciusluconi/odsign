<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { CircleAlert, CircleCheck, FileText, LayoutGrid, ListChecks, MessageCircle, Plug, Plus, RefreshCw, Route as RouteIcon, TriangleAlert } from '@/icons';
import SuperadminLayout from '@/Layouts/SuperadminLayout.vue';
import StatCard from '@/Components/StatCard.vue';
import ChannelFailures, { type FailedSend, type FailureFilters } from '@/Components/Superadmin/ChannelFailures.vue';
import PageTabs from '@/Components/Superadmin/PageTabs.vue';
import { useTabUrl } from '@/Components/Superadmin/useTabUrl';
import UiButton from '@/Components/ui/UiButton.vue';
import UiModal from '@/Components/ui/UiModal.vue';
import WaActionDrawer from '@/Components/Superadmin/WhatsApp/WaActionDrawer.vue';
import WaActions from '@/Components/Superadmin/WhatsApp/WaActions.vue';
import WaConnectionTab from '@/Components/Superadmin/WhatsApp/WaConnection.vue';
import WaJourneys from '@/Components/Superadmin/WhatsApp/WaJourneys.vue';
import WaOverview from '@/Components/Superadmin/WhatsApp/WaOverview.vue';
import WaTemplateDrawer from '@/Components/Superadmin/WhatsApp/WaTemplateDrawer.vue';
import WaTemplates from '@/Components/Superadmin/WhatsApp/WaTemplates.vue';
import type { WaAction, WaConnection, WaJourneys as WaJourneysData, WaKpis, WaTemplate, WaVariable } from '@/Components/Superadmin/WhatsApp/types';
import { relativeTime } from '@/lib/format';
import type { Paginated } from '@/types';

/**
 * Superadmin › WhatsApp: WhatsApp da plataforma (Cloud API da Meta), exclusivo do Superadmin. Contas e usuários
 * não conectam o próprio WhatsApp: todos os envios saem do número escolhido aqui. Tudo do canal num lugar só, com as
 * mesmas abas do SMS: Visão geral · Mensagens (o modelo de cada ação; ?tab=actions) · Modelos · Jornadas · Envios com
 * falha (?tab=falhas) · Conexão (credenciais, teste e webhook; ?tab=conexao, e o antigo Integrações › WhatsApp leva para
 * cá). As conversas ficam em Superadmin › Atendimento (a antiga aba Chat, cujo link redireciona para lá).
 */
const props = defineProps<{
    tab: string;
    connection: WaConnection;
    templates: WaTemplate[];
    actions: WaAction[];
    kpis: WaKpis;
    variables: WaVariable[];
    languages: { value: string; label: string }[];
    recommended: { name: string; label: string; category: string; exists: boolean }[];
    linkBase: string;
    trackBase: string;
    brandImage: string;
    relationshipNumberId: string | null;
    journeys: WaJourneysData;
    failures: Paginated<FailedSend>;
    failureFilters: FailureFilters;
    appName: string;
}>();

const tab = useTabUrl(props.tab, ['overview', 'actions', 'templates', 'journeys', 'falhas', 'conexao']);
const readyActions = computed(() => props.actions.filter((a) => a.ready).length);
const tabs = computed(() => [
    { key: 'overview', label: 'Visão geral', icon: LayoutGrid },
    { key: 'actions', label: 'Mensagens', icon: ListChecks, count: readyActions.value },
    { key: 'templates', label: 'Modelos', icon: FileText, count: props.kpis.templates },
    { key: 'journeys', label: 'Jornadas', icon: RouteIcon, tone: props.journeys.settings.enabled ? ('success' as const) : ('neutral' as const) },
    { key: 'falhas', label: 'Envios com falha', icon: TriangleAlert, count: props.kpis.failed || undefined },
    { key: 'conexao', label: 'Conexão', icon: Plug, tone: props.connection.configured ? (props.connection.last_test_ok === false || props.connection.snapshot.error ? ('danger' as const) : ('success' as const)) : ('neutral' as const) },
]);

const connectionCard = computed(() => {
    const c = props.connection;
    if (!c.configured) return { value: 'Não conectado', tone: 'muted' as const, detail: 'configure na aba Conexão', icon: CircleAlert };
    if (c.last_test_ok === false || c.snapshot.error) return { value: 'Com erro', tone: 'danger' as const, detail: c.snapshot.error || c.last_error || 'falha no último teste', icon: CircleAlert };
    return { value: 'Conectado', tone: 'success' as const, detail: c.snapshot.waba?.name ? `${c.snapshot.waba.name}${c.env ? ' · via .env' : ''}` : c.tested_at ? `testado ${relativeTime(c.tested_at)}` : 'ainda sem teste', icon: CircleCheck };
});
const sender = computed(() => props.connection.snapshot.numbers.find((n) => n.id === props.connection.phone_number_id));
const deliveredPct = computed(() => (props.kpis.month_total ? Math.round((props.kpis.delivered / props.kpis.month_total) * 100) : 0));
const plural = (n: number, one: string, many: string) => `${n} ${n === 1 ? one : many}`;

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
const confirmRecommended = ref(false);
const creating = ref(false);
function createRecommended() {
    router.post(route('superadmin.whatsapp.templates.recommended'), {}, {
        preserveScroll: true,
        onStart: () => (creating.value = true),
        onFinish: () => ((creating.value = false), (confirmRecommended.value = false)),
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
        <template #actions>
            <UiButton :loading="syncing" :disabled="!connection.configured" @click="sync"><RefreshCw :size="20" />Sincronizar</UiButton>
            <UiButton variant="primary" :disabled="!connection.configured" @click="openTemplate('create')"><Plus :size="20" />Novo modelo</UiButton>
        </template>

        <section v-if="!connection.configured" class="mb-6 flex flex-wrap items-start gap-5 rounded-lg border border-ink-100 bg-white p-4 sm:p-6">
            <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-full bg-accent-100 text-accent-600"><MessageCircle :size="24" /></span>
            <div class="min-w-[14rem] flex-1">
                <h2 class="text-xl font-semibold">Conecte o WhatsApp da plataforma</h2>
                <p class="mt-1 max-w-2xl text-sm text-ink-700">
                    Pela Cloud API da Meta, o {{ appName }} envia códigos de verificação (celular, senha e assinatura), convites com o link pessoal, lembretes e avisos de documento. É um único número da
                    plataforma: contas e usuários não conectam o próprio WhatsApp. A quantidade de envios de cada conta segue o plano.
                </p>
                <ol class="mt-3 list-decimal space-y-1 pl-5 text-sm text-ink-700">
                    <li>No Meta for Developers, crie um app do tipo Empresa e adicione o produto WhatsApp.</li>
                    <li>No Gerenciador de Negócios, crie um usuário do sistema, dê acesso ao app e à conta WhatsApp Business e gere um token permanente com whatsapp_business_management e whatsapp_business_messaging.</li>
                    <li>Cole o token, o ID da conta WhatsApp Business e o ID do número na aba Conexão e teste a conexão.</li>
                </ol>
                <UiButton variant="primary" class="mt-4" @click="tab = 'conexao'">Configurar a conexão</UiButton>
            </div>
        </section>

        <div class="mb-6 grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4">
            <StatCard label="Conexão com a Meta" :value="connectionCard.value" :detail="connectionCard.detail" :tone="connectionCard.tone" :icon="connectionCard.icon" />
            <StatCard label="Números conectados" :value="connection.snapshot.numbers.length" :detail="sender ? `envia por ${sender.display_phone_number}` : 'nenhum escolhido'" />
            <StatCard label="Modelos aprovados" :value="`${kpis.approved} de ${kpis.templates}`" :detail="kpis.pending ? `${kpis.pending} em análise na Meta` : 'nenhum em análise'" :tone="kpis.approved ? 'accent' : 'default'" />
            <StatCard
                label="Mensagens no mês"
                :value="kpis.month_total"
                :detail="kpis.month_total ? `${deliveredPct}% entregues · ${plural(kpis.failed, 'falha', 'falhas')}` : 'nenhum envio neste mês'"
                :tone="kpis.failed ? 'warning' : 'default'"
                :href="route('superadmin.whatsapp.index', { tab: 'falhas', period: 'month' })"
            />
        </div>

        <PageTabs v-model="tab" :tabs="tabs" label="WhatsApp" />

        <WaOverview
            v-if="tab === 'overview'"
            :connection="connection"
            :templates="templates"
            :actions="actions"
            :recommended="recommended"
            :relationship-number-id="relationshipNumberId"
            @tab="(t) => (tab = t)"
            @recommended="confirmRecommended = true"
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
            @recommended="confirmRecommended = true"
        />
        <WaActions v-else-if="tab === 'actions'" :actions="actions" :templates="templates" @configure="(a) => (configuring = a)" />
        <WaJourneys v-else-if="tab === 'journeys'" :journeys="journeys" :configured="connection.configured" @tab="(t) => (tab = t)" />
        <ChannelFailures v-else-if="tab === 'falhas'" :rows="failures" :filters="failureFilters" route-name="superadmin.whatsapp.index" provider="Meta" />
        <WaConnectionTab v-else :connection="connection" />

        <WaTemplateDrawer
            v-model:open="drawer"
            :mode="mode"
            :source="source"
            :variables="variables"
            :languages="languages"
            :link-base="linkBase"
            :track-base="trackBase"
            :brand-image="brandImage"
            :app-name="appName"
        />
        <WaActionDrawer v-model:open="actionOpen" :action="configuring" :templates="templates" :variables="variables" @create="((configuring = null), openTemplate('create'))" />

        <UiModal v-model:open="confirmRecommended" title="Criar modelos recomendados" size="md">
            <div class="space-y-3 text-sm">
                <p>Os modelos abaixo vão para a análise da Meta (de minutos a 24 h) e cada ação já fica configurada com o seu. Elas começam a enviar quando a Meta aprovar.</p>
                <ul class="divide-y divide-ink-100 rounded-sm border border-ink-100">
                    <li v-for="r in recommended" :key="r.name" class="flex items-center justify-between gap-3 px-3 py-2">
                        <span><span class="block font-medium">{{ r.label }}</span><span class="block font-mono text-xs text-ink-700">{{ r.name }}</span></span>
                        <span class="text-xs" :class="r.exists ? 'text-success-600' : 'text-ink-700'">{{ r.exists ? 'já existe' : r.category === 'AUTHENTICATION' ? 'autenticação' : r.category === 'MARKETING' ? 'marketing' : 'utilidade' }}</span>
                    </li>
                </ul>
                <p class="text-warning-600">Com o modelo de código aprovado, a confirmação do celular passa a ser obrigatória para os usuários usarem o app (você pode desligar em Mensagens › Confirmação do celular).</p>
            </div>
            <template #footer>
                <UiButton variant="ghost" @click="confirmRecommended = false">Cancelar</UiButton>
                <UiButton variant="primary" :loading="creating" :disabled="!missingRecommended" @click="createRecommended">{{ missingRecommended ? `Criar ${plural(missingRecommended, 'modelo', 'modelos')}` : 'Todos já existem' }}</UiButton>
            </template>
        </UiModal>
    </SuperadminLayout>
</template>
