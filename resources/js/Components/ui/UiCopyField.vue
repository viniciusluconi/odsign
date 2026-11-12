<script setup lang="ts">
import { Copy } from '@/icons';
import { copyText } from '@/lib/clipboard';
import UiButton from './UiButton.vue';

/**
 * Valor para copiar (token, segredo, endereço da API): texto em fonte monoespaçada, quebrando onde precisar, e o botão
 * Copiar, que confirma no toast. `what` é o nome do valor na confirmação ("Token" → "Token copiado."). `compact` deixa
 * só o ícone (com dica), para caber em quadros estreitos.
 */
defineProps<{ value: string; what: string; label?: string; compact?: boolean }>();
</script>

<template>
    <div>
        <p v-if="label" class="ods-label">{{ label }}</p>
        <div class="flex items-center gap-2 rounded-sm border border-ink-100 bg-white py-1 pr-1 pl-3">
            <code class="min-w-0 flex-1 font-mono text-xs break-all text-ink-900">{{ value }}</code>
            <UiButton v-if="compact" v-tooltip="'Copiar'" size="sm" variant="ghost" icon class="shrink-0" :aria-label="`Copiar ${what.toLowerCase()}`" @click="copyText(value, what)"><Copy :size="18" /></UiButton>
            <UiButton v-else size="sm" variant="ghost" class="shrink-0" :aria-label="`Copiar ${what.toLowerCase()}`" @click="copyText(value, what)"><Copy :size="18" />Copiar</UiButton>
        </div>
    </div>
</template>
