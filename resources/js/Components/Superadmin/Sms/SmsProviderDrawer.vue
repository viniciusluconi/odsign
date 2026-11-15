<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { CircleAlert, CircleCheck, CircleMinus, ExternalLink } from '@/icons';
import CopyField from '@/Components/Superadmin/WhatsApp/CopyField.vue';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiDrawer from '@/Components/ui/UiDrawer.vue';
import UiSwitch from '@/Components/ui/UiSwitch.vue';
import { formatDate, relativeTime } from '@/lib/format';
import SmsProviderFields from './SmsProviderFields.vue';
import { providerState, type SmsProvider } from './types';

/**
 * Credenciais de um provedor de SMS direto em Superadmin › SMS: salvar e testar usam as mesmas rotas de
 * Superadmin › Integrações (validação, cifra, máscara e teste iguais). Mostra também o webhook a cadastrar.
 */
const props = defineProps<{ provider: SmsProvider | null; apis: { value: string; label: string }[] }>();
const open = defineModel<boolean>('open', { default: false });

const form = useForm<{ active: boolean; credentials: Record<string, string | number | boolean | null | undefined> }>({ active: false, credentials: {} });
watch(
    () => props.provider,
    (p) => {
        if (!p) return;
        form.defaults({ active: p.active, credentials: { ...p.credentials, ...(p.key === 'comtele' && !p.credentials.api ? { api: 'v4' } : {}) } });
        form.reset();
        form.clearErrors();
    },
    { immediate: true },
);

const state = computed(() => (props.provider ? providerState(props.provider) : null));
const errors = computed(() => form.errors as Record<string, string | undefined>);
function save() {
    if (!props.provider) return;
    form.put(route('superadmin.integrations.update', props.provider.integration), { preserveScroll: true });
}
const testing = ref(false);
function test() {
    if (!props.provider) return;
    router.post(route('superadmin.integrations.test', props.provider.integration), {}, { preserveScroll: true, onStart: () => (testing.value = true), onFinish: () => (testing.value = false) });
}
const docs = computed(() => (props.provider?.key === 'smsmais' ? 'https://www.smsmais.com/api-sms' : 'https://developers.comtele.com.br/webhook-status-2259798m0'));
</script>

<template>
    <UiDrawer v-model:open="open" :title="provider ? `Provedor · ${provider.label}` : 'Provedor'">
        <div v-if="provider" class="space-y-6">
            <div class="flex items-start gap-3">
                <component :is="state?.tone === 'success' ? CircleCheck : state?.tone === 'neutral' ? CircleMinus : CircleAlert" :size="20" filled class="shrink-0" :class="{ success: 'text-success-600', warning: 'text-warning-600', danger: 'text-danger-600', neutral: 'text-ink-500' }[state?.tone ?? 'neutral']" />
                <div class="min-w-0 text-sm">
                    <p class="font-medium">{{ state?.label }} · {{ provider.position === 1 ? 'principal' : 'reserva' }}</p>
                    <p v-if="state?.tone !== 'success'" class="break-words text-ink-700">{{ state?.detail }}</p>
                    <p class="mt-1 text-xs text-ink-500">Último teste: {{ provider.tested_at ? `${relativeTime(provider.tested_at)} (${formatDate(provider.tested_at)})` : 'nunca' }}</p>
                </div>
            </div>

            <UiAlert v-if="provider.sandbox" tone="warning">Token de homologação (sbx_): nada é cobrado e só o celular verificado da conta na SMS Mais recebe SMS de verdade. Troque pelo token de produção antes de abrir para os clientes.</UiAlert>

            <form id="sms-provider-form" class="space-y-4" @submit.prevent="save">
                <UiSwitch v-model="form.active" label="Ativa no painel" description="Ligada: usa as credenciais abaixo no lugar do .env. Desligada: volta ao .env deste servidor, se houver." />
                <SmsProviderFields v-model:credentials="form.credentials" :type="provider.integration" :apis="apis" :errors="errors" />
                <p class="text-xs text-ink-700">Segredos aparecem mascarados; para mantê-los, deixe o valor como está.</p>
                <p v-if="form.isDirty" class="text-xs text-ink-700">Salve antes de testar: o teste usa as credenciais salvas.</p>
            </form>

            <section class="space-y-3 border-t border-ink-100 pt-5">
                <h3 class="text-sm font-semibold">Webhook de entrega</h3>
                <template v-if="provider.webhook.status">
                    <p v-if="provider.key === 'smsmais'" class="text-sm text-ink-700">
                        No painel da SMS Mais, em <b>API &amp; Integrações</b>, cadastre esta URL no webhook de entrega (deixe o token de lá vazio ou use o mesmo token do fim da URL). As respostas dos destinatários são lidas de hora em hora.
                    </p>
                    <p v-else class="text-sm text-ink-700">No portal da Comtele (Painel Novo), cadastre esta URL como webhook de <b>status</b> e de <b>respostas</b>. O token secreto vai na própria URL: não a compartilhe.</p>
                    <CopyField label="URL do webhook" :value="provider.webhook.url" />
                    <p v-if="!provider.webhook.url" class="text-xs text-warning-600">Salve as credenciais para gerar a URL (o token secreto vai nela).</p>
                    <p class="text-xs text-ink-700">{{ provider.webhook.last_event_at ? `Último aviso ${relativeTime(provider.webhook.last_event_at)} (${formatDate(provider.webhook.last_event_at)}).` : 'Nenhum aviso recebido ainda.' }}</p>
                </template>
                <p v-else class="text-sm text-ink-700">O Painel Antigo da Comtele não envia a situação de entrega: o histórico mostra só se o SMS foi aceito.</p>
                <a :href="docs" target="_blank" rel="noopener" class="inline-flex items-center gap-1 text-sm text-accent-600 hover:underline">Documentação da {{ provider.label }}<ExternalLink :size="16" /></a>
            </section>
        </div>
        <template v-if="provider" #footer>
            <UiButton :loading="testing" :disabled="form.isDirty" @click="test">Testar conexão</UiButton>
            <UiButton variant="primary" type="submit" form="sms-provider-form" :loading="form.processing">Salvar</UiButton>
        </template>
    </UiDrawer>
</template>
