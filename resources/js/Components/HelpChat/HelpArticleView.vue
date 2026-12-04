<script setup lang="ts">
import { computed } from 'vue';
import { ChevronLeft, ExternalLink, SendHorizontal } from '@/icons';
import { miniMarkdown } from '@/lib/miniMarkdown';
import UiSpinner from '@/Components/ui/UiSpinner.vue';
import { go, helpChat, newConversation } from './helpChatStore';

/** Artigo da central dentro da janela, com o link para abrir no site e o atalho para falar com o atendimento. */
const html = computed(() => miniMarkdown(helpChat.article?.markdown));
</script>

<template>
    <div class="flex h-full flex-col">
        <header class="flex h-14 shrink-0 items-center gap-1 border-b border-outline-variant px-2 max-sm:pr-12">
            <button type="button" class="grid size-9 place-items-center rounded-full text-on-surface-variant hover:bg-surface-container-high" aria-label="Voltar" @click="go(helpChat.back === 'article' ? 'help' : helpChat.back)">
                <ChevronLeft :size="24" />
            </button>
            <a v-if="helpChat.article" :href="helpChat.article.url" target="_blank" rel="noopener" class="ml-auto inline-flex items-center gap-1.5 rounded-full px-3 py-1.5 text-sm font-semibold text-accent-600 hover:bg-surface-container-high">
                Abrir no site <ExternalLink :size="16" />
            </a>
        </header>
        <div class="min-h-0 flex-1 overflow-y-auto px-6 py-5">
            <div v-if="helpChat.loadingArticle" class="flex justify-center py-10"><UiSpinner /></div>
            <article v-else-if="helpChat.article">
                <h2 class="text-2xl leading-tight font-semibold">{{ helpChat.article.title }}</h2>
                <!-- eslint-disable-next-line vue/no-v-html -- miniMarkdown escapa o texto antes de formatar. -->
                <div class="help-article mt-4 space-y-3 text-sm leading-relaxed text-on-surface" v-html="html" />
            </article>
            <p v-else class="py-10 text-center text-sm text-on-surface-variant">{{ helpChat.error || 'Artigo indisponível.' }}</p>
        </div>
        <div class="shrink-0 border-t border-outline-variant p-3">
            <button type="button" class="flex w-full items-center justify-between rounded-lg bg-surface-container-high px-4 py-3 text-left hover:bg-surface-container-highest" @click="newConversation">
                <span>
                    <span class="block text-sm font-semibold">Ainda precisa de ajuda?</span>
                    <span class="block text-xs text-on-surface-variant">Fale com o atendimento</span>
                </span>
                <SendHorizontal :size="20" class="text-accent-600" />
            </button>
        </div>
    </div>
</template>
