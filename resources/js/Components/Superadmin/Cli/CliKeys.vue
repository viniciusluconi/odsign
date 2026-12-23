<script setup lang="ts">
import { Clipboard, Search } from '@/icons';
import { useCli } from '@/lib/cli/workspace';

/** As teclas que faltam no teclado do celular. O toque não tira o foco do terminal, para o teclado não fechar. */
const cli = useCli();
const { ui, session } = cli;
const ARROWS = [['←', 'D', 'Seta para a esquerda'], ['↓', 'B', 'Seta para baixo'], ['↑', 'A', 'Seta para cima'], ['→', 'C', 'Seta para a direita']];
const KEYS = [['|'], ['/'], ['-'], ['~'], ['*'], ['$'], ['Home', '\x1b[H'], ['End', '\x1b[F'], ['PgUp', '\x1b[5~'], ['PgDn', '\x1b[6~']];

const send = (data: string) => session.value && cli.input(session.value, data);
/** O programa escolhe como quer receber as setas (o bash e o vim pedem formas diferentes). */
const arrow = (letter: string) => send((session.value?.term.modes.applicationCursorKeysMode ? '\x1bO' : '\x1b[') + letter);
</script>

<template>
    <div class="ods-cli-touch scrollbar-none" role="toolbar" aria-label="Teclas do terminal" @pointerdown.prevent @mousedown.prevent>
        <button type="button" @click="send('\x1b')">Esc</button>
        <button type="button" @click="send('\t')">Tab</button>
        <button type="button" :aria-pressed="ui.ctrl" @click="ui.ctrl = !ui.ctrl">Ctrl</button>
        <button type="button" :aria-pressed="ui.alt" @click="ui.alt = !ui.alt">Alt</button>
        <button v-for="[sign, letter, label] in ARROWS" :key="letter" type="button" :aria-label="label" @click="arrow(letter)">{{ sign }}</button>
        <button type="button" aria-label="Colar" @click="cli.pasteClipboard()"><Clipboard :size="20" /></button>
        <button v-for="[label, data] in KEYS" :key="label" type="button" @click="send(data ?? label)">{{ label }}</button>
        <button type="button" aria-label="Buscar no terminal" @click="ui.searching = true"><Search :size="20" /></button>
    </div>
</template>
