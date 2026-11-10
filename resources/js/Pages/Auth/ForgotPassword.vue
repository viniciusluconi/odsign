<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import AuthLayout from '@/Layouts/AuthLayout.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiAlert from '@/Components/ui/UiAlert.vue';

defineProps<{ status?: string | null }>();
const form = useForm({ email: '' });
</script>

<template>
    <Head title="Recuperar senha" />
    <AuthLayout title="Recuperar senha" subtitle="Enviaremos um link para você criar uma nova senha.">
        <UiAlert v-if="status" tone="success" class="mb-4">{{ status }}</UiAlert>
        <form class="space-y-4" @submit.prevent="form.post(route('password.email'))">
            <UiInput id="email" v-model="form.email" label="E-mail" type="email" required autofocus :error="form.errors.email" />
            <UiButton type="submit" variant="primary" block :loading="form.processing">Enviar link</UiButton>
            <Link :href="route('login')" class="block text-center text-sm text-info-600 hover:underline">Voltar para o login</Link>
        </form>
    </AuthLayout>
</template>
