<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { CircleAlert, CircleCheck, Pause, QrCode, Smartphone } from '@/icons';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import UiDetail from '@/Components/ui/UiDetail.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiModal from '@/Components/ui/UiModal.vue';
import UiPhoneInput from '@/Components/ui/UiPhoneInput.vue';
import UiSpinner from '@/Components/ui/UiSpinner.vue';
import ConfirmDialog from '@/Components/ConfirmDialog.vue';
import { useConfirm } from '@/composables/useConfirm';
import { formatDateTime, relativeTime } from '@/lib/format';
import { http, HttpError } from '@/lib/http';
import type { WaQrConnection } from './types';

/**
 * WhatsApp por QR Code (WAHA, 15/12/2026), na aba Conexão: o número conectado e o freio (bloqueio temporário e cota do
 * WhatsApp), conectar pelo QR Code ou pelo código de pareamento, desconectar, a configuração do WAHA com os limites e os
 * cuidados para não perder o número. Conectar e a situação vão por JSON (o QR Code troca a cada ~20 s e é relido a cada
 * 5 s até conectar); salvar, retomar e desconectar voltam para a página.
 */
const props = defineProps<{ qr: WaQrConnection }>();

const connected = computed(() => props.qr.status === 'WORKING');

// ---------------------------------------------------------------- configuração
type QrSettingsForm = { api_url: string; api_key: string; session: string; webhook_url: string; hourly_limit: number | string; daily_limit: number | string; min_interval: number | string };
const settings = useForm<QrSettingsForm>({ api_url: '', api_key: '', session: '', webhook_url: '', hourly_limit: '', daily_limit: '', min_interval: '' });
watch(
    () => props.qr.settings,
    (s) => {
        settings.defaults({ api_url: s.api_url, api_key: s.api_key ?? '', session: s.session, webhook_url: s.webhook_url ?? '', hourly_limit: s.hourly_limit, daily_limit: s.daily_limit, min_interval: s.min_interval });
        settings.reset();
        settings.clearErrors();
    },
    { immediate: true },
);
/** Endereço padrão do contêiner (no script: `//` literal num atributo do template quebra o vue-tsc). */
const WAHA_URL = 'http://waha:3000';
const save = () => settings.put(route('superadmin.whatsapp.qr.update'), { preserveScroll: true });

// ---------------------------------------------------------------- conectar
const connecting = ref(false);
const starting = ref(false);
const image = ref<string | null>(null);
const live = ref<WaQrConnection | null>(null);
const connectError = ref<string | null>(null);
let timer: ReturnType<typeof setTimeout> | undefined;

type StatusResponse = { connection: WaQrConnection; qr: string | null };
function apply(res: StatusResponse) {
    live.value = res.connection;
    image.value = res.qr ?? (res.connection.status === 'SCAN_QR_CODE' ? image.value : null);
    if (res.connection.status === 'WORKING') {
        stop();
        connecting.value = false;
        router.reload({ only: ['qr', 'actions', 'method'] });
    }
}
function poll() {
    timer = setTimeout(async () => {
        try {
            apply(await http<StatusResponse>(route('superadmin.whatsapp.qr.status')));
        } catch (e) {
            connectError.value = e instanceof HttpError ? e.message : 'Não foi possível ler a situação.';
        }
        if (connecting.value) poll();
    }, 5000);
}
function stop() {
    clearTimeout(timer);
    timer = undefined;
}
async function connect() {
    connecting.value = true;
    starting.value = true;
    connectError.value = null;
    image.value = null;
    pairing.value = null;
    try {
        apply(await http<StatusResponse>(route('superadmin.whatsapp.qr.start'), 'POST'));
        if (connecting.value) poll();
    } catch (e) {
        connectError.value = e instanceof HttpError ? e.message : 'Não foi possível iniciar a conexão.';
    } finally {
        starting.value = false;
    }
}
watch(connecting, (open) => {
    if (!open) stop();
});
onBeforeUnmount(stop);

// Código de pareamento: no celular, Dispositivos conectados › Conectar com número de telefone.
const phone = ref<string | null>('');
const pairing = ref<string | null>(null);
const requesting = ref(false);
async function requestCode() {
    requesting.value = true;
    connectError.value = null;
    try {
        pairing.value = (await http<{ code: string }>(route('superadmin.whatsapp.qr.code'), 'POST', { phone: phone.value })).code;
    } catch (e) {
        connectError.value = e instanceof HttpError ? e.message : 'Não foi possível gerar o código.';
    } finally {
        requesting.value = false;
    }
}

// ---------------------------------------------------------------- desconectar e retomar
const { request: confirmRequest, ask } = useConfirm();
function logout() {
    ask({
        title: 'Desconectar o número?',
        body: [
            'O WhatsApp sai deste número no WAHA e no celular (Dispositivos conectados), e as mensagens voltam para a Cloud API da Meta.',
            'Para usar o QR Code de novo, é preciso ler o QR Code outra vez. Evite desconectar e conectar várias vezes: isso conta contra o número.',
        ],
        confirm: 'Desconectar',
        danger: true,
        run: (done) => router.post(route('superadmin.whatsapp.qr.logout'), {}, { preserveScroll: true, onFinish: done }),
    });
}
const resume = () => router.post(route('superadmin.whatsapp.qr.resume'), {}, { preserveScroll: true });

const capping = computed(() => {
    const c = props.qr.capping;
    if (!c?.totalQuota) return null;
    return `${c.usedQuota ?? 0} de ${c.totalQuota}${c.cappingStatus && c.cappingStatus !== 'NONE' ? ` · ${c.cappingStatus === 'CAPPED' ? 'cota atingida' : 'aviso do WhatsApp'}` : ''}`;
});

/** Cuidados com evidência (WAHA e WhatsApp) para não perder o número. */
const CARE = [
    'Use um número só para o ODSign, antigo, com chip e com uso normal, no WhatsApp Business, com nome, foto e recado preenchidos.',
    'Abra o WhatsApp no celular ao menos a cada 14 dias: sem isso, o WhatsApp desconecta os aparelhos conectados.',
    'Não desconecte e conecte de novo sem necessidade, e nunca durante um bloqueio temporário (463): espere ele acabar.',
    'Mantenha os limites baixos, sobretudo nas primeiras semanas: denúncias e mensagens sem resposta para quem não salvou o número são o que mais leva ao banimento.',
    'Os códigos para quem nunca falou com o número são o maior risco: a reserva pela Cloud API e pelo SMS evita que a pessoa fique sem o código.',
];
</script>

<template>
    <div class="grid grid-cols-1 items-start gap-6 xl:grid-cols-3">
        <div class="space-y-6 xl:col-span-2">
            <UiCard title="Número conectado" description="Um número comum do WhatsApp, conectado pelo QR Code: envia as mesmas mensagens como mensagens comuns. Nada do que chega ao número é lido.">
                <div class="flex items-start gap-2 text-sm">
                    <component :is="connected ? CircleCheck : CircleAlert" :size="20" class="shrink-0" :class="connected ? 'text-success-600' : 'text-warning-600'" />
                    <p>
                        <span class="font-medium">{{ qr.status_label }}</span>
                        <span v-if="qr.checked_at" v-tooltip="formatDateTime(qr.checked_at)" class="text-on-surface-variant"> · conferido {{ relativeTime(qr.checked_at) }}</span>
                        <span v-if="qr.error" class="block text-xs break-words text-danger-600">{{ qr.error }}</span>
                    </p>
                </div>
                <dl v-if="qr.number" class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <UiDetail label="Número" :value="qr.number" stacked />
                    <UiDetail label="Nome do perfil" :value="qr.name || '—'" stacked />
                    <UiDetail label="Cota do WhatsApp no ciclo" :value="capping || '—'" stacked />
                </dl>
                <UiAlert v-if="qr.paused_until" tone="warning" :icon="Pause" title="Envios parados" class="mt-4">
                    {{ qr.pause_reason }} Até {{ formatDateTime(qr.paused_until) }}, os códigos saem pela reserva. Os avisos esperam na fila por até 24 horas, e os de um envio em massa, por até 14 dias; o que passaria disso não sai, e quem enviou é avisado.
                    <template #action><UiButton size="sm" @click="resume">Retomar agora</UiButton></template>
                </UiAlert>
                <UiAlert v-else-if="qr.limit_reached" tone="info" class="mt-4">{{ qr.limit_reached }} Os avisos esperam na fila; os códigos saem pela reserva.</UiAlert>
                <template #footer>
                    <UiButton v-if="!connected" variant="primary" :disabled="!qr.configured" @click="connect"><QrCode :size="18" />{{ qr.paired ? 'Conectar de novo' : 'Conectar pelo QR Code' }}</UiButton>
                    <UiButton v-if="qr.paired || connected" variant="secondary" @click="logout">Desconectar</UiButton>
                    <p v-if="!qr.configured" class="text-xs text-on-surface-variant">Salve o endereço e a chave do WAHA antes de conectar.</p>
                </template>
            </UiCard>

            <UiCard title="Configuração do WAHA" description="O WAHA (motor GOWS) roda num contêiner deste servidor, sem porta publicada.">
                <form id="wa-qr-form" class="space-y-6" @submit.prevent="save">
                    <div class="grid grid-cols-1 gap-x-4 gap-y-6 sm:grid-cols-2">
                        <UiInput id="qr-url" v-model="settings.api_url" label="Endereço do WAHA" :placeholder="WAHA_URL" autocomplete="off" :error="settings.errors.api_url" />
                        <UiInput id="qr-key" v-model="settings.api_key" label="Chave da API" autocomplete="off" help="A mesma do WAHA_API_KEY do .env, em claro." :error="settings.errors.api_key" />
                    </div>
                    <div class="grid grid-cols-1 gap-x-4 gap-y-6 sm:grid-cols-2">
                        <UiInput id="qr-session" v-model="settings.session" label="Sessão" placeholder="odsign" autocomplete="off" :error="settings.errors.session" />
                        <UiInput id="qr-hook" v-model="settings.webhook_url" label="Endereço do webhook" :placeholder="qr.default_webhook_url" autocomplete="off" help="Vazio: o endereço público do app." :error="settings.errors.webhook_url" />
                    </div>
                    <div class="grid grid-cols-1 gap-x-4 gap-y-6 border-t border-outline-variant pt-6 sm:grid-cols-3">
                        <UiInput id="qr-hour" v-model="settings.hourly_limit" type="number" min="1" label="Mensagens por hora" :error="settings.errors.hourly_limit" />
                        <UiInput id="qr-day" v-model="settings.daily_limit" type="number" min="1" label="Mensagens por dia" :error="settings.errors.daily_limit" />
                        <UiInput id="qr-gap" v-model="settings.min_interval" type="number" min="5" label="Intervalo entre avisos (s)" help="Sorteado entre este valor e o dobro." :error="settings.errors.min_interval" />
                    </div>
                    <p class="text-xs text-on-surface-variant">A chave aparece mascarada; para mantê-la, deixe como está. Fica cifrada no banco.</p>
                </form>
                <template #footer>
                    <UiButton variant="primary" type="submit" form="wa-qr-form" :loading="settings.processing">Salvar</UiButton>
                </template>
            </UiCard>
        </div>

        <UiCard title="Cuidados para não perder o número">
            <ul class="list-disc space-y-3 pl-5 text-sm text-on-surface-variant">
                <li v-for="c in CARE" :key="c">{{ c }}</li>
            </ul>
            <p class="mt-4 text-xs text-on-surface-variant">Os Termos do WhatsApp não autorizam o uso automatizado de um número comum: o número pode ser banido a qualquer momento. A Cloud API da Meta continua configurada para voltar.</p>
        </UiCard>

        <UiModal v-model:open="connecting" title="Conectar o WhatsApp" size="md">
            <div class="space-y-6">
                <ol class="list-decimal space-y-1 pl-5 text-sm text-on-surface-variant">
                    <li>No celular do número, abra o WhatsApp › Dispositivos conectados › Conectar um aparelho.</li>
                    <li>Aponte a câmera para o QR Code abaixo. Ele muda sozinho a cada poucos segundos.</li>
                </ol>
                <div class="grid place-items-center">
                    <img v-if="image" :src="image" alt="QR Code para conectar o WhatsApp" class="size-64 rounded-lg bg-white p-2" />
                    <div v-else class="grid size-64 place-items-center rounded-lg bg-surface-container"><UiSpinner /></div>
                    <p v-if="live" class="mt-2 text-sm text-on-surface-variant">{{ live.status_label }}</p>
                </div>
                <UiAlert v-if="connectError" tone="danger">{{ connectError }}</UiAlert>
                <div class="space-y-4 border-t border-outline-variant pt-6">
                    <p class="text-sm text-on-surface-variant">Sem câmera? Use o código de pareamento: no celular, Conectar com número de telefone.</p>
                    <div class="flex flex-col gap-4 sm:flex-row sm:items-end">
                        <UiPhoneInput id="qr-phone" v-model="phone" label="Número do WhatsApp" class="flex-1" />
                        <UiButton :loading="requesting" :disabled="!phone" @click="requestCode"><Smartphone :size="18" />Gerar código</UiButton>
                    </div>
                    <p v-if="pairing" class="font-mono text-2xl tracking-widest">{{ pairing }}</p>
                </div>
            </div>
            <template #footer>
                <UiButton variant="ghost" @click="connecting = false">Fechar</UiButton>
                <UiButton v-if="connectError && !starting" variant="primary" @click="connect">Tentar de novo</UiButton>
            </template>
        </UiModal>

        <ConfirmDialog v-model:request="confirmRequest" />
    </div>
</template>
