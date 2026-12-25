<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { CircleUser, Mail, UserPlus } from '@/icons';
import AuthLayout from '@/Layouts/AuthLayout.vue';
import LoginAlternatives from '@/Components/Auth/LoginAlternatives.vue';
import OpenInbox from '@/Components/Auth/OpenInbox.vue';
import SignupPreviewBar, { showStep, type PreviewStep } from '@/Components/Auth/SignupPreviewBar.vue';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiCodeInput from '@/Components/ui/UiCodeInput.vue';
import UiCodeSubmit from '@/Components/ui/UiCodeSubmit.vue';
import { useCountdown } from '@/composables/useCountdown';
import { emailError, passwordError, PASSWORD_MIN } from '@/lib/validation';
import { toast } from '@/lib/toast';
import { money } from '@/lib/format';

/**
 * Cadastro público no cartão da entrada das contas do Google (AuthLayout, Material 3, 04/12/2026), com o indicador linear:
 * 1/3 o e-mail; 2/3 os dados; 3/3 o código enviado ao e-mail (07/12/2026, sem celular). Pelo Continuar com o Google, o
 * e-mail já vem confirmado e são só 2 etapas, sem senha e sem código. A conta só é criada com o e-mail confirmado.
 */
interface Plan { name: string; max_users: number | null; max_envelopes_month: number | null; trial_days?: number; free_days?: number }
const props = defineProps<{
    step: 'email' | 'details' | 'code';
    available: boolean;
    existing: string | null;
    /** Corrigir e-mail, na etapa do código: só o endereço, com os dados já preenchidos guardados. */
    correcting?: boolean;
    email: string | null;
    details: { first_name: string | null; last_name: string | null; company: string | null } | null;
    resendIn: number;
    ttl: number;
    plan: Plan | null;
    termsUrl: string | null;
    privacyUrl: string | null;
    /** Plano pago escolhido no site (odsign.com.br/planos): contratado em Plano e cobrança logo depois do cadastro. */
    chosenPlan?: { name: string; cycle: string; price: number; usage?: boolean } | null;
    /** Pré-visualização do Superadmin (Configurações gerais): dados de exemplo, e os botões só levam à etapa seguinte. */
    preview?: boolean;
    /** Cadastro pelo Continuar com o Google: e-mail já confirmado (travado), sem senha e sem código. */
    google?: { email: string; name: string } | null;
    /** Botão Continuar com o Google disponível (integração ligada). */
    googleLogin?: boolean;
}>();
/** Na pré-visualização os formulários não são enviados: a tela segue para a etapa seguinte. */
function previewed(next?: PreviewStep, extra?: Record<string, string>): boolean {
    if (!props.preview) return false;
    if (next) showStep(next, extra);
    else toast('Pré-visualização: nada foi enviado.', 'success');
    return true;
}
const page = usePage();
const appName = computed(() => page.props.app?.name ?? 'ODSign');

// ---------------------------------------------------------------- 1/3 e-mail
const emailForm = useForm({ email: props.google?.email ?? props.email ?? '', website: '', correcting: !!props.correcting });
const emailTouched = ref(false);
const emailLocal = computed(() => (emailTouched.value ? emailError(emailForm.email) : null));
function start() {
    emailTouched.value = true;
    if (emailError(emailForm.email) || previewed(props.correcting ? 'code' : 'details')) return;
    emailForm.post(route('signup.start'), { preserveScroll: true });
}
/** Voltar ao começo (outro e-mail): o carregamento aparece no próprio link. */
const restarting = ref(false);
const restart = () => !previewed('email') && router.post(route('signup.restart'), {}, { onStart: () => (restarting.value = true), onFinish: () => (restarting.value = false) });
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
    password: '',
});
const tried = ref(false);
const local = computed(() =>
    tried.value
        ? {
              first_name: detailsForm.first_name.trim() ? null : 'Informe o nome.',
              last_name: detailsForm.last_name.trim() ? null : 'Informe o sobrenome.',
              password: props.google ? null : passwordError(detailsForm.password),
          }
        : { first_name: null, last_name: null, password: null },
);
function next() {
    tried.value = true;
    if (Object.values(local.value).some(Boolean) || previewed(props.google ? 'home' : 'code')) return;
    detailsForm.post(route('signup.details'), { preserveScroll: true });
}

// ---------------------------------------------------------------- 3/3 código
const codeForm = useForm({ code: '' });
const { wait } = useCountdown(() => props.resendIn);
const verify = () => !previewed('home') && codeForm.post(route('signup.verify'), { preserveScroll: true });
const resending = ref(false);
const resend = () => !previewed() && router.post(route('signup.resend'), {}, { preserveScroll: true, onStart: () => (resending.value = true), onFinish: () => (resending.value = false) });
const errors = computed(() => (page.props.errors ?? {}) as Record<string, string>);
const codeError = computed(() => codeForm.errors.code || errors.value.code);

const title = computed(() => (props.correcting ? 'Corrigir e-mail' : { email: 'Experimente grátis', details: 'Seus dados', code: 'Confirme seu e-mail' }[props.step]));
/** Título, subtítulo e ícone do cartão em cada etapa. */
const heading = computed(() => {
    if (props.correcting) return 'Corrigir e-mail';
    if (props.step === 'email') return props.existing ? 'Bem-vindo(a) de volta!' : `Experimente o ${appName.value} gratuitamente`;
    return { details: 'Vamos começar!', code: 'Confirme seu e-mail' }[props.step];
});
const subheading = computed(() => {
    if (props.correcting) return 'O código vai para o novo endereço, e os seus dados continuam aqui.';
    if (props.step === 'email') return props.existing ? undefined : 'Sem exigência de cartão de crédito.';
    return props.step === 'details' ? 'Conte um pouco sobre você.' : 'Para liberar o acesso, confirme que o e-mail é seu.';
});
const headingIcon = computed(() => (props.correcting ? Mail : props.step === 'email' ? (props.existing ? CircleUser : UserPlus) : props.step === 'details' ? CircleUser : Mail));
/** Etapa do cartão: pelo Google são 2, sem a do código. */
const stepNumber = computed(() => (props.step === 'details' ? 2 : 3));
const stepCount = computed(() => (props.google ? 2 : 3));
</script>

<template>
    <Head :title="title" />
    <AuthLayout :title="heading" :subtitle="subheading" :account="step === 'email' ? null : email">
        <template #top>
            <SignupPreviewBar v-if="preview" :step="existing ? 'existing' : step" />
        </template>
        <template #icon><component :is="headingIcon" :size="24" /></template>

        <!-- Da etapa 2 em diante: o indicador linear mostra o quanto falta -->
        <div v-if="step !== 'email'" class="ods-auth-progress">
            <span class="ods-auth-progress-bar" aria-hidden="true"><span :style="{ width: `${(stepNumber / stepCount) * 100}%` }" /></span>
            <span>Etapa {{ stepNumber }} de {{ stepCount }}</span>
        </div>

        <!-- De volta da etapa do código, só para acertar o endereço -->
        <form v-if="correcting" class="space-y-6" novalidate @submit.prevent="start">
            <UiInput id="email" v-model="emailForm.email" label="E-mail" type="email" autocomplete="email" required autofocus :error="emailForm.errors.email || emailLocal" @blur="emailTouched = true" />
            <div class="ods-auth-actions">
                <UiButton variant="ghost" :href="preview ? route('superadmin.settings.signup.preview', { etapa: 'code' }) : route('signup')">Voltar</UiButton>
                <UiButton type="submit" variant="primary" :loading="emailForm.processing">Enviar código</UiButton>
            </div>
        </form>

        <!-- 1/3: o e-mail -->
        <template v-else-if="step === 'email'">
            <template v-if="existing">
                <p class="ods-auth-text">Você já tem uma conta com <b class="[overflow-wrap:anywhere]">{{ existing }}</b>. Entre para continuar.</p>
                <div class="ods-auth-actions">
                    <UiButton variant="ghost" :loading="restarting" @click="restart">Usar outro e-mail</UiButton>
                    <UiButton variant="primary" :href="route('login', { email: existing })">Continuar para o login</UiButton>
                </div>
                <p class="mt-2 text-right"><UiButton variant="ghost" :href="route('password.request')">Esqueci minha senha</UiButton></p>
            </template>
            <template v-else>
                <UiAlert v-if="chosenPlan?.usage && available" tone="info" class="mb-4">
                    Você escolheu o <b>{{ chosenPlan.name }}</b>, sem mensalidade. Crie sua conta e ative em seguida, com o seu cartão.
                </UiAlert>
                <UiAlert v-else-if="chosenPlan && available" tone="info" class="mb-4">
                    Você escolheu o plano <b>{{ chosenPlan.name }}</b> ({{ chosenPlan.cycle === 'yearly' ? 'anual' : 'mensal' }}, {{ money(chosenPlan.price) }}/{{ chosenPlan.cycle === 'yearly' ? 'ano' : 'mês' }}). Crie
                    sua conta e conclua a contratação em seguida.
                </UiAlert>
                <UiAlert v-if="!available" tone="warning">O cadastro está indisponível no momento. Tente de novo mais tarde ou fale com o suporte.</UiAlert>
                <form v-else class="space-y-6" novalidate @submit.prevent="start">
                    <UiInput v-if="google" id="email" :model-value="google.email" label="E-mail" type="email" readonly help="Confirmado pelo Google. Você vai entrar com a sua conta Google." />
                    <UiInput v-else id="email" v-model="emailForm.email" label="E-mail" type="email" autocomplete="email" required autofocus :error="emailForm.errors.email || emailLocal" @blur="emailTouched = true" />
                    <!-- Armadilha para robôs: pessoas não veem nem preenchem este campo. -->
                    <input v-model="emailForm.website" type="text" name="website" tabindex="-1" autocomplete="off" class="hidden" aria-hidden="true" />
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
                <LoginAlternatives v-if="available && !google" class="mt-6" :google="googleLogin" :google-href="preview ? route('superadmin.settings.signup.preview', { etapa: 'details', google: 1 }) : route('google.redirect', { para: 'cadastro' })" />
                <p v-if="available && planLine" class="ods-auth-legal mt-6">{{ planLine }}</p>
            </template>
        </template>

        <!-- 2/3: os dados -->
        <form v-else-if="step === 'details'" class="space-y-6" novalidate @submit.prevent="next">
            <UiAlert v-if="errors.signup" tone="danger">{{ errors.signup }}</UiAlert>
            <div class="grid grid-cols-1 gap-x-4 gap-y-6 sm:grid-cols-2">
                <UiInput id="first_name" v-model="detailsForm.first_name" label="Nome" autocomplete="given-name" required autofocus :error="detailsForm.errors.first_name || local.first_name" />
                <UiInput id="last_name" v-model="detailsForm.last_name" label="Sobrenome" autocomplete="family-name" required :error="detailsForm.errors.last_name || local.last_name" />
            </div>
            <UiInput id="company" v-model="detailsForm.company" label="Empresa (opcional)" autocomplete="organization" :error="detailsForm.errors.company" help="Vira o nome da conta. Em branco, usamos o seu nome." />
            <UiInput v-if="!google" id="password" v-model="detailsForm.password" label="Crie uma senha" type="password" autocomplete="new-password" required :error="detailsForm.errors.password || local.password" :help="`Mínimo de ${PASSWORD_MIN} caracteres.`" />
            <div class="ods-auth-actions">
                <UiButton variant="ghost" :loading="restarting" @click="restart">Usar outro e-mail</UiButton>
                <UiButton type="submit" variant="primary" :loading="detailsForm.processing">{{ google ? 'Criar conta' : 'Próxima' }}</UiButton>
            </div>
        </form>

        <!-- 3/3: o código por e-mail -->
        <form v-else @submit.prevent="verify">
            <p class="ods-auth-text">
                Enviamos um código de 6 dígitos para <b class="[overflow-wrap:anywhere]">{{ email }}</b>.
                <UiButton variant="link" :href="preview ? route('superadmin.settings.signup.preview', { etapa: 'email', corrigir: 1 }) : route('signup', { corrigir: 1 })">Corrigir e-mail</UiButton>
            </p>
            <div class="space-y-6">
                <OpenInbox :email="email" />
                <UiCodeInput id="code" v-model="codeForm.code" required autofocus :error="codeError" :help="`O código vale por ${ttl} minutos.`" />
                <UiCodeSubmit :code="codeForm.code" :loading="codeForm.processing" :wait="wait" :sending="resending" @resend="resend">
                    Confirmar e entrar
                </UiCodeSubmit>
                <p class="ods-auth-legal">Não chegou? Procure por {{ appName }} no spam ou no lixo eletrônico.</p>
            </div>
        </form>

        <template v-if="step === 'email' && !existing && !correcting" #below>
            Já tem uma conta? <UiButton variant="ghost" external :href="route('login')">Entrar</UiButton>
        </template>
    </AuthLayout>
</template>
