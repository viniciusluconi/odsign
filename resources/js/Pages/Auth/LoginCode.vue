<script setup lang="ts">
import { ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { MessageSquareText } from '@/icons';
import AuthLayout from '@/Layouts/AuthLayout.vue';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCodeInput from '@/Components/ui/UiCodeInput.vue';
import UiResendButton from '@/Components/ui/UiResendButton.vue';
import { useCountdown } from '@/composables/useCountdown';

/** Entrar com código por SMS: o código no celular confirmado da conta do e-mail digitado no login. */
const props = defineProps<{ email: string; ttl: number; resendIn: number }>();
const form = useForm({ code: '' });
const { wait, restart } = useCountdown(() => props.resendIn);
const resending = ref(false);
// O "Manter conectado" escolhido no login fica no servidor; o limite por conexão volta como erro do e-mail e aparece no código.
function resend() {
    form.clearErrors();
    router.post(
        route('login.sms'),
        { email: props.email },
        {
            onStart: () => (resending.value = true),
            onError: (errors) => errors.email && form.setError('code', errors.email),
            onFinish: () => ((resending.value = false), restart()),
        },
    );
}
</script>

<template>
    <Head title="Código por SMS" />
    <AuthLayout title="Digite o código" subtitle="Para entrar na sua conta.">
        <UiAlert tone="accent" :icon="MessageSquareText" class="mb-5">
            <p>Se <b class="break-all">{{ email }}</b> estiver cadastrado com um celular confirmado, enviamos um código por SMS. Ele vale por {{ ttl }} minutos.</p>
        </UiAlert>
        <form class="space-y-4" @submit.prevent="form.post(route('login.code.verify'))">
            <UiCodeInput id="code" v-model="form.code" required autofocus :error="form.errors.code" />
            <UiButton type="submit" variant="primary" block :loading="form.processing" :disabled="form.code.length !== 6">Entrar</UiButton>
            <div class="flex flex-wrap items-center justify-between gap-x-4 text-sm">
                <UiResendButton :wait="wait" :sending="resending" @resend="resend" />
                <Link :href="route('login', { email })" class="inline-flex min-h-11 items-center text-accent-600 hover:underline">Entrar com a senha</Link>
            </div>
        </form>
    </AuthLayout>
</template>
