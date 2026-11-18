<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { MessageSquareText } from '@/icons';
import AuthLayout from '@/Layouts/AuthLayout.vue';
import OrDivider from '@/Components/Auth/OrDivider.vue';
import WhatsAppIcon from '@/Components/icons/WhatsAppIcon.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiAlert from '@/Components/ui/UiAlert.vue';

const props = defineProps<{ status?: string | null; whatsapp?: boolean; sms?: boolean }>();
const form = useForm({ email: '' });
/**
 * Mesmo e-mail, outro canal: código de 6 dígitos no celular confirmado da conta (WhatsApp ou SMS da plataforma). Os
 * botões ficam sempre ativos, como o "Receber código por SMS" do login: sem o e-mail, o servidor diz no campo o que falta.
 */
const via = ref<'whatsapp' | 'sms' | null>(null);
function byPhone(channel: 'whatsapp' | 'sms') {
    via.value = channel;
    form.post(route(channel === 'sms' ? 'password.sms' : 'password.whatsapp'), { onFinish: () => (via.value = null) });
}
const phone = computed(() => !!props.whatsapp || !!props.sms);
const subtitle = computed(() =>
    phone.value ? 'Digite o e-mail da sua conta. Você recebe um link por e-mail ou um código no celular confirmado.' : 'Digite o e-mail da sua conta. Enviaremos um link para você criar uma nova senha.',
);
</script>

<template>
    <Head title="Recuperar senha" />
    <AuthLayout title="Recuperar senha" :subtitle="subtitle">
        <UiAlert v-if="status" tone="success" class="mb-5">{{ status }}</UiAlert>
        <form class="space-y-4" @submit.prevent="form.post(route('password.email'))">
            <UiInput id="email" v-model="form.email" label="E-mail" type="email" autocomplete="email" required autofocus :error="form.errors.email" />
            <UiButton type="submit" variant="primary" block :loading="form.processing && !via">Enviar link por e-mail</UiButton>
        </form>
        <div v-if="phone" class="mt-5 space-y-3">
            <OrDivider />
            <UiButton v-if="whatsapp" variant="secondary" block :loading="via === 'whatsapp'" :disabled="form.processing" @click="byPhone('whatsapp')"><WhatsAppIcon v-if="via !== 'whatsapp'" :size="20" />Receber código pelo WhatsApp</UiButton>
            <UiButton v-if="sms" variant="secondary" block :loading="via === 'sms'" :disabled="form.processing" @click="byPhone('sms')"><MessageSquareText v-if="via !== 'sms'" :size="20" />Receber código por SMS</UiButton>
        </div>
        <template #below>
            <Link :href="route('login')" class="text-accent-600 hover:underline">Voltar para o login</Link>
        </template>
    </AuthLayout>
</template>
