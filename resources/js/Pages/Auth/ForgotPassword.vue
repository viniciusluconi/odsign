<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { MessageCircle } from '@lucide/vue';
import AuthLayout from '@/Layouts/AuthLayout.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiAlert from '@/Components/ui/UiAlert.vue';

defineProps<{ status?: string | null; whatsapp?: boolean }>();
const form = useForm({ email: '' });
/** Mesmo e-mail, outro canal: código de 6 dígitos no celular confirmado da conta (WhatsApp da plataforma). */
const byWhatsApp = () => form.post(route('password.whatsapp'));
</script>

<template>
    <Head title="Recuperar senha" />
    <AuthLayout title="Recuperar senha" :subtitle="whatsapp ? 'Receba um link por e-mail ou um código no WhatsApp do seu celular confirmado.' : 'Enviaremos um link para você criar uma nova senha.'">
        <UiAlert v-if="status" tone="success" class="mb-4">{{ status }}</UiAlert>
        <form class="space-y-4" @submit.prevent="form.post(route('password.email'))">
            <UiInput id="email" v-model="form.email" label="E-mail" type="email" required autofocus :error="form.errors.email" />
            <UiButton type="submit" variant="primary" block :loading="form.processing">Enviar link por e-mail</UiButton>
            <template v-if="whatsapp">
                <div class="flex items-center gap-3 text-xs text-ink-500" aria-hidden="true"><span class="h-px flex-1 bg-ink-100" />ou<span class="h-px flex-1 bg-ink-100" /></div>
                <UiButton variant="secondary" block :disabled="form.processing || !form.email" @click="byWhatsApp"><MessageCircle :size="18" />Receber código pelo WhatsApp</UiButton>
            </template>
            <Link :href="route('login')" class="block text-center text-sm text-accent-600 hover:underline">Voltar para o login</Link>
        </form>
    </AuthLayout>
</template>
