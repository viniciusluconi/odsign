<script setup lang="ts">
import { computed, onBeforeUnmount, ref } from 'vue';
import { Cpu, Folder, HardDrive, MemoryStick, Record, Server, Terminal, WifiOff } from '@/icons';
import { clockOf, sizeOf, timeOf, uptimeOf } from '@/lib/cli/text';
import { useCli } from '@/lib/cli/workspace';

/** A barra de situação: onde se está (servidor, usuário, pasta, programa) e, à direita, as medidas do servidor e a conexão. */
const { state, session, connection, transfers, ui, copy } = useCli();
const now = ref(Date.now());
const clock = setInterval(() => (now.value = Date.now()), 1000);
onBeforeUnmount(() => clearInterval(clock));

const share = ([used, total]: [number, number]) => (total ? Math.round((100 * used) / total) : 0);
const tone = (percent: number) => (percent >= 90 ? 'danger' : percent >= 75 ? 'warning' : undefined);
const load = (values: number[]) => values.map((v) => v.toLocaleString('pt-BR', { minimumFractionDigits: 2 })).join('  ');
const stats = computed(() => {
    const s = state.stats;
    if (!s) return [];
    const net = s.net ? ` · Rede: ${sizeOf(s.net[0])}/s recebidos, ${sizeOf(s.net[1])}/s enviados` : '';
    return [
        { key: 'cpu', icon: Cpu, value: s.cpu === null ? '…' : `${Math.round(s.cpu)}%`, tone: tone(s.cpu ?? 0), label: `Processador: ${s.cores} núcleos · Carga: ${load(s.load)}${net} · Ligado há ${uptimeOf(s.uptime)}` },
        { key: 'memory', icon: MemoryStick, value: `${share(s.memory)}%`, tone: tone(share(s.memory)), label: `Memória: ${sizeOf(s.memory[0])} de ${sizeOf(s.memory[1])}${s.swap[1] ? ` · Troca (swap): ${sizeOf(s.swap[0])} de ${sizeOf(s.swap[1])}` : ''}` },
        { key: 'disk', icon: HardDrive, value: `${share(s.disk)}%`, tone: tone(share(s.disk)), label: `Disco: ${sizeOf(s.disk[0])} de ${sizeOf(s.disk[1])}` },
    ];
});
const latency = computed(() => connection.state.latency);
</script>

<template>
    <footer class="ods-cli-status" aria-label="Situação">
        <span v-tooltip="state.server ? `${state.server.system} · Linux ${state.server.kernel} · ${state.server.arch}` : null" class="ods-cli-fact ods-cli-fact--long">
            <component :is="connection.state.online ? Server : WifiOff" :size="16" :data-tone="connection.state.online ? 'success' : 'danger'" aria-hidden="true" /><span class="truncate">{{ state.server ? `${state.server.user}@${state.server.host}` : 'Conectando…' }}</span>
        </span>
        <button v-if="session?.state.folder" v-tooltip="'Copiar o caminho'" type="button" class="ods-cli-fact ods-cli-fact--long" @click="copy(session.state.folder, 'Caminho copiado')"><Folder :size="16" aria-hidden="true" /><span class="truncate">{{ session.state.folder }}</span></button>
        <span v-if="session?.state.busy" class="ods-cli-fact ods-cli-wide"><Terminal :size="16" aria-hidden="true" />{{ session.state.process }}</span>
        <span v-else-if="session?.state.last" class="ods-cli-fact ods-cli-wide" :data-tone="session.state.last.code ? 'danger' : undefined">{{ session.state.last.code ? `Código ${session.state.last.code}` : 'Certo' }}{{ (session.state.last.took ?? 0) < 1000 ? '' : ` em ${timeOf(session.state.last.took!)}` }}</span>
        <span v-if="session?.state.recording" class="ods-cli-fact" data-tone="danger"><Record :size="16" aria-hidden="true" />Gravando {{ clockOf(Math.max(0, (now - session.state.recording) / 1000)) }}</span>
        <button v-if="transfers.running.value.length" type="button" class="ods-cli-fact" @click="ui.panel = 'files'">{{ transfers.running.value.length === 1 ? '1 transferência' : `${transfers.running.value.length} transferências` }}</button>
        <span class="flex-1" />
        <span v-for="s in stats" :key="s.key" v-tooltip="s.label" class="ods-cli-fact" :data-tone="s.tone"><component :is="s.icon" :size="16" aria-hidden="true" /><span class="sr-only">{{ s.label }}</span><span aria-hidden="true">{{ s.value }}</span></span>
        <span v-if="session" v-tooltip="'Colunas e linhas do terminal'" class="ods-cli-fact ods-cli-wide">{{ session.state.cols }} × {{ session.state.rows }}</span>
        <span v-if="latency !== null" v-tooltip="'Tempo de resposta do servidor'" class="ods-cli-fact ods-cli-wide" :data-tone="latency > 400 ? 'warning' : undefined">{{ latency }} ms</span>
    </footer>
</template>
