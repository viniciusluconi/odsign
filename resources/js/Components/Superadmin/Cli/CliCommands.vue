<script setup lang="ts">
import { computed, ref, useId, watch } from 'vue';
import { Play, Plus } from '@/icons';
import UiButton from '@/Components/ui/UiButton.vue';
import type { MenuItem } from '@/Components/ui/UiDropdown.vue';
import UiInput from '@/Components/ui/UiInput.vue';
import UiModal from '@/Components/ui/UiModal.vue';
import UiRowMenu from '@/Components/ui/UiRowMenu.vue';
import UiSearchInput from '@/Components/ui/UiSearchInput.vue';
import UiTextarea from '@/Components/ui/UiTextarea.vue';
import type { SavedCommand } from '@/lib/cli/protocol';
import { READY } from '@/lib/cli/ready';
import { matches } from '@/lib/cli/text';
import { useCli } from '@/lib/cli/workspace';

/** Os comandos guardados no servidor e os prontos do ODSign: um clique escreve no terminal, sem executar; o ▶ executa. */
const cli = useCli();
const { connection, keeping } = cli;
const formId = useId();
const own = ref<SavedCommand[]>([]);
const text = ref('');
const loaded = ref(false);
const load = () => connection.request<SavedCommand[]>('commands').then((items) => ((own.value = items), (loaded.value = true))).catch(cli.fail);
void load();
const save = (items: SavedCommand[]) => connection.request<SavedCommand[]>('commands', { items }).then((kept) => void (own.value = kept));

const groups = computed(() => [{ group: 'Guardados', items: own.value }, ...READY].map((g) => ({ ...g, items: g.items.filter((c) => matches(`${c.name} ${c.command}`, text.value)) })));
const mine = (c: SavedCommand) => own.value.includes(c);

// ---------------------------------------------------------------- guardar e editar
const open = ref(false);
const busy = ref(false);
const form = ref<SavedCommand>({ name: '', command: '' });
const editing = ref<SavedCommand | null>(null);
function edit(command: Partial<SavedCommand>, old: SavedCommand | null = null) {
    form.value = { name: command.name ?? '', command: command.command ?? '' };
    editing.value = old;
    open.value = true;
}
watch(keeping, (command) => {
    if (command === null) return;
    edit({ command });
    keeping.value = null;
}, { immediate: true });
async function submit() {
    if (!form.value.name.trim() || !form.value.command.trim() || busy.value) return;
    busy.value = true;
    try {
        await save(editing.value ? own.value.map((c) => (c === editing.value ? form.value : c)) : [form.value, ...own.value]);
        open.value = false;
    } catch (e) {
        cli.fail(e);
    } finally {
        busy.value = false;
    }
}
const items = (c: SavedCommand): MenuItem[] => [
    { label: 'Executar', action: () => cli.launch(c.command) },
    { label: 'Escrever no terminal', action: () => cli.write(c.command) },
    { label: 'Copiar', action: () => void cli.copy(c.command, 'Comando copiado') },
    { divider: true, label: '' },
    { label: 'Guardar nos meus', action: () => edit(c), hidden: mine(c) },
    { label: 'Editar', action: () => edit(c, c), hidden: !mine(c) },
    { label: 'Subir', action: () => void save(moved(c)).catch(cli.fail), hidden: !mine(c) || own.value[0] === c },
    { label: 'Excluir', danger: true, hidden: !mine(c), action: () => cli.ask({ title: `Excluir ${c.name}?`, body: ['O comando sai da lista de todos os que usam a CLI deste servidor.'], quote: c.command, answers: [{ label: 'Excluir', danger: true, run: () => save(own.value.filter((other) => other !== c)) }] }) },
];
function moved(c: SavedCommand) {
    const list = own.value.filter((other) => other !== c);
    list.splice(own.value.indexOf(c) - 1, 0, c);
    return list;
}
</script>

<template>
    <div class="ods-cli-tray">
        <div class="ods-cli-tray-row">
            <UiSearchInput v-model="text" class="min-w-0 flex-1" placeholder="Pesquisar" label="Pesquisar nos comandos" />
            <UiButton size="sm" variant="tonal" @click="edit({})"><Plus :size="18" />Novo</UiButton>
        </div>
    </div>
    <div class="ods-cli-list">
        <section v-for="g in groups" v-show="g.items.length || (g.group === 'Guardados' && !text && loaded)" :key="g.group" :aria-label="g.group">
            <h3 class="ods-menu-label">{{ g.group }}</h3>
            <p v-if="!g.items.length" class="ods-menu-note">Guarde aqui os comandos que você mais usa.</p>
            <ul>
                <li v-for="(c, i) in g.items" :key="i" class="ods-cli-file">
                    <button type="button" class="ods-cli-file-main" @click="cli.write(c.command)">
                        <span class="min-w-0 flex-1">
                            <span class="block truncate">{{ c.name }}</span>
                            <code class="ods-list-detail truncate">{{ c.command }}</code>
                        </span>
                    </button>
                    <button v-tooltip.left="'Executar'" type="button" class="ods-icon-button" :aria-label="`Executar ${c.name}`" @click="cli.launch(c.command)"><Play :size="20" /></button>
                    <UiRowMenu :items="items(c)" :label="`Ações para ${c.name}`" />
                </li>
            </ul>
        </section>
        <p v-if="text && !groups.some((g) => g.items.length)" class="ods-menu-note" role="status">Nada encontrado para “{{ text.trim() }}”.</p>
    </div>
    <UiModal v-model:open="open" :title="editing ? 'Editar o comando' : 'Guardar um comando'" :dismissible="!busy">
        <form :id="formId" class="space-y-6" @submit.prevent="submit">
            <UiInput v-model="form.name" label="Nome" maxlength="120" required autofocus autocomplete="off" />
            <UiTextarea v-model="form.command" label="Comando" help="Onde ele muda a cada vez, escreva [[nome]]: a CLI pergunta o valor antes. Não guarde senhas aqui." :rows="4" maxlength="8000" required spellcheck="false" class="font-mono" />
        </form>
        <template #footer>
            <UiButton variant="ghost" :disabled="busy" @click="open = false">Cancelar</UiButton>
            <UiButton variant="primary" type="submit" :form="formId" :loading="busy" :disabled="!form.name.trim() || !form.command.trim()">Salvar</UiButton>
        </template>
    </UiModal>
</template>
