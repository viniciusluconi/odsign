<script setup lang="ts">
import { ref } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import AuthLayout from '@/Layouts/AuthLayout.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCodeInput from '@/Components/ui/UiCodeInput.vue';
import UiInput from '@/Components/ui/UiInput.vue';

/** Entrar, segundo passo: o código do app autenticador ou, sem o celular, um código de recuperação. */
defineProps<{ email: string }>();
const form = useForm({ code: '' });
const recovery = ref(false);
function toggle() {
    recovery.value = !recovery.value;
    form.code = '';
    form.clearErrors();
}
</script>

<template>
    <Head title="Verificação em duas etapas" />
    <AuthLayout title="Verificação em duas etapas" :subtitle="recovery ? 'Digite um dos códigos de recuperação que você guardou.' : 'Digite o código de 6 dígitos do seu app autenticador.'">
        <form class="space-y-4" @submit.prevent="form.post(route('login.two-factor.verify'))">
            <UiCodeInput v-if="!recovery" id="code" v-model="form.code" required autofocus :error="form.errors.code" />
            <UiInput v-else id="recovery-code" v-model="form.code" label="Código de recuperação" required autofocus autocomplete="off" autocapitalize="none" spellcheck="false" placeholder="xxxxx-xxxxx" :error="form.errors.code" />
            <UiButton variant="primary" type="submit" class="w-full" :loading="form.processing" :disabled="!recovery && form.code.length < 6">Entrar</UiButton>
        </form>
        <div class="mt-4 flex flex-wrap items-center justify-between gap-2 text-sm">
            <UiButton variant="link" class="min-h-11" @click="toggle">{{ recovery ? 'Usar o app autenticador' : 'Usar um código de recuperação' }}</UiButton>
            <UiButton variant="link" class="min-h-11" :href="route('login', { email })">Voltar</UiButton>
        </div>
    </AuthLayout>
</template>
