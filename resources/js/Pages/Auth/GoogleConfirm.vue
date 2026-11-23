<script setup lang="ts">
import { ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { MessageSquareText } from '@/icons';
import AuthLayout from '@/Layouts/AuthLayout.vue';
import OrDivider from '@/Components/Auth/OrDivider.vue';
import GoogleIcon from '@/Components/icons/GoogleIcon.vue';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCodeInput from '@/Components/ui/UiCodeInput.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiResendButton from '@/Components/ui/UiResendButton.vue';
import UiTooltip from '@/Components/ui/UiTooltip.vue';
import { useCountdown } from '@/composables/useCountdown';
import { codeHint } from '@/lib/validation';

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
const { wait, restart } = useCountdown(() => props.resendIn);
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
            onSuccess: () => ((sent.value = true), restart(60)),
            onError: (errors) => {
                if (!errors.code) return;
                if (sent.value) codeForm.setError('code', errors.code);
                else smsError.value = errors.code;
            },
        },
    );
}
const confirmCode = () => codeForm.post(route('google.confirm.code'));
const canceling = ref(false);
const cancel = () => router.post(route('google.confirm.cancel'), {}, { onStart: () => (canceling.value = true), onFinish: () => (canceling.value = false) });
</script>

<template>
    <Head title="Confirme que é você" />
    <AuthLayout title="Confirme que é você" subtitle="Primeira entrada com o Google nesta conta.">
        <UiAlert tone="accent" :icon="GoogleIcon" class="mb-5">
            <p>
                Para ligar a conta Google <b class="break-all">{{ googleEmail }}</b> à sua conta <b class="break-all">{{ email }}</b>, confirme uma vez com a senha atual{{ sms ? ' ou com um código por SMS' : '' }}. Depois, é só continuar com o Google.
            </p>
        </UiAlert>
        <form class="space-y-4" @submit.prevent="confirmPassword">
            <UiInput id="password" v-model="passwordForm.password" label="Senha atual" type="password" autocomplete="current-password" required autofocus :error="passwordForm.errors.password" />
            <UiButton type="submit" variant="primary" block :loading="passwordForm.processing">Confirmar e entrar</UiButton>
        </form>
        <template v-if="sms">
            <OrDivider class="my-5" />
            <template v-if="!sent">
                <UiButton variant="secondary" block :loading="sending" @click="sendCode"><MessageSquareText v-if="!sending" :size="20" />Receber código por SMS em {{ sms }}</UiButton>
                <p v-if="smsError" class="ods-error" role="alert">{{ smsError }}</p>
            </template>
            <form v-else class="space-y-4" @submit.prevent="confirmCode">
                <UiCodeInput id="code" v-model="codeForm.code" required :error="codeForm.errors.code" :help="`Enviado por SMS para ${sms}. Vale por ${ttl} minutos.`" />
                <UiTooltip class="w-full" :text="codeHint(codeForm.code)">
                    <UiButton type="submit" variant="secondary" block :loading="codeForm.processing" :disabled="codeForm.code.length !== 6">Confirmar com o código</UiButton>
                </UiTooltip>
                <UiResendButton :wait="wait" :sending="sending" @resend="sendCode" />
            </form>
        </template>
        <template #below>
            <UiButton variant="link" :loading="canceling" @click="cancel">Voltar para o login</UiButton>
        </template>
    </AuthLayout>
</template>
