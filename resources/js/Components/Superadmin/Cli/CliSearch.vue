<script setup lang="ts">
import { onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import { ArrowDown, ArrowUp, MatchCase, MatchWord, Regex, X } from '@/icons';
import type { Session } from '@/lib/cli/session';
import { useCli } from '@/lib/cli/workspace';

/** Busca na saída do terminal: Enter vai ao anterior (o mais novo primeiro), Shift+Enter ao seguinte e Esc fecha. */
const props = defineProps<{ session: Session }>();
const { ui, focus } = useCli();
const text = ref(props.session.term.getSelection().split('\n')[0].trim());
const options = reactive({ caseSensitive: false, wholeWord: false, regex: false });
const field = ref<HTMLInputElement>();
const go = (back: boolean, typing = false) => props.session.search(text.value, options, back, typing);
const toggles = [
    { key: 'caseSensitive', label: 'Diferenciar maiúsculas', icon: MatchCase },
    { key: 'wholeWord', label: 'Palavra inteira', icon: MatchWord },
    { key: 'regex', label: 'Expressão regular', icon: Regex },
] as const;

function close() {
    ui.searching = false;
    focus();
}
watch([text, options], () => go(true, true));
onMounted(() => {
    field.value?.select();
    field.value?.focus();
    if (text.value) go(true, true);
});
onBeforeUnmount(() => props.session.calm());
</script>

<template>
    <div class="ods-cli-search" role="search" @keydown.esc.stop.prevent="close" @contextmenu.stop>
        <input ref="field" v-model="text" type="text" class="ods-cli-search-input" aria-label="Buscar no terminal" placeholder="Buscar no terminal" autocomplete="off" spellcheck="false" @keydown.enter.prevent="go(!$event.shiftKey)" />
        <span class="ods-cli-search-count" role="status">{{ !text || !session.state.found ? '' : session.state.found.count ? `${session.state.found.index + 1} de ${session.state.found.count}` : 'Nada' }}</span>
        <button v-for="t in toggles" :key="t.key" v-tooltip.bottom="t.label" type="button" class="ods-icon-button" :aria-label="t.label" :aria-pressed="options[t.key]" @click="options[t.key] = !options[t.key]"><component :is="t.icon" :size="20" /></button>
        <button v-tooltip.bottom="'Anterior'" type="button" class="ods-icon-button" aria-label="Anterior" @click="go(true)"><ArrowUp :size="20" /></button>
        <button v-tooltip.bottom="'Seguinte'" type="button" class="ods-icon-button" aria-label="Seguinte" @click="go(false)"><ArrowDown :size="20" /></button>
        <button type="button" class="ods-icon-button" aria-label="Fechar a busca" @click="close"><X :size="20" /></button>
    </div>
</template>
