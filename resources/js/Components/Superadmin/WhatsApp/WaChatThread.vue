<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue';
import { Link } from '@inertiajs/vue3';
import { ArrowLeft, Ban, Bot, Building2, Check, CheckCheck, CircleAlert, Clock, FileText, Headset, IdCard, Maximize2, Minimize2, PanelRightClose, PanelRightOpen, Pencil, SendHorizontal, UserPlus, UserRound, Zap } from '@/icons';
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
import { modeBadge, waDay, waFormat, type WaChatItem, type WaChatThread, type WaMediaRules, type WaQuickReply } from './types';

/**
 * Conversa aberta no Chat: quem é (contato, cadastro, conta, identidade confirmada), quem atende (as respostas
 * automáticas ou a equipe, com os botões Assumir e Devolver para o automático), as mensagens com os arquivos e a situação
 * de entrega, e a resposta da equipe: texto, emoji e arquivo só dentro da janela de 24 h da Meta; fora dela (e para
 * começar a conversa), um modelo aprovado. Arquivo arrastado para a conversa vai para a caixa de mensagem. Os dados e as
 * ações ficam no WaChat. Conversa ligada a um usuário: o resumo da conta, com o "Acessar como", fica ao
 * lado (no WaChat, a partir do 2xl, recolhido e aberto de novo pelo botão do cabeçalho, que emite `summaryToggle`) ou,
 * abaixo do 2xl, na gaveta do botão Resumo da conta do cabeçalho (emite `summary`).
 */
const props = defineProps<{ thread: WaChatThread; me: number; busy: string | null; error: string | null; loadingOlder: boolean; full: boolean; replies: WaQuickReply[]; media: WaMediaRules; summaryShown: boolean }>();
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
    summaryToggle: [];
}>();
const { has } = useFeature();

const c = computed(() => props.thread.conversation);
const badge = computed(() => modeBadge(c.value, props.me));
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
    if (file && c.value.window_open) composer.value?.attach(file);
}
const onDragOver = (e: DragEvent) => (dragging.value = c.value.window_open && !!e.dataTransfer?.types.includes('Files'));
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
const statusColor = (it: WaChatItem) => (it.status === 'read' ? 'text-accent-600' : it.status === 'failed' ? 'text-danger-600' : it.status === 'skipped' ? 'text-warning-600' : 'text-on-surface-variant');

const windowText = computed(() => {
    if (!c.value.has_inbound) return 'Esta pessoa ainda não escreveu: aqui fica o histórico do que foi enviado.';
    if (c.value.window_open) return `Janela de 24 h aberta até ${formatDateTime(c.value.window_ends_at)}`;
    return `Janela de 24 h fechada desde ${formatDateTime(c.value.window_ends_at)}`;
});
</script>

<template>
    <section class="relative flex min-h-0 flex-col" aria-label="Conversa" @dragover.prevent="onDragOver" @dragleave="onDragLeave" @drop.prevent="onDrop">
        <div v-if="dragging" class="pointer-events-none absolute inset-0 z-30 flex items-center justify-center border-2 border-dashed border-primary bg-surface/80 text-base font-medium text-on-surface">Solte o arquivo para enviar</div>
        <header class="flex flex-wrap items-center gap-3 border-b border-outline-variant px-4 py-3">
            <UiButton icon size="sm" variant="ghost" class="lg:hidden" aria-label="Voltar para as conversas" @click="emit('back')"><ArrowLeft :size="20" /></UiButton>
            <UiAvatar :name="c.title" :src="c.avatar_url" :color-index="c.id" />
            <div class="min-w-[9rem] flex-1">
                <p class="flex items-center gap-1">
                    <span class="truncate font-medium" v-tooltip.truncated="c.title">{{ c.title }}</span>
                    <UiButton icon size="sm" variant="ghost" :aria-label="c.contact_name ? 'Editar contato' : 'Salvar contato'" v-tooltip="c.contact_name ? 'Editar contato' : 'Salvar contato'" @click="editContact">
                        <component :is="c.contact_name ? Pencil : UserPlus" :size="18" />
                    </UiButton>
                </p>
                <p class="truncate text-xs text-on-surface-variant">
                    {{ c.phone }}<template v-if="c.profile_name"> · ~{{ c.profile_name }}</template><template v-if="c.number"> · pelo número {{ c.number }}</template>
                </p>
            </div>
            <UiBadge :tone="badge.tone">{{ badge.label }}</UiBadge>
            <UiButton v-if="thread.summary" icon size="sm" variant="ghost" class="2xl:hidden" aria-label="Resumo da conta" v-tooltip="'Resumo da conta'" @click="emit('summary')"><IdCard :size="20" /></UiButton>
            <!-- 2xl: o resumo fica numa coluna ao lado; o botão a recolhe e a abre de novo (a escolha fica neste navegador). -->
            <span v-if="thread.summary" class="hidden 2xl:contents">
                <UiButton
                    icon
                    size="sm"
                    variant="ghost"
                    :aria-label="summaryShown ? 'Recolher o resumo da conta' : 'Mostrar o resumo da conta'"
                    :aria-pressed="summaryShown"
                    v-tooltip="summaryShown ? 'Recolher o resumo da conta' : 'Mostrar o resumo da conta'"
                    @click="emit('summaryToggle')"
                ><component :is="summaryShown ? PanelRightClose : PanelRightOpen" :size="20" /></UiButton>
            </span>
            <!-- Aguardando a equipe (com a equipe, sem ninguém): assumir ou devolver; com alguém, só devolver. -->
            <UiButton v-if="c.mode === 'ai' || !c.assignee" size="sm" variant="primary" :loading="busy === 'take'" @click="emit('take')"><Headset :size="18" />Assumir conversa</UiButton>
            <UiButton v-if="c.mode !== 'ai'" size="sm" :loading="busy === 'release'" @click="emit('release')"><Zap :size="18" />Devolver para o automático</UiButton>
            <!-- Celular: com a conversa aberta a lista some, então a tela cheia também fica aqui. -->
            <UiButton icon size="sm" variant="ghost" class="lg:hidden" :aria-label="full ? 'Sair da tela cheia' : 'Tela cheia'" @click="emit('fullscreen')"><component :is="full ? Minimize2 : Maximize2" :size="20" /></UiButton>
        </header>

        <div class="flex flex-wrap gap-x-5 gap-y-1 border-b border-outline-variant px-4 py-2 text-xs text-on-surface-variant">
            <span v-if="c.user" class="inline-flex items-center gap-1">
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

        <!--
            Conversa no Material 3: fundo surface, balões de cantos de 16 px (recebidas em surface-container-high; enviadas
            em primary-container), hora e confirmação de leitura dentro do balão e as datas e os eventos em pílulas
            surface-container-high no centro.
        -->
        <div ref="scroller" class="min-h-0 flex-1 overflow-y-auto bg-surface px-4 pt-1 pb-3 sm:px-6" aria-live="polite">
            <div v-if="thread.has_more" class="pt-2 text-center">
                <UiButton size="sm" variant="ghost" :loading="loadingOlder" @click="emit('older')">Mensagens anteriores</UiButton>
            </div>
            <p v-if="!thread.items.length" class="py-10 text-center text-sm text-on-surface-variant">Nenhuma mensagem nesta conversa.</p>
            <template v-for="(it, i) in thread.items" :key="it.key">
                <div v-if="dayChanged(i)" class="flex justify-center pt-3 pb-1">
                    <span class="rounded-full bg-surface-container-high px-3 py-1 text-xs leading-4 font-medium text-on-surface-variant">{{ waDay(it.at) }}</span>
                </div>
                <p v-if="it.kind === 'event'" class="flex justify-center" :class="dayChanged(i) ? 'mt-1.5' : 'mt-3'">
                    <span class="max-w-xl rounded-full bg-surface-container-high px-3 py-1 text-center text-xs leading-4 text-on-surface-variant">{{ it.text }} · {{ time(it.at) }}</span>
                </p>
                <div v-else class="flex" :class="[it.kind === 'out' ? 'justify-end' : 'justify-start', dayChanged(i) ? 'mt-1.5' : starts(i) ? 'mt-3' : 'mt-1']">
                    <div
                        class="relative max-w-[85%] rounded-2xl px-3.5 pt-2.5 pb-2 text-sm leading-relaxed md:max-w-[65%]"
                        :class="it.kind === 'out' ? 'bg-primary-container' : 'bg-surface-container-high'"
                    >
                        <p v-if="it.kind === 'out' && starts(i)" class="flex items-center gap-1 text-xs font-medium" :class="it.source === 'ai' ? 'text-accent-600' : 'text-on-surface-variant'">
                            <component :is="SOURCE_ICON[it.source ?? 'template']" :size="16" class="shrink-0" aria-hidden="true" />{{ it.label }}<template v-if="it.account"> · {{ it.account }}</template
                            ><template v-if="it.source === 'team' && it.template"> · modelo {{ it.template }}</template>
                        </p>
                        <!-- O rótulo do botão só quando difere do texto. -->
                        <p v-else-if="(it.intent && it.intent !== it.text) || (!it.intent && it.type_label && !it.media)" class="text-xs font-medium text-on-surface-variant">{{ it.intent ?? it.type_label }}</p>
                        <WaChatMedia v-if="it.media" :media="it.media" />
                        <!-- A hora fica na última linha do texto quando cabe; senão, desce para uma linha própria, à direita. -->
                        <div class="flow-root break-words text-on-surface">
                            <span v-if="it.text" v-html="waFormat(it.text, true)" />
                            <span v-else-if="it.kind === 'out' && !it.media" class="text-on-surface-variant italic">{{ it.template ? `Modelo ${it.template} (texto anterior ao Chat)` : 'Sem texto' }}</span>
                            <span v-else-if="it.type_label && !it.media" class="text-on-surface-variant italic">{{ it.type_label }} sem visualização no Chat.</span>
                            <span class="float-right mt-2 -mb-1 ml-2.5 flex h-4 items-center gap-1 text-xs whitespace-nowrap text-on-surface-variant">
                                <template v-if="it.counts_quota">conta na cota ·</template>
                                {{ time(it.at) }}
                                <UiTooltip v-if="it.kind === 'out'" :text="it.error ? `${it.status_label}: ${it.error}` : it.status_label">
                                    <component :is="statusIcon(it)" :size="16" class="shrink-0" :class="statusColor(it)" :aria-label="it.status_label" />
                                </UiTooltip>
                            </span>
                        </div>
                        <p v-if="it.error && (it.status === 'failed' || it.status === 'skipped')" class="mt-1 text-xs text-danger-600">{{ it.status_label }}: {{ it.error }}</p>
                        <!-- Botões do modelo: linhas no pé do balão, separadas por um fio, como no WhatsApp. -->
                        <div v-if="it.buttons?.length" class="-mx-3.5 -mb-2 mt-2 divide-y divide-outline-variant border-t border-outline-variant">
                            <span v-for="b in it.buttons" :key="b" class="block px-3 py-2 text-center text-sm font-medium text-accent-600">{{ b }}</span>
                        </div>
                    </div>
                </div>
            </template>
        </div>

        <footer class="bg-surface px-3 pt-1 pb-3 sm:px-4">
            <!-- Caixa de mensagem preenchida, com anexos, emojis e o enviar dentro. -->
            <WaChatComposer
                v-if="c.window_open"
                ref="composer"
                :conversation-id="c.id"
                :busy="busy"
                :error="error"
                :replies="replies"
                :media="media"
                :first-name="firstName"
                @send="(t) => emit('send', t)"
                @media="(m) => emit('media', m)"
                @template="emit('template')"
                @replies="emit('replies')"
                @typing="emit('typing')"
            />
            <div v-else class="flex flex-wrap items-center gap-3 rounded-lg bg-surface-container-high px-4 py-3">
                <Clock :size="20" class="shrink-0 text-on-surface-variant" aria-hidden="true" />
                <p class="min-w-[12rem] flex-1 text-sm text-on-surface-variant">
                    <strong class="font-medium text-on-surface">{{ c.has_inbound ? 'Janela de 24 h fechada.' : 'Conversa ainda não aberta.' }}</strong>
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
