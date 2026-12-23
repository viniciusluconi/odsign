<script setup lang="ts">
import { ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { WhatsApp as WhatsAppIcon, Sms } from '@/icons';
import AuthLayout from '@/Layouts/AuthLayout.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCodeInput from '@/Components/ui/UiCodeInput.vue';
import UiCodeSubmit from '@/Components/ui/UiCodeSubmit.vue';
import { useCountdown } from '@/composables/useCountdown';
import { smsCaptcha, type FirebaseSmsConfig } from '@/lib/firebaseSms';

/** Recuperação de senha pelo WhatsApp ou SMS: o código certo leva à tela de nova senha (mesma do link por e-mail). */
const props = defineProps<{
    email: string;
    channel?: 'whatsapp' | 'sms';
    /** Com o WhatsApp fora, o código pedido por ele sai por SMS. */
    smsReserve?: boolean;
    /** reCAPTCHA do código por SMS (Firebase). */
    captcha?: FirebaseSmsConfig | null;
    ttl: number;
    resendIn: number;
}>();
const sms = props.channel === 'sms';
const by = sms ? 'por SMS' : props.smsReserve ? 'pelo WhatsApp ou, se ele estiver fora do ar, por SMS' : 'pelo WhatsApp';
const form = useForm({ code: '' });
const { wait, restart } = useCountdown(() => props.resendIn);
const resending = ref(false);
async function resend() {
    if (resending.value) return;
    resending.value = true;
    const captcha = sms ? await smsCaptcha(props.captcha) : {};
    router.post(route(sms ? 'password.sms' : 'password.whatsapp'), { email: props.email, ...captcha }, { onFinish: () => ((resending.value = false), restart()) });
}
</script>

<template>
    <Head :title="sms ? 'Código por SMS' : 'Código pelo WhatsApp'" />
    <AuthLayout title="Digite o código" subtitle="Para criar uma nova senha." :account="email">
        <template #icon><component :is="sms ? Sms : WhatsAppIcon" :size="24" /></template>
        <p class="ods-auth-text">Se o e-mail estiver cadastrado com um celular confirmado, enviamos um código {{ by }}. Ele vale por {{ ttl }} minutos.</p>
        <form class="space-y-6" @submit.prevent="form.post(route('password.code.verify'))">
            <UiCodeInput id="code" v-model="form.code" required autofocus :error="form.errors.code" />
            <UiCodeSubmit :code="form.code" :loading="form.processing" :wait="wait" :sending="resending" @resend="resend">
                Continuar
                <template #aside><UiButton variant="ghost" :href="route('password.request')">Receber o link por e-mail</UiButton></template>
            </UiCodeSubmit>
        </form>
    </AuthLayout>
</template>
