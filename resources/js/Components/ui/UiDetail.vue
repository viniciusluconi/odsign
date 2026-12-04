<script setup lang="ts">
/**
 * Um par rótulo/valor numa lista de detalhes, sempre dentro de um `<dl>`, no lugar do `dt`/`dd` copiado em cada cartão e
 * gaveta. Três formas:
 *  - em linha (padrão, `<dl class="space-y-2.5 text-sm">` ou `space-y-3`): o rótulo em on-surface-variant à esquerda e o valor à
 *    direita, que quebra alinhado à direita quando é longo;
 *  - `stacked` (grade de detalhes, `<dl class="grid grid-cols-1 gap-x-8 gap-y-4 text-sm sm:grid-cols-2">`): o rótulo de
 *    12 px em on-surface-variant em cima e o valor embaixo, quebrando onde precisar (detalhes do envelope, certificado do selo,
 *    modelo do WhatsApp, dados de cobrança). `class` (ex.: `sm:col-span-2`) vai para o item;
 *  - `divided` (linhas com divisória na largura do cartão, `<UiCard :padded="false">` com
 *    `<dl class="divide-y divide-outline-variant text-sm">`, linhas de 52 px): o rótulo à esquerda, o valor à direita com as ações da linha
 *    (copiar, editar) e, sem espaço, o valor desce para a linha de baixo (Sistema e Integrações do Dashboard, VPS). O valor
 *    longo é cortado pela tela (`truncate` com `v-tooltip.truncated`).
 * O valor vem no slot (texto, UiBadge, link); dados técnicos e números com `font-medium tabular-nums` no próprio
 * conteúdo. `value`: atalho para um texto simples ("—" quando vazio). `inherit` (em linha): o rótulo leva a cor da linha,
 * como nas linhas de recibo (o preço em nanquim, o desconto em verde com `class="text-success-600"`). Slot `label`:
 * rótulo com marcação (ex.: o código do cupom em negrito, um ícone antes do texto).
 */
defineProps<{ label?: string; value?: string | number | null; inherit?: boolean; stacked?: boolean; divided?: boolean }>();
</script>

<template>
    <div v-if="stacked" class="min-w-0">
        <dt class="text-xs text-on-surface-variant"><slot name="label">{{ label }}</slot></dt>
        <dd class="mt-0.5 break-words"><slot>{{ value ?? '—' }}</slot></dd>
    </div>
    <div v-else-if="divided" class="flex min-h-13 flex-wrap items-center justify-between gap-x-4 gap-y-1 px-4 py-2 sm:px-6">
        <dt class="shrink-0 text-on-surface-variant"><slot name="label">{{ label }}</slot></dt>
        <dd class="flex min-w-0 items-center gap-1.5"><slot>{{ value ?? '—' }}</slot></dd>
    </div>
    <div v-else class="flex items-baseline justify-between gap-3">
        <dt :class="{ 'text-on-surface-variant': !inherit }"><slot name="label">{{ label }}</slot></dt>
        <dd class="min-w-0 text-right break-words"><slot>{{ value ?? '—' }}</slot></dd>
    </div>
</template>
