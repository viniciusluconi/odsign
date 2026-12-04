<script setup lang="ts">
import { ChevronDown } from '@/icons';

/**
 * Título que abre e fecha a área logo abaixo dele (um `UiCollapse` com o id de `controls`). O botão fica dentro do título,
 * e não o título dentro do botão: assim o leitor de tela continua achando a seção na lista de títulos e ouve
 * "recolhido" ou "expandido" (aria-expanded). `variant`: `section` (as seções de Preparar: o título 16/24 500 e a seta de
 * 24) ou `card` (cabeçalho de um `UiCard :padded="false"`: 16/24 500 com 24 px de respiro, a linha `description` 14/20
 * embaixo e a seta de 24 em on-surface-variant, como Incluído em todos os planos e Compare os planos). `as`: o nível do
 * título (h2 padrão).
 */
withDefaults(defineProps<{ title: string; controls: string; description?: string; as?: 'h2' | 'h3'; variant?: 'section' | 'card' }>(), { as: 'h2', variant: 'section' });
const open = defineModel<boolean>('open', { default: false });
</script>

<template>
    <component :is="as" class="ods-section-title">
        <button
            type="button"
            class="flex w-full items-center justify-between gap-3 text-left"
            :class="variant === 'section' ? 'py-4' : 'px-4 py-4 sm:px-6'"
            :aria-expanded="open"
            :aria-controls="controls"
            @click="open = !open"
        >
            <span class="min-w-0">
                <span class="block">{{ title }}</span>
                <span v-if="description" class="ods-card-description block">{{ description }}</span>
            </span>
            <ChevronDown :size="24" class="shrink-0 text-on-surface-variant transition-transform duration-200" :class="{ 'rotate-180': open }" />
        </button>
    </component>
</template>
