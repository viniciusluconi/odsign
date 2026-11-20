<script setup lang="ts">
import { onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import { ExternalLink } from '@/icons';
import UiSearchInput from '@/Components/ui/UiSearchInput.vue';
import UiSearchError from '@/Components/ui/UiSearchError.vue';
import UiSpinner from '@/Components/ui/UiSpinner.vue';
import { searchArticles, type HelpArticle } from '@/lib/support';

/**
 * Aba Central de ajuda do painel Ajuda: busca nos artigos (sem a busca, os primeiros passos), cada um abrindo em outra
 * aba na central de ajuda. A busca roda no app (a central é outro domínio).
 */
const q = ref('');
const state = reactive({ loading: true, error: '', articles: [] as HelpArticle[], home: null as string | null });
let debounce: ReturnType<typeof setTimeout> | undefined;
let seq = 0;

async function run() {
    clearTimeout(debounce);
    const mine = ++seq;
    state.error = '';
    state.loading = true;
    try {
        const res = await searchArticles(q.value);
        if (mine !== seq) return;
        state.articles = res.articles;
        state.home = res.home;
        state.error = '';
    } catch {
        if (mine === seq) state.error = 'Não foi possível buscar agora. Tente de novo.';
    } finally {
        if (mine === seq) state.loading = false;
    }
}
watch(q, () => {
    seq++;
    clearTimeout(debounce);
    state.articles = [];
    state.error = '';
    state.loading = true;
    debounce = setTimeout(run, 300);
});
onMounted(run);
onBeforeUnmount(() => {
    seq++;
    clearTimeout(debounce);
});
</script>

<template>
    <div class="flex flex-col">
        <div class="shrink-0 px-4 pt-3"><UiSearchInput v-model="q" placeholder="Buscar na central de ajuda" /></div>
        <div class="min-h-0 flex-1 overflow-y-auto overscroll-contain px-2 py-2" aria-live="polite">
            <div v-if="state.loading && !state.articles.length" class="flex justify-center py-10"><UiSpinner /></div>
            <UiSearchError v-else-if="state.error" @retry="run" />
            <p v-else-if="!state.articles.length" class="px-2 py-6 text-center text-sm text-ink-700">Nada com essas palavras. Tente o nome da tela, do botão ou o texto do erro.</p>
            <ul v-else>
                <li v-for="a in state.articles" :key="a.url">
                    <a :href="a.url" target="_blank" rel="noopener" class="block rounded-sm px-2 py-2.5 hover:bg-ink-050">
                        <span v-if="a.category" class="block text-xs text-ink-500">{{ a.category }}</span>
                        <span class="block text-sm font-semibold text-ink-900">{{ a.title }}</span>
                        <span v-if="a.description" class="line-clamp-2 block text-sm text-ink-700">{{ a.description }}</span>
                        <span class="sr-only"> (abre em outra aba)</span>
                    </a>
                </li>
            </ul>
        </div>
        <div v-if="state.home" class="shrink-0 border-t border-ink-100 px-4 py-3 text-center">
            <a :href="state.home" target="_blank" rel="noopener" class="inline-flex items-center gap-1 text-sm font-medium text-accent-600 hover:underline">Abrir a central de ajuda<ExternalLink :size="16" aria-hidden="true" /><span class="sr-only"> (abre em outra aba)</span></a>
        </div>
    </div>
</template>
