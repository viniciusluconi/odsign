<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import SuperadminLayout from '@/Layouts/SuperadminLayout.vue';
import PageTabs from '@/Components/Superadmin/PageTabs.vue';
import LogoUpload from '@/Components/Superadmin/LogoUpload.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import UiField from '@/Components/ui/UiField.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiSwitch from '@/Components/ui/UiSwitch.vue';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiCopyField from '@/Components/ui/UiCopyField.vue';
import { Eye } from '@/icons';
import { useFeature } from '@/composables/useFeature';
import { settingsTabs } from '@/Components/Superadmin/settingsTabs';

interface Settings {
    app_name: string;
    mail_from_address: string | null;
    mail_from_name: string | null;
    mail_contact_url: string | null;
    mail_support_url: string | null;
    mail_report_url: string | null;
    logo_url: string | null;
    superadmin_logo_url: string | null;
    favicon_url: string | null;
    superadmin_favicon_url: string | null;
    signup_enabled: boolean;
    signup_terms_url: string | null;
    signup_privacy_url: string | null;
}
interface SignupInfo { url: string; default_plan: string | null; issues: string[] }
interface DraftPage {
    key: string;
    title: string;
    path: string;
    published: boolean;
    preview: string;
}
const props = defineProps<{ settings: Settings; signup: SignupInfo; drafts: DraftPage[] }>();

// Páginas novas do site: nascem em rascunho (fora do ar e do sitemap); o link de prévia mostra a página para revisar.
const publishing = ref<string | null>(null);
function publish(d: DraftPage, on: boolean) {
    router.put(route('superadmin.settings.drafts'), { key: d.key, published: on }, { preserveScroll: true, onStart: () => (publishing.value = d.key), onFinish: () => (publishing.value = null) });
}
const { has } = useFeature();

const blank = { logo: null, remove_logo: false, superadmin_logo: null, remove_superadmin_logo: false, favicon: null, remove_favicon: false, superadmin_favicon: null, remove_superadmin_favicon: false };
const form = useForm<{
    app_name: string;
    mail_from_address: string | null;
    mail_from_name: string | null;
    mail_contact_url: string | null;
    mail_support_url: string | null;
    mail_report_url: string | null;
    logo: File | null;
    remove_logo: boolean;
    superadmin_logo: File | null;
    remove_superadmin_logo: boolean;
    favicon: File | null;
    remove_favicon: boolean;
    superadmin_favicon: File | null;
    remove_superadmin_favicon: boolean;
    signup_enabled: boolean;
    signup_terms_url: string | null;
    signup_privacy_url: string | null;
}>({ app_name: props.settings.app_name, mail_from_address: props.settings.mail_from_address, mail_from_name: props.settings.mail_from_name, ...mailLinks(), ...signupFields(), ...blank });

function mailLinks() {
    return { mail_contact_url: props.settings.mail_contact_url, mail_support_url: props.settings.mail_support_url, mail_report_url: props.settings.mail_report_url };
}

function signupFields() {
    return { signup_enabled: props.settings.signup_enabled, signup_terms_url: props.settings.signup_terms_url, signup_privacy_url: props.settings.signup_privacy_url };
}
/** Pendências do cadastro, sem a de "desligado" (o interruptor já mostra). */
const signupIssues = computed(() => props.signup.issues.filter((x) => !x.startsWith('O cadastro público está desligado')));

// Marca própria do Superadmin (logotipo e/ou favicon): desligar remove os atuais e o painel volta a usar os do app.
const hasOwnBrand = () => !!(props.settings.superadmin_logo_url || props.settings.superadmin_favicon_url);
const ownBrand = ref(hasOwnBrand());
watch(ownBrand, (on) => {
    form.remove_superadmin_logo = !on && !!props.settings.superadmin_logo_url;
    form.remove_superadmin_favicon = !on && !!props.settings.superadmin_favicon_url;
    if (!on) {
        form.superadmin_logo = null;
        form.superadmin_favicon = null;
    }
});

function save() {
    form.post(route('superadmin.system.settings'), {
        preserveScroll: true,
        forceFormData: true,
        onSuccess: () => {
            Object.assign(form, blank);
            form.defaults({ app_name: form.app_name, mail_from_address: form.mail_from_address, mail_from_name: form.mail_from_name, ...mailLinks(), ...signupFields(), ...blank });
            ownBrand.value = hasOwnBrand();
        },
    });
}
</script>

<template>
    <Head title="Configurações gerais" />
    <SuperadminLayout title="Configurações">
        <PageTabs model-value="general" :tabs="settingsTabs()" label="Configurações" />
        <form class="max-w-4xl space-y-6" @submit.prevent="save">
            <UiCard title="Aplicativo">
                <div class="space-y-5">
                    <div class="sm:max-w-md">
                        <UiInput v-model="form.app_name" label="Nome do sistema" required :error="form.errors.app_name" help="Aparece no menu, nos e-mails e na aba do navegador." />
                    </div>
                    <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                        <UiField label="Logotipo" :error="form.errors.logo" help="PNG ou SVG, até 1 MB. Menu, login, assinatura, e-mails (só PNG) e certificado.">
                            <LogoUpload v-model:file="form.logo" v-model:remove="form.remove_logo" :current="settings.logo_url" label="Logotipo do app" />
                        </UiField>
                        <UiField label="Favicon" :error="form.errors.favicon" help="PNG, SVG ou ICO, até 1 MB, quadrado (512×512). Sem ele, usa o padrão.">
                            <LogoUpload v-model:file="form.favicon" v-model:remove="form.remove_favicon" :current="settings.favicon_url" label="Favicon do app" favicon />
                        </UiField>
                    </div>
                </div>
            </UiCard>

            <UiCard title="Marca do Superadmin">
                <div class="space-y-5">
                    <UiSwitch v-model="ownBrand" label="Marca própria no Superadmin" description="Desligado, o Superadmin usa o logotipo e o favicon do app." />
                    <div v-if="ownBrand" class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                        <UiField label="Logotipo" :error="form.errors.superadmin_logo" help="PNG ou SVG, até 1 MB, para fundo escuro. Sem ele, usa o do app.">
                            <LogoUpload v-model:file="form.superadmin_logo" v-model:remove="form.remove_superadmin_logo" :current="settings.superadmin_logo_url" label="Logotipo do Superadmin" dark />
                        </UiField>
                        <UiField label="Favicon" :error="form.errors.superadmin_favicon" help="PNG, SVG ou ICO, até 1 MB. Sem ele, usa o do app.">
                            <LogoUpload v-model:file="form.superadmin_favicon" v-model:remove="form.remove_superadmin_favicon" :current="settings.superadmin_favicon_url" label="Favicon do Superadmin" favicon />
                        </UiField>
                    </div>
                </div>
            </UiCard>

            <UiCard title="Cadastro público">
                <template #actions>
                    <UiButton variant="ghost" size="sm" :href="route('superadmin.settings.signup.preview')"><Eye :size="18" />Pré-visualizar as 3 etapas</UiButton>
                </template>
                <div class="space-y-5">
                    <UiSwitch v-model="form.signup_enabled" label="Permitir cadastro público" description="Página Experimente grátis: e-mail, dados e código por SMS. A conta só é criada depois do código." />
                    <UiAlert v-if="form.signup_enabled && signupIssues.length" tone="warning" title="Ainda não disponível">
                        <ul class="list-disc space-y-0.5 pl-4">
                            <li v-for="i in signupIssues" :key="i">{{ i }}</li>
                        </ul>
                    </UiAlert>
                    <UiCopyField label="Endereço do cadastro" :value="signup.url" what="Endereço" compact openable />
                    <p class="text-sm">
                        <span class="text-ink-700">Plano das novas contas:</span> <b class="font-medium">{{ signup.default_plan ?? 'nenhum plano gratuito à venda' }}</b>.
                        <template v-if="has('superadmin.plans')"> <Link :href="route('superadmin.plans.index')" class="text-accent-600 hover:underline">Mudar em Planos</Link></template
                        ><template v-else> Ele é escolhido em Planos.</template>
                    </p>
                    <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                        <UiInput v-model="form.signup_terms_url" label="Link dos Termos de Uso" type="url" placeholder="Endereço completo da página" :error="form.errors.signup_terms_url" />
                        <UiInput v-model="form.signup_privacy_url" label="Link da Política de Privacidade" type="url" placeholder="Endereço completo da página" :error="form.errors.signup_privacy_url" />
                    </div>
                </div>
            </UiCard>

            <UiCard title="E-mails">
                <div class="space-y-5">
                    <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                        <UiInput v-model="form.mail_from_address" label="E-mail remetente" type="email" :error="form.errors.mail_from_address" help="Endereço usado nos convites, lembretes e avisos." />
                        <UiInput v-model="form.mail_from_name" label="Nome remetente" :error="form.errors.mail_from_name" />
                    </div>
                    <div class="border-t border-ink-100 pt-5">
                        <p class="text-sm font-medium">Links do rodapé</p>
                        <p class="ods-help mb-3">Endereço completo de uma página ou um e-mail; os vazios não aparecem. Termos de Uso e Privacidade vêm do Cadastro público.</p>
                        <div class="grid grid-cols-1 gap-5 sm:grid-cols-2 xl:grid-cols-3">
                            <UiInput v-model="form.mail_contact_url" label="Fale conosco" placeholder="Endereço da página ou e-mail" :error="form.errors.mail_contact_url" />
                            <UiInput v-model="form.mail_support_url" label="Suporte" placeholder="Endereço da página ou e-mail" :error="form.errors.mail_support_url" />
                            <UiInput v-model="form.mail_report_url" label="Denunciar e-mail" placeholder="Endereço da página ou e-mail" :error="form.errors.mail_report_url" help="Para quem recebeu um e-mail que não reconhece." />
                        </div>
                    </div>
                </div>
            </UiCard>

            <div class="flex flex-col-reverse gap-3 border-t border-ink-100 pt-5 sm:flex-row sm:items-center sm:justify-end">
                <span v-if="form.isDirty" class="text-center text-sm text-ink-700">Há alterações não salvas.</span>
                <UiButton variant="secondary" :disabled="!form.isDirty || form.processing" @click="(form.reset(), (ownBrand = hasOwnBrand()))">Descartar</UiButton>
                <UiButton type="submit" variant="primary" :loading="form.processing">Salvar alterações</UiButton>
            </div>
        </form>

        <!-- Fora do formulário: cada interruptor publica na hora (o texto da página é revisado pelo link de prévia). -->
        <UiCard title="Páginas novas do site" description="Em rascunho até você publicar: fora do ar, do sitemap e dos buscadores. Revise pelo link de prévia." class="mt-6">
            <ul class="divide-y divide-ink-100">
                <li v-for="d in drafts" :key="d.key" class="flex flex-wrap items-center gap-x-4 gap-y-2 py-3">
                    <div class="min-w-[12rem] flex-1">
                        <p class="font-medium">{{ d.title }}</p>
                        <a :href="d.preview" target="_blank" rel="noopener" class="text-xs text-accent-600 hover:underline">Abrir a prévia de {{ d.path }}</a>
                    </div>
                    <UiSwitch :model-value="d.published" :disabled="publishing === d.key" :label="d.published ? 'Publicada' : 'Rascunho'" @update:model-value="(v) => publish(d, !!v)" />
                </li>
            </ul>
        </UiCard>
    </SuperadminLayout>
</template>
