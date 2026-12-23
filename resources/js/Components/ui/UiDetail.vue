<script setup lang="ts">
/**
 * Um par rótulo/valor numa lista de detalhes, sempre dentro de um `<dl>`, no lugar do `dt`/`dd` copiado em cada cartão e
 * gaveta. Três formas:
 *  - em linha (padrão, `<dl class="space-y-2.5 text-sm">` ou `space-y-3`): o rótulo em on-surface-variant à esquerda e o valor à
 *    direita, que quebra alinhado à direita quando é longo;
 *  - `stacked` (grade de detalhes, `<dl class="grid grid-cols-1 gap-x-8 gap-y-4 text-sm sm:grid-cols-2">`): o rótulo de
 *    12 px em on-surface-variant em cima e o valor embaixo, quebrando onde precisar (histórico do envelope, certificado do
 *    selo, modelo do WhatsApp, dados de cobrança). `class` (ex.: `sm:col-span-2`) vai para o item;
 *  - `property` (as propriedades do Firebase, `<dl class="ods-properties">`): o rótulo numa coluna de 200 px e o valor logo
 *    ao lado, com as ações da linha (copiar, editar) depois dele; no celular, embaixo do rótulo (detalhes do envelope,
 *    Sistema, VPS).
 * O valor vem no slot (texto, UiBadge, link); dados técnicos com `font-medium` no próprio
 * conteúdo. `value`: atalho para um texto simples ("—" quando vazio). `inherit` (em linha): o rótulo leva a cor da linha,
 * como nas linhas de recibo (o preço em nanquim, o desconto em verde com `class="text-success-600"`). Slot `label`:
 * rótulo com marcação (ex.: o código do cupom em negrito, um ícone antes do texto).
 */
defineProps<{ label?: string; value?: string | number | null; inherit?: boolean; stacked?: boolean; property?: boolean }>();
</script>

<template>
    <div v-if="stacked" class="min-w-0">
        <dt class="text-xs text-on-surface-variant"><slot name="label">{{ label }}</slot></dt>
        <dd class="mt-0.5 break-words"><slot>{{ value ?? '—' }}</slot></dd>
    </div>
    <div v-else-if="property" class="ods-property">
        <dt><slot name="label">{{ label }}</slot></dt>
        <dd><slot>{{ value ?? '—' }}</slot></dd>
    </div>
    <div v-else class="flex items-baseline justify-between gap-3">
        <!-- Sem espaço, só o rótulo cede, até a palavra mais comprida dele: "35" não vira "3/5". -->
        <dt class="shrink-[9999]" :class="{ 'text-on-surface-variant': !inherit }"><slot name="label">{{ label }}</slot></dt>
        <dd class="min-w-0 text-right wrap-anywhere"><slot>{{ value ?? '—' }}</slot></dd>
    </div>
</template>
