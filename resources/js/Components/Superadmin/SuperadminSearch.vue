<script setup lang="ts">
import { nextTick, computed, onBeforeUnmount, onMounted, ref, watch, type Component } from 'vue';
import { router } from '@inertiajs/vue3';
import { Building2, Headset, Mail, Receipt, UserRound } from '@/icons';
import UiSearchInput from '@/Components/ui/UiSearchInput.vue';
import UiSpinner from '@/Components/ui/UiSpinner.vue';
import { http } from '@/lib/http';
import { useRemoteSearch } from '@/composables/useRemoteSearch';
import UiSearchError from '@/Components/ui/UiSearchError.vue';

interface Hit {
    id: string | number;
    title: string;
    subtitle?: string | null;
    url: string;
}
type Kind = 'accounts' | 'users' | 'payments' | 'envelopes' | 'conversations';
type Results = Record<Kind, Hit[]>;

/**
 * Busca global do Superadmin (cabeçalho, Ctrl/⌘+K), no comportamento da busca do app (GlobalSearch): grupos conforme os
 * módulos de quem busca, setas e Enter, Esc fecha. CPF, CNPJ e celular valem com ou sem pontuação.
 */
const props = defineProps<{ autofocus?: boolean }>();
const GROUPS: { key: Kind; label: string; icon: Component }[] = [
    // "Contas" (e não "Clientes"): Clientes é a página com as duas abas, e os usuários vêm no grupo seguinte.
    { key: 'accounts', label: 'Contas', icon: Building2 },
    { key: 'users', label: 'Usuários', icon: UserRound },
    { key: 'payments', label: 'Cobranças', icon: Receipt },
    { key: 'envelopes', label: 'Envelopes', icon: Mail },
    { key: 'conversations', label: 'Conversas', icon: Headset },
];
const q = ref('');
const { results, loading, failed, retry } = useRemoteSearch(q, (term) => http<Results>(route('superadmin.search', { q: term })));
const open = ref(false);
const active = ref(-1);
const field = ref<InstanceType<typeof UiSearchInput>>();
const root = ref<HTMLElement>();
const ready = computed(() => q.value.trim().length >= 2);
const isMac = typeof navigator !== 'undefined' && /Mac|iPhone|iPad/.test(navigator.platform || navigator.userAgent);
const shortcut = isMac ? '⌘K' : 'Ctrl+K';

const groups = computed(() => (results.value ? GROUPS.map((g) => ({ ...g, hits: results.value![g.key] ?? [] })).filter((g) => g.hits.length) : []));
const flat = computed(() => groups.value.flatMap((g) => g.hits));
const indexOf = (h: Hit) => flat.value.indexOf(h);
const showPanel = computed(() => open.value && ready.value);

watch(q, () => {
    active.value = -1;
    open.value = ready.value;
});

function go(url: string) {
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
        const hit = flat.value[active.value] ?? (ready.value ? flat.value[0] : undefined);
        if (hit) {
            go(hit.url);
            e.preventDefault();
        }
    }
}
// Ctrl/⌘+K: foca a busca de qualquer lugar (também com outro campo em foco, como nos editores).
const emit = defineEmits<{ shortcut: [] }>();
function onGlobalKey(e: KeyboardEvent) {
    if (e.key.toLowerCase() !== 'k' || !(e.ctrlKey || e.metaKey) || e.altKey || e.shiftKey || e.defaultPrevented) return;
    if (document.querySelector('[role="dialog"][aria-modal="true"]')) return;
    e.preventDefault();
    emit('shortcut');
    nextTick(() => field.value?.focus());
    open.value = true;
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
defineExpose({ focus: () => field.value?.focus() });
</script>

<template>
    <div ref="root" class="relative w-[340px] max-w-full" @focusout="onFocusOut">
        <UiSearchInput
            ref="field"
            v-model="q"
            class="w-full"
            :placeholder="`Buscar no Superadmin (${shortcut})`"
            label="Buscar clientes, usuários, cobranças, envelopes e conversas"
            role="combobox"
            autocomplete="off"
            aria-controls="busca-superadmin"
            aria-autocomplete="list"
            :aria-expanded="showPanel"
            :aria-activedescendant="active >= 0 ? `busca-superadmin-${active}` : undefined"
            aria-keyshortcuts="Control+K Meta+K"
            @keydown="onKey"
            @focus="open = true"
        />
        <div v-if="showPanel" id="busca-superadmin" role="listbox" class="absolute inset-x-0 z-40 mt-1 ods-menu max-h-[70vh] overflow-y-auto p-1 md:right-auto md:w-[480px]">
            <div v-if="loading && !results" role="status" class="flex items-center gap-2 px-3 py-3 text-sm text-on-surface-variant"><UiSpinner size="sm" decorative />Pesquisando…</div>
            <UiSearchError v-else-if="failed" @retry="field?.focus(); retry()" />
            <p v-else-if="!groups.length && !loading" role="status" class="px-3 py-3 text-sm text-on-surface-variant">Nada encontrado para “{{ q.trim() }}”. Busque pelo nome, e-mail, CPF ou CNPJ, celular, ID do Asaas ou do envelope.</p>
            <div v-for="g in groups" :key="g.key" role="group" :aria-label="g.label" class="py-1">
                <p class="px-3 pt-1 pb-1 text-sm font-medium text-on-surface-variant">{{ g.label }}</p>
                <div
                    v-for="h in g.hits"
                    :id="`busca-superadmin-${indexOf(h)}`"
                    :key="`${g.key}-${h.id}`"
                    role="option"
                    :aria-selected="indexOf(h) === active"
                    class="ods-menu-item hover:bg-surface-container-high"
                    :class="{ 'bg-surface-container-high': indexOf(h) === active }"
                    @mousedown.prevent
                    @click="go(h.url)"
                    @mousemove="active = indexOf(h)"
                >
                    <component :is="g.icon" :size="20" class="shrink-0 text-on-surface-variant" aria-hidden="true" />
                    <span class="min-w-0 flex-1">
                        <span class="block truncate text-sm text-on-surface">{{ h.title }}</span>
                        <span v-if="h.subtitle" class="block truncate text-xs text-on-surface-variant">{{ h.subtitle }}</span>
                    </span>
                </div>
            </div>
        </div>
    </div>
</template>
