<script setup lang="ts">
import { computed } from 'vue';
import { ChevronRight, Search, SendHorizontal } from '@/icons';
import { relativeTime } from '@/lib/format';
import UiSpinner from '@/Components/ui/UiSpinner.vue';
import HelpAvatar from './HelpAvatar.vue';
import { go, helpChat, newConversation, openArticle, openConversation } from './helpChatStore';

/** Início do chat de ajuda: saudação no topo da cor da marca, a conversa recente, Envie uma mensagem e a busca na central. */
const recent = computed(() => helpChat.home?.conversations.find((c) => c.status === 'open') ?? null);
const enabled = computed(() => helpChat.home?.enabled ?? true);
</script>

<template>
    <div class="h-full overflow-y-auto bg-surface-muted">
        <header class="relative bg-linear-to-b from-ultramar via-ultramar to-ultramar/70 px-6 pt-6 pb-24 text-branco">
            <div class="flex items-center justify-between">
                <img src="/brand/odsign-horizontal-negativo.svg" alt="ODSign" class="h-6 w-auto" />
                <div class="flex -space-x-2 pr-10 sm:pr-0">
                    <HelpAvatar size="md" class="ring-2 ring-ultramar" />
                </div>
            </div>
            <p class="mt-12 font-display text-[28px] leading-tight font-semibold text-branco/70">Olá{{ helpChat.home?.first_name ? `, ${helpChat.home.first_name}` : '' }} 👋</p>
            <p class="font-display text-[28px] leading-tight font-semibold">Como podemos ajudar?</p>
        </header>

        <div class="relative -mt-16 space-y-3 px-4 pb-6">
            <button
                v-if="recent"
                type="button"
                class="block w-full rounded-xl bg-surface p-4 text-left shadow-sm ring-1 ring-panel-edge hover:ring-ink-300"
                @click="openConversation(recent.id)"
            >
                <p class="text-sm font-semibold">Mensagem recente</p>
                <div class="mt-3 flex items-center gap-3">
                    <HelpAvatar :kind="recent.last_source === 'team' ? 'team' : 'ai'" :name="recent.assignee" />
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm" :class="recent.unread ? 'font-semibold' : ''">{{ recent.preview }}</p>
                        <p class="text-xs text-ink-700">{{ recent.mode === 'human' ? (recent.assignee ?? 'Equipe ODSign') : 'Assistente ODSign' }} · {{ relativeTime(recent.last_message_at) }}</p>
                    </div>
                    <span v-if="recent.unread" class="size-2.5 shrink-0 rounded-full bg-danger-600" aria-label="não lida" />
                    <ChevronRight v-else :size="20" class="shrink-0 text-accent-600" />
                </div>
            </button>

            <button type="button" class="flex w-full items-center gap-3 rounded-xl bg-surface p-4 text-left shadow-sm ring-1 ring-panel-edge hover:ring-ink-300" @click="newConversation">
                <div class="min-w-0 flex-1">
                    <p class="text-sm font-semibold">Envie uma mensagem</p>
                    <p class="text-sm text-ink-700">{{ enabled ? 'O assistente responde na hora' : 'A equipe responde por aqui' }}</p>
                </div>
                <SendHorizontal :size="20" class="shrink-0 text-accent-600" />
            </button>

            <div v-if="helpChat.home?.help_url" class="rounded-xl bg-surface p-2 shadow-sm ring-1 ring-panel-edge">
                <button type="button" class="flex w-full items-center gap-3 rounded-lg bg-surface-muted px-3 py-2.5 text-left text-sm font-semibold hover:bg-surface-tint" @click="go('help')">
                    <span class="flex-1">Buscar ajuda</span>
                    <Search :size="20" class="text-accent-600" />
                </button>
                <ul class="mt-1">
                    <li v-for="a in helpChat.home?.featured ?? []" :key="a.slug">
                        <button type="button" class="flex w-full items-center gap-3 rounded-row px-3 py-2.5 text-left text-sm text-ink-900 hover:bg-surface-tint" @click="openArticle(a.slug)">
                            <span class="min-w-0 flex-1">{{ a.title }}</span>
                            <ChevronRight :size="18" class="shrink-0 text-accent-600" />
                        </button>
                    </li>
                </ul>
            </div>
            <div v-if="helpChat.loadingHome && !helpChat.home" class="flex justify-center py-6"><UiSpinner /></div>
        </div>
    </div>
</template>
