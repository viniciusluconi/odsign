<script setup lang="ts">
import { computed, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { ArrowDown, ArrowUp, CircleCheck, CircleDashed, Settings2 } from '@/icons';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import UiDataTable from '@/Components/ui/UiDataTable.vue';
import UiSwitch from '@/Components/ui/UiSwitch.vue';
import UiTooltip from '@/Components/ui/UiTooltip.vue';
import { formatTime, money, relativeTime } from '@/lib/format';
import { providerBalance, providerState, type SmsAction, type SmsProvider } from './types';

/**
 * Visão geral do SMS: provedores na ordem de envio (principal e reserva, liga/desliga, pausa e saldo), primeiros
 * passos, rotas da Comtele e remoção de acentos. Configurar leva à aba Conexão, com as credenciais de cada um.
 */
const props = defineProps<{ providers: SmsProvider[]; actions: SmsAction[]; stripAccents: boolean }>();
const emit = defineEmits<{ tab: [t: string]; configure: [p: SmsProvider] }>();

const byKey = (k: string) => props.providers.find((p) => p.key === k);
const smsmais = computed(() => byKey('smsmais'));
const comtele = computed(() => byKey('comtele'));
const ready = computed(() => props.actions.filter((a) => a.ready).length);
const steps = computed(() => [
    { done: !!smsmais.value?.has_key, text: 'Conecte a SMS Mais (provedor principal): token da API do painel da SMS Mais, salvar e testar.' },
    { done: !!comtele.value?.configured, text: 'Conecte a Comtele (reserva automática): API key, teste e rota de envio.' },
    { done: props.providers.filter((p) => p.has_key && p.webhook.status).every((p) => !!p.webhook.last_event_at) && props.providers.some((p) => p.has_key), text: 'Cadastre a URL do webhook de entrega no painel de cada provedor.' },
    { done: ready.value > 0, text: 'Revise os textos e ligue as ações em Mensagens.' },
]);
const allDone = computed(() => steps.value.every((s) => s.done));

// ---------------------------------------------------------------- ordem e liga/desliga
const saving = ref(false);
function save(order: string[], disabled: string[]) {
    router.put(route('superadmin.sms.providers.update'), { order, disabled }, { preserveScroll: true, onStart: () => (saving.value = true), onFinish: () => (saving.value = false) });
}
const order = () => props.providers.map((p) => p.key);
const disabled = () => props.providers.filter((p) => !p.enabled).map((p) => p.key);
function move(i: number, delta: number) {
    const keys = order();
    const j = i + delta;
    if (j < 0 || j >= keys.length) return;
    [keys[i], keys[j]] = [keys[j], keys[i]];
    save(keys, disabled());
}
function toggle(p: SmsProvider, on: boolean) {
    save(order(), on ? disabled().filter((k) => k !== p.key) : [...disabled(), p.key]);
}
const resume = (p: SmsProvider) => router.post(route('superadmin.sms.providers.resume', p.key), {}, { preserveScroll: true });

// ---------------------------------------------------------------- Comtele: rotas
const routes = computed(() => comtele.value?.snapshot.routes ?? []);
const using = ref<number | null>(null);
const useRoute = (id: number) => router.post(route('superadmin.sms.routes.use', id), {}, { preserveScroll: true, onStart: () => (using.value = id), onFinish: () => (using.value = null) });

const strip = ref(props.stripAccents);
function toggleStrip(v: boolean) {
    strip.value = v;
    router.put(route('superadmin.sms.settings'), { strip_accents: v }, { preserveScroll: true, onError: () => (strip.value = !v) });
}
const sourceLabel = (p: SmsProvider) => (p.source === 'panel' ? 'credenciais do painel' : p.source === 'env' ? 'credenciais do .env' : 'sem credenciais');
</script>

<template>
    <!-- Duas colunas só do xl: no lg, com o menu lateral aberto, a tabela de provedores ficaria espremida. -->
    <div class="grid grid-cols-1 items-start gap-6 xl:grid-cols-3">
        <div class="space-y-6 xl:col-span-2">
            <UiCard title="Provedores de envio" description="Todos os SMS da plataforma saem pelo primeiro provedor pronto; o seguinte é a reserva automática." :padded="false">
                <UiDataTable class="!mt-0">
                    <table class="ods-table">
                        <thead>
                            <tr>
                                <th class="w-24">Ordem</th>
                                <th>Provedor</th>
                                <th class="hidden sm:table-cell">Situação</th>
                                <th>Usar</th>
                                <th class="hidden w-12 sm:table-cell"><span class="sr-only">Configurar</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(p, i) in providers" :key="p.key">
                                <td>
                                    <div class="flex items-center gap-1">
                                        <span class="w-5 text-center font-semibold tabular-nums">{{ p.position }}</span>
                                        <button type="button" class="rounded-sm p-1 hover:bg-ink-050 disabled:opacity-30" :disabled="i === 0 || saving" :aria-label="`Subir ${p.label} na ordem`" @click="move(i, -1)"><ArrowUp :size="18" /></button>
                                        <button type="button" class="rounded-sm p-1 hover:bg-ink-050 disabled:opacity-30" :disabled="i === providers.length - 1 || saving" :aria-label="`Descer ${p.label} na ordem`" @click="move(i, 1)"><ArrowDown :size="18" /></button>
                                    </div>
                                </td>
                                <td class="w-full max-w-0">
                                    <span class="flex flex-wrap items-center gap-1.5">
                                        <button type="button" class="font-medium hover:underline" :aria-label="`Configurar ${p.label}`" @click="emit('configure', p)">{{ p.label }}</button>
                                        <UiBadge :tone="i === 0 ? 'accent' : 'neutral'">{{ i === 0 ? 'Principal' : 'Reserva' }}</UiBadge>
                                        <UiBadge v-if="p.sandbox" tone="warning">Homologação</UiBadge>
                                    </span>
                                    <span class="block text-xs text-ink-700">{{ sourceLabel(p) }}{{ p.max_chars ? ` · até ${p.max_chars} caracteres` : '' }}</span>
                                    <!-- Celular: situação (e a pausa) sob o nome. Saldo e envios do mês sempre aqui (os totais estão nos indicadores). -->
                                    <span class="mt-1 block sm:hidden"><UiBadge :tone="providerState(p).tone" class="whitespace-nowrap">{{ providerState(p).label }}</UiBadge></span>
                                    <span v-if="p.paused" class="mt-1 block text-xs text-ink-700 sm:hidden">
                                        até {{ formatTime(p.paused.until) }} ·
                                        <button type="button" class="text-accent-600 hover:underline" @click="resume(p)">Retomar agora</button>
                                    </span>
                                    <span class="mt-0.5 block text-xs text-ink-700 tabular-nums">
                                        Saldo {{ providerBalance(p) }}<template v-if="p.snapshot.sms !== null && p.snapshot.sms !== undefined"> (≈ {{ p.snapshot.sms.toLocaleString('pt-BR') }} SMS)</template> · {{ p.month }} no mês
                                    </span>
                                </td>
                                <td class="hidden sm:table-cell">
                                    <UiTooltip :text="providerState(p).detail">
                                        <UiBadge :tone="providerState(p).tone" class="whitespace-nowrap">{{ providerState(p).label }}</UiBadge>
                                    </UiTooltip>
                                    <span v-if="p.paused" class="mt-1 block text-xs text-ink-700">
                                        até {{ formatTime(p.paused.until) }} ·
                                        <button type="button" class="text-accent-600 hover:underline" @click="resume(p)">Retomar agora</button>
                                    </span>
                                </td>
                                <td><UiSwitch :model-value="p.enabled" :disabled="saving" :aria-label="`Usar ${p.label} no envio`" @update:model-value="(v) => toggle(p, !!v)" /></td>
                                <td class="hidden text-right sm:table-cell">
                                    <UiButton icon size="sm" variant="ghost" :aria-label="`Configurar ${p.label}`" v-tooltip="'Configurar'" @click="emit('configure', p)"><Settings2 :size="18" /></UiButton>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </UiDataTable>
                <p class="border-t border-ink-100 px-4 py-3 text-xs text-ink-700 sm:px-5">
                    Recusa certa do principal (fora do ar, tempo de conexão esgotado, credencial recusada, sem saldo ou texto acima do limite) passa o SMS para a reserva na hora, e o principal fica alguns minutos em pausa. Quando não dá para saber se o
                    principal aceitou (sem resposta depois do envio), o SMS não é reenviado por outro provedor: fica "Sem confirmação" até a consulta da situação ou o webhook esclarecer.
                </p>
            </UiCard>

            <UiCard v-if="!allDone" title="Primeiros passos">
                <ol class="space-y-2.5">
                    <li v-for="(s, i) in steps" :key="i" class="flex items-start gap-3 text-sm">
                        <component :is="s.done ? CircleCheck : CircleDashed" :size="18" :filled="s.done" class="mt-px shrink-0" :class="s.done ? 'text-success-600' : 'text-ink-500'" />
                        <span :class="{ 'text-ink-700': s.done }">{{ s.text }}</span>
                    </li>
                </ol>
                <div class="mt-4 flex flex-wrap gap-3">
                    <UiButton v-for="p in providers" :key="p.key" variant="secondary" @click="emit('configure', p)">Configurar {{ p.label }}</UiButton>
                    <UiButton variant="secondary" @click="emit('tab', 'actions')">Revisar mensagens</UiButton>
                </div>
            </UiCard>

            <UiCard
                v-if="comtele?.has_key"
                title="Rotas de envio da Comtele"
                :description="comtele.api === 'legacy' ? 'O Painel Antigo não usa rotas: os SMS saem pela rota padrão da conta.' : 'Rotas contratadas na Comtele. Os SMS que saem pela Comtele usam a rota escolhida.'"
                :padded="false"
            >
                <UiDataTable v-if="routes.length" class="!mt-0">
                    <table class="ods-table">
                        <thead><tr><th>Rota</th><th class="hidden sm:table-cell">Produto</th><th class="hidden sm:table-cell">Tarifa</th><th class="w-32"><span class="sr-only">Usar</span></th></tr></thead>
                        <tbody>
                            <tr v-for="r in routes" :key="r.id">
                                <td class="w-full max-w-0">
                                    <span class="block font-medium">{{ r.name }}</span>
                                    <span class="block text-xs text-ink-700">ID {{ r.id }}<span class="sm:hidden"> · {{ r.product || '—' }} · {{ r.price !== null ? money(r.price) : '—' }}</span></span>
                                </td>
                                <td class="hidden text-sm text-ink-700 sm:table-cell">{{ r.product || '—' }}</td>
                                <td class="hidden text-sm whitespace-nowrap tabular-nums sm:table-cell">{{ r.price !== null ? money(r.price) : '—' }}</td>
                                <td class="text-right">
                                    <UiBadge v-if="comtele.route === r.id" tone="success">Em uso</UiBadge>
                                    <UiButton v-else size="sm" :loading="using === r.id" @click="useRoute(r.id)">Usar esta</UiButton>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </UiDataTable>
                <p v-else class="px-4 py-6 text-sm text-ink-700 sm:px-5">Nenhuma rota carregada. Clique em Atualizar saldos (no alto da página) ou teste a conexão da Comtele.</p>
            </UiCard>

            <UiCard title="Texto do SMS">
                <UiSwitch
                    :model-value="strip"
                    label="Remover acentos"
                    description="Sem acentos, cada parte do SMS tem até 160 caracteres. Com acentos, a mensagem vira Unicode e cada parte cai para 70 caracteres (cada parte é cobrada como um SMS)."
                    @update:model-value="(v) => toggleStrip(!!v)"
                />
                <p v-if="smsmais?.max_chars" class="mt-3 text-xs text-ink-700">
                    A SMS Mais aceita até {{ smsmais.max_chars }} caracteres sem o SMS longo contratado: textos maiores (como convites com o link pessoal) saem pela {{ comtele?.configured && comtele.enabled ? 'Comtele' : 'reserva, quando houver' }}.
                </p>
            </UiCard>
        </div>

        <div class="space-y-6">
            <UiCard v-for="p in providers.filter((x) => x.has_key)" :key="p.key" :title="`Conta da ${p.label}`">
                <dl class="space-y-3 text-sm">
                    <div class="flex justify-between gap-3"><dt class="text-ink-700">Saldo</dt><dd class="tabular-nums">{{ providerBalance(p) }}</dd></div>
                    <div v-if="p.snapshot.price !== null && p.snapshot.price !== undefined" class="flex justify-between gap-3"><dt class="text-ink-700">Preço do SMS</dt><dd class="tabular-nums">{{ money(p.snapshot.price) }}</dd></div>
                    <div v-if="p.api_label" class="flex justify-between gap-3"><dt class="text-ink-700">Painel</dt><dd class="text-right">{{ p.api_label }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-ink-700">Atualizado</dt><dd>{{ p.snapshot.fetched_at ? relativeTime(p.snapshot.fetched_at) : 'nunca' }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-ink-700">Webhook</dt><dd>{{ !p.webhook.status ? 'não disponível' : p.webhook.last_event_at ? `último aviso ${relativeTime(p.webhook.last_event_at)}` : 'nenhum aviso ainda' }}</dd></div>
                </dl>
                <p v-if="p.snapshot.error" class="mt-3 text-xs break-words text-danger-600">{{ p.snapshot.error }}</p>
                <UiButton class="mt-4 w-full" variant="secondary" @click="emit('configure', p)">Credenciais e webhook na Conexão</UiButton>
            </UiCard>

            <UiCard title="Como funciona">
                <ul class="list-disc space-y-1.5 pl-4 text-sm text-ink-700">
                    <li>Códigos (cadastro, celular, senha e signatário) saem na hora; avisos e lembretes vão pela fila, que tenta de novo quando os dois provedores estão fora do ar.</li>
                    <li>A SMS Mais não envia em dobro o mesmo identificador: um SMS sem confirmação é conferido pela consulta da situação e só sai de novo se ela não o recebeu.</li>
                    <li>A Comtele não tem essa consulta: um SMS dela sem confirmação aguarda o webhook e nunca é repetido sozinho.</li>
                    <li>Credenciais e webhooks de cada provedor ficam na aba Conexão, cifrados no banco.</li>
                </ul>
            </UiCard>
        </div>
    </div>
</template>
