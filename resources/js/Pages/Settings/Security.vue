<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import SettingsLayout from '@/Layouts/SettingsLayout.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiModal from '@/Components/ui/UiModal.vue';
import UiCodeInput from '@/Components/ui/UiCodeInput.vue';
import { Copy, KeyRound, MessageSquareText, ShieldCheck } from '@/icons';
import { toast } from '@/lib/toast';
import GoogleIcon from '@/Components/icons/GoogleIcon.vue';
import { passwordError, PASSWORD_MIN } from '@/lib/validation';
import { formatDate } from '@/lib/format';
import { submitSmsCode } from '@/lib/firebaseSms';

/**
 * Segurança: as formas de entrar (e-mail e senha, Google, código por SMS), a senha, trocada numa janela, e a verificação
 * em duas etapas (app autenticador ou código por SMS, com códigos de recuperação mostrados uma vez só).
 */
const props = defineProps<{
    email: string;
    impersonating: boolean;
    /** Formas de entrar: Google (null sem a integração e sem vínculo) e código por SMS (celular mascarado, quando vale). */
    logins: { google: { email: string | null; linked_at: string | null } | null; sms: string | null };
    twoFactor: {
        enabled: boolean;
        /** Forma em uso: app autenticador ou código por SMS. */
        method: 'totp' | 'sms' | null;
        /** Celular mascarado do SMS (em uso ou que pode ser escolhido). */
        phone: string | null;
        /** O SMS pode ser escolhido ao ativar (celular confirmado e o SMS pronto; nunca o Superadmin). */
        sms_available: boolean;
        /** Obrigatória (Superadmin): não pode ser desativada. */
        required: boolean;
        confirmed_at: string | null;
        codes_left: number;
        /** Ativação em andamento: o QR Code (SVG) e o segredo para digitar à mão, ou o celular do SMS. */
        setup: { method: 'totp'; secret: string; uri: string; qr: string } | { method: 'sms'; phone: string } | null;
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

// Verificação em duas etapas: Ativar gera o segredo (fica na sessão) e abre o QR Code; o primeiro código ativa e mostra
// os códigos de recuperação. Desativar e gerar códigos novos pedem um código (do app ou de recuperação).
const setupOpen = ref(!!props.twoFactor.setup);
const setupForm = useForm({ code: '' });
const starting = ref(false);
watch(
    () => props.twoFactor.setup,
    (setup) => (setupOpen.value = !!setup),
);
// Com o SMS disponível, Ativar pergunta a forma; sem ele, vai direto ao app autenticador.
const chooseOpen = ref(false);
function activate() {
    if (props.twoFactor.sms_available) {
        chooseOpen.value = true;
    } else {
        startTwoFactor();
    }
}
function startTwoFactor() {
    router.post(route('settings.two-factor.start'), {}, { preserveScroll: true, onStart: () => (starting.value = true), onSuccess: () => (chooseOpen.value = false), onFinish: () => (starting.value = false) });
}
const startingSms = ref(false);
function startSms() {
    setupForm.clearErrors();
    router.post(route('settings.two-factor.sms'), {}, {
        preserveScroll: true,
        onStart: () => (startingSms.value = true),
        onSuccess: () => (chooseOpen.value = false),
        onError: (errors) => errors.code && toast(errors.code, 'error'),
        onFinish: () => (startingSms.value = false),
    });
}
function confirmTwoFactor() {
    void submitSmsCode(setupForm, 'two_factor', () => setupForm.post(route('settings.two-factor.confirm'), { preserveScroll: true, onSuccess: () => setupForm.reset() }));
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
async function copyCodes() {
    try {
        await navigator.clipboard.writeText((props.twoFactor.recovery_codes ?? []).join('\n'));
        toast('Códigos copiados.');
    } catch {
        toast('Não foi possível copiar. Selecione os códigos e copie.', 'error');
    }
}
const checkAction = ref<'disable' | 'codes' | null>(null);
const checkForm = useForm({ code: '' });
// Quem usa o SMS pede o código para confirmar (desativar ou gerar códigos novos).
const sendingCode = ref(false);
function sendCheckCode() {
    router.post(route('settings.two-factor.sms-code'), {}, {
        preserveScroll: true,
        onStart: () => (sendingCode.value = true),
        onError: (errors) => errors.code && checkForm.setError('code', errors.code),
        onFinish: () => (sendingCode.value = false),
    });
}
const checkHint = computed(() => (props.twoFactor.method === 'sms' ? 'digite o código enviado por SMS ou um código de recuperação' : 'digite o código do app autenticador ou um código de recuperação'));
function openCheck(action: 'disable' | 'codes') {
    checkForm.reset();
    checkForm.clearErrors();
    checkAction.value = action;
}
function submitCheck() {
    const options = { preserveScroll: true, onSuccess: () => ((checkAction.value = null), checkForm.reset()) };
    void submitSmsCode(checkForm, 'two_factor', () => {
        if (checkAction.value === 'disable') {
            checkForm.delete(route('settings.two-factor.destroy'), options);
        } else {
            checkForm.post(route('settings.two-factor.codes'), options);
        }
    });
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
        <UiCard title="Segurança" description="Como você entra e a sua senha.">
            <ul class="-my-3 divide-y divide-linha-tabela text-sm">
                <li class="flex flex-wrap items-center gap-x-3 gap-y-2 py-3">
                    <KeyRound :size="20" class="shrink-0 text-ink-500" />
                    <div class="min-w-[12rem] flex-1">
                        <p class="font-medium">E-mail e senha</p>
                        <p class="break-all text-ink-700">{{ props.email }}</p>
                    </div>
                    <UiButton size="sm" @click="openPassword">Alterar senha</UiButton>
                </li>
                <li v-if="logins.google" class="flex flex-wrap items-center gap-x-3 gap-y-2 py-3">
                    <GoogleIcon :size="20" class="shrink-0" />
                    <div class="min-w-[12rem] flex-1">
                        <p class="font-medium">Google</p>
                        <p class="text-ink-700">
                            {{ logins.google.email ? `Vinculado a ${logins.google.email}${logins.google.linked_at ? ` desde ${formatDate(logins.google.linked_at, false)}` : ''}.` : 'Não vinculado. Para vincular, use Continuar com o Google no login.' }}
                        </p>
                    </div>
                    <UiButton v-if="logins.google.email && !impersonating" size="sm" @click="unlinkOpen = true">Desvincular</UiButton>
                </li>
                <li v-if="logins.sms" class="flex flex-wrap items-center gap-x-3 gap-y-2 py-3">
                    <MessageSquareText :size="20" class="shrink-0 text-ink-500" />
                    <div class="min-w-[12rem] flex-1">
                        <p class="font-medium">Código por SMS</p>
                        <p class="text-ink-700">No celular confirmado <span class="tabular-nums">{{ logins.sms }}</span>: no login, use Receber código por SMS.</p>
                    </div>
                </li>
                <li class="flex flex-wrap items-center gap-x-3 gap-y-2 py-3">
                    <ShieldCheck :size="20" class="shrink-0 text-ink-500" />
                    <div class="min-w-[12rem] flex-1">
                        <p class="font-medium">Verificação em duas etapas</p>
                        <p v-if="twoFactor.enabled" class="text-ink-700">
                            Ativa{{ twoFactor.confirmed_at ? ` desde ${formatDate(twoFactor.confirmed_at, false)}` : '' }}:
                            <template v-if="twoFactor.method === 'sms'">
                                depois da senha ou do Google, o login pede o código enviado por SMS para <span class="tabular-nums">{{ twoFactor.phone }}</span>.
                            </template>
                            <template v-else>depois da senha, do Google ou do SMS, o login pede o código do app autenticador.</template>
                            {{ twoFactor.codes_left === 1 ? 'Resta 1 código de recuperação.' : `Restam ${twoFactor.codes_left} códigos de recuperação.` }}
                        </p>
                        <p v-else class="text-ink-700">
                            {{ twoFactor.required ? 'Obrigatória para o Superadmin, com o app autenticador.' : 'Desativada.' }}
                            {{
                                twoFactor.sms_available
                                    ? 'Proteja a conta com um código do app autenticador do celular (Google Authenticator, Microsoft Authenticator, 1Password) ou enviado por SMS.'
                                    : 'Proteja a conta com um código do app autenticador do celular (Google Authenticator, Microsoft Authenticator, 1Password).'
                            }}
                        </p>
                    </div>
                    <template v-if="!impersonating">
                        <template v-if="twoFactor.enabled">
                            <UiButton size="sm" @click="openCheck('codes')">Novos códigos</UiButton>
                            <UiButton v-if="!twoFactor.required" size="sm" @click="openCheck('disable')">Desativar</UiButton>
                        </template>
                        <UiButton v-else size="sm" variant="primary" :loading="starting" @click="activate">Ativar</UiButton>
                    </template>
                </li>
            </ul>
        </UiCard>

        <UiModal v-model:open="chooseOpen" title="Ativar a verificação em duas etapas" size="sm">
            <div class="space-y-2 text-sm">
                <p class="pb-2">Depois da senha ou do Google, o login vai pedir um código de 6 dígitos. Onde você quer receber?</p>
                <UiButton class="w-full justify-start" :loading="starting" @click="startTwoFactor"><ShieldCheck :size="18" />No app autenticador</UiButton>
                <UiButton class="w-full justify-start" :loading="startingSms" @click="startSms">
                    <MessageSquareText :size="18" />Por SMS para <span class="tabular-nums">{{ twoFactor.phone }}</span>
                </UiButton>
                <p class="pt-2 text-ink-700">O app autenticador funciona sem sinal e é o mais seguro. Com o SMS, a entrada só com o código por SMS deixa de valer.</p>
            </div>
            <template #footer>
                <UiButton variant="ghost" @click="chooseOpen = false">Cancelar</UiButton>
            </template>
        </UiModal>
        <UiModal v-model:open="setupOpen" title="Ativar a verificação em duas etapas" size="sm" @update:open="closeSetup">
            <form v-if="twoFactor.setup?.method === 'sms'" id="two-factor-setup" class="space-y-4 text-sm" @submit.prevent="confirmTwoFactor">
                <p>
                    Enviamos um código por SMS para <span class="tabular-nums">{{ twoFactor.setup.phone }}</span>. Digite-o para ativar.
                </p>
                <UiCodeInput id="two-factor-code" v-model="setupForm.code" required autocomplete="one-time-code" label="Código de 6 dígitos do SMS" :error="setupForm.errors.code" />
                <UiButton variant="link" class="justify-start" :loading="startingSms" @click="startSms">Reenviar código</UiButton>
            </form>
            <form v-else-if="twoFactor.setup" id="two-factor-setup" class="space-y-4 text-sm" @submit.prevent="confirmTwoFactor">
                <p>No app autenticador do celular, adicione uma conta e leia o QR Code.</p>
                <img :src="twoFactor.setup.qr" alt="QR Code da verificação em duas etapas" class="mx-auto size-48 rounded-row bg-white p-2" />
                <p class="text-ink-700">
                    Sem câmera? Digite a chave
                    <span class="font-mono tabular-nums break-all text-ink-900 select-all">{{ twoFactor.setup.secret }}</span>
                </p>
                <UiCodeInput id="two-factor-code" v-model="setupForm.code" required label="Código de 6 dígitos do app" :error="setupForm.errors.code" />
            </form>
            <template #footer>
                <UiButton variant="ghost" @click="setupOpen = false">Cancelar</UiButton>
                <UiButton variant="primary" type="submit" form="two-factor-setup" :loading="setupForm.processing" :disabled="setupForm.code.length < 6">Ativar</UiButton>
            </template>
        </UiModal>
        <UiModal v-model:open="codesOpen" title="Códigos de recuperação" size="sm" :dismissible="false">
            <div class="space-y-4 text-sm">
                <p>
                    Guarde estes códigos num lugar seguro (um gerenciador de senhas, por exemplo). Sem o celular, cada um entra uma vez no lugar do código
                    {{ twoFactor.method === 'sms' ? 'do SMS' : 'do app' }}. Eles não aparecem de novo.
                </p>
                <ul class="grid grid-cols-2 gap-2 rounded-row bg-ink-050 p-3 font-mono tabular-nums select-all">
                    <li v-for="code in twoFactor.recovery_codes ?? []" :key="code">{{ code }}</li>
                </ul>
            </div>
            <template #footer>
                <UiButton @click="copyCodes"><Copy :size="18" />Copiar</UiButton>
                <UiButton variant="primary" @click="codesOpen = false">Já guardei</UiButton>
            </template>
        </UiModal>
        <UiModal :open="checkAction !== null" :title="checkAction === 'disable' ? 'Desativar a verificação em duas etapas' : 'Gerar novos códigos de recuperação'" size="sm" @update:open="(v: boolean) => !v && (checkAction = null)">
            <form id="two-factor-check" class="space-y-4 text-sm" @submit.prevent="submitCheck">
                <p v-if="checkAction === 'disable'">O login volta a pedir só a senha, o Google ou o SMS. Para confirmar, {{ checkHint }}.</p>
                <p v-else>Os códigos de recuperação atuais deixam de valer. Para confirmar, {{ checkHint }}.</p>
                <UiInput id="two-factor-check-code" v-model="checkForm.code" label="Código" required autocomplete="one-time-code" autocapitalize="none" spellcheck="false" :error="checkForm.errors.code" />
                <UiButton v-if="twoFactor.method === 'sms'" variant="link" class="justify-start" :loading="sendingCode" @click="sendCheckCode">
                    Enviar código por SMS para <span class="tabular-nums">{{ twoFactor.phone }}</span>
                </UiButton>
            </form>
            <template #footer>
                <UiButton variant="ghost" @click="checkAction = null">Cancelar</UiButton>
                <UiButton :variant="checkAction === 'disable' ? 'danger' : 'primary'" type="submit" form="two-factor-check" :loading="checkForm.processing">{{ checkAction === 'disable' ? 'Desativar' : 'Gerar códigos' }}</UiButton>
            </template>
        </UiModal>

        <UiModal v-model:open="pwOpen" title="Alterar senha" size="sm">
            <form id="password-form" class="space-y-4" @submit.prevent="savePassword">
                <div>
                    <UiInput id="pw-current" v-model="pw.current_password" label="Senha atual" type="password" required autocomplete="current-password" :error="pw.errors.current_password" />
                    <p v-if="!impersonating" class="mt-1.5 text-xs text-ink-700">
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
                A conta Google <b>{{ logins.google?.email }}</b> deixa de entrar no {{ appName }} na hora. Para entrar, use o e-mail e a senha{{ logins.sms ? ', o código por SMS' : '' }} ou vincule de novo com Continuar com o
                Google. Se você nunca criou uma senha, crie uma antes: em Alterar senha, peça o link por e-mail.
            </p>
            <template #footer>
                <UiButton variant="ghost" @click="unlinkOpen = false">Cancelar</UiButton>
                <UiButton variant="danger" :loading="unlinking" @click="unlinkGoogle">Desvincular</UiButton>
            </template>
        </UiModal>
    </SettingsLayout>
</template>
