<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { MessageCircle, MessageSquareText } from '@lucide/vue';
import AuthLayout from '@/Layouts/AuthLayout.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiAlert from '@/Components/ui/UiAlert.vue';

const props = defineProps<{ status?: string | null; whatsapp?: boolean; sms?: boolean }>();
const form = useForm({ email: '' });
/** Mesmo e-mail, outro canal: código de 6 dígitos no celular confirmado da conta (WhatsApp ou SMS da plataforma). */
const byWhatsApp = () => form.post(route('password.whatsapp'));
const bySms = () => form.post(route('password.sms'));
const subtitle = () => {
    const phone = [props.whatsapp ? 'no WhatsApp' : null, props.sms ? 'por SMS' : null].filter(Boolean).join(' ou ');
    return phone ? `Receba um link por e-mail ou um código ${phone} no seu celular confirmado.` : 'Enviaremos um link para você criar uma nova senha.';
};
</script>

<template>
    <Head title="Recuperar senha" />
    <AuthLayout title="Recuperar senha" :subtitle="subtitle()">
        <UiAlert v-if="status" tone="success" class="mb-4">{{ status }}</UiAlert>
        <form class="space-y-4" @submit.prevent="form.post(route('password.email'))">
            <UiInput id="email" v-model="form.email" label="E-mail" type="email" required autofocus :error="form.errors.email" />
            <UiButton type="submit" variant="primary" block :loading="form.processing">Enviar link por e-mail</UiButton>
            <template v-if="whatsapp || sms">
                <div class="flex items-center gap-3 text-xs text-ink-500" aria-hidden="true"><span class="h-px flex-1 bg-ink-100" />ou<span class="h-px flex-1 bg-ink-100" /></div>
                <UiButton v-if="whatsapp" variant="secondary" block :disabled="form.processing || !form.email" @click="byWhatsApp"><MessageCircle :size="18" />Receber código pelo WhatsApp</UiButton>
                <UiButton v-if="sms" variant="secondary" block :disabled="form.processing || !form.email" @click="bySms"><MessageSquareText :size="18" />Receber código por SMS</UiButton>
            </template>
            <Link :href="route('login')" class="block text-center text-sm text-accent-600 hover:underline">Voltar para o login</Link>
        </form>
    </AuthLayout>
</template>
