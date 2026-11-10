<script setup lang="ts">
import { ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import SuperadminLayout from '@/Layouts/SuperadminLayout.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import UiSwitch from '@/Components/ui/UiSwitch.vue';
import UiSelect from '@/Components/ui/UiSelect.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';

defineProps<{
    features: { key: string; name: string; area: string; enabled: boolean; overrides: Record<string, number> }[];
    userOverrides: { feature_key: string; user_id: number; user: string | null; enabled: boolean }[];
    users: { id: number; name: string; email: string }[];
}>();
const toggle = (key: string, enabled?: boolean) => router.put(route('superadmin.features.update'), { key, enabled: !!enabled, scope: 'global' }, { preserveScroll: true });
const uKey = ref<string | null>(null);
const uId = ref<number | null>(null);
const uVal = ref<string>('on');
const saveUser = () => router.put(route('superadmin.features.update'), { key: uKey.value, scope: 'user', user_id: uId.value, value: uVal.value }, { preserveScroll: true });
</script>

<template>
    <Head title="Funcionalidades" />
    <SuperadminLayout title="Funcionalidades">
        <p class="mb-4 text-sm text-ink-700">Prioridade: <b>usuário › conta › plano › padrão global</b>. O bloqueio vale no backend (rotas e ações) e no frontend (menus e botões).</p>
        <div class="grid gap-6 lg:grid-cols-2">
            <UiCard v-for="area in ['app', 'superadmin']" :key="area" :title="area === 'app' ? 'App' : 'Módulos do Superadmin'">
                <ul class="space-y-3">
                    <li v-for="f in features.filter((x) => x.area === area)" :key="f.key" class="flex items-center justify-between gap-3">
                        <div><p class="text-sm font-medium">{{ f.name }}</p><p class="font-mono text-xs text-ink-700">{{ f.key }}</p>
                            <div class="mt-1 flex gap-1"><UiBadge v-for="(n, s) in f.overrides" :key="s" tone="info">{{ n }} ajuste(s) por {{ s === 'plan' ? 'plano' : s === 'account' ? 'conta' : 'usuário' }}</UiBadge></div>
                        </div>
                        <UiSwitch :model-value="f.enabled" :aria-label="f.name" @update:model-value="(v) => toggle(f.key, v)" />
                    </li>
                </ul>
            </UiCard>
        </div>
        <UiCard title="Ajuste por usuário" class="mt-6">
            <div class="grid items-end gap-3 md:grid-cols-4">
                <UiSelect v-model="uKey" label="Funcionalidade" placeholder="Selecione" :options="features.map((f) => ({ value: f.key, label: f.name }))" />
                <UiSelect v-model="uId" label="Usuário" placeholder="Selecione" :options="users.map((u) => ({ value: u.id, label: `${u.name} (${u.email})` }))" />
                <UiSelect v-model="uVal" label="Valor" :options="[{ value: 'on', label: 'Ligar' }, { value: 'off', label: 'Desligar' }, { value: 'inherit', label: 'Remover ajuste' }]" />
                <UiButton variant="primary" :disabled="!uKey || !uId" @click="saveUser">Aplicar</UiButton>
            </div>
            <table v-if="userOverrides.length" class="ods-table mt-4">
                <thead><tr><th>Funcionalidade</th><th>Usuário</th><th>Valor</th></tr></thead>
                <tbody><tr v-for="o in userOverrides" :key="`${o.feature_key}-${o.user_id}`"><td>{{ o.feature_key }}</td><td>{{ o.user }}</td><td><UiBadge :tone="o.enabled ? 'success' : 'danger'">{{ o.enabled ? 'Ligada' : 'Desligada' }}</UiBadge></td></tr></tbody>
            </table>
        </UiCard>
    </SuperadminLayout>
</template>
