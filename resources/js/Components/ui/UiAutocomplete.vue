<script setup lang="ts">
import { computed, ref, useId, watch } from 'vue';
import UiField, { fieldDescription } from './UiField.vue';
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

/**
 * Campo com sugestões (o nome do destinatário em Preparar): a partir de 2 letras, `fetcher` traz as sugestões, que abrem
 * numa lista ligada ao campo (combobox com aria-controls e a opção ativa em aria-activedescendant). ↑ ↓ escolhem, Enter
 * usa, Esc fecha; `select` devolve a sugestão escolhida. `label`, `help`, `error` e `required` como nos outros campos
 * (UiField, ligados por aria-describedby); sem `id`, um é gerado. A opção ativa no mesmo realce névoa do UiSelect e do
 * UiDropdown.
 */
const props = defineProps<{ label?: string; error?: string | null; help?: string; required?: boolean; placeholder?: string; fetcher: (q: string) => Promise<Suggestion[]>; id?: string; disabled?: boolean }>();
const model = defineModel<string | null>();
const emit = defineEmits<{ select: [s: Suggestion] }>();
const items = ref<Suggestion[]>([]);
const open = ref(false);
const active = ref(-1);
const uid = useId();
const fieldId = computed(() => props.id ?? `campo-${uid}`);
const listId = computed(() => `${fieldId.value}-sugestoes`);
let timer: ReturnType<typeof setTimeout> | undefined;

const focused = ref(false);
let selectedName: string | undefined;

watch([model, focused, () => props.disabled], ([q, hasFocus, disabled], _, onCleanup) => {
    items.value = [];
    open.value = false;
    active.value = -1;
    const selected = q === selectedName;
    selectedName = undefined;
    if (!hasFocus || disabled || !q || q.length < 2 || selected) return;

    let current = true;
    onCleanup(() => {
        current = false;
        clearTimeout(timer);
    });
    timer = setTimeout(async () => {
        try {
            const suggestions = await props.fetcher(q);
            if (current && focused.value && model.value === q && !props.disabled) {
                items.value = suggestions;
                open.value = suggestions.length > 0;
            }
        } catch {
            // A digitação manual continua disponível quando a consulta falha.
        }
    }, 250);
});

function choose(s: Suggestion) {
    selectedName = s.name;
    emit('select', s);
    open.value = false;
}
function onBlur() {
    focused.value = false;
    open.value = false;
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
    } else if (e.key === 'Escape') {
        // Fecha só a lista: a janela em volta (se houver) continua aberta.
        e.stopPropagation();
        open.value = false;
    }
}
</script>

<template>
    <UiField :label="label" :error="error" :help="help" :required="required" :for="fieldId">
        <div class="relative">
            <input
                :id="fieldId"
                v-model="model"
                role="combobox"
                aria-autocomplete="list"
                :aria-expanded="open"
                :aria-required="required || undefined"
                :aria-controls="listId"
                :aria-activedescendant="open && active >= 0 ? `${listId}-${active}` : undefined"
                :aria-invalid="error ? true : undefined"
                :aria-describedby="fieldDescription(fieldId, error, help)"
                autocomplete="off"
                :placeholder="placeholder"
                :disabled="disabled"
                class="ods-field w-full border bg-surface px-3 disabled:opacity-50"
                :class="error ? 'border-danger-600' : 'border-control-edge'"
                @keydown="onKey"
                @focus="focused = true"
                @blur="onBlur"
            />
            <ul v-show="open" :id="listId" role="listbox" :aria-label="label ?? 'Sugestões'" class="ods-menu absolute z-30 mt-1 w-full overflow-hidden p-1">
                <li
                    v-for="(s, i) in items"
                    :id="`${listId}-${i}`"
                    :key="i"
                    role="option"
                    :aria-selected="i === active"
                    class="flex min-h-10 items-center gap-2 px-3 py-2 text-sm hover:bg-surface-tint"
                    :class="{ 'bg-surface-tint': i === active }"
                    @mousedown.prevent
                    @click="choose(s)"
                >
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
