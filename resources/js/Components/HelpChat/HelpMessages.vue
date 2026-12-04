<script setup lang="ts">
import { ChevronRight, SendHorizontal } from '@/icons';
import { relativeTime } from '@/lib/format';
import UiSpinner from '@/Components/ui/UiSpinner.vue';
import HelpAvatar from './HelpAvatar.vue';
import { helpChat, newConversation, openConversation } from './helpChatStore';

/** Mensagens: as conversas da pessoa (a mais recente primeiro) e o botão para começar outra. */
</script>

<template>
    <div class="flex h-full flex-col">
        <header class="flex h-14 shrink-0 items-center justify-center border-b border-outline-variant px-12">
            <h2 class="text-base font-semibold">Mensagens</h2>
        </header>
        <div class="min-h-0 flex-1 overflow-y-auto">
            <div v-if="helpChat.loadingHome && !helpChat.home" class="flex justify-center py-10"><UiSpinner /></div>
            <div v-else-if="!helpChat.home?.conversations.length" class="flex h-full flex-col items-center justify-center px-8 text-center">
                <HelpAvatar size="lg" />
                <p class="mt-4 font-semibold">Nenhuma mensagem ainda</p>
                <p class="mt-1 text-sm text-on-surface-variant">As conversas com o atendimento aparecem aqui.</p>
            </div>
            <ul v-else>
                <li v-for="c in helpChat.home.conversations" :key="c.id">
                    <button type="button" class="flex w-full items-center gap-3 border-b border-outline-variant px-5 py-4 text-left hover:bg-surface-container-high" @click="openConversation(c.id)">
                        <HelpAvatar :kind="c.last_source === 'team' ? 'team' : 'ai'" :name="c.assignee" />
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm" :class="c.unread ? 'font-semibold text-on-surface' : 'text-on-surface'">{{ c.preview || c.title }}</p>
                            <p class="truncate text-xs text-on-surface-variant">
                                {{ c.mode === 'human' ? (c.assignee ?? 'Equipe ODSign') : 'Assistente ODSign' }} · {{ relativeTime(c.last_message_at) }}<template v-if="c.status === 'closed'"> · Encerrada</template>
                            </p>
                        </div>
                        <span v-if="c.unread" class="size-2.5 shrink-0 rounded-full bg-danger-600" aria-label="não lida" />
                        <ChevronRight v-else :size="18" class="shrink-0 text-on-surface-variant" />
                    </button>
                </li>
            </ul>
        </div>
        <div class="flex shrink-0 justify-center p-4">
            <button type="button" class="inline-flex h-10 items-center gap-2 rounded-full bg-primary px-6 text-sm font-semibold text-primary-foreground hover:bg-primary/90" @click="newConversation">
                Envie uma mensagem
                <SendHorizontal :size="18" />
            </button>
        </div>
    </div>
</template>
