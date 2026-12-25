<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { CircleAlert, CircleCheck, CircleMinus, ExternalLink } from '@/icons';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiSwitch from '@/Components/ui/UiSwitch.vue';
import UiTooltip from '@/Components/ui/UiTooltip.vue';
import ConfirmDialog from '@/Components/ConfirmDialog.vue';
import { useConfirm } from '@/composables/useConfirm';
import { TONE_TEXT } from '@/lib/tones';
import { formatDateTime, relativeTime } from '@/lib/format';
import type { FirebaseSms } from './types';

/**
 * Firebase nos códigos por SMS do site (aba Conexão de Superadmin › SMS, docs/integracoes/sms.md): a configuração
 * pública do app Web do Firebase, o liga/desliga e o teste. Salvar e testar usam as rotas de Integrações (integração
 * `firebase_sms`). Desligado, os códigos saem pela SMS Mais.
 */
/** `replaced`: os códigos da conta saem pela Comtele, e aqui fica só o de quem assina. */
const props = defineProps<{ firebase: FirebaseSms; replaced: boolean }>();

type Credentials = { api_key: string | null; project_id: string | null; app_id: string | null };
const form = useForm<{ active: boolean; credentials: Credentials }>({ active: false, credentials: { api_key: null, project_id: null, app_id: null } });
watch(
    () => props.firebase,
    (f) => {
        form.defaults({ active: f.active, credentials: { api_key: f.credentials.api_key ?? null, project_id: f.credentials.project_id ?? null, app_id: f.credentials.app_id ?? null } });
        form.reset();
        form.clearErrors();
    },
    { immediate: true },
);
const setCredential = (k: keyof Credentials, v: string | number | null | undefined) => (form.credentials = { ...form.credentials, [k]: v === null || v === undefined ? null : String(v) });
const err = (k: keyof Credentials) => (form.errors as Record<string, string | undefined>)[`credentials.${k}`];

const state = computed(() => {
    const f = props.firebase;
    if (!f.active) return { tone: 'neutral' as const, label: 'Desligado', detail: 'Os códigos por SMS saem pela SMS Mais.' };
    if (!f.ready) return { tone: 'warning' as const, label: 'Configuração incompleta', detail: 'Informe a chave da API Web, o ID do projeto e o ID do app Web.' };
    if (f.last_test_ok === false) return { tone: 'danger' as const, label: 'Com erro no último teste', detail: f.last_error ?? 'Teste de novo.' };
    return { tone: 'success' as const, label: 'Ligado', detail: '' };
});

const save = (done?: () => void) => form.put(route('superadmin.integrations.update', 'firebase_sms'), { preserveScroll: true, onFinish: () => done?.() });
const { request: confirmRequest, ask } = useConfirm();
function submit() {
    if (!props.firebase.active || form.active) return save();
    ask({
        title: 'Desligar o Firebase nos códigos por SMS?',
        body: [`${props.replaced ? 'O código do signatário passa' : 'Os códigos da conta e do signatário passam'} a sair pela SMS Mais.`, 'A configuração continua salva; para voltar, ligue de novo e salve.'],
        confirm: 'Desligar',
        danger: true,
        run: (done) => save(done),
    });
}
const formId = 'sms-firebase';
const dirty = computed(() => form.isDirty);
const saving = computed(() => form.processing);
const testing = ref(false);
function test() {
    router.post(route('superadmin.integrations.test', 'firebase_sms'), {}, { preserveScroll: true, onStart: () => (testing.value = true), onFinish: () => (testing.value = false) });
}
</script>

<template>
    <UiCard title="Firebase" :description="`${replaced ? 'Código do signatário; os da conta saem pela Comtele' : 'Método principal dos códigos digitados no site (os da conta e o do signatário)'}. Se o Firebase não enviar, o código sai pela SMS Mais na hora.`">
        <div class="space-y-6">
            <div class="flex items-start gap-3">
                <component :is="state.tone === 'success' ? CircleCheck : state.tone === 'neutral' ? CircleMinus : CircleAlert" :size="20" class="shrink-0" :class="TONE_TEXT[state.tone]" />
                <div class="min-w-0 text-sm">
                    <p class="font-medium">{{ state.label }}</p>
                    <p v-if="state.detail" class="break-words text-on-surface-variant">{{ state.detail }}</p>
                    <p class="mt-1 text-xs text-on-surface-variant">Último teste: {{ firebase.last_tested_at ? `${relativeTime(firebase.last_tested_at)} (${formatDateTime(firebase.last_tested_at)})` : 'nunca' }}</p>
                </div>
            </div>

            <form :id="formId" class="space-y-6" @submit.prevent="submit">
                <UiSwitch v-model="form.active" label="Ativo no painel" description="Ligado: o navegador pede os códigos ao Firebase. Desligado: tudo sai pela SMS Mais." />
                <UiInput :model-value="form.credentials.api_key" @update:model-value="(v) => setCredential('api_key', v)" label="Chave da API Web" placeholder="AIza..." autocomplete="off" help="Console do Firebase › Configurações do projeto › Seus aplicativos › app Web (apiKey)." :error="err('api_key')" />
                <UiInput :model-value="form.credentials.project_id" @update:model-value="(v) => setCredential('project_id', v)" label="ID do projeto" placeholder="odsign-76992" autocomplete="off" :error="err('project_id')" />
                <UiInput :model-value="form.credentials.app_id" @update:model-value="(v) => setCredential('app_id', v)" label="ID do app Web" placeholder="1:000000000000:web:..." autocomplete="off" :error="err('app_id')" />
                <p class="text-xs text-on-surface-variant">São os valores públicos do SDK do Firebase. No console, ligue o provedor Telefone, autorize o domínio do app e limite a região de SMS ao Brasil. A conta de serviço da integração FCM apaga os usuários que o Firebase cria a cada código.</p>
                <p v-if="form.isDirty" class="text-xs text-on-surface-variant">Salve antes de testar: o teste usa a configuração salva.</p>
            </form>
            <UiButton variant="ghost" size="sm" class="-ml-3 self-start" href="https://console.firebase.google.com/" external target="_blank" rel="noopener">Console do Firebase<ExternalLink :size="18" aria-hidden="true" /></UiButton>
        </div>
        <template #footer>
            <UiTooltip :text="dirty ? 'Salve antes de testar: o teste usa a configuração salva.' : null">
                <UiButton class="max-sm:w-full" :loading="testing" :disabled="dirty" @click="test">Testar conexão</UiButton>
            </UiTooltip>
            <UiButton variant="primary" type="submit" :form="formId" :loading="saving">Salvar</UiButton>
        </template>

        <ConfirmDialog v-model:request="confirmRequest" />
    </UiCard>
</template>
