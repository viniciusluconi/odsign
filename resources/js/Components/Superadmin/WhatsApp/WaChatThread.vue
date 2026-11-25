<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue';
import { Link } from '@inertiajs/vue3';
import { ArrowLeft, Ban, Bot, Building2, Check, CheckCheck, CircleAlert, CircleCheck, CircleHelp, Clock, FileText, Globe, Headset, IdCard, Mail, Maximize2, Minimize2, Pencil, SendHorizontal, ShieldCheck, Smartphone, Star, UserPlus, UserRound, Zap } from '@/icons';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiAvatar from '@/Components/ui/UiAvatar.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiModal from '@/Components/ui/UiModal.vue';
import UiTooltip from '@/Components/ui/UiTooltip.vue';
import { useFeature } from '@/composables/useFeature';
import { formatDate, formatDateTime, formatTime } from '@/lib/format';
import WaChatComposer from './WaChatComposer.vue';
import WaChatMedia from './WaChatMedia.vue';
import { CHANNEL_LABELS, modeBadge, waDay, waFormat, type WaChatItem, type WaChatThread, type WaMediaRules, type WaQuickReply } from './types';

/**
 * Conversa aberta no Chat: quem é (contato, cadastro, conta, identidade confirmada), quem atende (IA ou equipe, com os
 * botões Assumir e Devolver para a IA), as mensagens com os arquivos e a situação de entrega, e a resposta da equipe:
 * texto, emoji e arquivo só dentro da janela de 24 h da Meta; fora dela (e para começar a conversa), um modelo
 * aprovado. Arquivo arrastado para a conversa vai para a caixa de mensagem. Os dados e as ações ficam no WaChat.
 * Chat do app (painel Ajuda): sem janela, só texto; o cabeçalho mostra a tela de onde a pessoa escreveu e se ela está
 * com o painel aberto. Conversa ligada a um usuário (qualquer canal): o resumo da conta, com o "Acessar como", fica ao
 * lado (no WaChat, a partir do 2xl) ou no botão Resumo da conta do cabeçalho (emite `summary`).
 */
const props = defineProps<{ thread: WaChatThread; assistantActive: boolean; me: number; busy: string | null; error: string | null; loadingOlder: boolean; full: boolean; replies: WaQuickReply[]; media: WaMediaRules }>();
const emit = defineEmits<{
    back: [];
    send: [string];
    media: [{ file: File; caption: string }];
    template: [];
    replies: [];
    typing: [];
    contact: [string];
    take: [];
    release: [];
    older: [];
    fullscreen: [];
    summary: [];
}>();
const { has } = useFeature();

const c = computed(() => props.thread.conversation);
const isApp = computed(() => c.value.channel === 'app');
const isSite = computed(() => c.value.channel === 'site');
/** App e site: o chat da própria plataforma (só texto, a qualquer hora, sem modelos nem janela de 24 h). */
const isPanel = computed(() => isApp.value || isSite.value);
const site = computed(() => c.value.site);
/** Origem da conversa do site: página, referência e UTM. */
const siteOrigin = computed(() => {
    const s = site.value;
    if (!s) return [];
    const utm = s.utm ? [s.utm.source, s.utm.medium, s.utm.campaign].filter(Boolean).join(' / ') : '';
    return [s.page && `Começou em ${s.page}`, s.referrer && `veio de ${s.referrer}`, utm && `UTM ${utm}`].filter(Boolean) as string[];
});
const badge = computed(() => modeBadge(c.value, props.assistantActive, props.me));
// Sem nome, o título é o próprio número (ou "Sem número…" de quem só tem o BSUID), igual ao campo phone.
const hasName = computed(() => !c.value.title.startsWith('+') && c.value.title !== c.value.phone);
const firstName = computed(() => (hasName.value ? c.value.title.trim().split(/\s+/)[0] : null));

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
// Arquivo arrastado para a conversa: vai para a prévia da caixa de mensagem (só com a janela aberta).
const composer = ref<InstanceType<typeof WaChatComposer> | null>(null);
const dragging = ref(false);
function onDrop(e: DragEvent) {
    dragging.value = false;
    const file = e.dataTransfer?.files?.[0];
    if (file && c.value.window_open && !isPanel.value) composer.value?.attach(file);
}
const onDragOver = (e: DragEvent) => (dragging.value = c.value.window_open && !isPanel.value && !!e.dataTransfer?.types.includes('Files'));
function onDragLeave(e: DragEvent) {
    if (!(e.currentTarget as HTMLElement).contains(e.relatedTarget as Node | null)) dragging.value = false;
}

// Contato: nome completo salvo pela equipe (vale sobre o do cadastro e o do perfil do WhatsApp).
const editing = ref(false);
const contactName = ref('');
function editContact() {
    contactName.value = c.value.contact_name ?? (hasName.value ? c.value.title : (c.value.profile_name ?? ''));
    editing.value = true;
}
watch(
    () => props.busy,
    (now, before) => before === 'contact' && !now && (editing.value = false),
);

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
const statusColor = (it: WaChatItem) => (it.status === 'read' ? 'text-accent-600' : it.status === 'failed' ? 'text-danger-600' : it.status === 'skipped' ? 'text-warning-600' : 'text-ink-500');
// Sombra curta dos balões e selos do WhatsApp (1px para baixo), em nanquim.
const SHADOW = 'shadow-[0_1px_0.5px_rgba(14,19,47,0.13)]';

const windowText = computed(() => {
    if (isApp.value) return c.value.online ? 'Com o painel Ajuda aberto agora' : c.value.last_seen_at ? `Viu o painel pela última vez em ${formatDateTime(c.value.last_seen_at)}` : 'Chat do app';
    if (isSite.value) return c.value.online ? 'Com o chat do site aberto agora' : c.value.last_seen_at ? `Viu o chat do site pela última vez em ${formatDateTime(c.value.last_seen_at)}` : 'Chat do site';
    if (!c.value.has_inbound) return 'Esta pessoa ainda não escreveu: aqui fica o histórico do que foi enviado.';
    if (c.value.window_open) return `Janela de 24 h aberta até ${formatDateTime(c.value.window_ends_at)}`;
    return `Janela de 24 h fechada desde ${formatDateTime(c.value.window_ends_at)}`;
});
</script>

<template>
    <section class="relative flex min-h-0 flex-col" aria-label="Conversa" @dragover.prevent="onDragOver" @dragleave="onDragLeave" @drop.prevent="onDrop">
        <div v-if="dragging" class="pointer-events-none absolute inset-0 z-30 flex items-center justify-center border-2 border-dashed border-ultramar bg-white/80 text-base font-medium text-ink-900">Solte o arquivo para enviar</div>
        <header class="flex flex-wrap items-center gap-3 border-b border-ink-100 px-4 py-3">
            <UiButton icon size="sm" variant="ghost" class="lg:hidden" aria-label="Voltar para as conversas" @click="emit('back')"><ArrowLeft :size="20" /></UiButton>
            <UiAvatar :name="c.title" :src="c.avatar_url" :color-index="c.id" />
            <div class="min-w-[9rem] flex-1">
                <p class="flex items-center gap-1">
                    <span class="truncate font-medium" v-tooltip.truncated="c.title">{{ c.title }}</span>
                    <UiButton icon size="sm" variant="ghost" :aria-label="c.contact_name ? 'Editar contato' : 'Salvar contato'" v-tooltip="c.contact_name ? 'Editar contato' : 'Salvar contato'" @click="editContact">
                        <component :is="c.contact_name ? Pencil : UserPlus" :size="18" />
                    </UiButton>
                </p>
                <p class="truncate text-xs text-ink-700">
                    <template v-if="isPanel">{{ c.phone }} · {{ CHANNEL_LABELS[c.channel] }}</template>
                    <template v-else>{{ c.phone }}<template v-if="c.profile_name"> · ~{{ c.profile_name }}</template><template v-if="c.number"> · pelo número {{ c.number }}</template></template>
                </p>
            </div>
            <span v-if="c.rating" class="inline-flex items-center gap-0.5 text-sm text-ink-700" v-tooltip="'Nota do último atendimento'"><Star :size="16" class="shrink-0 text-warning-600" aria-hidden="true" />{{ c.rating }}</span>
            <UiBadge v-if="c.closed && c.has_inbound" tone="neutral">Atendimento encerrado</UiBadge>
            <UiBadge v-else :tone="badge.tone">{{ badge.label }}</UiBadge>
            <UiButton v-if="thread.summary" icon size="sm" variant="ghost" class="2xl:hidden" aria-label="Resumo da conta" v-tooltip="'Resumo da conta'" @click="emit('summary')"><IdCard :size="20" /></UiButton>
            <!-- Aguardando a equipe (com a equipe, sem ninguém): assumir ou devolver; com alguém, só devolver. -->
            <UiButton v-if="c.mode === 'ai' || !c.assignee" size="sm" variant="primary" :loading="busy === 'take'" @click="emit('take')"><Headset :size="18" />Assumir conversa</UiButton>
            <UiButton v-if="c.mode !== 'ai'" size="sm" :loading="busy === 'release'" @click="emit('release')"><Bot :size="18" />{{ assistantActive ? 'Devolver para a IA' : 'Devolver para o automático' }}</UiButton>
            <!-- Celular: com a conversa aberta a lista some, então a tela cheia também fica aqui. -->
            <UiButton icon size="sm" variant="ghost" class="lg:hidden" :aria-label="full ? 'Sair da tela cheia' : 'Tela cheia'" @click="emit('fullscreen')"><component :is="full ? Minimize2 : Maximize2" :size="20" /></UiButton>
        </header>

        <div class="flex flex-wrap gap-x-5 gap-y-1 border-b border-ink-100 px-4 py-2 text-xs text-ink-700">
            <span v-if="isApp && c.verified_user" class="inline-flex items-center gap-1 text-success-600"><ShieldCheck :size="16" class="shrink-0" />Logado no app: {{ c.verified_user.name }} · {{ c.verified_user.email }}</span>
            <span v-else-if="c.verified_user" class="inline-flex items-center gap-1 text-success-600"><ShieldCheck :size="16" class="shrink-0" />Identidade confirmada: {{ c.verified_user.name }} · {{ c.verified_user.email }}</span>
            <!-- Site: o nome e o WhatsApp do chat só valem depois do código; o cadastro do mesmo celular aparece como pista. -->
            <span v-else-if="isSite && c.user" class="inline-flex items-center gap-1">
                <UserRound :size="16" class="shrink-0" />WhatsApp do cadastro de
                <Link v-if="has('superadmin.users')" :href="route('superadmin.users.show', c.user.id)" class="text-accent-600 hover:underline">{{ c.user.name }}</Link>
                <template v-else>{{ c.user.name }}</template>
                (identidade não confirmada)
            </span>
            <span v-else-if="isSite && site?.contact_user" class="inline-flex items-center gap-1">
                <UserRound :size="16" class="shrink-0" />Contato do cadastro de
                <Link v-if="has('superadmin.users')" :href="route('superadmin.users.show', site.contact_user.id)" class="text-accent-600 hover:underline">{{ site.contact_user.name }}</Link>
                <template v-else>{{ site.contact_user.name }}</template>
                (não confirmado nesta conversa)
            </span>
            <span v-else-if="isSite && site?.phone" class="inline-flex items-center gap-1"><Smartphone :size="16" class="shrink-0" />Nome e WhatsApp informados no chat, não confirmados</span>
            <span v-else-if="isSite" class="inline-flex items-center gap-1"><Mail :size="16" class="shrink-0" />E-mail do formulário, não confirmado</span>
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
            <span v-if="isApp && c.screen" class="inline-flex items-center gap-1"><CircleHelp :size="16" class="shrink-0" />Tela: {{ c.screen }}</span>
            <template v-if="isSite && site">
                <span v-if="site.phone" class="inline-flex items-center gap-1"><Smartphone :size="16" class="shrink-0" />{{ site.phone }}</span>
                <span v-if="site.email" class="inline-flex items-center gap-1"><Mail :size="16" class="shrink-0" />{{ site.email }}</span>
                <span v-if="site.company" class="inline-flex items-center gap-1"><Building2 :size="16" class="shrink-0" />{{ site.company }}</span>
                <span v-if="site.offers === 'accepted'" class="inline-flex items-center gap-1 text-success-600"><CircleCheck :size="16" class="shrink-0" />Aceitou ofertas pelo WhatsApp</span>
                <span v-else-if="site.offers === 'declined'" class="inline-flex items-center gap-1"><Ban :size="16" class="shrink-0" />Não quer ofertas</span>
                <span v-if="site.reply_notice === 'none'" class="inline-flex items-center gap-1 text-warning-600" v-tooltip="'Aprove o modelo da ação Resposta da equipe no chat do site (Superadmin › WhatsApp › Mensagens).'"><CircleAlert :size="16" class="shrink-0" />Fora do chat, a pessoa não é avisada da resposta</span>
                <span v-else class="inline-flex items-center gap-1"><SendHorizontal :size="16" class="shrink-0" />Fora do chat, a resposta vai {{ site.reply_notice === 'whatsapp' ? 'pelo WhatsApp' : 'por e-mail' }}</span>
                <span v-if="siteOrigin.length" class="inline-flex min-w-0 items-center gap-1"><Globe :size="16" class="shrink-0" /><span class="truncate" v-tooltip.truncated="siteOrigin.join(' · ')">{{ siteOrigin.join(' · ') }}</span></span>
                <span v-if="site.conversations > 1">{{ site.conversations }} conversas {{ site.phone ? 'com este WhatsApp' : 'com este e-mail' }}</span>
            </template>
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
                    <span class="rounded-md bg-surface px-3 py-[5px] text-xs leading-4 text-ink-700" :class="SHADOW">{{ waDay(it.at) }}</span>
                </div>
                <p v-if="it.kind === 'event'" class="flex justify-center" :class="dayChanged(i) ? 'mt-1.5' : 'mt-3'">
                    <span class="max-w-xl rounded-md bg-surface px-3 py-[5px] text-center text-xs leading-4 text-ink-700" :class="SHADOW">{{ it.text }} · {{ time(it.at) }}</span>
                </p>
                <div v-else class="flex" :class="[it.kind === 'out' ? 'justify-end' : 'justify-start', dayChanged(i) ? 'mt-1.5' : starts(i) ? 'mt-3' : 'mt-1']">
                    <div
                        class="relative max-w-[85%] rounded-md pt-1.5 pr-[7px] pb-2 pl-[9px] text-sm leading-[19px] md:max-w-[65%]"
                        :class="[SHADOW, it.kind === 'out' ? 'bg-chat-outgoing' : 'bg-surface', starts(i) ? (it.kind === 'out' ? 'rounded-tr-none' : 'rounded-tl-none') : '']"
                    >
                        <svg
                            v-if="starts(i)"
                            viewBox="0 0 8 13"
                            class="absolute top-0 h-[13px] w-2 drop-shadow-[0_1px_0.5px_rgba(14,19,47,0.13)]"
                            :class="it.kind === 'out' ? '-right-2 -scale-x-100 text-chat-outgoing' : '-left-2 text-surface'"
                            aria-hidden="true"
                        >
                            <path fill="currentColor" d="M8 0H1.6C.4 0-.1 1.5.7 2.5L8 11.6V0Z" />
                        </svg>
                        <p v-if="it.kind === 'out' && starts(i)" class="flex items-center gap-1 text-[13px] leading-[22px] font-medium" :class="it.source === 'ai' ? 'text-accent-600' : 'text-ink-700'">
                            <component :is="SOURCE_ICON[it.source ?? 'template']" :size="16" class="shrink-0" aria-hidden="true" />{{ it.label }}<template v-if="it.account"> · {{ it.account }}</template
                            ><template v-if="it.source === 'team' && it.template"> · modelo {{ it.template }}</template>
                        </p>
                        <!-- O rótulo do botão só quando difere do texto (no app, Falar com a equipe já é o próprio texto). -->
                        <p v-else-if="(it.intent && it.intent !== it.text) || (!it.intent && it.type_label && !it.media)" class="text-[13px] leading-[22px] font-medium text-ink-700">{{ it.intent ?? it.type_label }}</p>
                        <p v-if="it.kind === 'in' && (it.screen || it.page)" class="text-[11px] leading-4 text-ink-500">{{ it.screen ?? it.page }}</p>
                        <WaChatMedia v-if="it.media" :media="it.media" />
                        <!-- A hora fica na última linha do texto quando cabe; senão, desce para uma linha própria, à direita. -->
                        <div class="flow-root break-words text-ink-900">
                            <span v-if="it.text" v-html="waFormat(it.text, true)" />
                            <span v-else-if="it.kind === 'out' && !it.media" class="text-ink-500 italic">{{ it.template ? `Modelo ${it.template} (texto anterior ao Chat)` : 'Sem texto' }}</span>
                            <span v-else-if="it.type_label && !it.media" class="text-ink-500 italic">{{ it.type_label }} sem visualização no Chat.</span>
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
            <!-- Caixa de mensagem do WhatsApp: pílula branca sobre o fundo da conversa, com anexos, emojis e o enviar dentro. -->
            <WaChatComposer
                v-if="c.window_open"
                ref="composer"
                :conversation-id="c.id"
                :busy="busy"
                :error="error"
                :replies="replies"
                :media="media"
                :first-name="firstName"
                :text-only="isPanel"
                @send="(t) => emit('send', t)"
                @media="(m) => emit('media', m)"
                @template="emit('template')"
                @replies="emit('replies')"
                @typing="emit('typing')"
            />
            <div v-else class="flex flex-wrap items-center gap-3 rounded-lg bg-surface px-4 py-3 shadow-sm">
                <Clock :size="20" class="shrink-0 text-ink-500" aria-hidden="true" />
                <p class="min-w-[12rem] flex-1 text-sm text-ink-700">
                    <strong class="font-medium text-ink-900">{{ c.has_inbound ? 'Janela de 24 h fechada.' : 'Conversa ainda não aberta.' }}</strong>
                    Fora da janela, a Meta só aceita modelo aprovado; quando a pessoa responder, a conversa abre por 24 h.
                </p>
                <UiButton variant="primary" size="sm" @click="emit('template')"><SendHorizontal :size="18" />Enviar modelo</UiButton>
            </div>
        </footer>

        <UiModal v-model:open="editing" :title="c.contact_name ? 'Editar contato' : 'Salvar contato'" size="sm">
            <form id="wa-contact" @submit.prevent="emit('contact', contactName)">
                <UiInput id="wa-contact-name" v-model="contactName" label="Nome completo" maxlength="120" autocomplete="off" help="Aparece no lugar do nome do cadastro e do perfil do WhatsApp. Vazio volta para o nome do cadastro." />
                <p class="ods-help mt-3">{{ c.phone }}</p>
            </form>
            <template #footer>
                <UiButton variant="ghost" @click="editing = false">Cancelar</UiButton>
                <UiButton type="submit" form="wa-contact" variant="primary" :loading="busy === 'contact'">Salvar</UiButton>
            </template>
        </UiModal>
    </section>
</template>
