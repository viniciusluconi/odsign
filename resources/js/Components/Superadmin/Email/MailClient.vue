<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { ArrowLeft, Ban, ChevronLeft, ChevronRight, Flag, Forward, Inbox, Mail, MailOpen, Paperclip, Pencil, PenLine, RefreshCw, Reply, ReplyAll, Send, Trash2 } from '@/icons';
import UiAvatar from '@/Components/ui/UiAvatar.vue';
import UiBadge from '@/Components/ui/UiBadge.vue';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCheckbox from '@/Components/ui/UiCheckbox.vue';
import UiEmptyState from '@/Components/ui/UiEmptyState.vue';
import UiSpinner from '@/Components/ui/UiSpinner.vue';
import { bytes, formatDateTime } from '@/lib/format';
import { http, HttpError } from '@/lib/http';
import { toast } from '@/lib/toast';
import { addrList, KIND, listDate, who, type ComposeSeed, type MailAction, type MailMessage, type MailPage } from './types';

/**
 * A caixa no desenho do Gmail (04/12/2026): Escrever e as pastas em pílula à esquerda, no canvas; a lista num cartão,
 * uma linha por mensagem (sinal, remetente, assunto e data; a não lida em negrito sobre a superfície e a lida no tom de
 * baixo), com a seleção de várias, as ações em lote na barra de cima, a paginação "1–25 de N" à direita e as ações
 * rápidas no lugar da data ao passar o mouse. Abrir troca a lista pela leitura no mesmo cartão (voltar, spam, excluir,
 * não lida, sinal), com responder, responder a todos e encaminhar. Abrir marca como lida. O HTML fica num iframe sem
 * scripts.
 */
const emit = defineEmits<{ compose: [seed: ComposeSeed] }>();
defineExpose({ reload: () => load() });
const FOLDER_ICON: Record<string, unknown> = { INBOX: Inbox, 'INBOX.Sent': Send, 'INBOX.Junk': Ban, 'INBOX.Trash': Trash2, 'INBOX.Drafts': PenLine };
const folder = ref('INBOX');
const page = ref(1);
const data = ref<MailPage | null>(null);
const loading = ref(false);
const selected = ref<number[]>([]);
const openUid = ref<number | null>(null);
const message = ref<MailMessage | null>(null);
const reading = ref(false);
const frame = ref<HTMLIFrameElement | null>(null);
const frameHeight = ref(480);

async function load() {
    loading.value = true;
    try {
        data.value = await http<MailPage>(route('superadmin.email.mailbox', { folder: folder.value, page: page.value, perPage: 25 }));
    } catch (e) {
        toast(e instanceof HttpError ? e.message : 'Não foi possível ler a caixa.', 'error');
    } finally {
        loading.value = false;
    }
}
async function open(uid: number) {
    openUid.value = uid;
    message.value = null;
    reading.value = true;
    try {
        message.value = await http<MailMessage>(route('superadmin.email.message', { uid, folder: folder.value }));
        const row = data.value?.data.find((r) => r.uid === uid);
        if (row?.unseen) {
            row.unseen = false;
            const f = data.value?.folders.find((x) => x.path === folder.value);
            if (f && f.unread > 0) f.unread--;
        }
    } catch (e) {
        toast(e instanceof HttpError ? e.message : 'Não foi possível abrir a mensagem.', 'error');
        openUid.value = null;
    } finally {
        reading.value = false;
    }
}
function pick(path: string) {
    folder.value = path;
    page.value = 1;
    openUid.value = null;
}
watch([folder, page], () => {
    selected.value = [];
    load();
});
let timer: ReturnType<typeof setInterval> | undefined;
onMounted(() => {
    load();
    timer = setInterval(() => !document.hidden && load(), 60000);
});
onBeforeUnmount(() => clearInterval(timer));

const rows = computed(() => data.value?.data ?? []);
const allChecked = computed(() => rows.value.length > 0 && rows.value.every((r) => selected.value.includes(r.uid)));
const selRows = computed(() => rows.value.filter((r) => selected.value.includes(r.uid)));
const anyUnread = computed(() => selRows.value.some((r) => r.unseen));
const anyUnflagged = computed(() => selRows.value.some((r) => !r.flagged));
const inTrash = computed(() => folder.value === 'INBOX.Trash');
const inSpam = computed(() => folder.value === 'INBOX.Junk');
const pages = computed(() => (data.value ? Math.max(1, Math.ceil(data.value.total / data.value.perPage)) : 1));
// "1–25 de 1.234", como no Gmail.
const range = computed(() => {
    const d = data.value;
    if (!d || !d.total) return '';
    const first = (page.value - 1) * d.perPage + 1;
    return `${first.toLocaleString('pt-BR')}–${Math.min(page.value * d.perPage, d.total).toLocaleString('pt-BR')} de ${d.total.toLocaleString('pt-BR')}`;
});
function toggleAll() {
    selected.value = allChecked.value ? [] : rows.value.map((r) => r.uid);
}
function toggle(uid: number) {
    selected.value = selected.value.includes(uid) ? selected.value.filter((x) => x !== uid) : [...selected.value, uid];
}
const DONE: Record<MailAction, [string, string]> = {
    read: ['Marcada como lida.', 'marcadas como lidas.'], unread: ['Marcada como não lida.', 'marcadas como não lidas.'], flag: ['Sinalizada.', 'sinalizadas.'], unflag: ['Sinal removido.', 'sem sinal.'],
    inbox: ['Movida para a Entrada.', 'movidas para a Entrada.'], spam: ['Movida para o Spam.', 'movidas para o Spam.'], delete: ['Excluída.', 'excluídas.'],
};
async function act(action: MailAction, uids: number[]) {
    if (!uids.length) return;
    if (action === 'delete' && !window.confirm(uids.length === 1 ? 'Excluir esta mensagem? Ela sai da caixa de vez e não dá para desfazer.' : `Excluir ${uids.length} mensagens? Elas saem da caixa de vez e não dá para desfazer.`)) return;
    try {
        await http(route('superadmin.email.action'), 'POST', { folder: folder.value, uids, action });
        toast(uids.length === 1 ? DONE[action][0] : `${uids.length} ${DONE[action][1]}`);
        selected.value = [];
        if (openUid.value !== null && uids.includes(openUid.value) && ['spam', 'inbox', 'delete'].includes(action)) openUid.value = null;
        load();
    } catch (e) {
        toast(e instanceof HttpError ? e.message : 'Não foi possível concluir a ação.', 'error');
    }
}
const srcdoc = computed(() => `<!doctype html><html><head><meta charset="utf-8"><base target="_blank"><style>html,body{margin:0;padding:0;background:#fff;color:#0E132F;font-family:Inter,Arial,sans-serif;font-size:14px;line-height:1.55;word-break:break-word}img{max-width:100%;height:auto}table{max-width:100%}</style></head><body>${message.value?.html ?? ''}</body></html>`);
function measure() {
    const body = frame.value?.contentDocument?.body;
    if (body) frameHeight.value = Math.min(Math.max(body.scrollHeight + 24, 160), 6000);
}
function download(a: MailMessage['attachments'][number]) {
    window.location.href = route('superadmin.email.attachment', { uid: openUid.value, attachment: a.id, folder: folder.value });
}
</script>

<template>
    <div class="grid min-w-0 grid-cols-1 gap-2 lg:h-[calc(100dvh-10rem)] lg:min-h-[520px] lg:grid-cols-[256px_minmax(0,1fr)] lg:gap-4">
        <!-- Pastas no canvas, como no Gmail: Escrever no alto e as pastas em pílula; no celular, uma linha que rola. -->
        <aside class="flex min-w-0 flex-col gap-3 lg:gap-4" :class="{ 'max-lg:hidden': openUid !== null }">
            <button type="button" class="inline-flex h-14 w-fit items-center gap-3 rounded-[var(--shape-lg)] bg-primary-container pr-6 pl-4 font-medium text-on-primary-container shadow-[var(--elevation-1)] transition-shadow hover:shadow-[var(--elevation-2)]" @click="emit('compose', { mode: 'new' })">
                <Pencil :size="24" />Escrever
            </button>
            <nav aria-label="Pastas" class="min-w-0">
                <ul class="flex gap-1 overflow-x-auto lg:flex-col lg:gap-0">
                    <li v-for="f in data?.folders ?? [{ path: 'INBOX', label: 'Entrada', total: 0, unread: 0 }]" :key="f.path" class="shrink-0">
                        <button
                            type="button"
                            class="flex h-8 w-full items-center gap-4 rounded-full pr-3 pl-4 text-left text-sm whitespace-nowrap transition-colors lg:pl-6"
                            :class="folder === f.path ? 'bg-primary-container font-semibold text-on-primary-container' : f.unread ? 'font-semibold text-on-surface hover:bg-surface-container-high' : 'text-on-surface hover:bg-surface-container-high'"
                            :aria-current="folder === f.path ? 'page' : undefined"
                            @click="pick(f.path)"
                        >
                            <component :is="FOLDER_ICON[f.path] ?? Inbox" :size="20" />
                            <span class="min-w-0 flex-1 truncate">{{ f.label }}</span>
                            <span v-if="f.unread" class="text-xs font-semibold tabular-nums">{{ f.unread.toLocaleString('pt-BR') }}</span>
                        </button>
                    </li>
                </ul>
            </nav>
        </aside>

        <!-- A lista ou a leitura, no mesmo cartão. -->
        <div class="flex min-h-[520px] min-w-0 flex-col overflow-hidden rounded-[var(--shape-lg)] bg-surface lg:min-h-0">
            <template v-if="openUid === null">
                <div class="flex min-h-12 items-center gap-1 px-2 py-1 sm:px-3">
                    <span class="flex size-10 items-center justify-center">
                        <UiCheckbox :model-value="allChecked" :indeterminate="selected.length > 0 && !allChecked" :aria-label="allChecked ? 'Desmarcar todas' : 'Selecionar todas desta página'" :disabled="!rows.length" @update:model-value="toggleAll" />
                    </span>
                    <template v-if="selected.length">
                        <UiButton icon variant="ghost" :aria-label="inSpam || inTrash ? 'Mover para a Entrada' : 'Marcar como spam'" v-tooltip="inSpam || inTrash ? 'Mover para a Entrada' : 'Marcar como spam'" @click="act(inSpam || inTrash ? 'inbox' : 'spam', selected)"><component :is="inSpam || inTrash ? Inbox : Ban" :size="20" /></UiButton>
                        <UiButton icon variant="ghost" aria-label="Excluir" v-tooltip="'Excluir'" @click="act('delete', selected)"><Trash2 :size="20" /></UiButton>
                        <UiButton icon variant="ghost" :aria-label="anyUnread ? 'Marcar como lidas' : 'Marcar como não lidas'" v-tooltip="anyUnread ? 'Marcar como lidas' : 'Marcar como não lidas'" @click="act(anyUnread ? 'read' : 'unread', selected)"><component :is="anyUnread ? MailOpen : Mail" :size="20" /></UiButton>
                        <UiButton icon variant="ghost" :aria-label="anyUnflagged ? 'Sinalizar' : 'Remover sinal'" v-tooltip="anyUnflagged ? 'Sinalizar' : 'Remover sinal'" @click="act(anyUnflagged ? 'flag' : 'unflag', selected)"><Flag :size="20" /></UiButton>
                        <span class="pl-2 text-sm text-on-surface-variant">{{ selected.length }} {{ selected.length === 1 ? 'selecionada' : 'selecionadas' }}</span>
                    </template>
                    <UiButton v-else icon variant="ghost" aria-label="Atualizar" v-tooltip="'Atualizar'" @click="load"><RefreshCw :size="20" :class="{ 'animate-spin': loading }" /></UiButton>
                    <span class="ml-auto flex items-center gap-1">
                        <span v-if="range" class="px-2 text-xs whitespace-nowrap text-on-surface-variant tabular-nums">{{ range }}</span>
                        <UiButton icon variant="ghost" aria-label="Mais recentes" v-tooltip="'Mais recentes'" :disabled="page <= 1" @click="page--"><ChevronLeft :size="20" /></UiButton>
                        <UiButton icon variant="ghost" aria-label="Mais antigas" v-tooltip="'Mais antigas'" :disabled="page >= pages" @click="page++"><ChevronRight :size="20" /></UiButton>
                    </span>
                </div>
                <div v-if="!data" class="flex flex-1 items-center justify-center"><UiSpinner /></div>
                <div v-else-if="!rows.length" class="flex flex-1 items-center justify-center p-8"><UiEmptyState title="Nenhuma mensagem nesta pasta" compact /></div>
                <ul v-else class="min-h-0 flex-1 overflow-y-auto border-t border-outline-variant" aria-label="Mensagens">
                    <li
                        v-for="m in rows"
                        :key="m.uid"
                        class="group relative flex items-center border-b border-outline-variant transition-shadow hover:z-10 hover:shadow-[var(--elevation-1)]"
                        :class="selected.includes(m.uid) ? 'bg-primary-container' : m.unseen ? 'bg-surface' : 'bg-surface-container-low'"
                    >
                        <span class="flex size-10 shrink-0 items-center justify-center sm:ml-1">
                            <UiCheckbox :model-value="selected.includes(m.uid)" :aria-label="`Selecionar: ${m.subject || '(sem assunto)'}`" @update:model-value="toggle(m.uid)" />
                        </span>
                        <button type="button" class="flex size-8 shrink-0 items-center justify-center rounded-full hover:bg-surface-container-high" :class="m.flagged ? 'text-warning-600' : 'text-on-surface-variant'" :aria-label="m.flagged ? 'Remover sinal' : 'Sinalizar'" :aria-pressed="m.flagged" v-tooltip="m.flagged ? 'Sinalizada' : 'Sinalizar'" @click="act(m.flagged ? 'unflag' : 'flag', [m.uid])"><Flag :size="20" /></button>
                        <button type="button" class="flex min-w-0 flex-1 flex-col items-stretch gap-0.5 py-2 pr-3 pl-2 text-left text-sm md:min-h-10 md:flex-row md:items-center md:gap-4 md:py-0" @click="open(m.uid)">
                            <span class="flex min-w-0 items-baseline gap-2 md:w-52 md:shrink-0">
                                <span class="truncate" :class="m.unseen ? 'font-bold text-on-surface' : 'text-on-surface'">{{ folder === 'INBOX.Sent' ? `Para: ${who(m.to[0])}` : who(m.from) }}</span>
                                <span class="ml-auto shrink-0 text-xs md:hidden" :class="m.unseen ? 'font-bold text-on-surface' : 'text-on-surface-variant'">{{ listDate(m.date) }}</span>
                            </span>
                            <span class="flex min-w-0 flex-1 items-center gap-2">
                                <UiBadge v-if="m.kind && KIND[m.kind]" :tone="KIND[m.kind]!.tone" class="shrink-0">{{ KIND[m.kind]!.label }}</UiBadge>
                                <span class="truncate" :class="m.unseen ? 'font-bold text-on-surface' : 'text-on-surface-variant'">{{ m.subject || '(sem assunto)' }}</span>
                                <Paperclip v-if="m.hasAttachments" :size="16" class="ml-auto shrink-0 text-on-surface-variant md:ml-0" aria-label="Com anexo" />
                            </span>
                            <span class="hidden w-20 shrink-0 text-right text-xs md:block md:group-focus-within:invisible md:group-hover:invisible" :class="m.unseen ? 'font-bold text-on-surface' : 'text-on-surface-variant'">{{ listDate(m.date) }}</span>
                        </button>
                        <!-- Ações rápidas no lugar da data, como no Gmail. -->
                        <span class="absolute top-1/2 right-2 hidden -translate-y-1/2 items-center md:group-focus-within:flex md:group-hover:flex">
                            <UiButton icon size="sm" variant="ghost" :aria-label="inSpam || inTrash ? 'Mover para a Entrada' : 'Marcar como spam'" v-tooltip="inSpam || inTrash ? 'Mover para a Entrada' : 'Marcar como spam'" @click="act(inSpam || inTrash ? 'inbox' : 'spam', [m.uid])"><component :is="inSpam || inTrash ? Inbox : Ban" :size="20" /></UiButton>
                            <UiButton icon size="sm" variant="ghost" aria-label="Excluir" v-tooltip="'Excluir'" @click="act('delete', [m.uid])"><Trash2 :size="20" /></UiButton>
                            <UiButton icon size="sm" variant="ghost" :aria-label="m.unseen ? 'Marcar como lida' : 'Marcar como não lida'" v-tooltip="m.unseen ? 'Marcar como lida' : 'Marcar como não lida'" @click="act(m.unseen ? 'read' : 'unread', [m.uid])"><component :is="m.unseen ? MailOpen : Mail" :size="20" /></UiButton>
                        </span>
                    </li>
                </ul>
            </template>

            <template v-else>
                <div class="flex min-h-12 items-center gap-1 px-2 py-1 sm:px-3">
                    <UiButton icon variant="ghost" aria-label="Voltar para a lista" v-tooltip="'Voltar para a lista'" @click="openUid = null"><ArrowLeft :size="20" /></UiButton>
                    <template v-if="message && !reading">
                        <span class="mx-1 h-5 w-px bg-outline-variant" aria-hidden="true" />
                        <UiButton icon variant="ghost" :aria-label="inSpam || inTrash ? 'Mover para a Entrada' : 'Marcar como spam'" v-tooltip="inSpam || inTrash ? 'Mover para a Entrada' : 'Marcar como spam'" @click="act(inSpam || inTrash ? 'inbox' : 'spam', [message.uid])"><component :is="inSpam || inTrash ? Inbox : Ban" :size="20" /></UiButton>
                        <UiButton icon variant="ghost" aria-label="Excluir" v-tooltip="'Excluir'" @click="act('delete', [message.uid])"><Trash2 :size="20" /></UiButton>
                        <span class="mx-1 h-5 w-px bg-outline-variant" aria-hidden="true" />
                        <UiButton icon variant="ghost" aria-label="Marcar como não lida" v-tooltip="'Marcar como não lida'" @click="act('unread', [message.uid]), (openUid = null)"><Mail :size="20" /></UiButton>
                        <UiButton icon variant="ghost" aria-label="Sinalizar" v-tooltip="'Sinalizar'" @click="act('flag', [message.uid])"><Flag :size="20" /></UiButton>
                    </template>
                </div>
                <div v-if="reading || !message" class="flex flex-1 items-center justify-center"><UiSpinner /></div>
                <article v-else class="min-h-0 flex-1 overflow-y-auto" aria-label="Leitura">
                    <header class="flex flex-wrap items-center gap-x-3 gap-y-2 pt-4 pr-4 pb-2 pl-4 sm:pl-[4.5rem]">
                        <h2 class="min-w-0 text-[1.375rem] leading-7 font-normal break-words text-on-surface">{{ message.subject || '(sem assunto)' }}</h2>
                        <UiBadge v-if="message.kind && KIND[message.kind]" :tone="KIND[message.kind]!.tone">{{ KIND[message.kind]!.label }}</UiBadge>
                    </header>
                    <div class="flex items-start gap-3 px-4 pt-3">
                        <UiAvatar :name="who(message.from)" class="shrink-0" />
                        <div class="min-w-0 flex-1 text-sm">
                            <div class="flex flex-wrap items-start gap-x-3 gap-y-1">
                                <p class="min-w-0 flex-1"><span class="font-bold text-on-surface">{{ who(message.from) }}</span><span v-if="message.from?.name.trim()" class="ml-1 text-xs break-all text-on-surface-variant">&lt;{{ message.from.address }}&gt;</span></p>
                                <span class="flex shrink-0 items-center gap-1">
                                    <span class="text-xs whitespace-nowrap text-on-surface-variant">{{ formatDateTime(message.date) }}</span>
                                    <UiButton icon size="sm" variant="ghost" aria-label="Responder" v-tooltip="'Responder'" @click="emit('compose', { mode: 'reply', source: message })"><Reply :size="20" /></UiButton>
                                </span>
                            </div>
                            <p v-if="message.to.length" class="text-xs break-words text-on-surface-variant">para {{ addrList(message.to) }}</p>
                            <p v-if="message.cc.length" class="text-xs break-words text-on-surface-variant">cc {{ addrList(message.cc) }}</p>
                        </div>
                    </div>
                    <div class="px-4 pt-4 sm:pl-[4.5rem]">
                        <div v-if="message.bounce" class="mb-4 rounded-[var(--shape-sm)] bg-danger-600/8 px-4 py-3 text-sm">
                            <p class="font-medium text-danger-600">E-mail não entregue{{ message.bounce.email ? ` para ${message.bounce.email}` : '' }}{{ message.bounce.status ? ` (${message.bounce.status})` : '' }}</p>
                            <p v-if="message.bounce.detail" class="mt-1 break-words text-on-surface-variant">{{ message.bounce.detail }}</p>
                            <p class="mt-1 text-on-surface-variant">{{ message.bounce.status?.startsWith('5') ? 'O endereço foi bloqueado para os próximos envios do ODSign.' : 'Devolução temporária: o endereço só é bloqueado a partir da terceira em 7 dias.' }}</p>
                        </div>
                        <iframe v-if="message.html.trim()" ref="frame" title="Conteúdo do e-mail" sandbox="allow-same-origin allow-popups allow-popups-to-escape-sandbox" :srcdoc="srcdoc" class="w-full border-0 bg-white" :style="{ height: `${frameHeight}px` }" @load="measure" />
                        <pre v-else class="font-sans text-sm leading-relaxed break-words whitespace-pre-wrap">{{ message.text || '(mensagem sem texto)' }}</pre>
                        <ul v-if="message.attachments.length" class="mt-4 flex flex-wrap gap-2 border-t border-outline-variant pt-4">
                            <li v-for="a in message.attachments" :key="a.id">
                                <button type="button" class="flex w-48 items-center gap-2 rounded-[var(--shape-sm)] border border-outline-variant px-3 py-2 text-left text-sm hover:bg-surface-container-high" @click="download(a)">
                                    <Paperclip :size="20" class="shrink-0 text-on-surface-variant" />
                                    <span class="min-w-0"><span class="block truncate font-medium">{{ a.filename ?? 'anexo' }}</span><span class="block text-xs text-on-surface-variant">{{ bytes(a.size) }}</span></span>
                                </button>
                            </li>
                        </ul>
                        <div class="flex flex-wrap gap-2 py-6">
                            <UiButton variant="secondary" class="rounded-full" @click="emit('compose', { mode: 'reply', source: message })"><Reply :size="20" />Responder</UiButton>
                            <UiButton v-if="message.to.length + message.cc.length > 1" variant="secondary" class="rounded-full" @click="emit('compose', { mode: 'replyAll', source: message })"><ReplyAll :size="20" />Responder a todos</UiButton>
                            <UiButton variant="secondary" class="rounded-full" @click="emit('compose', { mode: 'forward', source: message })"><Forward :size="20" />Encaminhar</UiButton>
                        </div>
                    </div>
                </article>
            </template>
        </div>
    </div>
</template>
