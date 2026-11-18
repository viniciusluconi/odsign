<script setup lang="ts">
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { CircleAlert, CircleCheck, Plug } from '@/icons';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import UiCopyField from '@/Components/ui/UiCopyField.vue';
import UiEmptyState from '@/Components/ui/UiEmptyState.vue';
import UiSwitch from '@/Components/ui/UiSwitch.vue';
import { formatDate, relativeTime } from '@/lib/format';
import ConfirmDialog from './ConfirmDialog.vue';
import { useConfirm } from './useConfirm';

/**
 * Aplicativos OAuth (aplicativos conectados) em Superadmin › Integrações: os cadastrados pelo `php artisan
 * oauth:client`, com as contas conectadas, os endereços, a situação dos eventos do aplicativo e o liga e desliga
 * (desligado, o aplicativo não abre a autorização e os tokens dele deixam de valer).
 */
export interface OAuthClientRow {
    id: number;
    name: string;
    client_id: string;
    active: boolean;
    redirect_uris: string[];
    events_url: string | null;
    scopes: string[];
    active_connections: number;
    last_event: { event: string; at: string | null; ok: boolean; error: string | null } | null;
    failures_24h: number;
}
defineProps<{ clients: OAuthClientRow[] }>();
const busy = ref<number | null>(null);
const post = (c: OAuthClientRow, done?: () => void) =>
    router.post(route('superadmin.integrations.oauth.toggle', c.id), {}, { preserveScroll: true, onStart: () => (busy.value = c.id), onFinish: () => ((busy.value = null), done?.()) });
// Desligar corta o aplicativo de todas as contas na hora: confirma com o alcance, como as integrações. Ligar não pede.
const { request: confirmRequest, ask } = useConfirm();
function toggle(c: OAuthClientRow) {
    if (!c.active) return post(c);
    ask({
        title: `Desligar ${c.name}?`,
        details: [{ label: 'Contas conectadas', value: String(c.active_connections) }],
        body: ['O aplicativo deixa de abrir a autorização e os tokens dele param de valer em todas as contas, até você ligar de novo.'],
        confirm: 'Desligar',
        danger: true,
        run: (done) => post(c, done),
    });
}
</script>

<template>
    <UiCard title="Aplicativos OAuth" description="Sistemas que se conectam às contas pelo botão Conectar com ODSign (aplicativos conectados). Cadastro e troca do segredo: php artisan oauth:client." class="mt-6">
        <UiEmptyState v-if="!clients.length" title="Nenhum aplicativo cadastrado" description="Cadastre com php artisan oauth:client: o segredo aparece uma única vez.">
            <template #icon><Plug :size="28" /></template>
        </UiEmptyState>
        <ul v-else class="divide-y divide-ink-100">
            <li v-for="c in clients" :key="c.id" class="py-4 first:pt-0 last:pb-0">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <p class="font-medium">{{ c.name }}</p>
                            <UiBadge :tone="c.active ? 'success' : 'neutral'">{{ c.active ? 'Ativo' : 'Desativado' }}</UiBadge>
                            <span class="text-sm text-ink-700">{{ c.active_connections }} {{ c.active_connections === 1 ? 'conta conectada' : 'contas conectadas' }}</span>
                        </div>
                        <p class="mt-1 text-xs text-ink-700">Escopos: {{ c.scopes.join(', ') }}</p>
                    </div>
                    <UiSwitch :model-value="c.active" :label="c.active ? 'Ativo' : 'Desativado'" :disabled="busy === c.id" @update:model-value="toggle(c)" />
                </div>
                <div class="mt-3 grid grid-cols-1 gap-3 lg:grid-cols-2">
                    <UiCopyField label="client_id" :value="c.client_id" what="client_id" compact />
                    <UiCopyField v-for="(uri, i) in c.redirect_uris" :key="uri" :label="i === 0 ? 'Endereço de retorno' : `Endereço de retorno ${i + 1}`" :value="uri" what="Endereço" compact />
                </div>
                <div class="mt-3 text-sm">
                    <p v-if="!c.events_url" class="text-ink-700">Sem eventos do aplicativo.</p>
                    <template v-else>
                        <p class="break-all text-ink-700">Eventos em {{ c.events_url }}</p>
                        <p v-if="c.last_event" v-tooltip="formatDate(c.last_event.at)" class="mt-1 flex items-center gap-1.5">
                            <component :is="c.last_event.ok ? CircleCheck : CircleAlert" :size="16" :class="c.last_event.ok ? 'text-success-600' : 'text-danger-600'" filled />
                            Último evento {{ c.last_event.event }} {{ relativeTime(c.last_event.at) }}{{ c.last_event.ok ? '' : `: ${c.last_event.error ?? 'sem resposta'}` }}
                        </p>
                        <p v-else class="mt-1 text-ink-700">Nenhum evento enviado ainda.</p>
                        <p v-if="c.failures_24h" class="mt-1 text-danger-600">{{ c.failures_24h }} {{ c.failures_24h === 1 ? 'entrega falhou' : 'entregas falharam' }} nas últimas 24 h, depois das 3 tentativas.</p>
                    </template>
                </div>
            </li>
        </ul>
        <ConfirmDialog v-model:request="confirmRequest" />
    </UiCard>
</template>
