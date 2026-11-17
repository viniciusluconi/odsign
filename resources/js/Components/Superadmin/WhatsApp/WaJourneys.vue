<script setup lang="ts">
import { computed, ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { CircleAlert, CircleCheck } from '@/icons';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiModal from '@/Components/ui/UiModal.vue';
import UiSwitch from '@/Components/ui/UiSwitch.vue';
import { formatDate, money } from '@/lib/format';
import { TEMPLATE_TONE, type WaJourneySend, type WaJourneyStep, type WaJourneys } from './types';

/**
 * Superadmin › WhatsApp › Jornadas (docs/estrategia-whatsapp.md): boas-vindas, ativação, limite do plano, pedido e
 * plano para os usuários da plataforma. Mensagens da conta saem sempre; marketing para quem não pediu para parar, pelo
 * número de relacionamento, depois da verificação da empresa, dentro do teto, do horário e do orçamento.
 */
const props = defineProps<{ journeys: WaJourneys; configured: boolean }>();
const emit = defineEmits<{ tab: [string] }>();

const form = useForm({ ...props.journeys.settings });
const save = () => form.put(route('superadmin.whatsapp.journeys.update'), { preserveScroll: true });

// Modelos das jornadas (textos aprovados): criados na Meta de uma vez; cada ação fica ligada ao seu.
const missing = computed(() => props.journeys.templates.filter((t) => !t.status).length);
const confirmCreate = ref(false);
const creating = ref(false);
function createTemplates() {
    router.post(route('superadmin.whatsapp.journeys.templates'), {}, {
        preserveScroll: true,
        onStart: () => (creating.value = true),
        onFinish: () => ((creating.value = false), (confirmCreate.value = false)),
    });
}

const limit = computed(() => props.journeys.portfolio_limit);
const verified = computed(() => limit.value === 'unlimited' || (typeof limit.value === 'number' && limit.value > 250));
const readySteps = computed(() => props.journeys.steps.filter((s) => s.ready).length);
const checklist = computed(() => [
    { ok: props.journeys.settings.enabled, label: 'Jornadas ligadas', detail: props.journeys.settings.enabled ? 'o agendador processa a cada 5 minutos' : 'nada é enviado enquanto estiver desligado' },
    { ok: readySteps.value > 0, label: 'Modelos aprovados e ações ligadas', detail: `${readySteps.value} de ${props.journeys.steps.length} etapas prontas (Mensagens › Relacionamento com clientes)` },
    { ok: !!props.journeys.number, label: 'Número de relacionamento', detail: props.journeys.number ? `${props.journeys.number.display_phone_number ?? props.journeys.number.id}${props.journeys.number.verified_name ? ' · ' + props.journeys.number.verified_name : ''}` : 'sem ele, só as mensagens da conta saem (pelo número dos convites)' },
    { ok: verified.value, label: 'Verificação da empresa na Meta', detail: limit.value === null ? 'limite do portfólio desconhecido: atualize em Visão geral' : `limite do portfólio: ${limit.value === 'unlimited' ? 'ilimitado' : `${limit.value.toLocaleString('pt-BR')} pessoas por dia`}${verified.value ? '' : ' (o marketing só sai acima de 250)'}` },
]);
const marketingReady = computed(() => checklist.value.every((c) => c.ok));
const budgetPct = computed(() => (props.journeys.settings.budget > 0 ? Math.min(100, Math.round((props.journeys.budget_used / props.journeys.settings.budget) * 100)) : 0));
const pct = (n: number, d: number) => (d ? `${Math.round((n / d) * 100)}%` : '');
const plural = (n: number, one: string, many: string) => `${n} ${n === 1 ? one : many}`;
/**
 * Etapas em telas estreitas (com o menu lateral aberto, até o 2xl): só enviadas, lidas, cliques, custo e conversões
 * ficam em colunas; as demais contagens vão em uma linha sob o nome, só as que não são zero.
 */
const extras = (s: WaJourneyStep) =>
    [
        s.scheduled ? plural(s.scheduled, 'agendada', 'agendadas') : null,
        s.replied ? plural(s.replied, 'resposta', 'respostas') : null,
        s.optouts ? plural(s.optouts, 'saída', 'saídas') : null,
        s.control ? `${s.control} no grupo de controle` : null,
        s.skipped ? plural(s.skipped, 'não enviada', 'não enviadas') : null,
    ]
        .filter(Boolean)
        .join(' · ');
/** Detalhe de uma etapa enviada: motivo (ou cliques) e a resposta. */
const detail = (r: WaJourneySend) => [r.reason ?? (r.clicks ? plural(r.clicks, 'clique', 'cliques') : ''), r.reply ? `respondeu "${r.reply}"` : ''].filter(Boolean).join(' · ');
const STATUS_TONE: Record<string, 'success' | 'danger' | 'warning' | 'info' | 'neutral'> = { scheduled: 'info', sent: 'success', control: 'neutral', skipped: 'warning', failed: 'danger' };
</script>

<template>
    <div class="space-y-6">
        <UiAlert v-if="!marketingReady" tone="info" title="Marketing ainda não sai">
            As mensagens da conta (boas-vindas, pedido, cartão recusado e plano ativado) saem assim que as jornadas estiverem ligadas e os modelos aprovados. As de marketing não vão para quem pediu para parar e também
            precisam do número de relacionamento e da verificação da empresa na Meta (com 250 pessoas por dia, a vaga fica para os convites e códigos de assinatura).
        </UiAlert>

        <div class="grid grid-cols-1 gap-6 xl:grid-cols-[1fr_380px]">
            <UiCard title="O que precisa estar pronto">
                <ul class="divide-y divide-ink-100">
                    <li v-for="c in checklist" :key="c.label" class="flex items-start gap-3 py-2.5">
                        <component :is="c.ok ? CircleCheck : CircleAlert" :size="18" filled class="mt-px shrink-0" :class="c.ok ? 'text-success-600' : 'text-warning-600'" />
                        <span class="min-w-0">
                            <span class="block text-sm font-medium">{{ c.label }}</span>
                            <span class="block text-xs text-ink-700">{{ c.detail }}</span>
                        </span>
                    </li>
                </ul>
                <div class="mt-3 flex flex-wrap gap-2">
                    <UiButton size="sm" variant="ghost" @click="emit('tab', 'overview')">Escolher o número</UiButton>
                    <UiButton size="sm" variant="ghost" @click="emit('tab', 'actions')">Ver as mensagens</UiButton>
                </div>
            </UiCard>

            <UiCard title="Neste mês">
                <dl class="space-y-3 text-sm">
                    <div>
                        <div class="flex justify-between gap-3"><dt class="text-ink-700">Orçamento de marketing</dt><dd class="font-medium tabular-nums">{{ money(journeys.budget_used) }} de {{ money(journeys.settings.budget) }}</dd></div>
                        <div class="mt-1.5 h-1.5 overflow-hidden rounded-full bg-ink-100"><div class="h-full rounded-full" :class="budgetPct >= 90 ? 'bg-warning-600' : 'bg-accent-600'" :style="{ width: `${budgetPct}%` }" /></div>
                    </div>
                    <div class="flex justify-between gap-3"><dt class="text-ink-700">Pessoas que pediram para parar</dt><dd class="font-medium tabular-nums">{{ journeys.stopped }} de {{ journeys.users }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-ink-700">Contatos do chat do site que não querem ofertas</dt><dd class="font-medium tabular-nums">{{ journeys.lead_stopped }} de {{ journeys.leads }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-ink-700">Teto por pessoa</dt><dd class="font-medium">4 a cada 30 dias</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-ink-700">Horário do marketing</dt><dd class="text-right font-medium">dias úteis 9h–19h, sábado 9h–13h</dd></div>
                </dl>
            </UiCard>
        </div>

        <UiCard title="Modelos das jornadas">
            <template #actions>
                <UiButton size="sm" variant="primary" :disabled="!configured || !missing" @click="confirmCreate = true">{{ missing ? `Criar ${plural(missing, 'modelo', 'modelos')}` : 'Todos criados' }}</UiButton>
            </template>
            <ul class="grid grid-cols-1 gap-x-6 gap-y-2 md:grid-cols-2">
                <li v-for="t in journeys.templates" :key="t.name" class="flex items-center justify-between gap-3 text-sm">
                    <span class="min-w-0">
                        <span class="block font-medium">{{ t.label }}</span>
                        <span class="block font-mono text-xs text-ink-700">{{ t.name }}</span>
                    </span>
                    <span class="flex shrink-0 items-center gap-1.5">
                        <UiBadge :tone="t.category === 'MARKETING' ? 'accent' : 'neutral'">{{ t.category === 'MARKETING' ? 'Marketing' : 'Utilidade' }}</UiBadge>
                        <UiBadge v-if="t.status" :tone="TEMPLATE_TONE[t.status] ?? 'neutral'">{{ t.status_label }}</UiBadge>
                        <span v-else class="text-xs text-ink-700">não criado</span>
                    </span>
                </li>
            </ul>
            <p class="mt-3 text-xs text-ink-700">Textos aprovados na estratégia (sem rodapé e com a marca em negrito). A boas-vindas leva a imagem da marca no cabeçalho. Se a Meta mudar a categoria, só o custo muda.</p>
        </UiCard>

        <UiModal v-model:open="confirmCreate" title="Criar os modelos das jornadas" size="md">
            <div class="space-y-3 text-sm">
                <p>Os modelos que faltam vão para a análise da Meta (de minutos a 24 h) e cada ação de relacionamento fica ligada ao seu. Nada é enviado antes de a Meta aprovar e de as jornadas estarem ligadas.</p>
                <p class="text-ink-700">A imagem da boas-vindas é enviada como amostra (é preciso o ID do app em WhatsApp › Conexão).</p>
            </div>
            <template #footer>
                <UiButton variant="ghost" @click="confirmCreate = false">Cancelar</UiButton>
                <UiButton variant="primary" :loading="creating" @click="createTemplates">Criar {{ plural(missing, 'modelo', 'modelos') }}</UiButton>
            </template>
        </UiModal>

        <UiCard title="Ajustes">
            <form id="wa-journeys-form" class="space-y-4" @submit.prevent="save">
                <UiSwitch v-model="form.enabled" label="Jornadas ligadas" description="Desligadas, nenhuma etapa é criada nem enviada (nem as boas-vindas)." />
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3">
                    <UiInput v-model.number="form.budget" type="number" min="0" step="1" label="Orçamento de marketing (R$/mês)" :error="form.errors.budget" help="Atingido, o marketing para até o próximo mês." />
                    <UiInput v-model.number="form.cost_marketing" type="number" min="0" step="0.0001" label="Custo por mensagem de marketing (R$)" :error="form.errors.cost_marketing" help="Tabela da Meta para o Brasil (confira no WhatsApp Manager)." />
                    <UiInput v-model.number="form.cost_utility" type="number" min="0" step="0.0001" label="Custo por mensagem da conta (R$)" :error="form.errors.cost_utility" />
                    <UiInput v-model.number="form.control_pct" type="number" min="0" max="50" step="1" label="Grupo de controle (%)" :error="form.errors.control_pct" help="Não recebem o marketing automático: medem o ganho real." />
                    <UiInput v-model="form.support_hours" label="Horário de atendimento" maxlength="80" :error="form.errors.support_hours" help="Usado nas respostas automáticas." />
                    <UiInput v-model="form.review_url" type="url" label="Link de avaliação (opcional)" placeholder="Endereço com https" :error="form.errors.review_url" help="Enviado a quem responde &quot;Gostei muito&quot; ou dá 9 ou 10." />
                </div>
            </form>
            <template #footer>
                <span v-if="form.isDirty" class="text-center text-sm text-ink-700">Há alterações não salvas.</span>
                <UiButton type="submit" form="wa-journeys-form" variant="primary" :loading="form.processing" :disabled="!form.isDirty">Salvar ajustes</UiButton>
            </template>
        </UiCard>

        <UiCard title="Etapas · últimos 90 dias" :padded="false">
            <div class="relative overflow-x-auto">
                <table class="ods-table">
                    <thead>
                        <tr>
                            <th>Etapa</th>
                            <th class="hidden 2xl:table-cell">Tipo</th>
                            <th class="hidden 2xl:table-cell">Agendadas</th>
                            <th>Enviadas</th>
                            <th class="hidden sm:table-cell">Lidas</th>
                            <th class="hidden sm:table-cell">Cliques</th>
                            <th class="hidden 2xl:table-cell">Respostas</th>
                            <th class="hidden 2xl:table-cell">Saídas</th>
                            <th class="hidden 2xl:table-cell">Controle</th>
                            <th class="hidden 2xl:table-cell">Não enviadas</th>
                            <th class="hidden xl:table-cell">Custo</th>
                            <th>Conversões</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="s in journeys.steps" :key="s.key">
                            <td class="w-full max-w-0">
                                <p class="font-medium">{{ s.label }}</p>
                                <p class="mt-0.5 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs">
                                    <UiBadge :tone="s.kind === 'marketing' ? 'accent' : 'neutral'" class="2xl:hidden">{{ s.kind === 'marketing' ? 'Marketing' : 'Conta' }}</UiBadge>
                                    <span :class="s.ready ? 'text-success-600' : 'text-ink-700'">{{ s.ready ? 'pronta' : 'sem modelo aprovado ou desligada' }}</span>
                                </p>
                                <!-- Sob o nome, o que as colunas escondidas mostrariam (só o que não é zero). -->
                                <p v-if="extras(s)" class="mt-0.5 text-xs text-ink-700 2xl:hidden">{{ extras(s) }}</p>
                                <p v-if="s.sent + s.failed" class="mt-0.5 text-xs text-ink-700 sm:hidden">{{ plural(s.read, 'lida', 'lidas') }} · {{ plural(s.clicked, 'clique', 'cliques') }}</p>
                                <p v-if="s.cost" class="mt-0.5 text-xs text-ink-700 xl:hidden">Custo {{ money(s.cost) }}</p>
                            </td>
                            <td class="hidden 2xl:table-cell"><UiBadge :tone="s.kind === 'marketing' ? 'accent' : 'neutral'">{{ s.kind === 'marketing' ? 'Marketing' : 'Conta' }}</UiBadge></td>
                            <td class="hidden text-right tabular-nums 2xl:table-cell">{{ s.scheduled }}</td>
                            <td class="text-right tabular-nums">{{ s.sent }}<span v-if="s.failed" class="block text-xs whitespace-nowrap text-danger-600">{{ plural(s.failed, 'falha', 'falhas') }}</span></td>
                            <td class="hidden text-right tabular-nums sm:table-cell">{{ s.read }}<span v-if="s.sent + s.failed" class="block text-xs text-ink-700">{{ pct(s.read, s.sent + s.failed) }}</span></td>
                            <td class="hidden text-right tabular-nums sm:table-cell">{{ s.clicked }}<span v-if="s.sent" class="block text-xs text-ink-700">{{ pct(s.clicked, s.sent) }}</span></td>
                            <td class="hidden text-right tabular-nums 2xl:table-cell">{{ s.replied }}</td>
                            <td class="hidden text-right tabular-nums 2xl:table-cell" :class="s.optouts ? 'text-warning-600' : ''">{{ s.optouts }}</td>
                            <td class="hidden text-right tabular-nums 2xl:table-cell">{{ s.control }}</td>
                            <td class="hidden text-right tabular-nums 2xl:table-cell">{{ s.skipped }}</td>
                            <td class="hidden text-right whitespace-nowrap tabular-nums xl:table-cell">{{ money(s.cost) }}</td>
                            <td class="text-right tabular-nums">{{ s.conversions }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p class="border-t border-ink-100 px-4 py-3 text-xs text-ink-700 sm:px-5">Conversão: pagamento recebido na mesma conta até 7 dias depois do envio; nas etapas do chat do site, cadastro com o mesmo celular até 14 dias depois. Custo estimado pelos valores dos ajustes.</p>
        </UiCard>

        <UiCard title="Últimas etapas" :padded="false">
            <div v-if="journeys.recent.length" class="relative overflow-x-auto">
                <table class="ods-table">
                    <thead><tr><th class="hidden md:table-cell">Quando</th><th>Etapa</th><th class="hidden sm:table-cell">Pessoa</th><th>Situação</th><th class="hidden 2xl:table-cell">Detalhe</th></tr></thead>
                    <tbody>
                        <tr v-for="r in journeys.recent" :key="r.id">
                            <td class="hidden text-xs whitespace-nowrap text-ink-700 md:table-cell">{{ formatDate(r.sent_at ?? r.due_at) }}</td>
                            <td class="w-full max-w-0">
                                <p class="font-medium">{{ r.step_label }}</p>
                                <!-- Sob a etapa, o que as colunas escondidas mostrariam: quando (celular), a pessoa e o detalhe. -->
                                <p class="text-xs text-ink-700 md:hidden">{{ formatDate(r.sent_at ?? r.due_at) }}</p>
                                <p class="truncate text-xs text-ink-700 sm:hidden">{{ r.user ?? '—' }}<template v-if="r.account"> · {{ r.account.name }}</template><template v-else-if="r.lead"> · contato do chat do site</template></p>
                                <p v-if="detail(r)" class="text-xs text-ink-700 2xl:hidden">{{ detail(r) }}</p>
                            </td>
                            <td class="hidden sm:table-cell">
                                <p>{{ r.user ?? '—' }}</p>
                                <p v-if="r.account" class="text-xs text-ink-700">{{ r.account.name }}</p>
                                <p v-else-if="r.lead" class="text-xs text-ink-700">Contato do chat do site</p>
                            </td>
                            <td><UiBadge :tone="STATUS_TONE[r.status] ?? 'neutral'" class="whitespace-nowrap">{{ r.status_label }}</UiBadge></td>
                            <td class="hidden text-xs text-ink-700 2xl:table-cell"><span class="block max-w-xs">{{ detail(r) }}</span></td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p v-else class="px-4 py-8 text-center text-sm text-ink-700 sm:px-5">Nenhuma etapa ainda. Elas aparecem aqui quando as jornadas estiverem ligadas.</p>
        </UiCard>
    </div>
</template>
