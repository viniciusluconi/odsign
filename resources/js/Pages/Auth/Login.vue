<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import { CircleUser } from '@/icons';
import AuthLayout from '@/Layouts/AuthLayout.vue';
import LoginAlternatives from '@/Components/Auth/LoginAlternatives.vue';
import OrDivider from '@/Components/Auth/OrDivider.vue';
import GoogleIcon from '@/Components/icons/GoogleIcon.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCheckbox from '@/Components/ui/UiCheckbox.vue';
import UiCollapse from '@/Components/ui/UiCollapse.vue';
import UiAlert from '@/Components/ui/UiAlert.vue';
import { smsCaptcha, type FirebaseSmsConfig } from '@/lib/firebaseSms';
import { loginError, loginKind, maskLoginId } from '@/lib/loginId';

/**
 * Entrar: Continuar com o Google, sempre à vista, e um campo só, de e-mail ou número de telefone. Com o e-mail reconhecido, a
 * senha desliza por baixo; com o telefone, o botão leva ao código pelo WhatsApp ou SMS, sem senha (docs/modulos/login-telefone.md).
 * `phone`: o campo aceita o telefone, com o código por este canal. `sms`: Receber código por SMS no celular da conta do e-mail digitado. `notice`: aviso
 * fixo no cartão (tentativa expirada, conta suspensa ou bloqueada, recusa do Google).
 */
const props = defineProps<{ status?: string | null; notice?: { text: string; tone: 'info' | 'warning' } | null; email?: string | null; signup?: boolean; google?: boolean; sms?: boolean; phone?: 'whatsapp' | 'sms' | null; captcha?: FirebaseSmsConfig | null }>();
const form = useForm({ email: props.email ?? '', password: '', remember: true });
const isPhone = computed(() => !!props.phone && loginKind(form.email) === 'phone');
const valid = computed(() => !loginError(form.email, !!props.phone));
const id = computed({
    get: () => form.email,
    set: (v: string) => {
        form.clearErrors('email');
        form.email = props.phone ? maskLoginId(v, form.email) : v;
    },
});
/** O dígito que a máscara recusou não muda o valor, então o campo volta a mostrar o que vale. */
function settle(e: Event) {
    const el = e.target as HTMLInputElement;
    void nextTick(() => el.value !== form.email && (el.value = form.email));
}

/** A senha: abre com o e-mail reconhecido, continua aberta enquanto ele é corrigido e fecha com um telefone. */
const passwordOpen = ref(valid.value && !isPhone.value);
watch([isPhone, valid], () => {
    if (isPhone.value) passwordOpen.value = false;
    else if (valid.value) passwordOpen.value = true;
});

const phoneForm = useForm({ phone: '', remember: true });
const smsForm = useForm({ email: '', remember: true });
/** Conferindo o reCAPTCHA, antes do pedido. */
const checking = ref(false);
const busy = computed(() => checking.value || form.processing || phoneForm.processing || smsForm.processing);

function submit() {
    if (busy.value) return;
    form.clearErrors();
    const error = loginError(form.email, !!props.phone);
    if (error) {
        form.setError('email', error);
        document.getElementById('email')?.focus();
        return;
    }
    if (isPhone.value) return void byPhone();
    if (!form.password) {
        // Quem acabou de digitar o e-mail segue para a senha; quem já estava nela vê o que falta.
        const field = document.getElementById('password');
        if (document.activeElement === field) form.setError('password', 'Digite a senha.');
        passwordOpen.value = true;
        // Sem rolar: no meio da animação, o foco rolaria a senha para fora do recorte dela.
        void nextTick(() => field?.focus({ preventScroll: true }));
        return;
    }
    form.transform((data) => ({ ...data, email: data.email.trim() })).post(route('login'), { onFinish: () => form.reset('password') });
}

/** Código no celular digitado: pelo WhatsApp ou, sem ele (ou em Receber código por SMS), por SMS. */
async function byPhone(channel?: 'sms') {
    phoneForm.phone = form.email;
    phoneForm.remember = form.remember;
    checking.value = true;
    const captcha = (channel ?? props.phone) === 'sms' ? await smsCaptcha(props.captcha) : {};
    checking.value = false;
    phoneForm.transform((data) => ({ ...data, ...(channel ? { channel } : {}), ...captcha })).post(route('login.phone'), { onError: (errors) => errors.phone && form.setError('email', errors.phone) });
}

async function bySms() {
    if (busy.value) return;
    form.clearErrors();
    if (isPhone.value) return valid.value ? byPhone('sms') : submit();
    smsForm.email = form.email;
    smsForm.remember = form.remember;
    checking.value = true;
    const captcha = form.email ? await smsCaptcha(props.captcha) : {};
    checking.value = false;
    smsForm.transform((data) => ({ ...data, ...captcha })).post(route('login.sms'), { onError: (errors) => errors.email && form.setError('email', errors.email) });
}
</script>

<template>
    <Head title="Entrar" />
    <AuthLayout title="Entrar" subtitle="Use a sua conta do ODSign." still>
        <template #icon><CircleUser :size="24" /></template>
        <UiAlert v-if="notice" :tone="notice.tone" class="mb-5">{{ notice.text }}</UiAlert>
        <UiAlert v-if="status" tone="success" class="mb-5">{{ status }}</UiAlert>
        <div v-if="google" class="mb-5 space-y-5">
            <UiButton variant="secondary" block external :href="route('google.redirect')"><GoogleIcon :size="20" />Continuar com o Google</UiButton>
            <OrDivider />
        </div>
        <form class="space-y-6" novalidate @submit.prevent="submit">
            <div>
                <!-- Com o e-mail já preenchido (vindo do cadastro ou do código por SMS), o foco vai direto para a senha -->
                <UiInput
                    id="email"
                    v-model="id"
                    :label="phone ? 'E-mail ou número de telefone' : 'E-mail'"
                    :type="phone ? 'text' : 'email'"
                    inputmode="email"
                    autocomplete="username"
                    autocapitalize="none"
                    spellcheck="false"
                    required
                    :autofocus="!email"
                    :error="form.errors.email"
                    @input="settle"
                />
                <UiCollapse :open="passwordOpen" eager>
                    <div class="pt-6">
                        <UiInput id="password" v-model="form.password" label="Senha" type="password" autocomplete="current-password" required :autofocus="!!email" :error="form.errors.password" />
                    </div>
                </UiCollapse>
            </div>
            <UiCheckbox v-model="form.remember" label="Manter conectado" />
            <div class="ods-auth-actions">
                <UiButton variant="ghost" :href="route('password.request')">Esqueci minha senha</UiButton>
                <UiButton type="submit" variant="primary" :loading="form.processing || phoneForm.processing || (checking && isPhone)">{{ passwordOpen ? 'Entrar' : 'Continuar' }}</UiButton>
            </div>
        </form>
        <LoginAlternatives class="mt-5" :sms="sms" :sms-loading="(checking && !isPhone) || smsForm.processing" @sms="bySms" />
        <template v-if="signup" #below>
            Não tem uma conta? <UiButton variant="ghost" :href="route('signup')">Experimente grátis</UiButton>
        </template>
    </AuthLayout>
</template>
