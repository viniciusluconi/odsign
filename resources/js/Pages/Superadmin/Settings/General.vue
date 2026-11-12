<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import SuperadminLayout from '@/Layouts/SuperadminLayout.vue';
import PageTabs from '@/Components/Superadmin/PageTabs.vue';
import LogoUpload from '@/Components/Superadmin/LogoUpload.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import UiField from '@/Components/ui/UiField.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiSwitch from '@/Components/ui/UiSwitch.vue';
import UiSelect from '@/Components/ui/UiSelect.vue';
import UiAlert from '@/Components/ui/UiAlert.vue';
import { Copy, ExternalLink, Eye } from '@lucide/vue';
import { money } from '@/lib/format';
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
    signup_plan_id: number | null;
    signup_terms_url: string | null;
    signup_privacy_url: string | null;
}
interface SignupInfo { url: string; plans: { id: number; name: string; price: string; cycle: string }[]; default_plan: string | null; issues: string[] }
const props = defineProps<{ settings: Settings; signup: SignupInfo }>();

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
    signup_plan_id: number | null;
    signup_terms_url: string | null;
    signup_privacy_url: string | null;
}>({ app_name: props.settings.app_name, mail_from_address: props.settings.mail_from_address, mail_from_name: props.settings.mail_from_name, ...mailLinks(), ...signupFields(), ...blank });

function mailLinks() {
    return { mail_contact_url: props.settings.mail_contact_url, mail_support_url: props.settings.mail_support_url, mail_report_url: props.settings.mail_report_url };
}

function signupFields() {
    return { signup_enabled: props.settings.signup_enabled, signup_plan_id: props.settings.signup_plan_id, signup_terms_url: props.settings.signup_terms_url, signup_privacy_url: props.settings.signup_privacy_url };
}
const planOptions = computed(() => [{ value: null, label: `Padrão: plano gratuito à venda${props.signup.default_plan && !props.settings.signup_plan_id ? ` (${props.signup.default_plan})` : ''}` }, ...props.signup.plans.map((p) => ({ value: p.id, label: `${p.name} · ${Number(p.price) ? `${money(p.price)}/${p.cycle === 'yearly' ? 'ano' : 'mês'}` : 'grátis'}` }))]);
const copied = ref(false);
function copyUrl() {
    navigator.clipboard?.writeText(props.signup.url);
    copied.value = true;
    setTimeout(() => (copied.value = false), 2000);
}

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
        <form class="max-w-5xl space-y-6" @submit.prevent="save">
            <div class="grid grid-cols-1 items-start gap-6 lg:grid-cols-2">
                <UiCard title="Aplicativo">
                    <div class="space-y-4">
                        <UiInput v-model="form.app_name" label="Nome do sistema" required :error="form.errors.app_name" help="Aparece no menu, nos e-mails e na aba do navegador." />
                        <UiField label="Logotipo" :error="form.errors.logo" help="PNG ou SVG, até 1 MB. Menu, login, assinatura, e-mails (só PNG) e certificado.">
                            <LogoUpload v-model:file="form.logo" v-model:remove="form.remove_logo" :current="settings.logo_url" label="Logotipo do app" />
                        </UiField>
                        <UiField label="Favicon" :error="form.errors.favicon" help="PNG, SVG ou ICO, até 1 MB, quadrado (512×512). Sem ele, usa o padrão.">
                            <LogoUpload v-model:file="form.favicon" v-model:remove="form.remove_favicon" :current="settings.favicon_url" label="Favicon do app" favicon />
                        </UiField>
                    </div>
                </UiCard>

                <div class="space-y-6">
                    <UiCard title="Marca do Superadmin">
                        <div class="space-y-4">
                            <UiSwitch v-model="ownBrand" label="Marca própria no Superadmin" description="Desligado, o Superadmin usa o logotipo e o favicon do app." />
                            <template v-if="ownBrand">
                                <UiField label="Logotipo" :error="form.errors.superadmin_logo" help="PNG ou SVG, até 1 MB, para fundo escuro. Sem ele, usa o do app.">
                                    <LogoUpload v-model:file="form.superadmin_logo" v-model:remove="form.remove_superadmin_logo" :current="settings.superadmin_logo_url" label="Logotipo do Superadmin" dark />
                                </UiField>
                                <UiField label="Favicon" :error="form.errors.superadmin_favicon" help="PNG, SVG ou ICO, até 1 MB. Sem ele, usa o do app.">
                                    <LogoUpload v-model:file="form.superadmin_favicon" v-model:remove="form.remove_superadmin_favicon" :current="settings.superadmin_favicon_url" label="Favicon do Superadmin" favicon />
                                </UiField>
                            </template>
                        </div>
                    </UiCard>

                    <UiCard title="Cadastro público">
                        <div class="space-y-4">
                            <UiSwitch v-model="form.signup_enabled" label="Permitir cadastro público" description="Página Experimente grátis: e-mail, dados e código por SMS. A conta só é criada depois do código." />
                            <UiAlert v-if="form.signup_enabled && signup.issues.length" tone="warning" title="Ainda não disponível">
                                <ul class="list-disc space-y-0.5 pl-4">
                                    <li v-for="i in signup.issues.filter((x) => !x.startsWith('O cadastro público está desligado'))" :key="i">{{ i }}</li>
                                </ul>
                            </UiAlert>
                            <div class="flex items-center gap-2 rounded-sm border border-ink-100 bg-surface-muted px-3 py-2">
                                <code class="min-w-0 flex-1 truncate text-xs">{{ signup.url }}</code>
                                <button type="button" class="shrink-0 rounded-sm p-1 hover:bg-ink-050" aria-label="Copiar link do cadastro" @click="copyUrl"><Copy :size="16" /></button>
                                <a :href="signup.url" target="_blank" rel="noopener" class="shrink-0 rounded-sm p-1 hover:bg-ink-050" aria-label="Abrir o cadastro"><ExternalLink :size="16" /></a>
                            </div>
                            <p v-if="copied" class="-mt-2 text-xs text-success-600">Link copiado.</p>
                            <UiButton variant="secondary" size="sm" :href="route('superadmin.settings.signup.preview')"><Eye :size="16" />Pré-visualizar as 3 etapas</UiButton>
                            <UiSelect v-model="form.signup_plan_id" label="Plano das novas contas" :options="planOptions" :error="form.errors.signup_plan_id" help="Só planos à venda. As contas criadas pelo cadastro começam neste plano." />
                            <UiInput v-model="form.signup_terms_url" label="Link dos Termos de Uso" type="url" placeholder="Endereço completo da página" :error="form.errors.signup_terms_url" />
                            <UiInput v-model="form.signup_privacy_url" label="Link da Política de Privacidade" type="url" placeholder="Endereço completo da página" :error="form.errors.signup_privacy_url" />
                        </div>
                    </UiCard>

                    <UiCard title="E-mails">
                        <div class="space-y-4">
                            <UiInput v-model="form.mail_from_address" label="E-mail remetente" type="email" :error="form.errors.mail_from_address" help="Endereço usado nos convites, lembretes e avisos." />
                            <UiInput v-model="form.mail_from_name" label="Nome remetente" :error="form.errors.mail_from_name" />
                            <div class="space-y-4 border-t border-ink-100 pt-4">
                                <p class="text-sm text-ink-700">Links do rodapé dos e-mails. Aceitam o endereço completo de uma página ou um e-mail; os vazios não aparecem. Termos de uso e Privacidade vêm do Cadastro público.</p>
                                <UiInput v-model="form.mail_contact_url" label="Fale conosco" placeholder="Endereço da página ou e-mail" :error="form.errors.mail_contact_url" />
                                <UiInput v-model="form.mail_support_url" label="Suporte" placeholder="Endereço da página ou e-mail" :error="form.errors.mail_support_url" />
                                <UiInput v-model="form.mail_report_url" label="Denunciar e-mail" placeholder="Endereço da página ou e-mail" :error="form.errors.mail_report_url" help="Para quem recebeu um e-mail que não reconhece." />
                            </div>
                        </div>
                    </UiCard>
                </div>
            </div>

            <div class="flex items-center justify-end gap-3 border-t border-ink-100 pt-5">
                <span v-if="form.isDirty" class="text-sm text-ink-700">Há alterações não salvas.</span>
                <UiButton variant="secondary" :disabled="!form.isDirty || form.processing" @click="(form.reset(), (ownBrand = hasOwnBrand()))">Descartar</UiButton>
                <UiButton type="submit" variant="primary" :loading="form.processing">Salvar alterações</UiButton>
            </div>
        </form>
    </SuperadminLayout>
</template>
