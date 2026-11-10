<script setup lang="ts">
import { ref, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import SuperadminLayout from '@/Layouts/SuperadminLayout.vue';
import UiPagination from '@/Components/ui/UiPagination.vue';
import { formatDate } from '@/lib/format';
import type { Paginated } from '@/types';

const props = defineProps<{ logs: Paginated<{ id: number; user: string; action: string; target: string; ip: string | null; created_at: string; changes: Record<string, unknown> | null }>; filters: { q: string } }>();
const q = ref(props.filters.q);
let t: ReturnType<typeof setTimeout> | undefined;
watch(q, (v) => {
    clearTimeout(t);
    t = setTimeout(() => router.get(route('superadmin.activity'), { q: v }, { preserveState: true, replace: true }), 350);
});
</script>

<template>
    <Head title="Log de atividades" />
    <SuperadminLayout title="Log de atividades">
        <input v-model="q" type="search" placeholder="Filtrar por ação, alvo ou descrição" class="mb-4 h-10 w-96 rounded-sm border border-ink-500 bg-white px-3" aria-label="Filtrar" />
        <div class="rounded-lg border border-ink-100 bg-white">
            <table class="ods-table">
                <thead><tr><th>Data</th><th>Usuário</th><th>Ação</th><th>Alvo</th><th>Alterações</th><th>IP</th></tr></thead>
                <tbody>
                    <tr v-for="l in logs.data" :key="l.id">
                        <td class="whitespace-nowrap">{{ formatDate(l.created_at) }}</td><td>{{ l.user }}</td><td>{{ l.action }}</td><td>{{ l.target }}</td>
                        <td class="max-w-xs truncate font-mono text-xs" :title="l.changes ? JSON.stringify(l.changes) : ''">{{ l.changes ? Object.keys(l.changes).join(', ') : '' }}</td><td>{{ l.ip }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <UiPagination :meta="logs.meta" @page="(n) => router.get(route('superadmin.activity'), { ...filters, page: n }, { preserveState: true })" />
    </SuperadminLayout>
</template>
