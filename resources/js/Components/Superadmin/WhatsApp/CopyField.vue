<script setup lang="ts">
import { ref } from 'vue';
import { Check, Copy } from '@lucide/vue';

/** Valor para copiar (URL do webhook, token de verificação...), no mesmo estilo do card do webhook do Asaas. */
const props = defineProps<{ label: string; value: string | null; mono?: boolean }>();
const copied = ref(false);
function copy() {
    if (!props.value) return;
    navigator.clipboard?.writeText(props.value);
    copied.value = true;
    setTimeout(() => (copied.value = false), 1500);
}
</script>

<template>
    <div>
        <p class="mb-1 text-xs text-ink-700">{{ label }}</p>
        <div class="flex items-center gap-2 rounded-sm border border-ink-100 bg-surface-muted px-3 py-2">
            <code class="min-w-0 flex-1 truncate text-xs" :class="{ 'font-mono': mono }" v-tooltip.truncated="value ?? ''">{{ value || '—' }}</code>
            <button type="button" class="shrink-0 rounded-sm p-1 hover:bg-ink-050 disabled:opacity-30" :disabled="!value" :aria-label="`Copiar ${label.toLowerCase()}`" @click="copy">
                <Check v-if="copied" :size="16" class="text-success-600" /><Copy v-else :size="16" />
            </button>
        </div>
    </div>
</template>
