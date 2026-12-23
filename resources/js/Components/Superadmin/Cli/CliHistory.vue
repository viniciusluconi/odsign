<script setup lang="ts">
import { computed, ref } from 'vue';
import { Play, RefreshCw } from '@/icons';
import UiButton from '@/Components/ui/UiButton.vue';
import type { MenuItem } from '@/Components/ui/UiDropdown.vue';
import UiRowMenu from '@/Components/ui/UiRowMenu.vue';
import UiSearchInput from '@/Components/ui/UiSearchInput.vue';
import UiSpinner from '@/Components/ui/UiSpinner.vue';
import type { PastCommand } from '@/lib/cli/protocol';
import { matches } from '@/lib/cli/text';
import { useCli } from '@/lib/cli/workspace';
import { formatDateTime } from '@/lib/format';

/** O histórico do root no servidor, do mais novo para o mais antigo: um clique escreve o comando no terminal; o ▶ executa. */
const cli = useCli();
const items = ref<PastCommand[]>();
const text = ref('');
const PAGE = 200;
const shown = ref(PAGE);
const found = computed(() => (items.value ?? []).filter((c) => matches(c.command, text.value)));
const load = () => cli.connection.request<PastCommand[]>('history').then((list) => (items.value = list)).catch(cli.fail);
void load();

const menu = (c: PastCommand): MenuItem[] => [
    { label: 'Executar', action: () => cli.run(c.command) },
    { label: 'Escrever no terminal', action: () => cli.type(c.command) },
    { label: 'Copiar', action: () => void cli.copy(c.command, 'Comando copiado') },
    { label: 'Guardar nos comandos', action: () => cli.keep(c.command) },
];
</script>

<template>
    <div class="ods-cli-tray">
        <div class="ods-cli-tray-row">
            <UiSearchInput v-model="text" class="min-w-0 flex-1" placeholder="Pesquisar" label="Pesquisar no histórico" @update:model-value="shown = PAGE" />
            <button v-tooltip.bottom="'Atualizar'" type="button" class="ods-icon-button" aria-label="Atualizar o histórico" @click="load"><RefreshCw :size="20" /></button>
        </div>
    </div>
    <div class="ods-cli-list">
        <p v-if="!items" class="ods-menu-note"><UiSpinner size="sm" decorative />Lendo o histórico…</p>
        <p v-else-if="!found.length" class="ods-menu-note" role="status">{{ text ? `Nada encontrado para “${text.trim()}”.` : 'O histórico do root está vazio.' }}</p>
        <ul>
            <li v-for="c in found.slice(0, shown)" :key="c.command" class="ods-cli-file">
                <button type="button" class="ods-cli-file-main" @click="cli.type(c.command)">
                    <span class="min-w-0 flex-1">
                        <code class="block truncate">{{ c.command }}</code>
                        <span v-if="c.at" class="ods-list-detail">{{ formatDateTime(new Date(c.at * 1000).toISOString()) }}</span>
                    </span>
                </button>
                <button v-tooltip.left="'Executar'" type="button" class="ods-icon-button" :aria-label="`Executar ${c.command.slice(0, 60)}`" @click="cli.run(c.command)"><Play :size="20" /></button>
                <UiRowMenu :items="menu(c)" :label="`Ações para ${c.command.slice(0, 60)}`" />
            </li>
        </ul>
        <UiButton v-if="found.length > shown" size="sm" variant="text" class="m-2" @click="shown += PAGE">Mostrar mais ({{ found.length - shown }})</UiButton>
    </div>
</template>
