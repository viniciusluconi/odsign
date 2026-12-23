<script setup lang="ts">
import { computed } from 'vue';
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { Mail, Password } from '@/icons';
import AuthLayout from '@/Layouts/AuthLayout.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiTooltip from '@/Components/ui/UiTooltip.vue';
import { confirmError, passwordError, PASSWORD_MIN } from '@/lib/validation';

/**
 * Nova senha: a recuperação (token do e-mail ou do código no celular) e o link para criar a senha (`action`: convite de
 * usuário, "Enviar link para criar nova senha" e Meu perfil), com o e-mail fixo e o envio para o próprio link assinado.
 * `action` nulo: o link já foi usado ou venceu. `newEmail`: o link do e-mail de login novo, só com o endereço e o botão
 * que confirma (EmailChangeController).
 */
const props = defineProps<{ token: string; email: string; action?: string | null; invite?: boolean; newEmail?: boolean }>();
const appName = computed(() => usePage().props.app?.name ?? 'ODSign');
const creating = computed(() => props.action !== undefined);
const expired = computed(() => creating.value && !props.action);
const form = useForm({ token: props.token, email: props.email, password: '', password_confirmation: '' });
const localError = computed(() => (form.password ? passwordError(form.password) : null));
const confirmErr = computed(() => (form.password_confirmation ? confirmError(form.password, form.password_confirmation) : null));
const title = computed(() => (expired.value ? 'Este link não vale mais' : props.newEmail ? 'Confirmar e-mail' : props.invite ? 'Criar sua senha' : 'Criar nova senha'));
const subtitle = computed(() => {
    if (expired.value) return 'O link para criar a senha já foi usado ou venceu (ele vale por 7 dias).';
    return creating.value ? `Para entrar no ${appName.value} com ${props.email}.` : undefined;
});
function submit() {
    if (creating.value && props.action) form.transform((d) => (props.newEmail ? {} : { password: d.password, password_confirmation: d.password_confirmation })).post(props.action);
    else form.post(route('password.update'));
}
</script>

<template>
    <Head :title="newEmail ? 'Confirmar e-mail' : creating ? 'Criar senha' : 'Nova senha'" />
    <AuthLayout :title="title" :subtitle="subtitle">
        <template #icon><component :is="newEmail ? Mail : Password" :size="24" /></template>
        <div v-if="expired" class="space-y-4">
            <p class="ods-auth-text">Receba outro link pelo e-mail da sua conta. Se você recebeu um convite, também pode pedir um novo ao administrador da conta.</p>
            <UiButton variant="primary" block :href="route('password.request')">Receber outro link</UiButton>
        </div>
        <form v-else class="space-y-6" @submit.prevent="submit">
            <UiInput id="email" v-model="form.email" label="E-mail" type="email" autocomplete="username" required :readonly="creating" :error="form.errors.email" />
            <template v-if="!newEmail">
                <UiInput id="password" v-model="form.password" label="Nova senha" type="password" autocomplete="new-password" required :help="`Mínimo de ${PASSWORD_MIN} caracteres.`" :error="form.errors.password || localError" />
                <UiInput id="password_confirmation" v-model="form.password_confirmation" label="Confirmar senha" type="password" autocomplete="new-password" required :error="confirmErr" />
            </template>
            <UiTooltip class="w-full" :text="localError || confirmErr">
                <UiButton type="submit" variant="primary" block :loading="form.processing" :disabled="!!localError || !!confirmErr">{{ newEmail ? 'Confirmar e-mail' : creating ? 'Criar senha' : 'Salvar senha' }}</UiButton>
            </UiTooltip>
        </form>
        <template v-if="creating" #below>
            <UiButton variant="ghost" :href="route('login')">Voltar para o login</UiButton>
        </template>
    </AuthLayout>
</template>
