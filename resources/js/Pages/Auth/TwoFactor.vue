<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { ChevronRight, Password, ShieldLock, WhatsApp as WhatsAppIcon } from '@/icons';
import AuthLayout from '@/Layouts/AuthLayout.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCodeInput from '@/Components/ui/UiCodeInput.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiResendButton from '@/Components/ui/UiResendButton.vue';
import { useCountdown } from '@/composables/useCountdown';

/**
 * Entrar, segundo passo, no desenho da verificação das contas do Google (Material 3, 04/12/2026): o código da forma
 * escolhida (app autenticador ou WhatsApp, que o servidor já enviou ao abrir a página, com Reenviar) e, em "Tentar de
 * outra forma", um código de recuperação (sem o celular).
 */
type Mode = 'app' | 'recovery';
const props = defineProps<{ email: string; method: 'totp' | 'whatsapp'; phone: string | null; resendIn: number; sendError: string | null }>();
const form = useForm({ code: '' });
const mode = ref<Mode>('app');
const choosing = ref(false);
const whatsapp = computed(() => props.method === 'whatsapp');

// Reenviar o código pelo WhatsApp depois do intervalo (o servidor também confere).
const { wait } = useCountdown(() => props.resendIn);
const resending = ref(false);
function resend() {
    router.post(route('login.two-factor.whatsapp'), {}, { preserveScroll: true, onStart: () => (resending.value = true), onFinish: () => (resending.value = false) });
}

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
        whatsapp.value
            ? { mode: 'app' as Mode, icon: WhatsAppIcon, title: 'Usar o código pelo WhatsApp', detail: `O código de 6 dígitos enviado para ${props.phone ?? 'o seu celular'}` }
            : { mode: 'app' as Mode, icon: ShieldLock, title: 'Usar o app autenticador', detail: 'O código de 6 dígitos do app' },
        { mode: 'recovery' as Mode, icon: Password, title: 'Usar um código de recuperação', detail: 'Um dos códigos que você guardou ao ligar a verificação' },
    ].filter((o) => o.mode !== mode.value),
);
const icon = computed(() => (!choosing.value && mode.value === 'recovery' ? Password : !choosing.value && whatsapp.value ? WhatsAppIcon : ShieldLock));
const instruction = computed(() => {
    if (mode.value === 'recovery') {
        return 'Digite um dos códigos de recuperação que você guardou. Cada código vale uma vez.';
    }
    return whatsapp.value
        ? `Enviamos um código de 6 dígitos pelo WhatsApp para ${props.phone ?? 'o seu celular'}. Digite-o para entrar.`
        : 'Abra o app autenticador no celular e digite o código de 6 dígitos do ODSign.';
});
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
            <div v-if="mode === 'app'">
                <UiCodeInput id="code" v-model="form.code" label="Código" required autofocus :error="form.errors.code || (whatsapp ? sendError : null)" />
                <UiResendButton v-if="whatsapp" :wait="wait" :sending="resending" @resend="resend" />
            </div>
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
