<script setup lang="ts">
import { reactive, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { CircleCheck, CircleAlert } from '@lucide/vue';
import SuperadminLayout from '@/Layouts/SuperadminLayout.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiSelect from '@/Components/ui/UiSelect.vue';
import UiSwitch from '@/Components/ui/UiSwitch.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import { formatDate } from '@/lib/format';

interface I { type: string; active: boolean; credentials: Record<string, string | null>; last_tested_at: string | null; last_test_ok: boolean | null; last_error: string | null }
const props = defineProps<{ integrations: Record<string, I>; webhookUrl: string; envFallback: Record<string, boolean> }>();
type Form = { active: boolean; credentials: Record<string, string | null> };
const forms = reactive<Record<string, Form>>(Object.fromEntries(Object.entries(props.integrations).map(([k, v]) => [k, { active: v.active, credentials: { ...v.credentials } }])));
const testTo = ref('');
const testUrl = ref('');
const save = (t: string) => router.put(route('superadmin.integrations.update', t), forms[t] as any, { preserveScroll: true });
const test = (t: string) => router.post(route('superadmin.integrations.test', t), { to: testTo.value, url: testUrl.value }, { preserveScroll: true });
const cards = [
    { type: 'asaas', title: 'Asaas (cobranças)' },
    { type: 's3', title: 'Armazenamento S3 / compatível' },
    { type: 'mail', title: 'E-mail (SMTP ou SES)' },
    { type: 'webhooks', title: 'Webhooks de saída' },
];
</script>

<template>
    <Head title="Integrações" />
    <SuperadminLayout title="Integrações">
        <p class="mb-4 text-sm text-ink-700">Credenciais ficam cifradas no banco e aparecem mascaradas. Quando ativas, têm prioridade sobre o <code>.env</code>. Para manter um segredo, deixe o valor mascarado.</p>
        <div class="grid gap-6 xl:grid-cols-2">
            <UiCard v-for="c in cards" :key="c.type" :title="c.title">
                <template #actions><UiSwitch v-model="forms[c.type].active" label="Ativa" /></template>
                <div class="space-y-3">
                    <div v-if="c.type === 'asaas'" class="space-y-3">
                        <UiInput v-model="forms.asaas.credentials.api_key" label="API key" autocomplete="off" />
                        <UiSelect v-model="forms.asaas.credentials.environment" label="Ambiente" :options="[{ value: 'sandbox', label: 'Sandbox' }, { value: 'production', label: 'Produção' }]" />
                        <UiInput v-model="forms.asaas.credentials.webhook_token" label="Token do webhook" help="Configure o mesmo token no painel do Asaas." autocomplete="off" />
                        <UiInput :model-value="webhookUrl" label="URL do webhook (cole no Asaas)" readonly />
                    </div>
                    <div v-else-if="c.type === 's3'" class="space-y-3">
                        <div class="grid grid-cols-2 gap-3"><UiInput v-model="forms.s3.credentials.key" label="Access key" autocomplete="off" /><UiInput v-model="forms.s3.credentials.secret" label="Secret" autocomplete="off" /></div>
                        <div class="grid grid-cols-2 gap-3"><UiInput v-model="forms.s3.credentials.region" label="Região" placeholder="us-east-1" /><UiInput v-model="forms.s3.credentials.bucket" label="Bucket" /></div>
                        <UiInput v-model="forms.s3.credentials.endpoint" label="Endpoint (opcional)" placeholder="Para MinIO, R2, Wasabi etc." />
                    </div>
                    <div v-else-if="c.type === 'mail'" class="space-y-3">
                        <UiSelect v-model="forms.mail.credentials.driver" label="Envio por" :options="[{ value: 'smtp', label: 'SMTP' }, { value: 'ses', label: 'Amazon SES' }]" />
                        <div v-if="(forms.mail.credentials.driver ?? 'smtp') === 'smtp'" class="space-y-3">
                            <div class="grid grid-cols-3 gap-3"><UiInput v-model="forms.mail.credentials.host" label="Servidor" class="col-span-2" /><UiInput v-model="forms.mail.credentials.port" label="Porta" /></div>
                            <div class="grid grid-cols-3 gap-3"><UiInput v-model="forms.mail.credentials.username" label="Usuário" /><UiInput v-model="forms.mail.credentials.password" label="Senha" autocomplete="off" /><UiSelect v-model="forms.mail.credentials.encryption" label="Segurança" :options="[{ value: 'tls', label: 'TLS' }, { value: 'ssl', label: 'SSL' }, { value: 'none', label: 'Nenhuma' }]" /></div>
                        </div>
                        <div v-else class="grid grid-cols-3 gap-3"><UiInput v-model="forms.mail.credentials.key" label="Key" /><UiInput v-model="forms.mail.credentials.secret" label="Secret" /><UiInput v-model="forms.mail.credentials.region" label="Região" /></div>
                        <div class="grid grid-cols-2 gap-3"><UiInput v-model="forms.mail.credentials.from_address" label="Remetente (e-mail)" /><UiInput v-model="forms.mail.credentials.from_name" label="Remetente (nome)" /></div>
                        <UiInput v-model="testTo" label="Enviar teste para" type="email" placeholder="seu e-mail (padrão)" />
                    </div>
                    <div v-else class="space-y-3">
                        <p class="text-sm text-ink-700">Os webhooks de cada conta são cadastrados em Configurações › Webhooks. Aqui fica o tempo limite global e um teste rápido de URL.</p>
                        <UiInput v-model="forms.webhooks.credentials.timeout" type="number" label="Tempo limite (s)" />
                        <UiInput v-model="testUrl" label="URL para teste" type="url" />
                    </div>
                    <p class="flex items-center gap-1 text-sm" :class="integrations[c.type].last_test_ok ? 'text-success-600' : integrations[c.type].last_test_ok === false ? 'text-danger-600' : 'text-ink-700'">
                        <CircleCheck v-if="integrations[c.type].last_test_ok" :size="16" /><CircleAlert v-else-if="integrations[c.type].last_test_ok === false" :size="16" />
                        {{ integrations[c.type].last_tested_at ? `Último teste: ${formatDate(integrations[c.type].last_tested_at)}` : 'Nunca testada' }}{{ integrations[c.type].last_error ? ` — ${integrations[c.type].last_error}` : '' }}
                    </p>
                    <p v-if="!forms[c.type].active && envFallback[c.type]" class="text-xs text-ink-700">Desligada: usando configuração do .env.</p>
                    <div class="flex gap-2"><UiButton variant="primary" @click="save(c.type)">Salvar</UiButton><UiButton variant="secondary" @click="test(c.type)">Testar conexão</UiButton></div>
                </div>
            </UiCard>
        </div>
    </SuperadminLayout>
</template>
