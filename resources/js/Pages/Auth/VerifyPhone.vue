<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { PhoneIphone, Sms, WhatsApp as WhatsAppIcon } from '@/icons';
import AuthLayout from '@/Layouts/AuthLayout.vue';
import SignupPreviewBar, { showStep } from '@/Components/Auth/SignupPreviewBar.vue';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCodeInput from '@/Components/ui/UiCodeInput.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiCodeSubmit from '@/Components/ui/UiCodeSubmit.vue';
import UiPhoneInput from '@/Components/ui/UiPhoneInput.vue';
import UiTooltip from '@/Components/ui/UiTooltip.vue';
import { useCountdown } from '@/composables/useCountdown';
import { phoneError, phoneFieldValue } from '@/lib/phone';
import { toast } from '@/lib/toast';

/**
 * Confirmação do celular pelo WhatsApp ou por SMS, com um botão para cada canal: pelo convite do Início (com "Agora não"), por Meu
 * perfil, onde também se troca o número, e antes de liberar o app, quando o Superadmin a deixa obrigatória. O número só é gravado
 * depois do código certo.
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
    /** Trocar o número confirmado pede a senha atual (a não ser que tenha sido confirmada há pouco). */
    passwordRequired: boolean;
    impersonating: boolean;
    /** O app não depende dela: a pessoa pode deixar para depois. */
    optional?: boolean;
    /** Aberta em Meu perfil, para onde a pessoa volta. */
    fromProfile?: boolean;
    /** Com o celular confirmado, a pessoa passa a entrar só com ele. */
    signsIn?: boolean;
    /** Pré-visualização do Superadmin: dados de exemplo, e os botões só levam à etapa seguinte. */
    preview?: boolean;
}>();

const phoneForm = useForm({ phone: props.changing ? '' : phoneFieldValue(props.phone), channel: (props.channel ?? 'whatsapp') as Channel, current_password: '' });
const sentBy = computed(() => (props.via === 'sms' ? 'por SMS' : 'pelo WhatsApp'));
const ChannelIcon = computed(() => (props.via === 'sms' ? Sms : WhatsAppIcon));
const codeForm = useForm({ code: '' });
const step = ref(props.step);
/** Saindo da conta ou deixando para depois, pelo link de baixo (o carregamento aparece nele). */
const leaving = ref(false);
watch(
    () => props.step,
    (s) => (step.value = s),
);
const { wait } = useCountdown(() => props.resendIn);

const localError = computed(() => phoneError(phoneForm.phone));
/** Canais que chegam ao número digitado: por SMS, só celular do Brasil. O primeiro é o botão principal. */
const ways = computed<Channel[]>(() => {
    const typed = String(phoneForm.phone ?? '').trim();
    const abroad = typed.startsWith('+') && !typed.replace(/\D/g, '').startsWith('55');
    return props.channels.map((c) => c.value).filter((c) => c !== 'sms' || !abroad);
});
const main = computed<Channel>(() => ways.value[0] ?? props.channel ?? 'whatsapp');
const sending = (channel: Channel) => phoneForm.processing && phoneForm.channel === channel;
/** Por que o envio está desabilitado (a dica do UiTooltip); null quando dá para enviar. */
const sendHint = computed(() => {
    if (props.impersonating) return 'No “acessar como”, o celular não pode ser alterado.';
    if (!props.available) return 'O envio de códigos está indisponível no momento.';
    if (!phoneForm.phone) return 'Digite o celular com DDD.';
    return localError.value ?? (ways.value.length ? null : 'Por SMS, só enviamos para celular do Brasil.');
});
function sendBy(channel: Channel) {
    phoneForm.channel = channel;
    if (props.preview) return showStep('phone-code', { canal: channel });
    send();
}
function send() {
    phoneForm.post(route('phone.send'), { preserveScroll: true, onSuccess: () => codeForm.reset() });
}
function resend() {
    if (props.preview) return toast('Pré-visualização: nada foi enviado.', 'success');
    phoneForm.phone = phoneFieldValue(props.phone) || phoneForm.phone;
    send();
}
function verify() {
    if (props.preview) {
        toast('Celular confirmado.', 'success');
        return showStep('home', { convite: 0 });
    }
    codeForm.post(route('phone.verify'), { preserveScroll: true });
}
const leave = (to: 'logout' | 'home.phone.dismiss') => router.post(route(to), {}, { onStart: () => (leaving.value = true), onFinish: () => (leaving.value = false) });
const title = computed(() => (props.changing ? 'Alterar celular' : 'Confirme seu celular'));
const subtitle = computed(() =>
    props.changing
        ? `Número atual: ${props.current}. O novo número só vale depois do código enviado a ele.`
        : props.optional
          ? props.signsIn
              ? 'Para entrar sem senha e recuperar a conta com um código.'
              : 'Para recuperar a conta com um código, se você esquecer a senha.'
          : 'Para liberar o acesso, confirme o seu celular com um código de 6 dígitos.',
);
</script>

<template>
    <Head :title="title" />
    <AuthLayout :title="title" :subtitle="subtitle">
        <template v-if="preview" #top><SignupPreviewBar :step="step === 'code' ? 'phone-code' : 'phone'" /></template>
        <template #icon><component :is="step === 'code' ? ChannelIcon : PhoneIphone" :size="24" /></template>
        <UiAlert v-if="impersonating" tone="warning" class="mb-4">O celular é da própria pessoa: não dá para alterar no “acessar como”.</UiAlert>
        <UiAlert v-else-if="!available" tone="warning" class="mb-4">O envio de códigos está indisponível no momento. Tente de novo em alguns minutos.</UiAlert>

        <!-- 1) O número e um botão para cada canal, sem escolher antes -->
        <form v-if="step === 'phone'" class="space-y-6" @submit.prevent="sendBy(main)">
            <UiPhoneInput id="phone" v-model="phoneForm.phone" :label="changing ? 'Novo celular' : 'Celular'" required autofocus :error="phoneForm.errors.phone || localError" help="Com DDD. Fora do Brasil, comece com + e o código do país." />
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
            <div class="space-y-3">
                <UiTooltip class="w-full" :text="sendHint">
                    <UiButton type="submit" variant="primary" block :loading="sending(main)" :disabled="!!sendHint || phoneForm.processing">
                        <component :is="main === 'sms' ? Sms : WhatsAppIcon" v-if="!sending(main)" :size="20" />Receber código {{ main === 'sms' ? 'por SMS' : 'pelo WhatsApp' }}
                    </UiButton>
                </UiTooltip>
                <UiButton v-if="ways.includes('sms') && main !== 'sms'" variant="ghost" block :loading="sending('sms')" :disabled="!!sendHint || phoneForm.processing" @click="sendBy('sms')">Receber por SMS</UiButton>
            </div>
        </form>

        <!-- 2) O código recebido -->
        <form v-else class="space-y-6" @submit.prevent="verify">
            <p class="ods-auth-text">Enviamos um código {{ sentBy }} para <b>{{ masked }}</b>.</p>
            <UiCodeInput id="code" v-model="codeForm.code" required autofocus :error="codeForm.errors.code" :help="`O código vale por ${ttl} minutos.`" />
            <UiCodeSubmit :code="codeForm.code" :loading="codeForm.processing" :wait="wait" :sending="phoneForm.processing" @resend="resend">
                Confirmar
                <template #aside><UiButton variant="ghost" @click="preview ? showStep('phone') : (step = 'phone')">Usar outro número</UiButton></template>
            </UiCodeSubmit>
            <p v-if="phoneForm.errors.phone || phoneForm.errors.current_password" class="ods-error" role="alert">{{ phoneForm.errors.phone || phoneForm.errors.current_password }}</p>
        </form>

        <template #below>
            <UiButton v-if="changing" variant="ghost" :href="route('settings.profile')">Cancelar e voltar ao perfil</UiButton>
            <UiButton v-else-if="fromProfile" variant="ghost" :href="route('settings.profile')">Voltar ao perfil</UiButton>
            <UiButton v-else-if="optional" variant="ghost" :loading="leaving" @click="preview ? showStep('home', { convite: 0 }) : leave('home.phone.dismiss')">Agora não</UiButton>
            <UiButton v-else variant="ghost" :loading="leaving" @click="leave('logout')">Sair</UiButton>
        </template>
    </AuthLayout>
</template>
