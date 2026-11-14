<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { SendHorizontal, Star } from '@/icons';
import UiAlert from '@/Components/ui/UiAlert.vue';
import UiSpinner from '@/Components/ui/UiSpinner.vue';
import UiTextarea from '@/Components/ui/UiTextarea.vue';
import { waFormat } from '@/lib/chatFormat';
import { formatTime } from '@/lib/format';
import type { ChatView, SupportChatMessage } from '@/lib/support';

/**
 * A conversa com o atendimento, a mesma no painel Ajuda do app (SupportChat) e no chat do site e da central de ajuda
 * (SiteChat): as mensagens (só as da equipe levam o nome de quem escreveu), "escrevendo…", a nota de 1 a 5 quando a IA
 * encerra, o erro da última ação e a caixa de mensagem (Enter envia, Shift+Enter quebra a linha). Quem responde (o
 * assistente virtual) fica no título da janela (ChatIdentity): a conversa não repete isso. Para falar com a equipe, a
 * pessoa pede na conversa (a IA chama a equipe). O estado e as ações vêm de quem usa; o texto das mensagens só entra
 * pelo waFormat (escapa o HTML antes de formatar).
 * Slots: `before` (acima das mensagens), `notice` (acima da caixa de mensagem), `composer` (no lugar da caixa de
 * mensagem: o chat do site usa os campos do nome e do WhatsApp no roteiro do começo) e `footer` (abaixo da caixa de
 * mensagem, só quando vem: o Sair da conversa do site).
 */
const props = defineProps<{
    thread: ChatView;
    /** Do que a IA trata neste canal (abaixo do cumprimento, com a conversa vazia). */
    topics: string;
    /** Manda o texto; false devolve o texto à caixa (se ela continuar vazia). */
    send: (text: string) => Promise<boolean>;
    rate: (n: number) => void;
}>();
const draft = defineModel<string>('draft', { required: true });
const MAX = 2000;
const list = ref<HTMLElement | null>(null);
const composer = ref<InstanceType<typeof UiTextarea> | null>(null);

function time(iso: string | null): string {
    const d = iso ? new Date(iso) : null;
    return d && !Number.isNaN(d.getTime()) ? formatTime(d) : '';
}
/** Nome acima da mensagem só da equipe ("Ana · Equipe"): o resto é do assistente, que o título da janela já mostra. */
function author(m: SupportChatMessage): string {
    if (m.from !== 'team') return '';
    const name = (m.author ?? '').trim();
    return name && name !== 'Equipe' ? `${name} · Equipe` : 'Equipe';
}

const typingLabel = computed(() => ((props.thread.typingBy ?? (props.thread.team ? 'team' : 'ai')) === 'team' ? 'A equipe está escrevendo…' : 'Escrevendo…'));
const showTyping = computed(() => props.thread.typing || (props.thread.pending && !props.thread.team && props.thread.messages[props.thread.messages.length - 1]?.from === 'me'));

async function submit() {
    const text = draft.value;
    if (!text.trim() || props.thread.sending) return;
    draft.value = '';
    if (!(await props.send(text)) && !draft.value) draft.value = text;
    composer.value?.focus();
}
function onKeydown(e: KeyboardEvent) {
    if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) {
        e.preventDefault();
        void submit();
    }
}

/** Desce até a última mensagem quando chega uma nova (ou o "escrevendo…", a nota, o encerramento). */
async function toBottom() {
    await nextTick();
    if (list.value) list.value.scrollTop = list.value.scrollHeight;
}
watch(() => [props.thread.messages.length, showTyping.value, props.thread.awaitingRating, props.thread.closed], toBottom);

/**
 * Lista que encolhe (o teclado do celular abrindo, a caixa de mensagem crescendo): quem estava no fim continua vendo a
 * última mensagem, como nos apps de conversa.
 */
let atEnd = true;
function onScroll() {
    const el = list.value;
    if (el) atEnd = el.scrollHeight - el.scrollTop - el.clientHeight < 48;
}
let resize: ResizeObserver | null = null;
onMounted(() => {
    void toBottom();
    if (list.value && typeof ResizeObserver !== 'undefined') {
        resize = new ResizeObserver(() => {
            if (atEnd && list.value) list.value.scrollTop = list.value.scrollHeight;
        });
        resize.observe(list.value);
    }
});
onBeforeUnmount(() => resize?.disconnect());
defineExpose({ focus: () => composer.value?.focus() });
</script>

<template>
    <div class="flex flex-col">
        <slot name="before" />
        <div ref="list" class="min-h-0 flex-1 overflow-y-auto overscroll-contain px-4 py-3" @scroll.passive="onScroll">
            <div v-if="!thread.loaded && !thread.error" class="flex justify-center py-10"><UiSpinner /></div>
            <div v-else-if="!thread.messages.length" class="rounded-canto bg-ink-050 p-4 text-sm text-ink-700">
                <p class="font-semibold text-ink-900">Oi! Como posso ajudar?</p>
                <p class="mt-1">{{ topics }}</p>
            </div>
            <!-- Sempre na tela: o leitor de tela anuncia só as mensagens que entram. -->
            <ul class="space-y-3" aria-live="polite" aria-relevant="additions">
                <li v-for="m in thread.messages" :key="m.id" class="flex" :class="m.from === 'me' ? 'justify-end' : 'justify-start'">
                    <div class="max-w-[85%] min-w-0">
                        <p v-if="m.from === 'me'" class="sr-only">Você</p>
                        <p v-else-if="author(m)" class="mb-0.5 text-xs font-semibold text-ink-700">{{ author(m) }}</p>
                        <!-- eslint-disable-next-line vue/no-v-html -- waFormat escapa o texto antes de formatar -->
                        <div class="rounded-lg px-3 py-2 text-sm leading-relaxed break-words text-ink-900" :class="m.from === 'me' ? 'bg-accent-100' : 'bg-ink-050'" v-html="waFormat(m.text, true)" />
                        <p class="mt-0.5 text-[11px] text-ink-500" :class="{ 'text-right': m.from === 'me' }">{{ m.sending ? 'Enviando…' : time(m.at) }}</p>
                    </div>
                </li>
            </ul>
            <div aria-live="polite">
                <p v-if="showTyping" class="mt-3 flex items-center gap-2 text-xs text-ink-700"><UiSpinner size="sm" aria-hidden="true" />{{ typingLabel }}</p>
            </div>
            <div v-if="thread.awaitingRating" class="mt-4 rounded-canto border border-ink-100 p-3 text-center">
                <p class="text-sm font-semibold text-ink-900">Como foi o atendimento?</p>
                <div class="mt-2 flex justify-center gap-1" role="group" aria-label="Nota do atendimento, de 1 a 5">
                    <button
                        v-for="n in 5"
                        :key="n"
                        type="button"
                        class="rounded-sm p-2 text-ink-500 hover:bg-ink-050 hover:text-accent-600 disabled:opacity-40"
                        :aria-label="`Nota ${n} de 5`"
                        :disabled="thread.ratingBusy"
                        @click="rate(n)"
                    >
                        <Star :size="24" />
                    </button>
                </div>
            </div>
            <p v-else-if="thread.closed" class="mt-4 text-center text-xs text-ink-700">
                <template v-if="thread.rating">Obrigado pela nota {{ thread.rating }} de 5. </template>Atendimento encerrado: é só escrever para começar outro.
            </p>
        </div>
        <div class="shrink-0 border-t border-ink-100 px-4 py-3">
            <UiAlert v-if="thread.error" tone="danger" class="mb-2">{{ thread.error }}</UiAlert>
            <slot name="notice" />
            <slot name="composer">
                <form @submit.prevent="submit">
                    <UiTextarea
                        ref="composer"
                        v-model="draft"
                        auto-grow
                        :rows="1"
                        :max-rows="5"
                        :maxlength="MAX"
                        placeholder="Escreva a sua mensagem"
                        aria-label="Mensagem para o atendimento"
                        @keydown="onKeydown"
                    >
                        <template #append>
                            <button
                                type="submit"
                                class="flex size-8 items-center justify-center rounded-md transition-colors duration-100"
                                :class="draft.trim() ? 'text-accent-600' : 'text-ink-900'"
                                :disabled="!draft.trim() || thread.sending"
                                aria-label="Enviar"
                            >
                                <UiSpinner v-if="thread.sending" size="sm" />
                                <SendHorizontal v-else :size="20" />
                            </button>
                        </template>
                    </UiTextarea>
                </form>
            </slot>
            <div v-if="$slots.footer" class="mt-2 flex items-center gap-3">
                <slot name="footer" />
            </div>
        </div>
    </div>
</template>
