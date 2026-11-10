<script setup lang="ts">
import { computed } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import AuthLayout from '@/Layouts/AuthLayout.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiAlert from '@/Components/ui/UiAlert.vue';
import { confirmError, passwordError, PASSWORD_MIN } from '@/lib/validation';

const props = defineProps<{ database: { ok: boolean; driver: string; error: string | null } }>();
const form = useForm({ company: '', name: '', email: '', password: '', password_confirmation: '' });
const pwError = computed(() => (form.password ? passwordError(form.password) : null));
const cfError = computed(() => (form.password_confirmation ? confirmError(form.password, form.password_confirmation) : null));
</script>

<template>
    <Head title="Instalação" />
    <AuthLayout title="Primeira instalação" subtitle="Crie a empresa e o usuário Superadmin. Esta tela só aparece uma vez.">
        <UiAlert v-if="props.database.ok" tone="success" class="mb-4">Banco de dados conectado ({{ props.database.driver }}).</UiAlert>
        <UiAlert v-else tone="danger" class="mb-4" title="Banco indisponível">{{ props.database.error }}</UiAlert>
        <form class="space-y-4" @submit.prevent="form.post(route('install.store'))">
            <UiInput id="company" v-model="form.company" label="Nome da empresa" required :error="form.errors.company" />
            <UiInput id="name" v-model="form.name" label="Seu nome" required :error="form.errors.name" />
            <UiInput id="email" v-model="form.email" label="E-mail" type="email" required :error="form.errors.email" />
            <UiInput id="password" v-model="form.password" label="Senha" type="password" required :help="`Mínimo de ${PASSWORD_MIN} caracteres.`" :error="form.errors.password || pwError" />
            <UiInput id="password_confirmation" v-model="form.password_confirmation" label="Confirmar senha" type="password" required :error="cfError" />
            <UiButton type="submit" variant="primary" block :loading="form.processing" :disabled="!props.database.ok || !!pwError || !!cfError">Concluir instalação</UiButton>
        </form>
    </AuthLayout>
</template>
