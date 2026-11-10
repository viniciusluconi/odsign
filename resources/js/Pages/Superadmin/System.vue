<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { CircleCheck, CircleAlert, CircleMinus } from '@lucide/vue';
import SuperadminLayout from '@/Layouts/SuperadminLayout.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiAlert from '@/Components/ui/UiAlert.vue';

const props = defineProps<{
    health: Record<string, { ok: boolean | null; error?: string | null; driver?: string; disk?: string; pending?: number | null; failed?: number | null }>;
    details: { app_version: string; laravel: string; php: string; environment: string; debug: boolean; maintenance: boolean; disk_free_gb: number | null; disk_total_gb: number | null; load: number[] | null; memory: { total_mb: number; available_mb: number } | null; qpdf: boolean; gotenberg: boolean };
    errors: { at: string; level: string; message: string }[];
    actions: Record<string, string>;
    settings: { app_name: string; mail_from_address: string | null; mail_from_name: string | null; logo_url: string | null };
    maintenanceSecret: string | null;
}>();
const form = useForm({ ...props.settings });
const names: Record<string, string> = { database: 'Banco de dados', cache: 'Cache', redis: 'Redis', storage: 'Armazenamento', queue: 'Filas' };
const run = (a: string) => router.post(route('superadmin.system.action', a), {}, { preserveScroll: true });
</script>

<template>
    <Head title="Sistema" />
    <SuperadminLayout title="Sistema">
        <UiAlert v-if="details.maintenance" tone="warning" class="mb-4" title="Modo manutenção ativo">Usuários veem a página de manutenção. <span v-if="maintenanceSecret">Acesso: /{{ maintenanceSecret }}</span></UiAlert>
        <div class="grid gap-6 lg:grid-cols-3">
            <UiCard title="Versões e recursos">
                <dl class="space-y-1 text-sm">
                    <div>App: <b>{{ details.app_version }}</b> · Laravel {{ details.laravel }} · PHP {{ details.php }}</div>
                    <div>Ambiente: {{ details.environment }}{{ details.debug ? ' (debug ligado)' : '' }}</div>
                    <div v-if="details.disk_total_gb">Disco: {{ details.disk_free_gb }} GB livres de {{ details.disk_total_gb }} GB</div>
                    <div v-if="details.memory">Memória: {{ details.memory.available_mb }} MB livres de {{ details.memory.total_mb }} MB</div>
                    <div v-if="details.load">Carga (CPU): {{ details.load.join(' / ') }}</div>
                    <div>qpdf (normalização de PDF): {{ details.qpdf ? 'disponível' : 'ausente' }}</div>
                    <div>Conversão DOCX (Gotenberg): {{ details.gotenberg ? 'configurada' : 'não configurada' }}</div>
                </dl>
            </UiCard>
            <UiCard title="Saúde">
                <ul class="space-y-2">
                    <li v-for="(c, k) in health" :key="k" class="flex items-start gap-2 text-sm">
                        <CircleCheck v-if="c.ok" :size="18" class="text-success-600" /><CircleAlert v-else-if="c.ok === false" :size="18" class="text-danger-600" /><CircleMinus v-else :size="18" class="text-ink-500" />
                        <span><b>{{ names[k] }}</b> {{ c.driver ?? c.disk ?? '' }}<span v-if="k === 'queue'"> · {{ c.pending ?? 0 }} pendente(s), {{ c.failed ?? 0 }} falho(s)</span><span v-if="c.error" class="block text-ink-700">{{ c.error }}</span></span>
                    </li>
                </ul>
            </UiCard>
            <UiCard title="Ações">
                <div class="grid gap-2">
                    <UiButton v-for="(label, key) in actions" :key="key" :variant="String(key).startsWith('maintenance') ? 'secondary' : 'secondary'" :disabled="(key === 'maintenance-on' && details.maintenance) || (key === 'maintenance-off' && !details.maintenance)" @click="run(String(key))">{{ label }}</UiButton>
                </div>
                <p class="mt-3 text-xs text-ink-700">Somente ações predefinidas. Docker e atualizações: fase 2.</p>
            </UiCard>
        </div>
        <div class="mt-6 grid gap-6 lg:grid-cols-2">
            <UiCard title="Configurações gerais">
                <form class="space-y-3" @submit.prevent="form.put(route('superadmin.system.settings'), { preserveScroll: true })">
                    <UiInput v-model="form.app_name" label="Nome do sistema" required :error="form.errors.app_name" />
                    <UiInput v-model="form.logo_url" label="URL do logotipo" type="url" :error="form.errors.logo_url" />
                    <div class="grid grid-cols-2 gap-3"><UiInput v-model="form.mail_from_address" label="E-mail remetente" type="email" /><UiInput v-model="form.mail_from_name" label="Nome remetente" /></div>
                    <UiButton type="submit" variant="primary" :loading="form.processing">Salvar</UiButton>
                </form>
            </UiCard>
            <UiCard title="Últimos erros" :padded="false">
                <ul v-if="errors.length" class="divide-y divide-ink-100 text-xs">
                    <li v-for="(e, i) in errors" :key="i" class="px-5 py-2"><span class="text-ink-700">{{ e.at }}</span> <b class="text-danger-600">{{ e.level }}</b> {{ e.message }}</li>
                </ul>
                <p v-else class="p-5 text-sm text-ink-700">Nenhum erro registrado no log.</p>
            </UiCard>
        </div>
    </SuperadminLayout>
</template>
