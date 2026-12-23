<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { ArrowUp, Download, File as FileIcon, Folder as FolderIcon, FolderPlus, RefreshCw, Trash2, Upload, X } from '@/icons';
import UiButton from '@/Components/ui/UiButton.vue';
import UiCheckbox from '@/Components/ui/UiCheckbox.vue';
import type { MenuItem } from '@/Components/ui/UiDropdown.vue';
import UiProgress from '@/Components/ui/UiProgress.vue';
import UiRowMenu from '@/Components/ui/UiRowMenu.vue';
import UiSearchInput from '@/Components/ui/UiSearchInput.vue';
import UiSpinner from '@/Components/ui/UiSpinner.vue';
import type { FileEntry, Folder } from '@/lib/cli/protocol';
import { join, matches, parentOf, quoted, sizeOf } from '@/lib/cli/text';
import { droppedOf, hasFiles, type Transfer } from '@/lib/cli/transfers';
import { useCli } from '@/lib/cli/workspace';
import { formatDateTime } from '@/lib/format';

/** Os arquivos do servidor: a pasta do terminal em uso (ou outra), com envio, download, nova pasta, renomear e excluir. */
const cli = useCli();
const { ui, session, connection, transfers } = cli;
const files = ui.files;
const folder = ref<Folder>();
const problem = ref('');
const loading = ref(false);
const filter = ref('');
const sort = ref<'name' | 'size' | 'at'>('name');
const chosen = ref<string[]>([]);
/** Quantos aparecem: uma pasta com milhares de arquivos travaria a página. */
const PAGE = 300;
const shown = ref(PAGE);
const over = ref(false);
const picker = ref<HTMLInputElement>();
let turn = 0;

const leads = (e: FileEntry) => (e.kind === 'l' ? e.leads : e.kind) === 'd';
const entries = computed(() => {
    const order = { name: () => 0, size: (a: FileEntry, b: FileEntry) => b.size - a.size, at: (a: FileEntry, b: FileEntry) => b.at - a.at }[sort.value];
    return (folder.value?.entries ?? [])
        .filter((e) => (files.hidden || !e.name.startsWith('.')) && matches(e.name, filter.value))
        .sort((a, b) => Number(leads(b)) - Number(leads(a)) || order(a, b) || a.name.localeCompare(b.name, 'pt-BR', { numeric: true }));
});
const pathOf = (e: FileEntry) => join(folder.value!.path, e.name);
const where = computed(() => folder.value?.path ?? files.path);

async function load(path = where.value) {
    const mine = ++turn;
    loading.value = true;
    try {
        const found = await connection.request<Folder>('list', { path });
        if (mine !== turn) return;
        if (found.path !== folder.value?.path) [filter.value, shown.value, chosen.value] = ['', PAGE, []];
        folder.value = found;
        files.path = found.path;
        chosen.value = chosen.value.filter((name) => found.entries.some((e) => e.name === name));
        problem.value = '';
    } catch (e) {
        if (mine === turn) problem.value = (e as Error).message;
    } finally {
        if (mine === turn) loading.value = false;
    }
}
/** Ir a outra pasta solta a lista do terminal; voltar a acompanhar é no ⋮. */
function go(path: string) {
    files.follow = false;
    void load(path);
}
watch(() => (files.follow ? session.value?.state.folder : null), (path) => path && path !== folder.value?.path && void load(path), { immediate: true });
if (!files.follow || !session.value?.state.folder) void load(files.path);
// Um envio que terminou nesta pasta, ou a conexão que voltou: a lista se atualiza.
watch(() => transfers.list.filter((t) => t.kind === 'up' && t.state === 'done' && t.path === where.value).length, () => void load());
watch(() => connection.state.online, (online) => online && void load());

// ---------------------------------------------------------------- ações
function create() {
    const path = where.value;
    cli.ask({ title: 'Nova pasta', field: { label: 'Nome da pasta', value: '' }, answers: [{ label: 'Criar', run: (name) => connection.request('mkdir', { path, name }).then(() => load()) }] });
}
function rename(e: FileEntry) {
    const path = pathOf(e);
    cli.ask({ title: leads(e) ? 'Renomear a pasta' : 'Renomear o arquivo', field: { label: 'Nome', value: e.name }, answers: [{ label: 'Salvar', run: (name) => connection.request('rename', { path, name }).then(() => load()) }] });
}
function erase(names: string[]) {
    const paths = names.map((name) => join(where.value, name));
    cli.ask({
        title: names.length === 1 ? `Excluir ${names[0]}?` : `Excluir ${names.length} itens?`,
        body: ['Excluir é definitivo: não há lixeira no servidor. As pastas saem com tudo o que têm.'],
        quote: paths.slice(0, 20).join('\n') + (paths.length > 20 ? `\ne mais ${paths.length - 20}` : ''),
        answers: [{ label: 'Excluir', danger: true, run: () => connection.request('delete', { paths }).finally(() => load()) }],
    });
}
const download = (e: FileEntry) => transfers.download(pathOf(e), e.kind === 'f' ? e.size : null, leads(e)).catch(cli.fail);
async function downloadAll() {
    // Um por vez: cada um grande pede ao navegador onde gravar.
    for (const e of entries.value.filter((item) => chosen.value.includes(item.name))) await download(e);
    chosen.value = [];
}
let back = () => {};
function choose() {
    back = cli.chooser();
    picker.value?.click();
}
function pick() {
    const input = picker.value!;
    transfers.upload([...(input.files ?? [])], where.value);
    input.value = '';
    back();
}
function onDrop(e: DragEvent) {
    over.value = false;
    void transfers.drop(droppedOf(e.dataTransfer), where.value).catch(cli.fail).then(() => load());
}

const line: MenuItem = { divider: true, label: '' };
const items = (e: FileEntry): MenuItem[] => [
    { label: leads(e) ? 'Baixar em .tar.gz' : 'Baixar', action: () => void download(e) },
    { label: 'Abrir o terminal aqui', action: () => cli.open({ folder: pathOf(e) }), hidden: !leads(e) },
    { label: 'Editar no terminal', action: () => cli.edit(pathOf(e)), hidden: leads(e) },
    { label: 'Acompanhar no terminal', action: () => cli.open({ run: `tail -n 100 -f ${quoted(pathOf(e))}` }), hidden: leads(e) },
    line,
    { label: 'Escrever o caminho no terminal', action: () => cli.type(quoted(pathOf(e))) },
    { label: 'Copiar o caminho', action: () => void cli.copy(pathOf(e), 'Caminho copiado') },
    line,
    { label: 'Renomear', action: () => rename(e) },
    { label: 'Excluir', action: () => erase([e.name]), danger: true },
];
const more = computed<MenuItem[]>(() => [
    { label: 'Acompanhar a pasta do terminal', checked: files.follow, action: () => (files.follow = !files.follow) },
    { label: 'Mostrar os ocultos', checked: files.hidden, action: () => (files.hidden = !files.hidden) },
    line,
    { label: 'Ordenar pelo nome', checked: sort.value === 'name', action: () => (sort.value = 'name') },
    { label: 'Ordenar pelo tamanho', checked: sort.value === 'size', action: () => (sort.value = 'size') },
    { label: 'Ordenar pela data', checked: sort.value === 'at', action: () => (sort.value = 'at') },
    line,
    { label: 'Abrir o terminal aqui', action: () => cli.open({ folder: where.value }) },
    { label: 'Baixar esta pasta', action: () => void transfers.download(where.value, null, true).catch(cli.fail), hidden: where.value === '/' },
]);

// ---------------------------------------------------------------- transferências
const STATES: Record<Transfer['state'], string> = { waiting: 'Na fila', running: '', done: 'Pronto', failed: 'Falhou', canceled: 'Cancelado' };
const detail = (t: Transfer) => (t.error ?? (t.state === 'running' ? `${sizeOf(t.done)}${t.size === null ? '' : ` de ${sizeOf(t.size)}`}` : `${STATES[t.state]}${t.state === 'done' ? ` · ${sizeOf(t.done || t.size || 0)}` : ''}`));
const moving = (t: Transfer) => t.state === 'running' || t.state === 'waiting';
/** O que está a caminho vem antes, e o que falhou logo depois; de uma pasta grande, só o começo da fila aparece. */
const RANK: Record<Transfer['state'], number> = { running: 0, failed: 1, waiting: 2, done: 3, canceled: 3 };
const MOST = 100;
const queue = computed(() => [...transfers.list].sort((a, b) => RANK[a.state] - RANK[b.state]));
</script>

<template>
    <div class="ods-cli-tray">
        <form class="ods-cli-path" @submit.prevent="go(files.path)">
            <button v-tooltip.bottom="'Pasta acima'" type="button" class="ods-icon-button" aria-label="Pasta acima" :disabled="where === '/'" @click="go(parentOf(where))"><ArrowUp :size="20" /></button>
            <input v-model="files.path" type="text" class="ods-field ods-field--sm min-w-0 flex-1" aria-label="Pasta" autocomplete="off" spellcheck="false" />
            <button v-tooltip.bottom="'Atualizar'" type="button" class="ods-icon-button" aria-label="Atualizar" @click="load()"><RefreshCw :size="20" /></button>
            <UiRowMenu :items="more" label="Opções da lista" />
        </form>
        <div v-if="!chosen.length" class="ods-cli-tray-row">
            <UiSearchInput v-model="filter" class="min-w-0 flex-1" placeholder="Filtrar" label="Filtrar os arquivos" />
            <UiButton size="sm" variant="tonal" @click="choose"><Upload :size="18" />Enviar</UiButton>
            <button v-tooltip.bottom="'Nova pasta'" type="button" class="ods-icon-button" aria-label="Nova pasta" @click="create"><FolderPlus :size="20" /></button>
            <input ref="picker" type="file" multiple hidden @change="pick" @cancel="back()" />
        </div>
        <div v-else class="ods-cli-tray-row" role="status">
            <button type="button" class="ods-icon-button" aria-label="Limpar a seleção" @click="chosen = []"><X :size="20" /></button>
            <span class="min-w-0 flex-1">{{ chosen.length === 1 ? '1 selecionado' : `${chosen.length} selecionados` }}</span>
            <UiButton size="sm" variant="text" @click="downloadAll"><Download :size="18" />Baixar</UiButton>
            <UiButton size="sm" variant="secondary-danger" @click="erase(chosen)"><Trash2 :size="18" />Excluir</UiButton>
        </div>
    </div>
    <div class="ods-cli-list" :data-over="over || undefined" @dragover.prevent="over = hasFiles($event.dataTransfer)" @dragleave="over = false" @drop.prevent.stop="onDrop">
        <p v-if="problem" role="alert" class="ods-menu-note">{{ problem }}</p>
        <p v-else-if="!folder" class="ods-menu-note"><UiSpinner size="sm" decorative />Abrindo a pasta…</p>
        <p v-else-if="!entries.length && !loading" class="ods-menu-note">{{ filter ? 'Nada com este nome nesta pasta.' : folder.entries.length ? 'Só arquivos ocultos.' : 'Pasta vazia. Solte arquivos aqui para enviar.' }}</p>
        <ul v-if="folder && !problem">
            <li v-for="e in entries.slice(0, shown)" :key="e.name" class="ods-cli-file" :data-selected="chosen.includes(e.name) || undefined">
                <UiCheckbox v-model="chosen" :value="e.name" :aria-label="`Selecionar ${e.name}`" />
                <button type="button" class="ods-cli-file-main" @click="leads(e) ? go(pathOf(e)) : (chosen = chosen.includes(e.name) ? chosen.filter((n) => n !== e.name) : [...chosen, e.name])">
                    <component :is="leads(e) ? FolderIcon : FileIcon" :size="20" aria-hidden="true" />
                    <span class="min-w-0 flex-1">
                        <span class="block truncate">{{ e.name }}<template v-if="e.to"> → {{ e.to }}</template></span>
                        <span class="ods-list-detail truncate">{{ leads(e) ? '' : `${sizeOf(e.size)} · ` }}{{ formatDateTime(new Date(e.at * 1000).toISOString()) }} · {{ e.owner }} · {{ e.mode }}</span>
                    </span>
                </button>
                <UiRowMenu :items="items(e)" :label="`Ações para ${e.name}`" />
            </li>
        </ul>
        <UiButton v-if="entries.length > shown" size="sm" variant="text" class="m-2" @click="shown += PAGE">Mostrar mais ({{ entries.length - shown }})</UiButton>
        <p v-if="folder && folder.total > folder.entries.length" class="ods-menu-note">A pasta tem {{ folder.total.toLocaleString('pt-BR') }} itens: aqui estão os primeiros {{ folder.entries.length.toLocaleString('pt-BR') }}. Use o terminal para os demais.</p>
    </div>
    <section v-if="transfers.list.length" class="ods-cli-transfers" aria-label="Transferências">
        <header class="ods-menu-label">Transferências<UiButton v-if="transfers.list.some((t) => !moving(t))" size="sm" variant="text" @click="transfers.clear()">Limpar</UiButton></header>
        <ul>
            <li v-for="t in queue.slice(0, MOST)" :key="t.id" class="ods-cli-transfer">
                <component :is="t.kind === 'up' ? Upload : Download" :size="20" aria-hidden="true" />
                <div class="min-w-0 flex-1">
                    <span class="block truncate">{{ t.name }}</span>
                    <UiProgress v-if="moving(t)" size="sm" class="my-1" :value="t.size ? (100 * t.done) / t.size : 0" :indeterminate="t.state === 'running' && t.size === null" :label="`Progresso de ${t.name}`" />
                    <span class="ods-list-detail" :class="{ 'text-danger-600': t.state === 'failed' }">{{ detail(t) }}</span>
                </div>
                <button v-if="moving(t)" type="button" class="ods-icon-button" :aria-label="`Cancelar ${t.name}`" @click="transfers.cancel(t.id)"><X :size="20" /></button>
                <button v-else-if="t.state !== 'done'" v-tooltip.left="'Tentar de novo'" type="button" class="ods-icon-button" :aria-label="`Tentar de novo: ${t.name}`" @click="transfers.retry(t.id)"><RefreshCw :size="20" /></button>
            </li>
        </ul>
        <p v-if="queue.length > MOST" class="ods-menu-note">E mais {{ (queue.length - MOST).toLocaleString('pt-BR') }}.</p>
    </section>
</template>
