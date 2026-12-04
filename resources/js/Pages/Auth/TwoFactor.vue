<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AuthLayout from '@/Layouts/AuthLayout.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCodeInput from '@/Components/ui/UiCodeInput.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import { submitSmsCode } from '@/lib/firebaseSms';

/**
 * Entrar, segundo passo: o código enviado por SMS (abrir a página já envia) e, sem o celular, um código de recuperação.
 */
const props = defineProps<{ email: string; phone: string | null; cooldown: number; smsError: string | null }>();
const form = useForm({ code: '' });
// Código por SMS pelo Firebase: vai como o token do Firebase (o de recuperação vai como está).
const verify = () => (recovery.value ? form.post(route('login.two-factor.verify')) : submitSmsCode(form, 'two_factor', () => form.post(route('login.two-factor.verify'))));
const recovery = ref(false);
function toggle() {
    recovery.value = !recovery.value;
    form.code = '';
    form.clearErrors();
}

// Reenviar o SMS só depois do intervalo (o servidor também confere).
const wait = ref(props.cooldown);
let timer: ReturnType<typeof setInterval> | undefined;
function countdown(seconds: number) {
    wait.value = seconds;
    clearInterval(timer);
    timer = setInterval(() => (wait.value > 0 ? wait.value-- : clearInterval(timer)), 1000);
}
onMounted(() => countdown(props.cooldown));
onBeforeUnmount(() => clearInterval(timer));
const resending = ref(false);
function resend() {
    router.post(route('login.two-factor.sms'), {}, {
        preserveScroll: true,
        onStart: () => (resending.value = true),
        onSuccess: (page) => {
            if (!(page.props.errors as Record<string, string> | undefined)?.code) {
                countdown(60);
            }
        },
        onFinish: () => (resending.value = false),
    });
}

const subtitle = computed(() => {
    if (recovery.value) {
        return 'Digite um dos códigos de recuperação que você guardou.';
    }
    return `Digite o código de 6 dígitos que enviamos por SMS para ${props.phone ?? 'o seu celular'}.`;
});
</script>

<template>
    <Head title="Verificação em duas etapas" />
    <AuthLayout title="Verificação em duas etapas" :subtitle="subtitle">
        <form class="space-y-4" @submit.prevent="verify">
            <UiCodeInput v-if="!recovery" id="code" v-model="form.code" required autofocus :error="form.errors.code || smsError" />
            <UiInput v-else id="recovery-code" v-model="form.code" label="Código de recuperação" required autofocus autocomplete="off" autocapitalize="none" spellcheck="false" placeholder="xxxxx-xxxxx" :error="form.errors.code" />
            <UiButton variant="primary" type="submit" class="w-full" :loading="form.processing" :disabled="!recovery && form.code.length < 6">Entrar</UiButton>
        </form>
        <div class="mt-4 flex flex-wrap items-center justify-between gap-2 text-sm">
            <UiButton v-if="!recovery" variant="link" class="min-h-11" :loading="resending" :disabled="wait > 0" @click="resend">{{ wait > 0 ? `Reenviar em ${wait} s` : 'Reenviar código' }}</UiButton>
            <UiButton variant="link" class="min-h-11" @click="toggle">{{ recovery ? 'Usar o código por SMS' : 'Usar um código de recuperação' }}</UiButton>
            <UiButton variant="link" class="min-h-11" :href="route('login', { email })">Voltar</UiButton>
        </div>
    </AuthLayout>
</template>
