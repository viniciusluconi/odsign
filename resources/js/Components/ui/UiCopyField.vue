<script setup lang="ts">
import { Copy, ExternalLink } from '@/icons';
import { copyText } from '@/lib/clipboard';
import UiButton from './UiButton.vue';

/**
 * Valor para copiar (token, segredo, endereço da API ou de webhook, link de assinatura): o texto inteiro, quebrando onde
 * precisar, como dado técnico (500 com algarismos tabulares, sem fonte monoespaçada), e o botão Copiar, que confirma no
 * toast. `what` é o nome do valor na confirmação ("Token" → "Token copiado."; use um nome masculino, como "Endereço").
 * `label` fica acima do campo. `compact` deixa só o ícone (com dica), para quadros estreitos. Sem valor (`null`), mostra
 * "—" e o botão fica desabilitado: diga ao lado como o valor aparece (ex.: "Salve as credenciais para gerar a URL").
 * `openable`: o valor é um endereço que também se abre, numa outra aba, pelo ícone ao lado do Copiar.
 */
defineProps<{ value: string | null; what: string; label?: string; compact?: boolean; openable?: boolean }>();
</script>

<template>
    <div>
        <p v-if="label" class="ods-label">{{ label }}</p>
        <div class="flex items-center gap-2 rounded-md border border-ink-100 bg-surface py-1 pr-1 pl-3">
            <code class="min-w-0 flex-1 font-sans text-xs font-medium break-all text-ink-900 tabular-nums">{{ value || '—' }}</code>
            <UiButton v-if="compact" v-tooltip="'Copiar'" size="sm" variant="ghost" icon class="shrink-0" :disabled="!value" :aria-label="`Copiar ${what.toLowerCase()}`" @click="value && copyText(value, what)"><Copy :size="18" /></UiButton>
            <UiButton v-else size="sm" variant="ghost" class="shrink-0" :disabled="!value" :aria-label="`Copiar ${what.toLowerCase()}`" @click="value && copyText(value, what)"><Copy :size="18" />Copiar</UiButton>
            <a
                v-if="openable && value"
                :href="value"
                target="_blank"
                rel="noopener"
                class="ods-hit -ml-1 flex h-8 w-8 shrink-0 items-center justify-center rounded-md text-ink-900 hover:bg-ink-050"
                :aria-label="`Abrir ${what.toLowerCase()} em outra aba`"
                v-tooltip="'Abrir em outra aba'"
                ><ExternalLink :size="18"
            /></a>
        </div>
    </div>
</template>
