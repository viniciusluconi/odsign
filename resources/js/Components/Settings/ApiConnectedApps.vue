<script setup lang="ts">
import { computed, ref } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import { Plug } from '@/icons';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import UiEmptyState from '@/Components/ui/UiEmptyState.vue';
import UiIconAvatar from '@/Components/ui/UiIconAvatar.vue';
import UiModal from '@/Components/ui/UiModal.vue';
import { formatDate, formatDateTime } from '@/lib/format';
import type { ConnectedApp } from './types';

/**
 * Aba Aplicativos conectados de Configurações › API: sistemas de outras empresas que um administrador
 * conectou à conta pelo botão "Conectar com ODSign" de cada um (OAuth). Mostra quem conectou, quando, as permissões e
 * o último uso, e Desconectar (com confirmação, sem Desfazer: os tokens param na hora e o aplicativo é avisado).
 * Vale em qualquer plano.
 */
const props = defineProps<{ connections: ConnectedApp[] }>();
const appName = computed(() => usePage().props.app.name);

const open = ref(false);
const target = ref<ConnectedApp | null>(null);
const busy = ref(false);
function ask(c: ConnectedApp) {
    target.value = c;
    open.value = true;
}
function disconnect() {
    if (!target.value) return;
    router.delete(route('settings.connections.destroy', target.value.id), {
        preserveScroll: true,
        onStart: () => (busy.value = true),
        onFinish: () => (busy.value = false),
        onSuccess: () => (open.value = false),
    });
}
const lastUse = (c: ConnectedApp) => (c.last_used_at ? formatDate(c.last_used_at) : 'Nunca usado');
const count = computed(() => props.connections.length);
</script>

<template>
    <div class="space-y-4">
        <p class="text-sm text-ink-700">
            Aplicativos que um administrador conectou à conta pelo próprio aplicativo, com o botão "Conectar com o {{ appName }}". Cada um age em nome de quem autorizou e só com as permissões aceitas.
        </p>
        <UiCard :padded="false">
            <UiEmptyState v-if="!count" title="Nenhum aplicativo conectado" :description="`Para conectar, use o botão Conectar com o ${appName} dentro do próprio aplicativo.`">
                <template #icon><Plug :size="28" /></template>
            </UiEmptyState>
            <div v-else class="relative overflow-x-auto">
                <table class="ods-table">
                    <thead>
                        <tr>
                            <th>Aplicativo</th>
                            <th class="hidden md:table-cell">Conectado por</th>
                            <th class="hidden xl:table-cell">Permissões</th>
                            <th class="hidden sm:table-cell">Último uso</th>
                            <th class="w-12"><span class="sr-only">Ações</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="c in connections" :key="c.id">
                            <td class="w-full max-w-0 md:w-auto md:max-w-none">
                                <div class="flex items-center gap-3">
                                    <img v-if="c.app.logo_url" :src="c.app.logo_url" alt="" referrerpolicy="no-referrer" class="size-10 shrink-0 rounded-canto object-contain" />
                                    <UiIconAvatar v-else :icon="Plug" :color-index="c.id" size="md" />
                                    <div class="min-w-0">
                                        <p v-tooltip.truncated="c.app.name ?? ''" class="truncate font-medium">{{ c.app.name }}</p>
                                        <p class="text-xs text-ink-700">Conectado em {{ formatDateTime(c.connected_at) }}</p>
                                        <!-- Celular: o essencial das colunas escondidas. -->
                                        <p v-if="c.connected_by" class="text-xs text-ink-700 md:hidden">Por {{ c.connected_by }}</p>
                                        <p class="text-xs text-ink-700 sm:hidden">{{ c.last_used_at ? `Último uso em ${formatDateTime(c.last_used_at)}` : 'Nunca usado' }}</p>
                                        <p v-if="c.scopes.length" class="text-xs text-ink-700 [overflow-wrap:anywhere] xl:hidden">Permissões: {{ c.scopes.map((scope) => scope.label).join(', ') }}</p>
                                    </div>
                                </div>
                            </td>
                            <td class="hidden md:table-cell">{{ c.connected_by ?? '—' }}</td>
                            <td class="hidden xl:table-cell">
                                <ul class="space-y-0.5 text-sm text-ink-700">
                                    <li v-for="s in c.scopes" :key="s.key">{{ s.label }}</li>
                                </ul>
                            </td>
                            <td class="hidden whitespace-nowrap sm:table-cell" :class="{ 'text-ink-700': !c.last_used_at }">{{ lastUse(c) }}</td>
                            <td class="text-right"><UiButton size="sm" variant="ghost" :aria-label="`Desconectar ${c.app.name}`" @click="ask(c)">Desconectar</UiButton></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </UiCard>
        <UiModal v-model:open="open" :title="`Desconectar ${target?.app.name ?? ''}?`" size="sm">
            <p class="text-sm text-ink-700">
                O {{ target?.app.name }} perde o acesso à conta na hora e é avisado. Os envelopes e documentos continuam no {{ appName }}. Para voltar a usar, um administrador conecta de novo pelo próprio aplicativo.
            </p>
            <template #footer>
                <UiButton variant="ghost" @click="open = false">Cancelar</UiButton>
                <UiButton variant="danger" :loading="busy" @click="disconnect">Desconectar</UiButton>
            </template>
        </UiModal>
    </div>
</template>
