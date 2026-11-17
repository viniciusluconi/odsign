<script setup lang="ts">
import { computed, nextTick, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { CircleAlert, CircleCheck, History, LayoutGrid, ListChecks, MessageSquareText, Plug, RefreshCw, TriangleAlert } from '@/icons';
import SuperadminLayout from '@/Layouts/SuperadminLayout.vue';
import StatCard from '@/Components/StatCard.vue';
import ChannelFailures, { type FailedSend, type FailureFilters } from '@/Components/Superadmin/ChannelFailures.vue';
import PageTabs from '@/Components/Superadmin/PageTabs.vue';
import { useTabUrl } from '@/Components/Superadmin/useTabUrl';
import SmsActionDrawer from '@/Components/Superadmin/Sms/SmsActionDrawer.vue';
import SmsActions from '@/Components/Superadmin/Sms/SmsActions.vue';
import SmsConnection from '@/Components/Superadmin/Sms/SmsConnection.vue';
import SmsMessages from '@/Components/Superadmin/Sms/SmsMessages.vue';
import SmsOverview from '@/Components/Superadmin/Sms/SmsOverview.vue';
import { providerBalance, providerState, type SmsAction, type SmsFilters, type SmsKpis, type SmsMessage, type SmsProvider, type SmsVariable } from '@/Components/Superadmin/Sms/types';
import UiButton from '@/Components/ui/UiButton.vue';
import { formatTime, relativeTime } from '@/lib/format';
import type { Paginated } from '@/types';

/**
 * Superadmin › SMS: SMS da plataforma, exclusivo do Superadmin, com a SMS Mais como provedor principal e a Comtele
 * como reserva automática. Contas e usuários não conectam o próprio SMS: todos os envios saem daqui. A quantidade
 * de cada conta segue o plano. Tudo do canal num lugar só, com as mesmas abas do WhatsApp: Visão geral · Mensagens
 * (?tab=actions) · Histórico (?tab=messages) · Envios com falha (?tab=falhas) · Conexão (credenciais e webhook de cada
 * provedor; ?tab=conexao, e o antigo Integrações › SMS Mais e › Comtele leva para cá).
 */
const props = defineProps<{
    tab: string;
    providers: SmsProvider[];
    comteleApis: { value: string; label: string }[];
    stripAccents: boolean;
    actions: SmsAction[];
    messages: Paginated<SmsMessage>;
    filters: SmsFilters;
    kpis: SmsKpis;
    variables: SmsVariable[];
    examples: Record<string, string>;
    groups: Record<string, string>;
    failures: Paginated<FailedSend>;
    failureFilters: FailureFilters;
    appName: string;
}>();

const tab = useTabUrl(props.tab, ['overview', 'actions', 'messages', 'falhas', 'conexao']);
const readyActions = computed(() => props.actions.filter((a) => a.ready).length);
const usable = computed(() => props.providers.filter((p) => p.configured && p.enabled));
const anyKey = computed(() => props.providers.some((p) => p.has_key));
const tabs = computed(() => {
    const first = usable.value[0];
    const tone = !anyKey.value ? ('neutral' as const) : !first ? ('warning' as const) : providerState(first).tone === 'success' ? ('success' as const) : ('warning' as const);
    return [
        { key: 'overview', label: 'Visão geral', icon: LayoutGrid },
        { key: 'actions', label: 'Mensagens', icon: ListChecks, count: readyActions.value },
        { key: 'messages', label: 'Histórico', icon: History, count: props.kpis.uncertain || undefined },
        { key: 'falhas', label: 'Envios com falha', icon: TriangleAlert, count: props.kpis.failed || undefined },
        { key: 'conexao', label: 'Conexão', icon: Plug, tone },
    ];
});

const routeCard = computed(() => {
    const list = usable.value;
    if (!anyKey.value) return { value: 'Não conectado', tone: 'muted' as const, detail: 'conecte a SMS Mais ou a Comtele', icon: CircleAlert };
    if (!list.length) return { value: 'Nenhum pronto', tone: 'warning' as const, detail: 'ligue um provedor ou complete a configuração', icon: CircleAlert };
    // Em pausa, o provedor vai para o fim da ordem: o card mostra quem está enviando de fato.
    const paused = list.find((p) => p.paused);
    const sending = list.find((p) => !p.paused) ?? list[0];
    const rest = list.filter((p) => p.key !== sending.key).map((p) => p.label);
    return {
        value: sending.label,
        tone: paused ? ('warning' as const) : ('success' as const),
        detail: paused?.paused ? `${paused.label} em pausa até ${formatTime(paused.paused.until)}` : rest.length ? `reserva: ${rest.join(', ')}` : 'sem reserva',
        icon: paused ? CircleAlert : CircleCheck,
    };
});
const balanceCard = (key: string) => {
    const p = props.providers.find((x) => x.key === key);
    if (!p?.has_key) return { value: '—', detail: 'não conectado' };
    const extra = p.snapshot.sms !== null && p.snapshot.sms !== undefined ? `≈ ${p.snapshot.sms.toLocaleString('pt-BR')} SMS · ` : '';
    return { value: providerBalance(p), detail: p.snapshot.fetched_at ? `${extra}atualizado ${relativeTime(p.snapshot.fetched_at)}` : 'ainda não consultado' };
};
const deliveredPct = computed(() => (props.kpis.month_total ? Math.round((props.kpis.delivered / props.kpis.month_total) * 100) : 0));
const plural = (n: number, one: string, many: string) => `${n} ${n === 1 ? one : many}`;
const monthDetail = computed(() => {
    const k = props.kpis;
    if (!k.month_total) return 'nenhum envio neste mês';
    return `${plural(k.month_parts, 'parte', 'partes')} · ${deliveredPct.value}% entregues · ${plural(k.failed, 'falha', 'falhas')}${k.fallback ? ` · ${k.fallback} pela reserva` : ''}`;
});

const refreshing = ref(false);
const refresh = () => router.post(route('superadmin.sms.refresh'), {}, { preserveScroll: true, onStart: () => (refreshing.value = true), onFinish: () => (refreshing.value = false) });

const configuring = ref<SmsAction | null>(null);
const drawerOpen = computed({ get: () => !!configuring.value, set: (v) => !v && (configuring.value = null) });
/** Configurar um provedor: abre a aba Conexão no formulário dele. */
const focus = ref<string | null>(null);
function configure(key: string) {
    focus.value = null;
    tab.value = 'conexao';
    nextTick(() => (focus.value = key));
}
const primaryLimit = computed(() => {
    const [first, ...rest] = usable.value;
    return first?.max_chars ? { label: first.label, max: first.max_chars, fallback: rest.find((p) => p.max_chars === null)?.label ?? null } : null;
});
</script>

<template>
    <Head title="SMS" />
    <SuperadminLayout title="SMS">
        <template #actions>
            <UiButton :loading="refreshing" :disabled="!anyKey" @click="refresh"><RefreshCw :size="20" />Atualizar saldos</UiButton>
        </template>

        <section v-if="!anyKey" class="mb-6 flex flex-wrap items-start gap-5 rounded-lg border border-ink-100 bg-white p-4 sm:p-6">
            <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-full bg-accent-100 text-accent-600"><MessageSquareText :size="24" /></span>
            <div class="min-w-[14rem] flex-1">
                <h2 class="text-xl font-semibold">Conecte o SMS da plataforma</h2>
                <p class="mt-1 max-w-2xl text-sm text-ink-700">
                    O {{ appName }} envia o código do cadastro público, códigos de confirmação e de recuperação de senha, convites e avisos de documento (forma de envio SMS) e os lembretes de cobrança pela SMS Mais, com a Comtele como reserva
                    automática. É uma única conta da plataforma: contas e usuários não conectam o próprio SMS. A quantidade de envios de cada conta segue o plano.
                </p>
                <ol class="mt-3 list-decimal space-y-1 pl-5 text-sm text-ink-700">
                    <li>No painel da SMS Mais, copie o token em Configurações › API; cole na aba Conexão, em SMS Mais, salve e teste (o teste traz o saldo).</li>
                    <li>Na Comtele (Painel Novo), gere a chave em Configurações › Chaves de API; cole na aba Conexão, em Comtele, teste e escolha a rota na Visão geral.</li>
                    <li>Cadastre a URL do webhook de cada provedor e ligue as mensagens.</li>
                </ol>
                <div class="mt-4 flex flex-wrap gap-3">
                    <UiButton v-for="p in providers" :key="p.key" :variant="p.position === 1 ? 'primary' : 'secondary'" @click="configure(p.key)">Configurar {{ p.label }}</UiButton>
                </div>
            </div>
        </section>

        <div class="mb-6 grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4">
            <StatCard label="Ordem de envio" :value="routeCard.value" :detail="routeCard.detail" :tone="routeCard.tone" :icon="routeCard.icon" />
            <StatCard label="Saldo SMS Mais" :value="balanceCard('smsmais').value" :detail="balanceCard('smsmais').detail" />
            <StatCard label="Saldo Comtele" :value="balanceCard('comtele').value" :detail="balanceCard('comtele').detail" />
            <StatCard label="SMS no mês" :value="kpis.month_total" :detail="monthDetail" :tone="kpis.failed || kpis.uncertain ? 'warning' : 'default'" :href="route('superadmin.sms.index', { tab: 'falhas', period: 'month' })" />
        </div>

        <PageTabs v-model="tab" :tabs="tabs" label="SMS" />

        <SmsOverview v-if="tab === 'overview'" :providers="providers" :actions="actions" :strip-accents="stripAccents" @tab="(t) => (tab = t)" @configure="(p) => configure(p.key)" />
        <SmsActions v-else-if="tab === 'actions'" :actions="actions" @configure="(a) => (configuring = a)" />
        <SmsMessages v-else-if="tab === 'messages'" :messages="messages" :filters="filters" :actions="actions" :providers="providers" :kpis="kpis" />
        <ChannelFailures v-else-if="tab === 'falhas'" :rows="failures" :filters="failureFilters" route-name="superadmin.sms.index" provider="provedor" />
        <SmsConnection v-else :providers="providers" :apis="comteleApis" :focus="focus" />

        <SmsActionDrawer v-model:open="drawerOpen" :action="configuring" :variables="variables" :examples="examples" :strip-accents="stripAccents" :limit="primaryLimit" />
    </SuperadminLayout>
</template>
