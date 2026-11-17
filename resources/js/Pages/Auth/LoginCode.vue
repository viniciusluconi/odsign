<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { MessageSquareText } from '@/icons';
import AuthLayout from '@/Layouts/AuthLayout.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiInput from '@/Components/ui/UiInput.vue';

/** Entrar com código por SMS: o código no celular confirmado da conta do e-mail digitado no login. */
const props = defineProps<{ email: string; ttl: number; resendIn: number }>();
const form = useForm({ code: '' });
const wait = ref(props.resendIn);
let timer: ReturnType<typeof setInterval> | undefined;
onMounted(() => (timer = setInterval(() => (wait.value = Math.max(0, wait.value - 1)), 1000)));
onBeforeUnmount(() => clearInterval(timer));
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
            onFinish: () => ((resending.value = false), (wait.value = props.resendIn)),
        },
    );
}
const onlyDigits = (v: string | number | null | undefined) => (form.code = String(v ?? '').replace(/\D/g, '').slice(0, 6));
</script>

<template>
    <Head title="Código por SMS" />
    <AuthLayout title="Digite o código" subtitle="Para entrar na sua conta.">
        <div class="mb-5 flex items-start gap-3 rounded-canto bg-accent-100 p-3 text-sm">
            <MessageSquareText :size="20" class="shrink-0 text-accent-600" />
            <p class="min-w-0">Se <b class="break-all">{{ email }}</b> estiver cadastrado com um celular confirmado, enviamos um código por SMS. Ele vale por {{ ttl }} minutos.</p>
        </div>
        <form class="space-y-4" @submit.prevent="form.post(route('login.code.verify'))">
            <UiInput id="code" :model-value="form.code" label="Código de 6 dígitos" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required autofocus class="text-center text-2xl tracking-[0.5em] tabular-nums" :error="form.errors.code" @update:model-value="onlyDigits" />
            <UiButton type="submit" variant="primary" block :loading="form.processing" :disabled="form.code.length !== 6">Entrar</UiButton>
            <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 text-sm">
                <button type="button" class="text-accent-600 hover:underline disabled:text-ink-500 disabled:no-underline" :disabled="wait > 0 || resending" @click="resend">{{ wait > 0 ? `Reenviar em ${wait} s` : 'Reenviar código' }}</button>
                <Link :href="route('login', { email })" class="text-accent-600 hover:underline">Entrar com a senha</Link>
            </div>
        </form>
    </AuthLayout>
</template>
