<script setup lang="ts">
import { Check } from '@/icons';

/**
 * Chip de filtro do Material 3 que liga e desliga (`aria-pressed`): 32 px, raio 8, contorno em outline-variant e, ligado,
 * o contêiner do primary sem contorno, com o `check` de 18 antes do texto; a área de toque de 40 (`.ods-hit`). Para
 * escolhas rápidas lado a lado num `role="group"` com nome, a 8 px um do outro (`gap-2`): os dias dos lembretes por SMS
 * (várias), o perfil de acesso da equipe e a triagem do Atendimento (uma). Contagem ou ícone vão no slot, depois do texto.
 */
defineProps<{ pressed: boolean }>();
</script>

<template>
    <button type="button" class="ods-chip ods-hit" :aria-pressed="pressed">
        <Check v-if="pressed" :size="18" aria-hidden="true" />
        <slot />
    </button>
</template>
