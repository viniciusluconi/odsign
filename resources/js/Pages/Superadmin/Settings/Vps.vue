<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { Check as CheckIcon, ChevronDown, Copy, Lock, Pencil, Plus, X } from '@/icons';
import SuperadminLayout from '@/Layouts/SuperadminLayout.vue';
import PageTabs from '@/Components/Superadmin/PageTabs.vue';
import UiCollapse from '@/Components/ui/UiCollapse.vue';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiTooltip from '@/Components/ui/UiTooltip.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiModal from '@/Components/ui/UiModal.vue';
import { settingsTabs } from '@/Components/Superadmin/settingsTabs';
import { formatDate, relativeTime } from '@/lib/format';
import { http } from '@/lib/http';

interface Vps {
    hostname: string | null;
    os: string | null;
    kernel: string | null;
    cpu: string | null;
    cores: number | null;
    ipv4: string | null;
    ipv6: string | null;
    dns: string[];
    uptime_seconds: number | null;
}
type Status = 'pending' | 'running' | 'success' | 'failed';
interface HostRequest {
    id: string;
    op: 'hostname' | 'dns' | null;
    label: string;
    value: string | null;
    user: string | null;
    at: string | null;
    status: Status;
    status_label: string;
    log: string | null;
}
const props = defineProps<{ vps: Vps; agent: { installed: boolean; max_dns: number }; requests: HostRequest[] }>();

// Valores ao vivo: enquanto houver pedido em andamento, consulta o status a cada 3 s.
const vps = ref<Vps>(props.vps);
const requests = ref<HostRequest[]>(props.requests);
watch(
    () => [props.vps, props.requests] as const,
    ([v, r]) => ((vps.value = v), (requests.value = r)),
);
const active = computed(() => requests.value.find((r) => r.status === 'pending' || r.status === 'running') ?? null);
const canEdit = computed(() => props.agent.installed && !active.value);
const editHint = computed(() => (!props.agent.installed ? 'Instale o agente de configuração do host para editar' : active.value ? 'Aguarde a alteração em andamento terminar' : undefined));

let timer: ReturnType<typeof setInterval> | null = null;
async function poll() {
    try {
        const data = await http<{ requests: HostRequest[]; vps: Vps }>(route('superadmin.settings.vps.status'));
        requests.value = data.requests;
        vps.value = data.vps;
    } catch {
        // falha momentânea: tenta de novo no próximo ciclo
    }
}
watch(
    active,
    (a) => {
        if (a && !timer) timer = setInterval(poll, 3000);
        else if (!a && timer) {
            clearInterval(timer);
            timer = null;
        }
    },
    { immediate: true },
);
onBeforeUnmount(() => timer && clearInterval(timer));

// ---------------------------------------------------------------- linhas
function uptime(sec: number | null): string | null {
    if (!sec) return null;
    const days = Math.floor(sec / 86400);
    const hours = Math.floor((sec % 86400) / 3600);
    const mins = Math.floor((sec % 3600) / 60);
    const plural = (n: number, one: string, many: string) => `${n} ${n === 1 ? one : many}`;
    if (days) return `${plural(days, 'dia', 'dias')} ${plural(hours, 'hora', 'horas')}`;
    if (hours) return `${plural(hours, 'hora', 'horas')} ${mins} min`;
    return `${mins} min`;
}
const systemRows = computed(() =>
    [
        { label: 'SO', value: vps.value.os, hint: 'Muda só com atualização do sistema operacional' },
        { label: 'Kernel', value: vps.value.kernel, hint: 'Muda com a atualização do sistema e reinício' },
        { label: 'CPU', value: vps.value.cpu ? `${vps.value.cores ? `${vps.value.cores} vCPU${vps.value.cores > 1 ? 's' : ''} · ` : ''}${vps.value.cpu}` : null, hint: 'Definida pelo plano contratado no provedor' },
        { label: 'Uptime do VPS', value: uptime(vps.value.uptime_seconds), hint: 'Tempo desde o último reinício' },
    ].filter((r) => r.value),
);

const copied = ref<string | null>(null);
async function copy(label: string, value: string) {
    try {
        await navigator.clipboard.writeText(value);
        copied.value = label;
        setTimeout(() => copied.value === label && (copied.value = null), 1500);
    } catch {
        // área de transferência indisponível (ex.: sem HTTPS)
    }
}

// ---------------------------------------------------------------- nome do host
const hostOpen = ref(false);
const hostForm = useForm({ hostname: '' });
function openHost() {
    hostForm.clearErrors();
    hostForm.hostname = vps.value.hostname ?? '';
    hostOpen.value = true;
}
const submitHost = () => hostForm.post(route('superadmin.settings.vps.hostname'), { preserveScroll: true, onSuccess: () => (hostOpen.value = false) });

// ---------------------------------------------------------------- DNS
const PRESETS = [
    { label: 'Cloudflare', servers: ['1.1.1.1', '1.0.0.1'] },
    { label: 'Google', servers: ['8.8.8.8', '8.8.4.4'] },
    { label: 'Quad9', servers: ['9.9.9.9', '149.112.112.112'] },
];
const dnsOpen = ref(false);
const dnsForm = useForm<{ servers: string[] }>({ servers: [] });
function openDns() {
    dnsForm.clearErrors();
    dnsForm.servers = vps.value.dns.length ? [...vps.value.dns] : [''];
    dnsOpen.value = true;
}
const dnsError = (i: number) => (dnsForm.errors as Record<string, string | undefined>)[`servers.${i}`];
const submitDns = () => dnsForm.post(route('superadmin.settings.vps.dns'), { preserveScroll: true, onSuccess: () => (dnsOpen.value = false) });

// ---------------------------------------------------------------- histórico
const tone: Record<Status, 'neutral' | 'info' | 'success' | 'danger'> = { pending: 'neutral', running: 'info', success: 'success', failed: 'danger' };
const expanded = ref<string | null>(null);
const reload = () => router.reload({ only: ['vps', 'requests'] });
watch(
    () => active.value?.id,
    (now, before) => before && !now && reload(),
);
</script>

<template>
    <Head title="Detalhes da VPS" />
    <SuperadminLayout title="Configurações">
        <PageTabs model-value="vps" :tabs="settingsTabs()" label="Configurações" />

        <div class="max-w-6xl space-y-6">
            <UiAlert v-if="!agent.installed" tone="warning" title="Agente de configuração do host não instalado"
                >Sem ele, nome do host e DNS ficam só para leitura. No servidor, rode uma vez como root: scripts/install-host-agent.sh</UiAlert
            >
            <div v-if="active" class="rounded-sm border border-info-600/30 bg-info-100 px-4 py-3" role="status">
                <p class="text-sm">
                    <b>{{ active.label }} → {{ active.value }}</b> · {{ active.status_label }}<span v-if="active.status === 'pending' && !agent.installed"> (o agente não está instalado)</span>
                </p>
                <pre v-if="active.log" class="mt-2 max-h-64 overflow-auto rounded-sm bg-brand-950 p-3 text-[11px] leading-relaxed text-white/90">{{ active.log }}</pre>
            </div>

            <div class="grid grid-cols-1 items-start gap-6 xl:grid-cols-3">
                <div class="space-y-6 xl:col-span-2">
                    <UiCard title="Rede e identificação" :padded="false">
                        <dl class="divide-y divide-ink-100 text-sm">
                            <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 px-4 py-3 sm:px-5">
                                <dt class="shrink-0 text-ink-700">Nome do host</dt>
                                <dd class="flex min-w-0 items-center gap-1.5">
                                    <span class="truncate" v-tooltip.truncated="vps.hostname ?? undefined">{{ vps.hostname ?? '—' }}</span>
                                    <button v-if="vps.hostname" type="button" class="shrink-0 rounded-sm p-1 text-accent-600 hover:bg-accent-100" aria-label="Copiar nome do host" @click="copy('host', vps.hostname)">
                                        <CheckIcon v-if="copied === 'host'" :size="18" /><Copy v-else :size="18" />
                                    </button>
                                    <UiTooltip :text="editHint"><UiButton size="sm" variant="ghost" :disabled="!canEdit" @click="openHost"><Pencil :size="18" /> Editar</UiButton></UiTooltip>
                                </dd>
                            </div>
                            <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 px-4 py-3 sm:px-5">
                                <dt class="shrink-0 text-ink-700">DNS</dt>
                                <dd class="flex min-w-0 items-center gap-1.5">
                                    <span v-if="vps.dns.length" class="flex min-w-0 flex-wrap justify-end gap-1">
                                        <span v-for="s in vps.dns" :key="s" class="rounded-sm bg-ink-050 px-1.5 py-0.5 font-medium tabular-nums text-xs">{{ s }}</span>
                                    </span>
                                    <span v-else class="text-ink-500" v-tooltip="agent.installed ? undefined : 'O agente de configuração informa o DNS do host'">indisponível</span>
                                    <UiTooltip :text="editHint"><UiButton size="sm" variant="ghost" :disabled="!canEdit" @click="openDns"><Pencil :size="18" /> Editar</UiButton></UiTooltip>
                                </dd>
                            </div>
                            <div v-for="ip in [{ k: 'IPv4', v: vps.ipv4 }, { k: 'IPv6', v: vps.ipv6 }].filter((x) => x.v)" :key="ip.k" class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 px-4 py-3 sm:px-5">
                                <dt class="shrink-0 text-ink-700">{{ ip.k }}</dt>
                                <dd class="flex min-w-0 items-center gap-1.5">
                                    <span class="truncate" v-tooltip.truncated="ip.v!">{{ ip.v }}</span>
                                    <button type="button" class="shrink-0 rounded-sm p-1 text-accent-600 hover:bg-accent-100" :aria-label="`Copiar ${ip.k}`" @click="copy(ip.k, ip.v!)">
                                        <CheckIcon v-if="copied === ip.k" :size="18" /><Copy v-else :size="18" />
                                    </button>
                                    <span class="inline-flex w-[76px] items-center justify-center gap-1 text-xs text-ink-500" v-tooltip="'Atribuído pelo provedor da VPS; alterar derrubaria o acesso ao servidor'"><Lock :size="16" /> Provedor</span>
                                </dd>
                            </div>
                        </dl>
                    </UiCard>

                    <UiCard title="Sistema" :padded="false">
                        <template #actions><span class="inline-flex items-center gap-1 text-xs text-ink-500"><Lock :size="16" /> Somente leitura</span></template>
                        <dl class="divide-y divide-ink-100 text-sm">
                            <div v-for="r in systemRows" :key="r.label" class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 px-4 py-3 sm:px-5" v-tooltip="r.hint">
                                <dt class="shrink-0 text-ink-700">{{ r.label }}</dt>
                                <dd class="min-w-0 truncate">{{ r.value }}</dd>
                            </div>
                        </dl>
                    </UiCard>
                </div>

                <UiCard title="Histórico de alterações" :padded="false">
                    <ul v-if="requests.length" class="divide-y divide-ink-100 text-sm">
                        <li v-for="r in requests" :key="r.id">
                            <button type="button" class="flex w-full items-start gap-2 px-4 py-3 text-left hover:bg-ink-050 sm:px-5" :aria-expanded="expanded === r.id" @click="expanded = expanded === r.id ? null : r.id">
                                <span class="min-w-0 flex-1">
                                    <span class="block font-medium">{{ r.label }}</span>
                                    <span class="block truncate font-medium tabular-nums text-xs text-ink-700">{{ r.value }}</span>
                                    <span class="block text-xs text-ink-500" v-tooltip="r.at ? formatDate(r.at) : undefined">{{ r.at ? relativeTime(r.at) : '' }}<template v-if="r.user"> · {{ r.user }}</template></span>
                                </span>
                                <UiBadge :tone="tone[r.status]">{{ r.status_label }}</UiBadge>
                                <ChevronDown v-if="r.log" :size="16" class="mt-0.5 shrink-0 text-ink-500 transition-transform duration-200" :class="{ 'rotate-180': expanded === r.id }" />
                            </button>
                            <UiCollapse v-if="r.log" :open="expanded === r.id"><pre class="mx-4 mb-3 sm:mx-5 max-h-72 overflow-auto rounded-sm bg-brand-950 p-3 text-[11px] leading-relaxed text-white/90">{{ r.log }}</pre></UiCollapse>
                        </li>
                    </ul>
                    <p v-else class="p-4 text-sm text-ink-700 sm:p-5">Nenhuma alteração feita pelo painel.</p>
                </UiCard>
            </div>
        </div>

        <UiModal v-model:open="hostOpen" title="Nome do host">
            <form id="host-form" class="space-y-4" @submit.prevent="submitHost">
                <UiInput v-model="hostForm.hostname" label="Nome do host" required :error="hostForm.errors.hostname" help="Nome simples (srv01) ou completo (srv01.suaempresa.com.br). Letras minúsculas, números, hífens e pontos." />
                <UiAlert tone="info"
                    >Vale na hora e continua após reiniciar (o cloud-init deixa de sobrescrevê-lo). Não muda o endereço do ODSign nem o DNS público do domínio: para o nome completo resolver na internet, crie o
                    registro no seu provedor de DNS.</UiAlert
                >
            </form>
            <template #footer>
                <UiButton variant="ghost" @click="hostOpen = false">Cancelar</UiButton>
                <UiButton type="submit" form="host-form" variant="primary" :loading="hostForm.processing">Aplicar</UiButton>
            </template>
        </UiModal>

        <UiModal v-model:open="dnsOpen" title="Servidores DNS">
            <form id="dns-form" class="space-y-4" @submit.prevent="submitDns">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="text-sm text-ink-700">Preencher com:</span>
                    <button v-for="p in PRESETS" :key="p.label" type="button" class="rounded-full border border-ink-300 px-3 py-1 text-sm hover:border-ink-500" @click="dnsForm.servers = [...p.servers]">{{ p.label }}</button>
                </div>
                <div v-for="(_, i) in dnsForm.servers" :key="i" class="flex items-start gap-2">
                    <UiInput v-model="dnsForm.servers[i]" class="flex-1" :label="i === 0 ? 'Servidor principal' : `Servidor ${i + 1}`" :error="dnsError(i)" placeholder="1.1.1.1 ou 2606:4700:4700::1111" :required="i === 0" />
                    <button v-if="dnsForm.servers.length > 1" type="button" class="mt-7 rounded-sm p-2.5 text-ink-700 hover:bg-ink-050" :aria-label="`Remover servidor ${i + 1}`" @click="dnsForm.servers.splice(i, 1)"><X :size="20" /></button>
                </div>
                <p v-if="dnsForm.errors.servers" class="text-xs text-danger-600" role="alert">{{ dnsForm.errors.servers }}</p>
                <UiButton v-if="dnsForm.servers.length < agent.max_dns" size="sm" variant="ghost" @click="dnsForm.servers.push('')"><Plus :size="18" /> Adicionar servidor</UiButton>
                <UiAlert tone="info"
                    >Se os novos servidores não responderem, o servidor volta sozinho para os anteriores. Os containers do ODSign passam a usar o novo DNS quando forem recriados (por exemplo, na próxima
                    troca de versão).</UiAlert
                >
            </form>
            <template #footer>
                <UiButton variant="ghost" @click="dnsOpen = false">Cancelar</UiButton>
                <UiButton type="submit" form="dns-form" variant="primary" :loading="dnsForm.processing">Aplicar</UiButton>
            </template>
        </UiModal>
    </SuperadminLayout>
</template>
