<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import SuperadminLayout from '@/Layouts/SuperadminLayout.vue';
import PageTabs from '@/Components/ui/UiPageTabs.vue';
import { useTabUrl } from '@/Components/Superadmin/useTabUrl';
import ResourceCard from '@/Components/ResourceCard.vue';
import SystemPanel, { type SystemData } from '@/Components/Superadmin/SystemPanel.vue';
import FailedJobs, { type FailedJobsData } from '@/Components/Superadmin/FailedJobs.vue';
import ProofQueue, { type ProofQueueData } from '@/Components/Superadmin/ProofQueue.vue';
import { http } from '@/lib/http';

interface Resources {
    cpu: { percent: number | null; cores: number | null; load: number[] | null };
    memory: { percent: number | null; used_mb: number | null; total_mb: number | null };
    disk: { percent: number | null; used_gb: number | null; total_gb: number | null };
    network: { rx_bps: number | null; tx_bps: number | null; rx_total: number | null; tx_total: number | null; interface: string | null; host: boolean };
    history: { t: number; cpu: number | null; mem: number | null; disk: number | null; rx: number | null; tx: number | null }[];
}

/**
 * Dashboard (módulo Sistema; item próprio do menu, antes a aba Configurações › Sistema): uso da VPS (atualizado a cada
 * 5 s), saúde dos serviços, integrações, ações, erros e versões e a saúde da plataforma: jobs com falha e provas dos envelopes.
 */
const props = defineProps<{ resources: Resources; system: SystemData; failedJobs: FailedJobsData; proofs: ProofQueueData }>();

const res = ref<Resources>(props.resources);
let timer: ReturnType<typeof setInterval> | undefined;
async function refresh() {
    if (document.hidden) return;
    try {
        res.value = await http<Resources>(route('superadmin.resources'));
    } catch {
        // mantém a última amostra; tenta de novo no próximo ciclo
    }
}
onMounted(() => (timer = setInterval(refresh, 5000)));
onBeforeUnmount(() => clearInterval(timer));

const series = (k: 'cpu' | 'mem' | 'disk' | 'rx' | 'tx') => res.value.history.map((h) => ({ t: h.t, v: h[k] }));
const gb = (mb: number | null) => (mb === null ? '—' : (mb / 1024).toLocaleString('pt-BR', { maximumFractionDigits: 1 }));
const num = (v: number | null) => (v === null ? '—' : v.toLocaleString('pt-BR', { maximumFractionDigits: 1 }));
const cpuDetail = computed(() => {
    const c = res.value.cpu;
    const cores = c.cores ? `${c.cores} vCPU${c.cores > 1 ? 's' : ''}` : 'vCPUs';
    return c.load?.length ? `${cores} · carga ${c.load.map((l) => l.toLocaleString('pt-BR')).join(' / ')}` : cores;
});
const memDetail = computed(() => `${gb(res.value.memory.used_mb)} de ${gb(res.value.memory.total_mb)} GB`);
function bytes(v: number, suffix = ''): string {
    const units = ['B', 'KB', 'MB', 'GB', 'TB'];
    let i = 0;
    while (v >= 1024 && i < units.length - 1) {
        v /= 1024;
        i++;
    }
    return `${v.toLocaleString('pt-BR', { maximumFractionDigits: v < 10 && i ? 1 : 0 })} ${units[i]}${suffix}`;
}
const rate = (v: number) => bytes(v, '/s');
const netDetail = (total: number | null) => {
    const n = res.value.network;
    const parts = [total === null ? null : `${bytes(total)} desde o boot`, n.interface ? (n.host ? n.interface : `${n.interface} (container)`) : null];
    return parts.filter(Boolean).join(' · ');
};
const diskDetail = computed(() => `${num(res.value.disk.used_gb)} de ${num(res.value.disk.total_gb)} GB`);
// Abas do Painel como no Orvya (03/12/2026): Visão geral (recursos, sistema, erros, jobs com falha e provas) e Versões
// (histórico e troca).
const tab = useTabUrl('overview', ['overview', 'versions']);
const panelTabs = [
    { key: 'overview', label: 'Visão geral' },
    { key: 'versions', label: 'Versões' },
];
</script>

<template>
    <Head title="Painel" />
    <SuperadminLayout title="Painel">
        <PageTabs v-model="tab" :tabs="panelTabs" label="Seções do painel" />
        <!-- Celular: vCPUs na largura toda e o resto em pares. Tablet: os três percentuais numa linha e o tráfego na outra.
             As colunas seguem o tamanho do texto, como no StatGrid. -->
        <section v-if="tab === 'overview'" class="ods-action-band @container" aria-labelledby="recursos-title">
            <h2 id="recursos-title" class="ods-section-title mb-4">Uso de recursos</h2>
            <div class="grid grid-cols-1 gap-3 sm:gap-4 @xs:grid-cols-2 @2xl:grid-cols-6 @4xl:grid-cols-5">
                <ResourceCard class="col-span-full @2xl:col-span-2 @4xl:col-span-1" label="vCPUs" :value="res.cpu.percent" :detail="cpuDetail" :points="series('cpu')" />
                <ResourceCard class="@2xl:col-span-2 @4xl:col-span-1" label="Memória RAM" :value="res.memory.percent" :detail="memDetail" :points="series('mem')" />
                <ResourceCard class="@2xl:col-span-2 @4xl:col-span-1" label="Armazenamento" :value="res.disk.percent" :detail="diskDetail" :points="series('disk')" />
                <ResourceCard class="@2xl:col-span-3 @4xl:col-span-1" label="Tráfego de entrada" :value="res.network.rx_bps" :detail="netDetail(res.network.rx_total)" :points="series('rx')" :format="rate" />
                <ResourceCard class="@2xl:col-span-3 @4xl:col-span-1" label="Tráfego de saída" :value="res.network.tx_bps" :detail="netDetail(res.network.tx_total)" :points="series('tx')" :format="rate" />
            </div>
        </section>
        <SystemPanel :data="system" :section="tab === 'versions' ? 'versions' : 'overview'" />
        <!-- #jobs e #provas: é para cá que os avisos do sino e do resumo levam. -->
        <section v-if="tab === 'overview'" class="mt-6 grid grid-cols-1 items-start gap-6 xl:grid-cols-2" aria-label="Saúde da plataforma">
            <FailedJobs id="jobs" :data="failedJobs" class="min-w-0 scroll-mt-24" />
            <ProofQueue id="provas" :data="proofs" class="min-w-0 scroll-mt-24" />
        </section>
    </SuperadminLayout>
</template>
