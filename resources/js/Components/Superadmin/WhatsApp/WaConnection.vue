<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { ChevronDown, CircleAlert, CircleCheck, CircleMinus, Webhook } from '@/icons';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiSwitch from '@/Components/ui/UiSwitch.vue';
import UiTooltip from '@/Components/ui/UiTooltip.vue';
import { formatDateTime, relativeTime } from '@/lib/format';
import ConfirmDialog from '../ConfirmDialog.vue';
import { useConfirm } from '../useConfirm';
import UiCopyField from '@/Components/ui/UiCopyField.vue';
import { TONE_TEXT, type Tone } from '@/lib/tones';
import type { WaConnection } from './types';

/**
 * Aba Conexão do WhatsApp: as credenciais da Cloud API (antes em Integrações › WhatsApp), o teste e o webhook. Salvar e
 * testar usam as rotas de Integrações (mesma validação, cifra e máscara dos segredos). Desligar pede confirmação com o
 * que deixa de sair.
 */
const props = defineProps<{ connection: WaConnection }>();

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
                : 'Sem WhatsApp no .env deste servidor, nada mais sai pelo WhatsApp: códigos de confirmação, convites, lembretes e avisos dos envelopes de todas as contas e as respostas do Atendimento, até você ligar de novo.',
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
const health = computed((): { label: string; tone: Tone; detail: string; icon: typeof CircleCheck } => {
    const c = props.connection;
    if (!c.active) return c.env ? { label: 'Via .env', tone: 'neutral', detail: 'Desligada no painel; usando o .env', icon: CircleMinus } : { label: 'Desligada', tone: 'neutral', detail: 'Sem configuração ativa', icon: CircleMinus };
    if (c.last_test_ok) return { label: 'Ativa', tone: 'success', detail: `Testada ${relativeTime(c.tested_at)}`, icon: CircleCheck };
    if (c.last_test_ok === false) return { label: 'Com erro', tone: 'danger', detail: c.last_error || 'Falha no último teste', icon: CircleAlert };
    return { label: 'Não testada', tone: 'warning', detail: 'Ativa, mas ainda sem teste', icon: CircleMinus };
});

// ---------------------------------------------------------------- webhook
const webhookOk = computed(() => !!props.connection.webhook.last_event_at);
const subscribing = ref(false);
const subscribe = () => router.post(route('superadmin.whatsapp.subscribe'), {}, { preserveScroll: true, onStart: () => (subscribing.value = true), onFinish: () => (subscribing.value = false) });
/** Lista dos eventos do webhook (longa): recolhida até pedir. */
const showFields = ref(false);
</script>

<template>
    <!-- Duas colunas só do xl: no lg, com o menu lateral aberto, o formulário ficaria espremido. -->
    <div class="grid grid-cols-1 items-start gap-6 xl:grid-cols-3">
        <UiCard title="Credenciais" description="Um único WhatsApp da plataforma, usado por todas as contas: ninguém conecta o próprio." class="xl:col-span-2">
            <form id="wa-connection-form" class="space-y-4" @submit.prevent="submit">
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
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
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
                <div class="grid grid-cols-1 gap-3 border-t border-ink-100 pt-4 sm:grid-cols-2">
                    <UiInput id="wa-app" :model-value="form.credentials.app_id" label="ID do app (Meta for Developers)" inputmode="numeric" autocomplete="off" :error="err('app_id')" @update:model-value="(v) => set('app_id', v)" />
                    <UiInput id="wa-secret" :model-value="form.credentials.app_secret" label="Segredo do app" autocomplete="off" help="Confere a assinatura dos webhooks (X-Hub-Signature-256)." :error="err('app_secret')" @update:model-value="(v) => set('app_secret', v)" />
                </div>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <UiInput id="wa-verify" :model-value="form.credentials.verify_token" label="Token de verificação do webhook" autocomplete="off" help="Vazio: gerado ao salvar." :error="err('verify_token')" @update:model-value="(v) => set('verify_token', v)" />
                    <UiInput id="wa-version" :model-value="form.credentials.api_version" label="Versão da Graph API" placeholder="v27.0" :error="err('api_version')" @update:model-value="(v) => set('api_version', v)" />
                </div>
                <p class="text-xs text-ink-700">Segredos aparecem mascarados; para mantê-los, deixe o valor como está. Ficam cifrados no banco.</p>
            </form>
            <template #footer>
                <UiButton variant="primary" type="submit" form="wa-connection-form" :loading="form.processing">Salvar</UiButton>
            </template>
        </UiCard>

        <div class="space-y-6">
            <UiCard title="Saúde da conexão">
                <div class="flex items-start gap-3">
                    <component :is="health.icon" :size="20" class="shrink-0" :class="TONE_TEXT[health.tone]" />
                    <div class="min-w-0">
                        <p class="text-sm font-medium">{{ health.label }}</p>
                        <p class="text-sm break-words text-ink-700">{{ health.detail }}</p>
                        <p v-if="connection.tested_at" class="mt-1 text-xs text-ink-500">{{ formatDateTime(connection.tested_at) }}</p>
                    </div>
                </div>
                <div class="mt-4 space-y-2 border-t border-ink-100 pt-4">
                    <UiButton variant="secondary" class="w-full" :loading="testing" :disabled="form.isDirty" @click="test">Testar conexão</UiButton>
                    <p class="text-xs text-ink-700">{{ form.isDirty ? 'Salve antes de testar: o teste usa as credenciais salvas.' : 'Confere o token, a conta e o número e relê os números e os modelos na Meta.' }}</p>
                </div>
            </UiCard>

            <UiCard title="Webhook">
                <div class="mb-3 flex items-start gap-2 text-sm">
                    <component :is="webhookOk ? CircleCheck : CircleAlert" :size="18" class="mt-px shrink-0" :class="webhookOk ? 'text-success-600' : 'text-warning-600'" />
                    <p>
                        <span v-if="webhookOk" v-tooltip="formatDateTime(connection.webhook.last_event_at)">Último evento {{ relativeTime(connection.webhook.last_event_at) }}.</span><template v-else>Nenhum evento recebido ainda.</template
                        ><span v-if="connection.snapshot.subscribed === false" class="block text-xs text-warning-600">O app não está inscrito na conta WhatsApp Business.</span>
                    </p>
                </div>
                <div class="space-y-3">
                    <UiCopyField label="URL de retorno (callback)" :value="connection.webhook.url" what="Endereço" compact />
                    <UiCopyField label="Token de verificação" :value="connection.webhook.verify_token" what="Token" compact />
                </div>
                <UiButton v-if="connection.webhook.fields.length" variant="link" class="mt-3" :aria-expanded="showFields" @click="showFields = !showFields">
                    {{ showFields ? 'Ocultar os eventos' : `Ver os ${connection.webhook.fields.length} eventos do webhook` }}<ChevronDown :size="16" class="transition-transform" :class="{ 'rotate-180': showFields }" />
                </UiButton>
                <p v-if="showFields" class="mt-1 text-xs break-words text-ink-700">{{ connection.webhook.fields.join(', ') }}.</p>
                <UiTooltip :text="connection.configured ? null : 'Salve as credenciais e teste a conexão antes de configurar o webhook.'" class="mt-3 w-full">
                    <UiButton class="w-full" size="sm" :loading="subscribing" :disabled="!connection.configured" @click="subscribe"><Webhook :size="18" />{{ connection.app_ready ? 'Configurar automaticamente' : 'Inscrever o app na conta' }}</UiButton>
                </UiTooltip>
                <p v-if="!connection.app_ready" class="mt-2 text-xs text-ink-700">Com o ID e o segredo do app nas credenciais, o endereço e os eventos também são configurados na Meta por aqui.</p>
            </UiCard>
        </div>

        <ConfirmDialog v-model:request="confirmRequest" />
    </div>
</template>
