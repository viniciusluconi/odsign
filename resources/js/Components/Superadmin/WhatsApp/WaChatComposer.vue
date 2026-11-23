<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { FileText, Headphones, Images, MessageSquareText, Plus, SendHorizontal, Smile, Zap } from '@/icons';
import UiButton from '@/Components/ui/UiButton.vue';
import UiModal from '@/Components/ui/UiModal.vue';
import UiSpinner from '@/Components/ui/UiSpinner.vue';
import UiTextarea from '@/Components/ui/UiTextarea.vue';
import { bytes } from '@/lib/format';
import WaEmojiPicker from './WaEmojiPicker.vue';
import type { WaMediaRules, WaMediaType, WaQuickReply } from './types';

/**
 * Caixa de mensagem do Chat no formato do WhatsApp: "+" com anexos (documento, fotos e vídeos, áudio), modelo de
 * mensagem e respostas rápidas; emojis; texto que cresce até 6 linhas (Enter envia, Shift+Enter quebra a linha) e
 * "/atalho" para as respostas rápidas ({nome} vira o primeiro nome da pessoa). Arquivo também entra colado (Ctrl+V)
 * ou arrastado para a conversa (attach); antes de sair, a prévia com a legenda. Quem envia é o WaChat. textOnly (chat do
 * app): só texto, emojis e respostas rápidas (arquivos e modelos são do WhatsApp).
 */
const props = defineProps<{ conversationId: number; busy: string | null; error: string | null; replies: WaQuickReply[]; media: WaMediaRules; firstName: string | null; textOnly?: boolean }>();
const emit = defineEmits<{ send: [string]; media: [{ file: File; caption: string }]; template: []; replies: []; typing: [] }>();

const text = ref('');
const composer = ref<InstanceType<typeof UiTextarea> | null>(null);
const focus = () => composer.value?.focus();

// ---------------------------------------------------------------- texto, emoji e "digitando…"
// O erro do envio aparece onde ele foi feito: na caixa (texto) ou na prévia (arquivo).
const sent = ref<'send' | 'media' | null>(null);
// Arquivo recusado antes de sair (formato ou tamanho): aparece na caixa até a próxima tecla.
const problem = ref<string | null>(null);
function submit() {
    if (!text.value.trim() || props.busy) return;
    sent.value = 'send';
    emit('send', text.value);
}
let typedAt = 0;
watch(text, (v) => {
    problem.value = null;
    if (!v.trim() || Date.now() - typedAt < 20000) return;
    typedAt = Date.now();
    emit('typing');
});

const emojiOpen = ref(false);
/** Emoji no lugar do cursor, que fica logo depois dele. */
function insert(value: string) {
    const el = composer.value?.el as HTMLTextAreaElement | undefined;
    const start = el?.selectionStart ?? text.value.length;
    const end = el?.selectionEnd ?? text.value.length;
    text.value = text.value.slice(0, start) + value + text.value.slice(end);
    nextTick(() => {
        el?.focus();
        el?.setSelectionRange(start + value.length, start + value.length);
    });
}

// ---------------------------------------------------------------- respostas rápidas ("/atalho")
const dismissed = ref(false);
const highlighted = ref(0);
const slash = computed(() => (/^\/(\S*)$/.exec(text.value) ?? [])[1]);
const suggestions = computed(() => (slash.value === undefined || dismissed.value ? [] : props.replies.filter((r) => r.shortcut.includes(slash.value!.toLowerCase())).slice(0, 8)));
watch(slash, () => ((highlighted.value = 0), (dismissed.value = false)));
function fill(r: WaQuickReply) {
    text.value = r.text.replace(/\{nome\}/gi, props.firstName ?? '').replace(/ {2,}/g, ' ');
    nextTick(focus);
}
function onKeydown(e: KeyboardEvent) {
    if (suggestions.value.length) {
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
            e.preventDefault();
            highlighted.value = (highlighted.value + (e.key === 'ArrowDown' ? 1 : -1) + suggestions.value.length) % suggestions.value.length;
            return;
        }
        if ((e.key === 'Enter' && !e.shiftKey) || e.key === 'Tab') {
            e.preventDefault();
            fill(suggestions.value[highlighted.value]);
            return;
        }
        if (e.key === 'Escape') {
            e.stopPropagation();
            dismissed.value = true;
            return;
        }
    }
    if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) {
        e.preventDefault();
        submit();
    }
}

// ---------------------------------------------------------------- anexos
const menuOpen = ref(false);
const picker = ref<HTMLInputElement | null>(null);
const accept = ref('');
const TYPES: WaMediaType[] = ['image', 'video', 'audio', 'document'];
function choose(kinds: WaMediaType[]) {
    menuOpen.value = false;
    accept.value = kinds.map((k) => props.media[k].accept).join(',');
    nextTick(() => picker.value?.click());
}
const ALL_MENU = [
    { label: 'Documento', icon: FileText, run: () => choose(['document']), whatsapp: true },
    { label: 'Fotos e vídeos', icon: Images, run: () => choose(['image', 'video']), whatsapp: true },
    { label: 'Áudio', icon: Headphones, run: () => choose(['audio']), whatsapp: true },
    { label: 'Modelo de mensagem', icon: MessageSquareText, run: () => ((menuOpen.value = false), emit('template')), whatsapp: true },
    { label: 'Respostas rápidas', icon: Zap, hint: '/', run: () => ((menuOpen.value = false), emit('replies')), whatsapp: false },
];
const MENU = computed(() => ALL_MENU.filter((m) => !props.textOnly || !m.whatsapp));
const menu = ref<HTMLElement | null>(null);
function onDoc(e: MouseEvent) {
    const t = e.target as HTMLElement;
    if (menuOpen.value && !menu.value?.contains(t) && !t.closest('[data-attach-toggle]')) menuOpen.value = false;
}
function onKey(e: KeyboardEvent) {
    if (e.key === 'Escape' && menuOpen.value) {
        e.stopPropagation();
        menuOpen.value = false;
    }
}
onMounted(() => {
    document.addEventListener('mousedown', onDoc);
    window.addEventListener('keydown', onKey, true);
});

/** Tipo pelo formato ou pela extensão, como o servidor confere (WhatsAppChat::mediaType). */
function classify(file: File): WaMediaType | null {
    const ext = `.${(file.name.split('.').pop() ?? '').toLowerCase()}`;
    return TYPES.find((t) => props.media[t].accept.split(',').some((a) => a === ext || (!!file.type && a === file.type.toLowerCase()))) ?? null;
}
const pending = ref<{ file: File; type: WaMediaType; url: string | null } | null>(null);
const caption = ref('');
function release() {
    if (pending.value?.url) URL.revokeObjectURL(pending.value.url);
    pending.value = null;
    caption.value = '';
}
/** Arquivo escolhido, colado ou arrastado: confere formato e tamanho e abre a prévia. */
function attach(file: File) {
    if (props.textOnly) return;
    const type = classify(file);
    problem.value = null;
    release();
    if (!type) {
        problem.value = 'Formato que o WhatsApp não aceita. Envie JPG, PNG ou WEBP (imagem), MP4 ou 3GP (vídeo), MP3, M4A, OGG, AAC ou AMR (áudio), ou PDF, Word, Excel, PowerPoint ou TXT (documento).';
        return;
    }
    if (file.size > props.media[type].max * 1048576) {
        problem.value = `${props.media[type].label} de até ${props.media[type].max} MB: o arquivo tem ${bytes(file.size)}.`;
        return;
    }
    caption.value = text.value.trim();
    pending.value = { file, type, url: type === 'document' ? null : URL.createObjectURL(file) };
}
function picked(e: Event) {
    const input = e.target as HTMLInputElement;
    if (input.files?.[0]) attach(input.files[0]);
    input.value = '';
}
function pasted(e: ClipboardEvent) {
    const file = e.clipboardData?.files?.[0];
    if (!file || props.textOnly) return;
    e.preventDefault();
    attach(file);
}
const previewOpen = computed({ get: () => !!pending.value, set: (v) => !v && props.busy !== 'media' && release() });
function sendMedia() {
    if (!pending.value || props.busy) return;
    sent.value = 'media';
    emit('media', { file: pending.value.file, caption: pending.value.type === 'audio' ? '' : caption.value });
}

// Depois de enviar: limpa o que saiu e volta o cursor para a caixa (com erro, fica tudo para corrigir).
watch(
    () => props.busy,
    async (now, before) => {
        if (now || props.error) return;
        if (before === 'send') text.value = '';
        else if (before === 'media') {
            if (caption.value.trim() === text.value.trim()) text.value = '';
            release();
        } else return;
        await nextTick();
        focus();
    },
);
watch(
    () => props.conversationId,
    () => {
        text.value = '';
        problem.value = null;
        sent.value = null;
        menuOpen.value = emojiOpen.value = false;
        release();
    },
);
onBeforeUnmount(() => {
    document.removeEventListener('mousedown', onDoc);
    window.removeEventListener('keydown', onKey, true);
    release();
});
defineExpose({ attach, focus });

const fieldError = computed(() => problem.value ?? (sent.value === 'send' ? props.error : null));
</script>

<template>
    <form class="relative" @submit.prevent="submit">
        <!-- Menu do "+" e emojis abrem acima da caixa, como no WhatsApp. -->
        <div v-if="menuOpen" ref="menu" class="absolute bottom-full left-0 z-20 mb-2 w-60 overflow-hidden rounded-xl border border-ink-100 bg-surface py-1.5 shadow-menu" role="menu" aria-label="Anexar">
            <button v-for="m in MENU" :key="m.label" type="button" role="menuitem" class="flex w-full items-center gap-3 px-4 py-2.5 text-left text-sm text-ink-900 hover:bg-ink-050" @click="m.run">
                <component :is="m.icon" :size="20" class="shrink-0 text-ink-700" aria-hidden="true" />{{ m.label }}
                <kbd v-if="'hint' in m" class="ml-auto rounded-sm border border-ink-100 px-1.5 font-sans text-xs text-ink-700" v-tooltip="'Digite / na caixa de mensagem'">{{ m.hint }}</kbd>
            </button>
        </div>
        <WaEmojiPicker v-if="emojiOpen" class="absolute bottom-full left-0 z-20 mb-2" @pick="insert" @close="emojiOpen = false" />
        <ul v-if="suggestions.length" class="absolute right-0 bottom-full left-0 z-20 mb-2 max-h-72 overflow-y-auto rounded-xl border border-ink-100 bg-surface py-1.5 shadow-menu" role="listbox" aria-label="Respostas rápidas">
            <li v-for="(r, i) in suggestions" :key="r.shortcut" role="option" :aria-selected="i === highlighted">
                <button type="button" class="block w-full px-4 py-2 text-left" :class="i === highlighted ? 'bg-ink-050' : 'hover:bg-ink-050'" @mousedown.prevent @click="fill(r)" @mouseenter="highlighted = i">
                    <span class="block text-sm font-medium text-ink-900">/{{ r.shortcut }}</span>
                    <span class="block truncate text-sm text-ink-700">{{ r.text }}</span>
                </button>
            </li>
        </ul>

        <input ref="picker" type="file" class="hidden" :accept="accept" @change="picked" />
        <UiTextarea
            ref="composer"
            v-model="text"
            pill
            :rows="1"
            auto-grow
            :max-rows="6"
            maxlength="4096"
            :error="fieldError"
            placeholder="Digite uma mensagem"
            aria-label="Resposta"
            @keydown="onKeydown"
            @paste="pasted"
        >
            <template #prepend>
                <button
                    type="button"
                    data-attach-toggle
                    class="flex h-9 w-9 items-center justify-center rounded-full text-ink-700 transition-transform duration-150 hover:bg-ink-050"
                    :class="menuOpen ? 'rotate-45 bg-ink-050' : ''"
                    aria-label="Anexar"
                    :aria-expanded="menuOpen"
                    v-tooltip="'Anexar'"
                    @click="(menuOpen = !menuOpen), (emojiOpen = false)"
                >
                    <Plus :size="24" />
                </button>
                <button
                    type="button"
                    data-emoji-toggle
                    class="flex h-9 w-9 items-center justify-center rounded-full text-ink-700 hover:bg-ink-050"
                    :class="emojiOpen ? 'bg-ink-050' : ''"
                    aria-label="Emojis"
                    :aria-expanded="emojiOpen"
                    v-tooltip="'Emojis'"
                    @click="(emojiOpen = !emojiOpen), (menuOpen = false)"
                >
                    <Smile :size="24" />
                </button>
            </template>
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

        <UiModal v-model:open="previewOpen" :title="pending ? `Enviar ${media[pending.type].label.toLowerCase()}` : ''" size="md">
            <template v-if="pending">
                <img v-if="pending.type === 'image'" :src="pending.url!" alt="Prévia da imagem" class="mx-auto max-h-[50vh] rounded-md bg-ink-050 object-contain" />
                <video v-else-if="pending.type === 'video'" :src="pending.url!" controls class="mx-auto max-h-[50vh] w-full rounded-md bg-nanquim" />
                <audio v-else-if="pending.type === 'audio'" :src="pending.url!" controls class="w-full" />
                <div v-else class="flex items-center gap-3 rounded-md bg-ink-050 px-4 py-3">
                    <FileText :size="40" class="shrink-0 text-ink-500" aria-hidden="true" />
                    <span class="min-w-0">
                        <span class="block truncate font-medium" v-tooltip.truncated="pending.file.name">{{ pending.file.name }}</span>
                        <span class="block text-sm text-ink-700">{{ bytes(pending.file.size) }}</span>
                    </span>
                </div>
                <div v-if="pending.type !== 'audio'" class="mt-4">
                    <UiTextarea id="wa-caption" v-model="caption" label="Legenda" :rows="2" auto-grow :max-rows="5" maxlength="1024" placeholder="Opcional" />
                </div>
                <p v-else class="ods-help mt-3">Áudio vai sem legenda (regra do WhatsApp).</p>
                <p v-if="error && sent === 'media' && busy !== 'media'" class="mt-3 text-sm text-danger-600" role="alert">{{ error }}</p>
            </template>
            <template #footer>
                <UiButton variant="ghost" :disabled="busy === 'media'" @click="release">Cancelar</UiButton>
                <UiButton variant="primary" :loading="busy === 'media'" @click="sendMedia"><SendHorizontal :size="20" />Enviar</UiButton>
            </template>
        </UiModal>
    </form>
</template>
