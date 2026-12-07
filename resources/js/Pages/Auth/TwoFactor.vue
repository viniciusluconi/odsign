<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import { ChevronRight, Password, ShieldLock } from '@/icons';
import AuthLayout from '@/Layouts/AuthLayout.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCodeInput from '@/Components/ui/UiCodeInput.vue';
import UiInput from '@/Components/ui/UiInput.vue';

/**
 * Entrar, segundo passo, no desenho da verificação das contas do Google (Material 3, 04/12/2026): o código do app
 * autenticador e, em "Tentar de outra forma", a outra forma: um código de recuperação (sem o celular).
 */
type Mode = 'app' | 'recovery';
defineProps<{ email: string }>();
const form = useForm({ code: '' });
const mode = ref<Mode>('app');
const choosing = ref(false);

function verify() {
    form.post(route('login.two-factor.verify'));
}

function use(next: Mode) {
    choosing.value = false;
    form.code = '';
    form.clearErrors();
    mode.value = next;
}

const options = computed(() =>
    [
        { mode: 'app' as Mode, icon: ShieldLock, title: 'Usar o app autenticador', detail: 'O código de 6 dígitos do app' },
        { mode: 'recovery' as Mode, icon: Password, title: 'Usar um código de recuperação', detail: 'Um dos códigos que você guardou ao ligar a verificação' },
    ].filter((o) => o.mode !== mode.value),
);
const icon = computed(() => (!choosing.value && mode.value === 'recovery' ? Password : ShieldLock));
const instruction = computed(() =>
    mode.value === 'recovery'
        ? 'Digite um dos códigos de recuperação que você guardou. Cada código vale uma vez.'
        : 'Abra o app autenticador no celular e digite o código de 6 dígitos do ODSign.',
);
</script>

<template>
    <Head title="Verificação em duas etapas" />
    <AuthLayout title="Verificação em duas etapas" subtitle="Para proteger a sua conta, confirme que é você." :account="email">
        <template #icon><component :is="icon" :size="24" /></template>

        <div v-if="choosing">
            <h2 class="ods-auth-section">Escolha como entrar</h2>
            <ul class="ods-auth-options">
                <li v-for="o in options" :key="o.mode">
                    <button type="button" class="ods-auth-option" @click="use(o.mode)">
                        <component :is="o.icon" :size="24" aria-hidden="true" />
                        <span><strong>{{ o.title }}</strong><small>{{ o.detail }}</small></span>
                        <ChevronRight :size="20" aria-hidden="true" />
                    </button>
                </li>
            </ul>
            <div class="ods-auth-actions">
                <UiButton variant="ghost" @click="choosing = false">Voltar</UiButton>
            </div>
        </div>

        <form v-else @submit.prevent="verify">
            <p class="ods-auth-text">{{ instruction }}</p>
            <UiCodeInput v-if="mode === 'app'" id="code" v-model="form.code" label="Código" required autofocus :error="form.errors.code" />
            <UiInput
                v-else
                id="recovery-code"
                v-model="form.code"
                label="Código de recuperação"
                required
                autofocus
                autocomplete="off"
                autocapitalize="none"
                spellcheck="false"
                placeholder="xxxxx-xxxxx"
                :error="form.errors.code"
            />
            <div class="ods-auth-actions">
                <UiButton variant="ghost" @click="choosing = true">Tentar de outra forma</UiButton>
                <UiButton variant="primary" type="submit" :loading="form.processing" :disabled="mode === 'app' && form.code.length < 6">Próxima</UiButton>
            </div>
        </form>

        <template #below>
            <UiButton variant="ghost" :href="route('login', { email })">Voltar ao login</UiButton>
        </template>
    </AuthLayout>
</template>
