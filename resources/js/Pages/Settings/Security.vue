<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import SettingsLayout from '@/Layouts/SettingsLayout.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiModal from '@/Components/ui/UiModal.vue';
import UiCodeInput from '@/Components/ui/UiCodeInput.vue';
import UiRadio from '@/Components/ui/UiRadio.vue';
import UiResendButton from '@/Components/ui/UiResendButton.vue';
import { Copy, KeyRound, MessageSquareText, ShieldCheck, Smartphone } from '@/icons';
import { useCountdown } from '@/composables/useCountdown';
import { toast } from '@/lib/toast';
import GoogleIcon from '@/Components/icons/GoogleIcon.vue';
import { passwordError, PASSWORD_MIN } from '@/lib/validation';
import { formatDate } from '@/lib/format';

/**
 * Segurança: as formas de entrar (e-mail e senha, Google, código por SMS), a senha, trocada numa janela, e a verificação
 * em duas etapas (app autenticador ou código pelo WhatsApp, uma forma por vez, com códigos de recuperação mostrados uma
 * vez só).
 */
type Method = 'totp' | 'whatsapp';
const props = defineProps<{
    email: string;
    impersonating: boolean;
    /** Formas de entrar: Google (null sem a integração e sem vínculo) e celular e código por SMS (celular mascarado, quando valem). */
    logins: { google: { email: string | null; linked_at: string | null } | null; phone: string | null; sms: string | null };
    twoFactor: {
        enabled: boolean;
        /** Forma em uso: app autenticador ou código pelo WhatsApp (null: desativada). */
        method: Method | null;
        /** Celular mascarado do WhatsApp (o em uso ou o confirmado, que pode ser escolhido). */
        phone: string | null;
        /** O WhatsApp pode ser escolhido (funcionalidade ligada, celular confirmado e o envio pronto). */
        whatsapp_available: boolean;
        /** O app autenticador vai também para o Firebase: a ativação pede a senha (em branco, só no ODSign). */
        firebase: boolean;
        /** O app autenticador em uso já está no Firebase. */
        in_firebase: boolean;
        /** Obrigatória (Superadmin): não pode ser desativada. */
        required: boolean;
        confirmed_at: string | null;
        codes_left: number;
        /** Ativação em andamento: o QR Code (SVG) e a chave para digitar à mão, ou o celular do WhatsApp. */
        setup: { method: 'totp'; secret: string; qr: string } | { method: 'whatsapp'; phone: string; resend_in: number } | null;
        /** Códigos de recuperação, só logo depois de gerados. */
        recovery_codes: string[] | null;
    };
}>();

const page = usePage();
const appName = computed(() => page.props.app.name);

// Desvincular o Google vale na hora (como revogar um token): a próxima entrada é com a senha ou um novo vínculo.
const unlinkOpen = ref(false);
const unlinking = ref(false);
function unlinkGoogle() {
    unlinking.value = true;
    router.delete(route('settings.profile.google.destroy'), { preserveScroll: true, onSuccess: () => (unlinkOpen.value = false), onFinish: () => (unlinking.value = false) });
}

// Verificação em duas etapas, uma forma por vez: o app autenticador (Ativar gera a chave, que fica na sessão, e abre o QR
// Code) ou o código pelo WhatsApp (Ativar envia o primeiro código ao celular confirmado). O primeiro código ativa e mostra
// os códigos de recuperação. Trocar a forma, desativar e gerar códigos novos pedem um código (da forma em uso ou de
// recuperação); na troca, os códigos de recuperação continuam os mesmos.
const whatsapp = computed(() => props.twoFactor.method === 'whatsapp');
const setupOpen = ref(!!props.twoFactor.setup);
const setupForm = useForm({ code: '' });
watch(
    () => props.twoFactor.setup,
    (setup) => (setupOpen.value = !!setup),
);
// Escolha da forma: ao ativar (com o WhatsApp disponível) e ao trocar a forma (com o código atual).
const chooseOpen = ref(false);
const chooseForm = useForm<{ method: Method; code: string; password: string }>({ method: 'totp', code: '', password: '' });
// Com o Firebase, o app autenticador pede a senha na ativação (o Firebase só cadastra o fator logo depois dela).
const askPassword = computed(() => props.twoFactor.firebase && chooseForm.method === 'totp');
const canChange = computed(() => props.twoFactor.enabled && (props.twoFactor.whatsapp_available || whatsapp.value));
const methodOptions = computed(() => [
    {
        value: 'totp',
        label: props.twoFactor.method === 'totp' ? 'App autenticador em outro celular' : 'App autenticador',
        description: 'Google Authenticator, Microsoft Authenticator ou 1Password. Funciona sem sinal e é a forma mais segura.',
    },
    ...(props.twoFactor.whatsapp_available || whatsapp.value
        ? [{ value: 'whatsapp', label: 'Código pelo WhatsApp', description: `A cada login, um código de 6 dígitos no WhatsApp de ${props.twoFactor.phone ?? 'seu celular confirmado'}.` }]
        : []),
]);
function activate() {
    setupForm.reset();
    setupForm.clearErrors();
    if (props.twoFactor.whatsapp_available || props.twoFactor.firebase) {
        openChoose();
    } else {
        start('totp');
    }
}
function openChoose() {
    chooseForm.reset();
    chooseForm.clearErrors();
    chooseForm.method = props.twoFactor.method === 'totp' && props.twoFactor.whatsapp_available ? 'whatsapp' : 'totp';
    chooseOpen.value = true;
}
function start(method: Method) {
    chooseForm.method = method;
    chooseForm
        .transform((data) => ({
            ...(props.twoFactor.enabled ? { code: data.code } : {}),
            ...(method === 'totp' && props.twoFactor.firebase && data.password ? { password: data.password } : {}),
        }))
        .post(route(method === 'whatsapp' ? 'settings.two-factor.whatsapp' : 'settings.two-factor.start'), {
            preserveScroll: true,
            onSuccess: () => {
                chooseOpen.value = false;
                chooseForm.reset();
                setupForm.reset();
                setupForm.clearErrors();
            },
            // Sem a janela de escolha (só o app autenticador), o erro vai num aviso.
            onError: (errors) => !chooseOpen.value && errors.code && toast(errors.code, 'error'),
        });
}
// Reenviar o código da ativação pelo WhatsApp (o servidor confere o intervalo e o limite por hora).
const setupWait = useCountdown(() => (props.twoFactor.setup?.method === 'whatsapp' ? props.twoFactor.setup.resend_in : 0));
const resending = ref(false);
function resendSetup() {
    router.post(route('settings.two-factor.whatsapp'), {}, {
        preserveScroll: true,
        onStart: () => (resending.value = true),
        onError: (errors) => errors.code && setupForm.setError('code', errors.code),
        onFinish: () => (resending.value = false),
    });
}
function confirmTwoFactor() {
    setupForm.post(route('settings.two-factor.confirm'), { preserveScroll: true, onSuccess: () => setupForm.reset() });
}
function closeSetup(open: boolean) {
    if (!open && props.twoFactor.setup) {
        router.delete(route('settings.two-factor.cancel'), { preserveScroll: true });
    }
}
const codesOpen = ref(!!props.twoFactor.recovery_codes);
watch(
    () => props.twoFactor.recovery_codes,
    (codes) => (codesOpen.value = !!codes),
);
async function copy(text: string, done: string) {
    try {
        await navigator.clipboard.writeText(text);
        toast(done);
    } catch {
        toast('Não foi possível copiar. Selecione o texto e copie.', 'error');
    }
}
const copyCodes = () => copy((props.twoFactor.recovery_codes ?? []).join('\n'), 'Códigos copiados.');
// No próprio celular não dá para ler o QR Code: a chave copiada entra no app autenticador.
const copySecret = () => copy((props.twoFactor.setup?.method === 'totp' ? props.twoFactor.setup.secret : '').replace(/\s/g, ''), 'Chave copiada.');
const checkAction = ref<'disable' | 'codes' | null>(null);
const checkForm = useForm({ code: '' });
// Quem usa o WhatsApp pede o código para confirmar (trocar a forma, desativar ou gerar códigos novos).
const sendingCode = ref(false);
const codeSent = ref(false);
const codeWait = useCountdown(() => 0);
function sendCheckCode(target: 'check' | 'choose') {
    router.post(route('settings.two-factor.whatsapp-code'), {}, {
        preserveScroll: true,
        onStart: () => (sendingCode.value = true),
        onSuccess: () => ((codeSent.value = true), codeWait.restart(60)),
        onError: (errors) => errors.code && (target === 'check' ? checkForm.setError('code', errors.code) : chooseForm.setError('code', errors.code)),
        onFinish: () => (sendingCode.value = false),
    });
}
const checkHint = computed(() =>
    whatsapp.value ? 'digite o código enviado pelo WhatsApp ou um código de recuperação' : 'digite o código do app autenticador ou um código de recuperação',
);
function openCheck(action: 'disable' | 'codes') {
    checkForm.reset();
    checkForm.clearErrors();
    checkAction.value = action;
}
function submitCheck() {
    const options = { preserveScroll: true, onSuccess: () => ((checkAction.value = null), checkForm.reset()) };
    if (checkAction.value === 'disable') checkForm.delete(route('settings.two-factor.destroy'), options);
    else checkForm.post(route('settings.two-factor.codes'), options);
}

// Senha: trocada numa janela (os campos vazios não ficam na página, nem o gerenciador de senhas os preenche à toa).
const pw = useForm({ current_password: '', password: '', password_confirmation: '' });
const pwErr = computed(() => (pw.password ? passwordError(pw.password) : null));
const pwOpen = ref(false);
function openPassword() {
    pw.reset();
    pw.clearErrors();
    pwOpen.value = true;
}
function savePassword() {
    pw.put(route('settings.password.update'), { preserveScroll: true, onSuccess: () => ((pwOpen.value = false), pw.reset()) });
}
// Sem a senha atual (quem entrou pelo Google tem uma aleatória): o link para criar uma nova vai para o e-mail da pessoa.
const linkSending = ref(false);
function sendPasswordLink() {
    router.post(route('settings.password.link'), {}, { preserveScroll: true, onStart: () => (linkSending.value = true), onSuccess: () => (pwOpen.value = false), onFinish: () => (linkSending.value = false) });
}
</script>

<template>
    <Head title="Segurança" />
    <SettingsLayout title="Segurança">
        <UiCard title="Como você entra" :padded="false">
            <ul class="divide-y divide-outline-variant">
                <li class="ods-list-item ods-list-item--actions">
                    <KeyRound :size="20" />
                    <div class="ods-list-text">
                        <p class="font-medium">E-mail e senha</p>
                        <p class="ods-list-detail break-all">{{ props.email }}</p>
                    </div>
                    <UiButton v-if="!impersonating" size="sm" @click="openPassword">Alterar senha</UiButton>
                </li>
                <li v-if="logins.google" class="ods-list-item ods-list-item--actions">
                    <GoogleIcon :size="20" />
                    <div class="ods-list-text">
                        <p class="font-medium">Google</p>
                        <p class="ods-list-detail">
                            {{ logins.google.email ? `Vinculado a ${logins.google.email}${logins.google.linked_at ? ` desde ${formatDate(logins.google.linked_at, false)}` : ''}.` : 'Não vinculado. Para vincular, use Continuar com o Google no login.' }}
                        </p>
                    </div>
                    <UiButton v-if="logins.google.email && !impersonating" size="sm" @click="unlinkOpen = true">Desvincular</UiButton>
                </li>
                <li v-if="logins.phone" class="ods-list-item ods-list-item--actions">
                    <Smartphone :size="20" />
                    <div class="ods-list-text">
                        <p class="font-medium">Celular</p>
                        <p class="ods-list-detail">No login, digite o número confirmado {{ logins.phone }} e entre com o código, sem a senha.</p>
                    </div>
                </li>
                <li v-if="logins.sms" class="ods-list-item ods-list-item--actions">
                    <MessageSquareText :size="20" />
                    <div class="ods-list-text">
                        <p class="font-medium">Código por SMS</p>
                        <p class="ods-list-detail">No celular confirmado {{ logins.sms }}: no login, use Receber código por SMS.</p>
                    </div>
                </li>
                <li class="ods-list-item ods-list-item--actions">
                    <ShieldCheck :size="20" />
                    <div class="ods-list-text">
                        <p class="font-medium">Verificação em duas etapas</p>
                        <p v-if="twoFactor.enabled" class="ods-list-detail">
                            Ativa{{ twoFactor.confirmed_at ? ` desde ${formatDate(twoFactor.confirmed_at, false)}` : '' }}: depois da senha ou do Google, o login
                            <template v-if="whatsapp">
                                pede o código enviado pelo WhatsApp para <span class="tabular-nums">{{ twoFactor.phone }}</span>.
                            </template>
                            <template v-else>pede o código do app autenticador.</template>
                            {{ twoFactor.codes_left === 1 ? 'Resta 1 código de recuperação.' : `Restam ${twoFactor.codes_left} códigos de recuperação.` }}
                        </p>
                        <p v-else class="ods-list-detail">
                            {{ twoFactor.required ? 'Obrigatória para o Superadmin.' : 'Desativada.' }}
                            {{
                                twoFactor.whatsapp_available
                                    ? 'Proteja a conta com o código de um app autenticador no celular (Google Authenticator, Microsoft Authenticator, 1Password) ou enviado pelo WhatsApp.'
                                    : 'Proteja a conta com o código de um app autenticador no celular (Google Authenticator, Microsoft Authenticator, 1Password).'
                            }}
                        </p>
                    </div>
                    <template v-if="!impersonating">
                        <template v-if="twoFactor.enabled">
                            <UiButton v-if="canChange" size="sm" @click="openChoose">Alterar forma</UiButton>
                            <UiButton size="sm" @click="openCheck('codes')">Novos códigos</UiButton>
                            <UiButton v-if="!twoFactor.required" size="sm" @click="openCheck('disable')">Desativar</UiButton>
                        </template>
                        <UiButton v-else size="sm" variant="primary" :loading="chooseForm.processing && !chooseOpen" @click="activate">Ativar</UiButton>
                    </template>
                </li>
            </ul>
        </UiCard>

        <UiModal v-model:open="chooseOpen" :title="twoFactor.enabled ? 'Alterar a forma da verificação' : 'Ativar a verificação em duas etapas'" size="sm">
            <form id="two-factor-choose" class="space-y-6 text-sm" @submit.prevent="start(chooseForm.method)">
                <p v-if="methodOptions.length > 1">Depois da senha ou do Google, o login vai pedir um código de 6 dígitos. Como você quer receber?</p>
                <p v-else>Depois da senha ou do Google, o login vai pedir o código de 6 dígitos do app autenticador (Google Authenticator, Microsoft Authenticator ou 1Password).</p>
                <UiRadio v-if="methodOptions.length > 1" v-model="chooseForm.method" name="two-factor-method" aria-label="Forma da verificação em duas etapas" :options="methodOptions" />
                <UiInput
                    v-if="askPassword"
                    id="two-factor-choose-password"
                    v-model="chooseForm.password"
                    label="Sua senha"
                    type="password"
                    autocomplete="current-password"
                    help="Para guardar o app autenticador na sua conta. Se você entra só com o Google ou a Apple, deixe em branco."
                    :error="chooseForm.errors.password"
                />
                <template v-if="twoFactor.enabled">
                    <p>Os códigos de recuperação continuam os mesmos. Para confirmar, {{ checkHint }}.</p>
                    <div>
                        <UiInput id="two-factor-choose-code" v-model="chooseForm.code" label="Código atual" required autocomplete="one-time-code" autocapitalize="none" spellcheck="false" :error="chooseForm.errors.code" />
                        <UiResendButton v-if="whatsapp" :wait="codeWait.wait.value" :sending="sendingCode" :sent="codeSent" @resend="sendCheckCode('choose')" />
                    </div>
                </template>
                <p v-else-if="chooseForm.errors.code" class="ods-error" role="alert">{{ chooseForm.errors.code }}</p>
            </form>
            <template #footer>
                <UiButton variant="ghost" @click="chooseOpen = false">Cancelar</UiButton>
                <UiButton variant="primary" type="submit" form="two-factor-choose" :loading="chooseForm.processing">Continuar</UiButton>
            </template>
        </UiModal>
        <UiModal v-model:open="setupOpen" :title="twoFactor.enabled ? 'Alterar a forma da verificação' : 'Ativar a verificação em duas etapas'" size="sm" @update:open="closeSetup">
            <form v-if="twoFactor.setup?.method === 'whatsapp'" id="two-factor-setup" class="space-y-6 text-sm" @submit.prevent="confirmTwoFactor">
                <p>
                    Enviamos um código pelo WhatsApp para <span class="tabular-nums">{{ twoFactor.setup.phone }}</span>. Digite-o para
                    {{ twoFactor.enabled ? 'confirmar a troca' : 'ativar' }}.
                </p>
                <div>
                    <UiCodeInput id="two-factor-code" v-model="setupForm.code" required autocomplete="one-time-code" label="Código de 6 dígitos do WhatsApp" :error="setupForm.errors.code" />
                    <UiResendButton :wait="setupWait.wait.value" :sending="resending" @resend="resendSetup" />
                </div>
            </form>
            <form v-else-if="twoFactor.setup" id="two-factor-setup" class="space-y-6 text-sm" @submit.prevent="confirmTwoFactor">
                <p>No app autenticador do celular, adicione uma conta e leia o QR Code. Depois, digite o código que o app mostrar.</p>
                <img :src="twoFactor.setup.qr" alt="QR Code da verificação em duas etapas" class="mx-auto size-48 rounded-md bg-white p-2" />
                <div class="text-on-surface-variant">
                    <p>Não consegue ler o QR Code? Digite esta chave no app:</p>
                    <p class="mt-1 font-mono break-all text-on-surface select-all">{{ twoFactor.setup.secret }}</p>
                    <UiButton variant="link" class="mt-1 justify-start" @click="copySecret">Copiar chave</UiButton>
                </div>
                <UiCodeInput id="two-factor-code" v-model="setupForm.code" required autocomplete="one-time-code" label="Código de 6 dígitos do app" :error="setupForm.errors.code" />
            </form>
            <template #footer>
                <UiButton variant="ghost" @click="setupOpen = false">Cancelar</UiButton>
                <UiButton variant="primary" type="submit" form="two-factor-setup" :loading="setupForm.processing" :disabled="setupForm.code.length < 6">{{ twoFactor.enabled ? 'Confirmar' : 'Ativar' }}</UiButton>
            </template>
        </UiModal>
        <UiModal v-model:open="codesOpen" title="Códigos de recuperação" size="sm" :dismissible="false">
            <div class="space-y-4 text-sm">
                <p>
                    Guarde estes códigos num lugar seguro (um gerenciador de senhas, por exemplo). Sem o celular, cada um entra uma vez no lugar do código
                    {{ whatsapp ? 'do WhatsApp' : 'do app' }}. Eles não aparecem de novo.
                </p>
                <ul class="ods-detail-summary grid grid-cols-2 gap-2 font-mono select-all">
                    <li v-for="code in twoFactor.recovery_codes ?? []" :key="code">{{ code }}</li>
                </ul>
            </div>
            <template #footer>
                <UiButton @click="copyCodes"><Copy :size="18" />Copiar</UiButton>
                <UiButton variant="primary" @click="codesOpen = false">Já guardei</UiButton>
            </template>
        </UiModal>
        <UiModal :open="checkAction !== null" :title="checkAction === 'disable' ? 'Desativar a verificação em duas etapas' : 'Gerar novos códigos de recuperação'" size="sm" @update:open="(v: boolean) => !v && (checkAction = null)">
            <form id="two-factor-check" class="space-y-6 text-sm" @submit.prevent="submitCheck">
                <p v-if="checkAction === 'disable'">O login volta a pedir só a senha ou o Google. Para confirmar, {{ checkHint }}.</p>
                <p v-else>Os códigos de recuperação atuais deixam de valer. Para confirmar, {{ checkHint }}.</p>
                <div>
                    <UiInput id="two-factor-check-code" v-model="checkForm.code" label="Código" required autocomplete="one-time-code" autocapitalize="none" spellcheck="false" :error="checkForm.errors.code" />
                    <UiResendButton v-if="whatsapp" :wait="codeWait.wait.value" :sending="sendingCode" :sent="codeSent" @resend="sendCheckCode('check')" />
                </div>
            </form>
            <template #footer>
                <UiButton variant="ghost" @click="checkAction = null">Cancelar</UiButton>
                <UiButton :variant="checkAction === 'disable' ? 'danger' : 'primary'" type="submit" form="two-factor-check" :loading="checkForm.processing">{{ checkAction === 'disable' ? 'Desativar' : 'Gerar códigos' }}</UiButton>
            </template>
        </UiModal>

        <UiModal v-model:open="pwOpen" title="Alterar senha" size="sm">
            <form id="password-form" class="space-y-6" @submit.prevent="savePassword">
                <div>
                    <UiInput id="pw-current" v-model="pw.current_password" label="Senha atual" type="password" required autocomplete="current-password" :error="pw.errors.current_password" />
                    <p class="mt-1.5 text-xs text-on-surface-variant">
                        Não sabe a senha atual?
                        <UiButton variant="link" class="justify-start text-left" :loading="linkSending" @click="sendPasswordLink">Receba um link por e-mail para criar uma nova</UiButton>
                    </p>
                </div>
                <UiInput id="pw-new" v-model="pw.password" label="Nova senha" type="password" required autocomplete="new-password" :help="`Mínimo de ${PASSWORD_MIN} caracteres.`" :error="pw.errors.password || pwErr" />
                <UiInput id="pw-confirm" v-model="pw.password_confirmation" label="Confirme a nova senha" type="password" required autocomplete="new-password" :error="pw.errors.password_confirmation" />
            </form>
            <template #footer>
                <UiButton variant="ghost" @click="pwOpen = false">Cancelar</UiButton>
                <UiButton variant="primary" type="submit" form="password-form" :loading="pw.processing" :disabled="!!pwErr">Alterar senha</UiButton>
            </template>
        </UiModal>
        <UiModal v-model:open="unlinkOpen" title="Desvincular o Google" size="sm">
            <p class="text-sm">
                A conta Google <b>{{ logins.google?.email }}</b> deixa de entrar no {{ appName }} na hora. Para entrar, use o e-mail e a senha{{ logins.phone ? ', o celular' : '' }}{{ logins.sms ? ', o código por SMS' : '' }} ou vincule de novo com Continuar com o
                Google. Se você nunca criou uma senha, crie uma antes: em Alterar senha, peça o link por e-mail.
            </p>
            <template #footer>
                <UiButton variant="ghost" @click="unlinkOpen = false">Cancelar</UiButton>
                <UiButton variant="danger" :loading="unlinking" @click="unlinkGoogle">Desvincular</UiButton>
            </template>
        </UiModal>
    </SettingsLayout>
</template>
