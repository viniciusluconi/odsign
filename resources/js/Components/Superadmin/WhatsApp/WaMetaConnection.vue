<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import UiCopyField from '@/Components/ui/UiCopyField.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiRadio from '@/Components/ui/UiRadio.vue';
import UiSelect from '@/Components/ui/UiSelect.vue';
import UiTooltip from '@/Components/ui/UiTooltip.vue';
import type { WaConnection } from './types';

/**
 * Conexão da Cloud API pela tela da Meta (24/12/2026): a pessoa entra no Facebook pelo aplicativo da plataforma, escolhe aqui
 * o número e o token permanente é gerado no servidor (App\Services\WhatsApp\MetaLogin). As credenciais em uso só mudam ao
 * concluir. O aplicativo (ID, segredo e configuração do login) é salvo uma vez, pela rota de Integrações.
 */
const props = defineProps<{ connection: WaConnection }>();
const meta = computed(() => props.connection.meta);

const FIELDS = ['app_id', 'app_secret', 'login_config_id'] as const;
const form = useForm<{ active: boolean; credentials: Record<string, string | null> }>({ active: false, credentials: {} });
watch(
    () => props.connection,
    (c) => {
        form.defaults({ active: c.active, credentials: Object.fromEntries(FIELDS.map((f) => [f, c.credentials[f] ?? null])) });
        form.reset();
        form.clearErrors();
    },
    { immediate: true },
);
const err = (k: string) => (form.errors as Record<string, string | undefined>)[`credentials.${k}`];
const set = (k: string, v: string | number | null | undefined) => (form.credentials = { ...form.credentials, [k]: v === null || v === undefined ? null : String(v) });
const save = () => form.put(route('superadmin.integrations.update', 'whatsapp'), { preserveScroll: true });

const opening = ref(false);
const open = () => router.post(route('superadmin.whatsapp.meta.start'), {}, { preserveScroll: true, onStart: () => (opening.value = true), onFinish: () => (opening.value = false) });
const blocked = computed(() => (form.isDirty ? 'Salve o aplicativo antes de conectar.' : meta.value.ready ? null : 'Preencha e salve os dados do aplicativo antes de conectar.'));

// ---------------------------------------------------------------- escolha do número, na volta da Meta
const numbers = computed(() => (meta.value.choices ?? []).flatMap((b) => b.numbers.map((n) => ({ ...n, business: b }))));
const options = computed(() =>
    numbers.value.map((n) => ({
        value: n.id,
        label: [n.number, n.name].filter(Boolean).join(' · ') || n.id,
        description: `Conta: ${n.account} · Portfólio: ${n.business.name}${n.id === props.connection.phone_number_id ? ' · em uso' : ''}`,
    })),
);
const number = ref<string | null>(null);
const systemUser = ref<string | null>(null);
watch(
    numbers,
    (list) => {
        number.value = list.find((n) => n.id === props.connection.phone_number_id)?.id ?? (list.length === 1 ? list[0].id : null);
    },
    { immediate: true },
);
const business = computed(() => numbers.value.find((n) => n.id === number.value)?.business);
watch(
    () => business.value?.id,
    () => (systemUser.value = null),
);
const systemUsers = computed(() => (business.value?.system_users ?? []).filter((u) => u.name !== 'ODSign').map((u) => ({ value: u.id, label: u.name })));
const finishing = ref(false);
const finish = () =>
    router.post(route('superadmin.whatsapp.meta.finish'), { phone_number_id: number.value, system_user_id: systemUser.value }, { preserveScroll: true, onStart: () => (finishing.value = true), onFinish: () => (finishing.value = false) });
const cancel = () => router.delete(route('superadmin.whatsapp.meta.cancel'), { preserveScroll: true });
</script>

<template>
    <div class="space-y-6">
        <UiCard v-if="meta.choices" title="Escolha o número" description="A Meta autorizou o acesso. Nada muda até você conectar.">
            <div class="space-y-6">
                <UiRadio v-model="number" name="wa-meta-number" :options="options" aria-label="Número que envia as mensagens" />
                <UiSelect
                    v-if="business"
                    v-model="systemUser"
                    label="Usuário do sistema"
                    :options="systemUsers"
                    placeholder="ODSign (criado se ainda não existir)"
                    help="É dele o token permanente, gerado no portfólio com o controle desta conta do WhatsApp."
                />
                <UiAlert>As mensagens de todas as contas passam a sair por este número na Cloud API, e o webhook é configurado junto.</UiAlert>
            </div>
            <template #footer>
                <UiButton :disabled="finishing" @click="cancel">Cancelar</UiButton>
                <UiButton variant="primary" :loading="finishing" :disabled="!number" @click="finish">Conectar este número</UiButton>
            </template>
        </UiCard>

        <UiCard v-else title="Entrar com a Meta" description="Entre com o Facebook de quem administra o portfólio e escolha o número. O token permanente é gerado e guardado aqui, sem copiar nada.">
            <UiAlert v-if="meta.in_use" tone="success">Conectado pela tela da Meta. Para trocar o número ou renovar o acesso, conecte de novo.</UiAlert>
            <p v-else class="text-sm text-on-surface-variant">As credenciais em uso só são trocadas no fim, depois de as novas responderem na Meta.</p>
            <template #footer>
                <UiTooltip :text="blocked">
                    <UiButton variant="primary" :loading="opening" :disabled="!!blocked" @click="open">Continuar na Meta</UiButton>
                </UiTooltip>
            </template>
        </UiCard>

        <UiCard title="Aplicativo da Meta" description="Uma vez só: o aplicativo ODSign, do portfólio Orvya Digital, com o Login do Facebook para Empresas.">
            <form id="wa-meta-form" class="space-y-6" @submit.prevent="save">
                <div class="grid grid-cols-1 gap-x-4 gap-y-6 sm:grid-cols-2">
                    <UiInput
                        id="wa-meta-app"
                        :model-value="form.credentials.app_id"
                        label="ID do app (Meta for Developers)"
                        inputmode="numeric"
                        autocomplete="off"
                        :help="connection.snapshot.token?.app_name ? `Em uso: ${connection.snapshot.token.app_name}.` : undefined"
                        :error="err('app_id')"
                        @update:model-value="(v) => set('app_id', v)"
                    />
                    <UiInput id="wa-meta-secret" :model-value="form.credentials.app_secret" label="Segredo do app" autocomplete="off" :error="err('app_secret')" @update:model-value="(v) => set('app_secret', v)" />
                </div>
                <UiInput
                    id="wa-meta-config"
                    :model-value="form.credentials.login_config_id"
                    label="ID da configuração do login"
                    inputmode="numeric"
                    autocomplete="off"
                    help="Login do Facebook para Empresas › Configurações: token de acesso do usuário, com business_management, whatsapp_business_management e whatsapp_business_messaging."
                    :error="err('login_config_id')"
                    @update:model-value="(v) => set('login_config_id', v)"
                />
                <UiCopyField label="URI de redirecionamento do OAuth (cadastre no aplicativo)" :value="meta.redirect_uri" what="Endereço" compact />
                <UiAlert v-if="connection.active && form.isDirty" tone="warning">Trocar o aplicativo ou o segredo vale na hora: os envios param se o token em uso for de outro aplicativo, até você conectar.</UiAlert>
            </form>
            <template #footer>
                <UiButton type="submit" form="wa-meta-form" :loading="form.processing">Salvar o aplicativo</UiButton>
            </template>
        </UiCard>
    </div>
</template>
