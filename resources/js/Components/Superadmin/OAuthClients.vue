<script setup lang="ts">
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { CircleAlert, CircleCheck, Plug } from '@/icons';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiCopyField from '@/Components/ui/UiCopyField.vue';
import UiIconAvatar from '@/Components/ui/UiIconAvatar.vue';
import UiSwitch from '@/Components/ui/UiSwitch.vue';
import { formatDate, relativeTime } from '@/lib/format';
import ConfirmDialog from '@/Components/ConfirmDialog.vue';
import { useConfirm } from '@/composables/useConfirm';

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
    <!-- Aplicativos OAuth em cartões (01/12/2026), na mesma grade das integrações (o pai é o <ul>): um por aplicativo, com
         o interruptor, as contas conectadas, os escopos, o client_id e os endereços de retorno para copiar e os eventos. -->
    <li v-if="!clients.length" class="ods-panel flex flex-col gap-4 p-6">
        <div class="flex items-start gap-3">
            <UiIconAvatar :icon="Plug" tone="accent" />
            <div class="min-w-0 flex-1">
                <p class="font-medium">Aplicativos OAuth</p>
                <p class="mt-0.5 text-sm text-on-surface-variant">Sistemas que se conectam às contas pelo botão Conectar com ODSign. Nenhum aplicativo cadastrado.</p>
            </div>
        </div>
        <p class="mt-auto text-xs text-on-surface-variant">Cadastre com <code>php artisan oauth:client</code>: o segredo aparece uma única vez.</p>
    </li>
    <li v-for="c in clients" :key="c.id" class="ods-panel flex flex-col gap-4 p-6">
        <div class="flex items-start gap-3">
            <UiIconAvatar :icon="Plug" :tone="c.active ? 'accent' : 'neutral'" />
            <div class="min-w-0 flex-1">
                <p class="truncate font-medium" v-tooltip.truncated="c.name">{{ c.name }}</p>
                <p class="mt-0.5 text-sm text-on-surface-variant">Aplicativo OAuth · {{ c.active_connections }} {{ c.active_connections === 1 ? 'conta conectada' : 'contas conectadas' }}</p>
            </div>
            <UiSwitch :model-value="c.active" :aria-label="c.active ? `Desativar ${c.name}` : `Ativar ${c.name}`" :disabled="busy === c.id" @update:model-value="toggle(c)" />
        </div>
        <p class="text-xs text-on-surface-variant">Escopos: {{ c.scopes.join(', ') }}</p>
        <div class="grid grid-cols-1 gap-3">
            <UiCopyField label="client_id" :value="c.client_id" what="client_id" compact />
            <UiCopyField v-for="(uri, i) in c.redirect_uris" :key="uri" :label="i === 0 ? 'Endereço de retorno' : `Endereço de retorno ${i + 1}`" :value="uri" what="Endereço" compact />
        </div>
        <div class="mt-auto space-y-1 border-t border-outline-variant pt-3 text-xs text-on-surface-variant">
            <div class="flex flex-wrap items-center gap-2">
                <UiBadge :tone="c.active ? 'success' : 'neutral'">{{ c.active ? 'Ativo' : 'Desativado' }}</UiBadge>
                <span v-if="!c.events_url">Sem eventos do aplicativo.</span>
                <span v-else class="min-w-0 break-all">Eventos em {{ c.events_url }}</span>
            </div>
            <template v-if="c.events_url">
                <p v-if="c.last_event" v-tooltip="formatDate(c.last_event.at)" class="flex items-center gap-1.5">
                    <component :is="c.last_event.ok ? CircleCheck : CircleAlert" :size="16" :class="c.last_event.ok ? 'text-success-600' : 'text-danger-600'" />
                    Último evento {{ c.last_event.event }} {{ relativeTime(c.last_event.at) }}{{ c.last_event.ok ? '' : `: ${c.last_event.error ?? 'sem resposta'}` }}
                </p>
                <p v-else>Nenhum evento enviado ainda.</p>
                <p v-if="c.failures_24h" class="text-danger-600">{{ c.failures_24h }} {{ c.failures_24h === 1 ? 'entrega falhou' : 'entregas falharam' }} nas últimas 24 h, depois das 3 tentativas.</p>
            </template>
        </div>
    </li>
    <ConfirmDialog v-model:request="confirmRequest" />
</template>
