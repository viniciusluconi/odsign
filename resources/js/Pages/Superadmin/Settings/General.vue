<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import SuperadminLayout from '@/Layouts/SuperadminLayout.vue';
import PageTabs from '@/Components/ui/UiPageTabs.vue';
import LogoUpload from '@/Components/Superadmin/LogoUpload.vue';
import SaveActions from '@/Components/Superadmin/SaveActions.vue';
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
    short_links: boolean;
    free_links: boolean;
}
interface SignupInfo { url: string; default_plan: string | null; issues: string[] }
const props = defineProps<{ settings: Settings; signup: SignupInfo; shortDomain: string | null; freeLinks: { limit: number; issues: string[] } }>();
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
    short_links: boolean;
    free_links: boolean;
}>({ app_name: props.settings.app_name, mail_from_address: props.settings.mail_from_address, mail_from_name: props.settings.mail_from_name, short_links: props.settings.short_links, free_links: props.settings.free_links, ...mailLinks(), ...signupFields(), ...blank });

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
            form.defaults({ app_name: form.app_name, mail_from_address: form.mail_from_address, mail_from_name: form.mail_from_name, short_links: form.short_links, free_links: form.free_links, ...mailLinks(), ...signupFields(), ...blank });
            ownBrand.value = hasOwnBrand();
        },
    });
}
</script>

<template>
    <Head title="Configurações gerais" />
    <SuperadminLayout title="Configurações">
        <PageTabs model-value="general" :tabs="settingsTabs(has)" label="Configurações" />
        <form class="space-y-6" @submit.prevent="save">
            <UiCard title="Aplicativo">
                <div class="space-y-6">
                    <div class="sm:max-w-md">
                        <UiInput v-model="form.app_name" label="Nome do sistema" required :error="form.errors.app_name" help="Aparece no menu, nos e-mails e na aba do navegador." />
                    </div>
                    <div class="grid grid-cols-1 gap-x-4 gap-y-6 sm:grid-cols-2">
                        <UiField label="Logotipo" for="logo-app" :error="form.errors.logo" help="PNG ou SVG, até 1 MB. Menu, login, assinatura, e-mails (só PNG) e comprovante.">
                            <LogoUpload id="logo-app" v-model:file="form.logo" v-model:remove="form.remove_logo" :current="settings.logo_url" label="Logotipo do app" />
                        </UiField>
                        <UiField label="Favicon" for="favicon-app" :error="form.errors.favicon" help="PNG, SVG ou ICO, até 1 MB, quadrado (512×512). Sem ele, usa o padrão.">
                            <LogoUpload id="favicon-app" v-model:file="form.favicon" v-model:remove="form.remove_favicon" :current="settings.favicon_url" label="Favicon do app" favicon />
                        </UiField>
                    </div>
                </div>
            </UiCard>

            <UiCard title="Marca do Superadmin">
                <div class="space-y-6">
                    <UiSwitch v-model="ownBrand" label="Marca própria no Superadmin" description="Desligado, o Superadmin usa o logotipo e o favicon do app." />
                    <div v-if="ownBrand" class="grid grid-cols-1 gap-x-4 gap-y-6 sm:grid-cols-2">
                        <UiField label="Logotipo" for="logo-superadmin" :error="form.errors.superadmin_logo" help="PNG ou SVG, até 1 MB, para fundo escuro. Sem ele, usa o do app.">
                            <LogoUpload id="logo-superadmin" v-model:file="form.superadmin_logo" v-model:remove="form.remove_superadmin_logo" :current="settings.superadmin_logo_url" label="Logotipo do Superadmin" dark />
                        </UiField>
                        <UiField label="Favicon" for="favicon-superadmin" :error="form.errors.superadmin_favicon" help="PNG, SVG ou ICO, até 1 MB. Sem ele, usa o do app.">
                            <LogoUpload id="favicon-superadmin" v-model:file="form.superadmin_favicon" v-model:remove="form.remove_superadmin_favicon" :current="settings.superadmin_favicon_url" label="Favicon do Superadmin" favicon />
                        </UiField>
                    </div>
                </div>
            </UiCard>

            <UiCard title="Cadastro público">
                <template #actions>
                    <UiButton variant="ghost" :href="route('superadmin.settings.signup.preview')"><Eye :size="18" />Pré-visualizar o cadastro</UiButton>
                </template>
                <div class="space-y-6">
                    <UiSwitch v-model="form.signup_enabled" label="Permitir cadastro público" description="Página Experimente grátis: e-mail, dados e código por e-mail (dispensado pelo Google e pela Apple). A conta só é criada com o e-mail confirmado." />
                    <UiAlert v-if="form.signup_enabled && signupIssues.length" tone="warning" title="Ainda não disponível">
                        <ul class="list-disc space-y-0.5 pl-4">
                            <li v-for="i in signupIssues" :key="i">{{ i }}</li>
                        </ul>
                    </UiAlert>
                    <UiCopyField label="Endereço do cadastro" :value="signup.url" what="Endereço" compact openable />
                    <p class="text-sm">
                        <span class="text-on-surface-variant">Plano das novas contas:</span> <b class="font-medium">{{ signup.default_plan ?? 'nenhum plano gratuito à venda' }}</b>.
                        <template v-if="has('superadmin.plans')"> <UiButton variant="link" :href="route('superadmin.plans.index')">Mudar em Planos</UiButton></template
                        ><template v-else> Ele é escolhido em Planos.</template>
                    </p>
                    <div class="grid grid-cols-1 gap-x-4 gap-y-6 sm:grid-cols-2">
                        <UiInput v-model="form.signup_terms_url" label="Link dos Termos de Uso" type="url" placeholder="Endereço completo da página" :error="form.errors.signup_terms_url" />
                        <UiInput v-model="form.signup_privacy_url" label="Link da Política de Privacidade" type="url" placeholder="Endereço completo da página" :error="form.errors.signup_privacy_url" />
                    </div>
                </div>
            </UiCard>

            <UiCard title="E-mails">
                <div class="space-y-6">
                    <div class="grid grid-cols-1 gap-x-4 gap-y-6 sm:grid-cols-2">
                        <UiInput v-model="form.mail_from_address" label="E-mail remetente" type="email" :error="form.errors.mail_from_address" help="Endereço usado nos convites, lembretes e avisos." />
                        <UiInput v-model="form.mail_from_name" label="Nome remetente" :error="form.errors.mail_from_name" />
                    </div>
                    <div class="border-t border-outline-variant pt-6">
                        <h3 class="ods-section-title">Links do rodapé</h3>
                        <p class="mb-4 text-sm text-on-surface-variant">Endereço completo de uma página ou um e-mail; os vazios não aparecem. Termos de Uso e Privacidade vêm do Cadastro público.</p>
                        <div class="grid grid-cols-1 gap-x-4 gap-y-6 sm:grid-cols-2 xl:grid-cols-3">
                            <UiInput v-model="form.mail_contact_url" label="Fale conosco" placeholder="Endereço da página ou e-mail" :error="form.errors.mail_contact_url" />
                            <UiInput v-model="form.mail_support_url" label="Suporte" placeholder="Endereço da página ou e-mail" :error="form.errors.mail_support_url" />
                            <UiInput v-model="form.mail_report_url" label="Denunciar e-mail" placeholder="Endereço da página ou e-mail" :error="form.errors.mail_report_url" help="Para quem recebeu um e-mail que não reconhece." />
                        </div>
                    </div>
                </div>
            </UiCard>

            <!-- Só com o domínio curto no ar (SHORT_DOMAIN): sem ele, os links saem pelo endereço do app. -->
            <UiCard v-if="shortDomain" title="Links curtos">
                <div class="space-y-6">
                    <UiSwitch
                        v-model="form.short_links"
                        :label="`Links do app pelo ${shortDomain}`"
                        description="Convites, lembretes, Copiar link, indicação e parceiros. Desligado, os próximos links voltam ao endereço do app, e os que já saíram continuam abrindo."
                    />
                    <UiSwitch
                        v-model="form.free_links"
                        label="Links grátis no site"
                        :description="`Quem visita o site cria até ${freeLinks.limit} links sem conta, sempre com final sorteado. No limite, uma janela oferece os planos. O site leva uns 5 minutos para mostrar a mudança.`"
                    />
                    <UiAlert v-if="form.free_links && freeLinks.issues.length" tone="warning" title="Ainda não aparece no site">
                        <ul class="list-disc space-y-0.5 pl-4">
                            <li v-for="i in freeLinks.issues" :key="i">{{ i }}</li>
                        </ul>
                    </UiAlert>
                </div>
            </UiCard>

            <!-- Um Salvar para todos os cartões, no fim da página e à direita (no celular, na largura toda). -->
            <div class="flex flex-col-reverse gap-2 border-t border-outline-variant pt-6 sm:flex-row sm:items-center sm:justify-end sm:gap-3 [&>*]:max-sm:w-full">
                <SaveActions :dirty="form.isDirty" :processing="form.processing" label="Salvar alterações" submit discard @discard="(form.reset(), (ownBrand = hasOwnBrand()))" />
            </div>
        </form>

    </SuperadminLayout>
</template>
