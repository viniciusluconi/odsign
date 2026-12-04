<script setup lang="ts">
/**
 * Saída de um processo do servidor (troca de versão, pedido ao agente do host): fundo inverse-surface, texto de 12 px que quebra
 * a linha (sem rolar de lado no celular) e rolagem própria até 256 px (`tall`: 320 px, nos históricos). Recebe o foco
 * pelo Tab, para rolar pelo teclado, e tem nome para o leitor de tela (`label`).
 */
withDefaults(defineProps<{ text: string; label?: string; tall?: boolean }>(), { label: 'Registro do processo', tall: false });
</script>

<template>
    <pre
        tabindex="0"
        role="region"
        :aria-label="label"
        class="overflow-auto rounded-sm bg-inverse-surface p-3 text-xs leading-relaxed break-words whitespace-pre-wrap text-inverse-on-surface"
        :class="tall ? 'max-h-80' : 'max-h-64'"
        >{{ text }}</pre
    >
</template>
