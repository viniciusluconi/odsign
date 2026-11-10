<script setup lang="ts">
import { ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import SuperadminLayout from '@/Layouts/SuperadminLayout.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiDrawer from '@/Components/ui/UiDrawer.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiSelect from '@/Components/ui/UiSelect.vue';
import UiSwitch from '@/Components/ui/UiSwitch.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiEmptyState from '@/Components/ui/UiEmptyState.vue';
import { money } from '@/lib/format';

interface P { id: number; name: string; price: string; cycle: string; max_users: number | null; max_envelopes_month: number | null; max_storage_mb: number | null; active: boolean; accounts_count: number; features: Record<string, boolean>; deleted: boolean }
const props = defineProps<{ plans: P[]; features: { key: string; name: string; default_enabled: boolean }[]; view: string }>();
const drawer = ref(false);
const editing = ref<P | null>(null);
const form = useForm({ name: '', price: 0 as number | string, cycle: 'monthly', max_users: null as number | null, max_envelopes_month: null as number | null, max_storage_mb: null as number | null, active: true, features: {} as Record<string, string> });
function open(p?: P) {
    editing.value = p ?? null;
    form.defaults({
        name: p?.name ?? '', price: p ? Number(p.price) : 0, cycle: p?.cycle ?? 'monthly', max_users: p?.max_users ?? null, max_envelopes_month: p?.max_envelopes_month ?? null, max_storage_mb: p?.max_storage_mb ?? null, active: p?.active ?? true,
        features: Object.fromEntries(props.features.map((f) => [f.key, p && f.key in (p.features ?? {}) ? (p.features[f.key] ? 'on' : 'off') : 'inherit'])),
    });
    form.reset();
    form.clearErrors();
    drawer.value = true;
}
function submit() {
    const o = { preserveScroll: true, onSuccess: () => (drawer.value = false) };
    form.transform((d) => ({ ...d, features: Object.fromEntries(Object.entries(d.features).map(([k, v]) => [k, v === 'inherit' ? null : v === 'on'])) }));
    if (editing.value) form.put(route('superadmin.plans.update', editing.value.id), o);
    else form.post(route('superadmin.plans.store'), o);
}
const lim = (v: number | null) => (v === null ? 'ilimitado' : v);
</script>

<template>
    <Head title="Planos" />
    <SuperadminLayout title="Planos">
        <template #actions>
            <UiButton variant="ghost" @click="router.get(route('superadmin.plans.index'), { view: view === 'deleted' ? 'all' : 'deleted' })">{{ view === 'deleted' ? 'Ver ativos' : 'Lixeira' }}</UiButton>
            <UiButton variant="primary" @click="open()">Novo plano</UiButton>
        </template>
        <UiEmptyState v-if="!plans.length" title="Nenhum plano" description="Crie planos com preço, ciclo e limites." />
        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            <div v-for="p in plans" :key="p.id" class="flex flex-col rounded-lg border border-ink-100 bg-white p-5">
                <div class="flex items-start justify-between"><h3 class="text-lg font-semibold">{{ p.name }}</h3><UiBadge :tone="p.active ? 'success' : 'neutral'">{{ p.active ? 'Ativo' : 'Inativo' }}</UiBadge></div>
                <p class="mt-2 text-2xl font-semibold">{{ money(p.price) }}<span class="text-sm font-normal text-ink-700">/{{ p.cycle === 'yearly' ? 'ano' : 'mês' }}</span></p>
                <ul class="mt-3 flex-1 space-y-1 text-sm text-ink-700">
                    <li>Usuários: {{ lim(p.max_users) }}</li><li>Envelopes/mês: {{ lim(p.max_envelopes_month) }}</li><li>Armazenamento: {{ p.max_storage_mb === null ? 'ilimitado' : `${p.max_storage_mb} MB` }}</li><li>{{ p.accounts_count }} conta(s) neste plano</li>
                    <li v-for="(v, k) in p.features" :key="k">{{ v ? '✓' : '✕' }} {{ features.find((f) => f.key === k)?.name ?? k }}</li>
                </ul>
                <div class="mt-4 flex gap-2">
                    <template v-if="p.deleted"><UiButton size="sm" @click="router.post(route('superadmin.plans.restore', p.id))">Restaurar</UiButton></template>
                    <template v-else><UiButton size="sm" variant="secondary" @click="open(p)">Editar</UiButton><UiButton size="sm" variant="ghost" @click="router.delete(route('superadmin.plans.destroy', p.id), { preserveScroll: true })">Excluir</UiButton></template>
                </div>
            </div>
        </div>
        <UiDrawer v-model:open="drawer" :title="editing ? 'Editar plano' : 'Novo plano'">
            <form id="p-form" class="space-y-4" @submit.prevent="submit">
                <UiInput v-model="form.name" label="Nome" required :error="form.errors.name" />
                <div class="grid grid-cols-2 gap-3"><UiInput v-model="form.price" type="number" step="0.01" min="0" label="Preço (R$)" required :error="form.errors.price" /><UiSelect v-model="form.cycle" label="Ciclo" :options="[{ value: 'monthly', label: 'Mensal' }, { value: 'yearly', label: 'Anual' }]" /></div>
                <fieldset><legend class="ods-label">Limites (vazio = ilimitado)</legend><div class="grid grid-cols-3 gap-2"><UiInput v-model.number="form.max_users" type="number" min="0" label="Usuários" size="sm" /><UiInput v-model.number="form.max_envelopes_month" type="number" min="0" label="Envelopes/mês" size="sm" /><UiInput v-model.number="form.max_storage_mb" type="number" min="0" label="MB" size="sm" /></div></fieldset>
                <UiSwitch v-model="form.active" label="Disponível para novas assinaturas" />
                <fieldset><legend class="ods-label">Funcionalidades incluídas</legend>
                    <div class="space-y-2"><div v-for="f in features" :key="f.key" class="flex items-center justify-between gap-2 text-sm"><span>{{ f.name }}</span><select v-model="form.features[f.key]" class="h-8 rounded-sm border border-ink-500 px-2" :aria-label="f.name"><option value="inherit">Padrão ({{ f.default_enabled ? 'ligada' : 'desligada' }})</option><option value="on">Incluída</option><option value="off">Não incluída</option></select></div></div>
                </fieldset>
            </form>
            <template #footer><UiButton variant="ghost" @click="drawer = false">Cancelar</UiButton><UiButton variant="primary" type="submit" form="p-form" :loading="form.processing">Salvar</UiButton></template>
        </UiDrawer>
    </SuperadminLayout>
</template>
