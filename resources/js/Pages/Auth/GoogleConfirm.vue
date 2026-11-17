<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { MessageSquareText } from '@/icons';
import AuthLayout from '@/Layouts/AuthLayout.vue';
import GoogleIcon from '@/Components/icons/GoogleIcon.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiInput from '@/Components/ui/UiInput.vue';

/**
 * Primeira entrada com o Google numa conta já usada: a pessoa confirma uma vez, com a senha atual ou com o código por
 * SMS no celular confirmado, antes de o Google ficar ligado à conta (App\Services\Auth\GoogleLogin).
 */
const props = defineProps<{ email: string; googleEmail: string; sms: string | null; ttl: number; resendIn: number }>();

const passwordForm = useForm({ password: '' });
const confirmPassword = () => passwordForm.post(route('google.confirm.password'), { onFinish: () => passwordForm.reset('password') });

const codeForm = useForm({ code: '' });
const sent = ref(props.resendIn > 0);
const sending = ref(false);
const wait = ref(props.resendIn);
let timer: ReturnType<typeof setInterval> | undefined;
onMounted(() => (timer = setInterval(() => (wait.value = Math.max(0, wait.value - 1)), 1000)));
onBeforeUnmount(() => clearInterval(timer));
// O erro do envio (intervalo, limite, falha) volta em errors.code: aparece no campo do código ou, antes do primeiro
// envio, abaixo do botão.
const smsError = ref('');
function sendCode() {
    smsError.value = '';
    codeForm.clearErrors();
    router.post(
        route('google.confirm.sms'),
        {},
        {
            preserveScroll: true,
            onStart: () => (sending.value = true),
            onFinish: () => (sending.value = false),
            onSuccess: () => ((sent.value = true), (wait.value = 60)),
            onError: (errors) => {
                if (!errors.code) return;
                if (sent.value) codeForm.setError('code', errors.code);
                else smsError.value = errors.code;
            },
        },
    );
}
const onlyDigits = (v: string | number | null | undefined) => (codeForm.code = String(v ?? '').replace(/\D/g, '').slice(0, 6));
const confirmCode = () => codeForm.post(route('google.confirm.code'));
const cancel = () => router.post(route('google.confirm.cancel'));
</script>

<template>
    <Head title="Confirme que é você" />
    <AuthLayout title="Confirme que é você" subtitle="Primeira entrada com o Google nesta conta.">
        <div class="mb-5 flex items-start gap-3 rounded-canto bg-accent-100 p-3 text-sm">
            <GoogleIcon :size="20" class="shrink-0" />
            <p class="min-w-0">
                Para ligar a conta Google <b class="break-all">{{ googleEmail }}</b> à sua conta <b class="break-all">{{ email }}</b>, confirme uma vez com a senha atual{{ sms ? ' ou com um código por SMS' : '' }}. Depois, é só continuar com o Google.
            </p>
        </div>
        <form class="space-y-4" @submit.prevent="confirmPassword">
            <UiInput id="password" v-model="passwordForm.password" label="Senha atual" type="password" autocomplete="current-password" required autofocus :error="passwordForm.errors.password" />
            <UiButton type="submit" variant="primary" block :loading="passwordForm.processing">Confirmar e entrar</UiButton>
        </form>
        <template v-if="sms">
            <div class="my-5 flex items-center gap-3 text-xs text-ink-700" aria-hidden="true"><span class="h-px flex-1 bg-ink-100" />ou<span class="h-px flex-1 bg-ink-100" /></div>
            <template v-if="!sent">
                <UiButton variant="secondary" block :loading="sending" @click="sendCode"><MessageSquareText v-if="!sending" :size="20" />Receber código por SMS em {{ sms }}</UiButton>
                <p v-if="smsError" class="ods-error" role="alert">{{ smsError }}</p>
            </template>
            <form v-else class="space-y-4" @submit.prevent="confirmCode">
                <UiInput id="code" :model-value="codeForm.code" label="Código de 6 dígitos" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required class="text-center text-2xl tracking-[0.5em] tabular-nums" :error="codeForm.errors.code" :help="`Enviado por SMS para ${sms}. Vale por ${ttl} minutos.`" @update:model-value="onlyDigits" />
                <UiButton type="submit" variant="secondary" block :loading="codeForm.processing" :disabled="codeForm.code.length !== 6">Confirmar com o código</UiButton>
                <button type="button" class="text-sm text-accent-600 hover:underline disabled:text-ink-500 disabled:no-underline" :disabled="wait > 0 || sending" @click="sendCode">{{ wait > 0 ? `Reenviar em ${wait} s` : 'Reenviar código' }}</button>
            </form>
        </template>
        <template #below>
            <button type="button" class="text-accent-600 hover:underline" @click="cancel">Voltar para o login</button>
        </template>
    </AuthLayout>
</template>
