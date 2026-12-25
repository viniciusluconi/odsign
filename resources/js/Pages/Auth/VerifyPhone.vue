<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { PhoneIphone, Sms, WhatsApp as WhatsAppIcon } from '@/icons';
import AuthLayout from '@/Layouts/AuthLayout.vue';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCodeInput from '@/Components/ui/UiCodeInput.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiCodeSubmit from '@/Components/ui/UiCodeSubmit.vue';
import UiPhoneInput from '@/Components/ui/UiPhoneInput.vue';
import UiSegmented from '@/Components/ui/UiSegmented.vue';
import UiTooltip from '@/Components/ui/UiTooltip.vue';
import { useCountdown } from '@/composables/useCountdown';
import { phoneError, phoneFieldValue } from '@/lib/phone';
import { preloadFirebaseSms, submitSmsCode } from '@/lib/firebaseSms';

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
    /** Por onde o código em andamento saiu: a reserva por SMS entra quando o WhatsApp está fora. */
    via: Channel | null;
    channels: { value: Channel; label: string }[];
    changing: boolean;
    current: string | null;
    ttl: number;
    /** O código por SMS sai pelo Firebase, pedido por esta tela. */
    firebase: boolean;
    /** Trocar o número confirmado pede a senha atual (a não ser que tenha sido confirmada há pouco). */
    passwordRequired: boolean;
    impersonating: boolean;
}>();

const phoneForm = useForm({ phone: props.changing ? '' : phoneFieldValue(props.phone), channel: (props.channel ?? 'whatsapp') as Channel, current_password: '' });
const by = computed(() => (phoneForm.channel === 'sms' ? 'por SMS' : 'pelo WhatsApp'));
const sentBy = computed(() => (props.via === 'sms' ? 'por SMS' : 'pelo WhatsApp'));
const ChannelIcon = computed(() => (props.via === 'sms' ? Sms : WhatsAppIcon));
const codeForm = useForm({ code: '' });
const step = ref(props.step);
/** Saindo da conta pelo link de baixo (o carregamento aparece nele). */
const leaving = ref(false);
watch(
    () => props.step,
    (s) => (step.value = s),
);
const { wait } = useCountdown(() => props.resendIn);

const localError = computed(() => phoneError(phoneForm.phone));
/** Por que o "Enviar código" está desabilitado (a dica do UiTooltip); null quando dá para enviar. */
const sendHint = computed(() => {
    if (props.impersonating) return 'No “acessar como”, o celular não pode ser alterado.';
    if (!props.available) return 'O envio de códigos está indisponível no momento.';
    if (!phoneForm.phone) return 'Digite o celular com DDD.';
    return localError.value;
});
function send() {
    phoneForm.post(route('phone.send'), { preserveScroll: true, onSuccess: () => codeForm.reset() });
}
function resend() {
    phoneForm.phone = phoneFieldValue(props.phone) || phoneForm.phone;
    send();
}
function verify() {
    void submitSmsCode(codeForm, 'phone', () => codeForm.post(route('phone.verify'), { preserveScroll: true }));
}
const title = computed(() => (props.changing ? 'Alterar celular' : 'Confirme seu celular'));
const subtitle = computed(() =>
    props.changing ? `Número atual: ${props.current}. O novo número só vale depois do código enviado a ele.` : 'Para liberar o acesso, confirme o seu celular com um código de 6 dígitos.',
);

// Pelo Firebase, o SDK e as conexões com o Google ficam prontos antes do pedido; pelo servidor, a tela não fala com o Google.
onMounted(() => props.firebase && preloadFirebaseSms());
</script>

<template>
    <Head :title="title" />
    <AuthLayout :title="title" :subtitle="subtitle">
        <template #icon><component :is="step === 'code' ? ChannelIcon : PhoneIphone" :size="24" /></template>
        <UiAlert v-if="impersonating" tone="warning" class="mb-4">O celular é da própria pessoa: não dá para alterar no “acessar como”.</UiAlert>
        <UiAlert v-else-if="!available" tone="warning" class="mb-4">O envio de códigos está indisponível no momento. Tente de novo em alguns minutos.</UiAlert>

        <!-- 1) O número e, quando há os dois envios, por onde o código chega (o botão diz qual) -->
        <form v-if="step === 'phone'" class="space-y-6" @submit.prevent="send">
            <UiPhoneInput id="phone" v-model="phoneForm.phone" :label="changing ? 'Novo celular' : 'Celular'" required autofocus :error="phoneForm.errors.phone || localError" help="Com DDD. Fora do Brasil, comece com + e o código do país." />
            <div v-if="channels.length > 1">
                <p id="phone-channel-label" class="ods-label">Receber o código por</p>
                <UiSegmented
                    :model-value="phoneForm.channel"
                    :options="channels.map((c) => ({ ...c, icon: c.value === 'sms' ? Sms : WhatsAppIcon }))"
                    labelledby="phone-channel-label"
                    @update:model-value="(v) => (phoneForm.channel = v as Channel)"
                />
            </div>
            <UiInput
                v-if="changing && passwordRequired"
                id="phone-current-password"
                v-model="phoneForm.current_password"
                label="Senha atual"
                type="password"
                required
                autocomplete="current-password"
                help="O celular também serve para entrar e recuperar a senha: confirme a troca com a sua senha."
                :error="phoneForm.errors.current_password"
            />
            <UiTooltip class="w-full" :text="sendHint">
                <UiButton type="submit" variant="primary" block :loading="phoneForm.processing" :disabled="!!sendHint">Enviar código {{ by }}</UiButton>
            </UiTooltip>
        </form>

        <!-- 2) O código recebido -->
        <form v-else class="space-y-6" @submit.prevent="verify">
            <p class="ods-auth-text">Enviamos um código {{ sentBy }} para <b>{{ masked }}</b>.</p>
            <UiCodeInput id="code" v-model="codeForm.code" required autofocus :error="codeForm.errors.code" :help="`O código vale por ${ttl} minutos.`" />
            <UiCodeSubmit :code="codeForm.code" :loading="codeForm.processing" :wait="wait" :sending="phoneForm.processing" @resend="resend">
                Confirmar
                <template #aside><UiButton variant="ghost" @click="step = 'phone'">Usar outro número</UiButton></template>
            </UiCodeSubmit>
            <p v-if="phoneForm.errors.phone || phoneForm.errors.current_password" class="ods-error" role="alert">{{ phoneForm.errors.phone || phoneForm.errors.current_password }}</p>
        </form>

        <template #below>
            <UiButton v-if="changing" variant="ghost" :href="route('settings.profile')">Cancelar e voltar ao perfil</UiButton>
            <UiButton v-else variant="ghost" :loading="leaving" @click="router.post(route('logout'), {}, { onStart: () => (leaving = true), onFinish: () => (leaving = false) })">Sair</UiButton>
        </template>
    </AuthLayout>
</template>
