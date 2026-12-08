<script setup lang="ts">
import { computed, nextTick, ref, useId, watch } from 'vue';
import { useRemoteSearch } from '@/composables/useRemoteSearch';
import { ArrowDropDown, X } from '@/icons';
import UiField, { fieldDescription } from '@/Components/ui/UiField.vue';
import UiSearchInput from '@/Components/ui/UiSearchInput.vue';
import UiSpinner from '@/Components/ui/UiSpinner.vue';
import UiSearchError from '@/Components/ui/UiSearchError.vue';

export interface PickItem {
    id: number;
    name: string;
    detail?: string | null;
}

/**
 * Escolha de uma conta (ou pessoa) com a busca no servidor, no lugar das listas que traziam todas as contas. `chip`: filtro
 * das listas (o chip do UiFilterMenu, "Conta: Todas", com a opção que limpa); `field`: campo de formulário com rótulo (a
 * escolhida fica na caixa do campo, com o X que troca). Os resultados são os itens de duas linhas do menu. O nome da
 * escolhida vem do pai (`selected`), porque a lista não é carregada inteira.
 */
const props = withDefaults(
    defineProps<{
        label: string;
        fetcher: (q: string) => Promise<PickItem[]>;
        variant?: 'chip' | 'field';
        placeholder?: string;
        /** chip: rótulo da opção que limpa o filtro (ex.: "Todas as contas"). */
        allLabel?: string;
        searchPlaceholder?: string;
        error?: string | null;
        help?: string;
        required?: boolean;
        disabled?: boolean;
        id?: string;
    }>(),
    { variant: 'chip', placeholder: 'Todas', allLabel: 'Todas', searchPlaceholder: 'Digite ao menos 2 letras', error: null, help: undefined, id: undefined },
);
const selected = defineModel<PickItem | null>('selected', { default: null });

const uid = useId();
const listId = `picker-${uid}`;
const q = ref('');
const { results, loading, failed, retry } = useRemoteSearch(q, (term) => props.fetcher(term));
const items = computed(() => results.value ?? []);
const open = ref(false);
const active = ref(-1);
const root = ref<HTMLElement>();
const trigger = ref<HTMLButtonElement>();
const field = ref<InstanceType<typeof UiSearchInput>>();
const ready = computed(() => q.value.trim().length >= 2);
/** Opções da lista: no chip com filtro ligado, a primeira limpa. */
const options = computed<(PickItem | null)[]>(() => [...(props.variant === 'chip' && selected.value ? [null] : []), ...items.value]);

watch(q, () => {
    active.value = -1;
    if (ready.value && field.value?.el === document.activeElement) open.value = true;
});

/**
 * Chip: o painel abre logo abaixo e se desloca para a esquerda quando passaria da borda da tela (cabe em 390 px). Ele
 * acompanha a rolagem (sem fixar na tela): o teclado do celular, que rola e redimensiona a página, não o fecha.
 */
const panelPos = ref<Record<string, string>>({});
function place() {
    const r = root.value?.getBoundingClientRect();
    if (!r) return;
    const width = Math.min(288, window.innerWidth - 16);
    const left = Math.max(Math.min(0, window.innerWidth - 8 - (r.left + width)), 8 - r.left);
    panelPos.value = { left: `${left}px`, width: `${width}px` };
}
async function openList() {
    if (props.disabled) return;
    if (props.variant === 'chip') place();
    open.value = true;
    await nextTick();
    field.value?.focus();
}
function closeList() {
    open.value = false;
    active.value = -1;
    nextTick(() => trigger.value?.focus());
}
function choose(item: PickItem | null) {
    selected.value = item;
    closeList();
    q.value = '';
}
function onKey(e: KeyboardEvent) {
    const n = options.value.length;
    if (e.key === 'Escape' && open.value) {
        e.stopPropagation();
        closeList();
        e.preventDefault();
    } else if ((e.key === 'ArrowDown' || e.key === 'ArrowUp') && n) {
        open.value = true;
        const step = e.key === 'ArrowDown' ? 1 : -1;
        const start = active.value < 0 && step < 0 ? 0 : active.value;
        active.value = (start + step + n) % n;
        nextTick(() => document.getElementById(`${listId}-${active.value}`)?.scrollIntoView({ block: 'nearest' }));
        e.preventDefault();
    } else if (e.key === 'Enter' && open.value) {
        e.preventDefault();
        if (n) choose(options.value[active.value >= 0 ? active.value : 0]);
    }
}
function onFocusOut(e: FocusEvent) {
    if (!root.value?.contains(e.relatedTarget as Node | null)) open.value = false;
}
const hint = computed(() => (loading.value ? null : ready.value ? (items.value.length ? null : 'Nada encontrado.') : props.searchPlaceholder));
</script>

<template>
    <!-- Filtro das listas: chip com o nome escolhido e a busca num painel logo abaixo. -->
    <div v-if="variant === 'chip'" ref="root" class="ods-filter-field relative" @focusout="onFocusOut">
        <span class="ods-filter-label">{{ label }}</span>
        <button
            type="button"
            ref="trigger"
            class="ods-filter-control ods-hit"
            :data-active="selected ? 'true' : undefined"
            :disabled="disabled"
            :aria-label="`${label}: ${selected?.name ?? placeholder}`"
            :aria-expanded="open"
            :aria-controls="listId"
            @click="open ? (open = false) : openList()"
        >
            <span class="truncate"><span class="ods-filter-name">{{ label }}: </span>{{ selected?.name ?? placeholder }}</span><span class="ods-filter-chevron"><ArrowDropDown :size="18" aria-hidden="true" /></span>
        </button>
        <div v-if="open" class="ods-menu absolute top-full z-30 mt-1" :style="panelPos">
            <UiSearchInput
                ref="field"
                v-model="q"
                class="mx-2 mb-2"
                :placeholder="searchPlaceholder"
                :label="`Buscar ${label.toLocaleLowerCase('pt-BR')}`"
                role="combobox"
                autocomplete="off"
                :aria-controls="listId"
                :aria-expanded="true"
                :aria-activedescendant="open && active >= 0 && active < options.length ? `${listId}-${active}` : undefined"
                @keydown="onKey"
            />
            <ul :id="listId" role="listbox" :aria-label="label" class="max-h-72 overflow-y-auto">
                <li
                    v-for="(o, i) in options"
                    :id="`${listId}-${i}`"
                    :key="o ? o.id : 'all'"
                    role="option"
                    :aria-selected="i === active"
                    class="ods-menu-item"
                    :class="{ 'ods-menu-item--double': o?.detail }"
                    :data-active="i === active ? 'true' : undefined"
                    @mousedown.prevent
                    @click="choose(o)"
                    @mousemove="active = i"
                >
                    <span v-if="o" class="min-w-0 flex-1">
                        <span class="block truncate">{{ o.name }}</span>
                        <span v-if="o.detail" class="ods-list-detail truncate">{{ o.detail }}</span>
                    </span>
                    <span v-else>{{ allLabel }}</span>
                </li>
            </ul>
            <p v-if="loading" role="status" class="ods-menu-note"><UiSpinner size="sm" decorative />Buscando…</p>
            <UiSearchError v-else-if="failed" @retry="field?.focus(); retry()" />
            <p v-else-if="hint" role="status" class="ods-menu-note">{{ hint }}</p>
        </div>
    </div>

    <!-- Campo de formulário: a escolhida numa caixa (com Trocar) ou a busca com a lista embaixo. -->
    <UiField v-else :label="label" :error="error" :help="help" :required="required" :for="id">
        <div v-if="selected" class="ods-field flex items-center gap-2 py-2" :aria-disabled="disabled || undefined">
            <span class="min-w-0 flex-1">
                <span class="block truncate">{{ selected.name }}</span>
                <span v-if="selected.detail" class="ods-list-detail truncate">{{ selected.detail }}</span>
            </span>
            <button v-if="!disabled" ref="trigger" type="button" class="ods-icon-button -my-2 -mr-2" :aria-label="`Trocar ${label.toLocaleLowerCase('pt-BR')}`" @click="(selected = null), openList()"><X :size="20" /></button>
        </div>
        <div v-else ref="root" class="relative" @focusout="onFocusOut">
            <UiSearchInput
                :id="id"
                ref="field"
                v-model="q"
                class="w-full"
                :placeholder="searchPlaceholder"
                :label="label"
                role="combobox"
                autocomplete="off"
                :disabled="disabled"
                :aria-required="required || undefined"
                :aria-invalid="!!error || undefined"
                :aria-describedby="id ? fieldDescription(id, error, help) : undefined"
                :aria-controls="listId"
                :aria-expanded="open && (ready || loading)"
                :aria-activedescendant="open && active >= 0 && active < options.length ? `${listId}-${active}` : undefined"
                @focus="open = true"
                @keydown="onKey"
            />
            <!-- A lista fica no fluxo (empurra o resto, como a busca de candidatos da Equipe): nada é cortado na gaveta ou na janela. -->
            <div v-if="open && (ready || loading)" class="ods-panel mt-1 py-2">
                <ul :id="listId" role="listbox" :aria-label="label" class="max-h-64 overflow-y-auto">
                    <li
                        v-for="(o, i) in items"
                        :id="`${listId}-${i}`"
                        :key="o.id"
                        role="option"
                        :aria-selected="i === active"
                        class="ods-menu-item"
                        :class="{ 'ods-menu-item--double': o.detail }"
                        :data-active="i === active ? 'true' : undefined"
                        @mousedown.prevent
                        @click="choose(o)"
                        @mousemove="active = i"
                    >
                        <span class="min-w-0 flex-1">
                            <span class="block truncate">{{ o.name }}</span>
                            <span v-if="o.detail" class="ods-list-detail truncate">{{ o.detail }}</span>
                        </span>
                    </li>
                </ul>
                <p v-if="loading" role="status" class="ods-menu-note"><UiSpinner size="sm" decorative />Buscando…</p>
                <UiSearchError v-else-if="failed" @retry="field?.focus(); retry()" />
                <p v-else-if="hint" role="status" class="ods-menu-note">{{ hint }}</p>
            </div>
        </div>
    </UiField>
</template>
