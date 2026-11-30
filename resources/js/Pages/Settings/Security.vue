<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import SettingsLayout from '@/Layouts/SettingsLayout.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiModal from '@/Components/ui/UiModal.vue';
import { KeyRound, MessageSquareText } from '@/icons';
import GoogleIcon from '@/Components/icons/GoogleIcon.vue';
import { passwordError, PASSWORD_MIN } from '@/lib/validation';
import { formatDate } from '@/lib/format';

/** Segurança: as formas de entrar (e-mail e senha, Google, código por SMS) e a senha, trocada numa janela. */
const props = defineProps<{
    email: string;
    impersonating: boolean;
    /** Formas de entrar: Google (null sem a integração e sem vínculo) e código por SMS (celular mascarado, quando vale). */
    logins: { google: { email: string | null; linked_at: string | null } | null; sms: string | null; superadmin: boolean };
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
            </ul>
            <p v-if="logins.superadmin" class="mt-4 text-xs text-ink-700">O Superadmin entra só com e-mail e senha.</p>
        </UiCard>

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
