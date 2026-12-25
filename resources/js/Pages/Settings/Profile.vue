<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import SettingsLayout from '@/Layouts/SettingsLayout.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiSelect from '@/Components/ui/UiSelect.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiAvatar from '@/Components/ui/UiAvatar.vue';
import UiSpinner from '@/Components/ui/UiSpinner.vue';
import { Camera } from '@/icons';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiPhoneInput from '@/Components/ui/UiPhoneInput.vue';
import UiSwitch from '@/Components/ui/UiSwitch.vue';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiModal from '@/Components/ui/UiModal.vue';
import UiCodeInput from '@/Components/ui/UiCodeInput.vue';
import { phoneFieldValue } from '@/lib/phone';

/**
 * Meu perfil, em três cartões: Dados pessoais (com a foto), Celular e Medição de anúncios (salva na hora). A
 * assinatura e a segurança (formas de entrar e a senha) têm páginas próprias em Configurações (Signature, Security).
 * Formulário salva no rodapé do cartão; configuração em linha de resumo tem a ação à direita.
 */
const props = defineProps<{
    profile: { name: string; email: string; timezone: string };
    /** Troca do e-mail de login: o endereço novo pendente (só vale depois do código enviado a ele). */
    emailChange: { pending: string | null };
    phone: { number: string | null; formatted: string; verified: boolean; whatsapp: boolean };
    timezones: string[];
    /** Medição de anúncios (envio das conversões ao Google Ads): null quando ela não está ligada para a pessoa ver. */
    ads: boolean | null;
    impersonating: boolean;
}>();

const page = usePage();

const adTracking = useForm({ enabled: !!props.ads });
/** Salva na hora; a escolha que não foi salva (sem internet) volta. */
function saveAdTracking(enabled: boolean) {
    const before = adTracking.enabled;
    let saved = false;
    adTracking.enabled = enabled;
    adTracking.put(route('settings.ad-tracking.update'), { preserveScroll: true, onSuccess: () => (saved = true), onFinish: () => saved || (adTracking.enabled = before) });
}

const form = useForm({ name: props.profile.name, timezone: props.profile.timezone });
function saveProfile() {
    form.put(route('settings.profile.update'), { preserveScroll: true });
}

// Alterar e-mail (03/12/2026): janela com o novo e-mail e a senha atual; depois, o código de 6 dígitos enviado ao
// endereço novo. O e-mail atual não recebe aviso. No "acessar como", o botão não aparece.
const emailOpen = ref(false);
const emailStep = ref<'request' | 'code'>('request');
const emailForm = useForm({ email: '', current_password: '' });
const codeForm = useForm({ code: '' });
function openEmail(step: 'request' | 'code' = 'request') {
    emailForm.reset();
    emailForm.clearErrors();
    codeForm.reset();
    codeForm.clearErrors();
    emailStep.value = step;
    emailOpen.value = true;
}
function requestEmail() {
    emailForm.post(route('settings.profile.email.request'), {
        preserveScroll: true,
        onSuccess: () => {
            emailStep.value = 'code';
            codeForm.reset();
        },
    });
}
function confirmEmail() {
    codeForm.post(route('settings.profile.email.confirm'), {
        preserveScroll: true,
        onSuccess: () => {
            emailOpen.value = false;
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

// Sem WhatsApp da plataforma para enviar o código, o celular é editado direto (fica "não confirmado").
const phoneForm = useForm({ phone: phoneFieldValue(props.phone.number) });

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
</script>

<template>
    <Head title="Meu perfil" />
    <SettingsLayout title="Meu perfil">
        <div class="grid grid-cols-1 gap-6">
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
                            <span class="absolute inset-0 flex items-center justify-center rounded-full bg-nanquim/50 text-white opacity-0 transition-opacity group-hover:opacity-100" :class="{ 'opacity-100': photo.processing }">
                                <UiSpinner v-if="photo.processing" size="sm" label="Enviando foto" />
                                <Camera v-else :size="24" aria-hidden="true" />
                            </span>
                        </button>
                        <div class="min-w-0 space-y-2 xl:text-center">
                            <div class="flex flex-wrap gap-2 xl:justify-center">
                                <UiButton size="sm" :disabled="photo.processing" @click="photoInput?.click()">{{ me?.avatar_url ? 'Trocar foto' : 'Enviar foto' }}</UiButton>
                                <UiButton v-if="me?.avatar_url" size="sm" variant="ghost" :loading="removingPhoto" :disabled="photo.processing" @click="removePhoto">Remover</UiButton>
                            </div>
                            <p v-if="photo.errors.avatar" class="text-xs text-danger-600" role="alert">{{ photo.errors.avatar }}</p>
                        </div>
                        <input ref="photoInput" type="file" accept="image/jpeg,image/png,image/webp" class="hidden" aria-label="Escolher foto de perfil" @change="pickPhoto" />
                    </div>
                    <form id="profile-form" class="grid grid-cols-1 content-start gap-x-4 gap-y-6 sm:grid-cols-2" @submit.prevent="saveProfile">
                        <UiInput id="profile-name" v-model="form.name" label="Nome" required autocomplete="name" :error="form.errors.name" />
                        <div>
                            <UiInput id="profile-email" :model-value="profile.email" label="E-mail" type="email" readonly :help="impersonating ? 'O e-mail de login é da própria pessoa: não dá para alterar no “acessar como”.' : 'Também é o seu login.'" />
                            <UiButton v-if="!impersonating" size="sm" class="mt-2" @click="openEmail()">Alterar e-mail</UiButton>
                        </div>
                        <UiSelect id="profile-timezone" v-model="form.timezone" label="Fuso horário" :options="timezoneOptions" help="Usado na trilha e na data dos documentos. As telas seguem o horário de Brasília." :error="form.errors.timezone" />
                        <div v-if="emailChange.pending" class="sm:col-span-2">
                            <UiAlert tone="info">
                                Aguardando a confirmação de <b class="break-all">{{ emailChange.pending }}</b>: o e-mail de login muda quando você digitar o código enviado a ele.
                                <template v-if="!impersonating" #action>
                                    <UiButton variant="ghost" :loading="cancelingEmail" @click="cancelEmailChange">Cancelar troca</UiButton>
                                    <UiButton variant="ghost" @click="openEmail('code')">Digitar código</UiButton>
                                </template>
                            </UiAlert>
                        </div>
                    </form>
                </div>
                <template #footer><UiButton type="submit" form="profile-form" variant="primary" :loading="form.processing">Salvar</UiButton></template>
            </UiCard>

            <!-- Celular e Medição de anúncios lado a lado; um embaixo do outro em telas menores. -->
            <div class="grid grid-cols-1 gap-6" :class="{ 'lg:grid-cols-2': ads !== null }">
            <UiCard title="Celular (WhatsApp)" class="h-full" description="Para os códigos de verificação e para recuperar a senha.">
                <div v-if="phone.whatsapp" class="flex flex-wrap items-center gap-x-4 gap-y-3">
                    <div class="min-w-[12rem] flex-1">
                        <p v-if="phone.number" class="flex flex-wrap items-center gap-2 text-sm font-medium">
                            {{ phone.formatted }}
                            <UiBadge :tone="phone.verified ? 'success' : 'warning'">{{ phone.verified ? 'Confirmado' : 'Não confirmado' }}</UiBadge>
                        </p>
                        <p v-else class="text-sm text-on-surface-variant">Nenhum celular cadastrado.</p>
                        <p class="mt-1 text-xs text-on-surface-variant">
                            {{ !phone.number ? 'O número é confirmado com um código enviado a ele.' : phone.verified ? 'Trocar o número pede um código enviado ao novo número.' : 'Confirme o número com um código enviado a ele.' }}
                        </p>
                    </div>
                    <UiButton v-if="!impersonating" :href="route('phone.show', phone.verified ? {} : { voltar: 'perfil' })">{{ !phone.number ? 'Adicionar celular' : phone.verified ? 'Alterar número' : 'Confirmar número' }}</UiButton>
                </div>
                <form v-else id="phone-form" @submit.prevent="phoneForm.put(route('settings.phone.update'), { preserveScroll: true })">
                    <div class="max-w-sm">
                        <UiPhoneInput
                            id="profile-phone"
                            v-model="phoneForm.phone"
                            label="Celular"
                            :disabled="impersonating"
                            :error="phoneForm.errors.phone"
                            :help="impersonating ? 'O celular é da própria pessoa: não dá para alterar no “acessar como”.' : 'A confirmação pelo WhatsApp fica disponível quando a plataforma ativar o envio de códigos.'"
                        />
                    </div>
                </form>
                <template v-if="!phone.whatsapp && !impersonating" #footer><UiButton type="submit" form="phone-form" variant="primary" :loading="phoneForm.processing">Salvar</UiButton></template>
            </UiCard>

            <!-- Oposição ao envio das conversões ao Google Ads (Política de privacidade, seção 13): vale para a conta. -->
            <UiCard v-if="ads !== null" title="Medição de anúncios" class="h-full">
                <UiSwitch
                    :model-value="adTracking.enabled"
                    :disabled="impersonating || adTracking.processing"
                    label="Informar ao Google"
                    description="Informar ao Google que o anúncio que trouxe você virou cadastro ou pagamento (só o código do clique, sem nome, e-mail ou celular)."
                    @update:model-value="(v) => saveAdTracking(!!v)"
                />
                <p v-if="impersonating" class="mt-4 text-xs text-warning-600">A escolha é da própria pessoa: não dá para alterar no "acessar como".</p>
            </UiCard>
            </div>
        </div>
        <UiModal v-model:open="emailOpen" title="Alterar e-mail" size="sm">
            <form v-if="emailStep === 'request'" id="email-change-form" class="space-y-6" @submit.prevent="requestEmail">
                <p class="text-sm text-on-surface-variant">Enviaremos um código para o novo e-mail. O login só muda depois que você digitar o código.</p>
                <UiInput id="email-change-email" v-model="emailForm.email" label="Novo e-mail" type="email" required autocomplete="email" :error="emailForm.errors.email" />
                <UiInput id="email-change-password" v-model="emailForm.current_password" label="Senha atual" type="password" required autocomplete="current-password" :error="emailForm.errors.current_password" />
            </form>
            <form v-else id="email-change-code" class="space-y-6" @submit.prevent="confirmEmail">
                <p class="text-sm text-on-surface-variant">
                    Digite o código enviado para <b class="break-all text-on-surface">{{ emailForm.email || emailChange.pending }}</b>.
                </p>
                <UiCodeInput id="email-change-code-input" v-model="codeForm.code" required autofocus :error="codeForm.errors.code" />
                <UiButton variant="link" class="justify-start" @click="emailStep = 'request'">Não recebeu? Pedir outro código</UiButton>
            </form>
            <template #footer>
                <UiButton variant="ghost" @click="emailOpen = false">Cancelar</UiButton>
                <UiButton v-if="emailStep === 'request'" variant="primary" type="submit" form="email-change-form" :loading="emailForm.processing">Enviar código</UiButton>
                <UiButton v-else variant="primary" type="submit" form="email-change-code" :loading="codeForm.processing" :disabled="codeForm.code.length < 6">Confirmar</UiButton>
            </template>
        </UiModal>
    </SettingsLayout>
</template>
