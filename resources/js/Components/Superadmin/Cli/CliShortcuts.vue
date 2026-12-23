<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue';
import { RotateCcw } from '@/icons';
import UiButton from '@/Components/ui/UiButton.vue';
import UiModal from '@/Components/ui/UiModal.vue';
import UiSearchInput from '@/Components/ui/UiSearchInput.vue';
import type { Action } from '@/lib/cli/actions';
import { isMac, preferences } from '@/lib/cli/preferences';
import { actionOf, keysOf, pressed, usable, written } from '@/lib/cli/shortcuts';
import { matches } from '@/lib/cli/text';
import { useCli } from '@/lib/cli/workspace';

/** Os atalhos do teclado, que cada pessoa troca neste navegador: escolher a ação e apertar as teclas novas. */
const { ui, actions, ownsKeys } = useCli();
const text = ref('');
const catching = ref<string | null>(null);
const problem = ref('');
const list = computed(() => actions.list.filter((a) => matches(`${a.label} ${a.group} ${keysOf(a.key).map(written).join(' ')}`, text.value)));
watch(() => ui.shortcuts, () => ([text.value, catching.value, problem.value] = ['', null, '']));

function start(action: Action, e: Event) {
    problem.value = '';
    catching.value = catching.value === action.key ? null : action.key;
    (e.currentTarget as HTMLElement).focus();
}
function onKey(e: KeyboardEvent) {
    const action = catching.value;
    if (!action) return;
    e.preventDefault();
    e.stopPropagation();
    const combination = pressed(e);
    if (!combination) return;
    if (combination === 'Esc') return void (catching.value = null);
    if (combination === 'Backspace') return set(action, '');
    const other = actionOf(combination, actions.list.map((a) => a.key).filter((key) => key !== action));
    if (!usable(combination)) problem.value = `${written(combination)} faz falta no terminal. Junte Ctrl, Alt${isMac ? ', ⌘' : ''} ou use uma tecla de função.`;
    else if (other) problem.value = `${written(combination)} já é de “${actions.list.find((a) => a.key === other)!.label}”. Troque o de lá primeiro.`;
    else set(action, combination);
}
function set(action: string, keys?: string) {
    const { [action]: _, ...rest } = preferences.keys;
    preferences.keys = keys === undefined ? rest : { ...rest, [action]: keys };
    catching.value = null;
    problem.value = '';
}
const vHold = { mounted: (el: HTMLElement) => void nextTick(() => el.focus()) };
</script>

<template>
    <UiModal v-model:open="ui.shortcuts" title="Atalhos do teclado" size="lg">
        <div @keydown.capture="onKey">
            <p class="ods-modal-text">Escolha uma ação e aperte as teclas novas; Backspace deixa a ação sem atalho e Esc desiste. {{ isMac ? '⌃1 a ⌃9' : 'Alt+1 a Alt+9' }} vai a cada aba, e Alt com as setas, a cada painel. {{ ownsKeys ? 'Fora da tela cheia, o' : 'O' }} {{ isMac ? '⌘T, o ⌘W e o ⌘N' : 'Ctrl+T, o Ctrl+W e o Ctrl+N' }} são do navegador.</p>
            <UiSearchInput v-model="text" class="my-4" placeholder="Pesquisar" label="Pesquisar nos atalhos" />
            <p v-if="problem" role="alert" class="ods-error mb-2">{{ problem }}</p>
            <ul class="ods-cli-shortcuts">
                <li v-for="a in list" :key="a.key" class="ods-list-item">
                    <component :is="a.icon" :size="20" aria-hidden="true" />
                    <span class="ods-list-text">{{ a.label }}</span>
                    <button v-if="catching === a.key" v-hold type="button" class="ods-cli-keys ods-cli-keys--catching" @click="start(a, $event)" @blur="catching = null">Aperte as teclas…</button>
                    <button v-else type="button" class="ods-cli-keys" :aria-label="`Trocar o atalho de ${a.label}: ${keysOf(a.key).map(written).join(' ou ') || 'nenhum'}`" @click="start(a, $event)">
                        <kbd v-for="k in keysOf(a.key)" :key="k">{{ written(k) }}</kbd><span v-if="!keysOf(a.key).length">Sem atalho</span>
                    </button>
                    <button v-if="preferences.keys[a.key] !== undefined" v-tooltip.left="'Voltar ao padrão'" type="button" class="ods-icon-button" :aria-label="`Voltar ao padrão: ${a.label}`" @click="set(a.key)"><RotateCcw :size="20" /></button>
                </li>
            </ul>
        </div>
        <template #footer>
            <UiButton variant="ghost" :disabled="!Object.keys(preferences.keys).length" @click="preferences.keys = {}">Voltar todos ao padrão</UiButton>
            <UiButton variant="primary" @click="ui.shortcuts = false">Concluir</UiButton>
        </template>
    </UiModal>
</template>
