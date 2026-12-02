<script setup lang="ts">
import { onMounted, ref, watch } from 'vue';
import { Bold, Italic, Link2, List, Underline } from '@/icons';

/**
 * Editor de texto leve dos e-mails (negrito, itálico, sublinhado, lista e link), sem dependência: um contenteditable
 * com os comandos do navegador. O HTML sai pelo v-model; trocar o valor por fora (modelo aplicado) reescreve o texto.
 */
const props = defineProps<{ label: string; placeholder?: string; minHeight?: string }>();
const model = defineModel<string>({ default: '' });
const el = ref<HTMLDivElement | null>(null);
let last = '';

onMounted(() => {
    if (el.value) el.value.innerHTML = model.value;
    last = model.value;
});
watch(model, (v) => {
    if (el.value && v !== last) {
        el.value.innerHTML = v;
        last = v;
    }
});
function sync() {
    const html = el.value?.innerHTML ?? '';
    last = html === '<br>' ? '' : html;
    model.value = last;
}
function run(command: string, value?: string) {
    el.value?.focus();
    document.execCommand(command, false, value);
    sync();
}
function link() {
    const url = window.prompt('Endereço do link (https://...)');
    if (url && /^(https?:\/\/|mailto:)/i.test(url.trim())) run('createLink', url.trim());
}
const tools = [
    { icon: Bold, label: 'Negrito', cmd: () => run('bold') },
    { icon: Italic, label: 'Itálico', cmd: () => run('italic') },
    { icon: Underline, label: 'Sublinhado', cmd: () => run('underline') },
    { icon: List, label: 'Lista', cmd: () => run('insertUnorderedList') },
    { icon: Link2, label: 'Link', cmd: link },
];
</script>

<template>
    <div class="rounded-xl border border-ink-100 bg-white focus-within:border-ultramar">
        <div class="flex items-center gap-0.5 border-b border-ink-100 px-1.5 py-1" role="toolbar" :aria-label="`Formatação: ${props.label}`">
            <button v-for="t in tools" :key="t.label" type="button" class="rounded-md p-1.5 text-ink-700 hover:bg-ink-050" :aria-label="t.label" v-tooltip="t.label" @mousedown.prevent @click="t.cmd()">
                <component :is="t.icon" :size="16" />
            </button>
        </div>
        <div
            ref="el"
            contenteditable="true"
            role="textbox"
            aria-multiline="true"
            :aria-label="props.label"
            :data-placeholder="props.placeholder ?? 'Escreva a mensagem'"
            class="ods-mail-editor max-w-none px-3 py-2.5 text-sm leading-relaxed text-ink-900 outline-none [&_a]:text-accent-600 [&_a]:underline [&_ul]:list-disc [&_ul]:pl-5"
            :style="{ minHeight: props.minHeight ?? '180px' }"
            @input="sync"
            @blur="sync"
        />
    </div>
</template>

<style scoped>
.ods-mail-editor:empty::before {
    content: attr(data-placeholder);
    color: var(--color-ink-500);
}
</style>
