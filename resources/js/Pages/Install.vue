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
    <AuthLayout title="Primeira instalação" subtitle="Crie a empresa e o usuário Superadmin. Esta tela só aparece uma vez." wide>
        <UiAlert v-if="props.database.ok" tone="success" class="mb-5">Banco de dados conectado ({{ props.database.driver }}).</UiAlert>
        <UiAlert v-else tone="danger" class="mb-5" title="Banco indisponível">{{ props.database.error }}</UiAlert>
        <!-- Duas colunas no computador (empresa e nome; senha e confirmação), uma no celular -->
        <form class="grid grid-cols-1 gap-x-4 gap-y-6 sm:grid-cols-2" @submit.prevent="form.post(route('install.store'))">
            <UiInput id="company" v-model="form.company" label="Nome da empresa" autocomplete="organization" required :error="form.errors.company" />
            <UiInput id="name" v-model="form.name" label="Seu nome" autocomplete="name" required :error="form.errors.name" />
            <div class="sm:col-span-2"><UiInput id="email" v-model="form.email" label="E-mail" type="email" autocomplete="username" required :error="form.errors.email" /></div>
            <UiInput id="password" v-model="form.password" label="Senha" type="password" autocomplete="new-password" required :help="`Mínimo de ${PASSWORD_MIN} caracteres.`" :error="form.errors.password || pwError" />
            <UiInput id="password_confirmation" v-model="form.password_confirmation" label="Confirmar senha" type="password" autocomplete="new-password" required :error="cfError" />
            <div class="ods-auth-actions !mt-4 sm:col-span-2">
                <UiButton type="submit" variant="primary" :loading="form.processing" :disabled="!props.database.ok || !!pwError || !!cfError">Concluir instalação</UiButton>
            </div>
        </form>
    </AuthLayout>
</template>
