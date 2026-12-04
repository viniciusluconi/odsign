<script setup lang="ts">
import { nextTick, computed, onBeforeUnmount, onMounted, ref, watch, type Component } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import { LayoutTemplate, Mail, UserRound, X } from '@/icons';
import UiSearchInput from '@/Components/ui/UiSearchInput.vue';
import UiSpinner from '@/Components/ui/UiSpinner.vue';
import UiStatus from '@/Components/ui/UiStatus.vue';
import { http } from '@/lib/http';
import { useRemoteSearch } from '@/composables/useRemoteSearch';
import UiSearchError from '@/Components/ui/UiSearchError.vue';
import { useFeature } from '@/composables/useFeature';

interface Hit {
    id: string | number;
    title: string;
    subtitle?: string | null;
    status?: string;
    status_label?: string;
    url: string;
}
type Kind = 'envelopes' | 'templates' | 'contacts';
type Results = Record<Kind, Hit[]>;
interface Recent extends Hit {
    kind: Kind;
}
interface Group {
    key: Kind | 'recent';
    label: string;
    hits: Hit[];
    all?: string;
}

const icons: Record<Kind, Component> = { envelopes: Mail, templates: LayoutTemplate, contacts: UserRound };
const features: Record<Kind, string | null> = { envelopes: null, templates: 'templates', contacts: 'contacts' };

/** autofocus: foca o campo ao aparecer (busca do celular, aberta pelo botão do cabeçalho). */
const props = defineProps<{ autofocus?: boolean }>();
const q = ref('');
const { results, loading, failed, retry } = useRemoteSearch(q, (term) => http<Results>(route('search', { q: term })));
const open = ref(false);
const active = ref(-1);
const field = ref<InstanceType<typeof UiSearchInput>>();
const root = ref<HTMLElement>();
const page = usePage();
const { has } = useFeature();
const ready = computed(() => q.value.trim().length >= 2);

// Recentes: os itens que o usuário abriu pela busca (não o texto digitado), guardados só neste navegador.
const MAX_RECENT = 6;
const storageKey = computed(() => `odsign:busca-recente:${page.props.auth.user?.id ?? 0}`);
const recent = ref<Recent[]>(loadRecent());
function loadRecent(): Recent[] {
    try {
        const list = JSON.parse(localStorage.getItem(storageKey.value) ?? '[]');
        return Array.isArray(list) ? list.filter((r) => r && r.kind in icons && r.url && r.title) : [];
    } catch {
        return [];
    }
}
function saveRecent(list: Recent[]) {
    recent.value = list;
    try {
        localStorage.setItem(storageKey.value, JSON.stringify(list));
    } catch {
        // armazenamento indisponível (aba privada, bloqueio): os recentes ficam só nesta página
    }
}
function remember(kind: Kind, h: Hit) {
    const item: Recent = { kind, id: h.id, title: h.title, subtitle: h.subtitle ?? null, url: h.url };
    saveRecent([item, ...recent.value.filter((r) => !(r.kind === kind && r.id === h.id))].slice(0, MAX_RECENT));
}
function forget(r: Recent) {
    saveRecent(recent.value.filter((x) => x !== r));
    field.value?.focus();
}
const visibleRecent = computed(() => recent.value.filter((r) => !features[r.kind] || has(features[r.kind]!)));

const groups = computed<Group[]>(() => {
    if (!ready.value) return visibleRecent.value.length ? [{ key: 'recent', label: 'Recentes', hits: visibleRecent.value }] : [];
    const r = results.value;
    if (!r) return [];
    const s = q.value.trim();
    return (
        [
            { key: 'envelopes', label: 'Envelopes', hits: r.envelopes, all: route('envelopes.index', { q: s, date: 'all' }) },
            { key: 'templates', label: 'Modelos', hits: r.templates, all: route('templates.index', { q: s }) },
            { key: 'contacts', label: 'Contatos', hits: r.contacts, all: route('contacts.index', { q: s }) },
        ] as Group[]
    ).filter((g) => g.hits.length);
});
const flat = computed(() => groups.value.flatMap((g) => g.hits.map((h) => ({ hit: h, kind: g.key === 'recent' ? (h as Recent).kind : g.key }))));
const indexOf = (h: Hit) => flat.value.findIndex((f) => f.hit === h);
const kindOf = (g: Group, h: Hit): Kind => (g.key === 'recent' ? (h as Recent).kind : g.key);
const showPanel = computed(() => open.value && (ready.value || visibleRecent.value.length > 0));

watch(q, () => {
    active.value = -1;
    if (ready.value) open.value = true;
});

function go(url: string, kind?: Kind, hit?: Hit) {
    if (kind && hit) remember(kind, hit);
    open.value = false;
    q.value = '';
    field.value?.blur();
    router.visit(url);
}

function onKey(e: KeyboardEvent) {
    if (e.key === 'Escape') {
        if (showPanel.value) open.value = false;
        else field.value?.blur();
        e.preventDefault();
        return;
    }
    open.value = true;
    const n = flat.value.length;
    if (e.key === 'ArrowDown' && n) {
        active.value = (active.value + 1) % n;
        e.preventDefault();
    } else if (e.key === 'ArrowUp' && n) {
        active.value = active.value <= 0 ? n - 1 : active.value - 1;
        e.preventDefault();
    } else if (e.key === 'Enter') {
        const item = flat.value[active.value] ?? (ready.value ? flat.value[0] : undefined);
        if (item) {
            go(item.hit.url, item.kind, item.hit);
            e.preventDefault();
        }
    } else if (e.key === 'Delete' && !ready.value && active.value >= 0) {
        // Teclado: Delete tira o recente ativo (o ✕ da linha fica fora do Tab, dentro da lista).
        const item = flat.value[active.value];
        if (item) {
            forget(item.hit as Recent);
            active.value = Math.min(active.value, flat.value.length - 1);
            e.preventDefault();
        }
    }
}

// Atalho "/": foca a busca, exceto quando o usuário já está digitando em outro campo.
const emit = defineEmits<{ shortcut: [] }>();
function onGlobalKey(e: KeyboardEvent) {
    if (e.key !== '/' || e.ctrlKey || e.metaKey || e.altKey || e.defaultPrevented) return;
    const t = e.target as HTMLElement | null;
    if (t && (t.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(t.tagName))) return;
    if (document.querySelector('[role="dialog"][aria-modal="true"]')) return;
    e.preventDefault();
    emit('shortcut');
    nextTick(() => field.value?.focus());
}
function onFocusOut(e: FocusEvent) {
    if (!root.value?.contains(e.relatedTarget as Node | null)) open.value = false;
}
onMounted(() => {
    window.addEventListener('keydown', onGlobalKey);
    if (props.autofocus) field.value?.focus();
});
onBeforeUnmount(() => {
    window.removeEventListener('keydown', onGlobalKey);
});
</script>

<template>
    <div ref="root" class="relative w-[340px] max-w-full" @focusout="onFocusOut">
        <UiSearchInput
            ref="field"
            v-model="q"
            class="w-full"
            placeholder="Digite / para pesquisar"
            label="Pesquisar envelopes, modelos e contatos"
            role="combobox"
            autocomplete="off"
            aria-controls="busca-global"
            aria-autocomplete="list"
            :aria-expanded="showPanel"
            :aria-activedescendant="active >= 0 ? `busca-global-${active}` : undefined"
            aria-keyshortcuts="/"
            @keydown="onKey"
            @focus="open = true"
        />
        <!-- Do tablet para cima, o painel é mais largo que o campo: o nome do envelope cabe ao lado da situação. -->
        <div v-if="showPanel" id="busca-global" role="listbox" class="absolute inset-x-0 z-40 mt-1 ods-menu max-h-[70vh] overflow-y-auto p-1 md:right-auto md:w-[480px]">
            <div v-if="ready && loading && !results" role="status" class="flex items-center gap-2 px-3 py-3 text-sm text-on-surface-variant"><UiSpinner size="sm" decorative />Pesquisando…</div>
            <UiSearchError v-else-if="failed" @retry="field?.focus(); retry()" />
            <p v-else-if="ready && !groups.length && !loading" role="status" class="px-3 py-3 text-sm text-on-surface-variant">Nenhum resultado para “{{ q.trim() }}”.</p>
            <div v-for="g in groups" :key="g.key" role="group" :aria-label="g.label" class="py-1">
                <div class="flex items-center justify-between px-3 pt-1 pb-1">
                    <span class="text-sm font-semibold text-on-surface-variant">{{ g.label }}</span>
                    <a v-if="g.all" :href="g.all" tabindex="-1" class="text-xs text-accent-600 hover:underline" @click.prevent="go(g.all)">Ver todos</a>
                </div>
                <div
                    v-for="h in g.hits"
                    :id="`busca-global-${indexOf(h)}`"
                    :key="`${g.key}-${h.id}`"
                    role="option"
                    :aria-selected="indexOf(h) === active"
                    :aria-keyshortcuts="g.key === 'recent' ? 'Delete' : undefined"
                    class="group ods-menu-item hover:bg-surface-container-high"
                    :class="{ 'bg-surface-container-high': indexOf(h) === active }"
                    @mousedown.prevent
                    @click="go(h.url, kindOf(g, h), h)"
                    @mousemove="active = indexOf(h)"
                >
                    <component :is="icons[kindOf(g, h)]" :size="20" class="shrink-0 text-on-surface-variant" aria-hidden="true" />
                    <span class="min-w-0 flex-1">
                        <span class="block truncate text-sm text-on-surface">{{ h.title }}</span>
                        <span v-if="h.subtitle" class="block truncate text-xs text-on-surface-variant">{{ h.subtitle }}</span>
                    </span>
                    <UiStatus v-if="h.status" :status="h.status" :label="h.status_label ?? ''" class="shrink-0" />
                    <button
                        v-if="g.key === 'recent'"
                        type="button"
                        tabindex="-1"
                        class="ods-hit shrink-0 rounded-full p-1 text-on-surface-variant hover:bg-surface-container-highest hover:text-on-surface"
                        :aria-label="`Remover ${h.title} dos recentes`"
                        @mousedown.prevent.stop
                        @click.stop="forget(h as Recent)"
                    >
                        <X :size="16" />
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>
