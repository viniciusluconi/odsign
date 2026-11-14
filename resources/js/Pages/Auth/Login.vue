<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import AuthLayout from '@/Layouts/AuthLayout.vue';
import LoginAlternatives from '@/Components/Auth/LoginAlternatives.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCheckbox from '@/Components/ui/UiCheckbox.vue';
import UiAlert from '@/Components/ui/UiAlert.vue';

/** Entrar com e-mail e senha e, quando disponíveis, Continuar com o Google e Receber código por SMS (no e-mail digitado). */
const props = defineProps<{ status?: string | null; email?: string | null; signup?: boolean; google?: boolean; sms?: boolean }>();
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
    <AuthLayout title="Entrar" subtitle="Use seu e-mail e senha para acessar.">
        <UiAlert v-if="status" tone="success" class="mb-4">{{ status }}</UiAlert>
        <form class="space-y-4" @submit.prevent="submit">
            <UiInput id="email" v-model="form.email" label="E-mail" type="email" autocomplete="username" required autofocus :error="form.errors.email" />
            <UiInput id="password" v-model="form.password" label="Senha" type="password" autocomplete="current-password" required :error="form.errors.password" />
            <div class="flex items-center justify-between">
                <UiCheckbox v-model="form.remember" label="Manter conectado" />
                <Link :href="route('password.request')" class="text-sm text-accent-600 hover:underline">Esqueci minha senha</Link>
            </div>
            <UiButton type="submit" variant="primary" block :loading="form.processing">Entrar</UiButton>
        </form>
        <LoginAlternatives class="mt-4" :google="google" :sms="sms" :sms-loading="smsForm.processing" @sms="bySms" />
        <template v-if="signup" #below>
            <p class="mt-6 text-center text-sm text-ink-700">Não tem uma conta? <Link :href="route('signup')" class="font-medium text-accent-600 hover:underline">Experimente grátis</Link></p>
        </template>
    </AuthLayout>
</template>
