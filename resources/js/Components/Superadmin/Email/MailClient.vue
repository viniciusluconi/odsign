<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { ArrowLeft, Ban, Flag, Forward, Inbox, Mail, MailOpen, Paperclip, PenLine, RefreshCw, Reply, ReplyAll, Send, SquarePen, Trash2 } from '@/icons';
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
 * A caixa como um cliente de e-mail: pastas à esquerda (com o botão Escrever), lista com seleção de várias mensagens,
 * ações em lote e ações rápidas ao passar o mouse, e a leitura com responder, responder a todos e encaminhar. Abrir
 * marca como lida. O conteúdo HTML fica num iframe sem scripts.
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
    <div class="ods-panel grid overflow-hidden lg:grid-cols-[210px_minmax(0,1fr)]">
        <aside class="flex flex-col gap-3 border-outline-variant p-3 max-lg:border-b lg:border-r" :class="{ 'max-xl:hidden': openUid !== null }">
            <UiButton class="w-full justify-center" @click="emit('compose', { mode: 'new' })"><SquarePen :size="16" />Escrever</UiButton>
            <nav aria-label="Pastas">
                <ul class="flex gap-1 overflow-x-auto lg:flex-col">
                    <li v-for="f in data?.folders ?? [{ path: 'INBOX', label: 'Entrada', total: 0, unread: 0 }]" :key="f.path" class="shrink-0">
                        <button type="button" class="flex w-full items-center gap-2.5 rounded-row px-3 py-2 text-left text-sm whitespace-nowrap hover:bg-surface-container-high" :class="folder === f.path ? 'bg-surface-container-high font-medium text-on-surface' : 'text-on-surface-variant'" :aria-current="folder === f.path ? 'page' : undefined" @click="pick(f.path)">
                            <component :is="FOLDER_ICON[f.path] ?? Inbox" :size="16" />
                            <span class="min-w-0 flex-1 truncate">{{ f.label }}</span>
                            <span v-if="f.unread" class="text-xs font-semibold text-accent-600">{{ f.unread }}</span>
                        </button>
                    </li>
                </ul>
            </nav>
        </aside>
        <div class="grid h-[calc(100dvh-260px)] min-h-[560px] min-w-0 grid-cols-1 xl:grid-cols-[minmax(320px,400px)_minmax(0,1fr)]">
            <section aria-label="Mensagens" class="flex min-h-0 min-w-0 flex-col border-outline-variant xl:border-r" :class="{ 'max-xl:hidden': openUid !== null }">
                <div class="flex min-h-12 items-center gap-1 border-b border-outline-variant px-3 py-1.5">
                    <UiCheckbox :model-value="allChecked" :indeterminate="selected.length > 0 && !allChecked" :aria-label="allChecked ? 'Desmarcar todas' : 'Selecionar todas desta página'" :disabled="!rows.length" @update:model-value="toggleAll" />
                    <template v-if="selected.length">
                        <span class="mr-auto pl-2 text-sm font-medium">{{ selected.length }} {{ selected.length === 1 ? 'selecionada' : 'selecionadas' }}</span>
                        <button type="button" class="rounded-md p-1.5 text-on-surface-variant hover:bg-surface-container-high" :aria-label="anyUnread ? 'Marcar como lidas' : 'Marcar como não lidas'" v-tooltip="anyUnread ? 'Marcar como lidas' : 'Marcar como não lidas'" @click="act(anyUnread ? 'read' : 'unread', selected)"><component :is="anyUnread ? MailOpen : Mail" :size="18" /></button>
                        <button type="button" class="rounded-md p-1.5 text-on-surface-variant hover:bg-surface-container-high" :aria-label="anyUnflagged ? 'Sinalizar' : 'Remover sinal'" v-tooltip="anyUnflagged ? 'Sinalizar' : 'Remover sinal'" @click="act(anyUnflagged ? 'flag' : 'unflag', selected)"><Flag :size="18" /></button>
                        <button v-if="inSpam || inTrash" type="button" class="rounded-md p-1.5 text-on-surface-variant hover:bg-surface-container-high" aria-label="Mover para a Entrada" v-tooltip="'Mover para a Entrada'" @click="act('inbox', selected)"><Inbox :size="18" /></button>
                        <button v-else type="button" class="rounded-md p-1.5 text-on-surface-variant hover:bg-surface-container-high" aria-label="Marcar como spam" v-tooltip="'Marcar como spam'" @click="act('spam', selected)"><Ban :size="18" /></button>
                        <button type="button" class="rounded-md p-1.5 text-danger-600 hover:bg-surface-container-high" aria-label="Excluir" v-tooltip="'Excluir'" @click="act('delete', selected)"><Trash2 :size="18" /></button>
                    </template>
                    <template v-else>
                        <span class="mr-auto pl-2 text-sm text-on-surface-variant">{{ data ? `${data.total.toLocaleString('pt-BR')} ${data.total === 1 ? 'mensagem' : 'mensagens'}` : '' }}</span>
                        <button type="button" class="rounded-md p-1.5 text-on-surface-variant hover:bg-surface-container-high" aria-label="Atualizar" v-tooltip="'Atualizar'" @click="load"><RefreshCw :size="18" :class="{ 'animate-spin': loading }" /></button>
                    </template>
                </div>
                <div v-if="!data" class="flex flex-1 items-center justify-center"><UiSpinner /></div>
                <div v-else-if="!rows.length" class="flex flex-1 items-center justify-center p-8"><UiEmptyState title="Nenhuma mensagem nesta pasta" compact /></div>
                <ul v-else class="min-h-0 flex-1 space-y-1 overflow-y-auto p-1.5">
                    <li v-for="m in rows" :key="m.uid" class="group relative flex items-start gap-2 rounded-row pr-3 pl-2" :class="openUid === m.uid ? 'bg-primary-container' : selected.includes(m.uid) ? 'bg-surface-container-high/60' : 'hover:bg-surface-container-high/60'">
                        <div class="pt-4"><UiCheckbox :model-value="selected.includes(m.uid)" :aria-label="`Selecionar: ${m.subject || '(sem assunto)'}`" @update:model-value="toggle(m.uid)" /></div>
                        <button type="button" class="flex min-w-0 flex-1 gap-3 py-3 text-left" :aria-current="openUid === m.uid ? 'true' : undefined" @click="open(m.uid)">
                            <span class="relative">
                                <UiAvatar :name="folder === 'INBOX.Sent' ? who(m.to[0]) : who(m.from)" size="sm" />
                                <span v-if="m.unseen" class="absolute -top-0.5 -right-0.5 size-2.5 rounded-full border-2 border-surface bg-primary" aria-label="Não lida" />
                            </span>
                            <span class="min-w-0 flex-1">
                                <span class="flex items-baseline gap-2">
                                    <span class="truncate text-sm text-on-surface" :class="{ 'font-semibold': m.unseen }">{{ folder === 'INBOX.Sent' ? `Para: ${who(m.to[0])}` : who(m.from) }}</span>
                                    <span class="ml-auto shrink-0 text-xs group-hover:invisible" :class="m.unseen ? 'font-semibold text-accent-600' : 'text-on-surface-variant'">{{ listDate(m.date) }}</span>
                                </span>
                                <span class="mt-0.5 block truncate text-sm" :class="m.unseen ? 'font-medium text-on-surface' : 'text-on-surface-variant'">{{ m.subject || '(sem assunto)' }}</span>
                                <span v-if="m.kind && KIND[m.kind] || m.hasAttachments || m.flagged" class="mt-1.5 flex items-center gap-1.5">
                                    <Flag v-if="m.flagged" :size="16" class="text-warning-600" aria-label="Sinalizada" />
                                    <UiBadge v-if="m.kind && KIND[m.kind]" :tone="KIND[m.kind]!.tone">{{ KIND[m.kind]!.label }}</UiBadge>
                                    <Paperclip v-if="m.hasAttachments" :size="16" class="text-on-surface-variant" aria-label="Com anexo" />
                                </span>
                            </span>
                        </button>
                        <div class="absolute top-2 right-2 hidden items-center gap-0.5 rounded-md bg-surface shadow-md group-hover:flex group-focus-within:flex">
                            <button type="button" class="rounded-md p-1.5 text-on-surface-variant hover:bg-surface-container-high" :aria-label="m.unseen ? 'Marcar como lida' : 'Marcar como não lida'" v-tooltip="m.unseen ? 'Marcar como lida' : 'Marcar como não lida'" @click="act(m.unseen ? 'read' : 'unread', [m.uid])"><component :is="m.unseen ? MailOpen : Mail" :size="16" /></button>
                            <button type="button" class="rounded-md p-1.5 text-on-surface-variant hover:bg-surface-container-high" :aria-label="m.flagged ? 'Remover sinal' : 'Sinalizar'" v-tooltip="m.flagged ? 'Remover sinal' : 'Sinalizar'" @click="act(m.flagged ? 'unflag' : 'flag', [m.uid])"><Flag :size="16" /></button>
                            <button type="button" class="rounded-md p-1.5 text-danger-600 hover:bg-surface-container-high" aria-label="Excluir" v-tooltip="'Excluir'" @click="act('delete', [m.uid])"><Trash2 :size="16" /></button>
                        </div>
                    </li>
                </ul>
                <div v-if="data && pages > 1" class="flex items-center justify-between border-t border-outline-variant px-3 py-2 text-sm text-on-surface-variant">
                    <UiButton variant="ghost" size="sm" :disabled="page <= 1" @click="page--">Anterior</UiButton>
                    <span>Página {{ page }} de {{ pages }}</span>
                    <UiButton variant="ghost" size="sm" :disabled="page >= pages" @click="page++">Próxima</UiButton>
                </div>
            </section>
            <section aria-label="Leitura" class="min-h-0 min-w-0 overflow-y-auto" :class="{ 'max-xl:hidden': openUid === null }">
                <div v-if="openUid === null" class="flex h-full flex-col items-center justify-center gap-3 p-8 text-center text-sm text-on-surface-variant"><MailOpen :size="32" class="opacity-50" />Escolha uma mensagem para ler</div>
                <div v-else-if="reading || !message" class="flex h-full items-center justify-center"><UiSpinner /></div>
                <article v-else class="flex min-w-0 flex-col">
                    <div class="sticky top-0 z-10 flex flex-wrap items-center gap-1 border-b border-outline-variant bg-surface/95 px-3 py-1.5 backdrop-blur">
                        <button type="button" class="rounded-md p-1.5 text-on-surface-variant hover:bg-surface-container-high xl:hidden" aria-label="Voltar" @click="openUid = null"><ArrowLeft :size="18" /></button>
                        <UiButton variant="ghost" size="sm" @click="emit('compose', { mode: 'reply', source: message })"><Reply :size="16" />Responder</UiButton>
                        <UiButton v-if="message.to.length + message.cc.length > 1" variant="ghost" size="sm" @click="emit('compose', { mode: 'replyAll', source: message })"><ReplyAll :size="16" />Responder a todos</UiButton>
                        <UiButton variant="ghost" size="sm" @click="emit('compose', { mode: 'forward', source: message })"><Forward :size="16" />Encaminhar</UiButton>
                        <span class="ml-auto flex items-center gap-0.5">
                            <button type="button" class="rounded-md p-1.5 text-on-surface-variant hover:bg-surface-container-high" aria-label="Marcar como não lida" v-tooltip="'Marcar como não lida'" @click="act('unread', [message.uid])"><Mail :size="18" /></button>
                            <button type="button" class="rounded-md p-1.5 text-on-surface-variant hover:bg-surface-container-high" aria-label="Sinalizar" v-tooltip="'Sinalizar'" @click="act('flag', [message.uid])"><Flag :size="18" /></button>
                            <button v-if="inSpam || inTrash" type="button" class="rounded-md p-1.5 text-on-surface-variant hover:bg-surface-container-high" aria-label="Mover para a Entrada" v-tooltip="'Mover para a Entrada'" @click="act('inbox', [message.uid])"><Inbox :size="18" /></button>
                            <button v-else type="button" class="rounded-md p-1.5 text-on-surface-variant hover:bg-surface-container-high" aria-label="Marcar como spam" v-tooltip="'Marcar como spam'" @click="act('spam', [message.uid])"><Ban :size="18" /></button>
                            <button type="button" class="rounded-md p-1.5 text-danger-600 hover:bg-surface-container-high" aria-label="Excluir" v-tooltip="'Excluir'" @click="act('delete', [message.uid])"><Trash2 :size="18" /></button>
                        </span>
                    </div>
                    <header class="px-5 pt-4 pb-3">
                        <h2 class="text-xl leading-snug font-semibold break-words">{{ message.subject || '(sem assunto)' }}</h2>
                        <UiBadge v-if="message.kind && KIND[message.kind]" class="mt-2" :tone="KIND[message.kind]!.tone">{{ KIND[message.kind]!.label }}</UiBadge>
                        <div class="mt-4 flex items-start gap-3">
                            <UiAvatar :name="who(message.from)" />
                            <div class="min-w-0 flex-1 text-sm">
                                <div class="flex items-start gap-3">
                                    <p class="min-w-0 flex-1"><span class="font-semibold">{{ who(message.from) }}</span><span v-if="message.from?.name.trim()" class="ml-1.5 break-all text-on-surface-variant">&lt;{{ message.from.address }}&gt;</span></p>
                                    <span class="shrink-0 pt-0.5 text-xs whitespace-nowrap text-on-surface-variant">{{ formatDateTime(message.date) }}</span>
                                </div>
                                <p v-if="message.to.length" class="mt-0.5 break-words text-on-surface-variant">Para: {{ addrList(message.to) }}</p>
                                <p v-if="message.cc.length" class="mt-0.5 break-words text-on-surface-variant">Cc: {{ addrList(message.cc) }}</p>
                            </div>
                        </div>
                    </header>
                    <div v-if="message.bounce" class="mx-5 mb-3 rounded-lg border border-danger-600/30 bg-danger-600/5 px-4 py-3 text-sm">
                        <p class="font-medium text-danger-600">E-mail não entregue{{ message.bounce.email ? ` para ${message.bounce.email}` : '' }}{{ message.bounce.status ? ` (${message.bounce.status})` : '' }}</p>
                        <p v-if="message.bounce.detail" class="mt-1 break-words text-on-surface-variant">{{ message.bounce.detail }}</p>
                        <p class="mt-1 text-on-surface-variant">{{ message.bounce.status?.startsWith('5') ? 'O endereço foi bloqueado para os próximos envios do ODSign.' : 'Devolução temporária: o endereço só é bloqueado a partir da terceira em 7 dias.' }}</p>
                    </div>
                    <ul v-if="message.attachments.length" class="flex flex-wrap gap-2 px-5 pb-3">
                        <li v-for="a in message.attachments" :key="a.id">
                            <button type="button" class="flex max-w-64 items-center gap-2 rounded-md border border-outline-variant px-3 py-2 text-left text-sm hover:bg-surface-container-high" @click="download(a)">
                                <Paperclip :size="16" class="shrink-0 text-on-surface-variant" />
                                <span class="min-w-0"><span class="block truncate font-medium">{{ a.filename ?? 'anexo' }}</span><span class="block text-xs text-on-surface-variant">{{ bytes(a.size) }}</span></span>
                            </button>
                        </li>
                    </ul>
                    <div class="border-t border-outline-variant px-5 py-4">
                        <iframe v-if="message.html.trim()" ref="frame" title="Conteúdo do e-mail" sandbox="allow-same-origin allow-popups allow-popups-to-escape-sandbox" :srcdoc="srcdoc" class="w-full border-0 bg-white" :style="{ height: `${frameHeight}px` }" @load="measure" />
                        <pre v-else class="font-sans text-sm leading-relaxed break-words whitespace-pre-wrap">{{ message.text || '(mensagem sem texto)' }}</pre>
                    </div>
                    <div class="flex flex-wrap gap-2 px-5 pb-6">
                        <UiButton variant="secondary" @click="emit('compose', { mode: 'reply', source: message })"><Reply :size="16" />Responder</UiButton>
                        <UiButton variant="secondary" @click="emit('compose', { mode: 'forward', source: message })"><Forward :size="16" />Encaminhar</UiButton>
                    </div>
                </article>
            </section>
        </div>
    </div>
</template>
