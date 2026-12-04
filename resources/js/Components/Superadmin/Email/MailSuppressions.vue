<script setup lang="ts">
import { onMounted, ref, watch } from 'vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiEmptyState from '@/Components/ui/UiEmptyState.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiModal from '@/Components/ui/UiModal.vue';
import UiSpinner from '@/Components/ui/UiSpinner.vue';
import UiSwitch from '@/Components/ui/UiSwitch.vue';
import { formatDateTime } from '@/lib/format';
import { http, HttpError } from '@/lib/http';
import { toast } from '@/lib/toast';

/** Endereços bloqueados por devolução (ou à mão): os e-mails para eles não saem, menos os de código e senha. */
interface Row { id: number; email: string; reason: 'hard_bounce' | 'soft_bounce' | 'manual'; detail: string | null; bounce_count: number; last_event_at: string | null; suppressed_until: string | null; active: boolean }
const emit = defineEmits<{ changed: [] }>();
const REASON = { hard_bounce: 'Devolução permanente', soft_bounce: 'Devoluções seguidas', manual: 'Bloqueio manual' };
const onlyActive = ref(true);
const page = ref(1);
const data = ref<{ data: Row[]; page: number; perPage: number; total: number } | null>(null);
const adding = ref(false);
const email = ref('');
const busy = ref(false);
async function load() {
    try {
        data.value = await http(route('superadmin.email.suppressions', { active: onlyActive.value ? 1 : 0, page: page.value }));
    } catch (e) {
        toast(e instanceof HttpError ? e.message : 'Não foi possível carregar os bloqueados.', 'error');
    }
}
watch([onlyActive, page], load);
onMounted(load);
async function release(r: Row) {
    try {
        await http(route('superadmin.email.release', { suppression: r.id }), 'DELETE');
        toast('Endereço liberado para novos envios.');
        emit('changed');
        load();
    } catch (e) {
        toast(e instanceof HttpError ? e.message : 'Não foi possível liberar.', 'error');
    }
}
async function block() {
    busy.value = true;
    try {
        await http(route('superadmin.email.block'), 'POST', { email: email.value.trim() });
        toast('Endereço bloqueado.');
        adding.value = false;
        email.value = '';
        emit('changed');
        load();
    } catch (e) {
        toast(e instanceof HttpError ? e.message : 'Não foi possível bloquear.', 'error');
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <div class="ods-panel">
        <div class="flex flex-wrap items-center gap-3 border-b border-outline-variant px-4 py-3 sm:px-6">
            <UiSwitch v-model="onlyActive" label="Só os bloqueados" />
            <UiButton class="ml-auto" variant="secondary" size="sm" @click="adding = true">Bloquear endereço</UiButton>
        </div>
        <div v-if="!data" class="flex justify-center p-8"><UiSpinner /></div>
        <UiEmptyState v-else-if="!data.data.length" title="Nenhum endereço bloqueado" description="As devoluções permanentes aparecem aqui automaticamente." compact class="p-8" />
        <ul v-else class="divide-y divide-outline-variant">
            <li v-for="r in data.data" :key="r.id" class="flex min-h-14 flex-wrap items-center gap-3 px-4 py-3 sm:px-6">
                <div class="min-w-0 flex-1">
                    <p class="font-medium break-all">{{ r.email }}</p>
                    <p class="text-sm text-on-surface-variant">{{ REASON[r.reason] }}{{ r.reason === 'soft_bounce' ? ` (${r.bounce_count})` : '' }} · {{ formatDateTime(r.last_event_at) }}</p>
                    <p v-if="r.detail" class="mt-0.5 text-xs break-words text-on-surface-variant">{{ r.detail.slice(0, 180) }}</p>
                </div>
                <UiBadge :tone="r.active ? 'danger' : 'neutral'">{{ r.active ? (r.suppressed_until ? `Até ${formatDateTime(r.suppressed_until)}` : 'Bloqueado') : 'Liberado' }}</UiBadge>
                <UiButton v-if="r.active" variant="secondary" size="sm" @click="release(r)">Liberar</UiButton>
            </li>
        </ul>
        <div v-if="data && data.total > data.perPage" class="flex items-center justify-between border-t border-outline-variant px-4 py-2 text-sm sm:px-6 text-on-surface-variant">
            <UiButton variant="ghost" size="sm" :disabled="page <= 1" @click="page--">Anterior</UiButton>
            <span>Página {{ page }} de {{ Math.ceil(data.total / data.perPage) }}</span>
            <UiButton variant="ghost" size="sm" :disabled="page * data.perPage >= data.total" @click="page++">Próxima</UiButton>
        </div>
        <UiModal v-model:open="adding" title="Bloquear endereço" size="sm">
            <UiInput v-model="email" label="E-mail" type="email" help="Os e-mails de código e de senha continuam saindo para este endereço." />
            <template #footer>
                <UiButton variant="secondary" @click="adding = false">Cancelar</UiButton>
                <UiButton :loading="busy" :disabled="!email.trim()" @click="block">Bloquear</UiButton>
            </template>
        </UiModal>
    </div>
</template>
