<script setup lang="ts">
import { ref, watch } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import SuperadminLayout from '@/Layouts/SuperadminLayout.vue';
import PageTabs from '@/Components/Superadmin/PageTabs.vue';
import LogoUpload from '@/Components/Superadmin/LogoUpload.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import UiField from '@/Components/ui/UiField.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiSwitch from '@/Components/ui/UiSwitch.vue';
import { settingsTabs } from '@/Components/Superadmin/settingsTabs';

interface Settings {
    app_name: string;
    mail_from_address: string | null;
    mail_from_name: string | null;
    logo_url: string | null;
    superadmin_logo_url: string | null;
    favicon_url: string | null;
    superadmin_favicon_url: string | null;
}
const props = defineProps<{ settings: Settings }>();

const blank = { logo: null, remove_logo: false, superadmin_logo: null, remove_superadmin_logo: false, favicon: null, remove_favicon: false, superadmin_favicon: null, remove_superadmin_favicon: false };
const form = useForm<{
    app_name: string;
    mail_from_address: string | null;
    mail_from_name: string | null;
    logo: File | null;
    remove_logo: boolean;
    superadmin_logo: File | null;
    remove_superadmin_logo: boolean;
    favicon: File | null;
    remove_favicon: boolean;
    superadmin_favicon: File | null;
    remove_superadmin_favicon: boolean;
}>({ app_name: props.settings.app_name, mail_from_address: props.settings.mail_from_address, mail_from_name: props.settings.mail_from_name, ...blank });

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
            form.defaults({ app_name: form.app_name, mail_from_address: form.mail_from_address, mail_from_name: form.mail_from_name, ...blank });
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
            <div class="grid items-start gap-6 lg:grid-cols-2">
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

                    <UiCard title="E-mail remetente">
                        <div class="space-y-4">
                            <UiInput v-model="form.mail_from_address" label="E-mail remetente" type="email" :error="form.errors.mail_from_address" help="Endereço usado nos convites, lembretes e avisos." />
                            <UiInput v-model="form.mail_from_name" label="Nome remetente" :error="form.errors.mail_from_name" />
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
