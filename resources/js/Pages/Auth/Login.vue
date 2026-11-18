<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import AuthLayout from '@/Layouts/AuthLayout.vue';
import LoginAlternatives from '@/Components/Auth/LoginAlternatives.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCheckbox from '@/Components/ui/UiCheckbox.vue';
import UiAlert from '@/Components/ui/UiAlert.vue';

/** Entrar com e-mail e senha e, quando disponíveis, Continuar com o Google e Receber código por SMS (no e-mail digitado). */
/** `notice`: aviso fixo no cartão (tentativa expirada, conta suspensa, bloqueada ou aguardando plano, recusa do Google). */
const props = defineProps<{ status?: string | null; notice?: { text: string; tone: 'info' | 'warning' } | null; email?: string | null; signup?: boolean; google?: boolean; sms?: boolean }>();
const form = useForm({ email: props.email ?? '', password: '', remember: true });
const submit = () => form.post(route('login'), { onFinish: () => form.reset('password') });

const smsForm = useForm({ email: '', remember: true });
function bySms() {
    form.clearErrors();
    smsForm.email = form.email;
    smsForm.remember = form.remember;
    smsForm.post(route('login.sms'), { onError: (errors) => errors.email && form.setError('email', errors.email) });
}
</script>

<template>
    <Head title="Entrar" />
    <AuthLayout title="Entrar">
        <UiAlert v-if="notice" :tone="notice.tone" class="mb-5">{{ notice.text }}</UiAlert>
        <UiAlert v-if="status" tone="success" class="mb-5">{{ status }}</UiAlert>
        <form class="space-y-4" @submit.prevent="submit">
            <!-- Com o e-mail já preenchido (vindo do cadastro ou do código por SMS), o foco vai direto para a senha -->
            <UiInput id="email" v-model="form.email" label="E-mail" type="email" autocomplete="username" required :autofocus="!email" :error="form.errors.email" />
            <UiInput id="password" v-model="form.password" label="Senha" type="password" autocomplete="current-password" required :autofocus="!!email" :error="form.errors.password" />
            <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
                <UiCheckbox v-model="form.remember" label="Manter conectado" />
                <Link :href="route('password.request')" class="text-sm text-accent-600 hover:underline">Esqueci minha senha</Link>
            </div>
            <UiButton type="submit" variant="primary" block :loading="form.processing">Entrar</UiButton>
        </form>
        <LoginAlternatives class="mt-5" :google="google" :sms="sms" :sms-loading="smsForm.processing" @sms="bySms" />
        <template v-if="signup" #below>
            Não tem uma conta? <Link :href="route('signup')" class="font-medium text-accent-600 hover:underline">Experimente grátis</Link>
        </template>
    </AuthLayout>
</template>
