<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { ChevronRight, Password, ShieldLock, Sms } from '@/icons';
import AuthLayout from '@/Layouts/AuthLayout.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCodeInput from '@/Components/ui/UiCodeInput.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiResendButton from '@/Components/ui/UiResendButton.vue';
import { useCountdown } from '@/composables/useCountdown';
import { submitSmsCode } from '@/lib/firebaseSms';

/**
 * Entrar, segundo passo, no desenho da verificação das contas do Google (Material 3, 04/12/2026): o código enviado por
 * SMS (abrir a página já envia) e, em "Tentar de outra forma", a outra forma: um código de recuperação (sem o celular).
 */
type Mode = 'sms' | 'recovery';
const props = defineProps<{ email: string; phone: string | null; cooldown: number; smsError: string | null; sendOnOpen: boolean }>();
const form = useForm({ code: '' });
const mode = ref<Mode>('sms');
const choosing = ref(false);
const { wait, restart } = useCountdown(() => props.cooldown);

// Aberta por carregamento completo (a volta do Google ou da Apple), a página chega sem o código enviado: recarregar os
// dados pelo Inertia leva o aviso de que o navegador sabe pedir o SMS ao Firebase (app.ts), e o servidor envia por ele.
onMounted(() => {
    if (props.sendOnOpen) router.reload({ only: ['cooldown', 'smsError', 'sendOnOpen'] });
});

// O código por SMS vai como o token do Firebase; o de recuperação vai como está.
function verify() {
    const send = () => form.post(route('login.two-factor.verify'));
    if (mode.value === 'sms') void submitSmsCode(form, 'two_factor', send);
    else send();
}

function use(next: Mode) {
    choosing.value = false;
    form.code = '';
    form.clearErrors();
    mode.value = next;
}

const resending = ref(false);
function resend() {
    router.post(route('login.two-factor.sms'), {}, {
        preserveScroll: true,
        onStart: () => (resending.value = true),
        onSuccess: (page) => {
            if (!(page.props.errors as Record<string, string> | undefined)?.code) restart(60);
        },
        onFinish: () => (resending.value = false),
    });
}

const options = computed(() =>
    [
        { mode: 'sms' as Mode, icon: Sms, title: 'Receber um código por SMS', detail: `Enviado para ${props.phone ?? 'o seu celular'}` },
        { mode: 'recovery' as Mode, icon: Password, title: 'Usar um código de recuperação', detail: 'Um dos códigos que você guardou ao ligar a verificação' },
    ].filter((o) => o.mode !== mode.value),
);
const icon = computed(() => (choosing.value ? ShieldLock : mode.value === 'sms' ? Sms : Password));
const instruction = computed(() =>
    mode.value === 'recovery'
        ? 'Digite um dos códigos de recuperação que você guardou. Cada código vale uma vez.'
        : `Enviamos um código de 6 dígitos por SMS para ${props.phone ?? 'o seu celular'}.`,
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
            <UiCodeInput v-if="mode === 'sms'" id="code" v-model="form.code" label="Código" required autofocus :error="form.errors.code || smsError" />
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
            <UiResendButton v-if="mode === 'sms'" :wait="wait" :sending="resending" class="mt-2" @resend="resend" />
            <div class="ods-auth-actions">
                <UiButton variant="ghost" @click="choosing = true">Tentar de outra forma</UiButton>
                <UiButton variant="primary" type="submit" :loading="form.processing" :disabled="mode === 'sms' && form.code.length < 6">Próxima</UiButton>
            </div>
        </form>

        <template #below>
            <UiButton variant="ghost" :href="route('login', { email })">Voltar ao login</UiButton>
        </template>
    </AuthLayout>
</template>
