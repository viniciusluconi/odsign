<script setup lang="ts">
import { ref, watch } from 'vue';
import UiField from './UiField.vue';
import { formatPhone } from '@/lib/phone';

/** Sugestão de destinatário: contato da agenda da conta (com contact_id) ou pessoa de um envio recente. */
export interface Suggestion {
    name: string;
    email: string | null;
    /** Celular do contato, só dígitos com o DDI. */
    phone?: string | null;
    /** Contato da agenda (null: pessoa de um envio recente, que não está nos contatos). */
    contact_id?: number | null;
}

const props = defineProps<{ label?: string; error?: string | null; required?: boolean; placeholder?: string; fetcher: (q: string) => Promise<Suggestion[]>; id?: string; disabled?: boolean }>();
const model = defineModel<string | null>();
const emit = defineEmits<{ select: [s: Suggestion] }>();
const items = ref<Suggestion[]>([]);
const open = ref(false);
const active = ref(-1);
let timer: ReturnType<typeof setTimeout> | undefined;

watch(model, (q) => {
    clearTimeout(timer);
    if (!q || q.length < 2 || props.disabled) {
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
                :disabled="disabled"
                class="h-10 w-full rounded-md border bg-white px-3 disabled:opacity-50"
                :class="error ? 'border-danger-600' : 'border-ink-500'"
                @keydown="onKey"
                @blur="onBlur"
            />
            <ul v-if="open" role="listbox" class="absolute z-30 mt-1 w-full overflow-hidden rounded-sm border border-ink-100 bg-white py-1 shadow-menu">
                <li v-for="(s, i) in items" :key="i" role="option" :aria-selected="i === active" class="flex cursor-pointer items-baseline gap-2 px-3 py-2 text-sm hover:bg-ink-050" :class="{ 'bg-ink-050': i === active }" @mousedown.prevent="choose(s)">
                    <span class="min-w-0 flex-1 truncate">
                        <span class="font-medium">{{ s.name }}</span> <span class="text-ink-700">{{ s.email || formatPhone(s.phone) }}</span>
                    </span>
                    <!-- De onde vem a sugestão: a agenda de contatos da conta ou um envio recente de quem prepara. -->
                    <span class="shrink-0 text-xs text-ink-700">{{ s.contact_id ? 'Contato' : 'Envio recente' }}</span>
                </li>
            </ul>
        </div>
    </UiField>
</template>
