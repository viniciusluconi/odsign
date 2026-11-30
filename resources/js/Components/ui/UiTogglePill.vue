<script setup lang="ts">
/**
 * Pílula que liga e desliga (`aria-pressed`), no desenho da pílula do kit (o `UiFilterMenu pill`): 32 px de altura com a
 * área de toque de 40 (`.ods-hit`), fundo ink-050 e, escolhida, a Névoa com o texto em ultramar. Para escolhas rápidas
 * lado a lado num `role="group"` com nome, a 8 px uma da outra (`gap-2`): os dias dos lembretes por SMS (várias), o
 * perfil de acesso da equipe e a triagem do Atendimento (uma). Contagem ou ícone vão no slot, depois do texto.
 */
defineProps<{ pressed: boolean }>();
</script>

<template>
    <button
        type="button"
        class="ods-hit inline-flex h-8 items-center gap-1.5 rounded-full px-3 text-sm whitespace-nowrap transition-colors"
        :class="pressed ? 'bg-accent-100 font-medium text-accent-600' : 'bg-ink-050 text-ink-700 hover:bg-ink-100'"
        :aria-pressed="pressed"
    >
        <slot />
    </button>
</template>
