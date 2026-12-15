<script setup lang="ts">
import { computed } from 'vue';
import { RotateCcw } from '@/icons';
import UiButton from '@/Components/ui/UiButton.vue';
import UiChip from '@/Components/ui/UiChip.vue';
import UiTextarea from '@/Components/ui/UiTextarea.vue';
import WaPreview from './WaPreview.vue';
import { renderText, tag, textProblems } from './plainText';
import type { WaAction } from './types';

/**
 * Editor do texto comum de uma ação, o mesmo no QR Code e na conversa aberta da Cloud API: o texto com as variáveis
 * (clique no chip para inserir no cursor), os erros de variável, o Restaurar do texto padrão e a prévia com os valores
 * de exemplo (como o texto do SMS).
 */
const props = defineProps<{ action: WaAction; error?: string; help: string }>();
const text = defineModel<string>({ required: true });

const problems = computed(() => textProblems(text.value, props.action.text_variables, props.action.text_required));
const preview = computed(() => renderText(text.value, props.action.text_examples));
const isDefault = computed(() => text.value.trim() === (props.action.text_default ?? '').trim());

function insert(key: string) {
    const el = document.getElementById('plain-text') as HTMLTextAreaElement | null;
    const token = tag(key);
    if (!el) {
        text.value += token;
        return;
    }
    const start = el.selectionStart ?? text.value.length;
    const end = el.selectionEnd ?? start;
    text.value = text.value.slice(0, start) + token + text.value.slice(end);
    requestAnimationFrame(() => {
        el.focus();
        el.setSelectionRange(start + token.length, start + token.length);
    });
}
</script>

<template>
    <div>
        <UiTextarea id="plain-text" v-model="text" label="Texto da mensagem" :rows="8" :counter="1024" maxlength="1024" :error="error" help="*negrito*, _itálico_ e ~riscado~ como no WhatsApp. A linha em que todas as variáveis ficam vazias não sai (ex.: o prazo de um envelope sem prazo)." />
        <!-- As variáveis em chips: o clique põe no texto, e as que já estão nele ficam no contêiner do primary. -->
        <div class="mt-2 flex flex-wrap gap-2">
            <UiChip v-for="v in action.text_variables" :key="v.key" v-tooltip="v.label" :selected="problems.used.includes(v.key)" @click="insert(v.key)">{{ tag(v.key) }}</UiChip>
        </div>
        <p v-if="problems.missing.length" class="ods-error">O texto precisa ter {{ problems.missing.map(tag).join(', ') }}.</p>
        <p v-if="problems.unknown.length" class="ods-error">Variável que esta ação não oferece: {{ problems.unknown.map(tag).join(', ') }}.</p>
        <UiButton v-if="!isDefault" variant="ghost" size="sm" class="mt-2 -ml-3" @click="text = action.text_default ?? ''"><RotateCcw :size="18" />Restaurar o texto padrão</UiButton>
    </div>
    <div>
        <p class="ods-label">Prévia</p>
        <WaPreview :preview="{ header: null, body: preview, footer: null, buttons: [] }" :auth="false" compact />
        <p class="ods-help mt-1.5">{{ help }}</p>
    </div>
</template>
