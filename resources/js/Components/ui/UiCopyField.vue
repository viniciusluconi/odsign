<script setup lang="ts">
import { Copy, ExternalLink } from '@/icons';
import { copyText } from '@/lib/clipboard';
import UiButton from './UiButton.vue';

/**
 * Valor para copiar (token, segredo, endereço da API ou de webhook, link de assinatura), no contêiner do Material 3: o
 * texto inteiro, quebrando onde precisar, como dado técnico (500 com algarismos tabulares, sem fonte monoespaçada), e o
 * botão de texto Copiar, que confirma no aviso rápido. `what` é o nome do valor na confirmação ("Token" → "Token copiado."; use um nome masculino, como "Endereço").
 * `label` fica acima do campo. `compact` deixa só o ícone (com dica), para quadros estreitos. Sem valor (`null`), mostra
 * "—" e o botão fica desabilitado: diga ao lado como o valor aparece (ex.: "Salve as credenciais para gerar a URL").
 * `openable`: o valor é um endereço que também se abre, numa outra aba, pelo ícone ao lado do Copiar.
 */
defineProps<{ value: string | null; what: string; label?: string; compact?: boolean; openable?: boolean }>();
</script>

<template>
    <div>
        <p v-if="label" class="ods-label">{{ label }}</p>
        <div class="ods-copy">
            <code class="ods-copy-value">{{ value || '—' }}</code>
            <UiButton v-if="compact" v-tooltip="'Copiar'" size="sm" variant="ghost" icon :disabled="!value" :aria-label="`Copiar ${what.toLowerCase()}`" @click="value && copyText(value, what)"><Copy :size="20" /></UiButton>
            <UiButton v-else size="sm" variant="ghost" :disabled="!value" :aria-label="`Copiar ${what.toLowerCase()}`" @click="value && copyText(value, what)"><Copy :size="18" />Copiar</UiButton>
            <a
                v-if="openable && value"
                v-tooltip="'Abrir em outra aba'"
                :href="value"
                target="_blank"
                rel="noopener"
                class="ods-icon-button ods-hit size-8 p-1.5"
                :aria-label="`Abrir ${what.toLowerCase()} em outra aba`"
                ><ExternalLink :size="20"
            /></a>
        </div>
    </div>
</template>
