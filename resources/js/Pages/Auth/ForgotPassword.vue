<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import { WhatsApp as WhatsAppIcon, Sms, KeyRound } from '@/icons';
import AuthLayout from '@/Layouts/AuthLayout.vue';
import OrDivider from '@/Components/Auth/OrDivider.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiAlert from '@/Components/ui/UiAlert.vue';
import { smsCaptcha, type FirebaseSmsConfig } from '@/lib/firebaseSms';

const props = defineProps<{ status?: string | null; whatsapp?: boolean; sms?: boolean; captcha?: FirebaseSmsConfig | null }>();
const form = useForm({ email: '' });
/**
 * Mesmo e-mail, outro canal: código de 6 dígitos no celular confirmado da conta (WhatsApp ou SMS da plataforma). Os
 * botões ficam sempre ativos, como o "Receber código por SMS" do login: sem o e-mail, o servidor diz no campo o que falta.
 */
const via = ref<'whatsapp' | 'sms' | null>(null);
async function byPhone(channel: 'whatsapp' | 'sms') {
    if (via.value) return;
    via.value = channel;
    const captcha = channel === 'sms' && form.email ? await smsCaptcha(props.captcha) : {};
    form.transform((data) => ({ ...data, ...captcha })).post(route(channel === 'sms' ? 'password.sms' : 'password.whatsapp'), { onFinish: () => (via.value = null) });
}
const phone = computed(() => !!props.whatsapp || !!props.sms);
const subtitle = computed(() =>
    phone.value ? 'Digite o e-mail da sua conta. Você recebe um link por e-mail ou um código no celular confirmado.' : 'Digite o e-mail da sua conta. Enviaremos um link para você criar uma nova senha.',
);
</script>

<template>
    <Head title="Recuperar senha" />
    <AuthLayout title="Recuperar senha" :subtitle="subtitle">
        <template #icon><KeyRound :size="24" /></template>
        <UiAlert v-if="status" tone="success" class="mb-4">{{ status }}</UiAlert>
        <form class="space-y-6" @submit.prevent="form.post(route('password.email'))">
            <UiInput id="email" v-model="form.email" label="E-mail" type="email" autocomplete="email" required autofocus :error="form.errors.email" />
            <UiButton type="submit" variant="primary" block :loading="form.processing && !via" :disabled="!!via">Enviar link por e-mail</UiButton>
        </form>
        <div v-if="phone" class="mt-5 space-y-3">
            <OrDivider />
            <UiButton v-if="whatsapp" variant="secondary" block :loading="via === 'whatsapp'" :disabled="form.processing || !!via" @click="byPhone('whatsapp')"><WhatsAppIcon v-if="via !== 'whatsapp'" :size="20" />Receber código pelo WhatsApp</UiButton>
            <UiButton v-if="sms" variant="secondary" block :loading="via === 'sms'" :disabled="form.processing || !!via" @click="byPhone('sms')"><Sms v-if="via !== 'sms'" :size="20" />Receber código por SMS</UiButton>
        </div>
        <template #below>
            <UiButton variant="ghost" :href="route('login')">Voltar para o login</UiButton>
        </template>
    </AuthLayout>
</template>
