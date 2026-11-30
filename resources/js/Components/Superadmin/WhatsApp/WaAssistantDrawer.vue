<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCollapse from '@/Components/ui/UiCollapse.vue';
import UiDrawer from '@/Components/ui/UiDrawer.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiSwitch from '@/Components/ui/UiSwitch.vue';
import UiTextarea from '@/Components/ui/UiTextarea.vue';
import { useFeature } from '@/composables/useFeature';
import { ChevronDown, Star } from '@/icons';
import type { WaAssistant, WaChatStats } from './types';

/**
 * Ajustes do assistente de IA do Chat: ligar no WhatsApp, o chat do app (painel Ajuda, com a mesma IA), o chat do site
 * e da central de ajuda (com o teto de gasto diário da IA), referência completa no prompt e orientações da equipe (o
 * modelo fica em Revisões de IA › Configurações e a chave de API em Integrações), com os números e o custo estimado dos
 * últimos 30 dias.
 */
const props = defineProps<{ assistant: WaAssistant; stats: WaChatStats; supportHours: string }>();
const { has } = useFeature();
const pct = (n: number, d: number) => `${d ? Math.round((n / d) * 100) : 0}%`;
const plural = (n: number, one: string, many: string) => `${n} ${n === 1 ? one : many}`;
/** "O que ele faz": texto longo, recolhido até pedir. */
const aboutOpen = ref(false);
const open = defineModel<boolean>('open', { default: false });

const values = () => ({
    enabled: props.assistant.enabled,
    app_enabled: !!props.assistant.app?.enabled,
    site_enabled: !!props.assistant.site?.enabled,
    site_daily_budget: props.assistant.site?.daily_budget_usd ?? 5,
    instructions: props.assistant.instructions,
    reference_inline: props.assistant.reference_inline,
});
const form = useForm(values());
watch(open, (v) => {
    if (v) {
        form.defaults(values());
        form.reset();
        form.clearErrors();
    }
});
const save = () => form.put(route('superadmin.whatsapp.assistant.update'), { preserveScroll: true, onSuccess: () => (open.value = false) });

const usage = computed(() => props.assistant.usage);
const appUsage = computed(() => props.assistant.app?.usage ?? null);
const siteUsage = computed(() => props.assistant.site?.usage ?? null);
const siteBudgetHelp = computed(() => {
    const s = props.assistant.site;
    const today = s ? `Hoje: ${s.spent_today_label}${s.over_budget ? ', teto atingido (a IA volta às 0h)' : ''}.` : '';
    return `Atingido o teto, a IA para no site até 0h (Brasília): quem escrever recebe a confirmação automática e vocês, o aviso. ${today}`;
});
const cache = computed(() => props.assistant.prompt_cache);
/** "cerca de US$ 0,12", mas "menos de US$ 0,01" (AssistantUsageMeter::usd) sem o "cerca de". */
const about = (usd: string) => (usd.startsWith('menos de') ? usd : `cerca de ${usd}`);
const referenceHelp = computed(
    () =>
        `Respostas mais rápidas e precisas: a IA consulta a referência do produto sem gastar rodadas buscando. A primeira resposta depois de 5 min sem conversa grava perto de ${Math.round(cache.value.tokens / 1000)} mil tokens no cache (${about(cache.value.write)} no ${cache.value.model}); as seguintes leem do cache por ${about(cache.value.read)} cada. Desligado, vai só o mapa e a IA busca e lê as páginas.`,
);
</script>

<template>
    <UiDrawer v-model:open="open" title="Assistente de IA" wide>
        <form id="wa-assistant" class="space-y-5" @submit.prevent="save">
            <UiSwitch v-model="form.enabled" label="Responder no WhatsApp" description="Responde na hora, a qualquer hora, às conversas do WhatsApp que estão com a IA. Desligado, saem as respostas automáticas de sempre e a equipe responde pelo Chat." />
            <UiSwitch
                v-model="form.app_enabled"
                label="Chat do app (painel Ajuda)"
                description="O botão Ajuda do app ganha a aba Conversar, com a mesma IA, e as conversas entram neste Chat. Quem pede alguém da equipe avisa vocês, e a resposta aparece no painel da pessoa, com aviso no sino. Desligado, a Ajuda mostra só a central de ajuda."
            />
            <UiSwitch
                v-model="form.site_enabled"
                label="Chat do site e da central de ajuda"
                description="O botão de conversa aparece no site e na central de ajuda, com a mesma IA, e as conversas entram neste Chat. O próprio assistente pergunta o nome e o WhatsApp (sem conferência); dados da conta só com o código no e-mail da conta. A resposta da equipe aparece no chat e, fora dele, vai pelo WhatsApp informado."
            />
            <div v-if="form.site_enabled" class="max-w-xs">
                <UiInput
                    id="wa-site-budget"
                    v-model="form.site_daily_budget"
                    type="number"
                    min="0.5"
                    step="0.5"
                    :max="200"
                    inputmode="decimal"
                    label="Teto de gasto diário da IA no site (US$)"
                    :error="form.errors.site_daily_budget"
                    :help="siteBudgetHelp"
                />
            </div>
            <UiAlert v-if="!assistant.ready" tone="warning" title="Ainda não responde">
                {{ assistant.issues[0] }}
                <template v-if="!has('superadmin.integrations')"> Peça a quem cuida das Integrações para ajustar.</template>
                <!-- O Atendimento não dá as Integrações (credenciais): sem o módulo, o link levaria a uma página proibida. A aba
                     é a do provedor do modelo em uso (gpt-… na OpenAI), como no Dashboard. -->
                <template v-if="has('superadmin.integrations')" #action>
                    <UiButton variant="link" :href="route('superadmin.integrations.index', { tab: assistant.model?.toLowerCase().startsWith('gpt-') ? 'openai' : 'anthropic' })">Abrir Integrações</UiButton>
                </template>
            </UiAlert>
            <UiSwitch v-model="form.reference_inline" label="Referência completa no prompt" :description="referenceHelp" />

            <!-- Últimos 30 dias: notas, atendimentos resolvidos pela IA, quem voltou em até 24 h e o custo estimado. -->
            <div v-if="stats.closed || stats.ratings || usage.total || appUsage?.total || siteUsage?.total" class="rounded-md border border-ink-100 p-4 text-sm">
                <p class="font-medium">Últimos 30 dias</p>
                <ul class="mt-2 space-y-1 text-ink-700">
                    <li v-if="stats.rating_avg !== null" class="flex items-center gap-1">
                        <Star :size="18" class="shrink-0 text-warning-600" aria-hidden="true" />Nota média {{ stats.rating_avg.toLocaleString('pt-BR') }} ({{ plural(stats.ratings, 'nota', 'notas') }}, {{ pct(stats.rating_good, stats.ratings) }} com 4 ou 5)
                    </li>
                    <li v-if="stats.closed">{{ plural(stats.closed, 'atendimento encerrado', 'atendimentos encerrados') }}, {{ pct(stats.resolved_by_ai, stats.closed) }} resolvidos pela IA</li>
                    <li v-if="stats.reopened_24h">{{ stats.reopened_24h }} voltaram em até 24 h</li>
                    <li v-if="usage.total">
                        Custo estimado da IA no WhatsApp: {{ usage.cost_label }} em {{ plural(usage.responses, 'resposta enviada', 'respostas enviadas') }}<template v-if="usage.per_response">, {{ usage.per_response }} por resposta</template
                        ><template v-if="usage.per_closed"> e {{ usage.per_closed }} por atendimento encerrado</template>
                    </li>
                    <li v-if="appUsage?.total">
                        No chat do app: {{ appUsage.cost_label }} em {{ plural(appUsage.responses, 'resposta enviada', 'respostas enviadas') }}<template v-if="appUsage.per_response">, {{ appUsage.per_response }} por resposta</template>
                    </li>
                    <li v-if="siteUsage?.total">
                        No chat do site: {{ siteUsage.cost_label }} em {{ plural(siteUsage.responses, 'resposta enviada', 'respostas enviadas') }}<template v-if="siteUsage.per_response">, {{ siteUsage.per_response }} por resposta</template>
                    </li>
                </ul>
                <p v-if="usage.total || appUsage?.total || siteUsage?.total" class="mt-2 text-xs text-ink-700">
                    Estimativa pelo preço de tabela da Anthropic, somando todas as chamadas ao modelo (também os lembretes e as respostas descartadas ou com falha). Não é a fatura.
                </p>
            </div>

            <div class="rounded-md border border-ink-100 text-sm">
                <button type="button" class="flex w-full items-center justify-between gap-3 px-4 py-3 text-left font-medium" :aria-expanded="aboutOpen" aria-controls="wa-assistant-about" @click="aboutOpen = !aboutOpen">
                    O que ele faz<ChevronDown :size="20" class="shrink-0 text-ink-500 transition-transform duration-200" :class="{ 'rotate-180': aboutOpen }" />
                </button>
                <UiCollapse id="wa-assistant-about" :open="aboutOpen">
                    <div class="px-4 pb-4">
                        <ul class="list-disc space-y-1 pl-5 text-ink-700">
                            <li>Conversa de forma natural e resolve o atendimento do começo ao fim, sem passar para a equipe. Enquanto escreve, a pessoa vê "digitando…".</li>
                            <li>
                                A quem pede para falar com alguém (ou toca em Falar com alguém ou Quero ajuda), mostra o formulário de contato do site e o horário da equipe, sem prometer transferir a conversa, e segue ajudando por
                                ali.
                            </li>
                            <li>Conhece o app pela referência do produto, gerada do próprio código (telas, botões, regras, limites e mensagens de erro, atualizada todo dia quando o código muda), além da central de ajuda e dos planos e preços de Superadmin › Planos.</li>
                            <li>Envia o link para criar uma nova senha ao e-mail da conta, como em "Esqueci minha senha".</li>
                            <li>Antes de falar de plano, cobranças, uso ou envelopes, confirma a identidade com um código de 6 dígitos enviado ao e-mail da conta.</li>
                            <li>Mostra a quem recebeu um documento a situação dos convites enviados para aquele número.</li>
                            <li>Se a pessoa parar de responder, manda uma única mensagem depois de {{ assistant.followup_minutes }} min perguntando se ficou alguma dúvida ou se pode encerrar; sem resposta, encerra {{ assistant.close_minutes / 60 }} h depois.</li>
                            <li>Ao final, pergunta se pode encerrar e pede uma nota de 1 a 5 estrelas, que aparece na conversa e nos números do Chat.</li>
                        </ul>
                        <p class="mt-2 text-ink-700">Ele não altera dados, plano, cobrança nem envelopes, e só fala do ODSign (regra da Meta para IA no WhatsApp). Para o que ele não executa (reembolso, cancelamento, dados pessoais), explica o caminho. A equipe pode assumir qualquer conversa: a IA para de responder nela.</p>
                        <p class="mt-2 text-ink-700">
                            No chat do app, a identidade é a sessão (sem código), a IA sabe em que tela a pessoa está e não manda lembrete de inatividade. Quem pede alguém da equipe avisa vocês no sino e por e-mail; a IA continua
                            atendendo até alguém assumir. O Superadmin e o "acessar como" não usam o chat.
                        </p>
                        <p class="mt-2 text-ink-700">
                            No chat do site, a pessoa não está logada: o nome e o WhatsApp informados não confirmam nada, e a IA só fala da conta depois do código no e-mail da conta, como no WhatsApp. Ela sabe em que página do site ou
                            da central de ajuda a pessoa está, não vê convites e não manda lembrete de inatividade. Quem pede alguém da equipe avisa vocês no sino e por e-mail.
                        </p>
                        <p v-if="assistant.customer_data_from" class="mt-2 text-ink-700">
                            Assuntos de envelopes e nomes de quem enviou ou recebeu documentos (e das empresas) só vão para a IA a partir de {{ assistant.customer_data_from }} (aviso de 30 dias do Acordo de tratamento de dados): até lá ela os vê ocultos e indica o app ou o convite.
                        </p>
                    </div>
                </UiCollapse>
            </div>

            <UiTextarea
                v-model="form.instructions"
                label="Orientações da equipe (opcional)"
                :rows="5"
                :counter="3000"
                maxlength="3000"
                :error="form.errors.instructions"
                help="Valem para todas as conversas. Ex.: uma promoção em vigor ou como tratar um assunto."
            />
            <p class="text-xs text-ink-700">
                O assistente usa {{ assistant.model }}, escolhido em Revisões de IA › Configurações, sempre pela chave de API da plataforma (OpenAI ou Anthropic). A quem pede para falar com alguém, ele informa o horário de
                atendimento da equipe: {{ supportHours }} (Jornadas › Ajustes).
            </p>
        </form>
        <template #footer>
            <UiButton variant="ghost" @click="open = false">Cancelar</UiButton>
            <UiButton variant="primary" :loading="form.processing" @click="save">Salvar</UiButton>
        </template>
    </UiDrawer>
</template>
