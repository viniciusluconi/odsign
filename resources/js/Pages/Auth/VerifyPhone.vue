<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { MessageSquareText } from '@/icons';
import AuthLayout from '@/Layouts/AuthLayout.vue';
import WhatsAppIcon from '@/Components/icons/WhatsAppIcon.vue';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiPhoneInput from '@/Components/ui/UiPhoneInput.vue';
import { phoneError } from '@/lib/phone';

/**
 * Confirmação do celular pelo WhatsApp ou por SMS: obrigatória antes de liberar o app (quando o Superadmin exige)
 * e usada para trocar o número em Meu perfil. O número só é gravado depois do código certo.
 */
type Channel = 'whatsapp' | 'sms';
const props = defineProps<{
    phone: string | null;
    masked: string | null;
    step: 'phone' | 'code';
    resendIn: number;
    available: boolean;
    channel: Channel | null;
    channels: { value: Channel; label: string }[];
    changing: boolean;
    current: string | null;
    ttl: number;
}>();

const phoneForm = useForm({ phone: props.changing ? '' : (props.phone ?? ''), channel: (props.channel ?? 'whatsapp') as Channel });
const by = computed(() => (phoneForm.channel === 'sms' ? 'por SMS' : 'pelo WhatsApp'));
const ChannelIcon = computed(() => (phoneForm.channel === 'sms' ? MessageSquareText : WhatsAppIcon));
const codeForm = useForm({ code: '' });
const step = ref(props.step);
watch(
    () => props.step,
    (s) => (step.value = s),
);
const wait = ref(props.resendIn);
let timer: ReturnType<typeof setInterval> | undefined;
onMounted(() => (timer = setInterval(() => (wait.value = Math.max(0, wait.value - 1)), 1000)));
onBeforeUnmount(() => clearInterval(timer));
watch(
    () => props.resendIn,
    (v) => (wait.value = v),
);

const localError = computed(() => phoneError(phoneForm.phone));
function send() {
    phoneForm.post(route('phone.send'), { preserveScroll: true, onSuccess: () => codeForm.reset() });
}
function resend() {
    phoneForm.phone = props.phone ?? phoneForm.phone;
    send();
}
function verify() {
    codeForm.post(route('phone.verify'), { preserveScroll: true });
}
const onlyDigits = (v: string | number | null | undefined) => (codeForm.code = String(v ?? '').replace(/\D/g, '').slice(0, 6));
const title = computed(() => (props.changing ? 'Alterar celular' : 'Confirme seu celular'));
const subtitle = computed(() =>
    props.changing ? `Número atual: ${props.current}. O novo número só vale depois do código enviado a ele.` : 'Para liberar o acesso, confirme o seu celular com um código de 6 dígitos.',
);
</script>

<template>
    <Head :title="title" />
    <AuthLayout :title="title" :subtitle="subtitle">
        <UiAlert v-if="!available" tone="warning" class="mb-5">O envio de códigos está indisponível no momento. Tente de novo em alguns minutos.</UiAlert>

        <!-- 1) O número e, quando há os dois envios, por onde o código chega (o botão diz qual) -->
        <form v-if="step === 'phone'" class="space-y-4" @submit.prevent="send">
            <UiPhoneInput id="phone" v-model="phoneForm.phone" :label="changing ? 'Novo celular' : 'Celular'" required autofocus :error="phoneForm.errors.phone || localError" help="Com DDD. Fora do Brasil, comece com + e o código do país." />
            <div v-if="channels.length > 1">
                <p id="phone-channel-label" class="ods-label">Receber o código por</p>
                <div class="flex rounded-md bg-ink-050 p-0.5" role="radiogroup" aria-labelledby="phone-channel-label">
                    <button
                        v-for="c in channels"
                        :key="c.value"
                        type="button"
                        role="radio"
                        :aria-checked="phoneForm.channel === c.value"
                        class="flex h-9 flex-1 items-center justify-center gap-2 rounded-md px-3 text-sm"
                        :class="phoneForm.channel === c.value ? 'bg-white font-medium text-ink-900 shadow-sm' : 'text-ink-700 hover:text-ink-900'"
                        @click="phoneForm.channel = c.value"
                    >
                        <component :is="c.value === 'sms' ? MessageSquareText : WhatsAppIcon" :size="18" />{{ c.label }}
                    </button>
                </div>
            </div>
            <UiButton type="submit" variant="primary" block :loading="phoneForm.processing" :disabled="!available || !phoneForm.phone || !!localError">Enviar código {{ by }}</UiButton>
        </form>

        <!-- 2) O código recebido -->
        <form v-else class="space-y-4" @submit.prevent="verify">
            <div class="flex items-start gap-3 rounded-canto bg-accent-100 p-3 text-sm">
                <component :is="ChannelIcon" :size="20" class="shrink-0 text-accent-600" />
                <p class="min-w-0">Enviamos um código {{ by }} para <b class="tabular-nums">{{ masked }}</b>.</p>
            </div>
            <UiInput
                id="code"
                :model-value="codeForm.code"
                label="Código de 6 dígitos"
                inputmode="numeric"
                autocomplete="one-time-code"
                maxlength="6"
                required
                autofocus
                class="text-center text-2xl tracking-[0.5em] tabular-nums"
                :error="codeForm.errors.code"
                :help="`O código vale por ${ttl} minutos.`"
                @update:model-value="onlyDigits"
            />
            <UiButton type="submit" variant="primary" block :loading="codeForm.processing" :disabled="codeForm.code.length !== 6">Confirmar</UiButton>
            <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 text-sm">
                <button type="button" class="text-accent-600 hover:underline disabled:text-ink-500 disabled:no-underline" :disabled="wait > 0 || phoneForm.processing" @click="resend">{{ wait > 0 ? `Reenviar em ${wait} s` : 'Reenviar código' }}</button>
                <button type="button" class="text-accent-600 hover:underline" @click="step = 'phone'">Usar outro número</button>
            </div>
            <p v-if="phoneForm.errors.phone" class="ods-error">{{ phoneForm.errors.phone }}</p>
        </form>

        <template #below>
            <Link v-if="changing" :href="route('settings.profile')" class="text-accent-600 hover:underline">Cancelar e voltar ao perfil</Link>
            <button v-else type="button" class="text-accent-600 hover:underline" @click="router.post(route('logout'))">Sair</button>
        </template>
    </AuthLayout>
</template>
