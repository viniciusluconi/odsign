<script setup lang="ts">
import { computed } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import AuthLayout from '@/Layouts/AuthLayout.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import { confirmError, passwordError, PASSWORD_MIN } from '@/lib/validation';

const props = defineProps<{ token: string; email: string }>();
const form = useForm({ token: props.token, email: props.email, password: '', password_confirmation: '' });
const localError = computed(() => (form.password ? passwordError(form.password) : null));
const confirmErr = computed(() => (form.password_confirmation ? confirmError(form.password, form.password_confirmation) : null));
</script>

<template>
    <Head title="Nova senha" />
    <AuthLayout title="Criar nova senha">
        <form class="space-y-4" @submit.prevent="form.post(route('password.update'))">
            <UiInput id="email" v-model="form.email" label="E-mail" type="email" autocomplete="username" required :error="form.errors.email" />
            <UiInput id="password" v-model="form.password" label="Nova senha" type="password" autocomplete="new-password" required :help="`Mínimo de ${PASSWORD_MIN} caracteres.`" :error="form.errors.password || localError" />
            <UiInput id="password_confirmation" v-model="form.password_confirmation" label="Confirmar senha" type="password" autocomplete="new-password" required :error="confirmErr" />
            <UiButton type="submit" variant="primary" block :loading="form.processing" :disabled="!!localError || !!confirmErr">Salvar senha</UiButton>
        </form>
    </AuthLayout>
</template>
