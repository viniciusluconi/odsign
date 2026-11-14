<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import SettingsLayout from '@/Layouts/SettingsLayout.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiSelect from '@/Components/ui/UiSelect.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiModal from '@/Components/ui/UiModal.vue';
import UiAvatar from '@/Components/ui/UiAvatar.vue';
import UiSpinner from '@/Components/ui/UiSpinner.vue';
import { Camera, KeyRound, MessageCircle, MessageSquareText, X } from '@/icons';
import GoogleIcon from '@/Components/icons/GoogleIcon.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiPhoneInput from '@/Components/ui/UiPhoneInput.vue';
import UiSwitch from '@/Components/ui/UiSwitch.vue';
import SignatureAdopt from '@/Components/SignatureAdopt.vue';
import { passwordError, PASSWORD_MIN } from '@/lib/validation';
import { formatDate } from '@/lib/format';

const props = defineProps<{
    profile: { name: string; email: string; timezone: string };
    phone: { number: string | null; formatted: string; verified: boolean; whatsapp: boolean };
    signature: { full_name: string; initials: string; type: string; image: string | null } | null;
    timezones: string[];
    communications: { whatsapp: boolean; email: boolean; since: Record<'whatsapp' | 'email', { at: string; source: string } | null>; impersonating: boolean };
    /** Formas de entrar: Google (null sem a integração e sem vínculo) e código por SMS (celular mascarado, quando vale). */
    logins: { google: { email: string | null; linked_at: string | null } | null; sms: string | null; superadmin: boolean };
}>();

// Desvincular o Google vale na hora (como revogar um token): a próxima entrada é com a senha ou um novo vínculo.
const unlinkOpen = ref(false);
const unlinking = ref(false);
function unlinkGoogle() {
    unlinking.value = true;
    router.delete(route('settings.profile.google.destroy'), { preserveScroll: true, onSuccess: () => (unlinkOpen.value = false), onFinish: () => (unlinking.value = false) });
}

// Comunicações: dicas, novidades e ofertas por canal; cada mudança fica registrada (data, origem e IP).
const comms = useForm({ whatsapp: props.communications.whatsapp, email: props.communications.email });
const sinceLabel = (c: 'whatsapp' | 'email') => {
    const s = props.communications.since[c];
    return s ? `Autorizado em ${formatDate(s.at)} (${s.source}).` : 'Desligado.';
};
const form = useForm({ ...props.profile });
const pw = useForm({ current_password: '', password: '', password_confirmation: '' });
// Sem WhatsApp da plataforma para enviar o código, o celular é editado direto (fica "não confirmado").
const phoneForm = useForm({ phone: props.phone.number ?? '' });
const pwErr = computed(() => (pw.password ? passwordError(pw.password) : null));
const sigOpen = ref(false);

// Foto de perfil: enviada assim que escolhida; o servidor recorta em quadrado e devolve a URL nova em auth.user.
const page = usePage();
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
    <SettingsLayout title="Perfil e assinatura">
        <div class="grid max-w-4xl gap-6">
            <UiCard title="Foto de perfil">
                <div class="flex flex-wrap items-center gap-6">
                    <div class="relative">
                        <button type="button" class="group relative block rounded-full" :aria-label="me?.avatar_url ? 'Trocar foto de perfil' : 'Enviar foto de perfil'" :disabled="photo.processing" @click="photoInput?.click()">
                            <UiAvatar :name="me?.name" :text="me?.initials" :src="me?.avatar_url" :color-index="me?.id" size="xl" />
                            <span class="absolute inset-0 flex items-center justify-center rounded-full bg-ink-900/50 text-white opacity-0 transition-opacity group-hover:opacity-100" :class="{ 'opacity-100': photo.processing }">
                                <UiSpinner v-if="photo.processing" size="sm" label="Enviando foto" />
                                <Camera v-else :size="24" aria-hidden="true" />
                            </span>
                        </button>
                        <button
                            v-if="me?.avatar_url && !photo.processing"
                            type="button"
                            class="absolute right-0 bottom-0 flex h-7 w-7 items-center justify-center rounded-full border-2 border-white bg-ink-900 text-white hover:bg-danger-600"
                            aria-label="Remover foto de perfil"
                            v-tooltip="'Remover foto'"
                            :disabled="removingPhoto"
                            @click="removePhoto"
                        >
                            <X :size="16" aria-hidden="true" />
                        </button>
                    </div>
                    <div class="space-y-1">
                        <p class="text-sm">Clique na foto para {{ me?.avatar_url ? 'trocá-la' : 'enviar uma' }}.</p>
                        <p class="text-xs text-ink-700">JPG, PNG ou WebP, até 5 MB. A imagem é recortada em quadrado.</p>
                        <p v-if="photo.errors.avatar" class="text-xs text-danger-600" role="alert">{{ photo.errors.avatar }}</p>
                    </div>
                    <input ref="photoInput" type="file" accept="image/jpeg,image/png,image/webp" class="hidden" aria-label="Escolher foto de perfil" @change="pickPhoto" />
                </div>
            </UiCard>
            <UiCard title="Dados pessoais">
                <form class="grid grid-cols-1 gap-4 md:grid-cols-2" @submit.prevent="form.put(route('settings.profile.update'), { preserveScroll: true })">
                    <UiInput v-model="form.name" label="Nome" required :error="form.errors.name" />
                    <UiInput v-model="form.email" label="E-mail" type="email" required :error="form.errors.email" />
                    <UiSelect v-model="form.timezone" label="Fuso horário" :options="timezones.map((t) => ({ value: t, label: t }))" />
                    <div class="flex items-end"><UiButton type="submit" variant="primary" :loading="form.processing">Salvar</UiButton></div>
                </form>
            </UiCard>
            <UiCard title="Celular (WhatsApp)">
                <div v-if="phone.whatsapp" class="flex flex-wrap items-center gap-4">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-accent-100 text-accent-600"><MessageCircle :size="20" /></span>
                    <div class="min-w-0 flex-1">
                        <p class="flex flex-wrap items-center gap-2 text-sm font-medium tabular-nums">
                            {{ phone.formatted || 'Nenhum celular cadastrado' }}
                            <UiBadge v-if="phone.number" :tone="phone.verified ? 'success' : 'warning'">{{ phone.verified ? 'Confirmado' : 'Não confirmado' }}</UiBadge>
                        </p>
                        <p class="text-xs text-ink-700">Usado para códigos de verificação e para recuperar a senha pelo WhatsApp. Trocar o número pede um código enviado ao novo número.</p>
                    </div>
                    <UiButton variant="secondary" :href="route('phone.show')">{{ !phone.number ? 'Adicionar celular' : phone.verified ? 'Alterar número' : 'Confirmar número' }}</UiButton>
                </div>
                <form v-else class="flex flex-wrap items-end gap-3" @submit.prevent="phoneForm.put(route('settings.phone.update'), { preserveScroll: true })">
                    <UiPhoneInput v-model="phoneForm.phone" label="Celular" class="min-w-[260px] flex-1" :error="phoneForm.errors.phone" help="A confirmação pelo WhatsApp fica disponível quando a plataforma ativar o envio de códigos." />
                    <UiButton type="submit" variant="primary" :loading="phoneForm.processing">Salvar</UiButton>
                </form>
            </UiCard>
            <UiCard title="Comunicações">
                <form class="space-y-4" @submit.prevent="comms.put(route('settings.communications.update'), { preserveScroll: true })">
                    <p class="text-sm text-ink-700">Dicas, novidades e ofertas do {{ page.props.app.name }}. As mensagens da sua conta (como pagamentos e o plano) continuam chegando mesmo desligadas.</p>
                    <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                        <UiSwitch v-model="comms.whatsapp" :disabled="communications.impersonating" label="Pelo WhatsApp" :description="sinceLabel('whatsapp')" />
                        <UiSwitch v-model="comms.email" :disabled="communications.impersonating" label="Por e-mail" :description="sinceLabel('email')" />
                    </div>
                    <p v-if="communications.impersonating" class="text-xs text-warning-600">O aceite é da própria pessoa: não dá para alterar no "acessar como".</p>
                    <UiButton v-else type="submit" variant="primary" :loading="comms.processing" :disabled="!comms.isDirty">Salvar preferências</UiButton>
                </form>
            </UiCard>
            <UiCard title="Assinatura">
                <div class="flex flex-wrap items-center gap-6">
                    <div class="flex h-24 min-w-[260px] items-center border-l-2 border-accent-600 pl-4">
                        <img v-if="signature?.image" :src="signature.image" alt="Sua assinatura" class="max-h-20" />
                        <span v-else class="text-sm text-ink-700">Nenhuma assinatura salva. Ela será criada na primeira vez que você assinar.</span>
                    </div>
                    <UiButton variant="secondary" @click="sigOpen = true">{{ signature ? 'Alterar assinatura' : 'Criar assinatura' }}</UiButton>
                </div>
            </UiCard>
            <UiCard title="Formas de entrar">
                <ul class="divide-y divide-ink-100 text-sm">
                    <li class="flex flex-wrap items-center gap-3 pb-3">
                        <KeyRound :size="20" class="shrink-0 text-ink-500" />
                        <div class="min-w-[12rem] flex-1"><p class="font-medium">E-mail e senha</p><p class="text-ink-700">{{ profile.email }}</p></div>
                    </li>
                    <li v-if="logins.google" class="flex flex-wrap items-center gap-3 py-3">
                        <GoogleIcon :size="20" class="shrink-0" />
                        <div class="min-w-[12rem] flex-1">
                            <p class="font-medium">Google</p>
                            <p class="text-ink-700">{{ logins.google.email ? `Vinculado a ${logins.google.email}${logins.google.linked_at ? ` desde ${formatDate(logins.google.linked_at)}` : ''}.` : 'Não vinculado. Use Continuar com o Google no login para vincular.' }}</p>
                        </div>
                        <UiButton v-if="logins.google.email && !communications.impersonating" variant="secondary" size="sm" @click="unlinkOpen = true">Desvincular</UiButton>
                    </li>
                    <li v-if="logins.sms" class="flex flex-wrap items-center gap-3 py-3">
                        <MessageSquareText :size="20" class="shrink-0 text-ink-500" />
                        <div class="min-w-[12rem] flex-1"><p class="font-medium">Código por SMS</p><p class="text-ink-700">No celular confirmado {{ logins.sms }}, pelo Receber código por SMS do login.</p></div>
                    </li>
                </ul>
                <p v-if="logins.superadmin" class="mt-3 text-xs text-ink-700">O Superadmin entra só com e-mail e senha.</p>
            </UiCard>
            <UiCard title="Senha">
                <form class="grid grid-cols-1 gap-4 md:grid-cols-3" @submit.prevent="pw.put(route('settings.password.update'), { preserveScroll: true, onSuccess: () => pw.reset() })">
                    <UiInput v-model="pw.current_password" label="Senha atual" type="password" required :error="pw.errors.current_password" />
                    <UiInput v-model="pw.password" label="Nova senha" type="password" required :help="`Mínimo de ${PASSWORD_MIN} caracteres.`" :error="pw.errors.password || pwErr" />
                    <UiInput v-model="pw.password_confirmation" label="Confirmar" type="password" required />
                    <div><UiButton type="submit" variant="primary" :loading="pw.processing" :disabled="!!pwErr">Alterar senha</UiButton></div>
                </form>
            </UiCard>
        </div>
        <UiModal v-model:open="unlinkOpen" title="Desvincular o Google" size="sm">
            <p class="text-sm">A conta Google <b>{{ logins.google?.email }}</b> deixa de entrar no {{ page.props.app.name }} na hora. Para entrar, use o e-mail e a senha{{ logins.sms ? ', o código por SMS' : '' }} ou vincule de novo com Continuar com o Google. Se você nunca criou uma senha, crie uma em Esqueci minha senha, no login.</p>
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
