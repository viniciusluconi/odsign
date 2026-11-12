<script setup lang="ts">
import { ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import SettingsLayout from '@/Layouts/SettingsLayout.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiSwitch from '@/Components/ui/UiSwitch.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiAlert from '@/Components/ui/UiAlert.vue';
import { formatDate } from '@/lib/format';

const props = defineProps<{
    account: { name: string; document: string | null; email: string | null; plan: string | null; reminders: { enabled: boolean; delay: number; frequency: number }; expiration: { enabled: boolean; days: number; warn: number }; notify_viewed: boolean };
    tokens: { id: number; name: string; last_used_at: string | null; created_at: string }[];
    newToken: string | null;
}>();
const form = useForm({ name: props.account.name, document: props.account.document ?? '', email: props.account.email ?? '', reminders: { ...props.account.reminders }, expiration: { ...props.account.expiration }, notify_viewed: props.account.notify_viewed });
const tokenName = ref('');
</script>

<template>
    <Head title="Conta" />
    <SettingsLayout title="Configurações da conta">
        <form class="grid max-w-4xl gap-6" @submit.prevent="form.put(route('settings.account.update'), { preserveScroll: true })">
            <UiCard title="Empresa">
                <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
                    <UiInput v-model="form.name" label="Nome" required :error="form.errors.name" />
                    <UiInput v-model="form.document" label="CPF/CNPJ" />
                    <UiInput v-model="form.email" label="E-mail de cobrança" type="email" />
                </div>
                <p class="mt-3 text-sm text-ink-700">
                    Plano atual: <b>{{ account.plan ?? '—' }}</b> ·
                    <Link :href="route('settings.plan')" class="text-accent-600 hover:underline">Plano e cobrança</Link>
                </p>
            </UiCard>
            <UiCard title="Padrões dos envelopes">
                <div class="grid grid-cols-1 gap-6 md:grid-cols-2">
                    <div class="space-y-3">
                        <UiSwitch v-model="form.reminders.enabled" label="Lembretes automáticos ligados por padrão" />
                        <div class="grid grid-cols-2 gap-3">
                            <UiInput v-model.number="form.reminders.delay" type="number" min="1" label="Dias até o 1º" />
                            <UiInput v-model.number="form.reminders.frequency" type="number" min="1" label="Intervalo (dias)" />
                        </div>
                    </div>
                    <div class="space-y-3">
                        <UiSwitch v-model="form.expiration.enabled" label="Envelopes expiram" />
                        <div class="grid grid-cols-2 gap-3">
                            <UiInput v-model.number="form.expiration.days" type="number" min="1" label="Dias até expirar" />
                            <UiInput v-model.number="form.expiration.warn" type="number" min="0" label="Avisar dias antes" />
                        </div>
                    </div>
                </div>
                <UiSwitch v-model="form.notify_viewed" class="mt-4" label="Avisar o remetente quando o destinatário abrir o documento" />
            </UiCard>
            <div><UiButton type="submit" variant="primary" :loading="form.processing">Salvar</UiButton></div>
        </form>
        <UiCard title="Tokens da API" class="mt-6 max-w-4xl">
            <UiAlert v-if="newToken" tone="success" class="mb-4" title="Copie seu token agora"><code class="break-all">{{ newToken }}</code></UiAlert>
            <p class="mb-3 text-sm text-ink-700">Use no cabeçalho <code>Authorization: Bearer &lt;token&gt;</code> da API <code>/api/v1</code>.</p>
            <form class="flex gap-3" @submit.prevent="router.post(route('settings.token.create'), { name: tokenName }, { preserveScroll: true, onSuccess: () => (tokenName = '') })">
                <UiInput v-model="tokenName" placeholder="Nome do token (ex.: ERP)" required class="flex-1" />
                <UiButton type="submit" variant="secondary">Criar token</UiButton>
            </form>
            <ul class="mt-4 divide-y divide-ink-100 text-sm">
                <li v-for="t in tokens" :key="t.id" class="flex justify-between py-2"><span>{{ t.name }}</span><span class="text-ink-700">criado {{ formatDate(t.created_at, false) }} · último uso {{ formatDate(t.last_used_at) }}</span></li>
            </ul>
        </UiCard>
    </SettingsLayout>
</template>
