<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import SettingsLayout from '@/Layouts/SettingsLayout.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiSelect from '@/Components/ui/UiSelect.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiModal from '@/Components/ui/UiModal.vue';
import UiAvatar from '@/Components/ui/UiAvatar.vue';
import UiSpinner from '@/Components/ui/UiSpinner.vue';
import { Camera, KeyRound, MessageSquareText } from '@/icons';
import GoogleIcon from '@/Components/icons/GoogleIcon.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiPhoneInput from '@/Components/ui/UiPhoneInput.vue';
import UiSwitch from '@/Components/ui/UiSwitch.vue';
import UiAlert from '@/Components/ui/UiAlert.vue';
import SignatureAdopt from '@/Components/SignatureAdopt.vue';
import { passwordError, PASSWORD_MIN } from '@/lib/validation';
import { formatDate, formatDateTime } from '@/lib/format';

/**
 * Meu perfil, em cinco cartões: Dados pessoais (com a foto), Celular, Assinatura, Segurança (formas de entrar e a senha,
 * trocada numa janela) e Comunicações (salvas na hora, a cada mudança). Formulário salva no rodapé do cartão; configuração
 * em linha de resumo tem a ação à direita.
 */
const props = defineProps<{
    profile: { name: string; email: string; timezone: string };
    /** Troca do e-mail de login: o endereço novo pendente (só vale depois do link enviado a ele) e a senha confirmada há pouco. */
    emailChange: { pending: string | null; passwordFresh: boolean };
    phone: { number: string | null; formatted: string; verified: boolean; whatsapp: boolean };
    signature: { full_name: string; initials: string; type: string; image: string | null } | null;
    timezones: string[];
    /** ads: a medição de anúncios (envio das conversões às plataformas), null quando nenhuma está ligada para a pessoa ver. */
    communications: { whatsapp: boolean; email: boolean; since: Record<'whatsapp' | 'email', { at: string; source: string } | null>; impersonating: boolean; ads: boolean | null };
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

// Comunicações: dicas, novidades e ofertas por canal, salvas a cada mudança (cada mudança fica registrada: data, origem e
// IP). Uma gravação por vez: a mudança feita durante uma gravação sai logo depois dela, com o estado final. O WhatsApp
// fica ligado até a pessoa pedir para parar; o e-mail, só com o aceite.
const comms = useForm({ whatsapp: props.communications.whatsapp, email: props.communications.email, ads: props.communications.ads });
const sinceLabel = (c: 'whatsapp' | 'email') => {
    const s = props.communications.since[c];
    if (s) return `Autorizado em ${formatDateTime(s.at)} (${s.source}).`;
    return c === 'whatsapp' && props.communications.whatsapp ? 'Ligado. Para parar, desligue aqui ou responda SAIR no WhatsApp.' : 'Desligado.';
};
let commsAgain = false;
function saveComms() {
    if (comms.processing) {
        commsAgain = true;
        return;
    }
    comms.put(route('settings.communications.update'), {
        preserveScroll: true,
        onFinish: () => {
            if (!commsAgain) return;
            commsAgain = false;
            saveComms();
        },
    });
}
watch(() => [comms.whatsapp, comms.email, comms.ads], saveComms);

const form = useForm({ ...props.profile, current_password: '' });
// Trocar o e-mail de login pede a senha atual (a não ser que tenha sido confirmada há pouco) e só vale depois do link
// enviado ao endereço novo; no "acessar como", o campo fica travado. Só maiúsculas e minúsculas trocam na hora.
const emailChanging = computed(() => form.email.trim().toLowerCase() !== props.profile.email.toLowerCase());
const askPassword = computed(() => emailChanging.value && !props.emailChange.passwordFresh);
function saveProfile() {
    form.put(route('settings.profile.update'), {
        preserveScroll: true,
        onSuccess: () => {
            form.email = props.profile.email;
            form.current_password = '';
        },
    });
}
const cancelingEmail = ref(false);
function cancelEmailChange() {
    router.delete(route('settings.profile.email.cancel'), { preserveScroll: true, onStart: () => (cancelingEmail.value = true), onFinish: () => (cancelingEmail.value = false) });
}
// Fuso horário: o valor enviado continua o identificador (America/Sao_Paulo); na tela, o nome do lugar e o deslocamento.
const TZ_NAMES: Record<string, string> = {
    'America/Sao_Paulo': 'Horário de Brasília',
    'America/Manaus': 'Manaus, Amazonas',
    'America/Belem': 'Belém, Pará e Amapá',
    'America/Fortaleza': 'Fortaleza',
    'America/Recife': 'Recife',
    'America/Cuiaba': 'Cuiabá, Mato Grosso',
    'America/Rio_Branco': 'Rio Branco, Acre',
    'America/Noronha': 'Fernando de Noronha',
    UTC: 'UTC, tempo universal',
    'Europe/Lisbon': 'Lisboa, Portugal',
};
function tzOffset(tz: string): string | null {
    try {
        return new Intl.DateTimeFormat('pt-BR', { timeZone: tz, timeZoneName: 'shortOffset' }).formatToParts(new Date()).find((p) => p.type === 'timeZoneName')?.value ?? null;
    } catch {
        return null;
    }
}
function tzLabel(tz: string): string {
    const name = TZ_NAMES[tz] ?? (tz.split('/').pop() ?? tz).replace(/_/g, ' ');
    const offset = tz === 'UTC' ? null : tzOffset(tz);
    return offset ? `${name} (${offset})` : name;
}
const timezoneOptions = computed(() => props.timezones.map((t) => ({ value: t, label: tzLabel(t) })));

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

// Sem WhatsApp da plataforma para enviar o código, o celular é editado direto (fica "não confirmado").
const phoneForm = useForm({ phone: props.phone.number ?? '' });
const sigOpen = ref(false);

// Foto de perfil: enviada assim que escolhida; o servidor recorta em quadrado e devolve a URL nova em auth.user.
const me = computed(() => page.props.auth.user);
const photoInput = ref<HTMLInputElement | null>(null);
const photo = useForm<{ avatar: File | null }>({ avatar: null });
function pickPhoto(e: Event) {
    const file = (e.target as HTMLInputElement).files?.[0];
    (e.target as HTMLInputElement).value = '';
    if (!file) return;
    photo.avatar = file;
    photo.post(route('settings.avatar.store'), { preserveScroll: true, forceFormData: true, onFinish: () => photo.reset() });
}
const removingPhoto = ref(false);
function removePhoto() {
    removingPhoto.value = true;
    router.delete(route('settings.avatar.destroy'), { preserveScroll: true, onFinish: () => (removingPhoto.value = false) });
}
const adopter = ref<InstanceType<typeof SignatureAdopt> | null>(null);
const saving = ref(false);
async function saveSignature() {
    const s = await adopter.value?.produce();
    if (!s) return;
    saving.value = true;
    router.post(route('settings.signature.save'), { ...s } as Record<string, any>, { preserveScroll: true, onSuccess: () => (sigOpen.value = false), onFinish: () => (saving.value = false) });
}
</script>

<template>
    <Head title="Perfil" />
    <SettingsLayout title="Perfil e assinatura" width="max-w-4xl">
        <div class="grid max-w-4xl grid-cols-1 gap-6">
            <UiCard title="Dados pessoais">
                <div class="grid grid-cols-1 gap-6 xl:grid-cols-[auto_minmax(0,1fr)] xl:gap-8">
                    <!-- Foto: enviada na hora, fora do formulário (clique na foto ou em Trocar foto); ao lado dos campos só em telas largas. -->
                    <div class="flex items-center gap-4 xl:flex-col xl:gap-3">
                        <button
                            type="button"
                            class="group relative block shrink-0 rounded-full"
                            :aria-label="me?.avatar_url ? 'Trocar foto de perfil' : 'Enviar foto de perfil'"
                            :disabled="photo.processing"
                            @click="photoInput?.click()"
                        >
                            <UiAvatar :name="me?.name" :text="me?.initials" :src="me?.avatar_url" :color-index="me?.id" size="xl" />
                            <span class="absolute inset-0 flex items-center justify-center rounded-full bg-ink-900/50 text-white opacity-0 transition-opacity group-hover:opacity-100" :class="{ 'opacity-100': photo.processing }">
                                <UiSpinner v-if="photo.processing" size="sm" label="Enviando foto" />
                                <Camera v-else :size="24" aria-hidden="true" />
                            </span>
                        </button>
                        <div class="min-w-0 space-y-2 xl:text-center">
                            <div class="flex flex-wrap gap-2 xl:justify-center">
                                <UiButton size="sm" :disabled="photo.processing" @click="photoInput?.click()">{{ me?.avatar_url ? 'Trocar foto' : 'Enviar foto' }}</UiButton>
                                <UiButton v-if="me?.avatar_url" size="sm" variant="ghost" :loading="removingPhoto" :disabled="photo.processing" @click="removePhoto">Remover</UiButton>
                            </div>
                            <p class="text-xs text-ink-700">JPG, PNG ou WebP, até 5 MB.</p>
                            <p v-if="photo.errors.avatar" class="text-xs text-danger-600" role="alert">{{ photo.errors.avatar }}</p>
                        </div>
                        <input ref="photoInput" type="file" accept="image/jpeg,image/png,image/webp" class="hidden" aria-label="Escolher foto de perfil" @change="pickPhoto" />
                    </div>
                    <form id="profile-form" class="grid grid-cols-1 content-start gap-4 sm:grid-cols-2" @submit.prevent="saveProfile">
                        <UiInput id="profile-name" v-model="form.name" label="Nome" required autocomplete="name" :error="form.errors.name" />
                        <UiInput
                            id="profile-email"
                            v-model="form.email"
                            label="E-mail"
                            type="email"
                            required
                            autocomplete="email"
                            :disabled="communications.impersonating"
                            :help="communications.impersonating ? 'O e-mail de login é da própria pessoa: não dá para alterar no “acessar como”.' : emailChanging ? 'O novo e-mail só vale depois do link que enviaremos a ele.' : 'Também é o seu login.'"
                            :error="form.errors.email"
                        />
                        <UiInput
                            v-if="askPassword"
                            id="profile-current-password"
                            v-model="form.current_password"
                            label="Senha atual"
                            type="password"
                            required
                            autocomplete="current-password"
                            help="Para trocar o e-mail de login, confirme com a sua senha."
                            :error="form.errors.current_password"
                        />
                        <UiSelect id="profile-timezone" v-model="form.timezone" label="Fuso horário" :options="timezoneOptions" help="Vale para as datas dos documentos que você envia." :error="form.errors.timezone" />
                        <div v-if="emailChange.pending" class="sm:col-span-2">
                            <UiAlert tone="info">
                                <p>
                                    Aguardando a confirmação de <b class="break-all">{{ emailChange.pending }}</b>: o e-mail de login muda quando você abrir o link enviado a ele.
                                    <button v-if="!communications.impersonating" type="button" class="font-medium text-accent-600 hover:underline" :disabled="cancelingEmail" @click="cancelEmailChange">Cancelar troca</button>
                                </p>
                            </UiAlert>
                        </div>
                    </form>
                </div>
                <template #footer><UiButton type="submit" form="profile-form" variant="primary" :loading="form.processing">Salvar</UiButton></template>
            </UiCard>

            <UiCard title="Celular (WhatsApp)" description="Para os códigos de verificação e para recuperar a senha.">
                <div v-if="phone.whatsapp" class="flex flex-wrap items-center gap-x-4 gap-y-3">
                    <div class="min-w-[12rem] flex-1">
                        <p v-if="phone.number" class="flex flex-wrap items-center gap-2 text-sm font-medium tabular-nums">
                            {{ phone.formatted }}
                            <UiBadge :tone="phone.verified ? 'success' : 'warning'">{{ phone.verified ? 'Confirmado' : 'Não confirmado' }}</UiBadge>
                        </p>
                        <p v-else class="text-sm text-ink-700">Nenhum celular cadastrado.</p>
                        <p class="mt-1 text-xs text-ink-700">
                            {{ !phone.number ? 'O número é confirmado com um código enviado a ele.' : phone.verified ? 'Trocar o número pede um código enviado ao novo número.' : 'Confirme o número com um código enviado a ele.' }}
                        </p>
                    </div>
                    <UiButton v-if="!communications.impersonating" :href="route('phone.show')">{{ !phone.number ? 'Adicionar celular' : phone.verified ? 'Alterar número' : 'Confirmar número' }}</UiButton>
                </div>
                <form v-else id="phone-form" @submit.prevent="phoneForm.put(route('settings.phone.update'), { preserveScroll: true })">
                    <div class="max-w-sm">
                        <UiPhoneInput
                            id="profile-phone"
                            v-model="phoneForm.phone"
                            label="Celular"
                            :disabled="communications.impersonating"
                            :error="phoneForm.errors.phone"
                            :help="communications.impersonating ? 'O celular é da própria pessoa: não dá para alterar no “acessar como”.' : 'A confirmação pelo WhatsApp fica disponível quando a plataforma ativar o envio de códigos.'"
                        />
                    </div>
                </form>
                <template v-if="!phone.whatsapp && !communications.impersonating" #footer><UiButton type="submit" form="phone-form" variant="primary" :loading="phoneForm.processing">Salvar</UiButton></template>
            </UiCard>

            <UiCard title="Assinatura" description="Usada nos documentos que você assina.">
                <div class="flex flex-wrap items-center gap-x-6 gap-y-4">
                    <div class="flex h-24 min-w-[12rem] flex-1 items-center border-l-2 border-accent-600 pl-4">
                        <img v-if="signature?.image" :src="signature.image" alt="Sua assinatura" class="max-h-20 max-w-full object-contain object-left" />
                        <span v-else class="text-sm text-ink-700">Nenhuma assinatura salva. Ela é criada na primeira vez que você assina.</span>
                    </div>
                    <UiButton @click="sigOpen = true">{{ signature ? 'Alterar assinatura' : 'Criar assinatura' }}</UiButton>
                </div>
            </UiCard>

            <UiCard title="Segurança" description="Como você entra e a sua senha.">
                <ul class="-my-3 divide-y divide-linha-tabela text-sm">
                    <li class="flex flex-wrap items-center gap-x-3 gap-y-2 py-3">
                        <KeyRound :size="20" class="shrink-0 text-ink-500" />
                        <div class="min-w-[12rem] flex-1">
                            <p class="font-medium">E-mail e senha</p>
                            <p class="break-all text-ink-700">{{ profile.email }}</p>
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
                        <UiButton v-if="logins.google.email && !communications.impersonating" size="sm" @click="unlinkOpen = true">Desvincular</UiButton>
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

            <UiCard title="Comunicações" :description="`Dicas, novidades e ofertas do ${appName}.`">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <UiSwitch v-model="comms.whatsapp" :disabled="communications.impersonating" label="Pelo WhatsApp" :description="sinceLabel('whatsapp')" />
                    <UiSwitch v-model="comms.email" :disabled="communications.impersonating" label="Por e-mail" :description="sinceLabel('email')" />
                    <!-- Oposição ao envio das conversões às plataformas de anúncio (Política de privacidade, seção 13): vale para a conta. -->
                    <UiSwitch
                        v-if="communications.ads !== null"
                        :model-value="!!comms.ads"
                        :disabled="communications.impersonating"
                        label="Medição de anúncios"
                        description="Informar ao Google, à Meta e à Microsoft que o anúncio que trouxe você virou cadastro ou pagamento (e-mail e celular só em código)."
                        @update:model-value="(v) => (comms.ads = !!v)"
                    />
                </div>
                <p v-if="communications.impersonating" class="mt-4 text-xs text-warning-600">O aceite é da própria pessoa: não dá para alterar no "acessar como".</p>
                <p v-else class="mt-4 text-xs text-ink-700">Cada mudança é salva na hora. As mensagens da sua conta, como pagamentos e o plano, continuam chegando mesmo desligadas.</p>
            </UiCard>
        </div>

        <UiModal v-model:open="pwOpen" title="Alterar senha" size="sm">
            <form id="password-form" class="space-y-4" @submit.prevent="savePassword">
                <div>
                    <UiInput id="pw-current" v-model="pw.current_password" label="Senha atual" type="password" required autocomplete="current-password" :error="pw.errors.current_password" />
                    <p v-if="!communications.impersonating" class="mt-1.5 text-xs text-ink-700">
                        Não sabe a senha atual?
                        <button type="button" class="text-left font-medium text-accent-600 hover:underline disabled:opacity-40" :disabled="linkSending" @click="sendPasswordLink">Receba um link por e-mail para criar uma nova</button>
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
        <UiModal v-model:open="sigOpen" title="Sua assinatura" size="lg">
            <SignatureAdopt ref="adopter" :name="signature?.full_name || profile.name" :initials="signature?.initials" />
            <template #footer><UiButton variant="ghost" @click="sigOpen = false">Cancelar</UiButton><UiButton variant="primary" :loading="saving" @click="saveSignature">Salvar assinatura</UiButton></template>
        </UiModal>
    </SettingsLayout>
</template>
