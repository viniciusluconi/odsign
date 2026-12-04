<script setup lang="ts">
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { ArrowUp, ChevronLeft, CircleCheck } from '@/icons';
import { formatTime } from '@/lib/format';
import { miniMarkdown } from '@/lib/miniMarkdown';
import UiTextarea from '@/Components/ui/UiTextarea.vue';
import HelpAvatar from './HelpAvatar.vue';
import { closeConversation, go, helpChat, rate, send } from './helpChatStore';

/**
 * Conversa do chat de ajuda: as mensagens em balões (a pessoa à direita, na cor da marca; o assistente e a equipe à
 * esquerda, com o avatar), "digitando…" enquanto o assistente responde, sugestões para começar e a nota no fim.
 */
const page = usePage();
const list = ref<HTMLElement | null>(null);
const input = ref<InstanceType<typeof UiTextarea> | null>(null);

const team = computed(() => helpChat.conversation?.mode === 'human');
const closed = computed(() => helpChat.conversation?.status === 'closed');
const enabled = computed(() => helpChat.home?.enabled ?? true);
const SUGGESTIONS = ['O destinatário não recebeu o convite', 'Não consigo enviar um envelope', 'Dúvida sobre plano e cobrança', 'Como reenviar ou corrigir um envelope'];
const FACES = [
    { n: 1, face: '😠', label: 'Péssimo' },
    { n: 2, face: '🙁', label: 'Ruim' },
    { n: 3, face: '😐', label: 'Regular' },
    { n: 4, face: '🙂', label: 'Bom' },
    { n: 5, face: '🤩', label: 'Ótimo' },
];

/** Agrupa mensagens seguidas do mesmo lado (um avatar por grupo, como nos mensageiros). */
const groups = computed(() => {
    const out: { key: number; source: string; author: string | null; items: typeof helpChat.messages }[] = [];
    for (const m of helpChat.messages) {
        const last = out.at(-1);
        if (last && last.source === m.source && last.author === m.author && m.source !== 'system') last.items.push(m);
        else out.push({ key: m.id, source: m.source, author: m.author, items: [m] });
    }
    return out;
});

function submit() {
    void send(page.component ?? null);
    nextTick(() => input.value?.focus());
}
function suggest(text: string) {
    helpChat.draft = text;
    submit();
}
function onKey(e: KeyboardEvent) {
    if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) {
        e.preventDefault();
        submit();
    }
}
function scrollDown() {
    nextTick(() => list.value?.scrollTo({ top: list.value.scrollHeight }));
}
watch(() => [helpChat.messages.length, helpChat.typing], scrollDown);
onMounted(() => {
    scrollDown();
    input.value?.focus();
});
</script>

<template>
    <div class="flex h-full flex-col">
        <header class="flex h-14 shrink-0 items-center gap-2 border-b border-outline-variant px-2 max-sm:pr-12">
            <button type="button" class="grid size-9 place-items-center rounded-full text-on-surface-variant hover:bg-surface-container-high" aria-label="Voltar" @click="go(helpChat.back === 'conversation' ? 'messages' : helpChat.back)">
                <ChevronLeft :size="24" />
            </button>
            <HelpAvatar :kind="team ? 'team' : 'ai'" :name="helpChat.conversation?.assignee" />
            <div class="min-w-0 flex-1">
                <p class="truncate text-sm font-semibold">{{ team ? (helpChat.conversation?.assignee ?? 'Equipe ODSign') : 'ODSign' }}</p>
                <p class="truncate text-xs text-on-surface-variant">{{ team ? 'Equipe de atendimento' : enabled ? 'Assistente de IA · responde na hora' : 'A equipe responde por aqui' }}</p>
            </div>
            <button
                v-if="helpChat.conversation && !closed"
                type="button"
                class="mr-1 rounded-full px-3 py-1.5 text-xs font-semibold text-on-surface-variant hover:bg-surface-container-high"
                @click="closeConversation"
            >
                Encerrar
            </button>
        </header>

        <div ref="list" class="min-h-0 flex-1 overflow-y-auto px-4 py-4" aria-live="polite">
            <div v-if="!helpChat.messages.length" class="flex gap-2">
                <HelpAvatar size="sm" class="mt-auto" />
                <div class="max-w-[85%] rounded-2xl rounded-bl-md bg-surface-container-high px-4 py-3 text-sm">
                    Olá{{ helpChat.home?.first_name ? `, ${helpChat.home.first_name}` : '' }}! Sou o assistente do ODSign. Me conte o que está acontecendo: eu consulto a sua conta e os seus envelopes e resolvo
                    com você.
                </div>
            </div>
            <div v-if="!helpChat.messages.length" class="mt-4 flex flex-wrap justify-end gap-2">
                <button
                    v-for="s in SUGGESTIONS"
                    :key="s"
                    type="button"
                    class="rounded-md border border-outline px-3 py-1.5 text-sm font-medium text-accent-600 hover:bg-primary-container"
                    @click="suggest(s)"
                >
                    {{ s }}
                </button>
            </div>

            <template v-for="g in groups" :key="g.key">
                <p v-if="g.source === 'system'" class="mx-auto my-4 max-w-[85%] text-center text-xs text-on-surface-variant">{{ g.items[0].body }}</p>
                <div v-else-if="g.source === 'user'" class="my-3 flex flex-col items-end gap-1">
                    <div
                        v-for="m in g.items"
                        :key="m.id"
                        class="max-w-[85%] rounded-2xl rounded-br-md bg-primary px-4 py-2.5 text-sm whitespace-pre-wrap text-primary-foreground"
                        :class="m.sending ? 'opacity-70' : ''"
                    >
                        {{ m.body }}
                    </div>
                    <span class="text-xs text-on-surface-variant">{{ g.items.at(-1)?.sending ? 'Enviando…' : formatTime(g.items.at(-1)?.created_at ?? new Date()) }}</span>
                </div>
                <div v-else class="my-3 flex gap-2">
                    <HelpAvatar size="sm" class="mt-auto mb-5" :kind="g.source === 'team' ? 'team' : 'ai'" :name="g.author" />
                    <div class="flex min-w-0 flex-col items-start gap-1">
                        <!-- eslint-disable vue/no-v-html -- miniMarkdown escapa o texto antes de formatar. -->
                        <div
                            v-for="m in g.items"
                            :key="m.id"
                            class="help-bubble max-w-[100%] space-y-2 rounded-2xl rounded-bl-md bg-surface-container-high px-4 py-2.5 text-sm leading-relaxed break-words text-on-surface"
                            v-html="miniMarkdown(m.body)"
                        />
                        <!-- eslint-enable vue/no-v-html -->
                        <span class="text-xs text-on-surface-variant">{{ g.source === 'team' ? (g.author ?? 'Equipe') : 'Assistente de IA' }} · {{ formatTime(g.items.at(-1)?.created_at ?? new Date()) }}</span>
                    </div>
                </div>
            </template>

            <div v-if="helpChat.typing" class="my-3 flex gap-2" aria-label="O assistente está escrevendo">
                <HelpAvatar size="sm" class="mt-auto" :kind="team ? 'team' : 'ai'" />
                <div class="flex items-center gap-1 rounded-2xl rounded-bl-md bg-surface-container-high px-4 py-3.5">
                    <span class="help-dot" /><span class="help-dot [animation-delay:150ms]" /><span class="help-dot [animation-delay:300ms]" />
                </div>
            </div>

            <div v-if="closed" class="my-5 rounded-lg border border-outline-variant p-4 text-center">
                <p class="flex items-center justify-center gap-1.5 text-sm font-semibold"><CircleCheck :size="18" class="text-success-600" /> Conversa encerrada</p>
                <template v-if="!helpChat.conversation?.rating">
                    <p class="mt-2 text-sm text-on-surface-variant">Como foi o atendimento?</p>
                    <div class="mt-2 flex justify-center gap-1">
                        <button v-for="f in FACES" :key="f.n" v-tooltip="f.label" type="button" class="grid size-10 place-items-center rounded-full text-2xl transition-transform hover:scale-125" :aria-label="f.label" @click="rate(f.n)">
                            {{ f.face }}
                        </button>
                    </div>
                </template>
                <p v-else class="mt-2 text-sm text-on-surface-variant">Obrigado pela avaliação! {{ FACES[helpChat.conversation.rating - 1]?.face }}</p>
                <p class="mt-2 text-xs text-on-surface-variant">Escreva abaixo para continuar a conversa.</p>
            </div>
        </div>

        <div class="shrink-0 px-3 pt-1 pb-[max(0.75rem,env(safe-area-inset-bottom))]">
            <p v-if="helpChat.error" class="mb-2 px-1 text-xs text-danger-ink" role="alert">{{ helpChat.error }}</p>
            <!-- O UiTextarea em pílula do app (o mesmo do Chat do Superadmin): a borda de foco fica no campo inteiro. -->
            <form @submit.prevent="submit">
                <UiTextarea
                    ref="input"
                    v-model="helpChat.draft"
                    pill
                    :rows="1"
                    auto-grow
                    :max-rows="5"
                    maxlength="4000"
                    placeholder="Escreva uma mensagem…"
                    aria-label="Mensagem"
                    @keydown="onKey"
                >
                    <template #append>
                        <button
                            type="submit"
                            class="flex h-9 w-9 items-center justify-center rounded-full bg-primary text-primary-foreground transition-opacity disabled:opacity-30"
                            :disabled="!helpChat.draft.trim() || helpChat.sending"
                            aria-label="Enviar"
                        >
                            <ArrowUp :size="20" />
                        </button>
                    </template>
                </UiTextarea>
            </form>
            <p class="mt-1.5 text-center text-xs text-on-surface-variant">{{ team ? 'Você está falando com a equipe do ODSign' : 'Respostas do assistente de IA do ODSign, que pode errar' }}</p>
        </div>
    </div>
</template>

<style scoped>
.help-dot {
    width: 0.4rem;
    height: 0.4rem;
    border-radius: 9999px;
    background: var(--ink-500);
    animation: help-dot 1s infinite ease-in-out;
}
@keyframes help-dot {
    0%,
    80%,
    100% {
        opacity: 0.3;
        transform: translateY(0);
    }
    40% {
        opacity: 1;
        transform: translateY(-3px);
    }
}
.help-bubble :deep(a) {
    word-break: break-word;
}
</style>
