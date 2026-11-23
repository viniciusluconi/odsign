<script setup lang="ts">
import { ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { WhatsApp as WhatsAppIcon, MessageSquareText } from '@/icons';
import AuthLayout from '@/Layouts/AuthLayout.vue';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCodeInput from '@/Components/ui/UiCodeInput.vue';
import UiResendButton from '@/Components/ui/UiResendButton.vue';
import UiTooltip from '@/Components/ui/UiTooltip.vue';
import { useCountdown } from '@/composables/useCountdown';
import { codeHint } from '@/lib/validation';

/** Recuperação de senha pelo WhatsApp ou SMS: o código certo leva à tela de nova senha (mesma do link por e-mail). */
const props = defineProps<{ email: string; channel?: 'whatsapp' | 'sms'; ttl: number; resendIn: number }>();
const sms = props.channel === 'sms';
const form = useForm({ code: '' });
const { wait, restart } = useCountdown(() => props.resendIn);
const resending = ref(false);
function resend() {
    router.post(route(sms ? 'password.sms' : 'password.whatsapp'), { email: props.email }, { onStart: () => (resending.value = true), onFinish: () => ((resending.value = false), restart()) });
}
</script>

<template>
    <Head :title="sms ? 'Código por SMS' : 'Código pelo WhatsApp'" />
    <AuthLayout title="Digite o código" subtitle="Para criar uma nova senha.">
        <UiAlert tone="accent" :icon="sms ? MessageSquareText : WhatsAppIcon" class="mb-5">
            <p>Se <b class="break-all">{{ email }}</b> estiver cadastrado com um celular confirmado, enviamos um código {{ sms ? 'por SMS' : 'pelo WhatsApp' }}. Ele vale por {{ ttl }} minutos.</p>
        </UiAlert>
        <form class="space-y-4" @submit.prevent="form.post(route('password.code.verify'))">
            <UiCodeInput id="code" v-model="form.code" required autofocus :error="form.errors.code" />
            <UiTooltip class="w-full" :text="codeHint(form.code)">
                <UiButton type="submit" variant="primary" block :loading="form.processing" :disabled="form.code.length !== 6">Continuar</UiButton>
            </UiTooltip>
            <div class="flex flex-wrap items-center justify-between gap-x-4 text-sm">
                <UiResendButton :wait="wait" :sending="resending" @resend="resend" />
                <UiButton variant="link" class="min-h-11" :href="route('password.request')">Receber o link por e-mail</UiButton>
            </div>
        </form>
    </AuthLayout>
</template>
