<script setup lang="ts">
import { computed } from 'vue';
import { ChevronLeft, ChevronRight, ExternalLink, Search } from '@/icons';
import UiSpinner from '@/Components/ui/UiSpinner.vue';
import { helpChat, openArticle, openCategory, search } from './helpChatStore';

/** Ajuda: a central de ajuda na janela (busca, categorias e artigos), com o link para a central completa no site. */
const listing = computed(() => helpChat.query.trim() !== '' || helpChat.category !== null);
function back() {
    helpChat.category = null;
    helpChat.articles = [];
    search('');
}
</script>

<template>
    <div class="flex h-full flex-col">
        <header class="shrink-0 border-b border-ink-100 px-4 pt-4 pb-3">
            <div class="flex h-9 items-center justify-center px-10">
                <h2 class="text-base font-semibold">Ajuda</h2>
            </div>
            <label class="mt-3 flex h-10 items-center gap-2 rounded-lg bg-surface-muted px-3">
                <span class="sr-only">Buscar na central de ajuda</span>
                <input
                    :value="helpChat.query"
                    type="search"
                    placeholder="Buscar ajuda"
                    class="h-full min-w-0 flex-1 bg-transparent text-sm outline-none placeholder:text-ink-500"
                    @input="search(($event.target as HTMLInputElement).value)"
                />
                <Search :size="18" class="text-accent-600" />
            </label>
        </header>
        <div class="min-h-0 flex-1 overflow-y-auto">
            <template v-if="listing">
                <button v-if="helpChat.category" type="button" class="flex items-center gap-1 px-4 pt-4 text-sm font-semibold text-accent-600" @click="back">
                    <ChevronLeft :size="18" /> Todas as categorias
                </button>
                <p v-if="helpChat.category" class="px-5 pt-3 text-base font-semibold">{{ helpChat.category.title }}</p>
                <div v-if="helpChat.searching" class="flex justify-center py-8"><UiSpinner /></div>
                <p v-else-if="!helpChat.articles.length" class="px-5 py-8 text-center text-sm text-ink-700">Nenhum artigo encontrado. Tente outras palavras ou envie uma mensagem.</p>
                <ul v-else class="py-2">
                    <li v-for="a in helpChat.articles" :key="a.slug">
                        <button type="button" class="flex w-full items-center gap-3 px-5 py-3 text-left hover:bg-surface-tint" @click="openArticle(a.slug)">
                            <div class="min-w-0 flex-1">
                                <p class="text-sm font-medium text-ink-900">{{ a.title }}</p>
                                <p class="line-clamp-2 text-xs text-ink-700">{{ a.description }}</p>
                            </div>
                            <ChevronRight :size="18" class="shrink-0 text-accent-600" />
                        </button>
                    </li>
                </ul>
            </template>
            <template v-else>
                <p class="px-5 pt-4 pb-1 text-sm font-semibold">{{ helpChat.home?.categories.length ?? 0 }} categorias</p>
                <ul>
                    <li v-for="c in helpChat.home?.categories ?? []" :key="c.slug">
                        <button type="button" class="flex w-full items-center gap-3 border-b border-ink-100 px-5 py-4 text-left hover:bg-surface-tint" @click="openCategory(c)">
                            <div class="min-w-0 flex-1">
                                <p class="text-sm font-semibold text-ink-900">{{ c.title }}</p>
                                <p class="line-clamp-2 text-xs text-ink-700">{{ c.description }}</p>
                                <p class="mt-1 text-xs text-ink-500">{{ c.count }} artigo{{ c.count === 1 ? '' : 's' }}</p>
                            </div>
                            <ChevronRight :size="18" class="shrink-0 text-accent-600" />
                        </button>
                    </li>
                </ul>
                <a v-if="helpChat.home?.help_url" :href="helpChat.home.help_url" target="_blank" rel="noopener" class="flex items-center justify-center gap-1.5 py-5 text-sm font-semibold text-accent-600 hover:underline">
                    Abrir a central de ajuda <ExternalLink :size="16" />
                </a>
            </template>
        </div>
    </div>
</template>
