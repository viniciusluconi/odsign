<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import { Ban, CircleCheck, FileText, Inbox, Mail, Plug, RefreshCw, SquarePen, TriangleAlert } from '@/icons';
import SuperadminLayout from '@/Layouts/SuperadminLayout.vue';
import StatCard from '@/Components/StatCard.vue';
import StatGrid from '@/Components/Superadmin/StatGrid.vue';
import PageTabs from '@/Components/ui/UiPageTabs.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiEmptyState from '@/Components/ui/UiEmptyState.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import { useTabUrl } from '@/Components/Superadmin/useTabUrl';
import { useFeature } from '@/composables/useFeature';
import MailClient from '@/Components/Superadmin/Email/MailClient.vue';
import MailCompose from '@/Components/Superadmin/Email/MailCompose.vue';
import MailLibrary from '@/Components/Superadmin/Email/MailLibrary.vue';
import MailSuppressions from '@/Components/Superadmin/Email/MailSuppressions.vue';
import type { ComposeSeed, MailLibrary as Library, MailOverview } from '@/Components/Superadmin/Email/types';
import { formatDateTime } from '@/lib/format';
import { http, HttpError } from '@/lib/http';
import { toast } from '@/lib/toast';

/**
 * Superadmin › E-mail: a caixa da plataforma (noreply@, com o suporte@ e o contato@) pela Mail API da Hostinger.
 * Abas: Caixa de entrada (cliente de e-mail com escrever, responder, encaminhar, anexos, seleção e ações rápidas) ·
 * Entregabilidade · Bloqueados · Assinaturas e modelos · Configuração (token da Mail API e webhook; exige Integrações).
 */
const props = defineProps<{ overview: MailOverview }>();
const { has } = useFeature();
const canConnect = computed(() => has('superadmin.integrations'));
const ov = ref<MailOverview>(props.overview);
const tab = useTabUrl('caixa', ['caixa', 'entregabilidade', 'bloqueados', 'biblioteca', 'configuracao']);
const tabs = computed(() => [
    { key: 'caixa', label: 'Caixa de entrada', icon: Inbox },
    { key: 'entregabilidade', label: 'Entregabilidade', icon: CircleCheck },
    { key: 'bloqueados', label: 'Bloqueados', icon: Ban, count: ov.value.suppressed || undefined },
    { key: 'biblioteca', label: 'Assinaturas e modelos', icon: FileText },
    { key: 'configuracao', label: 'Configuração', icon: Plug, tone: ov.value.connected ? ('success' as const) : ('warning' as const) },
]);
const library = ref<Library | null>(null);
const compose = ref<ComposeSeed | null>(null);
const client = ref<InstanceType<typeof MailClient> | null>(null);
onMounted(async () => {
    try {
        library.value = await http<Library>(route('superadmin.email.library'));
    } catch {
        library.value = null;
    }
});
async function refreshOverview() {
    try {
        ov.value = await http<MailOverview>(route('superadmin.email.overview'));
    } catch {
        // A próxima visita traz os números.
    }
}
const token = ref('');
const fromName = ref('ODSign');
const connecting = ref(false);
async function connect() {
    connecting.value = true;
    try {
        const r = await http<{ address: string }>(route('superadmin.email.connect'), 'POST', { api_token: token.value.trim(), from_name: fromName.value.trim() || null });
        toast(`Caixa ${r.address} conectada.`);
        token.value = '';
        await refreshOverview();
    } catch (e) {
        toast(e instanceof HttpError ? e.message : 'Não foi possível conectar.', 'error');
    } finally {
        connecting.value = false;
    }
}
const syncing = ref(false);
async function syncNow() {
    syncing.value = true;
    try {
        const r = await http<{ processed?: number; bounces?: number; skipped?: string }>(route('superadmin.email.sync'), 'POST');
        toast(r.skipped ? 'Leitura já em andamento.' : `${r.processed ?? 0} mensagens lidas, ${r.bounces ?? 0} devoluções.`);
        await refreshOverview();
    } catch (e) {
        toast(e instanceof HttpError ? e.message : 'Não foi possível ler a caixa.', 'error');
    } finally {
        syncing.value = false;
    }
}
async function recreateWebhook() {
    try {
        await http(route('superadmin.email.webhook'), 'POST');
        toast('Webhook criado na caixa.');
        await refreshOverview();
    } catch (e) {
        toast(e instanceof HttpError ? e.message : 'Não foi possível criar o webhook.', 'error');
    }
}
function sent() {
    compose.value = null;
    client.value?.reload();
}
</script>

<template>
    <Head title="E-mail" />
    <SuperadminLayout title="E-mail">
        <template v-if="ov.connected" #actions>
            <UiButton @click="compose = { mode: 'new' }"><SquarePen :size="20" />Escrever</UiButton>
        </template>
        <PageTabs v-model="tab" :tabs="tabs" label="Seções do e-mail" />

        <template v-if="tab === 'caixa'">
            <MailClient v-if="ov.connected" ref="client" @compose="(s) => (compose = s)" />
            <UiEmptyState v-else title="Conecte a API de e-mail da Hostinger" description="A caixa é lida e os e-mails saem pela Mail API da caixa noreply@odsign.com.br, com o suporte@ e o contato@.">
                <UiButton v-if="canConnect" @click="tab = 'configuracao'">Conectar</UiButton>
            </UiEmptyState>
        </template>

        <div v-else-if="tab === 'entregabilidade'" class="flex flex-col gap-5">
            <StatGrid>
                <StatCard label="Devoluções em 30 dias" :value="ov.bounces" :tone="ov.bounces ? 'danger' : 'success'" :icon="TriangleAlert" detail="e-mails que voltaram" />
                <StatCard label="Endereços bloqueados" :value="ov.suppressed" :tone="ov.suppressed ? 'warning' : undefined" :icon="Ban" detail="não recebem até liberar" />
                <StatCard label="Atendimento por e-mail" :value="ov.inbound.support ?? 0" :icon="Mail" detail="mensagens para suporte@ e contato@ em 30 dias" />
                <StatCard label="Envio" :value="ov.connected ? (ov.enabled ? 'Mail API' : 'Desligado') : 'SMTP'" :tone="ov.connected && ov.enabled ? 'success' : 'warning'" :icon="Plug" :detail="ov.smtpFallback ? 'com o SMTP de reserva' : 'sem reserva'" />
            </StatGrid>
            <div class="rounded-2xl border border-ink-100 bg-white p-5 text-sm">
                <h3 class="mb-3 text-base font-medium">Como os e-mails estão funcionando</h3>
                <ul class="flex flex-col gap-2 text-ink-700">
                    <li><strong class="text-ink-900">Envio:</strong> {{ ov.connected ? `pela Mail API da caixa ${ov.address}${ov.smtpFallback ? ', com o SMTP de reserva (também para os e-mails com Reply-To do remetente do documento)' : ''}.` : 'pelo SMTP/SES da integração E-mail.' }}</li>
                    <li><strong class="text-ink-900">Devoluções:</strong> {{ ov.webhook ? 'webhook ativo' : 'sem webhook (só a leitura de 10 em 10 minutos)' }}{{ ov.inbox.lastRunAt ? ` · última leitura ${formatDateTime(ov.inbox.lastRunAt)}` : '' }}. Devolução permanente bloqueia o endereço; temporárias, a partir da terceira em 7 dias.</li>
                    <li><strong class="text-ink-900">Descadastro:</strong> os avisos ao remetente (concluído, recusado, visualizado) levam o link "Parar de receber este aviso por e-mail".</li>
                </ul>
            </div>
        </div>

        <MailSuppressions v-else-if="tab === 'bloqueados'" @changed="refreshOverview" />

        <MailLibrary v-else-if="tab === 'biblioteca'" :library="library" @saved="(l) => (library = l)" />

        <div v-else class="flex max-w-2xl flex-col gap-5">
            <div class="rounded-2xl border border-ink-100 bg-white p-5">
                <h3 class="text-base font-medium">Mail API da Hostinger</h3>
                <p class="mt-1 text-sm text-ink-700">{{ ov.connected ? `Conectada à caixa ${ov.address}.` : 'Não conectada.' }} {{ ov.webhook ? 'Webhook ativo.' : '' }}</p>
                <template v-if="canConnect">
                    <div class="mt-4 grid gap-3 sm:grid-cols-2">
                        <UiInput v-model="token" label="Token da API de e-mail" type="password" autocomplete="off" :help="ov.connected ? 'Cole um novo token para trocar a caixa ou renovar o acesso.' : 'hPanel › E-mails › odsign.com.br › Agentic mail › API › Create API token.'" />
                        <UiInput v-model="fromName" label="Nome do remetente" />
                    </div>
                    <div class="mt-4 flex flex-wrap gap-2">
                        <UiButton :loading="connecting" :disabled="!token.trim()" @click="connect">{{ ov.connected ? 'Trocar token' : 'Conectar' }}</UiButton>
                        <UiButton v-if="ov.connected" variant="secondary" :loading="syncing" @click="syncNow"><RefreshCw :size="16" />Ler caixa agora</UiButton>
                        <UiButton v-if="ov.connected" variant="secondary" @click="recreateWebhook">{{ ov.webhook ? 'Recriar webhook' : 'Criar webhook' }}</UiButton>
                    </div>
                </template>
                <p v-else class="mt-3 text-sm text-ink-700">Só quem tem acesso às Integrações conecta a caixa.</p>
            </div>
            <div class="rounded-2xl border border-ink-100 bg-white p-5 text-sm text-ink-700">
                Para os e-mails do ODSign saírem pela API, escolha <strong class="text-ink-900">Hostinger (Mail API)</strong> em
                <Link :href="route('superadmin.integrations.index', { tab: 'mail' })" class="font-medium text-ink-900 underline">Integrações › E-mail</Link>
                e ative. O SMTP preenchido lá fica de reserva.
            </div>
        </div>

        <MailCompose v-if="compose" :seed="compose" :address="ov.address" :library="library" @sent="sent" @close="compose = null" />
    </SuperadminLayout>
</template>
