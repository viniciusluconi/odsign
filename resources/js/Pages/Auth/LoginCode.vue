<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { Sms, WhatsApp } from '@/icons';
import AuthLayout from '@/Layouts/AuthLayout.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCodeInput from '@/Components/ui/UiCodeInput.vue';
import UiCodeSubmit from '@/Components/ui/UiCodeSubmit.vue';
import { useCountdown } from '@/composables/useCountdown';
import { smsCaptcha, type FirebaseSmsConfig } from '@/lib/firebaseSms';

/**
 * O código para entrar: no celular digitado no login (`phone`, mascarado, pelo WhatsApp ou por SMS) ou, por SMS, no celular
 * confirmado da conta do e-mail digitado (`email`). A tela é a mesma com e sem conta, então nunca diz se o código saiu.
 */
type Channel = 'whatsapp' | 'sms';
const props = defineProps<{
    email?: string;
    phone?: string;
    channel?: Channel;
    /** Canais prontos para o código do celular. */
    channels?: Channel[];
    /** Com o WhatsApp fora, o código pedido por ele sai por SMS. */
    smsReserve?: boolean;
    ttl: number;
    resendIn: number;
    captcha?: FirebaseSmsConfig | null;
}>();
const form = useForm({ code: '' });
const { wait, restart } = useCountdown(() => props.resendIn);
/** O intervalo é de cada canal: ao trocar, o do canal anterior continua contando. */
const { wait: otherWait, restart: restartOther } = useCountdown(() => 0);
const sending = ref<Channel | null>(null);
const current = computed<Channel>(() => props.channel ?? 'sms');
const other = computed(() => (props.phone ? props.channels?.find((c) => c !== current.value) : undefined));
const by = computed(() => (current.value === 'sms' ? 'por SMS' : props.smsReserve ? 'pelo WhatsApp ou, se ele estiver fora do ar, por SMS' : 'pelo WhatsApp'));

// O celular e o "Manter conectado" escolhidos no login ficam no servidor; o limite volta como erro e aparece no código.
async function resend(channel: Channel = current.value) {
    if (sending.value) return;
    form.clearErrors();
    sending.value = channel;
    const changed = channel !== current.value;
    const left = wait.value;
    const captcha = channel === 'sms' ? await smsCaptcha(props.captcha) : {};
    router.post(props.phone ? route('login.phone') : route('login.sms'), props.phone ? { channel, ...captcha } : { email: props.email, ...captcha }, {
        preserveState: true,
        onSuccess: () => {
            if (changed) {
                form.reset();
                restartOther(left);
            }
        },
        onError: (errors) => (errors.phone || errors.email) && form.setError('code', errors.phone ?? errors.email),
        onFinish: () => {
            sending.value = null;
            if (!changed || !form.errors.code) restart();
        },
    });
}
</script>

<template>
    <Head :title="current === 'sms' ? 'Código por SMS' : 'Código pelo WhatsApp'" />
    <AuthLayout title="Digite o código" subtitle="Para entrar na sua conta." :account="phone ?? email">
        <template #icon><component :is="current === 'sms' ? Sms : WhatsApp" :size="24" /></template>
        <p v-if="phone" class="ods-auth-text">
            Se este número estiver confirmado numa conta, o código chega {{ by }} em instantes e vale por {{ ttl }} minutos.
        </p>
        <p v-else class="ods-auth-text">Se o e-mail estiver cadastrado com um celular confirmado, o código chega por SMS em instantes. Ele vale por {{ ttl }} minutos.</p>
        <form class="space-y-6" @submit.prevent="form.post(route('login.code.verify'))">
            <UiCodeInput id="code" v-model="form.code" required autofocus :error="form.errors.code" />
            <UiCodeSubmit :code="form.code" :loading="form.processing" :wait="wait" :sending="sending === current" @resend="resend()">
                Entrar
                <template v-if="!phone" #aside><UiButton variant="ghost" :href="route('login', { email })">Entrar com a senha</UiButton></template>
            </UiCodeSubmit>
            <div v-if="phone" class="space-y-3">
                <UiButton v-if="other" variant="secondary" block :loading="sending === other" :disabled="otherWait > 0" @click="resend(other)">
                    <component :is="other === 'sms' ? Sms : WhatsApp" v-if="sending !== other" :size="20" />
                    {{ other === 'sms' ? 'Receber por SMS' : 'Receber pelo WhatsApp' }}{{ otherWait > 0 ? ` em ${Math.floor(otherWait / 60)}:${String(otherWait % 60).padStart(2, '0')}` : '' }}
                </UiButton>
                <UiButton variant="ghost" block :href="route('login')">Entrar com o e-mail</UiButton>
                <p class="ods-auth-legal">Não chegou? Entre com o e-mail e confirme o celular em Meu perfil.</p>
            </div>
        </form>
    </AuthLayout>
</template>
