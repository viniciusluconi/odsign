<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue';
import { Link } from '@inertiajs/vue3';
import { ArrowLeft, Ban, Bot, Building2, Check, CheckCheck, CircleAlert, Clock, FileText, Headset, Maximize2, Minimize2, SendHorizontal, ShieldCheck, Star, UserRound, Zap } from '@/icons';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiAvatar from '@/Components/ui/UiAvatar.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiSpinner from '@/Components/ui/UiSpinner.vue';
import UiTextarea from '@/Components/ui/UiTextarea.vue';
import UiTooltip from '@/Components/ui/UiTooltip.vue';
import { useFeature } from '@/composables/useFeature';
import { formatDate, formatTime } from '@/lib/format';
import { modeBadge, waDay, waFormat, type WaChatItem, type WaChatThread } from './types';

/**
 * Conversa aberta no Chat: quem é (cadastro, conta, identidade confirmada), quem atende (IA ou equipe, com os botões
 * Assumir e Devolver para a IA), as mensagens com a situação de entrega e a resposta da equipe (só dentro da janela de
 * 24 h da Meta). Os dados e as ações ficam no WaChat.
 */
const props = defineProps<{ thread: WaChatThread; assistantActive: boolean; me: number; busy: string | null; error: string | null; loadingOlder: boolean; full: boolean }>();
const emit = defineEmits<{ back: []; send: [string]; take: []; release: []; older: []; fullscreen: [] }>();
const { has } = useFeature();

const c = computed(() => props.thread.conversation);
const badge = computed(() => modeBadge(c.value, props.assistantActive, props.me));
const text = ref('');

// Rola para o fim quando chega mensagem nova (se já estava perto do fim) e ao abrir outra conversa.
const scroller = ref<HTMLElement | null>(null);
const lastKey = computed(() => props.thread.items.at(-1)?.key);
watch(
    () => [c.value.id, lastKey.value] as const,
    async (now, before) => {
        const el = scroller.value;
        const near = !el || el.scrollHeight - el.scrollTop - el.clientHeight < 160;
        await nextTick();
        if (scroller.value && (now[0] !== before?.[0] || near)) scroller.value.scrollTop = scroller.value.scrollHeight;
    },
    { immediate: true },
);
// Mensagens anteriores entram no topo sem mudar o que está na tela.
let anchor = 0;
watch(
    () => props.loadingOlder,
    async (loading) => {
        if (loading) anchor = scroller.value ? scroller.value.scrollHeight - scroller.value.scrollTop : 0;
        else {
            await nextTick();
            if (scroller.value && anchor) scroller.value.scrollTop = scroller.value.scrollHeight - anchor;
        }
    },
);
watch(
    () => c.value.id,
    () => (text.value = ''),
);
// Enviado: limpa a caixa e volta o cursor para ela (com erro, o texto fica para corrigir).
const composer = ref<InstanceType<typeof UiTextarea> | null>(null);
watch(
    () => props.busy,
    async (now, before) => {
        if (before !== 'send' || now || props.error) return;
        text.value = '';
        await nextTick();
        composer.value?.focus();
    },
);

function submit() {
    if (text.value.trim() && !props.busy) emit('send', text.value);
}

const day = (iso: string | null) => (iso ? formatDate(iso, false) : '');
const dayChanged = (i: number) => i === 0 || day(props.thread.items[i - 1].at) !== day(props.thread.items[i].at);
const time = (iso: string | null) => (iso ? formatTime(iso) : '');

/**
 * Começo de uma sequência do mesmo lado (nas enviadas, também do mesmo remetente): como no WhatsApp, só esse balão leva
 * o "rabinho", o nome de quem enviou e o espaço maior em relação à mensagem anterior.
 */
function starts(i: number): boolean {
    const it = props.thread.items[i];
    const prev = props.thread.items[i - 1];
    if (!prev || prev.kind !== it.kind || dayChanged(i)) return true;
    return it.kind === 'out' && (prev.label !== it.label || prev.account !== it.account);
}

const SOURCE_ICON = { ai: Bot, team: Headset, auto: Zap, template: FileText } as const;
function statusIcon(it: WaChatItem) {
    return ({ queued: Clock, accepted: Check, sent: Check, delivered: CheckCheck, read: CheckCheck, failed: CircleAlert, skipped: Ban } as const)[it.status ?? ''] ?? Clock;
}
const statusColor = (it: WaChatItem) => (it.status === 'read' ? 'text-ultramar' : it.status === 'failed' ? 'text-danger-600' : it.status === 'skipped' ? 'text-warning-600' : 'text-ink-500');
// Sombra curta dos balões e selos do WhatsApp (1px para baixo), em nanquim.
const SHADOW = 'shadow-[0_1px_0.5px_rgba(14,19,47,0.13)]';

const windowText = computed(() => {
    if (!c.value.has_inbound) return 'Esta pessoa ainda não escreveu: aqui fica o histórico do que foi enviado.';
    if (c.value.window_open) return `Janela de 24 h aberta até ${formatDate(c.value.window_ends_at)}`;
    return `Janela de 24 h fechada desde ${formatDate(c.value.window_ends_at)}`;
});
</script>

<template>
    <section class="flex min-h-0 flex-col" aria-label="Conversa">
        <header class="flex flex-wrap items-center gap-3 border-b border-ink-100 px-4 py-3">
            <UiButton icon size="sm" variant="ghost" class="lg:hidden" aria-label="Voltar para as conversas" @click="emit('back')"><ArrowLeft :size="20" /></UiButton>
            <UiAvatar :name="c.title" :src="c.avatar_url" :color-index="c.id" />
            <div class="min-w-[9rem] flex-1">
                <p class="truncate font-medium" v-tooltip.truncated="c.title">{{ c.title }}</p>
                <p class="truncate text-xs text-ink-700">{{ c.phone }}<template v-if="c.number"> · pelo número {{ c.number }}</template></p>
            </div>
            <span v-if="c.rating" class="inline-flex items-center gap-0.5 text-sm text-ink-700" v-tooltip="'Nota do último atendimento'"><Star :size="16" filled class="shrink-0 text-warning-600" aria-hidden="true" />{{ c.rating }}</span>
            <UiBadge v-if="c.closed && c.has_inbound" tone="neutral">Atendimento encerrado</UiBadge>
            <UiBadge v-else :tone="badge.tone">{{ badge.label }}</UiBadge>
            <UiButton v-if="c.mode === 'ai'" size="sm" variant="primary" :loading="busy === 'take'" @click="emit('take')"><Headset :size="18" />Assumir conversa</UiButton>
            <UiButton v-else size="sm" :loading="busy === 'release'" @click="emit('release')"><Bot :size="18" />{{ assistantActive ? 'Devolver para a IA' : 'Devolver para o automático' }}</UiButton>
            <!-- Celular: com a conversa aberta a lista some, então a tela cheia também fica aqui. -->
            <UiButton icon size="sm" variant="ghost" class="lg:hidden" :aria-label="full ? 'Sair da tela cheia' : 'Tela cheia'" @click="emit('fullscreen')"><component :is="full ? Minimize2 : Maximize2" :size="20" /></UiButton>
        </header>

        <div class="flex flex-wrap gap-x-5 gap-y-1 border-b border-ink-100 px-4 py-2 text-xs text-ink-700">
            <span v-if="c.verified_user" class="inline-flex items-center gap-1 text-success-600"><ShieldCheck :size="16" filled class="shrink-0" />Identidade confirmada: {{ c.verified_user.name }} · {{ c.verified_user.email }}</span>
            <span v-else-if="c.user" class="inline-flex items-center gap-1">
                <UserRound :size="16" class="shrink-0" />Celular do cadastro de
                <Link v-if="has('superadmin.users')" :href="route('superadmin.users.show', c.user.id)" class="text-accent-600 hover:underline">{{ c.user.name }}</Link>
                <template v-else>{{ c.user.name }}</template>
                (identidade não confirmada)
            </span>
            <span v-if="c.account_info" class="inline-flex items-center gap-1">
                <Building2 :size="16" class="shrink-0" />
                <Link v-if="has('superadmin.accounts')" :href="route('superadmin.accounts.show', c.account_info.id)" class="text-accent-600 hover:underline">{{ c.account_info.name }}</Link>
                <template v-else>{{ c.account_info.name }}</template>
                <template v-if="c.account_info.plan"> · {{ c.account_info.plan }}</template>
                <template v-if="c.account_info.status !== 'active'"> · suspensa</template>
            </span>
            <span class="inline-flex items-center gap-1"><Clock :size="16" class="shrink-0" />{{ windowText }}</span>
        </div>

        <UiAlert v-if="c.handoff_reason && c.mode === 'human' && !c.assignee" tone="warning" title="Aguardando a equipe" class="mx-4 mt-3">{{ c.handoff_reason }}</UiAlert>

        <!--
            Conversa no formato do WhatsApp para computador: fundo liso (sem os desenhos), balões com o "rabinho" no primeiro
            da sequência, hora e confirmação de leitura dentro do balão e selos de data no centro.
        -->
        <div ref="scroller" class="min-h-0 flex-1 overflow-y-auto bg-chat-wallpaper px-4 pt-1 pb-3 sm:px-6" aria-live="polite">
            <div v-if="thread.has_more" class="pt-2 text-center">
                <UiButton size="sm" variant="ghost" :loading="loadingOlder" @click="emit('older')">Mensagens anteriores</UiButton>
            </div>
            <p v-if="!thread.items.length" class="py-10 text-center text-sm text-ink-700">Nenhuma mensagem nesta conversa.</p>
            <template v-for="(it, i) in thread.items" :key="it.key">
                <div v-if="dayChanged(i)" class="flex justify-center pt-3 pb-1">
                    <span class="rounded-md bg-white px-3 py-[5px] text-xs leading-4 text-ink-700" :class="SHADOW">{{ waDay(it.at) }}</span>
                </div>
                <p v-if="it.kind === 'event'" class="flex justify-center" :class="dayChanged(i) ? 'mt-1.5' : 'mt-3'">
                    <span class="max-w-xl rounded-md bg-white px-3 py-[5px] text-center text-xs leading-4 text-ink-700" :class="SHADOW">{{ it.text }} · {{ time(it.at) }}</span>
                </p>
                <div v-else class="flex" :class="[it.kind === 'out' ? 'justify-end' : 'justify-start', dayChanged(i) ? 'mt-1.5' : starts(i) ? 'mt-3' : 'mt-1']">
                    <div
                        class="relative max-w-[85%] rounded-md pt-1.5 pr-[7px] pb-2 pl-[9px] text-sm leading-[19px] md:max-w-[65%]"
                        :class="[SHADOW, it.kind === 'out' ? 'bg-chat-outgoing' : 'bg-white', starts(i) ? (it.kind === 'out' ? 'rounded-tr-none' : 'rounded-tl-none') : '']"
                    >
                        <svg
                            v-if="starts(i)"
                            viewBox="0 0 8 13"
                            class="absolute top-0 h-[13px] w-2 drop-shadow-[0_1px_0.5px_rgba(14,19,47,0.13)]"
                            :class="it.kind === 'out' ? '-right-2 -scale-x-100 text-chat-outgoing' : '-left-2 text-white'"
                            aria-hidden="true"
                        >
                            <path fill="currentColor" d="M8 0H1.6C.4 0-.1 1.5.7 2.5L8 11.6V0Z" />
                        </svg>
                        <p v-if="it.kind === 'out' && starts(i)" class="flex items-center gap-1 text-[13px] leading-[22px] font-medium" :class="it.source === 'ai' ? 'text-accent-600' : 'text-ink-700'">
                            <component :is="SOURCE_ICON[it.source ?? 'template']" :size="16" class="shrink-0" aria-hidden="true" />{{ it.label }}<template v-if="it.account"> · {{ it.account }}</template>
                        </p>
                        <p v-else-if="it.type_label || it.intent" class="text-[13px] leading-[22px] font-medium text-ink-700">{{ it.type_label ?? it.intent }}</p>
                        <!-- A hora fica na última linha do texto quando cabe; senão, desce para uma linha própria, à direita. -->
                        <div class="flow-root break-words text-ink-900">
                            <span v-if="it.text" v-html="waFormat(it.text, true)" />
                            <span v-else-if="it.kind === 'out'" class="text-ink-500 italic">{{ it.template ? `Modelo ${it.template} (texto anterior ao Chat)` : 'Sem texto' }}</span>
                            <span v-else-if="it.type_label" class="text-ink-500 italic">O arquivo fica na Meta: peça para a pessoa descrever em texto, se precisar.</span>
                            <span class="float-right mt-2 -mb-1 ml-2.5 flex h-[15px] items-center gap-[3px] text-[11px] leading-[15px] whitespace-nowrap text-ink-700">
                                <template v-if="it.counts_quota">conta na cota ·</template>
                                {{ time(it.at) }}
                                <UiTooltip v-if="it.kind === 'out'" :text="it.error ? `${it.status_label}: ${it.error}` : it.status_label">
                                    <component :is="statusIcon(it)" :size="16" class="shrink-0" :class="statusColor(it)" :aria-label="it.status_label" />
                                </UiTooltip>
                            </span>
                        </div>
                        <p v-if="it.error && (it.status === 'failed' || it.status === 'skipped')" class="mt-1 text-xs text-danger-600">{{ it.status_label }}: {{ it.error }}</p>
                        <!-- Botões do modelo: linhas no pé do balão, separadas por um fio, como no WhatsApp. -->
                        <div v-if="it.buttons?.length" class="-mr-[7px] -mb-2 -ml-[9px] mt-1.5 divide-y divide-nanquim/10 border-t border-nanquim/10">
                            <span v-for="b in it.buttons" :key="b" class="block px-3 py-2 text-center text-sm font-medium text-accent-600">{{ b }}</span>
                        </div>
                    </div>
                </div>
            </template>
        </div>

        <footer class="bg-chat-wallpaper px-3 pt-1 pb-3 sm:px-4">
            <!-- Caixa de mensagem do WhatsApp: pílula branca sobre o fundo da conversa, com o enviar dentro; cresce até 6 linhas. -->
            <form v-if="c.window_open" @submit.prevent="submit">
                <UiTextarea ref="composer" v-model="text" pill :rows="1" auto-grow :max-rows="6" maxlength="4096" :error="error" placeholder="Digite uma mensagem" aria-label="Resposta" @keydown.enter.exact.prevent="submit">
                    <template #append>
                        <button
                            type="submit"
                            class="flex h-9 w-9 items-center justify-center rounded-full transition-colors duration-100"
                            :class="text.trim() ? 'bg-selo text-white hover:bg-selo/90' : 'text-ink-500'"
                            :disabled="!text.trim() || busy === 'send'"
                            aria-label="Enviar"
                        >
                            <UiSpinner v-if="busy === 'send'" size="sm" />
                            <SendHorizontal v-else :size="20" />
                        </button>
                    </template>
                </UiTextarea>
            </form>
            <UiAlert v-else tone="info" :title="c.has_inbound ? 'Janela de 24 h fechada' : 'Sem conversa aberta'">
                A Meta só aceita mensagem livre até 24 h depois da última mensagem da pessoa. {{ c.has_inbound ? 'Quando ela escrever de novo, você responde por aqui.' : 'Quando ela escrever para a plataforma, a conversa abre aqui.' }}
            </UiAlert>
        </footer>
    </section>
</template>
