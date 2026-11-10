<script setup lang="ts">
import { ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import SettingsLayout from '@/Layouts/SettingsLayout.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiDrawer from '@/Components/ui/UiDrawer.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiCheckbox from '@/Components/ui/UiCheckbox.vue';
import UiSwitch from '@/Components/ui/UiSwitch.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiEmptyState from '@/Components/ui/UiEmptyState.vue';
import { formatDate } from '@/lib/format';

interface W { id: number; url: string; events: string[]; active: boolean; secret_hint: string; deliveries: { id: number; event: string; status_code: number | null; attempts: number; error: string | null; created_at: string }[] }
defineProps<{ webhooks: W[]; events: string[] }>();
const drawer = ref(false);
const editing = ref<W | null>(null);
const form = useForm({ url: '', events: [] as string[], active: true });
function open(w?: W) {
    editing.value = w ?? null;
    form.defaults({ url: w?.url ?? '', events: [...(w?.events ?? ['envelope.completed'])], active: w?.active ?? true });
    form.reset();
    drawer.value = true;
}
function toggle(ev: string, on?: boolean) {
    form.events = on ? [...form.events, ev] : form.events.filter((e) => e !== ev);
}
function submit() {
    const o = { preserveScroll: true, onSuccess: () => (drawer.value = false) };
    if (editing.value) form.put(route('settings.webhooks.update', editing.value.id), o);
    else form.post(route('settings.webhooks.store'), o);
}
</script>

<template>
    <Head title="Webhooks" />
    <SettingsLayout title="Webhooks de saída">
        <div class="max-w-5xl">
            <div class="mb-4 flex items-center justify-between">
                <p class="text-sm text-ink-700">Receba eventos dos envelopes em seu sistema. Cada entrega é assinada com HMAC-SHA256 no cabeçalho <code>X-Signature</code>.</p>
                <UiButton variant="primary" @click="open()">Novo webhook</UiButton>
            </div>
            <UiEmptyState v-if="!webhooks.length" title="Nenhum webhook" description="Crie um para notificar seu sistema quando envelopes forem assinados." />
            <UiCard v-for="w in webhooks" :key="w.id" class="mb-4" :title="w.url">
                <template #actions>
                    <div class="flex gap-2">
                        <UiButton size="sm" variant="secondary" @click="router.post(route('settings.webhooks.test', w.id), {}, { preserveScroll: true })">Testar</UiButton>
                        <UiButton size="sm" variant="ghost" @click="open(w)">Editar</UiButton>
                        <UiButton size="sm" variant="ghost" @click="router.delete(route('settings.webhooks.destroy', w.id), { preserveScroll: true })">Excluir</UiButton>
                    </div>
                </template>
                <div class="flex flex-wrap gap-1"><UiBadge :tone="w.active ? 'success' : 'neutral'">{{ w.active ? 'Ativo' : 'Inativo' }}</UiBadge><UiBadge v-for="e in w.events" :key="e" tone="info">{{ e }}</UiBadge><UiBadge>segredo {{ w.secret_hint }}</UiBadge></div>
                <table v-if="w.deliveries.length" class="ods-table mt-3">
                    <thead><tr><th>Quando</th><th>Evento</th><th>HTTP</th><th>Tentativas</th><th>Erro</th></tr></thead>
                    <tbody><tr v-for="d in w.deliveries" :key="d.id"><td>{{ formatDate(d.created_at) }}</td><td>{{ d.event }}</td><td>{{ d.status_code ?? '—' }}</td><td>{{ d.attempts }}</td><td class="text-danger-600">{{ d.error ?? '' }}</td></tr></tbody>
                </table>
                <p v-else class="mt-3 text-sm text-ink-700">Nenhuma entrega ainda.</p>
            </UiCard>
        </div>
        <UiDrawer v-model:open="drawer" :title="editing ? 'Editar webhook' : 'Novo webhook'">
            <form id="wh-form" class="space-y-4" @submit.prevent="submit">
                <UiInput v-model="form.url" label="URL" type="url" required placeholder="ex.: seu-sistema.com.br/webhooks/odsign" :error="form.errors.url" />
                <fieldset><legend class="ods-label">Eventos</legend><div class="grid gap-2"><UiCheckbox v-for="e in events" :key="e" :model-value="form.events.includes(e)" :label="e" @update:model-value="(v) => toggle(e, v)" /></div><p v-if="form.errors.events" class="ods-error">{{ form.errors.events }}</p></fieldset>
                <UiSwitch v-if="editing" v-model="form.active" label="Ativo" />
            </form>
            <template #footer><UiButton variant="ghost" @click="drawer = false">Cancelar</UiButton><UiButton variant="primary" type="submit" form="wh-form" :loading="form.processing">Salvar</UiButton></template>
        </UiDrawer>
    </SettingsLayout>
</template>
