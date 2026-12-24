<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { ChevronDown, CircleAlert, CircleCheck, MessageCircle, QrCode, Webhook } from '@/icons';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiSegmented from '@/Components/ui/UiSegmented.vue';
import UiSwitch from '@/Components/ui/UiSwitch.vue';
import UiTooltip from '@/Components/ui/UiTooltip.vue';
import { formatDateTime, relativeTime } from '@/lib/format';
import ConfirmDialog from '@/Components/ConfirmDialog.vue';
import { useConfirm } from '@/composables/useConfirm';
import UiCopyField from '@/Components/ui/UiCopyField.vue';
import IntegrationHealth from '../IntegrationHealth.vue';
import WaMetaConnection from './WaMetaConnection.vue';
import WaQrConnection from './WaQrConnection.vue';
import type { WaConnection, WaMethod, WaQrConnection as WaQr } from './types';

/**
 * Aba Conexão do WhatsApp: as credenciais da Cloud API (antes em Integrações › WhatsApp), o teste e o webhook. Salvar e
 * testar usam as rotas de Integrações (mesma validação, cifra e máscara dos segredos). Desligar pede confirmação com o
 * que deixa de sair.
 *
 * Método de conexão (15/12/2026), um por vez: a Cloud API da Meta ou um número comum conectado por QR Code (WAHA). Os
 * cartões escolhem o que ver; trocar o método em uso pede confirmação.
 *
 * A Cloud API se conecta de duas formas (24/12/2026): Manual, com as credenciais coladas aqui, ou Pela tela da Meta
 * (WaMetaConnection). As duas gravam as mesmas credenciais; a escolha só muda o que a aba mostra.
 */
const props = defineProps<{ connection: WaConnection; qr: WaQr; method: WaMethod }>();

const view = ref<WaMethod>(props.method);
watch(
    () => props.method,
    (m) => (view.value = m),
);
const METHODS: { value: WaMethod; label: string; detail: string; icon: typeof QrCode }[] = [
    { value: 'cloud', label: 'Cloud API da Meta', detail: 'Oficial, com os modelos aprovados pela Meta, botões e a assinatura pelo WhatsApp.', icon: MessageCircle },
    { value: 'qr', label: 'QR Code (número comum)', detail: 'As mesmas mensagens como mensagens comuns, por um número conectado pelo QR Code. Sem a assinatura pelo WhatsApp.', icon: QrCode },
];
const how = ref(props.connection.meta.in_use || props.connection.meta.choices ? 'meta' : 'manual');
const HOW = [
    { value: 'manual', label: 'Manual' },
    { value: 'meta', label: 'Pela tela da Meta' },
];
function useMethod(m: WaMethod) {
    ask({
        title: m === 'qr' ? 'Enviar pelo número do QR Code?' : 'Voltar para a Cloud API da Meta?',
        body:
            m === 'qr'
                ? [
                      'Códigos, convites, lembretes e avisos de todas as contas passam a sair como mensagens comuns pelo número conectado. A assinatura pelo WhatsApp deixa de ser oferecida e os envelopes com ela recebem o convite com o link.',
                      'Os Termos do WhatsApp não autorizam o uso automatizado de um número comum: ele pode ser banido. Os códigos que não saírem pelo número vão pela Cloud API, se estiver pronta, ou por SMS.',
                  ]
                : ['As mensagens voltam a sair pelos modelos da Cloud API da Meta. O número do QR Code continua conectado.'],
        confirm: m === 'qr' ? 'Usar o QR Code' : 'Usar a Cloud API',
        run: (done) => router.put(route('superadmin.whatsapp.qr.update'), { active: m === 'qr' }, { preserveScroll: true, onFinish: done }),
    });
}

const form = useForm<{ active: boolean; credentials: Record<string, string | null> }>({ active: false, credentials: {} });
watch(
    () => props.connection,
    (c) => {
        form.defaults({ active: c.active, credentials: { ...c.credentials } });
        form.reset();
        form.clearErrors();
    },
    { immediate: true },
);
const err = (k: string) => (form.errors as Record<string, string | undefined>)[`credentials.${k}`];
const set = (k: string, v: string | number | null | undefined) => (form.credentials = { ...form.credentials, [k]: v === null || v === undefined ? null : String(v) });

const save = (done?: () => void) => form.put(route('superadmin.integrations.update', 'whatsapp'), { preserveScroll: true, onFinish: () => done?.() });
// Desligar no painel é a única mudança que para os envios na hora: confirma (ConfirmDialog) com o impacto escrito.
const { request: confirmRequest, ask } = useConfirm();
function submit() {
    if (!props.connection.active || form.active) return save();
    ask({
        title: 'Desligar o WhatsApp no painel?',
        body: [
            props.connection.env_available
                ? 'As credenciais desta tela deixam de valer e o envio volta para o WhatsApp do .env deste servidor (outra conta ou outro número, se ele for diferente).'
                : 'Sem WhatsApp no .env deste servidor, nada mais sai pelo WhatsApp: códigos de confirmação, convites, lembretes e avisos dos envelopes de todas as contas, até você ligar de novo.',
            'As credenciais continuam salvas; para voltar, ligue de novo e salve.',
        ],
        confirm: 'Desligar',
        danger: true,
        run: (done) => save(done),
    });
}
const activeHelp = computed(() =>
    form.active ? 'Usa as credenciais abaixo no lugar do .env.' : props.connection.env_available ? 'Desligada: usa o WhatsApp do .env deste servidor.' : 'Desligada: não há WhatsApp no .env deste servidor.',
);

const testing = ref(false);
const test = () => router.post(route('superadmin.integrations.test', 'whatsapp'), {}, { preserveScroll: true, onStart: () => (testing.value = true), onFinish: () => (testing.value = false) });

// ---------------------------------------------------------------- webhook
const webhookOk = computed(() => !!props.connection.webhook.last_event_at);
/** Endereço de outro sistema posto no número: a situação dos envios não chega aqui. */
const overriddenBy = computed(() => {
    const url = props.connection.snapshot.numbers?.find((n) => n.id === props.connection.phone_number_id)?.webhook_configuration?.phone_number;
    return url && url !== props.connection.webhook.url ? url : null;
});
const subscribing = ref(false);
const subscribe = () => router.post(route('superadmin.whatsapp.subscribe'), {}, { preserveScroll: true, onStart: () => (subscribing.value = true), onFinish: () => (subscribing.value = false) });
/** Lista dos eventos do webhook (longa): recolhida até pedir. */
const showFields = ref(false);
</script>

<template>
    <div class="space-y-6">
        <UiCard title="Método de conexão" description="Um por vez: todas as mensagens do WhatsApp saem pelo método em uso.">
            <div class="ods-choice-grid" role="radiogroup" aria-label="Método de conexão">
                <label v-for="m in METHODS" :key="m.value" class="ods-choice-card">
                    <input v-model="view" type="radio" name="wa-method" :value="m.value" class="ods-radio-input" />
                    <span class="ods-choice-card-icon" aria-hidden="true"><component :is="m.icon" :size="20" /></span>
                    <span class="ods-choice-card-text">
                        <span class="ods-choice-card-title">{{ m.label }}{{ method === m.value ? ' · em uso' : '' }}</span>
                        <span class="ods-choice-card-detail">{{ m.detail }}</span>
                    </span>
                </label>
            </div>
            <template v-if="view !== method" #footer>
                <UiTooltip :text="view === 'qr' && !qr.paired ? 'Conecte o número pelo QR Code antes.' : null">
                    <UiButton variant="primary" :disabled="view === 'qr' && !qr.paired" @click="useMethod(view)">{{ view === 'qr' ? 'Usar o QR Code' : 'Usar a Cloud API' }}</UiButton>
                </UiTooltip>
            </template>
        </UiCard>

    <WaQrConnection v-if="view === 'qr'" :qr="qr" />
    <!-- Duas colunas só do xl: no lg, com o menu lateral aberto, o formulário ficaria espremido. -->
    <div v-else class="grid grid-cols-1 items-start gap-6 xl:grid-cols-3">
        <div class="space-y-6 xl:col-span-2">
        <UiSegmented v-model="how" :options="HOW" label="Como conectar a Cloud API" />
        <WaMetaConnection v-if="how === 'meta'" :connection="connection" />
        <UiCard v-else title="Credenciais" description="Um único WhatsApp da plataforma, usado por todas as contas: ninguém conecta o próprio.">
            <form id="wa-connection-form" class="space-y-6" @submit.prevent="submit">
                <UiSwitch v-model="form.active" label="Ativa no painel" :description="activeHelp" />
                <UiInput
                    id="wa-token"
                    :model-value="form.credentials.token"
                    label="Token de acesso (usuário do sistema)"
                    placeholder="EAAG..."
                    autocomplete="off"
                    help="Token permanente do Gerenciador de Negócios da Meta, com whatsapp_business_management e whatsapp_business_messaging (e business_management)."
                    :error="err('token')"
                    @update:model-value="(v) => set('token', v)"
                />
                <div class="grid grid-cols-1 gap-x-4 gap-y-6 sm:grid-cols-2">
                    <UiInput id="wa-waba" :model-value="form.credentials.waba_id" label="ID da conta WhatsApp Business" inputmode="numeric" autocomplete="off" :error="err('waba_id')" @update:model-value="(v) => set('waba_id', v)" />
                    <UiInput
                        id="wa-phone"
                        :model-value="form.credentials.phone_number_id"
                        label="ID do número que envia"
                        inputmode="numeric"
                        autocomplete="off"
                        help="Depois do teste, troque o número em Visão geral › Números conectados."
                        :error="err('phone_number_id')"
                        @update:model-value="(v) => set('phone_number_id', v)"
                    />
                </div>
                <div class="grid grid-cols-1 gap-x-4 gap-y-6 border-t border-outline-variant pt-6 sm:grid-cols-2">
                    <UiInput id="wa-app" :model-value="form.credentials.app_id" label="ID do app (Meta for Developers)" inputmode="numeric" autocomplete="off" :error="err('app_id')" @update:model-value="(v) => set('app_id', v)" />
                    <UiInput id="wa-secret" :model-value="form.credentials.app_secret" label="Segredo do app" autocomplete="off" help="Confere a assinatura dos webhooks (X-Hub-Signature-256)." :error="err('app_secret')" @update:model-value="(v) => set('app_secret', v)" />
                </div>
                <div class="grid grid-cols-1 gap-x-4 gap-y-6 sm:grid-cols-2">
                    <UiInput id="wa-verify" :model-value="form.credentials.verify_token" label="Token de verificação do webhook" autocomplete="off" help="Vazio: gerado ao salvar." :error="err('verify_token')" @update:model-value="(v) => set('verify_token', v)" />
                    <UiInput id="wa-version" :model-value="form.credentials.api_version" label="Versão da Graph API" placeholder="v27.0" :error="err('api_version')" @update:model-value="(v) => set('api_version', v)" />
                </div>
                <p class="text-xs text-on-surface-variant">Segredos aparecem mascarados; para mantê-los, deixe o valor como está. Ficam cifrados no banco.</p>
            </form>
            <template #footer>
                <UiButton variant="primary" type="submit" form="wa-connection-form" :loading="form.processing">Salvar</UiButton>
            </template>
        </UiCard>
        </div>

        <div class="space-y-6">
            <UiCard title="Saúde da conexão">
                <IntegrationHealth :state="connection" />
                <div class="mt-6 space-y-4 border-t border-outline-variant pt-6">
                    <UiTooltip :text="form.isDirty ? 'Salve antes de testar: o teste usa as credenciais salvas.' : null">
                        <UiButton variant="secondary" :loading="testing" :disabled="form.isDirty" @click="test">Testar conexão</UiButton>
                    </UiTooltip>
                    <p class="text-xs text-on-surface-variant">{{ form.isDirty ? 'Salve antes de testar: o teste usa as credenciais salvas.' : 'Confere o token, a conta e o número e relê os números e os modelos na Meta.' }}</p>
                </div>
            </UiCard>

            <UiCard title="Webhook">
                <div class="mb-4 flex items-start gap-2 text-sm">
                    <component :is="webhookOk ? CircleCheck : CircleAlert" :size="18" class="mt-px shrink-0" :class="webhookOk ? 'text-success-600' : 'text-warning-600'" />
                    <p>
                        <span v-if="webhookOk" v-tooltip="formatDateTime(connection.webhook.last_event_at)">Último evento {{ relativeTime(connection.webhook.last_event_at) }}.</span><template v-else>Nenhum evento recebido ainda.</template
                        ><span v-if="connection.snapshot.subscribed === false" class="block text-xs text-warning-600">O app não está inscrito na conta WhatsApp Business.</span>
                        <span v-if="overriddenBy" class="block text-xs break-all text-warning-600">Os eventos deste número vão para {{ overriddenBy }}, e não para o ODSign. Configure de novo para trazê-los de volta.</span>
                    </p>
                </div>
                <div class="space-y-4">
                    <UiCopyField label="URL de retorno (callback)" :value="connection.webhook.url" what="Endereço" compact />
                    <UiCopyField label="Token de verificação" :value="connection.webhook.verify_token" what="Token" compact />
                </div>
                <UiButton v-if="connection.webhook.fields.length" variant="ghost" size="sm" class="mt-3 -ml-3" :aria-expanded="showFields" @click="showFields = !showFields">
                    {{ showFields ? 'Ocultar os eventos' : `Ver os ${connection.webhook.fields.length} eventos do webhook` }}<ChevronDown :size="18" class="transition-transform" :class="{ 'rotate-180': showFields }" />
                </UiButton>
                <p v-if="showFields" class="mt-1 text-xs break-words text-on-surface-variant">{{ connection.webhook.fields.join(', ') }}.</p>
                <UiTooltip :text="connection.configured ? null : 'Salve as credenciais e teste a conexão antes de configurar o webhook.'" class="mt-4">
                    <UiButton :loading="subscribing" :disabled="!connection.configured" @click="subscribe"><Webhook :size="18" />{{ connection.app_ready ? 'Configurar automaticamente' : 'Inscrever o app na conta' }}</UiButton>
                </UiTooltip>
                <p v-if="!connection.app_ready" class="mt-2 text-xs text-on-surface-variant">Com o ID e o segredo do app nas credenciais, o endereço e os eventos também são configurados na Meta por aqui.</p>
            </UiCard>
        </div>

    </div>

        <ConfirmDialog v-model:request="confirmRequest" />
    </div>
</template>
