<script setup lang="ts">
import { ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { Sms } from '@/icons';
import AuthLayout from '@/Layouts/AuthLayout.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCodeInput from '@/Components/ui/UiCodeInput.vue';
import UiCodeSubmit from '@/Components/ui/UiCodeSubmit.vue';
import { useCountdown } from '@/composables/useCountdown';
import { smsCaptcha, type FirebaseSmsConfig } from '@/lib/firebaseSms';

/** Entrar com código por SMS: o código no celular confirmado da conta do e-mail digitado no login. */
const props = defineProps<{ email: string; ttl: number; resendIn: number; captcha?: FirebaseSmsConfig | null }>();
const form = useForm({ code: '' });
const { wait, restart } = useCountdown(() => props.resendIn);
const resending = ref(false);
// O "Manter conectado" escolhido no login fica no servidor; o limite por conexão volta como erro do e-mail e aparece no código.
async function resend() {
    if (resending.value) return;
    form.clearErrors();
    resending.value = true;
    const captcha = await smsCaptcha(props.captcha);
    router.post(
        route('login.sms'),
        { email: props.email, ...captcha },
        {
            onError: (errors) => errors.email && form.setError('code', errors.email),
            onFinish: () => ((resending.value = false), restart()),
        },
    );
}
</script>

<template>
    <Head title="Código por SMS" />
    <AuthLayout title="Digite o código" subtitle="Enviamos um código por SMS para entrar na sua conta." :account="email">
        <template #icon><Sms :size="24" /></template>
        <p class="ods-auth-text">Se o e-mail estiver cadastrado com um celular confirmado, o código chega por SMS em instantes. Ele vale por {{ ttl }} minutos.</p>
        <form class="space-y-6" @submit.prevent="form.post(route('login.code.verify'))">
            <UiCodeInput id="code" v-model="form.code" required autofocus :error="form.errors.code" />
            <UiCodeSubmit :code="form.code" :loading="form.processing" :wait="wait" :sending="resending" @resend="resend">
                Entrar
                <template #aside><UiButton variant="ghost" :href="route('login', { email })">Entrar com a senha</UiButton></template>
            </UiCodeSubmit>
        </form>
    </AuthLayout>
</template>
