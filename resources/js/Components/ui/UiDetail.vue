<script setup lang="ts">
/**
 * Um par rótulo/valor numa lista de detalhes (`<dl class="space-y-2.5 text-sm">` ou `space-y-3`), no lugar da linha
 * `flex justify-between` copiada em cada cartão e gaveta: o rótulo em grafite à esquerda e o valor à direita, que quebra
 * alinhado à direita quando é longo. O valor vem no slot (texto, UiBadge, link); dados técnicos e números com
 * `font-medium tabular-nums` no próprio conteúdo. `value`: atalho para um texto simples. Fica dentro de um `<dl>`.
 * `inherit`: o rótulo leva a cor da linha, como nas linhas de recibo (o preço em nanquim, o desconto em verde com
 * `class="text-success-600"`). Slot `label`: rótulo com marcação (ex.: o código do cupom em negrito).
 */
defineProps<{ label?: string; value?: string | number | null; inherit?: boolean }>();
</script>

<template>
    <div class="flex items-baseline justify-between gap-3">
        <dt :class="{ 'text-ink-700': !inherit }"><slot name="label">{{ label }}</slot></dt>
        <dd class="min-w-0 text-right break-words"><slot>{{ value ?? '—' }}</slot></dd>
    </div>
</template>
