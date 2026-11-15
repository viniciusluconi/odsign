<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { ArrowRight, LogIn } from '@/icons';
import AppLogo from '@/Components/AppLogo.vue';
import LoginAlternatives from '@/Components/Auth/LoginAlternatives.vue';
import SignupBackdrop from '@/Components/Signup/SignupBackdrop.vue';
import SignupIllustration from '@/Components/Signup/SignupIllustration.vue';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCheckbox from '@/Components/ui/UiCheckbox.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiPhoneInput from '@/Components/ui/UiPhoneInput.vue';
import UiToaster from '@/Components/ui/UiToaster.vue';
import { phoneError } from '@/lib/phone';
import { emailError, passwordError, PASSWORD_MIN } from '@/lib/validation';
import { toast } from '@/lib/toast';
import { money } from '@/lib/format';

/**
 * Cadastro público no padrão do trial do DocuSign: 1/3 e-mail numa página limpa; 2/3 dados e 3/3 código por SMS
 * num cartão de duas colunas sobre o app desfocado. A conta só é criada depois do código certo.
 */
interface Plan { name: string; max_users: number | null; max_envelopes_month: number | null; trial_days?: number; free_days?: number }
const props = defineProps<{
    step: 'email' | 'details' | 'code';
    available: boolean;
    existing: string | null;
    email: string | null;
    details: { first_name: string | null; last_name: string | null; company: string | null; phone: string | null } | null;
    masked: string | null;
    resendIn: number;
    ttl: number;
    plan: Plan | null;
    termsUrl: string | null;
    privacyUrl: string | null;
    /** Plano pago escolhido no site (odsign.com.br/planos): contratado em Plano e cobrança logo depois do cadastro. */
    chosenPlan?: { name: string; cycle: string; price: number } | null;
    /** Pré-visualização do Superadmin (Configurações gerais): dados de exemplo, nada é enviado. */
    preview?: boolean;
    /** Cadastro pelo Continuar com o Google: e-mail já confirmado (travado) e sem senha. */
    google?: { email: string; name: string } | null;
    /** Botão Continuar com o Google disponível (integração ligada). */
    googleLogin?: boolean;
}>();
/** Na pré-visualização os formulários não são enviados. */
function blocked(): boolean {
    if (props.preview) toast('Pré-visualização: nada foi enviado.', 'success');
    return !!props.preview;
}
const previewSteps = [
    { key: 'email', label: '1/3 E-mail' },
    { key: 'details', label: '2/3 Dados' },
    { key: 'code', label: '3/3 Código' },
    { key: 'existing', label: 'E-mail já cadastrado' },
];
const page = usePage();
const appName = computed(() => page.props.app?.name ?? 'ODSign');

// ---------------------------------------------------------------- 1/3 e-mail
const emailForm = useForm({ email: props.google?.email ?? props.email ?? '', marketing: false, website: '' });
const emailTouched = ref(false);
const emailLocal = computed(() => (emailTouched.value && emailForm.email ? emailError(emailForm.email) : null));
function start() {
    emailTouched.value = true;
    if (emailError(emailForm.email) || blocked()) return;
    emailForm.post(route('signup.start'), { preserveScroll: true });
}
const restart = () => !blocked() && router.post(route('signup.restart'));
/** "1 envelope", "5 envelopes": plural certo, nunca "envelope(s)". */
const count = (n: number, one: string, many: string) => `${n} ${n === 1 ? one : many}`;
const planLine = computed(() => {
    const p = props.plan;
    if (!p) return null;
    const envelopes = p.max_envelopes_month === null ? 'envelopes ilimitados' : `${count(p.max_envelopes_month, 'envelope', 'envelopes')} por mês`;
    // Plano do cadastro com teste grátis: a conta já começa nele, pelos dias do teste.
    // Plano de entrada (o Starter): grátis pelos dias dele, só no cadastro.
    const free = p.free_days ? `grátis por ${count(p.free_days, 'dia', 'dias')}` : 'grátis';
    return `Plano ${p.name} ${free}: ${envelopes}${p.max_users ? `, ${count(p.max_users, 'usuário', 'usuários')}` : ''}.`;
});

// ---------------------------------------------------------------- 2/3 dados
const detailsForm = useForm({
    first_name: props.details?.first_name ?? '',
    last_name: props.details?.last_name ?? '',
    company: props.details?.company ?? '',
    phone: props.details?.phone ?? '',
    password: '',
});
const tried = ref(false);
const local = computed(() =>
    tried.value
        ? {
              first_name: detailsForm.first_name.trim() ? null : 'Informe o nome.',
              last_name: detailsForm.last_name.trim() ? null : 'Informe o sobrenome.',
              phone: detailsForm.phone.trim() ? phoneError(detailsForm.phone) : 'Informe o celular com DDD.',
              password: props.google ? null : passwordError(detailsForm.password),
          }
        : { first_name: null, last_name: null, phone: null, password: null },
);
function next() {
    tried.value = true;
    if (Object.values(local.value).some(Boolean) || blocked()) return;
    detailsForm.post(route('signup.details'), { preserveScroll: true });
}

// ---------------------------------------------------------------- 3/3 código
const codeForm = useForm({ code: '' });
const wait = ref(props.resendIn);
let timer: ReturnType<typeof setInterval> | undefined;
onMounted(() => (timer = setInterval(() => (wait.value = Math.max(0, wait.value - 1)), 1000)));
onBeforeUnmount(() => clearInterval(timer));
watch(
    () => props.resendIn,
    (v) => (wait.value = v),
);
const onlyDigits = (v: string | number | null | undefined) => (codeForm.code = String(v ?? '').replace(/\D/g, '').slice(0, 6));
const verify = () => !blocked() && codeForm.post(route('signup.verify'), { preserveScroll: true });
const resending = ref(false);
const resend = () => !blocked() && router.post(route('signup.resend'), {}, { preserveScroll: true, onStart: () => (resending.value = true), onFinish: () => (resending.value = false) });
const editPhone = () => !blocked() && router.post(route('signup.edit'));
const codeError = computed(() => codeForm.errors.code || ((page.props.errors ?? {}) as Record<string, string>).code);

const title = computed(() => ({ email: 'Experimente grátis', details: 'Seus dados', code: 'Confirme seu celular' })[props.step]);
/** Etapa do cartão (2 ou 3 de 3): a primeira é a página limpa do e-mail. */
const stepNumber = computed(() => (props.step === 'details' ? 2 : 3));
</script>

<template>
    <Head :title="title" />
    <div class="min-h-screen bg-white" :class="{ 'pt-11': preview }">
        <div v-if="preview" class="fixed inset-x-0 top-0 z-30 flex h-11 flex-wrap items-center justify-center gap-x-4 gap-y-1 bg-brand-950 px-4 text-sm text-white">
            <span class="font-medium">Pré-visualização do cadastro público · nada é enviado</span>
            <span class="flex flex-wrap gap-1">
                <Link
                    v-for="s in previewSteps"
                    :key="s.key"
                    :href="route('superadmin.settings.signup.preview', { etapa: s.key })"
                    class="rounded-sm px-2 py-0.5 text-xs"
                    :class="(s.key === 'existing' ? !!existing : !existing && step === s.key) ? 'bg-white/20 font-semibold' : 'text-white/80 hover:bg-white/10'"
                    >{{ s.label }}</Link
                >
                <Link :href="route('superadmin.settings.general')" class="rounded-sm px-2 py-0.5 text-xs text-accent-300 hover:bg-white/10">Voltar às configurações</Link>
            </span>
        </div>
        <!-- 1/3: página limpa, como a entrada do trial do DocuSign -->
        <template v-if="step === 'email'">
            <header class="flex h-16 items-center justify-between gap-4 border-b border-ink-100 px-4 sm:px-8">
                <a :href="route('login')" :aria-label="`${appName}: entrar`"><AppLogo :name="appName" size="lg" /></a>
                <p class="text-sm text-ink-700">Já tem uma conta? <a :href="route('login')" class="font-medium text-accent-600 hover:underline">Entrar</a></p>
            </header>
            <main class="mx-auto max-w-md px-4 pt-14 pb-16 sm:pt-20">
                <template v-if="existing">
                    <h1 class="text-center text-[32px] leading-10 font-semibold">Bem-vindo(a) de volta!</h1>
                    <p class="mt-3 text-center text-ink-700">Você já tem uma conta com <b class="text-ink-900">{{ existing }}</b>. Entre para continuar.</p>
                    <div class="mt-8 space-y-3">
                        <UiButton variant="primary" size="lg" block :href="route('login', { email: existing })"><LogIn :size="20" />Continuar para o login</UiButton>
                        <UiButton variant="secondary" size="lg" block :href="route('password.request')">Esqueci minha senha</UiButton>
                    </div>
                    <p class="mt-6 text-center"><button type="button" class="text-sm text-accent-600 hover:underline" @click="restart">Usar um endereço de e-mail diferente</button></p>
                </template>
                <template v-else>
                    <h1 class="text-center text-[32px] leading-10 font-semibold">Experimente o {{ appName }} gratuitamente</h1>
                    <p class="mt-2 text-center font-medium">Sem exigência de cartão de crédito</p>
                    <UiAlert v-if="chosenPlan && available" tone="info" class="mt-6">
                        Você escolheu o plano <b>{{ chosenPlan.name }}</b> ({{ chosenPlan.cycle === 'yearly' ? 'anual' : 'mensal' }}, {{ money(chosenPlan.price) }}/{{ chosenPlan.cycle === 'yearly' ? 'ano' : 'mês' }}). Crie
                        sua conta e conclua a contratação em seguida.
                    </UiAlert>
                    <UiAlert v-if="!available" tone="warning" class="mt-8">O cadastro está indisponível no momento. Tente de novo mais tarde ou fale com o suporte.</UiAlert>
                    <form v-else class="mt-8 space-y-5" novalidate @submit.prevent="start">
                        <UiInput v-if="google" id="email" :model-value="google.email" label="E-mail" type="email" readonly help="Confirmado pelo Google. Você vai entrar com a sua conta Google." />
                        <UiInput v-else id="email" v-model="emailForm.email" label="E-mail" type="email" autocomplete="email" required autofocus :error="emailForm.errors.email || emailLocal" @blur="emailTouched = true" />
                        <!-- Armadilha para robôs: pessoas não veem nem preenchem este campo. -->
                        <input v-model="emailForm.website" type="text" name="website" tabindex="-1" autocomplete="off" class="hidden" aria-hidden="true" />
                        <!-- Mesmo texto gravado como prova do aceite (MarketingConsent::text); o "e-mail" sem quebra no hífen -->
                        <UiCheckbox v-model="emailForm.marketing">Quero receber dicas, novidades e ofertas do {{ appName }} por <span class="whitespace-nowrap">e-mail</span> e WhatsApp. Posso cancelar quando quiser.</UiCheckbox>
                        <p class="text-xs leading-5 text-ink-700">
                            Ao selecionar Começar agora, você concorda com os
                            <a v-if="termsUrl" :href="termsUrl" target="_blank" rel="noopener" class="text-accent-600 underline">Termos de Uso</a><template v-else>Termos de Uso</template>
                            e a
                            <a v-if="privacyUrl" :href="privacyUrl" target="_blank" rel="noopener" class="text-accent-600 underline">Política de Privacidade</a><template v-else>Política de Privacidade</template>
                            do {{ appName }}.
                        </p>
                        <UiButton type="submit" variant="primary" size="lg" block :loading="emailForm.processing">Começar agora</UiButton>
                    </form>
                    <LoginAlternatives v-if="available && !google" class="mt-5" :google="googleLogin" size="lg" :google-href="route('google.redirect', { para: 'cadastro' })" />
                    <p v-if="available && planLine" class="mt-6 text-center text-sm text-ink-700">{{ planLine }}</p>
                </template>
            </main>
        </template>

        <!-- 2/3 e 3/3: cartão de duas colunas sobre o app desfocado -->
        <template v-else>
            <SignupBackdrop :app-name="appName" :name="details?.first_name" />
            <div class="relative z-10 flex min-h-screen items-center justify-center p-4 sm:p-8">
                <div role="dialog" aria-modal="true" aria-labelledby="signup-title" class="grid grid-cols-1 w-full max-w-4xl overflow-hidden rounded-lg bg-white shadow-modal md:grid-cols-2">
                    <div class="flex min-h-[520px] flex-col p-6 sm:p-10">
                        <!-- Etapa 2 ou 3 de 3: a barra mostra o quanto falta -->
                        <div class="flex items-center gap-3">
                            <span class="flex gap-1" aria-hidden="true"><span v-for="i in 3" :key="i" class="h-1 w-6 rounded-full" :class="i <= stepNumber ? 'bg-accent-600' : 'bg-ink-100'" /></span>
                            <p class="text-xs font-medium text-ink-700 tabular-nums">Etapa {{ stepNumber }} de 3</p>
                        </div>

                        <template v-if="step === 'details'">
                            <h1 id="signup-title" class="mt-4 text-[32px] leading-10 font-semibold">Vamos começar!</h1>
                            <p class="mt-2 text-ink-700">Conte um pouco sobre você.</p>
                            <form class="mt-6 space-y-4" novalidate @submit.prevent="next">
                                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 sm:gap-3">
                                    <UiInput id="first_name" v-model="detailsForm.first_name" label="Nome" autocomplete="given-name" required autofocus :error="detailsForm.errors.first_name || local.first_name" />
                                    <UiInput id="last_name" v-model="detailsForm.last_name" label="Sobrenome" autocomplete="family-name" required :error="detailsForm.errors.last_name || local.last_name" />
                                </div>
                                <UiPhoneInput id="phone" v-model="detailsForm.phone" label="Celular" required :error="detailsForm.errors.phone || local.phone" :help="`Com DDD. Enviaremos um código por SMS para confirmar. Pelo WhatsApp, você recebe as mensagens da sua conta no ${appName}.`" />
                                <UiInput id="company" v-model="detailsForm.company" label="Empresa (opcional)" autocomplete="organization" :error="detailsForm.errors.company" help="Vira o nome da conta. Em branco, usamos o seu nome." />
                                <UiInput v-if="!google" id="password" v-model="detailsForm.password" label="Crie uma senha" type="password" autocomplete="new-password" required :error="detailsForm.errors.password || local.password" :help="`Mínimo de ${PASSWORD_MIN} caracteres.`" />
                                <UiButton type="submit" variant="primary" size="lg" block :loading="detailsForm.processing">Próximo<ArrowRight :size="20" /></UiButton>
                            </form>
                        </template>

                        <template v-else>
                            <h1 id="signup-title" class="mt-4 text-[32px] leading-10 font-semibold">Confirme seu celular</h1>
                            <p class="mt-2 text-ink-700">Enviamos um código de 6 dígitos por SMS para <b class="text-ink-900 tabular-nums">{{ masked }}</b>. Digite-o para liberar o acesso.</p>
                            <form class="mt-6 space-y-4" @submit.prevent="verify">
                                <UiInput
                                    id="code"
                                    :model-value="codeForm.code"
                                    label="Código de 6 dígitos"
                                    inputmode="numeric"
                                    autocomplete="one-time-code"
                                    maxlength="6"
                                    required
                                    autofocus
                                    class="text-center text-2xl tracking-[0.5em] tabular-nums"
                                    :error="codeError"
                                    :help="`O código vale por ${ttl} minutos.`"
                                    @update:model-value="onlyDigits"
                                />
                                <UiButton type="submit" variant="primary" size="lg" block :loading="codeForm.processing" :disabled="codeForm.code.length !== 6">Confirmar e entrar</UiButton>
                                <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 text-sm">
                                    <button type="button" class="text-accent-600 hover:underline disabled:text-ink-500 disabled:no-underline" :disabled="wait > 0 || resending" @click="resend">{{ wait > 0 ? `Reenviar em ${wait} s` : 'Reenviar código' }}</button>
                                    <button type="button" class="text-accent-600 hover:underline" @click="editPhone">Alterar celular</button>
                                </div>
                            </form>
                        </template>

                        <!-- O e-mail da conta e como trocá-lo, juntos no pé da coluna -->
                        <div class="mt-auto pt-8">
                            <div class="space-y-1 border-t border-ink-100 pt-4 text-sm">
                                <p class="text-ink-700">E-mail da conta: <b class="font-medium break-all text-ink-900">{{ email }}</b><template v-if="google"> (entra com o Google)</template></p>
                                <button type="button" class="text-accent-600 hover:underline" @click="restart">Usar um endereço de e-mail diferente</button>
                            </div>
                        </div>
                    </div>
                    <SignupIllustration class="hidden md:flex" :variant="step" :app-name="appName" :ttl="ttl" :masked="masked" :plan="plan" />
                </div>
            </div>
        </template>
        <UiToaster />
    </div>
</template>
