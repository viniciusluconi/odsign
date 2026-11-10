<script setup lang="ts">
import { ref, watch } from 'vue';
import UiField from './UiField.vue';

export interface Suggestion {
    name: string;
    email: string;
}

const props = defineProps<{ label?: string; error?: string | null; required?: boolean; placeholder?: string; fetcher: (q: string) => Promise<Suggestion[]>; id?: string }>();
const model = defineModel<string | null>();
const emit = defineEmits<{ select: [s: Suggestion] }>();
const items = ref<Suggestion[]>([]);
const open = ref(false);
const active = ref(-1);
let timer: ReturnType<typeof setTimeout> | undefined;

watch(model, (q) => {
    clearTimeout(timer);
    if (!q || q.length < 2) {
        items.value = [];
        return;
    }
    timer = setTimeout(async () => {
        try {
            items.value = await props.fetcher(q);
            open.value = items.value.length > 0;
            active.value = -1;
        } catch {
            items.value = [];
        }
    }, 250);
});

function choose(s: Suggestion) {
    emit('select', s);
    open.value = false;
}
function onBlur() {
    setTimeout(() => (open.value = false), 150);
}
function onKey(e: KeyboardEvent) {
    if (!open.value) return;
    if (e.key === 'ArrowDown') {
        active.value = Math.min(items.value.length - 1, active.value + 1);
        e.preventDefault();
    } else if (e.key === 'ArrowUp') {
        active.value = Math.max(0, active.value - 1);
        e.preventDefault();
    } else if (e.key === 'Enter' && active.value >= 0) {
        choose(items.value[active.value]);
        e.preventDefault();
    } else if (e.key === 'Escape') open.value = false;
}
</script>

<template>
    <UiField :label="label" :error="error" :required="required" :for="id">
        <div class="relative">
            <input
                :id="id"
                v-model="model"
                role="combobox"
                :aria-expanded="open"
                autocomplete="off"
                :placeholder="placeholder"
                class="h-10 w-full rounded-sm border bg-white px-3 focus:border-accent-600 focus:outline-none focus:ring-2 focus:ring-accent-100"
                :class="error ? 'border-danger-600' : 'border-ink-500'"
                @keydown="onKey"
                @blur="onBlur"
            />
            <ul v-if="open" role="listbox" class="absolute z-30 mt-1 w-full overflow-hidden rounded-sm border border-ink-100 bg-white py-1 shadow-menu">
                <li v-for="(s, i) in items" :key="s.email" role="option" :aria-selected="i === active" class="cursor-pointer px-3 py-2 text-sm hover:bg-ink-050" :class="{ 'bg-ink-050': i === active }" @mousedown.prevent="choose(s)">
                    <span class="font-medium">{{ s.name }}</span> <span class="text-ink-700">{{ s.email }}</span>
                </li>
            </ul>
        </div>
    </UiField>
</template>
