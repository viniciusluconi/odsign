<script setup lang="ts">
/**
 * Quem responde, no título da janela do chat do site e do painel Ajuda do app: o símbolo da marca com o ponto verde,
 * "Assistente do {marca}" e "Assistente virtual · responde na hora". É aqui que fica claro que quem responde é uma IA:
 * a conversa não repete isso (sem rodapé, sem o nome acima de cada resposta e sem a IA se apresentar).
 */
defineProps<{ brand: string }>();
</script>

<template>
    <div class="flex min-w-0 items-center gap-3">
        <span class="relative flex size-9 shrink-0 items-center justify-center rounded-full bg-accent-600" aria-hidden="true">
            <img src="/brand/odsign-simbolo-luz.svg" alt="" width="20" height="20" class="size-5" />
            <span class="absolute -right-0.5 -bottom-0.5 size-3 rounded-full border-2 border-surface bg-success-600" />
        </span>
        <div class="min-w-0">
            <h2 class="truncate text-base font-semibold text-ink-900">Assistente do {{ brand }}</h2>
            <p class="truncate text-xs text-ink-700">Assistente virtual · responde na hora</p>
        </div>
    </div>
</template>
