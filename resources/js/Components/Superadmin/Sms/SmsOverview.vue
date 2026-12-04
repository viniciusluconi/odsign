<script setup lang="ts">
import { computed, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { ArrowDown, ArrowUp, Settings2 } from '@/icons';
import SetupSteps from '../SetupSteps.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import UiDataTable from '@/Components/ui/UiDataTable.vue';
import UiDetail from '@/Components/ui/UiDetail.vue';
import UiSwitch from '@/Components/ui/UiSwitch.vue';
import UiTooltip from '@/Components/ui/UiTooltip.vue';
import { formatTime, money, relativeTime } from '@/lib/format';
import { providerBalance, providerState, type SmsAction, type SmsProvider } from './types';

/**
 * Visão geral do SMS: provedores na ordem de envio (liga/desliga, pausa e saldo; com mais de um, principal e reserva),
 * primeiros passos e remoção de acentos. Configurar leva à aba Conexão, com as credenciais de cada um.
 */
const props = defineProps<{ providers: SmsProvider[]; actions: SmsAction[]; stripAccents: boolean }>();
const emit = defineEmits<{ tab: [t: string]; configure: [p: SmsProvider] }>();

const byKey = (k: string) => props.providers.find((p) => p.key === k);
const smsmais = computed(() => byKey('smsmais'));
const ready = computed(() => props.actions.filter((a) => a.ready).length);
const steps = computed(() => [
    { title: 'Conectar a SMS Mais', done: !!smsmais.value?.has_key, text: 'Token da API do painel da SMS Mais, salvar e testar.' },
    { title: 'Receber os avisos de entrega (webhook)', done: props.providers.filter((p) => p.has_key).every((p) => !!p.webhook.last_event_at) && props.providers.some((p) => p.has_key), text: 'Cadastre a URL do webhook de entrega no painel do provedor.' },
    { title: 'Ligar as mensagens', done: ready.value > 0, text: 'Revise os textos e ligue as ações em Mensagens.' },
]);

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
            <UiCard title="Provedores de envio" description="Todos os SMS da plataforma saem pelo primeiro provedor ligado e pronto." :padded="false">
                <UiDataTable class="!mt-0">
                    <table class="ods-table">
                        <thead>
                            <tr>
                                <th v-if="providers.length > 1" class="w-28">Ordem</th>
                                <th>Provedor</th>
                                <th class="hidden sm:table-cell">Situação</th>
                                <th>Usar</th>
                                <th class="hidden w-12 sm:table-cell"><span class="sr-only">Configurar</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(p, i) in providers" :key="p.key">
                                <td v-if="providers.length > 1">
                                    <!-- Os botões só de ícone da linha densa (UiButton ghost icon sm, com a área de toque de 40) e 8 px entre
                                         eles; no topo ou no fim, o foco passa ao vizinho (UiButton). -->
                                    <div class="flex items-center gap-2">
                                        <span class="w-5 text-center font-semibold tabular-nums">{{ p.position }}</span>
                                        <UiButton variant="ghost" icon size="sm" :disabled="i === 0 || saving" :aria-label="`Subir ${p.label} na ordem`" @click="move(i, -1)"><ArrowUp :size="20" /></UiButton>
                                        <UiButton variant="ghost" icon size="sm" :disabled="i === providers.length - 1 || saving" :aria-label="`Descer ${p.label} na ordem`" @click="move(i, 1)"><ArrowDown :size="20" /></UiButton>
                                    </div>
                                </td>
                                <td class="w-full max-w-0">
                                    <span class="flex flex-wrap items-center gap-1.5">
                                        <button type="button" class="font-medium hover:underline" :aria-label="`Configurar ${p.label}`" @click="emit('configure', p)">{{ p.label }}</button>
                                        <UiBadge v-if="providers.length > 1" :tone="i === 0 ? 'accent' : 'neutral'">{{ i === 0 ? 'Principal' : 'Reserva' }}</UiBadge>
                                        <UiBadge v-if="p.sandbox" tone="warning">Homologação</UiBadge>
                                    </span>
                                    <span class="block text-xs text-on-surface-variant">{{ sourceLabel(p) }}{{ p.max_chars ? ` · até ${p.max_chars} caracteres` : '' }}</span>
                                    <!-- Celular: situação (e a pausa) sob o nome. Saldo e envios do mês sempre aqui (os totais estão nos indicadores). -->
                                    <span class="mt-1 block sm:hidden"><UiBadge :tone="providerState(p).tone" class="whitespace-nowrap">{{ providerState(p).label }}</UiBadge></span>
                                    <span v-if="p.paused" class="mt-1 block text-xs text-on-surface-variant sm:hidden">
                                        até {{ formatTime(p.paused.until) }} ·
                                        <UiButton variant="link" @click="resume(p)">Retomar agora</UiButton>
                                    </span>
                                    <span class="mt-0.5 block text-xs text-on-surface-variant tabular-nums">
                                        Saldo {{ providerBalance(p) }}<template v-if="p.snapshot.sms !== null && p.snapshot.sms !== undefined"> (≈ {{ p.snapshot.sms.toLocaleString('pt-BR') }} SMS)</template> · {{ p.month }} no mês
                                    </span>
                                </td>
                                <td class="hidden sm:table-cell">
                                    <UiTooltip :text="providerState(p).detail">
                                        <UiBadge :tone="providerState(p).tone" class="whitespace-nowrap">{{ providerState(p).label }}</UiBadge>
                                    </UiTooltip>
                                    <span v-if="p.paused" class="mt-1 block text-xs text-on-surface-variant">
                                        até {{ formatTime(p.paused.until) }} ·
                                        <UiButton variant="link" @click="resume(p)">Retomar agora</UiButton>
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
                <p class="border-t border-outline-variant px-4 py-3 text-xs text-on-surface-variant sm:px-6">
                    Recusa certa do provedor por um problema dele (fora do ar, tempo de conexão esgotado, credencial recusada ou sem saldo) o deixa alguns minutos em pausa, até um envio aceito, o teste da conexão ou Retomar agora. Quando não dá para saber se
                    ele aceitou (sem resposta depois do envio), o SMS não é reenviado sozinho: fica "Sem confirmação" até a consulta da situação ou o webhook esclarecer.
                </p>
            </UiCard>

            <SetupSteps :steps="steps">
                <template #action="{ index: i }">
                    <UiButton v-if="i === 0 && smsmais" size="sm" @click="emit('configure', smsmais)">Configurar a SMS Mais</UiButton>
                    <UiButton v-else-if="i === 1" size="sm" @click="emit('tab', 'conexao')">Abrir a conexão</UiButton>
                    <UiButton v-else-if="i === 2" size="sm" @click="emit('tab', 'actions')">Ver mensagens</UiButton>
                </template>
            </SetupSteps>

            <UiCard title="Texto do SMS">
                <UiSwitch
                    :model-value="strip"
                    label="Remover acentos"
                    description="Sem acentos, cada parte do SMS tem até 160 caracteres. Com acentos, a mensagem vira Unicode e cada parte cai para 70 caracteres (cada parte é cobrada como um SMS)."
                    @update:model-value="(v) => toggleStrip(!!v)"
                />
                <p v-if="smsmais?.max_chars" class="mt-3 text-xs text-on-surface-variant">
                    A SMS Mais aceita até {{ smsmais.max_chars }} caracteres sem o SMS longo contratado: textos maiores (como convites com o link pessoal) são recusados. Encurte o texto em Mensagens ou contrate o SMS longo.
                </p>
            </UiCard>
        </div>

        <div class="space-y-6">
            <UiCard v-for="p in providers.filter((x) => x.has_key)" :key="p.key" :title="`Conta da ${p.label}`">
                <dl class="space-y-3 text-sm">
                    <UiDetail label="Saldo"><span class="tabular-nums">{{ providerBalance(p) }}</span></UiDetail>
                    <UiDetail v-if="p.snapshot.price !== null && p.snapshot.price !== undefined" label="Preço do SMS"><span class="tabular-nums">{{ money(p.snapshot.price) }}</span></UiDetail>
                    <UiDetail label="Atualizado" :value="p.snapshot.fetched_at ? relativeTime(p.snapshot.fetched_at) : 'nunca'" />
                    <UiDetail label="Webhook" :value="p.webhook.last_event_at ? `último aviso ${relativeTime(p.webhook.last_event_at)}` : 'nenhum aviso ainda'" />
                </dl>
                <p v-if="p.snapshot.error" class="mt-3 text-xs break-words text-danger-600">{{ p.snapshot.error }}</p>
                <UiButton class="mt-4 w-full" variant="secondary" @click="emit('configure', p)">Credenciais e webhook na Conexão</UiButton>
            </UiCard>

            <UiCard title="Como funciona">
                <ul class="list-disc space-y-1.5 pl-4 text-sm text-on-surface-variant">
                    <li>Códigos (cadastro, celular, senha e signatário) saem na hora; avisos e lembretes vão pela fila, que tenta de novo quando o provedor está fora do ar.</li>
                    <li>A SMS Mais não envia em dobro o mesmo identificador: um SMS sem confirmação é conferido pela consulta da situação e só sai de novo se ela não o recebeu.</li>
                    <li>Credenciais e webhooks de cada provedor ficam na aba Conexão, cifrados no banco.</li>
                </ul>
            </UiCard>
        </div>
    </div>
</template>
