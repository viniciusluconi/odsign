<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import SettingsLayout from '@/Layouts/SettingsLayout.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiSwitch from '@/Components/ui/UiSwitch.vue';
import UiButton from '@/Components/ui/UiButton.vue';

// Os tokens da API ficam em Configurações › API (Pages/Settings/Api.vue), junto com os webhooks.
// Padrões dos envelopes: cada opção numa linha; os prazos aparecem só com a opção ligada (ou com erro neles) e continuam no
// envio do formulário, como antes.
const props = defineProps<{
    account: { name: string; document: string | null; email: string | null; plan: string | null; reminders: { enabled: boolean; delay: number; frequency: number }; expiration: { enabled: boolean; days: number; warn: number }; notify_viewed: boolean };
}>();
const form = useForm({ name: props.account.name, document: props.account.document ?? '', email: props.account.email ?? '', reminders: { ...props.account.reminders }, expiration: { ...props.account.expiration }, notify_viewed: props.account.notify_viewed });
</script>

<template>
    <Head title="Conta" />
    <SettingsLayout title="Configurações da conta" width="max-w-4xl">
        <form class="grid max-w-4xl grid-cols-1 gap-6" @submit.prevent="form.put(route('settings.account.update'), { preserveScroll: true })">
            <UiCard title="Empresa">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div class="sm:col-span-2"><UiInput id="account-name" v-model="form.name" label="Nome" required :error="form.errors.name" /></div>
                    <UiInput id="account-document" v-model="form.document" label="CPF ou CNPJ" :error="form.errors.document" />
                    <UiInput id="account-email" v-model="form.email" label="E-mail de cobrança" type="email" help="Recebe as cobranças do plano." :error="form.errors.email" />
                </div>
                <div class="mt-5 flex flex-wrap items-center justify-between gap-x-4 gap-y-1 border-t border-linha-tabela pt-4 text-sm">
                    <span class="text-ink-700">Plano atual: <b class="font-semibold text-ink-900">{{ account.plan ?? 'Sem plano' }}</b></span>
                    <Link :href="route('settings.plan')" class="font-medium text-accent-600 hover:underline">Ver plano e cobrança</Link>
                </div>
            </UiCard>

            <UiCard title="Padrões dos envelopes" description="Valem para os envelopes novos. Em cada envelope, dá para mudar em Lembretes e expiração.">
                <div class="-my-4 divide-y divide-linha-tabela">
                    <div class="py-4">
                        <UiSwitch v-model="form.reminders.enabled" label="Lembretes automáticos" description="Os envelopes novos saem com lembretes para quem ainda não assinou." />
                        <div v-if="form.reminders.enabled || form.errors['reminders.delay'] || form.errors['reminders.frequency']" class="mt-3 grid grid-cols-2 gap-3 sm:max-w-md sm:pl-12">
                            <UiInput id="reminders-delay" v-model.number="form.reminders.delay" type="number" min="1" max="60" inputmode="numeric" label="Primeiro após (dias)" :error="form.errors['reminders.delay']" />
                            <UiInput id="reminders-frequency" v-model.number="form.reminders.frequency" type="number" min="1" max="60" inputmode="numeric" label="Repetir a cada (dias)" :error="form.errors['reminders.frequency']" />
                        </div>
                    </div>
                    <div class="py-4">
                        <UiSwitch v-model="form.expiration.enabled" label="Prazo de validade" description="Os envelopes novos têm prazo para serem concluídos." />
                        <div v-if="form.expiration.enabled || form.errors['expiration.days'] || form.errors['expiration.warn']" class="mt-3 grid grid-cols-2 gap-3 sm:max-w-md sm:pl-12">
                            <UiInput id="expiration-days" v-model.number="form.expiration.days" type="number" min="1" max="365" inputmode="numeric" label="Expira após (dias)" :error="form.errors['expiration.days']" />
                            <UiInput id="expiration-warn" v-model.number="form.expiration.warn" type="number" min="0" max="60" inputmode="numeric" label="Avisar antes (dias)" help="0 desliga o aviso." :error="form.errors['expiration.warn']" />
                        </div>
                    </div>
                    <div class="py-4">
                        <UiSwitch v-model="form.notify_viewed" label="Aviso de abertura" description="O remetente recebe um e-mail quando cada destinatário abre o documento." />
                    </div>
                </div>
            </UiCard>

            <div class="flex justify-end">
                <UiButton type="submit" variant="primary" :loading="form.processing" class="max-sm:w-full">Salvar</UiButton>
            </div>
        </form>
    </SettingsLayout>
</template>
