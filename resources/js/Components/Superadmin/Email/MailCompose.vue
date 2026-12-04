<script setup lang="ts">
import { computed, ref } from 'vue';
import { Paperclip, Send, Trash2 } from '@/icons';
import UiButton from '@/Components/ui/UiButton.vue';
import UiDrawer from '@/Components/ui/UiDrawer.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiSelect from '@/Components/ui/UiSelect.vue';
import { bytes, formatDateTime } from '@/lib/format';
import { http, HttpError } from '@/lib/http';
import { toast } from '@/lib/toast';
import MailEditor from './MailEditor.vue';
import { escapeHtml, fileToBase64, parseAddresses, who, type ComposeSeed, type MailLibrary } from './types';

/**
 * Escrever, responder, responder a todos e encaminhar pela caixa conectada. A assinatura escolhida e a citação da
 * mensagem respondida entram no fim do e-mail no envio; o modelo preenche assunto e texto ({{nome}} vira o primeiro nome
 * de quem você responde). Anexos até 20 MB no total.
 */
const props = defineProps<{ seed: ComposeSeed; address: string | null; library: MailLibrary | null }>();
const emit = defineEmits<{ sent: []; close: [] }>();
const open = ref(true);
const src = props.seed.source;
const mode = props.seed.mode;
const MAX_TOTAL = 20 * 1024 * 1024;
const prefix = (subject: string | null, p: 'Re' | 'Enc') => {
    const s = (subject ?? '').trim();
    return new RegExp(`^${p === 'Re' ? '(re|res)' : '(enc|fwd?)'}\\s*:`, 'i').test(s) ? s : `${p}: ${s}`;
};
const replyAllCc = src ? [...src.to, ...src.cc].map((a) => a.address).filter((a) => a.toLowerCase() !== (props.address ?? '').toLowerCase() && a !== src.from?.address) : [];
const to = ref(mode === 'reply' || mode === 'replyAll' ? (src?.replyTo[0]?.address ?? src?.from?.address ?? '') : '');
const cc = ref(mode === 'replyAll' ? replyAllCc.join(', ') : '');
const bcc = ref('');
const showCc = ref(mode === 'replyAll' && replyAllCc.length > 0);
const subject = ref(src ? prefix(src.subject, mode === 'forward' ? 'Enc' : 'Re') : '');
const html = ref('');
const files = ref<File[]>([]);
const signatures = computed(() => props.library?.signatures ?? []);
const signatureId = ref(signatures.value.find((s) => s.default)?.id ?? '');
const signature = computed(() => signatures.value.find((s) => s.id === signatureId.value) ?? null);
const templateId = ref('');
const sending = ref(false);
const showQuote = ref(false);
const recipientName = mode === 'reply' || mode === 'replyAll' ? (src?.from?.name.trim().split(/\s+/)[0] ?? '') : '';
const total = computed(() => files.value.reduce((n, f) => n + f.size, 0));
const title = { new: 'Novo e-mail', reply: 'Responder', replyAll: 'Responder a todos', forward: 'Encaminhar' }[mode];

const quote = computed(() => {
    if (!src || mode === 'forward') return '';
    const body = src.html.trim() ? src.html : `<p>${escapeHtml(src.text).replace(/\n/g, '<br>')}</p>`;
    return `<p style="margin:24px 0 8px;color:#5b6075">Em ${escapeHtml(formatDateTime(src.date))}, ${escapeHtml(who(src.from))} &lt;${escapeHtml(src.from?.address ?? '')}&gt; escreveu:</p><blockquote style="margin:0;padding:0 0 0 12px;border-left:3px solid #d9dbe3;color:#5b6075">${body}</blockquote>`;
});

function applyTemplate(id: string) {
    const t = props.library?.templates.find((x) => x.id === id);
    templateId.value = '';
    if (!t) return;
    const fill = (s: string) => s.replace(/\{\{\s*nome\s*\}\}/gi, recipientName || '{{nome}}');
    if (t.subject && (!subject.value.trim() || mode === 'new')) subject.value = fill(t.subject);
    html.value = fill(t.html);
}
function pick(e: Event) {
    const input = e.target as HTMLInputElement;
    const next = [...files.value];
    for (const f of Array.from(input.files ?? [])) {
        if (next.length >= 10) { toast('Até 10 anexos por e-mail.', 'error'); break; }
        if (next.reduce((n, x) => n + x.size, 0) + f.size > MAX_TOTAL) { toast(`${f.name}: passa do limite de 20 MB por e-mail.`, 'error'); continue; }
        next.push(f);
    }
    files.value = next;
    input.value = '';
}
const dirty = computed(() => !!(html.value.replace(/<[^>]+>/g, '').trim() || files.value.length || (mode === 'new' && (to.value.trim() || subject.value.trim()))));
function close() {
    if (sending.value) return;
    if (dirty.value && !window.confirm('Descartar este e-mail? O texto e os anexos serão perdidos.')) {
        open.value = true;
        return;
    }
    emit('close');
}
async function send() {
    const t = parseAddresses(to.value);
    const c = parseAddresses(cc.value);
    const b = parseAddresses(bcc.value);
    const invalid = [...t.invalid, ...c.invalid, ...b.invalid];
    if (invalid.length) return toast(`Endereço inválido: ${invalid.join(', ')}`, 'error');
    if (!t.valid.length && !c.valid.length && !b.valid.length) return toast('Informe ao menos um destinatário.', 'error');
    if (/\{\{\s*nome\s*\}\}/i.test(html.value + subject.value)) return toast('Troque o {{nome}} do modelo pelo nome de quem vai receber.', 'error');
    sending.value = true;
    try {
        const attachments = await Promise.all(files.value.map(async (f) => ({ filename: f.name, contentType: f.type || 'application/octet-stream', content: await fileToBase64(f) })));
        const body = `${html.value || '<p></p>'}${signature.value?.html ? `<div style="margin-top:20px">${signature.value.html}</div>` : ''}${quote.value}`;
        await http(route('superadmin.email.send'), 'POST', {
            to: t.valid, cc: c.valid, bcc: b.valid, subject: subject.value, html: body, attachments,
            replyTo: (mode === 'reply' || mode === 'replyAll') && src ? { uid: src.uid, folder: src.folder } : undefined,
            forwardOf: mode === 'forward' && src ? { uid: src.uid, folder: src.folder } : undefined,
        });
        toast('E-mail enviado.');
        emit('sent');
    } catch (e) {
        toast(e instanceof HttpError ? e.message : 'Não foi possível enviar o e-mail.', 'error');
    } finally {
        sending.value = false;
    }
}
</script>

<template>
    <UiDrawer :open="open" :title="title" wide @update:open="(v: boolean) => !v && close()">
        <div class="flex flex-col gap-4">
            <p v-if="address" class="text-sm text-on-surface-variant">De: {{ address }}</p>
            <div class="flex items-end gap-2">
                <UiInput v-model="to" label="Para" help="Separe vários endereços com vírgula." placeholder="nome@exemplo.com" class="flex-1" />
                <UiButton v-if="!showCc" variant="ghost" size="sm" class="mb-6" @click="showCc = true">Cc/Cco</UiButton>
            </div>
            <div v-if="showCc" class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <UiInput v-model="cc" label="Cc" />
                <UiInput v-model="bcc" label="Cco" />
            </div>
            <UiInput v-model="subject" label="Assunto" :counter="250" />
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <UiSelect :model-value="templateId" label="Modelo" placeholder="Usar um modelo…" :options="(library?.templates ?? []).map((t) => ({ value: t.id, label: t.name }))" @update:model-value="(v) => applyTemplate(String(v ?? ''))" />
                <UiSelect v-model="signatureId" label="Assinatura" :options="[{ value: '', label: 'Sem assinatura' }, ...signatures.map((s) => ({ value: s.id, label: s.name }))]" />
            </div>
            <MailEditor v-model="html" label="Mensagem" />
            <div v-if="signature?.html" class="rounded-lg border border-dashed border-outline-variant px-4 py-3 text-sm">
                <p class="mb-2 text-xs text-on-surface-variant">Assinatura</p>
                <!-- eslint-disable-next-line vue/no-v-html -->
                <div class="[&_a]:text-accent-600 [&_p]:m-0" v-html="signature.html" />
            </div>
            <div v-if="quote" class="text-sm">
                <UiButton variant="ghost" size="sm" @click="showQuote = !showQuote">{{ showQuote ? 'Ocultar' : 'Mostrar' }} a mensagem original</UiButton>
                <!-- eslint-disable-next-line vue/no-v-html -->
                <div v-if="showQuote" class="mt-2 max-h-72 overflow-auto rounded-lg bg-surface-container-high p-3 text-on-surface-variant" v-html="quote" />
            </div>
            <p v-if="mode === 'forward' && src" class="text-sm text-on-surface-variant">A mensagem de {{ who(src.from) }}{{ src.attachments.length ? `, com ${src.attachments.length} anexo(s),` : '' }} segue encaminhada abaixo do seu texto.</p>
            <div>
                <label class="inline-flex items-center gap-2 rounded-md border border-outline-variant px-3 py-2 text-sm hover:bg-surface-container-high">
                    <Paperclip :size="16" />Anexar arquivos
                    <input type="file" multiple class="sr-only" @change="pick" />
                </label>
                <span v-if="files.length" class="ml-2 text-xs text-on-surface-variant">{{ files.length }} arquivo(s) · {{ bytes(total) }} de 20 MB</span>
                <ul v-if="files.length" class="mt-2 flex flex-wrap gap-2">
                    <li v-for="(f, i) in files" :key="f.name + i" class="flex items-center gap-2 rounded-lg bg-surface-container-high px-3 py-1.5 text-sm">
                        <span class="max-w-48 truncate">{{ f.name }}</span>
                        <button type="button" class="text-on-surface-variant hover:text-danger-600" :aria-label="`Remover ${f.name}`" @click="files = files.filter((_, j) => j !== i)"><Trash2 :size="16" /></button>
                    </li>
                </ul>
            </div>
        </div>
        <template #footer>
            <UiButton variant="secondary" :disabled="sending" @click="close">Descartar</UiButton>
            <UiButton :loading="sending" @click="send"><Send :size="16" />Enviar</UiButton>
        </template>
    </UiDrawer>
</template>
