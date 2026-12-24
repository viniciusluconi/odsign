<script setup lang="ts">
import { computed, nextTick } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import SettingsLayout from '@/Layouts/SettingsLayout.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiSwitch from '@/Components/ui/UiSwitch.vue';
import PlanLock from '@/Components/Plans/PlanLock.vue';
import { useFeature } from '@/composables/useFeature';
import UiButton from '@/Components/ui/UiButton.vue';
import { focusInvalid } from '@/lib/scroll';
import { maskTaxId } from '@/lib/taxId';

const { has } = useFeature();

// Dados da empresa: os dados da conta e os padrões dos envelopes novos (valem para toda a conta). Os tokens da API ficam
// em Configurações › API (Pages/Settings/Api.vue), junto com os webhooks; o e-mail de abertura do documento, nas
// Preferências de notificação de cada remetente.
// Padrões dos envelopes: cada opção numa linha; os prazos aparecem só com a opção ligada (ou com erro neles) e continuam no
// envio do formulário, como antes. Os dois cartões são um formulário só: o Salvar do rodapé de cada um grava tudo, e um erro
// no outro cartão leva até ele.
const props = defineProps<{
    account: { name: string; document: string | null; email: string | null; plan: string | null; reminders: { enabled: boolean; delay: number; frequency: number }; expiration: { enabled: boolean; days: number; warn: number }; ai: { enabled: boolean } };
    /** Preencher com IA disponível na plataforma (funcionalidade e integração): só então a opção da conta aparece. */
    aiAvailable?: boolean;
}>();
const form = useForm({ name: props.account.name, document: props.account.document ?? '', email: props.account.email ?? '', reminders: { ...props.account.reminders }, expiration: { ...props.account.expiration }, ai: { ...props.account.ai } });
const taxId = computed({ get: () => form.document, set: (v: string | number | null | undefined) => (form.document = maskTaxId(String(v ?? ''), true)) });
const save = () => form.put(route('settings.account.update'), { preserveScroll: true, onError: () => void nextTick(() => focusInvalid()) });
</script>

<template>
    <Head title="Dados da empresa" />
    <SettingsLayout title="Dados da empresa" description="Os dados da empresa e os padrões dos envelopes novos valem para toda a conta.">
        <form class="grid grid-cols-1 gap-6" @submit.prevent="save">
            <UiCard title="Empresa">
                <div class="grid grid-cols-1 gap-x-4 gap-y-6 sm:grid-cols-2">
                    <div class="sm:col-span-2"><UiInput id="account-name" v-model="form.name" label="Nome" required :error="form.errors.name" /></div>
                    <UiInput id="account-document" v-model="taxId" label="CPF ou CNPJ" maxlength="18" autocomplete="off" spellcheck="false" help="Vai nas cobranças do plano." :error="form.errors.document" />
                    <UiInput id="account-email" v-model="form.email" label="E-mail de cobrança" type="email" help="Recebe as cobranças do plano." :error="form.errors.email" />
                </div>
                <div class="mt-5 flex flex-wrap items-center justify-between gap-x-4 gap-y-1 border-t border-outline-variant pt-4 text-sm">
                    <span class="text-on-surface-variant">Plano atual: <b class="font-semibold text-on-surface">{{ account.plan ?? 'Sem plano' }}</b></span>
                    <UiButton variant="link" :href="route('settings.plan')">Ver plano e cobrança</UiButton>
                </div>
                <template #footer><UiButton type="submit" variant="primary" :loading="form.processing">Salvar</UiButton></template>
            </UiCard>

            <UiCard title="Padrões dos envelopes" description="Valem para os envelopes novos. Em cada envelope, dá para mudar em Lembretes e expiração.">
                <div class="-my-4 divide-y divide-outline-variant">
                    <PlanLock v-if="!has('reminders')" feature="reminders" label="Lembretes automáticos" class="my-4" />
                    <div v-else class="py-4">
                        <UiSwitch v-model="form.reminders.enabled" label="Lembretes automáticos" description="Os envelopes novos saem com lembretes para quem ainda não assinou." />
                        <div v-if="form.reminders.enabled || form.errors['reminders.delay'] || form.errors['reminders.frequency']" class="mt-3 grid grid-cols-2 gap-4 sm:max-w-lg sm:pl-16.5">
                            <UiInput id="reminders-delay" v-model.number="form.reminders.delay" type="number" min="1" max="60" inputmode="numeric" label="Primeiro após (dias)" :error="form.errors['reminders.delay']" />
                            <UiInput id="reminders-frequency" v-model.number="form.reminders.frequency" type="number" min="1" max="60" inputmode="numeric" label="Repetir a cada (dias)" :error="form.errors['reminders.frequency']" />
                        </div>
                    </div>
                    <!-- Preencher com IA: desligada, nenhum documento da conta vai para a IA (a pergunta some para todos). -->
                    <div v-if="aiAvailable" class="py-4">
                        <UiSwitch v-model="form.ai.enabled" label="Preencher com IA" description="Ao adicionar um documento, o ODSign pergunta se a IA da Anthropic pode ler e preencher quem assina. Desligado, a pergunta não aparece e nenhum documento da conta vai para a IA." />
                    </div>
                    <div class="py-4">
                        <UiSwitch v-model="form.expiration.enabled" label="Prazo de validade" description="Os envelopes novos têm prazo para serem concluídos." />
                        <div v-if="form.expiration.enabled || form.errors['expiration.days'] || form.errors['expiration.warn']" class="mt-3 grid grid-cols-2 gap-4 sm:max-w-lg sm:pl-16.5">
                            <UiInput id="expiration-days" v-model.number="form.expiration.days" type="number" min="1" max="365" inputmode="numeric" label="Expira após (dias)" :error="form.errors['expiration.days']" />
                            <UiInput id="expiration-warn" v-model.number="form.expiration.warn" type="number" min="0" max="60" inputmode="numeric" label="Avisar antes (dias)" help="0 desliga o aviso." :error="form.errors['expiration.warn']" />
                        </div>
                    </div>
                </div>
                <template #footer><UiButton type="submit" variant="primary" :loading="form.processing">Salvar</UiButton></template>
            </UiCard>
        </form>
    </SettingsLayout>
</template>
