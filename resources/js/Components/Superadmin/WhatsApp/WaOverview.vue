<script setup lang="ts">
import { computed, ref } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import { ChevronDown, CircleAlert, CircleCheck, CircleDashed, Webhook } from '@/icons';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCard from '@/Components/ui/UiCard.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiModal from '@/Components/ui/UiModal.vue';
import { formatDate, relativeTime } from '@/lib/format';
import CopyField from './CopyField.vue';
import { NUMBER_STATUS, QUALITY, tierLabel, type WaAction, type WaConnection, type WaNumber, type WaTemplate } from './types';

/** Visão geral: primeiros passos, números conectados, conta WhatsApp Business e webhook. */
const props = defineProps<{ connection: WaConnection; templates: WaTemplate[]; actions: WaAction[]; recommended: { name: string; exists: boolean }[]; relationshipNumberId?: string | null }>();
const emit = defineEmits<{ tab: [key: string]; recommended: [] }>();

const snap = computed(() => props.connection.snapshot);
const numbers = computed(() => snap.value.numbers ?? []);
const sender = computed(() => numbers.value.find((n) => n.id === props.connection.phone_number_id) ?? null);
const webhookOk = computed(() => !!props.connection.webhook.last_event_at);
const steps = computed(() => [
    {
        title: 'Conectar a conta da Meta',
        text: 'Token permanente de usuário do sistema, ID da conta WhatsApp Business e o número que envia.',
        done: props.connection.configured && props.connection.last_test_ok === true,
    },
    {
        title: 'Receber os eventos (webhook)',
        text: 'Entrega, leitura, falhas e aprovação dos modelos chegam na hora.',
        done: webhookOk.value,
    },
    {
        title: 'Criar os modelos de mensagem',
        text: 'Use os modelos recomendados (código, convite, lembrete, expiração e conclusão) ou crie os seus.',
        done: props.recommended.every((r) => r.exists) || props.templates.some((t) => t.status === 'APPROVED'),
    },
    {
        title: 'Escolher o modelo de cada ação',
        text: 'Cada ação usa um modelo aprovado: códigos, convites, lembretes e recuperação de senha.',
        done: props.actions.some((a) => a.ready),
    },
]);
const allDone = computed(() => steps.value.every((s) => s.done));

const refreshing = ref(false);
const refresh = () => router.post(route('superadmin.whatsapp.sync'), {}, { preserveScroll: true, onStart: () => (refreshing.value = true), onFinish: () => (refreshing.value = false) });
const subscribing = ref(false);
const subscribe = () => router.post(route('superadmin.whatsapp.subscribe'), {}, { preserveScroll: true, onStart: () => (subscribing.value = true), onFinish: () => (subscribing.value = false) });
const useNumber = (n: WaNumber) => router.post(route('superadmin.whatsapp.numbers.use', n.id), {}, { preserveScroll: true });
const useRelationship = (n: WaNumber) => router.post(route('superadmin.whatsapp.numbers.relationship', n.id), {}, { preserveScroll: true });

const registering = ref<WaNumber | null>(null);
const registerOpen = computed({ get: () => !!registering.value, set: (v) => !v && (registering.value = null) });
const pinForm = useForm({ pin: '' });
function register() {
    if (!registering.value) return;
    pinForm.post(route('superadmin.whatsapp.numbers.register', registering.value.id), { preserveScroll: true, onSuccess: () => ((registering.value = null), pinForm.reset()) });
}
const needsRegister = (n: WaNumber) => n.status && n.status !== 'CONNECTED' && n.platform_type !== 'CLOUD_API';
/** Lista dos eventos do webhook (longa): recolhida até pedir. */
const showFields = ref(false);

const tokenInfo = computed(() => {
    const t = snap.value.token;
    if (!t) return props.connection.app_ready ? 'não verificado' : 'informe o ID e o segredo do app para verificar';
    if (t.error) return 'não foi possível verificar';
    if (!t.valid) return 'inválido ou revogado';
    if (t.expires_at === 0) return 'permanente';
    return t.expires_at ? `expira em ${formatDate(new Date(t.expires_at * 1000).toISOString(), false)}` : 'válido';
});
const verification: Record<string, string> = { VERIFIED: 'Verificada', NOT_VERIFIED: 'Não verificada', PENDING: 'Em análise', PENDING_SUBMISSION: 'Envio pendente', REJECTED: 'Recusada', FAILED: 'Falhou', EXPIRED: 'Expirada', REVOKED: 'Revogada' };
const review: Record<string, string> = { APPROVED: 'Aprovada', PENDING: 'Em análise', REJECTED: 'Recusada', DEFERRED: 'Adiada' };
const health: Record<string, { label: string; tone: 'success' | 'warning' | 'danger' }> = { AVAILABLE: { label: 'Pode enviar', tone: 'success' }, LIMITED: { label: 'Limitada', tone: 'warning' }, BLOCKED: { label: 'Bloqueada', tone: 'danger' } };
/** Empresa ainda não verificada na Meta: limite baixo e sem modelos de Autenticação (códigos). */
const businessPending = computed(() => {
    const v = String(snap.value.waba?.business_verification_status ?? '').toUpperCase();
    return !!v && v !== 'VERIFIED';
});
const businessLabel = computed(() => verification[String(snap.value.waba?.business_verification_status ?? '').toUpperCase()] ?? String(snap.value.waba?.business_verification_status ?? ''));
/** Observações da Meta sobre o número quando o envio está limitado (ex.: nome de exibição ainda não aprovado). */
const numberNotes = (n: WaNumber) => ((n.health_status as { entities?: { entity_type?: string; additional_info?: string[] }[] } | undefined)?.entities ?? []).filter((e) => e.entity_type === 'PHONE_NUMBER').flatMap((e) => e.additional_info ?? []);
const alertEvent = computed(() => {
    const e = snap.value.events?.account_update;
    const kind = String(e?.value?.event ?? '');
    const detail = e?.value?.restriction_info ?? e?.value?.violation_info ?? e?.value?.ban_info ?? null;
    return e && /RESTRICTION|VIOLATION|DISABLED|BAN/i.test(kind) ? { at: e.at, kind, info: detail ? JSON.stringify(detail) : '' } : null;
});
</script>

<template>
    <div class="space-y-6">
        <UiAlert v-if="snap.error" tone="danger" title="A Meta não respondeu como esperado">
            {{ snap.error }}
            <template #action><UiButton size="sm" :loading="refreshing" @click="refresh">Tentar de novo</UiButton></template>
        </UiAlert>
        <UiAlert v-if="businessPending" tone="warning" :title="`Verificação da empresa na Meta: ${businessLabel.toLowerCase()}`">
            Enquanto a verificação não é concluída, o limite fica em {{ tierLabel(snap.waba?.whatsapp_business_manager_messaging_limit) }} e a Meta não deixa criar modelos de Autenticação (os códigos de confirmação do celular, de senha e do signatário). Conclua em Gerenciador de Negócios › Central de segurança; depois, crie o modelo de código em Modelos › Criar recomendados.
        </UiAlert>
        <UiAlert v-if="alertEvent" tone="warning" title="Aviso da Meta sobre a conta">
            {{ alertEvent.kind }} · {{ relativeTime(alertEvent.at) }}<span v-if="alertEvent.info" class="block break-all text-xs">{{ alertEvent.info }}</span>
        </UiAlert>

        <UiCard v-if="!allDone" title="Primeiros passos">
            <ol class="divide-y divide-ink-100">
                <li v-for="(s, i) in steps" :key="i" class="flex flex-wrap items-center gap-4 py-3 first:pt-0 last:pb-0">
                    <component :is="s.done ? CircleCheck : CircleDashed" :size="24" :filled="s.done" class="shrink-0" :class="s.done ? 'text-success-600' : 'text-ink-500'" />
                    <div class="min-w-[12rem] flex-1">
                        <p class="text-sm font-medium">{{ i + 1 }}. {{ s.title }}</p>
                        <p class="text-xs text-ink-700">{{ s.text }}</p>
                    </div>
                    <template v-if="!s.done">
                        <UiButton v-if="i === 0" size="sm" :href="route('superadmin.integrations.index', { tab: 'whatsapp' })">Abrir Integrações</UiButton>
                        <UiButton v-else-if="i === 1" size="sm" :loading="subscribing" :disabled="!connection.configured" @click="subscribe"><Webhook :size="18" />Configurar webhook</UiButton>
                        <UiButton v-else-if="i === 2" size="sm" :disabled="!connection.configured" @click="emit('recommended')">Criar modelos recomendados</UiButton>
                        <UiButton v-else size="sm" @click="emit('tab', 'actions')">Ver ações</UiButton>
                    </template>
                </li>
            </ol>
        </UiCard>

        <!-- Duas colunas só do xl: no lg, com o menu lateral aberto, a tabela de números ficaria espremida.
             Sincronizar (no alto da página) relê números, conta e modelos na Meta. -->
        <div class="grid grid-cols-1 items-start gap-6 xl:grid-cols-3">
            <UiCard title="Números conectados" class="xl:col-span-2" :padded="false">
                <template #actions>
                    <span v-if="snap.fetched_at" class="text-xs text-ink-700" v-tooltip="formatDate(snap.fetched_at)">atualizado {{ relativeTime(snap.fetched_at) }}{{ snap.stale ? ' · há mudanças na Meta' : '' }}</span>
                </template>
                <div v-if="numbers.length" class="relative overflow-x-auto">
                    <table class="ods-table">
                        <thead><tr><th>Número</th><th class="hidden sm:table-cell">Situação</th><th class="hidden 2xl:table-cell">Qualidade</th><th class="hidden 2xl:table-cell">Limite de envio</th><th class="w-40"><span class="sr-only">Uso do número</span></th></tr></thead>
                        <tbody>
                            <tr v-for="n in numbers" :key="n.id">
                                <td class="w-full max-w-0">
                                    <p class="font-medium tabular-nums">{{ n.display_phone_number || n.id }}</p>
                                    <p class="truncate text-xs text-ink-700">{{ n.verified_name || '—' }}<span v-if="n.account_mode === 'SANDBOX'"> · teste</span><span v-if="n.is_official_business_account"> · conta oficial</span></p>
                                    <!-- Celular: situação sob o número; até o 2xl, também a qualidade e o limite. -->
                                    <span class="mt-1 flex flex-wrap items-center gap-1 sm:hidden"><UiBadge :tone="NUMBER_STATUS[n.status ?? '']?.tone ?? 'neutral'">{{ NUMBER_STATUS[n.status ?? '']?.label ?? n.status ?? '—' }}</UiBadge></span>
                                    <span class="mt-0.5 block text-xs text-ink-700 2xl:hidden">Qualidade {{ (QUALITY[n.quality_rating ?? 'UNKNOWN']?.label ?? n.quality_rating ?? '—').toLowerCase() }} · {{ tierLabel(n.whatsapp_business_manager_messaging_limit ?? n.messaging_limit_tier) }}</span>
                                </td>
                                <td class="hidden sm:table-cell">
                                    <UiBadge :tone="NUMBER_STATUS[n.status ?? '']?.tone ?? 'neutral'">{{ NUMBER_STATUS[n.status ?? '']?.label ?? n.status ?? '—' }}</UiBadge>
                                    <span v-if="n.health_status?.can_send_message === 'LIMITED'" class="mt-1 block text-xs text-warning-600" v-tooltip="numberNotes(n).join(' ')">Envio limitado pela Meta{{ numberNotes(n).some((x) => /display name/i.test(x)) ? ' (nome de exibição em análise)' : '' }}</span>
                                </td>
                                <td class="hidden 2xl:table-cell"><UiBadge :tone="QUALITY[n.quality_rating ?? 'UNKNOWN']?.tone ?? 'neutral'">{{ QUALITY[n.quality_rating ?? 'UNKNOWN']?.label ?? n.quality_rating }}</UiBadge></td>
                                <td class="hidden text-xs whitespace-nowrap text-ink-700 2xl:table-cell">{{ tierLabel(n.whatsapp_business_manager_messaging_limit ?? n.messaging_limit_tier) }}<span v-if="n.throughput?.level" class="block">{{ n.throughput.level === 'HIGH' ? 'até 1.000 msg/s' : 'até 80 msg/s' }}</span></td>
                                <td class="text-right">
                                    <span class="flex flex-col items-end gap-1">
                                        <UiBadge v-if="n.id === connection.phone_number_id" tone="accent">Envia as mensagens</UiBadge>
                                        <UiButton v-else-if="needsRegister(n)" size="sm" @click="registering = n">Registrar</UiButton>
                                        <UiButton v-else size="sm" variant="ghost" @click="useNumber(n)">Usar este</UiButton>
                                        <UiBadge v-if="n.id === relationshipNumberId" tone="success" v-tooltip="'Boas-vindas, jornadas e respostas dos clientes saem por este número.'">Relacionamento</UiBadge>
                                        <UiButton v-else-if="!needsRegister(n)" size="sm" variant="ghost" @click="useRelationship(n)">Usar para relacionamento</UiButton>
                                    </span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p v-else class="px-4 py-8 text-center text-sm text-ink-700 sm:px-5">{{ connection.configured ? 'Nenhum número lido ainda. Clique em Sincronizar, no alto da página.' : 'Conecte a conta da Meta para ver os números.' }}</p>
                <p v-if="connection.configured && !sender && numbers.length" class="flex items-center gap-2 border-t border-ink-100 px-4 py-3 text-xs text-danger-600 sm:px-5"><CircleAlert :size="16" filled class="shrink-0" />O ID do número configurado não está nesta conta: escolha um número acima.</p>
            </UiCard>

            <div class="space-y-6">
                <UiCard title="Conta WhatsApp Business">
                    <dl v-if="snap.waba" class="space-y-2 text-sm">
                        <div class="flex justify-between gap-3"><dt class="text-ink-700">Nome</dt><dd class="text-right font-medium">{{ snap.waba.name }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-ink-700">ID</dt><dd class="font-medium tabular-nums text-xs">{{ snap.waba.id }}</dd></div>
                        <div v-if="snap.waba.business_verification_status" class="flex justify-between gap-3"><dt class="text-ink-700">Verificação da empresa</dt><dd>{{ verification[String(snap.waba.business_verification_status).toUpperCase()] ?? snap.waba.business_verification_status }}</dd></div>
                        <div v-if="snap.waba.account_review_status" class="flex justify-between gap-3"><dt class="text-ink-700">Revisão da conta</dt><dd>{{ review[snap.waba.account_review_status] ?? snap.waba.account_review_status }}</dd></div>
                        <div v-if="snap.waba.health_status?.can_send_message" class="flex justify-between gap-3"><dt class="text-ink-700">Saúde</dt><dd><UiBadge :tone="health[snap.waba.health_status.can_send_message]?.tone ?? 'neutral'">{{ health[snap.waba.health_status.can_send_message]?.label ?? snap.waba.health_status.can_send_message }}</UiBadge></dd></div>
                        <div v-if="snap.waba.whatsapp_business_manager_messaging_limit" class="flex justify-between gap-3"><dt class="text-ink-700">Limite do portfólio</dt><dd>{{ tierLabel(snap.waba.whatsapp_business_manager_messaging_limit) }}</dd></div>
                        <div v-if="snap.waba.currency" class="flex justify-between gap-3"><dt class="text-ink-700">Moeda</dt><dd>{{ snap.waba.currency }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-ink-700">Token</dt><dd class="text-right">{{ tokenInfo }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-ink-700">Graph API</dt><dd>{{ connection.api_version }}</dd></div>
                    </dl>
                    <p v-else class="text-sm text-ink-700">{{ connection.configured ? 'Clique em Sincronizar para ler a conta.' : 'Sem conexão.' }}</p>
                    <Link :href="route('superadmin.integrations.index', { tab: 'whatsapp' })" class="mt-4 inline-block text-sm text-accent-600 hover:underline">Credenciais em Integrações</Link>
                </UiCard>

                <UiCard title="Webhook">
                    <div class="mb-3 flex items-start gap-2 text-sm">
                        <component :is="webhookOk ? CircleCheck : CircleAlert" :size="18" filled class="mt-px shrink-0" :class="webhookOk ? 'text-success-600' : 'text-warning-600'" />
                        <p>{{ webhookOk ? `Último evento ${relativeTime(connection.webhook.last_event_at)}.` : 'Nenhum evento recebido ainda.' }}<span v-if="snap.subscribed === false" class="block text-xs text-warning-600">O app não está inscrito na conta WhatsApp Business.</span></p>
                    </div>
                    <div class="space-y-3">
                        <CopyField label="URL de retorno (callback)" :value="connection.webhook.url" />
                        <CopyField label="Token de verificação" :value="connection.webhook.verify_token" mono />
                    </div>
                    <button v-if="connection.webhook.fields.length" type="button" class="mt-3 inline-flex items-center gap-1 text-xs text-accent-600 hover:underline" :aria-expanded="showFields" @click="showFields = !showFields">
                        {{ showFields ? 'Ocultar os eventos' : `Ver os ${connection.webhook.fields.length} eventos do webhook` }}<ChevronDown :size="16" class="transition-transform" :class="{ 'rotate-180': showFields }" />
                    </button>
                    <p v-if="showFields" class="mt-1 text-xs break-words text-ink-700">{{ connection.webhook.fields.join(', ') }}.</p>
                    <UiButton class="mt-3 w-full" size="sm" :loading="subscribing" :disabled="!connection.configured" @click="subscribe"><Webhook :size="18" />{{ connection.app_ready ? 'Configurar automaticamente' : 'Inscrever o app na conta' }}</UiButton>
                    <p v-if="!connection.app_ready" class="mt-2 text-xs text-ink-700">Com o ID e o segredo do app em Integrações, o endereço e os eventos também são configurados na Meta por aqui.</p>
                </UiCard>
            </div>
        </div>

        <UiModal v-model:open="registerOpen" :title="`Registrar ${registering?.display_phone_number ?? ''}`" size="sm">
            <form id="wa-pin" class="space-y-3" @submit.prevent="register">
                <p class="text-sm text-ink-700">Registra o número na Cloud API. Informe o PIN de 6 dígitos da confirmação em duas etapas do número (se ainda não tiver, este será o novo PIN). Limite da Meta: 10 tentativas a cada 72 h.</p>
                <UiInput v-model="pinForm.pin" label="PIN" inputmode="numeric" maxlength="6" autocomplete="off" :error="pinForm.errors.pin" />
            </form>
            <template #footer>
                <UiButton variant="ghost" @click="registering = null">Cancelar</UiButton>
                <UiButton variant="primary" type="submit" form="wa-pin" :loading="pinForm.processing">Registrar</UiButton>
            </template>
        </UiModal>
    </div>
</template>
