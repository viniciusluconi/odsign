<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { CircleAlert, CircleCheck, CircleMinus, ExternalLink } from '@/icons';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import UiCopyField from '@/Components/ui/UiCopyField.vue';
import { TONE_TEXT } from '@/lib/tones';
import UiSwitch from '@/Components/ui/UiSwitch.vue';
import UiTooltip from '@/Components/ui/UiTooltip.vue';
import { formatDateTime, relativeTime } from '@/lib/format';
import ConfirmDialog from '@/Components/ConfirmDialog.vue';
import { useConfirm } from '@/composables/useConfirm';
import SmsProviderFields from './SmsProviderFields.vue';
import { providerState, type SmsProvider } from './types';

/**
 * Um provedor de SMS na aba Conexão de Superadmin › SMS (antes em Integrações › SMS Mais e › Comtele): credenciais,
 * teste e o webhook a cadastrar no provedor. Salvar e testar usam as rotas de Integrações (validação, cifra, máscara e
 * teste iguais). Desligar no painel pede confirmação (ConfirmDialog) com o que deixa de sair.
 */
const props = defineProps<{ provider: SmsProvider; apis: { value: string; label: string }[]; other: SmsProvider | null }>();

const form = useForm<{ active: boolean; credentials: Record<string, string | number | boolean | null | undefined> }>({ active: false, credentials: {} });
watch(
    () => props.provider,
    (p) => {
        form.defaults({ active: p.active, credentials: { ...p.credentials, ...(p.key === 'comtele' && !p.credentials.api ? { api: 'v4' } : {}) } });
        form.reset();
        form.clearErrors();
    },
    { immediate: true },
);

const state = computed(() => providerState(props.provider));
const errors = computed(() => form.errors as Record<string, string | undefined>);
const formId = computed(() => `sms-provider-${props.provider.key}`);
const save = (done?: () => void) => form.put(route('superadmin.integrations.update', props.provider.integration), { preserveScroll: true, onFinish: () => done?.() });
/** A reserva (o outro provedor) segue enviando quando está pronta. */
const fallbackReady = computed(() => !!props.other && props.other.configured && props.other.enabled);
/** O que deixa de sair ao desligar no painel. */
const offText = computed(() => {
    const p = props.provider;
    if (p.env_available) return `As credenciais desta tela deixam de valer e os SMS da ${p.label} voltam a usar as credenciais do .env deste servidor.`;
    if (fallbackReady.value) return `Sem a ${p.label} no .env deste servidor, todos os SMS (códigos do cadastro e de acesso, convites, lembretes e cobranças) passam a sair só pela ${props.other?.label}, sem reserva.`;
    return `Sem a ${p.label} no .env deste servidor e sem outro provedor pronto, nenhum SMS da plataforma sai: códigos do cadastro e de acesso, convites, lembretes e cobranças, até você ligar de novo.`;
});
// Desligar no painel para os envios desse provedor na hora: confirma com o impacto escrito.
const { request: confirmRequest, ask } = useConfirm();
function submit() {
    if (!props.provider.active || form.active) return save();
    ask({
        title: `Desligar a ${props.provider.label} no painel?`,
        body: [offText.value, 'As credenciais continuam salvas; para voltar, ligue de novo e salve.'],
        confirm: 'Desligar',
        danger: true,
        run: (done) => save(done),
    });
}
const testing = ref(false);
function test() {
    router.post(route('superadmin.integrations.test', props.provider.integration), {}, { preserveScroll: true, onStart: () => (testing.value = true), onFinish: () => (testing.value = false) });
}
const docs = computed(() => (props.provider.key === 'smsmais' ? 'https://www.smsmais.com/api-sms' : 'https://developers.comtele.com.br/webhook-status-2259798m0'));
</script>

<template>
    <UiCard :title="provider.label" :description="provider.position === 1 ? 'Provedor principal: os SMS saem por ele enquanto estiver pronto.' : 'Reserva automática: entra quando o principal recusa ou está fora do ar.'">
        <template #actions><UiBadge :tone="provider.position === 1 ? 'accent' : 'neutral'">{{ provider.position === 1 ? 'Principal' : 'Reserva' }}</UiBadge></template>
        <div class="space-y-6">
            <div class="flex items-start gap-3">
                <component :is="state.tone === 'success' ? CircleCheck : state.tone === 'neutral' ? CircleMinus : CircleAlert" :size="20" class="shrink-0" :class="TONE_TEXT[state.tone]" />
                <div class="min-w-0 text-sm">
                    <p class="font-medium">{{ state.label }}</p>
                    <p v-if="state.tone !== 'success'" class="break-words text-ink-700">{{ state.detail }}</p>
                    <p class="mt-1 text-xs text-ink-500">Último teste: {{ provider.tested_at ? `${relativeTime(provider.tested_at)} (${formatDateTime(provider.tested_at)})` : 'nunca' }}</p>
                </div>
            </div>

            <UiAlert v-if="provider.sandbox" tone="warning">Token de homologação (sbx_): nada é cobrado e só o celular verificado da conta na SMS Mais recebe SMS de verdade. Troque pelo token de produção antes de abrir para os clientes.</UiAlert>

            <form :id="formId" class="space-y-4" @submit.prevent="submit">
                <UiSwitch v-model="form.active" label="Ativa no painel" description="Ligada: usa as credenciais abaixo no lugar do .env. Desligada: volta ao .env deste servidor, se houver." />
                <SmsProviderFields v-model:credentials="form.credentials" :type="provider.integration" :apis="apis" :errors="errors" />
                <p class="text-xs text-ink-700">Segredos aparecem mascarados; para mantê-los, deixe o valor como está. Ficam cifrados no banco.</p>
                <p v-if="form.isDirty" class="text-xs text-ink-700">Salve antes de testar: o teste usa as credenciais salvas.</p>
            </form>

            <section class="space-y-3 border-t border-ink-100 pt-5">
                <h4 class="font-sans text-sm font-semibold">Webhook de entrega</h4>
                <template v-if="provider.webhook.status">
                    <p v-if="provider.key === 'smsmais'" class="text-sm text-ink-700">
                        No painel da SMS Mais, em <b>API &amp; Integrações</b>, cadastre esta URL no webhook de entrega (deixe o token de lá vazio ou use o mesmo token do fim da URL). As respostas dos destinatários são lidas de hora em hora.
                    </p>
                    <p v-else class="text-sm text-ink-700">No portal da Comtele (Painel Novo), cadastre esta URL como webhook de <b>status</b> e de <b>respostas</b>. O token secreto vai na própria URL: não a compartilhe.</p>
                    <UiCopyField label="URL do webhook" :value="provider.webhook.url" what="Endereço" compact />
                    <p v-if="!provider.webhook.url" class="text-xs text-warning-600">Salve as credenciais para gerar a URL (o token secreto vai nela).</p>
                    <p class="text-xs text-ink-700">{{ provider.webhook.last_event_at ? `Último aviso ${relativeTime(provider.webhook.last_event_at)} (${formatDateTime(provider.webhook.last_event_at)}).` : 'Nenhum aviso recebido ainda.' }}</p>
                </template>
                <p v-else class="text-sm text-ink-700">O Painel Antigo da Comtele não envia a situação de entrega: o histórico mostra só se o SMS foi aceito.</p>
                <UiButton variant="link" :href="docs" external target="_blank" rel="noopener">Documentação da {{ provider.label }}<ExternalLink :size="16" aria-hidden="true" /></UiButton>
            </section>
        </div>
        <template #footer>
            <UiTooltip :text="form.isDirty ? 'Salve antes de testar: o teste usa as credenciais salvas.' : null">
                <UiButton class="max-sm:w-full" :loading="testing" :disabled="form.isDirty" @click="test">Testar conexão</UiButton>
            </UiTooltip>
            <UiButton variant="primary" type="submit" :form="formId" :loading="form.processing">Salvar</UiButton>
        </template>

        <ConfirmDialog v-model:request="confirmRequest" />
    </UiCard>
</template>
