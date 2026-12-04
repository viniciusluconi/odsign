<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { CircleUser, UserPlus, PhoneIphone, Sms, WhatsApp } from '@/icons';
import AuthLayout from '@/Layouts/AuthLayout.vue';
import LoginAlternatives from '@/Components/Auth/LoginAlternatives.vue';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCheckbox from '@/Components/ui/UiCheckbox.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiCodeInput from '@/Components/ui/UiCodeInput.vue';
import UiCodeSubmit from '@/Components/ui/UiCodeSubmit.vue';
import UiPhoneInput from '@/Components/ui/UiPhoneInput.vue';
import { useCountdown } from '@/composables/useCountdown';
import { phoneError } from '@/lib/phone';
import { emailError, passwordError, PASSWORD_MIN } from '@/lib/validation';
import { toast } from '@/lib/toast';
import { money } from '@/lib/format';
import { preloadFirebaseSms, submitSmsCode } from '@/lib/firebaseSms';

/**
 * Cadastro público no cartão da entrada das contas do Google (AuthLayout, Material 3, 04/12/2026), em três etapas com o
 * indicador linear: 1/3 o e-mail; 2/3 os dados; 3/3 a confirmação do celular: o toque em Confirmar na mensagem do
 * WhatsApp (a tela consulta a situação a cada 3 s e conclui sozinha) ou o código por SMS. A conta só é criada depois da
 * confirmação.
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
/** Título, subtítulo e ícone do cartão em cada etapa. */
const heading = computed(() => {
    if (props.step === 'email') return props.existing ? 'Bem-vindo(a) de volta!' : `Experimente o ${appName.value} gratuitamente`;
    return { details: 'Vamos começar!', code: 'Confirme seu celular', whatsapp: 'Confirme pelo WhatsApp' }[props.step];
});
const subheading = computed(() => {
    if (props.step === 'email') return props.existing ? undefined : 'Sem exigência de cartão de crédito.';
    return props.step === 'details' ? 'Conte um pouco sobre você.' : 'Para liberar o acesso, confirme que o celular é seu.';
});
const headingIcon = computed(() => (props.step === 'email' ? (props.existing ? CircleUser : UserPlus) : props.step === 'details' ? CircleUser : props.step === 'whatsapp' ? WhatsApp : PhoneIphone));
/** Etapa do cartão (2 ou 3 de 3). */
const stepNumber = computed(() => (props.step === 'details' ? 2 : 3));

// O código por SMS sai pelo Firebase: o SDK e as conexões com o Google ficam prontos antes do pedido.
onMounted(preloadFirebaseSms);
</script>

<template>
    <Head :title="title" />
    <AuthLayout :title="heading" :subtitle="subheading" :account="step === 'email' ? null : email">
        <template #top>
            <div v-if="preview" class="ods-preview-bar">
                <span class="font-medium">Pré-visualização do cadastro público · nada é enviado</span>
                <span class="flex flex-wrap gap-1">
                    <Link
                        v-for="s in previewSteps"
                        :key="s.key"
                        :href="route('superadmin.settings.signup.preview', { etapa: s.key })"
                        class="ods-preview-step"
                        :aria-current="(s.key === 'existing' ? !!existing : !existing && step === s.key) ? 'page' : undefined"
                        >{{ s.label }}</Link
                    >
                    <Link :href="route('superadmin.settings.general')" class="ods-preview-step">Voltar às configurações</Link>
                </span>
            </div>
        </template>
        <template #icon><component :is="headingIcon" :size="24" /></template>

        <!-- Etapa 2 ou 3 de 3: o indicador linear mostra o quanto falta -->
        <div v-if="step !== 'email'" class="ods-auth-progress">
            <span class="ods-auth-progress-bar" aria-hidden="true"><span :style="{ width: `${(stepNumber / 3) * 100}%` }" /></span>
            <span class="tabular-nums">Etapa {{ stepNumber }} de 3</span>
        </div>

        <!-- 1/3: o e-mail -->
        <template v-if="step === 'email'">
            <template v-if="existing">
                <p class="ods-auth-text">Você já tem uma conta com <b class="[overflow-wrap:anywhere]">{{ existing }}</b>. Entre para continuar.</p>
                <div class="ods-auth-actions">
                    <UiButton variant="ghost" :loading="restarting" @click="restart">Usar outro e-mail</UiButton>
                    <UiButton variant="primary" :href="route('login', { email: existing })">Continuar para o login</UiButton>
                </div>
                <p class="mt-2 text-right"><UiButton variant="ghost" :href="route('password.request')">Esqueci minha senha</UiButton></p>
            </template>
            <template v-else>
                <UiAlert v-if="chosenPlan && available" tone="info" class="mb-4">
                    Você escolheu o plano <b>{{ chosenPlan.name }}</b> ({{ chosenPlan.cycle === 'yearly' ? 'anual' : 'mensal' }}, {{ money(chosenPlan.price) }}/{{ chosenPlan.cycle === 'yearly' ? 'ano' : 'mês' }}). Crie
                    sua conta e conclua a contratação em seguida.
                </UiAlert>
                <UiAlert v-if="!available" tone="warning">O cadastro está indisponível no momento. Tente de novo mais tarde ou fale com o suporte.</UiAlert>
                <form v-else class="space-y-4" novalidate @submit.prevent="start">
                    <UiInput v-if="google" id="email" :model-value="google.email" label="E-mail" type="email" readonly help="Confirmado pelo Google. Você vai entrar com a sua conta Google." />
                    <UiInput v-else id="email" v-model="emailForm.email" label="E-mail" type="email" autocomplete="email" required autofocus :error="emailForm.errors.email || emailLocal" @blur="emailTouched = true" />
                    <!-- Armadilha para robôs: pessoas não veem nem preenchem este campo. -->
                    <input v-model="emailForm.website" type="text" name="website" tabindex="-1" autocomplete="off" class="hidden" aria-hidden="true" />
                    <!-- Mesmo texto gravado como prova do aceite (MarketingConsent::emailText); o "e-mail" sem quebra no hífen -->
                    <UiCheckbox v-model="emailForm.marketing">Quero receber dicas, novidades e ofertas do {{ appName }} por <span class="whitespace-nowrap">e-mail</span>. Posso cancelar quando quiser.</UiCheckbox>
                    <p class="ods-auth-legal">
                        Ao selecionar Começar agora, você concorda com os
                        <a v-if="termsUrl" :href="termsUrl" target="_blank" rel="noopener">Termos de Uso<span class="sr-only"> (abre em outra aba)</span></a><template v-else>Termos de Uso</template>
                        e a
                        <a v-if="privacyUrl" :href="privacyUrl" target="_blank" rel="noopener">Política de Privacidade<span class="sr-only"> (abre em outra aba)</span></a><template v-else>Política de Privacidade</template>
                        do {{ appName }}.
                    </p>
                    <div class="ods-auth-actions">
                        <UiButton variant="ghost" external :href="route('login')">Já tenho uma conta</UiButton>
                        <UiButton type="submit" variant="primary" :loading="emailForm.processing">Começar agora</UiButton>
                    </div>
                </form>
                <LoginAlternatives v-if="available && !google" class="mt-6" :google="googleLogin" :google-href="route('google.redirect', { para: 'cadastro' })" />
                <p v-if="available && planLine" class="ods-auth-legal mt-6">{{ planLine }}</p>
            </template>
        </template>

        <!-- 2/3: os dados -->
        <form v-else-if="step === 'details'" class="space-y-4" novalidate @submit.prevent="next">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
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
            <div class="ods-auth-actions">
                <UiButton variant="ghost" :loading="restarting" @click="restart">Usar outro e-mail</UiButton>
                <UiButton type="submit" variant="primary" :loading="detailsForm.processing">Próxima</UiButton>
            </div>
        </form>

        <!-- 3/3: confirmação pelo WhatsApp -->
        <div v-else-if="step === 'whatsapp' && whatsapp">
            <p v-if="whatsapp.status === 'canceled'" class="ods-auth-text">Você tocou em <b>Cancelar</b> na mensagem enviada para <b class="tabular-nums">{{ masked }}</b>. Para continuar, peça uma nova confirmação.</p>
            <p v-else-if="whatsapp.status === 'expired'" class="ods-auth-text">A mensagem enviada para <b class="tabular-nums">{{ masked }}</b> expirou. Peça uma nova confirmação.</p>
            <template v-else>
                <p class="ods-auth-text">Enviamos uma mensagem no WhatsApp para <b class="tabular-nums">{{ masked }}</b>. Abra a conversa com o {{ appName }} e toque em <b>Confirmar</b>.</p>
                <p class="ods-auth-status" role="status" aria-live="polite">
                    <WhatsApp :size="20" class="shrink-0 text-success-600" />
                    {{ whatsapp.status === 'confirmed' || completing ? 'Confirmado. Liberando o acesso…' : 'Esperando a sua confirmação. Esta página continua sozinha.' }}
                </p>
            </template>
            <UiAlert v-if="errors.whatsapp" tone="danger" class="mt-4">{{ errors.whatsapp }}</UiAlert>
            <div class="ods-auth-actions">
                <UiButton variant="ghost" :loading="editingPhone" @click="editPhone">Alterar celular</UiButton>
                <UiButton v-if="whatsapp.status !== 'waiting' && whatsapp.status !== 'confirmed'" variant="primary" :loading="whatsappResending" @click="whatsappResend">Enviar nova confirmação</UiButton>
                <UiButton v-else-if="whatsapp.status === 'waiting'" variant="secondary" class="tabular-nums" :loading="whatsappResending" :disabled="whatsappWait > 0" @click="whatsappResend">
                    {{ whatsappWait > 0 ? `Enviar de novo em ${whatsappWait} s` : 'Enviar de novo' }}
                </UiButton>
            </div>
            <ul v-if="whatsapp.sms" class="ods-auth-options mt-4">
                <li>
                    <button type="button" class="ods-auth-option" :disabled="switchingToSms" @click="useSms">
                        <Sms :size="24" aria-hidden="true" />
                        <span><strong>Receber um código por SMS</strong><small>No mesmo número, {{ masked }}</small></span>
                    </button>
                </li>
            </ul>
        </div>

        <!-- 3/3: o código por SMS -->
        <form v-else @submit.prevent="verify">
            <p class="ods-auth-text">Enviamos um código de 6 dígitos por SMS para <b class="tabular-nums">{{ masked }}</b>. Digite-o para liberar o acesso.</p>
            <div class="space-y-4">
                <UiCodeInput id="code" v-model="codeForm.code" required autofocus :error="codeError" :help="`O código vale por ${ttl} minutos.`" />
                <UiCodeSubmit :code="codeForm.code" :loading="codeForm.processing" :wait="wait" :sending="resending" @resend="resend">
                    Confirmar e entrar
                    <template #aside><UiButton variant="ghost" :loading="editingPhone" @click="editPhone">Alterar celular</UiButton></template>
                </UiCodeSubmit>
            </div>
        </form>

        <template v-if="step === 'email' && !existing" #below>
            Já tem uma conta? <UiButton variant="ghost" external :href="route('login')">Entrar</UiButton>
        </template>
    </AuthLayout>
</template>
