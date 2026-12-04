<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { ArrowRight, LogIn, WhatsApp } from '@/icons';
import AppLogo from '@/Components/AppLogo.vue';
import LoginAlternatives from '@/Components/Auth/LoginAlternatives.vue';
import SignupBackdrop from '@/Components/Signup/SignupBackdrop.vue';
import SignupIllustration from '@/Components/Signup/SignupIllustration.vue';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCheckbox from '@/Components/ui/UiCheckbox.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiCodeInput from '@/Components/ui/UiCodeInput.vue';
import UiCodeSubmit from '@/Components/ui/UiCodeSubmit.vue';
import UiPhoneInput from '@/Components/ui/UiPhoneInput.vue';
import UiToaster from '@/Components/ui/UiToaster.vue';
import { useCountdown } from '@/composables/useCountdown';
import { phoneError } from '@/lib/phone';
import { emailError, passwordError, PASSWORD_MIN } from '@/lib/validation';
import { toast } from '@/lib/toast';
import { money } from '@/lib/format';
import { submitSmsCode } from '@/lib/firebaseSms';

/**
 * Cadastro público no padrão do trial do DocuSign: 1/3 e-mail numa página limpa; 2/3 dados e 3/3 confirmação do
 * celular num cartão de duas colunas sobre o app desfocado: o toque em Confirmar na mensagem do WhatsApp (a tela
 * consulta a situação a cada 3 s e conclui sozinha) ou o código por SMS. A conta só é criada depois da confirmação.
 */
type WhatsAppStatus = 'waiting' | 'confirmed' | 'canceled' | 'expired';
interface Plan { name: string; max_users: number | null; max_envelopes_month: number | null; trial_days?: number; free_days?: number }
const props = defineProps<{
    step: 'email' | 'details' | 'code' | 'whatsapp';
    available: boolean;
    existing: string | null;
    email: string | null;
    details: { first_name: string | null; last_name: string | null; company: string | null; phone: string | null } | null;
    masked: string | null;
    resendIn: number;
    ttl: number;
    /** Confirmação pelo WhatsApp (etapa whatsapp): situação, espera para pedir de novo e se o SMS está pronto. */
    whatsapp?: { status: WhatsAppStatus; resendIn: number; validMinutes: number; sms: boolean } | null;
    /** Por onde a confirmação do celular vai chegar (texto da etapa 2). */
    confirmBy?: 'whatsapp' | 'sms';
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
    { key: 'whatsapp', label: '3/3 WhatsApp' },
    { key: 'code', label: '3/3 Código' },
    { key: 'existing', label: 'E-mail já cadastrado' },
];
const page = usePage();
const appName = computed(() => page.props.app?.name ?? 'ODSign');

// ---------------------------------------------------------------- 1/3 e-mail
const emailForm = useForm({ email: props.google?.email ?? props.email ?? '', marketing: false, website: '' });
const emailTouched = ref(false);
const emailLocal = computed(() => (emailTouched.value ? emailError(emailForm.email) : null));
function start() {
    emailTouched.value = true;
    if (emailError(emailForm.email) || blocked()) return;
    emailForm.post(route('signup.start'), { preserveScroll: true });
}
/** Voltar ao começo (outro e-mail) e alterar o celular: o carregamento aparece no próprio link. */
const restarting = ref(false);
const restart = () => !blocked() && router.post(route('signup.restart'), {}, { onStart: () => (restarting.value = true), onFinish: () => (restarting.value = false) });
/** "1 envelope", "5 envelopes": plural certo, nunca "envelope(s)". */
const count = (n: number, one: string, many: string) => `${n} ${n === 1 ? one : many}`;
const planLine = computed(() => {
    const p = props.plan;
    if (!p) return null;
    const envelopes = p.max_envelopes_month === null ? 'envelopes ilimitados' : `${count(p.max_envelopes_month, 'envelope', 'envelopes')} por mês`;
    // Plano do cadastro com teste grátis: a conta já começa nele, pelos dias do teste.
    // Plano de entrada (o Starter): grátis pelos dias dele, só no cadastro.
    const free = p.free_days ? `grátis por ${p.free_days % 365 === 0 ? count(p.free_days / 365, 'ano', 'anos') : count(p.free_days, 'dia', 'dias')}` : 'grátis';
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
const { wait } = useCountdown(() => props.resendIn);
const verify = () => !blocked() && submitSmsCode(codeForm, 'signup', () => codeForm.post(route('signup.verify'), { preserveScroll: true }));
const resending = ref(false);
const resend = () => !blocked() && router.post(route('signup.resend'), {}, { preserveScroll: true, onStart: () => (resending.value = true), onFinish: () => (resending.value = false) });
const editingPhone = ref(false);
const editPhone = () => !blocked() && router.post(route('signup.edit'), {}, { onStart: () => (editingPhone.value = true), onFinish: () => (editingPhone.value = false) });
const codeError = computed(() => codeForm.errors.code || ((page.props.errors ?? {}) as Record<string, string>).code);

// ---------------------------------------------------------------- 3/3 WhatsApp
const errors = computed(() => (page.props.errors ?? {}) as Record<string, string>);
const { wait: whatsappWait } = useCountdown(() => props.whatsapp?.resendIn ?? 0);
const completing = ref(false);
function complete() {
    if (completing.value || blocked()) return;
    router.post(route('signup.whatsapp.complete'), {}, { preserveScroll: true, onStart: () => (completing.value = true), onFinish: () => (completing.value = false) });
}
/** Enquanto espera o toque em Confirmar, consulta só a situação; confirmado, conclui sozinho. */
let poll: ReturnType<typeof setInterval> | undefined;
watch(
    () => [props.step, props.whatsapp?.status] as const,
    ([step, status]) => {
        clearInterval(poll);
        poll = undefined;
        if (step !== 'whatsapp' || props.preview) return;
        if (status === 'confirmed') return complete();
        if (status === 'waiting') poll = setInterval(() => router.reload({ only: ['whatsapp'] }), 3000);
    },
    { immediate: true },
);
onBeforeUnmount(() => clearInterval(poll));
const whatsappResending = ref(false);
const whatsappResend = () => !blocked() && router.post(route('signup.whatsapp.resend'), {}, { preserveScroll: true, onStart: () => (whatsappResending.value = true), onFinish: () => (whatsappResending.value = false) });
const switchingToSms = ref(false);
const useSms = () => !blocked() && router.post(route('signup.sms'), {}, { preserveScroll: true, onStart: () => (switchingToSms.value = true), onFinish: () => (switchingToSms.value = false) });

const title = computed(() => ({ email: 'Experimente grátis', details: 'Seus dados', code: 'Confirme seu celular', whatsapp: 'Confirme pelo WhatsApp' })[props.step]);
/** Etapa do cartão (2 ou 3 de 3): a primeira é a página limpa do e-mail. */
const stepNumber = computed(() => (props.step === 'details' ? 2 : 3));
</script>

<template>
    <Head :title="title" />
    <div class="ods-auth min-h-screen" :class="{ 'pt-11': preview }">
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
            <header class="ods-topbar flex items-center justify-between gap-4 px-4 sm:px-8">
                <a :href="route('login')" :aria-label="`${appName}: entrar`"><AppLogo :name="appName" size="lg" /></a>
                <p class="text-sm text-ink-700">Já tem uma conta? <UiButton variant="link" external :href="route('login')">Entrar</UiButton></p>
            </header>
            <main class="ods-panel mx-auto mt-6 mb-12 w-[calc(100%-2rem)] max-w-md p-5 sm:mt-12 sm:p-8">
                <template v-if="existing">
                    <h1 class="text-center ods-page-title">Bem-vindo(a) de volta!</h1>
                    <p class="mt-3 text-center text-ink-700">Você já tem uma conta com <b class="text-ink-900 [overflow-wrap:anywhere]">{{ existing }}</b>. Entre para continuar.</p>
                    <div class="mt-8 space-y-3">
                        <UiButton variant="primary" size="lg" block :href="route('login', { email: existing })"><LogIn :size="20" />Continuar para o login</UiButton>
                        <UiButton variant="secondary" size="lg" block :href="route('password.request')">Esqueci minha senha</UiButton>
                    </div>
                    <p class="mt-6 text-center"><UiButton variant="link" :loading="restarting" @click="restart">Usar um endereço de e-mail diferente</UiButton></p>
                </template>
                <template v-else>
                    <h1 class="text-center ods-page-title">Experimente o {{ appName }} gratuitamente</h1>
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
                        <!-- Mesmo texto gravado como prova do aceite (MarketingConsent::emailText); o "e-mail" sem quebra no hífen -->
                        <UiCheckbox v-model="emailForm.marketing">Quero receber dicas, novidades e ofertas do {{ appName }} por <span class="whitespace-nowrap">e-mail</span>. Posso cancelar quando quiser.</UiCheckbox>
                        <p class="text-xs leading-5 text-ink-700">
                            Ao selecionar Começar agora, você concorda com os
                            <a v-if="termsUrl" :href="termsUrl" target="_blank" rel="noopener" class="text-accent-600 underline">Termos de Uso<span class="sr-only"> (abre em outra aba)</span></a><template v-else>Termos de Uso</template>
                            e a
                            <a v-if="privacyUrl" :href="privacyUrl" target="_blank" rel="noopener" class="text-accent-600 underline">Política de Privacidade<span class="sr-only"> (abre em outra aba)</span></a><template v-else>Política de Privacidade</template>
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
            <!-- Região principal, como na primeira etapa e nas outras páginas públicas (AuthLayout). -->
            <main class="relative z-10 flex min-h-screen items-center justify-center p-4 sm:p-8">
                <div role="dialog" aria-modal="true" aria-labelledby="signup-title" class="grid grid-cols-1 w-full max-w-4xl overflow-hidden rounded-lg bg-white shadow-modal md:grid-cols-2">
                    <div class="flex min-h-[520px] flex-col p-6 sm:p-10">
                        <!-- Etapa 2 ou 3 de 3: a barra mostra o quanto falta -->
                        <div class="flex items-center gap-3">
                            <span class="flex gap-1" aria-hidden="true"><span v-for="i in 3" :key="i" class="h-1 w-6 rounded-full" :class="i <= stepNumber ? 'bg-accent-600' : 'bg-ink-100'" /></span>
                            <p class="text-xs font-medium text-ink-700 tabular-nums">Etapa {{ stepNumber }} de 3</p>
                        </div>

                        <template v-if="step === 'details'">
                            <h1 id="signup-title" class="mt-4 ods-page-title">Vamos começar!</h1>
                            <p class="mt-2 text-ink-700">Conte um pouco sobre você.</p>
                            <form class="mt-6 space-y-4" novalidate @submit.prevent="next">
                                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 sm:gap-3">
                                    <UiInput id="first_name" v-model="detailsForm.first_name" label="Nome" autocomplete="given-name" required autofocus :error="detailsForm.errors.first_name || local.first_name" />
                                    <UiInput id="last_name" v-model="detailsForm.last_name" label="Sobrenome" autocomplete="family-name" required :error="detailsForm.errors.last_name || local.last_name" />
                                </div>
                                <UiPhoneInput
                                    id="phone"
                                    v-model="detailsForm.phone"
                                    label="Celular"
                                    required
                                    :error="detailsForm.errors.phone || local.phone"
                                    :help="confirmBy === 'whatsapp' ? `Com DDD. Enviaremos uma mensagem no WhatsApp para você confirmar o cadastro.` : `Com DDD. Enviaremos um código por SMS para confirmar. Pelo WhatsApp, você recebe as mensagens da sua conta no ${appName}.`"
                                />
                                <UiInput id="company" v-model="detailsForm.company" label="Empresa (opcional)" autocomplete="organization" :error="detailsForm.errors.company" help="Vira o nome da conta. Em branco, usamos o seu nome." />
                                <UiInput v-if="!google" id="password" v-model="detailsForm.password" label="Crie uma senha" type="password" autocomplete="new-password" required :error="detailsForm.errors.password || local.password" :help="`Mínimo de ${PASSWORD_MIN} caracteres.`" />
                                <UiButton type="submit" variant="primary" size="lg" block :loading="detailsForm.processing">Próximo<ArrowRight :size="20" /></UiButton>
                            </form>
                        </template>

                        <template v-else-if="step === 'whatsapp' && whatsapp">
                            <h1 id="signup-title" class="mt-4 ods-page-title">Confirme pelo WhatsApp</h1>
                            <template v-if="whatsapp.status === 'canceled'">
                                <p class="mt-2 text-ink-700">Você tocou em <b class="text-ink-900">Cancelar</b> na mensagem enviada para <b class="text-ink-900 tabular-nums">{{ masked }}</b>. Para continuar, peça uma nova confirmação.</p>
                            </template>
                            <template v-else-if="whatsapp.status === 'expired'">
                                <p class="mt-2 text-ink-700">A mensagem enviada para <b class="text-ink-900 tabular-nums">{{ masked }}</b> expirou. Peça uma nova confirmação.</p>
                            </template>
                            <template v-else>
                                <p class="mt-2 text-ink-700">Enviamos uma mensagem no WhatsApp para <b class="text-ink-900 tabular-nums">{{ masked }}</b>. Abra a conversa com o {{ appName }} e toque em <b class="text-ink-900">Confirmar</b>.</p>
                                <p class="mt-4 flex items-center gap-2 text-sm text-ink-700" role="status" aria-live="polite">
                                    <WhatsApp :size="18" class="shrink-0 text-success-600" />
                                    {{ whatsapp.status === 'confirmed' || completing ? 'Confirmado. Liberando o acesso…' : 'Esperando a sua confirmação. Esta página continua sozinha.' }}
                                </p>
                            </template>
                            <UiAlert v-if="errors.whatsapp" tone="danger" class="mt-4">{{ errors.whatsapp }}</UiAlert>
                            <div class="mt-6 space-y-3">
                                <UiButton v-if="whatsapp.status !== 'waiting' && whatsapp.status !== 'confirmed'" variant="primary" size="lg" block :loading="whatsappResending" @click="whatsappResend">Enviar nova confirmação</UiButton>
                                <UiButton v-else-if="whatsapp.status === 'waiting'" variant="secondary" size="lg" block :loading="whatsappResending" :disabled="whatsappWait > 0" @click="whatsappResend">
                                    {{ whatsappWait > 0 ? `Enviar de novo em ${whatsappWait} s` : 'Enviar de novo' }}
                                </UiButton>
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <UiButton v-if="whatsapp.sms" variant="link" class="min-h-11" :loading="switchingToSms" @click="useSms">Receber um código por SMS</UiButton>
                                    <UiButton variant="link" class="min-h-11" :loading="editingPhone" @click="editPhone">Alterar celular</UiButton>
                                </div>
                            </div>
                        </template>

                        <template v-else>
                            <h1 id="signup-title" class="mt-4 ods-page-title">Confirme seu celular</h1>
                            <p class="mt-2 text-ink-700">Enviamos um código de 6 dígitos por SMS para <b class="text-ink-900 tabular-nums">{{ masked }}</b>. Digite-o para liberar o acesso.</p>
                            <form class="mt-6 space-y-4" @submit.prevent="verify">
                                <UiCodeInput id="code" v-model="codeForm.code" required autofocus :error="codeError" :help="`O código vale por ${ttl} minutos.`" />
                                <UiCodeSubmit :code="codeForm.code" size="lg" :loading="codeForm.processing" :wait="wait" :sending="resending" @resend="resend">
                                    Confirmar e entrar
                                    <template #aside><UiButton variant="link" class="min-h-11" :loading="editingPhone" @click="editPhone">Alterar celular</UiButton></template>
                                </UiCodeSubmit>
                            </form>
                        </template>

                        <!-- O e-mail da conta e como trocá-lo, juntos no pé da coluna -->
                        <div class="mt-auto pt-8">
                            <div class="space-y-1 border-t border-ink-100 pt-4 text-sm">
                                <p class="text-ink-700">E-mail da conta: <b class="font-medium text-ink-900 [overflow-wrap:anywhere]">{{ email }}</b><template v-if="google"> (entra com o Google)</template></p>
                                <UiButton variant="link" :loading="restarting" @click="restart">Usar um endereço de e-mail diferente</UiButton>
                            </div>
                        </div>
                    </div>
                     <SignupIllustration class="hidden md:flex" :variant="step === 'whatsapp' ? 'whatsapp' : step === 'details' ? 'details' : 'code'" :app-name="appName" :ttl="ttl" :masked="masked" :plan="plan" />
                </div>
            </main>
        </template>
        <UiToaster />
    </div>
</template>
