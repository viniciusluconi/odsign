<script setup lang="ts">
import { ref } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import { CircleUser } from '@/icons';
import AuthLayout from '@/Layouts/AuthLayout.vue';
import LoginAlternatives from '@/Components/Auth/LoginAlternatives.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCheckbox from '@/Components/ui/UiCheckbox.vue';
import UiAlert from '@/Components/ui/UiAlert.vue';
import { smsCaptcha, type FirebaseSmsConfig } from '@/lib/firebaseSms';

/** Entrar com e-mail e senha e, quando disponíveis, Continuar com o Google e Receber código por SMS (no e-mail digitado). */
/** `notice`: aviso fixo no cartão (tentativa expirada, conta suspensa ou bloqueada, recusa do Google). */
const props = defineProps<{ status?: string | null; notice?: { text: string; tone: 'info' | 'warning' } | null; email?: string | null; signup?: boolean; google?: boolean; sms?: boolean; captcha?: FirebaseSmsConfig | null }>();
const form = useForm({ email: props.email ?? '', password: '', remember: true });
const submit = () => form.post(route('login'), { onFinish: () => form.reset('password') });

const smsForm = useForm({ email: '', remember: true });
/** Conferindo o reCAPTCHA, antes do pedido. */
const checking = ref(false);
async function bySms() {
    if (checking.value) return;
    form.clearErrors();
    smsForm.email = form.email;
    smsForm.remember = form.remember;
    checking.value = true;
    const captcha = form.email ? await smsCaptcha(props.captcha) : {};
    checking.value = false;
    smsForm.transform((data) => ({ ...data, ...captcha })).post(route('login.sms'), { onError: (errors) => errors.email && form.setError('email', errors.email) });
}
</script>

<template>
    <Head title="Entrar" />
    <AuthLayout title="Entrar" subtitle="Use a sua conta do ODSign.">
        <template #icon><CircleUser :size="24" /></template>
        <UiAlert v-if="notice" :tone="notice.tone" class="mb-5">{{ notice.text }}</UiAlert>
        <UiAlert v-if="status" tone="success" class="mb-5">{{ status }}</UiAlert>
        <form class="space-y-6" @submit.prevent="submit">
            <!-- Com o e-mail já preenchido (vindo do cadastro ou do código por SMS), o foco vai direto para a senha -->
            <UiInput id="email" v-model="form.email" label="E-mail" type="email" autocomplete="username" required :autofocus="!email" :error="form.errors.email" />
            <UiInput id="password" v-model="form.password" label="Senha" type="password" autocomplete="current-password" required :autofocus="!!email" :error="form.errors.password" />
            <UiCheckbox v-model="form.remember" label="Manter conectado" />
            <div class="ods-auth-actions">
                <UiButton variant="ghost" :href="route('password.request')">Esqueci minha senha</UiButton>
                <UiButton type="submit" variant="primary" :loading="form.processing">Entrar</UiButton>
            </div>
        </form>
        <LoginAlternatives class="mt-5" :google="google" :sms="sms" :sms-loading="checking || smsForm.processing" @sms="bySms" />
        <template v-if="signup" #below>
            Não tem uma conta? <UiButton variant="ghost" :href="route('signup')">Experimente grátis</UiButton>
        </template>
    </AuthLayout>
</template>
