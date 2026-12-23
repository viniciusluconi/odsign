<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue';
import { Check } from '@/icons';
import UiModal from '@/Components/ui/UiModal.vue';
import UiSearchInput from '@/Components/ui/UiSearchInput.vue';
import type { Action } from '@/lib/cli/actions';
import { hintOf } from '@/lib/cli/shortcuts';
import { matches } from '@/lib/cli/text';
import { useCli } from '@/lib/cli/workspace';

/** Todas as ações da CLI numa busca só (Ctrl+Shift+P), com o atalho de cada uma. */
const { ui, actions } = useCli();
const text = ref('');
const active = ref(0);
const field = ref<InstanceType<typeof UiSearchInput>>();
const found = computed(() => [...actions.tabs.value, ...actions.shown.value.filter((a) => a.key !== 'app.palette'), ...(text.value.trim() ? actions.themes.value : [])].filter((a) => matches(`${a.label} ${a.group} ${a.words ?? ''}`, text.value)));
const groups = computed(() => [...new Set(found.value.map((a) => a.group))].map((group) => ({ group, list: found.value.filter((a) => a.group === group) })));
const order = computed(() => groups.value.flatMap((g) => g.list));

watch(() => ui.palette, (open) => {
    if (open) {
        text.value = '';
        active.value = 0;
        void nextTick(() => field.value?.focus());
    }
});
watch(text, () => (active.value = 0));

function run(action?: Action) {
    if (!action) return;
    ui.palette = false;
    void nextTick(() => actions.start(action));
}
function onKey(e: KeyboardEvent) {
    const step = { ArrowDown: 1, ArrowUp: -1, PageDown: 8, PageUp: -8 }[e.key];
    if (e.key === 'Enter') run(order.value[active.value]);
    else if (step && order.value.length) {
        const to = active.value + step;
        active.value = Math.abs(step) > 1 ? Math.max(0, Math.min(order.value.length - 1, to)) : (to + order.value.length) % order.value.length;
        void nextTick(() => document.getElementById(`cli-acao-${active.value}`)?.scrollIntoView({ block: 'nearest' }));
    } else return;
    e.preventDefault();
}
</script>

<template>
    <UiModal v-model:open="ui.palette" title="Todas as ações" size="md">
        <UiSearchInput
            ref="field"
            v-model="text"
            placeholder="O que você quer fazer?"
            label="Buscar uma ação"
            role="combobox"
            autocomplete="off"
            aria-controls="cli-acoes"
            aria-expanded="true"
            aria-autocomplete="list"
            :aria-activedescendant="order.length ? `cli-acao-${active}` : undefined"
            @keydown="onKey"
        />
        <div id="cli-acoes" role="listbox" aria-label="Ações" class="ods-cli-palette">
            <p v-if="!order.length" role="status" class="ods-menu-note">Nada encontrado para “{{ text.trim() }}”.</p>
            <div v-for="g in groups" :key="g.group" role="group" :aria-label="g.group">
                <p class="ods-menu-label">{{ g.group }}</p>
                <div
                    v-for="a in g.list"
                    :id="`cli-acao-${order.indexOf(a)}`"
                    :key="a.key"
                    role="option"
                    class="ods-menu-item"
                    :aria-selected="order.indexOf(a) === active"
                    :data-active="order.indexOf(a) === active ? 'true' : undefined"
                    @mousedown.prevent
                    @mousemove="active = order.indexOf(a)"
                    @click="run(a)"
                >
                    <component :is="a.icon" :size="20" aria-hidden="true" />
                    <span class="min-w-0 truncate">{{ a.label }}</span>
                    <span class="ods-menu-secondary"><template v-if="a.on?.()"><Check :size="16" class="inline" aria-hidden="true" /> Ligado </template>{{ hintOf(a.key) }}</span>
                </div>
            </div>
        </div>
    </UiModal>
</template>
