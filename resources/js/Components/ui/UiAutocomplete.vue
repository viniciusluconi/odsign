<script setup lang="ts">
import { computed, nextTick, ref, useId, watch } from 'vue';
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
 * usa, Esc fecha; `select` devolve a sugestão escolhida. Cada uma em duas linhas: o nome e, embaixo, o e-mail e o
 * celular, que distinguem as pessoas de mesmo nome. `label`, `help`, `error` e `required` como nos outros campos
 * (UiField, ligados por aria-describedby); sem `id`, um é gerado. A lista é o menu do Material 3, com a opção ativa na
 * camada de estado, como no UiSelect, e rola quando não cabe.
 */
const props = defineProps<{ label?: string; error?: string | null; help?: string; required?: boolean; placeholder?: string; fetcher: (q: string) => Promise<Suggestion[]>; id?: string; disabled?: boolean }>();
const model = defineModel<string | null>();
const emit = defineEmits<{ select: [s: Suggestion] }>();
const items = ref<Suggestion[]>([]);
const open = ref(false);
const active = ref(-1);
const list = ref<HTMLElement | null>(null);
const details = (s: Suggestion) => [s.email, formatPhone(s.phone)].filter(Boolean).join(' · ');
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
watch(active, (i) => {
    if (i >= 0) void nextTick(() => list.value?.children[i]?.scrollIntoView({ block: 'nearest' }));
});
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
                :required="required"
                :aria-controls="listId"
                :aria-activedescendant="open && active >= 0 ? `${listId}-${active}` : undefined"
                :aria-invalid="error ? true : undefined"
                :aria-describedby="fieldDescription(fieldId, error, help)"
                autocomplete="off"
                :placeholder="placeholder"
                :disabled="disabled"
                class="ods-field w-full"
                @keydown="onKey"
                @focus="focused = true"
                @blur="onBlur"
            />
            <ul v-show="open" :id="listId" ref="list" role="listbox" :aria-label="label ?? 'Sugestões'" class="ods-menu absolute z-30 mt-1 max-h-72 w-full overflow-y-auto" @mousedown.prevent>
                <li
                    v-for="(s, i) in items"
                    :id="`${listId}-${i}`"
                    :key="i"
                    role="option"
                    :aria-selected="i === active"
                    class="ods-menu-item ods-menu-item--double"
                    :data-active="i === active ? 'true' : undefined"
                    @click="choose(s)"
                >
                    <span class="min-w-0 flex-1">
                        <span class="block truncate">{{ s.name }}</span>
                        <span v-if="details(s)" class="ods-list-detail truncate">{{ details(s) }}</span>
                    </span>
                    <!-- De onde vem a sugestão: a agenda de contatos da conta ou um envio recente de quem prepara. -->
                    <span class="ods-menu-secondary">{{ s.contact_id ? 'Contato' : 'Envio recente' }}</span>
                </li>
            </ul>
        </div>
    </UiField>
</template>
