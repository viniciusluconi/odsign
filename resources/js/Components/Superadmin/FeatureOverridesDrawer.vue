<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Link } from '@inertiajs/vue3';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiDrawer from '@/Components/ui/UiDrawer.vue';
import UiSpinner from '@/Components/ui/UiSpinner.vue';
import { http } from '@/lib/http';

interface Item { scope: 'plan' | 'account' | 'user'; id: number; name: string; detail: string | null; enabled: boolean; url: string | null }

/** "N por plano, conta ou usuário" de Funcionalidades: quem tem ajuste próprio da chave, com o link para mudar no lugar certo. */
const props = defineProps<{ feature: { key: string; name: string } | null }>();
const emit = defineEmits<{ close: [] }>();
const open = computed({ get: () => !!props.feature, set: (v) => !v && emit('close') });
const items = ref<Item[]>([]);
const loading = ref(false);
const failed = ref(false);
async function load() {
    const key = props.feature?.key;
    if (!key) return;
    loading.value = true;
    failed.value = false;
    items.value = [];
    try {
        items.value = (await http<{ items: Item[] }>(route('superadmin.features.overrides', key))).items;
    } catch {
        failed.value = true;
    } finally {
        loading.value = false;
    }
}
watch(() => props.feature?.key, load);
const GROUPS: { scope: Item['scope']; label: string; hint: string }[] = [
    { scope: 'plan', label: 'Planos', hint: 'Mude em Planos, na gaveta do plano.' },
    { scope: 'account', label: 'Contas', hint: 'Mude na aba Funcionalidades da conta.' },
    { scope: 'user', label: 'Pessoas', hint: 'Mude no perfil da pessoa (membros da equipe, em Configurações › Equipe Superadmin).' },
];
const groups = computed(() => GROUPS.map((g) => ({ ...g, items: items.value.filter((i) => i.scope === g.scope) })).filter((g) => g.items.length));
</script>

<template>
    <UiDrawer v-model:open="open" :title="feature ? `Ajustes próprios · ${feature.name}` : 'Ajustes próprios'">
        <p class="mb-4 text-sm text-on-surface-variant">Estes valem sobre o padrão global: pessoa &gt; conta &gt; plano.</p>
        <div v-if="loading" role="status" class="flex items-center gap-2 text-sm text-on-surface-variant"><UiSpinner size="sm" decorative />Carregando…</div>
        <div v-else-if="failed" class="space-y-3">
            <p class="text-sm text-danger-600">Não foi possível carregar os ajustes.</p>
            <UiButton size="sm" @click="load">Tentar de novo</UiButton>
        </div>
        <p v-else-if="!groups.length" class="text-sm text-on-surface-variant">Ninguém tem ajuste próprio desta chave.</p>
        <section v-for="g in groups" :key="g.scope" class="mb-6" :aria-label="g.label">
            <h3 class="mb-1 text-sm font-medium text-on-surface-variant">{{ g.label }} ({{ g.items.length }})</h3>
            <p class="ods-help mb-2">{{ g.hint }}</p>
            <ul class="divide-y divide-outline-variant">
                <li v-for="i in g.items" :key="`${i.scope}-${i.id}`" class="flex min-h-14 items-center justify-between gap-3 py-2">
                    <div class="min-w-0">
                        <Link v-if="i.url" :href="i.url" class="block truncate text-sm font-medium hover:underline">{{ i.name }}</Link>
                        <span v-else class="block truncate text-sm font-medium">{{ i.name }}</span>
                        <span v-if="i.detail" class="block truncate text-xs text-on-surface-variant">{{ i.detail }}</span>
                    </div>
                    <UiBadge :tone="i.enabled ? 'success' : 'neutral'" class="shrink-0">{{ i.enabled ? 'Ligada' : 'Desligada' }}</UiBadge>
                </li>
            </ul>
        </section>
    </UiDrawer>
</template>
